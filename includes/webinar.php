<?php
/**
 * Public webinar registration → Zibal → AloCom account → SMS credentials.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/zibal.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/alocom.php';
require_once __DIR__ . '/alocom-access.php';
if (!function_exists('rollcall_normalize_phone') && is_file(__DIR__ . '/rollcall.php')) {
    require_once __DIR__ . '/rollcall.php';
}

function webinar_config(?string $slug = null): array
{
    static $cfg = null;
    if ($cfg === null) {
        $path = __DIR__ . '/webinar-config.php';
        $loaded = is_file($path) ? require $path : [];
        $cfg = is_array($loaded) ? $loaded : [];
    }
    if ($slug !== null && $slug !== '' && ($cfg['slug'] ?? '') !== $slug) {
        throw new Exception('وبینار پیدا نشد.');
    }
    return $cfg;
}

function webinar_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS webinar_registrations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(64) NOT NULL,
            token CHAR(32) NOT NULL,
            first_name VARCHAR(100) NOT NULL DEFAULT '',
            last_name VARCHAR(100) NOT NULL DEFAULT '',
            phone VARCHAR(20) NOT NULL DEFAULT '',
            national_id VARCHAR(20) NOT NULL DEFAULT '',
            birth_date VARCHAR(32) NOT NULL DEFAULT '',
            teaching_years INT NOT NULL DEFAULT 0,
            age_group VARCHAR(64) NOT NULL DEFAULT '',
            referral VARCHAR(255) NULL DEFAULT NULL,
            amount_toman INT NOT NULL DEFAULT 0,
            amount_rial INT NOT NULL DEFAULT 0,
            status ENUM('draft','ready','pending_pay','paid','fulfilled','failed','cancelled') NOT NULL DEFAULT 'draft',
            track_id BIGINT NULL DEFAULT NULL,
            ref_number VARCHAR(64) NULL DEFAULT NULL,
            alocom_user_id INT NULL DEFAULT NULL,
            alocom_username VARCHAR(64) NULL DEFAULT NULL,
            alocom_password VARCHAR(64) NULL DEFAULT NULL,
            sms_sent_at DATETIME NULL DEFAULT NULL,
            error_message VARCHAR(500) NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            paid_at DATETIME NULL DEFAULT NULL,
            fulfilled_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_webinar_token (token),
            KEY idx_webinar_phone (phone),
            KEY idx_webinar_status (slug, status),
            KEY idx_webinar_track (track_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    // Widen age_group for multi-select (child,teen,adult).
    try {
        $pdo->exec("ALTER TABLE webinar_registrations MODIFY age_group VARCHAR(64) NOT NULL DEFAULT ''");
    } catch (Throwable $e) {
        // ignore if already applied / no permission
    }
    foreach ([
        "ALTER TABLE webinar_registrations ADD COLUMN discount_code VARCHAR(32) NULL DEFAULT NULL",
        "ALTER TABLE webinar_registrations ADD COLUMN discount_percent INT NOT NULL DEFAULT 0",
        "ALTER TABLE webinar_registrations ADD KEY idx_webinar_discount (slug, discount_code, status)",
    ] as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            // already exists / no permission
        }
    }
    $done = true;
}

function webinar_new_token(): string
{
    return bin2hex(random_bytes(16));
}

function webinar_age_groups(): array
{
    return [
        'child' => 'کودک',
        'teen' => 'نوجوان',
        'adult' => 'بزرگسال',
    ];
}

/**
 * Normalize age-group input (array or comma/JSON string) to known keys, stable order.
 *
 * @param mixed $input
 * @return list<string>
 */
function webinar_normalize_age_groups($input): array
{
    $allowed = webinar_age_groups();
    $raw = [];
    if (is_array($input)) {
        $raw = $input;
    } else {
        $s = trim((string)$input);
        if ($s === '') {
            return [];
        }
        if ($s[0] === '[') {
            $decoded = json_decode($s, true);
            $raw = is_array($decoded) ? $decoded : [];
        } else {
            $raw = preg_split('/\s*,\s*/', $s) ?: [];
        }
    }
    $picked = [];
    foreach ($raw as $item) {
        $key = trim((string)$item);
        if ($key !== '' && isset($allowed[$key]) && !in_array($key, $picked, true)) {
            $picked[] = $key;
        }
    }
    $ordered = [];
    foreach (array_keys($allowed) as $key) {
        if (in_array($key, $picked, true)) {
            $ordered[] = $key;
        }
    }
    return $ordered;
}

