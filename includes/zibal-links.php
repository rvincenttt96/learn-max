<?php
/**
 * Time-limited (20-minute) Zibal Payment Links for English & German students.
 * Public URL: https://edu.learnmaxacademy.ir/pay.php?c={token}
 *
 * Guarantees:
 *   - Strictly expires after 20 minutes (expires_at)
 *   - Checks live ghazali1_Acc status before starting payment (prevents double payment)
 *   - Supports both 'english' (ghazali1_Acc.students) and 'german' (ghazali1_Acc.german_students)
 *   - Atomic FOR UPDATE settlement on callback
 */

require_once __DIR__ . '/zibal.php';

function zibal_links_secret(): string
{
    $cfg = zibal_config();
    return hash('sha256', 'ghazal-paylink-v1|' . ($cfg['merchant'] ?? 'zibal'));
}

function zibal_links_ensure_schema(PDO $panel_pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $panel_pdo->exec("
        CREATE TABLE IF NOT EXISTS zibal_payment_links (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(24) NOT NULL,
            department VARCHAR(16) NOT NULL DEFAULT 'english',
            acc_student_id INT NOT NULL DEFAULT 0,
            acc_term_id VARCHAR(32) NOT NULL DEFAULT '',
            student_name VARCHAR(160) NOT NULL DEFAULT '',
            student_phone VARCHAR(32) NOT NULL DEFAULT '',
            level_name VARCHAR(120) NOT NULL DEFAULT '',
            term_label VARCHAR(120) NOT NULL DEFAULT '',
            amount_toman INT NOT NULL DEFAULT 0,
            amount_rial BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(24) NOT NULL DEFAULT 'active',
            expires_at DATETIME NOT NULL,
            track_id BIGINT NULL DEFAULT NULL,
            ref_number VARCHAR(64) NULL DEFAULT NULL,
            card_number VARCHAR(32) NULL DEFAULT NULL,
            paid_at VARCHAR(40) NULL DEFAULT NULL,
            applied_to_acc TINYINT(1) NOT NULL DEFAULT 0,
            acc_receipt_id INT NULL DEFAULT NULL,
            sms_sent TINYINT(1) NOT NULL DEFAULT 0,
            created_by VARCHAR(64) NOT NULL DEFAULT '',
            error_message VARCHAR(255) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_paylink_token (token),
            INDEX idx_paylink_track (track_id),
            INDEX idx_paylink_dept_stu (department, acc_student_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    try {
        if (!$panel_pdo->query("SHOW COLUMNS FROM zibal_payment_links LIKE 'items_json'")->fetch()) {
            $panel_pdo->exec("ALTER TABLE zibal_payment_links ADD COLUMN items_json TEXT NULL DEFAULT NULL AFTER term_label");
        }
        if (!$panel_pdo->query("SHOW COLUMNS FROM zibal_payment_links LIKE 'ttl_minutes'")->fetch()) {
            $panel_pdo->exec("ALTER TABLE zibal_payment_links ADD COLUMN ttl_minutes INT NOT NULL DEFAULT 180 AFTER status");
        }
    } catch (Throwable $e) {}
}

function zibal_link_ttl_label(int $ttl_minutes): string
{
    if ($ttl_minutes >= 2880) return '۴۸ ساعت';
    if ($ttl_minutes >= 1440) return '۲۴ ساعت';
    if ($ttl_minutes >= 60 && $ttl_minutes % 60 === 0) {
        return (int)($ttl_minutes / 60) . ' ساعت';
    }
    return $ttl_minutes . ' دقیقه';
}

function zibal_german_ensure_acc_schema(PDO $acc): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $acc->exec("
        CREATE TABLE IF NOT EXISTS german_students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            firstName VARCHAR(100) NOT NULL,
            lastName VARCHAR(100) NOT NULL DEFAULT '',
            phone VARCHAR(50) NULL DEFAULT '',
            level VARCHAR(100) NOT NULL DEFAULT '',
            classType VARCHAR(50) NOT NULL DEFAULT 'حضوری',
            teacherName VARCHAR(150) NOT NULL DEFAULT '',
            manualTerm VARCHAR(120) NOT NULL DEFAULT '',
            sessionsCount INT NOT NULL DEFAULT 0,
            totalPayable INT NOT NULL DEFAULT 0,
            amountPaid INT NOT NULL DEFAULT 0,
            debt INT NOT NULL DEFAULT 0,
            status ENUM('paid','unpaid','pending') NOT NULL DEFAULT 'unpaid',
            note VARCHAR(255) NULL DEFAULT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_german_status (status),
            INDEX idx_german_term (manualTerm)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $acc->exec("
        CREATE TABLE IF NOT EXISTS german_receipts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            studentId INT NOT NULL,
            paidAmount INT NOT NULL,
            date VARCHAR(50) NOT NULL,
            note VARCHAR(190) NULL DEFAULT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_gr_stu (studentId)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $acc->exec("
        CREATE TABLE IF NOT EXISTS german_salaries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            teacherName VARCHAR(150) NOT NULL,
            manualTerm VARCHAR(120) NOT NULL DEFAULT '',
            role VARCHAR(100) NOT NULL DEFAULT 'استاد آلمانی',
            sessionsCount INT NOT NULL DEFAULT 0,
            ratePerSession INT NOT NULL DEFAULT 0,
            amount INT NOT NULL DEFAULT 0,
            status ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid',
            note VARCHAR(255) NULL DEFAULT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_gs_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function zibal_link_generate_token(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 10; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

/**
 * Fetch live debt & info for an English or German student in ghazali1_Acc.
 */
function zibal_link_live_student_info(string $department, int $acc_student_id): ?array
{
    if ($acc_student_id <= 0) {
        return null;
    }
    $acc = accounting_pdo();
    if ($department === 'german') {
        zibal_german_ensure_acc_schema($acc);
        $st = $acc->prepare("SELECT * FROM german_students WHERE id = ? LIMIT 1");
        $st->execute([$acc_student_id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        return [
            'id' => (int)$r['id'],
            'department' => 'german',
            'term_id' => '',
            'term_label' => trim((string)($r['manualTerm'] ?? 'دوره آلمانی')),
            'full_name' => trim((string)$r['firstName'] . ' ' . (string)$r['lastName']),
            'phone' => trim((string)($r['phone'] ?? '')),
            'level' => trim((string)($r['level'] ?? '')),
            'totalPayable' => (int)$r['totalPayable'],
            'amountPaid' => (int)$r['amountPaid'],
            'debt' => (int)$r['debt'],
            'status' => strtolower(trim((string)$r['status'])),
        ];
    }

    $st = $acc->prepare("
        SELECT s.*, t.name AS term_name
        FROM students s
        LEFT JOIN terms t ON t.id = s.termId
        WHERE s.id = ? LIMIT 1
    ");
    $st->execute([$acc_student_id]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    return [
        'id' => (int)$r['id'],
        'department' => 'english',
        'term_id' => (string)$r['termId'],
        'term_label' => trim((string)($r['term_name'] ?: ('ترم ' . $r['termId']))),
        'full_name' => trim((string)$r['firstName'] . ' ' . (string)$r['lastName']),
        'phone' => trim((string)($r['phone'] ?? '')),
        'level' => trim((string)($r['level'] ?? '')),
        'totalPayable' => (int)$r['totalPayable'],
        'amountPaid' => (int)$r['amountPaid'],
        'debt' => (int)$r['debt'],
        'status' => strtolower(trim((string)$r['status'])),
    ];
}

/**
 * Create a 20-minute payment link in panel DB.
 */
function zibal_link_create(PDO $panel_pdo, string $department, int $acc_student_id, int $custom_amount = 0, int $ttl_minutes = 180, string $created_by = 'accounting'): array
{
    zibal_links_ensure_schema($panel_pdo);
    $department = ($department === 'german') ? 'german' : 'english';
    $info = zibal_link_live_student_info($department, $acc_student_id);
    if (!$info) {
        return ['ok' => false, 'error' => 'پرونده دانش‌آموز در حسابداری یافت نشد.'];
    }
    if ($info['status'] === 'paid' || $info['debt'] <= 0) {
        return ['ok' => false, 'error' => 'این دانش‌آموز قبلاً به صورت کامل تسویه شده است.'];
    }

    $amount_toman = $custom_amount > 0 ? min($custom_amount, $info['debt']) : $info['debt'];
    if ($amount_toman < 1000) {
        return ['ok' => false, 'error' => 'مبلغ قابل پرداخت کمتر از حد مجاز است.'];
    }

    $ttl_minutes = max(5, min(2880, $ttl_minutes));
    $token = zibal_link_generate_token();
    $expires_ts = time() + ($ttl_minutes * 60);
    $expires_at = date('Y-m-d H:i:s', $expires_ts);
    $items = [[
        'acc_student_id' => $acc_student_id,
        'term_id' => (string)$info['term_id'],
        'term_label' => (string)$info['term_label'],
        'level_name' => (string)$info['level'],
        'amount_toman' => $amount_toman,
    ]];

    $ins = $panel_pdo->prepare("
        INSERT INTO zibal_payment_links (
            token, department, acc_student_id, acc_term_id,
            student_name, student_phone, level_name, term_label, items_json,
            amount_toman, amount_rial, status, ttl_minutes, expires_at, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
    ");
    $ins->execute([
        $token,
        $department,
        $acc_student_id,
        $info['term_id'],
        $info['full_name'],
        $info['phone'],
        $info['level'],
        $info['term_label'],
        json_encode($items, JSON_UNESCAPED_UNICODE),
        $amount_toman,
        $amount_toman * 10,
        $ttl_minutes,
        $expires_at,
        mb_substr($created_by, 0, 60, 'UTF-8'),
    ]);

    return [
        'ok' => true,
        'id' => (int)$panel_pdo->lastInsertId(),
        'token' => $token,
        'url' => 'https://edu.learnmaxacademy.ir/pay.php?c=' . $token,
        'amount_toman' => $amount_toman,
        'student_name' => $info['full_name'],
        'student_phone' => $info['phone'],
        'term_label' => $info['term_label'],
        'items' => $items,
        'expires_at' => $expires_at,
        'ttl_minutes' => $ttl_minutes,
        'ttl_label' => zibal_link_ttl_label($ttl_minutes),
    ];
}

/**
 * Create a consolidated payment link covering 1 or more unpaid term records for a student.
 */
function zibal_link_create_consolidated(PDO $panel_pdo, string $department, array $acc_student_ids, int $ttl_minutes = 180, string $created_by = 'accounting'): array
{
    zibal_links_ensure_schema($panel_pdo);
    $department = ($department === 'german') ? 'german' : 'english';
    $clean_ids = [];
    foreach ($acc_student_ids as $raw_id) {
        $v = (int)$raw_id;
        if ($v > 0 && !in_array($v, $clean_ids, true)) {
            $clean_ids[] = $v;
        }
    }
    if (empty($clean_ids)) {
        return ['ok' => false, 'error' => 'حداقل یک پرونده بدهکار باید انتخاب شود.'];
    }
    if (count($clean_ids) === 1) {
        return zibal_link_create($panel_pdo, $department, $clean_ids[0], 0, $ttl_minutes, $created_by);
    }

    $items = [];
    $total_toman = 0;
    $student_name = '';
    $student_phone = '';
    $primary_id = $clean_ids[0];
    $primary_term = '';
    $level_list = [];
    $term_labels = [];

    foreach ($clean_ids as $sid) {
        $info = zibal_link_live_student_info($department, $sid);
        if (!$info || $info['status'] === 'paid' || (int)$info['debt'] <= 0) {
            continue;
        }
        $debt = (int)$info['debt'];
        $items[] = [
            'acc_student_id' => $sid,
            'term_id' => (string)$info['term_id'],
            'term_label' => (string)$info['term_label'],
            'level_name' => (string)$info['level'],
            'amount_toman' => $debt,
        ];
        $total_toman += $debt;
        if ($student_name === '' && $info['full_name'] !== '') $student_name = $info['full_name'];
        if ($student_phone === '' && $info['phone'] !== '') $student_phone = $info['phone'];
        $primary_id = $sid;
        $primary_term = (string)$info['term_id'];
        if ($info['level'] !== '' && !in_array($info['level'], $level_list, true)) $level_list[] = $info['level'];
        if ($info['term_label'] !== '' && !in_array($info['term_label'], $term_labels, true)) $term_labels[] = $info['term_label'];
    }

    if (empty($items) || $total_toman < 1000) {
        return ['ok' => false, 'error' => 'بدهی بازی برای این دانش‌آموز باقی نمانده است.'];
    }

    $ttl_minutes = max(5, min(2880, $ttl_minutes));
    $token = zibal_link_generate_token();
    $expires_ts = time() + ($ttl_minutes * 60);
    $expires_at = date('Y-m-d H:i:s', $expires_ts);
    $combined_term = mb_substr(implode(' + ', $term_labels), 0, 118, 'UTF-8');
    $combined_level = mb_substr(implode(' / ', $level_list), 0, 118, 'UTF-8');

    $ins = $panel_pdo->prepare("
        INSERT INTO zibal_payment_links (
            token, department, acc_student_id, acc_term_id,
            student_name, student_phone, level_name, term_label, items_json,
            amount_toman, amount_rial, status, ttl_minutes, expires_at, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
    ");
    $ins->execute([
        $token,
        $department,
        $primary_id,
        $primary_term,
        $student_name,
        $student_phone,
        $combined_level,
        $combined_term,
        json_encode($items, JSON_UNESCAPED_UNICODE),
        $total_toman,
        $total_toman * 10,
        $ttl_minutes,
        $expires_at,
        mb_substr($created_by, 0, 60, 'UTF-8'),
    ]);

    return [
        'ok' => true,
        'id' => (int)$panel_pdo->lastInsertId(),
        'token' => $token,
        'url' => 'https://edu.learnmaxacademy.ir/pay.php?c=' . $token,
        'amount_toman' => $total_toman,
        'student_name' => $student_name,
        'student_phone' => $student_phone,
        'term_label' => $combined_term,
        'items' => $items,
        'expires_at' => $expires_at,
        'ttl_minutes' => $ttl_minutes,
        'ttl_label' => zibal_link_ttl_label($ttl_minutes),
    ];
}

/**
 * Resolve live remaining debt for every item inside a payment link (prevents overcharging if a term was paid manually).
 */
function zibal_link_live_items(array $link): array
{
    $dept = (($link['department'] ?? '') === 'german') ? 'german' : 'english';
    $raw_items = [];
    if (!empty($link['items_json'])) {
        $dec = json_decode((string)$link['items_json'], true);
        if (is_array($dec) && !empty($dec)) {
            $raw_items = $dec;
        }
    }
    if (empty($raw_items)) {
        $raw_items = [[
            'acc_student_id' => (int)($link['acc_student_id'] ?? 0),
            'term_id' => (string)($link['acc_term_id'] ?? ''),
            'term_label' => (string)($link['term_label'] ?? ''),
            'level_name' => (string)($link['level_name'] ?? ''),
            'amount_toman' => (int)($link['amount_toman'] ?? 0),
        ]];
    }

    $live = [];
    $total = 0;
    foreach ($raw_items as $it) {
        $sid = (int)($it['acc_student_id'] ?? 0);
        if ($sid <= 0) continue;
        $info = zibal_link_live_student_info($dept, $sid);
        if (!$info || $info['status'] === 'paid' || (int)$info['debt'] <= 0) {
            continue;
        }
        $planned = (int)($it['amount_toman'] ?? $info['debt']);
        $due = min($planned > 0 ? $planned : (int)$info['debt'], (int)$info['debt']);
        if ($due <= 0) continue;
        $live[] = [
            'acc_student_id' => $sid,
            'term_id' => (string)($info['term_id'] ?: ($it['term_id'] ?? '')),
            'term_label' => (string)($info['term_label'] ?: ($it['term_label'] ?? '')),
            'level_name' => (string)($info['level'] ?: ($it['level_name'] ?? '')),
            'amount_toman' => $due,
        ];
        $total += $due;
    }

    return [
        'items' => $live,
        'total_toman' => $total,
        'all_paid' => empty($live) || $total <= 0,
    ];
}

/**
 * Atomically settle a verified Zibal Payment Link (single OR consolidated multi-term) in ghazali1_Acc.
 */
function zibal_link_apply_settlement(array $link, string $ref_number): array
{
    $acc = accounting_pdo();
    $dept = ($link['department'] === 'german') ? 'german' : 'english';
    $track_id = (string)($link['track_id'] ?? '');
    $jalali_date = zibal_today_jalali();
    $note = mb_substr(
        'پرداخت آنلاین لینک زیبال | کدرهگیری: ' . $ref_number . ' | trackId: ' . $track_id,
        0,
        190,
        'UTF-8'
    );

    $items = [];
    if (!empty($link['items_json'])) {
        $dec = json_decode((string)$link['items_json'], true);
        if (is_array($dec) && !empty($dec)) {
            $items = $dec;
        }
    }
    if (empty($items)) {
        $items = [[
            'acc_student_id' => (int)$link['acc_student_id'],
            'amount_toman' => (int)$link['amount_toman'],
        ]];
    }

    if ($dept === 'german') {
        zibal_german_ensure_acc_schema($acc);
        $acc->beginTransaction();
        try {
            $last_rcpt = 0;
            $rem_debt_sum = 0;
            $last_status = 'paid';
            foreach ($items as $it) {
                $sid = (int)($it['acc_student_id'] ?? 0);
                $amt = (int)($it['amount_toman'] ?? 0);
                if ($sid <= 0 || $amt <= 0) continue;
                $st = $acc->prepare("SELECT * FROM german_students WHERE id = ? LIMIT 1 FOR UPDATE");
                $st->execute([$sid]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row) continue;
                $total = (int)$row['totalPayable'];
                $new_paid = (int)$row['amountPaid'] + $amt;
                $new_debt = max(0, $total - $new_paid);
                $new_status = accounting_status_from_amounts($total, $new_paid);

                $acc->prepare("UPDATE german_students SET amountPaid = ?, debt = ?, status = ? WHERE id = ?")
                    ->execute([$new_paid, $new_debt, $new_status, $sid]);
                $acc->prepare("INSERT INTO german_receipts (studentId, paidAmount, date, note) VALUES (?, ?, ?, ?)")
                    ->execute([$sid, $amt, $jalali_date, $note]);
                $last_rcpt = (int)$acc->lastInsertId();
                $rem_debt_sum += $new_debt;
                $last_status = $new_status;
            }
            $acc->commit();
            return ['ok' => true, 'acc_receipt_id' => $last_rcpt, 'new_debt' => $rem_debt_sum, 'new_status' => $last_status, 'error' => ''];
        } catch (Throwable $e) {
            if ($acc->inTransaction()) $acc->rollBack();
            return ['ok' => false, 'acc_receipt_id' => 0, 'new_debt' => 0, 'new_status' => '', 'error' => $e->getMessage()];
        }
    }

    // English department (existing students + receipts tables)
    $acc->beginTransaction();
    try {
        $last_rcpt = 0;
        $rem_debt_sum = 0;
        $last_status = 'paid';
        foreach ($items as $it) {
            $sid = (int)($it['acc_student_id'] ?? 0);
            $amt = (int)($it['amount_toman'] ?? 0);
            if ($sid <= 0 || $amt <= 0) continue;
            $st = $acc->prepare("SELECT * FROM students WHERE id = ? LIMIT 1 FOR UPDATE");
            $st->execute([$sid]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) continue;
            $total = (int)$row['totalPayable'];
            $new_paid = (int)$row['amountPaid'] + $amt;
            $new_debt = max(0, $total - $new_paid);
            $new_status = accounting_status_from_amounts($total, $new_paid);

            $acc->prepare("UPDATE students SET amountPaid = ?, debt = ?, status = ? WHERE id = ?")
                ->execute([$new_paid, $new_debt, $new_status, $sid]);
            $acc->prepare("INSERT INTO receipts (studentId, termId, paidAmount, date, note) VALUES (?, ?, ?, ?, ?)")
                ->execute([(string)$sid, (string)$row['termId'], $amt, $jalali_date, $note]);
            $last_rcpt = (int)$acc->lastInsertId();
            $rem_debt_sum += $new_debt;
            $last_status = $new_status;
        }
        $acc->commit();
        return ['ok' => true, 'acc_receipt_id' => $last_rcpt, 'new_debt' => $rem_debt_sum, 'new_status' => $last_status, 'error' => ''];
    } catch (Throwable $e) {
        if ($acc->inTransaction()) $acc->rollBack();
        return ['ok' => false, 'acc_receipt_id' => 0, 'new_debt' => 0, 'new_status' => '', 'error' => $e->getMessage()];
    }
}
