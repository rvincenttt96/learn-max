<?php
/**
 * Zibal IPG (Internet Payment Gateway) integration & accounting settlement.
 * Follows official Zibal OpenAPI v1.0.0 (https://help.zibal.ir/ipg):
 *   - Base URL: https://gateway.zibal.ir
 *   - POST /v1/request   (amount in Rials = Tomans * 10)
 *   - GET  /start/{trackId} (requires valid Referer header)
 *   - GET  callbackUrl?trackId=...&success=1&status=2&orderId=...
 *   - POST /v1/verify
 *   - POST /v1/inquiry
 *
 * CRITICAL ACCOUNTING RULE:
 *   ghazali1_Acc stores all amounts in TOMANS.
 *   Never create or modify any row in ghazali1_Acc.students before Zibal /v1/verify
 *   returns result === 100 (or 201) AND status === 1 AND exact Rial amount matches.
 */

if (!function_exists('ghazal_error_report') && is_file(__DIR__ . '/error-log.php')) {
    require_once __DIR__ . '/error-log.php';
}
if (!function_exists('rollcall_normalize_phone') && is_file(__DIR__ . '/rollcall.php')) {
    require_once __DIR__ . '/rollcall.php';
}
if (!function_exists('alocom_name_tokens') && is_file(__DIR__ . '/alocom.php')) {
    require_once __DIR__ . '/alocom.php';
}
if (!function_exists('accounting_pdo')) {
    require_once __DIR__ . '/accounting.php';
}
if (!function_exists('jalali_from_gregorian')) {
    require_once __DIR__ . '/jalali.php';
}

function zibal_config(): array
{
    $z = [];
    $dedicated = __DIR__ . '/zibal-config.php';
    if (is_file($dedicated)) {
        $loaded = require $dedicated;
        if (is_array($loaded)) {
            $z = $loaded;
        }
    }
    if (empty($z)) {
        $cfg = function_exists('accounting_config') ? accounting_config() : [];
        $z = is_array($cfg['zibal'] ?? null) ? $cfg['zibal'] : [];
    }
    $merchant = trim((string)($z['merchant'] ?? ''));
    $sandbox = !empty($z['sandbox']) || $merchant === '' || $merchant === 'zibal';
    $mm_token = trim((string)($z['mm_bot_token'] ?? ''));
    $mm_url = trim((string)($z['mm_url'] ?? 'https://co.ghazalify.com'));
    $mm_channel = trim((string)($z['mm_channel_id'] ?? 'j89n6oqnm78bbew4sgmyeg6nyo'));
    if ($mm_token === '' && is_file(__DIR__ . '/rollcall-config.php')) {
        $rc = require __DIR__ . '/rollcall-config.php';
        if (is_array($rc)) {
            $mm_token = trim((string)($rc['mattermost_bot_token'] ?? ''));
            if (!empty($rc['mattermost_url'])) {
                $mm_url = trim((string)$rc['mattermost_url']);
            }
        }
    }
    return [
        'merchant' => $merchant !== '' ? $merchant : 'zibal',
        'sandbox' => $sandbox,
        'base_url' => 'https://gateway.zibal.ir',
        'callback_url' => trim((string)($z['callback_url'] ?? 'https://edu.learnmaxacademy.ir/dashboard/student/tuition-callback.php')),
        'sms_pattern_code' => trim((string)($z['sms_pattern_code'] ?? '')),
        'mm_url' => rtrim($mm_url, '/'),
        'mm_bot_token' => $mm_token,
        'mm_channel_id' => $mm_channel,
    ];
}

function zibal_calc_gateway_fee_tomans(int $baseTomans): int
{
    if ($baseTomans <= 0) {
        return 0;
    }
    // Zibal contract fee: 1% (min 2,000 Tomans, max 20,000 Tomans)
    // Gross-up formula so exact net $baseTomans lands in merchant account after Zibal deducts its fee.
    $gross = (int)ceil($baseTomans / 0.99);
    $fee = $gross - $baseTomans;
    if ($fee < 2000) {
        $fee = 2000;
    }
    if ($fee > 20000) {
        $fee = 20000;
    }
    return $fee;
}

function zibal_total_with_fee_tomans(int $baseTomans): int
{
    return $baseTomans + zibal_calc_gateway_fee_tomans($baseTomans);
}

/**
 * Report a verified Zibal payment to Mattermost channel as "Transaction Agent".
 * Strictly non-blocking: never throws or disrupts payment settlement.
 */