function webinar_age_groups_store(array $keys): string
{
    return implode(',', webinar_normalize_age_groups($keys));
}

function webinar_age_groups_label(string $stored): string
{
    $groups = webinar_age_groups();
    $labels = [];
    foreach (webinar_normalize_age_groups($stored) as $key) {
        $labels[] = $groups[$key];
    }
    return implode('، ', $labels);
}

function webinar_normalize_phone(string $phone): string
{
    if (function_exists('rollcall_normalize_phone')) {
        $n = rollcall_normalize_phone($phone);
        if ($n !== '') {
            return $n;
        }
    }
    $digits = preg_replace('/\D+/', '', $phone);
    if (str_starts_with($digits, '98') && strlen($digits) === 12) {
        $digits = '0' . substr($digits, 2);
    }
    if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
        $digits = '0' . $digits;
    }
    return $digits;
}

function webinar_valid_phone(string $phone): bool
{
    return (bool)preg_match('/^09\d{9}$/', $phone);
}

function webinar_valid_national_id(string $code): bool
{
    $code = preg_replace('/\D+/', '', $code);
    if (!preg_match('/^\d{10}$/', $code)) {
        return false;
    }
    if (preg_match('/^(\d)\1{9}$/', $code)) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $sum += (int)$code[$i] * (10 - $i);
    }
    $r = $sum % 11;
    $check = (int)$code[9];
    return ($r < 2 && $check === $r) || ($r >= 2 && $check === 11 - $r);
}

function webinar_price_meta(?array $cfg = null): array
{
    $cfg = $cfg ?: webinar_config();
    $amount = max(0, (int)($cfg['amount_toman'] ?? 0));
    $list = max($amount, (int)($cfg['list_price_toman'] ?? 0));
    return [
        'list_price_toman' => $list,
        'amount_toman' => $amount,
        'list_price_label' => function_exists('zibal_format_toman') ? zibal_format_toman($list) : number_format($list) . ' تومان',
        'amount_label' => function_exists('zibal_format_toman') ? zibal_format_toman($amount) : number_format($amount) . ' تومان',
        'has_discount' => $list > $amount && $amount > 0,
    ];
}

function webinar_normalize_discount_code(string $code): string
{
    $code = trim($code);
    $code = preg_replace('/\s+/', '', $code) ?? '';
    return $code;
}

function webinar_discount_codes(?array $cfg = null): array
{
    $cfg = $cfg ?: webinar_config();
    $raw = $cfg['discount_codes'] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $key => $def) {
        if (!is_array($def)) {
            continue;
        }
        $code = webinar_normalize_discount_code((string)$key);
        if ($code === '') {
            continue;
        }
        $out[strtoupper($code)] = [
            'code' => $code,
            'percent' => max(0, min(100, (int)($def['percent'] ?? 0))),
            'capacity' => max(0, (int)($def['capacity'] ?? 0)),
        ];
    }
    return $out;
}

function webinar_find_discount_code(?array $cfg, string $code): ?array
{
    $code = webinar_normalize_discount_code($code);
    if ($code === '') {
        return null;
    }
    $all = webinar_discount_codes($cfg);
    return $all[strtoupper($code)] ?? null;
}