function zibal_notify_mattermost(array $info): void
{
    try {
        $cfg = zibal_config();
        $url = trim((string)($cfg['mm_url'] ?? ''));
        $token = trim((string)($cfg['mm_bot_token'] ?? ''));
        $channel = trim((string)($cfg['mm_channel_id'] ?? ''));
        if ($url === '' || $token === '' || $channel === '') {
            return;
        }

        $section = trim((string)($info['section'] ?? 'پرداخت آنلاین زیبال'));
        $payer = trim((string)($info['payer'] ?? '—'));
        $code = trim((string)($info['code'] ?? ''));
        $detail = trim((string)($info['detail'] ?? ''));
        $base_toman = (int)($info['base_toman'] ?? 0);
        $paid_rial = (int)($info['paid_rial'] ?? ($base_toman * 10));
        $paid_toman = (int)round($paid_rial / 10);
        $fee_toman = max(0, $paid_toman - $base_toman);
        $track_id = trim((string)($info['track_id'] ?? '—'));
        $ref_number = trim((string)($info['ref_number'] ?? '—'));
        $card_number = trim((string)($info['card_number'] ?? '—'));
        $new_debt = isset($info['new_debt']) ? (int)$info['new_debt'] : null;

        $lines = [];
        $lines[] = '💳 **پرداخت موفق درگاه زیبال — ' . $section . '**';
        $lines[] = '- **پرداخت‌کننده:** ' . $payer . ($code !== '' ? (' (`' . $code . '`)') : '');
        if ($detail !== '') {
            $lines[] = '- **شرح / دوره:** ' . $detail;
        }
        $lines[] = '- **مبلغ خالص ثبت‌شده:** **' . number_format($base_toman) . ' تومان**'
            . ($fee_toman > 0 ? (' (+ ' . number_format($fee_toman) . ' تومان کارمزد درگاه ← جمع واریزی: ' . number_format($paid_toman) . ' تومان)') : '');
        if ($new_debt !== null) {
            $lines[] = '- **مانده بدهی جدید:** ' . ($new_debt <= 0 ? '✅ تسویه کامل (۰ تومان)' : (number_format($new_debt) . ' تومان'));
        }
        $lines[] = '- **کد پیگیری زیبال:** `' . $track_id . '` | **مرجع بانکی:** `' . ($ref_number !== '' ? $ref_number : '—') . '`';
        if ($card_number !== '' && $card_number !== '—') {
            $lines[] = '- **شماره کارت:** `' . $card_number . '`';
        }
        $lines[] = '- **زمان:** ' . zibal_format_datetime_jalali(date('Y-m-d H:i:s'));

        $payload = json_encode([
            'channel_id' => $channel,
            'message' => implode("\n", $lines),
            'props' => [
                'override_username' => 'Transaction Agent',
                'from_bot' => 'true',
            ],
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($url . '/api/v4/posts');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        curl_exec($ch);
        curl_close($ch);
    } catch (Throwable $e) {
        // Silent fail: never block payment flow
    }
}

function zibal_result_message(int $code): string
{
    $map = [
        -1 => 'درخواست دیگری برای این تراکنش در حال پردازش است.',
        100 => 'عملیات با موفقیت انجام شد.',
        102 => 'کد مرچنت یافت نشد.',
        103 => 'درگاه غیرفعال است یا قرارداد امضا نشده است.',
        104 => 'کد مرچنت نامعتبر است.',
        105 => 'مبلغ پرداختی باید حداقل ۱۰۰ تومان (۱٬۰۰۰ ریال) باشد.',
        106 => 'آدرس بازگشت (callbackUrl) نامعتبر است.',
        113 => 'مبلغ تراکنش از سقف مجاز درگاه بیشتر است.',
        114 => 'کد ملی ارسالی نامعتبر است.',
        115 => 'IP سرور در پنل زیبال ثبت نشده است.',
        117 => 'طول آدرس بازگشت بیش از حد مجاز است.',
        140 => 'آدرس بازگشت ارسال نشده است.',
        201 => 'این تراکنش قبلاً تایید شده است.',
        202 => 'تراکنش پرداخت نشده یا ناموفق بوده است.',
        203 => 'شناسه پیگیری (trackId) نامعتبر است.',
    ];
    return $map[$code] ?? ('خطای درگاه زیبال (کد ' . $code . ')');
}

function zibal_status_message(int $status): string
{
    $map = [
        -1 => 'در انتظار پرداخت',
        -2 => 'خطای داخلی درگاه',
        1 => 'پرداخت شده - تایید شده',
        2 => 'پرداخت شده - در انتظار تایید',
        3 => 'لغو شده توسط کاربر',
        4 => 'شماره کارت نامعتبر است',
        5 => 'موجودی حساب کافی نیست',
        6 => 'رمز وارد شده اشتباه است',
        7 => 'تعداد درخواست‌ها بیش از حد مجاز است',
        8 => 'تعداد پرداخت اینترنتی روزانه بیش از حد مجاز است',
        9 => 'مبلغ پرداخت اینترنتی روزانه بیش از حد مجاز است',
        10 => 'صادرکننده کارت نامعتبر است',
        11 => 'خطای سوییچ بانکی',
        12 => 'کارت قابل دسترسی نیست',
        15 => 'تراکنش استرداد شده',
        16 => 'تراکنش در حال استرداد',
        18 => 'تراکنش برگشت خورده (ریورس)',
        21 => 'پذیرنده نامعتبر است',
    ];
    return $map[$status] ?? ('وضعیت نامشخص (' . $status . ')');
}

function zibal_http_post(string $endpoint, array $payload): array
{
    $cfg = zibal_config();
    $url = rtrim($cfg['base_url'], '/') . '/' . ltrim($endpoint, '/');
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ]);
    $raw = curl_exec($ch);
    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err = curl_error($ch);
    curl_close($ch);

    if ($raw === false || $curl_err !== '') {
        if (function_exists('ghazal_error_report')) {
            ghazal_error_report('ZIBAL-HTTP', 'خطای ارتباط با سرور زیبال', $endpoint . ' | ' . $curl_err);
        }
        return [
            'ok' => false,
            'http_code' => $http_code,
            'error' => 'ارتباط با سرور درگاه پرداخت زیبال برقرار نشد. لطفاً چند لحظه بعد دوباره تلاش کنید.',
            'raw_error' => $curl_err,
        ];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [
            'ok' => false,
            'http_code' => $http_code,
            'error' => 'پاسخ نامعتبر از درگاه پرداخت زیبال دریافت شد.',
            'raw' => substr((string)$raw, 0, 300),
        ];
    }

    $decoded['ok'] = true;
    $decoded['http_code'] = $http_code;
    return $decoded;
}

/**
 * Step 1: Request payment session (POST /v1/request)
 * @param int $amount_rial Amount in RIALS (min 1,000, max 4,000,000,000)
 */
function zibal_request(int $amount_rial, string $callback_url, string $order_id, string $description = '', string $mobile = ''): array
{
    $cfg = zibal_config();
    $payload = [
        'merchant' => $cfg['merchant'],
        'amount' => $amount_rial,
        'callbackUrl' => $callback_url,
        'orderId' => $order_id,
    ];
    if ($description !== '') {
        $payload['description'] = $description;
    }
    $clean_mobile = preg_replace('/\D+/', '', $mobile);
    if (preg_match('/^09\d{9}$/', $clean_mobile)) {
        $payload['mobile'] = $clean_mobile;
    }
    return zibal_http_post('/v1/request', $payload);
}

/**
 * Step 2: Build gateway redirect URL (GET /start/{trackId})
 */
function zibal_start_url($track_id): string
{
    $cfg = zibal_config();
    return rtrim($cfg['base_url'], '/') . '/start/' . rawurlencode((string)$track_id);
}

/**
 * Step 3: Verify payment (POST /v1/verify)
 */
function zibal_verify($track_id): array
{
    $cfg = zibal_config();
    return zibal_http_post('/v1/verify', [
        'merchant' => $cfg['merchant'],
        'trackId' => (int)$track_id,
    ]);
}

/**
 * Step 4: Inquiry payment status (POST /v1/inquiry)
 */
function zibal_inquiry($track_id): array
{
    $cfg = zibal_config();
    return zibal_http_post('/v1/inquiry', [
        'merchant' => $cfg['merchant'],
        'trackId' => (int)$track_id,
    ]);
}

/**
 * Ensure zibal_payments table exists in the panel DB.
 */