function webinar_discount_usage_count(PDO $pdo, string $slug, string $code): int
{
    webinar_ensure_schema($pdo);
    $code = webinar_normalize_discount_code($code);
    if ($code === '') {
        return 0;
    }
    $st = $pdo->prepare("
        SELECT COUNT(*) FROM webinar_registrations
        WHERE slug = ?
          AND discount_code = ?
          AND status IN ('pending_pay', 'paid', 'fulfilled')
    ");
    $st->execute([$slug, $code]);
    return (int)$st->fetchColumn();
}

/**
 * Price after promo. Percent is taken off list_price_toman (fallback: amount_toman).
 */
function webinar_price_for_discount(?array $cfg, array $def): array
{
    $cfg = $cfg ?: webinar_config();
    $baseMeta = webinar_price_meta($cfg);
    $list = (int)$baseMeta['list_price_toman'];
    $base = $list > 0 ? $list : (int)$baseMeta['amount_toman'];
    $percent = (int)($def['percent'] ?? 0);
    $amount = (int)round($base * (100 - $percent) / 100);
    $amount = max(1000, $amount);
    return [
        'list_price_toman' => $list,
        'amount_toman' => $amount,
        'list_price_label' => function_exists('zibal_format_toman') ? zibal_format_toman($list) : number_format($list) . ' تومان',
        'amount_label' => function_exists('zibal_format_toman') ? zibal_format_toman($amount) : number_format($amount) . ' تومان',
        'has_discount' => $list > $amount,
        'discount_code' => (string)($def['code'] ?? ''),
        'discount_percent' => $percent,
        'capacity' => (int)($def['capacity'] ?? 0),
    ];
}

function webinar_registration_amount(array $row, ?array $cfg = null): int
{
    if ($cfg === null) {
        $slug = trim((string)($row['slug'] ?? ''));
        $cfg = $slug !== '' ? webinar_config($slug) : webinar_config();
    }
    $code = webinar_normalize_discount_code((string)($row['discount_code'] ?? ''));
    if ($code !== '') {
        $def = webinar_find_discount_code($cfg, $code);
        if ($def) {
            return (int)webinar_price_for_discount($cfg, $def)['amount_toman'];
        }
    }
    $fromRow = (int)($row['amount_toman'] ?? 0);
    if ($fromRow >= 1000) {
        return $fromRow;
    }
    return max(1000, (int)($cfg['amount_toman'] ?? 0));
}

function webinar_public_fields(array $row): array
{
    $ag = (string)($row['age_group'] ?? '');
    $age_keys = webinar_normalize_age_groups($ag);
    $cfg = webinar_config();
    $price = webinar_price_meta($cfg);
    $code = webinar_normalize_discount_code((string)($row['discount_code'] ?? ''));
    $percent = (int)($row['discount_percent'] ?? 0);
    $amount = webinar_registration_amount($row, $cfg);
    $list = (int)$price['list_price_toman'];
    if ($code !== '') {
        $def = webinar_find_discount_code($cfg, $code);
        if ($def) {
            $priced = webinar_price_for_discount($cfg, $def);
            $amount = (int)$priced['amount_toman'];
            $percent = (int)$priced['discount_percent'];
            $list = (int)$priced['list_price_toman'];
        }
    }
    return [
        'token' => (string)($row['token'] ?? ''),
        'first_name' => (string)($row['first_name'] ?? ''),
        'last_name' => (string)($row['last_name'] ?? ''),
        'phone' => (string)($row['phone'] ?? ''),
        'national_id' => (string)($row['national_id'] ?? ''),
        'birth_date' => (string)($row['birth_date'] ?? ''),
        'teaching_years' => (int)($row['teaching_years'] ?? 0),
        'age_group' => webinar_age_groups_store($age_keys),
        'age_groups' => $age_keys,
        'age_group_label' => webinar_age_groups_label($ag),
        'referral' => (string)($row['referral'] ?? ''),
        'amount_toman' => $amount,
        'amount_label' => function_exists('zibal_format_toman')
            ? zibal_format_toman($amount)
            : number_format($amount) . ' تومان',
        'list_price_toman' => $list,
        'list_price_label' => function_exists('zibal_format_toman')
            ? zibal_format_toman($list)
            : number_format($list) . ' تومان',
        'has_discount' => $list > $amount && $amount > 0,
        'discount_code' => $code,
        'discount_percent' => $percent,
        'status' => (string)($row['status'] ?? 'draft'),
        'alocom_username' => (string)($row['alocom_username'] ?? ''),
        'alocom_link' => (string)($cfg['alocom_link'] ?? ''),
    ];
}

function webinar_find_by_token(PDO $pdo, string $token): ?array
{
    webinar_ensure_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM webinar_registrations WHERE token = ? LIMIT 1');
    $st->execute([$token]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function webinar_create_draft(PDO $pdo, string $slug): array
{
    webinar_ensure_schema($pdo);
    $cfg = webinar_config($slug);
    $token = webinar_new_token();
    $amount = max(0, (int)($cfg['amount_toman'] ?? 0));
    $pdo->prepare("
        INSERT INTO webinar_registrations (slug, token, amount_toman, amount_rial, status)
        VALUES (?, ?, ?, ?, 'draft')
    ")->execute([$slug, $token, $amount, $amount * 10]);
    return webinar_find_by_token($pdo, $token);
}

function webinar_validate_payload(array $input): array
{
    $first = trim((string)($input['first_name'] ?? ''));
    $last = trim((string)($input['last_name'] ?? ''));
    $phone = webinar_normalize_phone((string)($input['phone'] ?? ''));
    $nid = preg_replace('/\D+/', '', (string)($input['national_id'] ?? ''));
    $birth = trim((string)($input['birth_date'] ?? ''));
    $years = (int)($input['teaching_years'] ?? -1);
    $ageRaw = $input['age_groups'] ?? ($input['age_group'] ?? []);
    $ageKeys = webinar_normalize_age_groups($ageRaw);
    $referral = trim((string)($input['referral'] ?? ''));

    if ($first === '' || mb_strlen($first) < 2) {
        throw new Exception('نام را درست وارد کنید.');
    }
    if ($last === '' || mb_strlen($last) < 2) {
        throw new Exception('نام خانوادگی را درست وارد کنید.');
    }
    if (!webinar_valid_phone($phone)) {
        throw new Exception('شماره موبایل باید ۱۱ رقم و با ۰۹ شروع شود.');
    }
    if (!webinar_valid_national_id($nid)) {
        throw new Exception('کد ملی معتبر نیست.');
    }
    if (!preg_match('/^\d{4}\/\d{1,2}\/\d{1,2}$/', $birth)) {
        throw new Exception('تاریخ تولد را کامل انتخاب کنید.');
    }
    if ($years < 0 || $years > 60) {
        throw new Exception('سابقه تدریس را به سال وارد کنید (۰ تا ۶۰).');
    }
    if ($ageKeys === []) {
        throw new Exception('حداقل یک گروه سنی را انتخاب کنید.');
    }
    if (mb_strlen($referral) > 240) {
        throw new Exception('متن آشنایی خیلی طولانی است.');
    }

    return [
        'first_name' => $first,
        'last_name' => $last,
        'phone' => $phone,
        'national_id' => $nid,
        'birth_date' => $birth,
        'teaching_years' => $years,
        'age_group' => webinar_age_groups_store($ageKeys),
        'referral' => $referral !== '' ? $referral : null,
    ];
}

function webinar_save_registration(PDO $pdo, string $token, array $input): array
{
    $row = webinar_find_by_token($pdo, $token);
    if (!$row) {
        throw new Exception('جلسه ثبت‌نام منقضی شده؛ صفحه را تازه کنید.');
    }
    if (in_array($row['status'], ['paid', 'fulfilled', 'pending_pay'], true)) {
        throw new Exception('این ثبت‌نام قابل ویرایش نیست.');
    }
    $data = webinar_validate_payload($input);
    $cfg = webinar_config((string)$row['slug']);
    $discountCode = webinar_normalize_discount_code((string)($row['discount_code'] ?? ''));
    $discountPercent = (int)($row['discount_percent'] ?? 0);
    $inputCode = webinar_normalize_discount_code((string)($input['discount_code'] ?? ''));
    if ($inputCode !== '') {
        $applied = webinar_resolve_discount_for_apply($pdo, $cfg, (string)$row['slug'], $inputCode, (int)$row['id']);
        $discountCode = $applied['code'];
        $discountPercent = $applied['percent'];
        $amount = $applied['amount_toman'];
    } elseif ($discountCode !== '') {
        $def = webinar_find_discount_code($cfg, $discountCode);
        if (!$def) {
            $discountCode = '';
            $discountPercent = 0;
            $amount = max(1000, (int)($cfg['amount_toman'] ?? 0));
        } else {
            $amount = (int)webinar_price_for_discount($cfg, $def)['amount_toman'];
            $discountPercent = (int)$def['percent'];
        }
    } else {
        $amount = max(1000, (int)($cfg['amount_toman'] ?? 0));
    }

    $pdo->prepare("
        UPDATE webinar_registrations
        SET first_name = ?, last_name = ?, phone = ?, national_id = ?, birth_date = ?,
            teaching_years = ?, age_group = ?, referral = ?,
            amount_toman = ?, amount_rial = ?,
            discount_code = ?, discount_percent = ?,
            status = 'ready', error_message = NULL
        WHERE id = ? AND status IN ('draft','ready','failed','cancelled')
    ")->execute([
        $data['first_name'],
        $data['last_name'],
        $data['phone'],
        $data['national_id'],
        $data['birth_date'],
        $data['teaching_years'],
        $data['age_group'],
        $data['referral'],
        $amount,
        $amount * 10,
        $discountCode !== '' ? $discountCode : null,
        $discountPercent,
        (int)$row['id'],
    ]);

    return webinar_find_by_token($pdo, $token);
}

/**
 * @return array{code:string,percent:int,amount_toman:int,capacity:int,used:int,remaining:int}
 */
function webinar_resolve_discount_for_apply(PDO $pdo, array $cfg, string $slug, string $code, int $ignoreId = 0): array
{
    $def = webinar_find_discount_code($cfg, $code);
    if (!$def) {
        throw new Exception('کد تخفیف معتبر نیست.');
    }
    if ((int)$def['percent'] <= 0) {
        throw new Exception('کد تخفیف معتبر نیست.');
    }
    $used = webinar_discount_usage_count($pdo, $slug, $def['code']);
    // Ignore current row if it already reserved this code in a committed status (re-apply).
    if ($ignoreId > 0) {
        $st = $pdo->prepare("
            SELECT status, discount_code FROM webinar_registrations WHERE id = ? LIMIT 1
        ");
        $st->execute([$ignoreId]);
        $mine = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (
            $mine
            && strcasecmp((string)($mine['discount_code'] ?? ''), $def['code']) === 0
            && in_array((string)($mine['status'] ?? ''), ['pending_pay', 'paid', 'fulfilled'], true)
        ) {
            $used = max(0, $used - 1);
        }
    }
    $capacity = (int)$def['capacity'];
    if ($capacity > 0 && $used >= $capacity) {
        throw new Exception('ظرفیت این کد تخفیف تکمیل شده است.');
    }
    $priced = webinar_price_for_discount($cfg, $def);
    return [
        'code' => $def['code'],
        'percent' => (int)$def['percent'],
        'amount_toman' => (int)$priced['amount_toman'],
        'capacity' => $capacity,
        'used' => $used,
        'remaining' => $capacity > 0 ? max(0, $capacity - $used) : 0,
    ];
}

function webinar_apply_discount_code(PDO $pdo, string $token, string $code): array
{
    $row = webinar_find_by_token($pdo, $token);
    if (!$row) {
        throw new Exception('جلسه ثبت‌نام منقضی شده؛ صفحه را تازه کنید.');
    }
    if (in_array($row['status'], ['paid', 'fulfilled'], true)) {
        throw new Exception('این ثبت‌نام قابل ویرایش نیست.');
    }
    if ($row['status'] === 'pending_pay') {
        throw new Exception('پرداخت در جریان است؛ کد را قبل از رفتن به درگاه اعمال کنید.');
    }
    $cfg = webinar_config((string)$row['slug']);
    $code = webinar_normalize_discount_code($code);
    if ($code === '') {
        // Clear promo → restore sale price.
        $amount = max(1000, (int)($cfg['amount_toman'] ?? 0));
        $pdo->prepare("
            UPDATE webinar_registrations
            SET discount_code = NULL, discount_percent = 0,
                amount_toman = ?, amount_rial = ?, error_message = NULL
            WHERE id = ? AND status IN ('draft','ready','failed','cancelled')
        ")->execute([$amount, $amount * 10, (int)$row['id']]);
        return webinar_find_by_token($pdo, $token);
    }

    $applied = webinar_resolve_discount_for_apply($pdo, $cfg, (string)$row['slug'], $code, (int)$row['id']);
    $pdo->prepare("
        UPDATE webinar_registrations
        SET discount_code = ?, discount_percent = ?,
            amount_toman = ?, amount_rial = ?, error_message = NULL,
            status = IF(status = 'draft', 'draft', status)
        WHERE id = ? AND status IN ('draft','ready','failed','cancelled')
    ")->execute([
        $applied['code'],
        $applied['percent'],
        $applied['amount_toman'],
        $applied['amount_toman'] * 10,
        (int)$row['id'],
    ]);
    return webinar_find_by_token($pdo, $token);
}

function webinar_alocom_username(array $row): string
{
    $phone = webinar_normalize_phone((string)($row['phone'] ?? ''));
    $base = $phone !== '' ? ltrim($phone, '0') : preg_replace('/\D+/', '', (string)($row['national_id'] ?? ''));
    $base = alocom_readable_username($base);
    if ($base === '' || strlen($base) < 5) {
        $base = 'wb' . substr(md5((string)($row['token'] ?? microtime())), 0, 8);
    }
    return $base;
}

function webinar_start_payment(PDO $pdo, string $token): array
{
    $row = webinar_find_by_token($pdo, $token);
    if (!$row) {
        throw new Exception('ثبت‌نام پیدا نشد.');
    }
    if (in_array($row['status'], ['paid', 'fulfilled'], true)) {
        throw new Exception('پرداخت این ثبت‌نام قبلاً انجام شده است.');
    }
    if ($row['status'] !== 'ready' && $row['status'] !== 'failed' && $row['status'] !== 'cancelled' && $row['status'] !== 'pending_pay') {
        throw new Exception('ابتدا فرم را کامل کنید.');
    }
    $cfg = webinar_config((string)$row['slug']);
    // Re-check promo capacity right before gateway (avoid overselling the 70 seats).
    $code = webinar_normalize_discount_code((string)($row['discount_code'] ?? ''));
    if ($code !== '') {
        $applied = webinar_resolve_discount_for_apply($pdo, $cfg, (string)$row['slug'], $code, (int)$row['id']);
        if ((int)$row['amount_toman'] !== (int)$applied['amount_toman'] || (int)($row['discount_percent'] ?? 0) !== (int)$applied['percent']) {
            $pdo->prepare("
                UPDATE webinar_registrations
                SET amount_toman = ?, amount_rial = ?, discount_percent = ?
                WHERE id = ?
            ")->execute([
                $applied['amount_toman'],
                $applied['amount_toman'] * 10,
                $applied['percent'],
                (int)$row['id'],
            ]);
            $row = webinar_find_by_token($pdo, $token) ?: $row;
        }
    }
    $amount_toman = max(1000, (int)$row['amount_toman']);
    $fee = zibal_calc_gateway_fee_tomans($amount_toman);
    $total_toman = $amount_toman + $fee;
    $amount_rial = $total_toman * 10;
    $callback = rtrim((string)$cfg['callback_url'], '?') . '?token=' . urlencode($token);
    $order_id = 'wb-' . (int)$row['id'] . '-' . substr($token, 0, 8);
    $desc = 'وبینار ' . (string)($cfg['title'] ?? 'Inside The Book') . ' — ' . $row['first_name'] . ' ' . $row['last_name'];

    $res = zibal_request($amount_rial, $callback, $order_id, $desc, (string)$row['phone']);
    if (empty($res['ok']) || empty($res['trackId'])) {
        $msg = !empty($res['result']) ? zibal_result_message((int)$res['result']) : (string)($res['error'] ?? 'خطا در اتصال به درگاه');
        $pdo->prepare("UPDATE webinar_registrations SET status = 'failed', error_message = ? WHERE id = ?")
            ->execute([mb_substr($msg, 0, 480), (int)$row['id']]);
        throw new Exception($msg);
    }

    $track = (int)$res['trackId'];
    $pdo->prepare("
        UPDATE webinar_registrations
        SET status = 'pending_pay', track_id = ?, amount_rial = ?, error_message = NULL
        WHERE id = ?
    ")->execute([$track, $amount_rial, (int)$row['id']]);

    return [
        'track_id' => $track,
        'start_url' => zibal_start_url($track),
        'amount_toman' => $amount_toman,
        'fee_toman' => $fee,
        'total_toman' => $total_toman,
    ];
}

function webinar_send_credentials_sms(array $row, string $username, string $password, string $room_link): array
{
    $phone = webinar_normalize_phone((string)($row['phone'] ?? ''));
    $name = trim((string)($row['first_name'] ?? ''));
    $text = "{$name} عزیز، ثبت‌نام وبینار Inside The Book تایید شد.\n"
        . "ورود الوکام:\n"
        . "یوزرنیم: {$username}\n"
        . "رمز: {$password}\n"
        . "لینک اتاق:\n{$room_link}\n"
        . "LearnMax Academy";
    return sms_send_once($phone, $text);
}

function webinar_fulfill(PDO $pdo, array $row, string $ref_number = ''): array
{
    $cfg = webinar_config((string)$row['slug']);
    $event_id = (int)($cfg['alocom_event_id'] ?? 0);
    if ($event_id <= 0) {
        throw new Exception('شناسه اتاق الوکام تنظیم نشده است.');
    }

    $username = webinar_alocom_username($row);
    $password = alocom_readable_password($username);
    $full_name = trim($row['first_name'] . ' ' . $row['last_name']);
    $fake_student = [
        'id' => 0,
        'username' => $username,
        'full_name' => $full_name,
        'phone' => $row['phone'],
    ];

    // Create / update AloCom user without requiring a panel users row.
    $existing = alocom_find_user_by_username($username);
    if ($existing && alocom_is_staff_username($existing['username'] ?? '')) {
        $existing = null;
        $username = 'wb' . substr(preg_replace('/\D+/', '', (string)$row['national_id']), -8);
        $username = alocom_readable_username($username);
        $password = alocom_readable_password($username);
        $existing = alocom_find_user_by_username($username);
    }

    if ($existing) {
        $alocom_id = (int)$existing['id'];
        try {
            alocom_request('PATCH', '/api/v1/agents/users/' . $alocom_id, [
                'name' => (string)$row['first_name'],
                'surname' => (string)$row['last_name'],
                'username' => $username,
                'status' => 1,
                'cellphone' => (string)$row['phone'],
            ]);
        } catch (Exception $e) {
            alocom_log('webinar patch user: ' . $e->getMessage());
        }
        try {
            alocom_set_password($alocom_id, $password);
        } catch (Exception $e) {
            alocom_log('webinar set password: ' . $e->getMessage());
        }
    } else {
        alocom_request('POST', '/api/v1/agents/users', [
            'name' => (string)$row['first_name'],
            'surname' => (string)$row['last_name'],
            'username' => $username,
            'password' => $password,
            'status' => 1,
            'cellphone' => (string)$row['phone'],
        ]);
        alocom_all_users_invalidate();
        $fresh = alocom_find_user_by_username($username);
        $alocom_id = $fresh ? (int)$fresh['id'] : 0;
        if ($alocom_id <= 0) {
            throw new Exception('ساخت کاربر الوکام ناموفق بود.');
        }
    }

    // Prefer webinar enroll-with-token (docs): returns personal enter link when available.
    $room_link = (string)($cfg['alocom_link'] ?? '');
    try {
        $enroll = alocom_enroll_user_with_token($event_id, [
            'id' => $alocom_id,
            'alocom_id' => $alocom_id,
            'username' => $username,
            'full_name' => $full_name,
        ], 'participant');
        if (is_array($enroll)) {
            foreach (['link', 'alocom_link', 'enter_link', 'url'] as $k) {
                if (!empty($enroll[$k]) && is_string($enroll[$k])) {
                    $room_link = $enroll[$k];
                    break;
                }
            }
            if (!empty($enroll['data']) && is_array($enroll['data'])) {
                foreach (['link', 'alocom_link', 'enter_link', 'url'] as $k) {
                    if (!empty($enroll['data'][$k]) && is_string($enroll['data'][$k])) {
                        $room_link = $enroll['data'][$k];
                        break;
                    }
                }
            }
        }
    } catch (Exception $e) {
        alocom_log('webinar enroll-token: ' . $e->getMessage());
        alocom_add_event_users($event_id, [
            ['userid' => $alocom_id, 'role' => 'participant'],
        ]);
    }

    $sms = webinar_send_credentials_sms($row, $username, $password, $room_link);
    $sms_ok = !empty($sms['ok']);

    $pdo->prepare("
        UPDATE webinar_registrations
        SET status = 'fulfilled',
            ref_number = COALESCE(NULLIF(?, ''), ref_number),
            alocom_user_id = ?,
            alocom_username = ?,
            alocom_password = ?,
            sms_sent_at = IF(?, NOW(), sms_sent_at),
            fulfilled_at = NOW(),
            error_message = ?
        WHERE id = ?
    ")->execute([
        $ref_number,
        $alocom_id,
        $username,
        $password,
        $sms_ok ? 1 : 0,
        $sms_ok ? null : mb_substr('پرداخت شد؛ ارسال پیامک ناموفق بود.', 0, 480),
        (int)$row['id'],
    ]);

    return [
        'alocom_user_id' => $alocom_id,
        'username' => $username,
        'password' => $password,
        'room_link' => $room_link,
        'sms_ok' => $sms_ok,
    ];
}

function webinar_handle_callback(PDO $pdo, string $token, $track_id, $success, $status): array
{
    $row = webinar_find_by_token($pdo, $token);
    if (!$row) {
        throw new Exception('ثبت‌نام پیدا نشد.');
    }
    if ($row['status'] === 'fulfilled') {
        return ['ok' => true, 'already' => true, 'row' => $row];
    }

    $track_id = (int)($track_id ?: ($row['track_id'] ?? 0));
    if ($track_id <= 0) {
        throw new Exception('شناسه پیگیری پرداخت نامعتبر است.');
    }

    $cb_ok = ((string)$success === '1' || (int)$success === 1);
    $cb_status = (int)$status;
    if (!$cb_ok || !in_array($cb_status, [1, 2], true)) {
        $pdo->prepare("UPDATE webinar_registrations SET status = 'failed', error_message = ? WHERE id = ?")
            ->execute([zibal_status_message($cb_status), (int)$row['id']]);
        return ['ok' => false, 'message' => zibal_status_message($cb_status), 'row' => webinar_find_by_token($pdo, $token)];
    }

    $ver = zibal_verify($track_id);
    $vr = (int)($ver['result'] ?? 0);
    $vs = (int)($ver['status'] ?? 0);
    $va = (int)($ver['amount'] ?? 0);
    $expected = (int)$row['amount_rial'];
    if (empty($ver['ok']) || !($vr === 100 || $vr === 201) || $vs !== 1 || !zibal_amount_matches($va, $expected)) {
        $msg = !empty($ver['result']) ? zibal_result_message($vr) : 'تایید پرداخت ناموفق بود.';
        $pdo->prepare("UPDATE webinar_registrations SET status = 'failed', error_message = ? WHERE id = ?")
            ->execute([mb_substr($msg, 0, 480), (int)$row['id']]);
        return ['ok' => false, 'message' => $msg, 'row' => webinar_find_by_token($pdo, $token)];
    }

    $ref = (string)($ver['refNumber'] ?? '');
    $pdo->prepare("UPDATE webinar_registrations SET status = 'paid', paid_at = NOW(), ref_number = ?, track_id = ? WHERE id = ?")
        ->execute([$ref, $track_id, (int)$row['id']]);
    $row = webinar_find_by_token($pdo, $token);

    try {
        $fulfill = webinar_fulfill($pdo, $row, $ref);
        $row = webinar_find_by_token($pdo, $token);
        return ['ok' => true, 'fulfill' => $fulfill, 'row' => $row];
    } catch (Throwable $e) {
        $pdo->prepare("UPDATE webinar_registrations SET status = 'paid', error_message = ? WHERE id = ?")
            ->execute([mb_substr('پرداخت شد؛ فعال‌سازی اتاق: ' . $e->getMessage(), 0, 480), (int)$row['id']]);
        if (function_exists('ghazal_error_report')) {
            ghazal_error_report('WEBINAR-FULFILL', 'فعال‌سازی وبینار بعد از پرداخت ناموفق بود.', $e->getMessage());
        }
        return ['ok' => false, 'paid' => true, 'message' => 'پرداخت موفق بود؛ فعال‌سازی دسترسی با خطا مواجه شد. پشتیبانی تماس می‌گیرد.', 'row' => webinar_find_by_token($pdo, $token)];
    }
}