function zibal_ensure_schema(PDO $panel_pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $panel_pdo->exec("
        CREATE TABLE IF NOT EXISTS zibal_payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id VARCHAR(64) NOT NULL,
            track_id BIGINT NULL DEFAULT NULL,
            user_id INT NOT NULL,
            student_code VARCHAR(32) NOT NULL DEFAULT '',
            acc_term_id VARCHAR(32) NOT NULL DEFAULT '',
            acc_student_id INT NULL DEFAULT NULL,
            payment_type VARCHAR(32) NOT NULL DEFAULT 'debt_settlement',
            level_name VARCHAR(120) NOT NULL DEFAULT '',
            class_type VARCHAR(40) NOT NULL DEFAULT 'حضوری',
            amount_toman INT NOT NULL DEFAULT 0,
            amount_rial BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'initiated',
            zibal_result INT NULL DEFAULT NULL,
            zibal_status INT NULL DEFAULT NULL,
            ref_number VARCHAR(64) NULL DEFAULT NULL,
            card_number VARCHAR(32) NULL DEFAULT NULL,
            paid_at VARCHAR(40) NULL DEFAULT NULL,
            applied_to_acc TINYINT(1) NOT NULL DEFAULT 0,
            acc_receipt_id INT NULL DEFAULT NULL,
            error_message VARCHAR(255) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_order_id (order_id),
            INDEX idx_track_id (track_id),
            INDEX idx_user_id (user_id),
            INDEX idx_student_term (student_code, acc_term_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function zibal_today_jalali(): string
{
    [$jy, $jm, $jd] = jalali_from_gregorian((int)date('Y'), (int)date('m'), (int)date('d'));
    return $jy . '/' . $jm . '/' . $jd;
}

function zibal_format_datetime_jalali(string $mysql_dt): string
{
    $ts = strtotime($mysql_dt);
    if (!$ts) {
        return $mysql_dt;
    }
    [$jy, $jm, $jd] = jalali_from_gregorian((int)date('Y', $ts), (int)date('m', $ts), (int)date('d', $ts));
    return sprintf('%04d/%02d/%02d — %s', $jy, $jm, $jd, date('H:i', $ts));
}

/**
 * Reconcile any 'initiated' Zibal transactions for this student using POST /v1/inquiry:
 *   - If student paid on Shaparak (status=2) and closed tab before callback -> auto-verifies & settles in Acc!
 *   - If student cancelled/failed on Shaparak (status != -1) -> marks 'cancelled' immediately.
 *   - If student pressed Back (status = -1) and >15 mins passed -> marks 'cancelled' (expired).
 */
function zibal_reconcile_student_payments(PDO $panel_pdo, int $user_id, array $panel_user): void
{
    $st = $panel_pdo->prepare("
        SELECT id, track_id, amount_rial, created_at
        FROM zibal_payments
        WHERE user_id = ? AND status = 'initiated'
        ORDER BY id DESC
        LIMIT 5
    ");
    $st->execute([$user_id]);
    $pending = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$pending) {
        return;
    }

    foreach ($pending as $p) {
        $tx_id = (int)$p['id'];
        $track_id = (int)($p['track_id'] ?? 0);
        $age_sec = time() - (int)strtotime((string)$p['created_at']);

        if ($track_id <= 0) {
            if ($age_sec > 120) {
                $panel_pdo->prepare("UPDATE zibal_payments SET status = 'cancelled', error_message = 'عدم دریافت شناسه درگاه' WHERE id = ? AND status = 'initiated'")
                    ->execute([$tx_id]);
            }
            continue;
        }

        $inq = zibal_inquiry($track_id);
        if (empty($inq['ok']) || (int)($inq['result'] ?? 0) !== 100) {
            if ($age_sec > 900) {
                $panel_pdo->prepare("UPDATE zibal_payments SET status = 'cancelled', error_message = 'منقضی شده' WHERE id = ? AND status = 'initiated'")
                    ->execute([$tx_id]);
            }
            continue;
        }

        $z_status = isset($inq['status']) ? (int)$inq['status'] : -1;

        if ($z_status === 2) {
            // Paid on bank page, but callback was missed! Auto-verify & apply atomically!
            try {
                $panel_pdo->beginTransaction();
                $lock = $panel_pdo->prepare("SELECT * FROM zibal_payments WHERE id = ? LIMIT 1 FOR UPDATE");
                $lock->execute([$tx_id]);
                $tx_full = $lock->fetch(PDO::FETCH_ASSOC);
                if ($tx_full && (int)$tx_full['applied_to_acc'] === 0) {
                    $ver = zibal_verify($track_id);
                    $vr = (int)($ver['result'] ?? 0);
                    $vs = (int)($ver['status'] ?? 0);
                    $va = (int)($ver['amount'] ?? 0);
                    if (!empty($ver['ok']) && ($vr === 100 || $vr === 201) && $vs === 1 && zibal_amount_matches($va, (int)$tx_full['amount_rial'])) {
                        $v_ref = (string)($ver['refNumber'] ?? $track_id);
                        $v_card = (string)($ver['cardNumber'] ?? '');
                        $v_paid = (string)($ver['paidAt'] ?? '');
                        $apply = zibal_apply_payment_to_accounting($tx_full, $panel_user, $v_ref);
                        if ($apply['ok']) {
                            $panel_pdo->prepare("
                                UPDATE zibal_payments
                                SET status = 'verified', zibal_result = ?, zibal_status = 1,
                                    ref_number = ?, card_number = ?, paid_at = ?,
                                    applied_to_acc = 1, acc_student_id = ?, acc_receipt_id = ?, error_message = NULL
                                WHERE id = ?
                            ")->execute([$vr, $v_ref, $v_card, $v_paid, (int)$apply['acc_student_id'], (int)$apply['acc_receipt_id'], $tx_id]);
                        }
                    }
                }
                $panel_pdo->commit();
            } catch (Throwable $e) {
                if ($panel_pdo->inTransaction()) {
                    $panel_pdo->rollBack();
                }
            }
        } elseif ($z_status !== -1 && $z_status !== 1) {
            // Explicitly cancelled/failed on Shaparak (e.g. status=3 cancelled by user)
            $msg = zibal_status_message($z_status);
            $panel_pdo->prepare("
                UPDATE zibal_payments
                SET status = 'cancelled', zibal_status = ?, error_message = ?
                WHERE id = ? AND status = 'initiated'
            ")->execute([$z_status, mb_substr($msg, 0, 250, 'UTF-8'), $tx_id]);
        } elseif ($z_status === -1 && $age_sec > 900) {
            // Unpaid session older than 15 minutes -> Shaparak expired
            $panel_pdo->prepare("
                UPDATE zibal_payments
                SET status = 'cancelled', zibal_status = -1, error_message = 'انصراف / پایان مهلت درگاه'
                WHERE id = ? AND status = 'initiated'
            ")->execute([$tx_id]);
        }
    }
}

/**
 * Ensure zibal_bookstore_orders table exists in the panel DB.
 */
function zibal_bookstore_ensure_schema(PDO $panel_pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $panel_pdo->exec("
        CREATE TABLE IF NOT EXISTS zibal_bookstore_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id VARCHAR(64) NOT NULL,
            track_id BIGINT NULL DEFAULT NULL,
            user_id INT NOT NULL,
            student_code VARCHAR(32) NOT NULL DEFAULT '',
            package_code VARCHAR(120) NOT NULL DEFAULT '',
            books_json TEXT NULL,
            delivery_type VARCHAR(16) NOT NULL DEFAULT 'pickup',
            address TEXT NULL,
            postal_code VARCHAR(20) NOT NULL DEFAULT '',
            sell_total INT NOT NULL DEFAULT 0,
            postage_fee INT NOT NULL DEFAULT 0,
            amount_toman INT NOT NULL DEFAULT 0,
            amount_rial BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'initiated',
            zibal_result INT NULL DEFAULT NULL,
            zibal_status INT NULL DEFAULT NULL,
            ref_number VARCHAR(64) NULL DEFAULT NULL,
            card_number VARCHAR(32) NULL DEFAULT NULL,
            paid_at VARCHAR(40) NULL DEFAULT NULL,
            submitted_to_books TINYINT(1) NOT NULL DEFAULT 0,
            books_tracking_code VARCHAR(64) NULL DEFAULT NULL,
            error_message VARCHAR(255) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_book_order_id (order_id),
            INDEX idx_book_track_id (track_id),
            INDEX idx_book_user_id (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    try {
        $col = $panel_pdo->query("SHOW COLUMNS FROM zibal_bookstore_orders LIKE 'buy_total'")->fetch();
        if (!$col) {
            $panel_pdo->exec("ALTER TABLE zibal_bookstore_orders ADD COLUMN buy_total INT NOT NULL DEFAULT 0 AFTER sell_total");
        }
    } catch (Throwable $e) {}
}

/**
 * Auto-reconcile unfinished Zibal bookstore payments for this student using /v1/inquiry.
 */
function zibal_reconcile_student_bookstore_orders(PDO $panel_pdo, int $user_id, array $student): void
{
    zibal_bookstore_ensure_schema($panel_pdo);
    if (!function_exists('bs_create_order')) {
        require_once __DIR__ . '/bookstore-internal.php';
    }
    $st = $panel_pdo->prepare("
        SELECT id, track_id, amount_rial, created_at
        FROM zibal_bookstore_orders
        WHERE user_id = ? AND status = 'initiated'
        ORDER BY id DESC
        LIMIT 5
    ");
    $st->execute([$user_id]);
    $pending = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$pending) {
        return;
    }

    foreach ($pending as $p) {
        $tx_id = (int)$p['id'];
        $track_id = (int)($p['track_id'] ?? 0);
        $age_sec = time() - (int)strtotime((string)$p['created_at']);
        if ($track_id <= 0) {
            if ($age_sec > 120) {
                $panel_pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'cancelled' WHERE id = ? AND status = 'initiated'")->execute([$tx_id]);
            }
            continue;
        }
        $inq = zibal_inquiry($track_id);
        if (empty($inq['ok']) || (int)($inq['result'] ?? 0) !== 100) {
            if ($age_sec > 900) {
                $panel_pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'cancelled' WHERE id = ? AND status = 'initiated'")->execute([$tx_id]);
            }
            continue;
        }
        $z_status = isset($inq['status']) ? (int)$inq['status'] : -1;
        if ($z_status === 2) {
            try {
                $panel_pdo->beginTransaction();
                $lock = $panel_pdo->prepare("SELECT * FROM zibal_bookstore_orders WHERE id = ? LIMIT 1 FOR UPDATE");
                $lock->execute([$tx_id]);
                $tx = $lock->fetch(PDO::FETCH_ASSOC);
                if ($tx && (int)$tx['submitted_to_books'] === 0) {
                    $ver = zibal_verify($track_id);
                    $vr = (int)($ver['result'] ?? 0);
                    $vs = (int)($ver['status'] ?? 0);
                    $va = (int)($ver['amount'] ?? 0);
                    if (!empty($ver['ok']) && ($vr === 100 || $vr === 201) && $vs === 1 && zibal_amount_matches($va, (int)$tx['amount_rial'])) {
                        $books = json_decode((string)$tx['books_json'], true);
                        if (!is_array($books)) $books = [];
                        $sub = bs_create_order($panel_pdo, [
                            'source' => 'online',
                            'user_id' => $user_id,
                            'student_code' => (string)($student['username'] ?? $tx['student_code']),
                            'student_name' => (string)($student['full_name'] ?? ''),
                            'student_phone' => (string)($student['phone'] ?? ''),
                            'package_code' => (string)$tx['package_code'],
                            'books' => $books,
                            'delivery_type' => (string)$tx['delivery_type'],
                            'address' => (string)($tx['address'] ?? ''),
                            'postal_code' => (string)($tx['postal_code'] ?? ''),
                            'sell_total' => (int)$tx['sell_total'],
                            'buy_total' => (int)($tx['buy_total'] ?? 0),
                            'postage_fee' => (int)$tx['postage_fee'],
                            'zibal_track_id' => $track_id,
                            'zibal_ref_number' => (string)($ver['refNumber'] ?? ''),
                            'actor' => 'زیبال آنلاین (تطبیق خودکار)',
                        ]);
                        $panel_pdo->prepare("
                            UPDATE zibal_bookstore_orders
                            SET status = 'verified', zibal_result = ?, zibal_status = 1,
                                ref_number = ?, card_number = ?, paid_at = ?,
                                submitted_to_books = ?, books_tracking_code = ?, error_message = ?
                            WHERE id = ?
                        ")->execute([
                            $vr,
                            (string)($ver['refNumber'] ?? ''),
                            (string)($ver['cardNumber'] ?? ''),
                            (string)($ver['paidAt'] ?? ''),
                            !empty($sub['ok']) ? 1 : 0,
                            (string)($sub['tracking_code'] ?? ''),
                            !empty($sub['ok']) ? null : mb_substr((string)($sub['error'] ?? ''), 0, 250, 'UTF-8'),
                            $tx_id,
                        ]);
                    }
                }
                $panel_pdo->commit();
            } catch (Throwable $e) {
                if ($panel_pdo->inTransaction()) {
                    $panel_pdo->rollBack();
                }
            }
        } elseif ($z_status !== -1 && $z_status !== 1) {
            $panel_pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'cancelled', zibal_status = ? WHERE id = ? AND status = 'initiated'")
                ->execute([$z_status, $tx_id]);
        } elseif ($z_status === -1 && $age_sec > 900) {
            $panel_pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'cancelled', zibal_status = -1 WHERE id = ? AND status = 'initiated'")
                ->execute([$tx_id]);
        }
    }
}

function zibal_format_toman(int $amount): string
{
    return number_format($amount) . ' تومان';
}

/**
 * Verify that Zibal's returned Rial amount matches our expected Rial amount.
 * Never allows underpayment. Allows exact match OR slight positive delta when
 * "payer pays gateway fee" (کارمزد به عهده پرداخت‌کننده) is enabled in Zibal panel.
 */
function zibal_amount_matches(int $verified_rial, int $expected_rial): bool
{
    if ($expected_rial <= 0 || $verified_rial < $expected_rial) {
        return false;
    }
    if ($verified_rial === $expected_rial) {
        return true;
    }
    $diff = $verified_rial - $expected_rial;
    $max_fee_rial = max(150000, (int)ceil($expected_rial * 0.02));
    return $diff <= $max_fee_rial;
}

/**
 * Fetch student's financial rows from ghazali1_Acc (100% READ-ONLY).
 * Matches strictly by studentCode first, then falls back to accounting_match_student_for_term.
 * NEVER inserts or modifies anything in ghazali1_Acc.
 */
function zibal_student_acc_rows(array $panel_student): array
{
    $acc = accounting_pdo();
    $code = trim((string)($panel_student['username'] ?? ''));
    $rows = [];

    if ($code !== '') {
        $stmt = $acc->prepare("
            SELECT s.*, t.name AS term_name, t.status AS term_status
            FROM students s
            LEFT JOIN terms t ON t.id = s.termId
            WHERE s.studentCode = ?
            ORDER BY CAST(s.termId AS UNSIGNED) DESC, s.id DESC
        ");
        $stmt->execute([$code]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Index by termId (keep first/latest row per term)
    $by_term = [];
    foreach ($rows as $r) {
        $tid = (string)$r['termId'];
        if (!isset($by_term[$tid])) {
            $by_term[$tid] = $r;
        }
    }

    // Fallback: for ALL terms (active + completed past terms like Fall 2 / Fall 1 / Summer 2)
    // where studentCode wasn't synced yet, check phone/name match (100% read-only)
    $all_terms = $acc->query("SELECT id, name, status FROM terms ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($all_terms as $t) {
        $tid = (string)$t['id'];
        if (isset($by_term[$tid])) {
            continue;
        }
        $hit = accounting_match_student_for_term($panel_student, $tid);
        if ($hit && !empty($hit['id'])) {
            $st = $acc->prepare("
                SELECT s.*, t.name AS term_name, t.status AS term_status
                FROM students s
                LEFT JOIN terms t ON t.id = s.termId
                WHERE s.id = ? LIMIT 1
            ");
            $st->execute([(int)$hit['id']]);
            $full = $st->fetch(PDO::FETCH_ASSOC);
            if ($full) {
                $by_term[$tid] = $full;
            }
        }
    }

    return $by_term;
}

/**
 * Load all level fees for a given accounting term (uses term_level_fees overrides if present).
 */
function zibal_term_levels_with_fees(string $acc_term_id): array
{
    $acc = accounting_pdo();
    $levels = $acc->query("SELECT id, name, fee FROM levels ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $feeById = [];
    $feeByName = [];
    if ($acc_term_id !== '') {
        try {
            $st = $acc->prepare("SELECT level_id, level_name, fee FROM term_level_fees WHERE termId = ?");
            $st->execute([$acc_term_id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $tf) {
                if (!empty($tf['level_id'])) {
                    $feeById[(int)$tf['level_id']] = (int)$tf['fee'];
                }
                if (!empty($tf['level_name'])) {
                    $key = mb_strtolower(trim((string)$tf['level_name']), 'UTF-8');
                    $feeByName[$key] = (int)$tf['fee'];
                }
            }
        } catch (Throwable $e) {
            // ignore if table missing
        }
    }
    $out = [];
    foreach ($levels as $lvl) {
        $id = (int)$lvl['id'];
        $name = trim((string)$lvl['name']);
        $key = mb_strtolower($name, 'UTF-8');
        $fee = $feeById[$id] ?? ($feeByName[$key] ?? (int)$lvl['fee']);
        if ($fee > 0) {
            $out[] = [
                'id' => $id,
                'name' => $name,
                'fee' => $fee,
            ];
        }
    }
    return $out;
}

/**
 * Atomically apply a VERIFIED Zibal payment to ghazali1_Acc (students + receipts).
 * Called ONLY after /v1/verify confirms result=100 (or 201), status=1, and exact Rial amount.
 *
 * @return array ['ok' => bool, 'acc_student_id' => int, 'acc_receipt_id' => int, 'new_debt' => int, 'new_status' => string, 'error' => string]
 */
function zibal_apply_payment_to_accounting(array $tx, array $panel_user, string $ref_number): array
{
    $acc = accounting_pdo();
    $amount_toman = (int)$tx['amount_toman'];
    $acc_term_id = trim((string)$tx['acc_term_id']);
    $acc_student_id = (int)($tx['acc_student_id'] ?? 0);
    $student_code = trim((string)$tx['student_code']);
    $track_id = (string)($tx['track_id'] ?? '');
    $jalali_date = zibal_today_jalali();
    $note = mb_substr(
        'پرداخت آنلاین زیبال | کدرهگیری: ' . $ref_number . ' | trackId: ' . $track_id,
        0,
        190,
        'UTF-8'
    );

    $acc->beginTransaction();
    try {
        $target_row = null;

        // 1. Lock existing row by acc_student_id if provided
        if ($acc_student_id > 0) {
            $st = $acc->prepare("SELECT * FROM students WHERE id = ? LIMIT 1 FOR UPDATE");
            $st->execute([$acc_student_id]);
            $target_row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        // 2. Fallback: check if a row for (studentCode, termId) already exists (prevents duplicates!)
        if (!$target_row && $student_code !== '' && $acc_term_id !== '') {
            $st = $acc->prepare("SELECT * FROM students WHERE studentCode = ? AND termId = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $st->execute([$student_code, $acc_term_id]);
            $target_row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($target_row) {
            // Update existing student row cleanly
            $acc_student_id = (int)$target_row['id'];
            $total_payable = (int)$target_row['totalPayable'];
            $old_paid = (int)$target_row['amountPaid'];
            $new_paid = $old_paid + $amount_toman;
            $new_debt = max(0, $total_payable - $new_paid);
            $new_status = accounting_status_from_amounts($total_payable, $new_paid);

            $upd = $acc->prepare("
                UPDATE students
                SET amountPaid = ?, debt = ?, status = ?
                WHERE id = ?
            ");
            $upd->execute([$new_paid, $new_debt, $new_status, $acc_student_id]);
        } else {
            // New upcoming-term registration (ONLY created now that payment is 100% verified!)
            $full_name = trim((string)($panel_user['full_name'] ?? ''));
            $parts = preg_split('/\s+/u', $full_name, 2);
            $first_name = trim((string)($parts[0] ?? $student_code));
            $last_name = trim((string)($parts[1] ?? ''));
            $phone = trim((string)($panel_user['phone'] ?? ''));
            $level_name = trim((string)($tx['level_name'] ?? ''));
            $class_type = trim((string)($tx['class_type'] ?? 'حضوری'));
            $new_debt = 0;
            $new_status = 'paid';

            $ins = $acc->prepare("
                INSERT INTO students (
                    termId, firstName, lastName, level, phone, classType,
                    totalPayable, amountPaid, debt, status, studentCode
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'paid', ?)
            ");
            $ins->execute([
                $acc_term_id,
                $first_name,
                $last_name,
                $level_name,
                $phone,
                $class_type,
                $amount_toman,
                $amount_toman,
                $student_code,
            ]);
            $acc_student_id = (int)$acc->lastInsertId();
        }

        // Insert official receipt row into ghazali1_Acc.receipts
        $ins_r = $acc->prepare("
            INSERT INTO receipts (studentId, termId, paidAmount, date, note)
            VALUES (?, ?, ?, ?, ?)
        ");
        $ins_r->execute([
            (string)$acc_student_id,
            $acc_term_id,
            $amount_toman,
            $jalali_date,
            $note,
        ]);
        $acc_receipt_id = (int)$acc->lastInsertId();

        $acc->commit();

        zibal_notify_mattermost([
            'section' => (($tx['payment_type'] ?? '') === 'term_registration') ? 'ثبت‌نام آنلاین ترم (پنل دانش‌آموز)' : 'تسویه شهریه (پنل دانش‌آموز)',
            'payer' => trim((string)($panel_user['full_name'] ?? $student_code)),
            'code' => $student_code,
            'detail' => trim((string)($tx['level_name'] ?? '')) . (($tx['class_type'] ?? '') !== '' ? (' — ' . $tx['class_type']) : '') . ' (ترم ' . $acc_term_id . ')',
            'base_toman' => $amount_toman,
            'paid_rial' => (int)($tx['amount_rial'] ?? ($amount_toman * 10)),
            'track_id' => (string)($tx['track_id'] ?? ''),
            'ref_number' => $ref_number,
            'card_number' => (string)($tx['card_number'] ?? ''),
            'new_debt' => $new_debt,
        ]);

        return [
            'ok' => true,
            'acc_student_id' => $acc_student_id,
            'acc_receipt_id' => $acc_receipt_id,
            'new_debt' => $new_debt,
            'new_status' => $new_status,
            'error' => '',
        ];
    } catch (Throwable $e) {
        if ($acc->inTransaction()) {
            $acc->rollBack();
        }
        if (function_exists('ghazal_error_report')) {
            ghazal_error_report('ZIBAL-ACC-APPLY', 'خطا در ثبت پرداخت تاییدشده در دیتابیس حسابداری', $e->getMessage());
        }
        return [
            'ok' => false,
            'acc_student_id' => $acc_student_id,
            'acc_receipt_id' => 0,
            'new_debt' => 0,
            'new_status' => '',
            'error' => $e->getMessage(),
        ];
    }
}
