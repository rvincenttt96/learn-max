<?php
/**
 * Class Interviews Management, Supervisor Assignment, Peer Transfer & SMS Reminders
 * Learn Max (EAS & My Interviews)
 */

require_once __DIR__ . '/jdate.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/terms.php';

define('INTERVIEW_PATTERN_STUDENT_REMINDER', 'LVmSzn5U3L');
define('INTERVIEW_PATTERN_SUPERVISOR_REMINDER', 'PByqw4ZuJ0');
define('INTERVIEW_PATTERN_TRANSFER_REQUEST', 'jYD30vMuFV');

/**
 * Normalize digits (Persian/Arabic -> English)
 */
function interviews_en_digits($str): string {
    return strtr(trim((string)$str), [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

/**
 * Normalize Jalali date string to YYYY/MM/DD with zero-padding and English digits
 */
function interviews_normalize_jdate($str): string {
    $s = interviews_en_digits($str);
    $s = str_replace('-', '/', $s);
    if (preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $s, $m)) {
        return sprintf('%04d/%02d/%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
    }
    return $s;
}

/**
 * Normalize time string to HH:MM (24-hour)
 */
function interviews_normalize_time($str): string {
    $s = interviews_en_digits($str);
    if ($s === '') return '';
    if (preg_match('/^(\d{1,2}):(\d{1,2})/', $s, $m)) {
        $h = max(0, min(23, (int)$m[1]));
        $min = max(0, min(59, (int)$m[2]));
        return sprintf('%02d:%02d', $h, $min);
    }
    if (preg_match('/^(\d{1,2})$/', $s, $m)) {
        $h = max(0, min(23, (int)$m[1]));
        return sprintf('%02d:00', $h);
    }
    return $s;
}

/**
 * Return the canonical 5 supervisors who conduct interviews
 */
function interviews_supervisors_catalog(PDO $pdo = null): array {
    $catalog = [
        [
            'id' => 27,
            'username' => '4752',
            'name' => 'Mohammad Akhavan',
            'fa_name' => 'محمد اخوان',
            'phone' => '09300744752',
            'alias_ids' => [27, 28],
        ],
        [
            'id' => 13,
            'username' => '7682',
            'name' => 'Matin Mortezapour',
            'fa_name' => 'متین مرتضی پور',
            'phone' => '09192157030',
            'alias_ids' => [13, 29],
        ],
        [
            'id' => 30,
            'username' => '2988',
            'name' => 'Samira Akhavan',
            'fa_name' => 'سمیرا اخوان',
            'phone' => '09123728428',
            'alias_ids' => [30, 388],
        ],
        [
            'id' => 177,
            'username' => 'saghar',
            'name' => 'Saghar Akbari',
            'fa_name' => 'ساغر اکبری',
            'phone' => '09227410664',
            'alias_ids' => [177, 36],
        ],
        [
            'id' => 207,
            'username' => '2002',
            'name' => 'Maral QanbarNezhad',
            'fa_name' => 'مارال قنبرنژاد',
            'phone' => '09045352225',
            'alias_ids' => [207, 40, 208],
        ],
    ];

    if ($pdo) {
        try {
            $usernames = array_column($catalog, 'username');
            $in = implode(',', array_fill(0, count($usernames), '?'));
            $st = $pdo->prepare("SELECT id, username, phone FROM users WHERE username IN ($in)");
            $st->execute($usernames);
            $by_uname = [];
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $by_uname[strtolower((string)$r['username'])] = $r;
            }
            foreach ($catalog as &$item) {
                $u = strtolower($item['username']);
                if (isset($by_uname[$u])) {
                    $db_id = (int)$by_uname[$u]['id'];
                    if ($db_id > 0) {
                        $item['id'] = $db_id;
                        if (!in_array($db_id, $item['alias_ids'], true)) {
                            array_unshift($item['alias_ids'], $db_id);
                        }
                    }
                    $db_phone = sms_normalize_phone($by_uname[$u]['phone'] ?? '');
                    if ($db_phone !== '') {
                        $item['phone'] = $db_phone;
                    }
                }
            }
            unset($item);
        } catch (Throwable $e) {
            // ignore DB lookup error and use static defaults
        }
    }

    return $catalog;
}

/**
 * Find supervisor info by user_id, username, or legacy name string
 */
function interviews_find_supervisor(PDO $pdo, $identifier): ?array {
    $catalog = interviews_supervisors_catalog($pdo);
    if (is_numeric($identifier) && (int)$identifier > 0) {
        $id = (int)$identifier;
        foreach ($catalog as $sup) {
            if ($sup['id'] === $id || in_array($id, $sup['alias_ids'], true)) {
                return $sup;
            }
        }
    }

    $str = strtolower(trim((string)$identifier));
    if ($str === '') return null;

    foreach ($catalog as $sup) {
        if (strtolower($sup['username']) === $str || strtolower($sup['name']) === $str || $sup['fa_name'] === $str) {
            return $sup;
        }
    }

    // Fuzzy match for legacy interviewer_name values
    if (strpos($str, 'mortezap') !== false || strpos($str, 'matin') !== false || strpos($str, 'مرتضی') !== false) {
        return $catalog[1]; // Matin Mortezapour
    }
    if (strpos($str, 'samira') !== false || strpos($str, 'ms.akhavan') !== false || strpos($str, 'ms.akavan') !== false || strpos($str, 'سمیرا') !== false) {
        return $catalog[2]; // Samira Akhavan
    }
    if (strpos($str, 'mohammad') !== false || strpos($str, 'mr.akhavan') !== false || strpos($str, 'mr.akavan') !== false || strpos($str, 'akhavan') !== false || strpos($str, 'محمد') !== false) {
        return $catalog[0]; // Mohammad Akhavan
    }
    if (strpos($str, 'saghar') !== false || strpos($str, 'akbari') !== false || strpos($str, 'ساغر') !== false) {
        return $catalog[3]; // Saghar Akbari
    }
    if (strpos($str, 'maral') !== false || strpos($str, 'qanbar') !== false || strpos($str, 'ghanbar') !== false || strpos($str, 'مارال') !== false) {
        return $catalog[4]; // Maral QanbarNezhad
    }

    return null;
}

/**
 * Extract time from legacy interviewer_name like "Mr.Mortezapour 15:15" or "Saghar16"
 */
function interviews_extract_legacy_time(string $legacy): string {
    $s = interviews_en_digits($legacy);
    if (preg_match('/(\d{1,2}):(\d{2})/', $s, $m)) {
        $h = (int)$m[1];
        $min = (int)$m[2];
        if ($h >= 1 && $h <= 7) {
            $h += 12; // afternoon classes like 4:15 -> 16:15, 7:30 -> 19:30
        }
        return sprintf('%02d:%02d', $h, $min);
    }
    if (preg_match('/(?:^|\D)(\d{1,2})\s*$/', $s, $m)) {
        $h = (int)$m[1];
        if ($h >= 1 && $h <= 7) {
            $h += 12;
        }
        if ($h >= 8 && $h <= 23) {
            return sprintf('%02d:00', $h);
        }
    }
    return '';
}

/**
 * Ensure schema on eas_management and interview_transfers
 */
function interviews_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM eas_management")->fetchAll(PDO::FETCH_COLUMN);
        $col_map = array_flip(array_map('strtolower', $cols));

        $alters = [
            'has_interview' => "ALTER TABLE eas_management ADD COLUMN has_interview TINYINT(1) NOT NULL DEFAULT 0",
            'interview_time' => "ALTER TABLE eas_management ADD COLUMN interview_time VARCHAR(16) NULL DEFAULT NULL",
            'interviewer_id' => "ALTER TABLE eas_management ADD COLUMN interviewer_id INT NULL DEFAULT NULL",
            'interview_reminder_sent_for' => "ALTER TABLE eas_management ADD COLUMN interview_reminder_sent_for VARCHAR(32) NULL DEFAULT NULL",
        ];

        $just_added_has_interview = !isset($col_map['has_interview']);

        foreach ($alters as $col => $sql) {
            if (!isset($col_map[$col])) {
                try {
                    $pdo->exec($sql);
                } catch (Throwable $e) {
                    error_log("interviews_ensure_schema alter $col: " . $e->getMessage());
                }
            }
        }

        // Backfill missing phone numbers for the 5 supervisors in users table
        $pdo->exec("UPDATE users SET phone = '09300744752' WHERE username = '4752' AND (phone IS NULL OR phone = '')");
        $pdo->exec("UPDATE users SET phone = '09192157030' WHERE username = '7682' AND (phone IS NULL OR phone = '')");

        // Create interview_transfers table
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS interview_transfers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                class_id INT NOT NULL,
                from_supervisor_id INT NOT NULL,
                to_supervisor_id INT NOT NULL,
                interview_date VARCHAR(32) NULL DEFAULT NULL,
                interview_time VARCHAR(16) NULL DEFAULT NULL,
                note VARCHAR(255) NULL DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                responded_at DATETIME NULL DEFAULT NULL,
                INDEX idx_class (class_id),
                INDEX idx_to_status (to_supervisor_id, status),
                INDEX idx_from_status (from_supervisor_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");

        // Migrate existing legacy rows where interviewer_name or interview_date is filled but interviewer_id is NULL
        $legacy_rows = $pdo->query("
            SELECT class_id, interview_date, interview_time, interviewer_name, interviewer_id, has_interview, interview_status
            FROM eas_management
            WHERE ((interview_date IS NOT NULL AND interview_date != '') OR (interviewer_name IS NOT NULL AND interviewer_name != ''))
              AND (interviewer_id IS NULL OR interviewer_id = 0 OR has_interview = 0)
        ")->fetchAll(PDO::FETCH_ASSOC);

        if ($legacy_rows) {
            $upd = $pdo->prepare("
                UPDATE eas_management
                SET has_interview = 1,
                    interviewer_id = COALESCE(?, interviewer_id),
                    interviewer_name = ?,
                    interview_time = COALESCE(?, interview_time),
                    interview_date = ?
                WHERE class_id = ?
            ");
            foreach ($legacy_rows as $r) {
                $raw_name = trim((string)($r['interviewer_name'] ?? ''));
                $sup = interviews_find_supervisor($pdo, $r['interviewer_id'] ?: $raw_name);
                $new_iid = $sup ? (int)$sup['id'] : ($r['interviewer_id'] ? (int)$r['interviewer_id'] : null);
                $new_name = $sup ? $sup['name'] : $raw_name;
                $new_time = trim((string)($r['interview_time'] ?? ''));
                if ($new_time === '' && $raw_name !== '') {
                    $extracted = interviews_extract_legacy_time($raw_name);
                    if ($extracted !== '') {
                        $new_time = $extracted;
                    }
                }
                $new_date = interviews_normalize_jdate($r['interview_date'] ?? '');
                $upd->execute([
                    $new_iid,
                    $new_name !== '' ? $new_name : null,
                    $new_time !== '' ? $new_time : null,
                    $new_date !== '' ? $new_date : null,
                    (int)$r['class_id'],
                ]);
            }
        }
    } catch (Throwable $e) {
        error_log("interviews_ensure_schema error: " . $e->getMessage());
    }
}

/**
 * Send SMS using pattern first, with automatic fallback to simple text if pattern is pending review
 */
function interviews_send_sms(PDO $pdo, string $phone, string $patternCode, array $vars, string $fallbackText, string $recipientName = '', string $recipientRole = 'student', int $senderId = 0): array {
    $norm_phone = sms_normalize_phone($phone);
    if ($norm_phone === '') {
        return ['ok' => false, 'error' => 'شماره موبایل معتبر نیست'];
    }

    $sent_ok = false;
    $send_type = 'pattern';
    $resp_info = null;

    if ($patternCode !== '') {
        $res = sendFarazSMS($norm_phone, $patternCode, $vars);
        $code = (int)($res['http_code'] ?? 0);
        $apiStatus = is_array($res['response'] ?? null) ? (string)($res['response']['status'] ?? '') : '';
        if ($code >= 200 && $code < 300 && ($apiStatus === '' || $apiStatus === 'success')) {
            $sent_ok = true;
            $resp_info = $res['response'];
        }
    }

    if (!$sent_ok && $fallbackText !== '') {
        $send_type = 'simple';
        $res2 = sms_send_once($norm_phone, $fallbackText);
        $sent_ok = !empty($res2['ok']);
        $resp_info = $res2['response'] ?? $res2;
    }

    try {
        if (function_exists('sms_log_manual')) {
            sms_log_manual($pdo, [
                'sender_id' => $senderId,
                'send_type' => $send_type,
                'pattern_code' => $send_type === 'pattern' ? $patternCode : null,
                'recipient_phone' => $norm_phone,
                'recipient_name' => $recipientName,
                'recipient_role' => $recipientRole,
                'message_text' => $fallbackText,
                'variables_json' => $vars,
                'status' => $sent_ok ? 'sent' : 'failed',
                'response_info' => $resp_info,
            ]);
        }
    } catch (Throwable $e) {
        // ignore log error
    }

    return ['ok' => $sent_ok, 'phone' => $norm_phone, 'type' => $send_type];
}

/**
 * Save interview configuration from EAS card
 */
function interviews_save_eas(PDO $pdo, int $class_id, array $input): array {
    interviews_ensure_schema($pdo);
    if ($class_id <= 0) {
        return ['success' => false, 'message' => 'شناسه کلاس نامعتبر است.'];
    }

    $has_interview = !empty($input['has_interview']) ? 1 : 0;
    $interview_status = !empty($input['interview_status']) ? 1 : 0;
    $interviewer_id = (int)($input['interviewer_id'] ?? 0);
    $interview_date = interviews_normalize_jdate($input['interview_date'] ?? '');
    $interview_time = interviews_normalize_time($input['interview_time'] ?? '');

    $sup = $interviewer_id > 0 ? interviews_find_supervisor($pdo, $interviewer_id) : null;
    $interviewer_name = $sup ? $sup['name'] : trim((string)($input['interviewer_name'] ?? ''));
    if ($sup) {
        $interviewer_id = (int)$sup['id'];
    } else {
        $interviewer_id = null;
    }

    if ($has_interview === 1 && empty($input['toggle_only'])) {
        if (!$interviewer_id) {
            return ['success' => false, 'message' => 'لطفاً شخص مصاحبه‌گیرنده را از لیست انتخاب کنید.'];
        }
        if ($interview_date === '') {
            return ['success' => false, 'message' => 'لطفاً تاریخ مصاحبه را انتخاب کنید.'];
        }
        if ($interview_time === '') {
            return ['success' => false, 'message' => 'لطفاً ساعت مصاحبه را انتخاب کنید.'];
        }
    }

    $st = $pdo->prepare("SELECT class_id, interviewer_id FROM eas_management WHERE class_id = ?");
    $st->execute([$class_id]);
    $existing = $st->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        if (!empty($input['toggle_only'])) {
            $upd = $pdo->prepare("UPDATE eas_management SET has_interview = ? WHERE class_id = ?");
            $upd->execute([$has_interview, $class_id]);
        } else {
            $upd = $pdo->prepare("
                UPDATE eas_management
                SET has_interview = ?,
                    interviewer_id = ?,
                    interviewer_name = ?,
                    interview_date = ?,
                    interview_time = ?,
                    interview_status = ?
                WHERE class_id = ?
            ");
            $upd->execute([
                $has_interview,
                $interviewer_id,
                $interviewer_name !== '' ? $interviewer_name : null,
                $interview_date !== '' ? $interview_date : null,
                $interview_time !== '' ? $interview_time : null,
                $interview_status,
                $class_id,
            ]);
        }
    } else {
        $ins = $pdo->prepare("
            INSERT INTO eas_management (class_id, has_interview, interviewer_id, interviewer_name, interview_date, interview_time, interview_status)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $class_id,
            $has_interview,
            $interviewer_id,
            $interviewer_name !== '' ? $interviewer_name : null,
            $interview_date !== '' ? $interview_date : null,
            $interview_time !== '' ? $interview_time : null,
            $interview_status,
        ]);
    }

    // If supervisor changed directly on EAS, cancel pending transfers for this class
    if (empty($input['toggle_only'])) {
        $pdo->prepare("UPDATE interview_transfers SET status = 'cancelled', responded_at = NOW() WHERE class_id = ? AND status = 'pending'")
            ->execute([$class_id]);
    }

    return [
        'success' => true,
        'message' => $has_interview ? 'اطلاعات مصاحبه با موفقیت ثبت شد.' : 'مصاحبه برای این کلاس غیرفعال شد.',
        'data' => [
            'class_id' => $class_id,
            'has_interview' => $has_interview,
            'interviewer_id' => $interviewer_id,
            'interviewer_name' => $interviewer_name,
            'interviewer_fa_name' => $sup ? $sup['fa_name'] : $interviewer_name,
            'interview_date' => $interview_date,
            'interview_time' => $interview_time,
            'interview_status' => $interview_status,
        ],
    ];
}

/**
 * Create a transfer request from one supervisor to another and send SMS notification
 */
function interviews_request_transfer(PDO $pdo, int $class_id, int $acting_user_id, int $to_supervisor_id, string $note = ''): array {
    interviews_ensure_schema($pdo);

    $target_sup = interviews_find_supervisor($pdo, $to_supervisor_id);
    if (!$target_sup) {
        return ['success' => false, 'message' => 'سوپروایزر مقصد معتبر نیست.'];
    }

    $st = $pdo->prepare("
        SELECT c.id as class_id, c.title as class_title, e.has_interview, e.interviewer_id, e.interviewer_name, e.interview_date, e.interview_time, e.interview_status
        FROM classes c
        LEFT JOIN eas_management e ON c.id = e.class_id
        WHERE c.id = ? AND c.is_deleted = 0
    ");
    $st->execute([$class_id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['has_interview'])) {
        return ['success' => false, 'message' => 'مصاحبه‌ای برای این کلاس فعال نیست.'];
    }

    $current_sup = interviews_find_supervisor($pdo, $row['interviewer_id'] ?: ($row['interviewer_name'] ?? ''));
    $acting_sup = interviews_find_supervisor($pdo, $acting_user_id);

    $from_sup_id = $current_sup ? (int)$current_sup['id'] : ($acting_sup ? (int)$acting_sup['id'] : $acting_user_id);
    $sender_name = $current_sup ? $current_sup['fa_name'] . ' (' . $current_sup['name'] . ')' : ($acting_sup ? $acting_sup['fa_name'] : 'همکار سوپروایزر');

    if ((int)$target_sup['id'] === $from_sup_id) {
        return ['success' => false, 'message' => 'این مصاحبه هم‌اکنون به همین سوپروایزر اختصاص دارد.'];
    }

    // Cancel any existing pending transfer for this class
    $pdo->prepare("UPDATE interview_transfers SET status = 'cancelled', responded_at = NOW() WHERE class_id = ? AND status = 'pending'")
        ->execute([$class_id]);

    $ins = $pdo->prepare("
        INSERT INTO interview_transfers (class_id, from_supervisor_id, to_supervisor_id, interview_date, interview_time, note, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'pending', NOW())
    ");
    $ins->execute([
        $class_id,
        $from_sup_id,
        (int)$target_sup['id'],
        $row['interview_date'] ?: null,
        $row['interview_time'] ?: null,
        trim($note) !== '' ? trim($note) : null,
    ]);
    $transfer_id = (int)$pdo->lastInsertId();

    // Send SMS notification to target supervisor
    $date_time_str = trim(($row['interview_date'] ?? '') . (!empty($row['interview_time']) ? ' ساعت ' . $row['interview_time'] : ''));
    if ($date_time_str === '') {
        $date_time_str = 'تعیین‌شده در پنل';
    }
    $sender_short = $current_sup ? $current_sup['fa_name'] : ($acting_sup ? $acting_sup['fa_name'] : 'همکار');

    $fallback_text = "همکار گرامی {$target_sup['fa_name']}\n"
        . "درخواست واگذاری مصاحبه جدیدی در پنل برای شما ثبت شده است.\n"
        . "همکار درخواست‌دهنده: {$sender_short}\n"
        . "کلاس: {$row['class_title']}\n"
        . "تاریخ مصاحبه: {$date_time_str}\n"
        . "لطفاً جهت تایید یا رد درخواست به بخش مصاحبه‌های من در پنل مراجعه فرمایید.\n"
        . "آموزشگاه زبان لرن‌مکس";

    $sms_res = interviews_send_sms(
        $pdo,
        (string)$target_sup['phone'],
        INTERVIEW_PATTERN_TRANSFER_REQUEST,
        [
            'name' => $target_sup['fa_name'],
            'sender' => $sender_short,
            'class' => (string)$row['class_title'],
            'date' => $date_time_str,
        ],
        $fallback_text,
        $target_sup['name'],
        'supervisor',
        $acting_user_id
    );

    return [
        'success' => true,
        'transfer_id' => $transfer_id,
        'sms_sent' => !empty($sms_res['ok']),
        'message' => "درخواست تخصیص برای {$target_sup['name']} ثبت شد و پیامک اطلاع‌رسانی ارسال گردید.",
    ];
}

/**
 * Accept, Reject, or Cancel a transfer request
 */
function interviews_respond_transfer(PDO $pdo, int $transfer_id, int $acting_user_id, string $decision): array {
    interviews_ensure_schema($pdo);

    $decision = strtolower(trim($decision));
    if (!in_array($decision, ['accept', 'reject', 'cancel'], true)) {
        return ['success' => false, 'message' => 'عملیات نامعتبر است.'];
    }

    $st = $pdo->prepare("SELECT * FROM interview_transfers WHERE id = ? AND status = 'pending'");
    $st->execute([$transfer_id]);
    $tr = $st->fetch(PDO::FETCH_ASSOC);
    if (!$tr) {
        return ['success' => false, 'message' => 'این درخواست قبلاً تعیین تکلیف شده یا وجود ندارد.'];
    }

    $acting_sup = interviews_find_supervisor($pdo, $acting_user_id);
    $acting_canonical_id = $acting_sup ? (int)$acting_sup['id'] : $acting_user_id;

    if ($decision === 'cancel') {
        $pdo->prepare("UPDATE interview_transfers SET status = 'cancelled', responded_at = NOW() WHERE id = ?")
            ->execute([$transfer_id]);
        return ['success' => true, 'message' => 'درخواست واگذاری لغو شد.'];
    }

    $target_sup = interviews_find_supervisor($pdo, (int)$tr['to_supervisor_id']);
    if (!$target_sup) {
        return ['success' => false, 'message' => 'سوپروایزر مقصد یافت نشد.'];
    }

    if ($decision === 'accept') {
        $pdo->prepare("UPDATE interview_transfers SET status = 'accepted', responded_at = NOW() WHERE id = ?")
            ->execute([$transfer_id]);

        $upd = $pdo->prepare("
            UPDATE eas_management
            SET interviewer_id = ?,
                interviewer_name = ?
            WHERE class_id = ?
        ");
        $upd->execute([(int)$target_sup['id'], $target_sup['name'], (int)$tr['class_id']]);

        return ['success' => true, 'message' => 'مصاحبه با موفقیت پذیرفته شد و به لیست مصاحبه‌های شما اضافه گردید.'];
    }

    // reject
    $pdo->prepare("UPDATE interview_transfers SET status = 'rejected', responded_at = NOW() WHERE id = ?")
        ->execute([$transfer_id]);

    return ['success' => true, 'message' => 'درخواست واگذاری رد شد و مصاحبه در لیست ارسال‌کننده باقی ماند.'];
}

/**
 * Send daily reminders for interviews scheduled for tomorrow (both students & interviewer)
 */
function interviews_send_tomorrow_reminders(PDO $pdo, bool $force = false): array {
    interviews_ensure_schema($pdo);

    $tomorrow_ts = strtotime('+1 day');
    $tomorrow_jalali = interviews_normalize_jdate(jdate('Y/m/d', $tomorrow_ts));

    $sql = "
        SELECT c.id as class_id, c.title as class_title,
               e.interview_date, e.interview_time, e.interviewer_id, e.interviewer_name, e.interview_reminder_sent_for
        FROM classes c
        JOIN terms t ON c.term_id = t.id
        JOIN eas_management e ON c.id = e.class_id
        WHERE c.is_deleted = 0
          AND (c.is_archived = 0 OR c.is_archived IS NULL)
          AND " . term_sql_teaching('t') . "
          AND e.has_interview = 1
          AND IFNULL(e.interview_status, 0) = 0
          AND e.interview_date IS NOT NULL
          AND e.interview_date != ''
    ";
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    $summary = [
        'tomorrow_jalali' => $tomorrow_jalali,
        'classes_checked' => count($rows),
        'classes_matched' => 0,
        'student_sms_sent' => 0,
        'supervisor_sms_sent' => 0,
        'details' => [],
    ];

    $st_students = $pdo->prepare("
        SELECT u.id, u.full_name, u.phone, u.father_phone, u.mother_phone
        FROM users u
        JOIN class_students cs ON u.id = cs.user_id
        WHERE cs.class_id = ? AND u.is_deleted = 0
    ");

    $upd_sent = $pdo->prepare("UPDATE eas_management SET interview_reminder_sent_for = ? WHERE class_id = ?");

    foreach ($rows as $r) {
        $norm_date = interviews_normalize_jdate($r['interview_date']);
        if ($norm_date !== $tomorrow_jalali) {
            continue;
        }
        if (!$force && interviews_normalize_jdate($r['interview_reminder_sent_for'] ?? '') === $tomorrow_jalali) {
            continue;
        }

        $summary['classes_matched']++;
        $cid = (int)$r['class_id'];
        $class_title = (string)$r['class_title'];
        $time_str = trim((string)($r['interview_time'] ?? ''));
        if ($time_str === '') {
            $time_str = 'طبق برنامه اعلام‌شده';
        }

        // 1. Send to students in the class
        $st_students->execute([$cid]);
        $students = $st_students->fetchAll(PDO::FETCH_ASSOC);
        $class_student_sent = 0;

        foreach ($students as $stu) {
            $phone = sms_normalize_phone($stu['phone'] ?? '');
            if ($phone === '') {
                $phone = sms_normalize_phone($stu['mother_phone'] ?? '');
            }
            if ($phone === '') {
                $phone = sms_normalize_phone($stu['father_phone'] ?? '');
            }
            if ($phone === '') {
                continue;
            }

            $stu_name = trim((string)($stu['full_name'] ?? 'زبان‌آموز'));
            $fallback_stu = "زبان‌آموز گرامی {$stu_name}\n"
                . "یادآوری می‌شود فردا مصاحبه کلاسی شما برگزار می‌گردد.\n"
                . "کلاس: {$class_title}\n"
                . "ساعت مصاحبه: {$time_str}\n"
                . "لطفاً رأس ساعت مقرر حضور داشته باشید.\n"
                . "آموزشگاه زبان لرن‌مکس";

            $res = interviews_send_sms(
                $pdo,
                $phone,
                INTERVIEW_PATTERN_STUDENT_REMINDER,
                [
                    'name' => $stu_name,
                    'class' => $class_title,
                    'time' => $time_str,
                ],
                $fallback_stu,
                $stu_name,
                'student',
                0
            );
            if (!empty($res['ok'])) {
                $summary['student_sms_sent']++;
                $class_student_sent++;
            }
        }

        // 2. Send to assigned interviewer (supervisor)
        $sup = interviews_find_supervisor($pdo, $r['interviewer_id'] ?: ($r['interviewer_name'] ?? ''));
        $sup_sent = false;
        if ($sup && !empty($sup['phone'])) {
            $fallback_sup = "همکار گرامی {$sup['fa_name']}\n"
                . "یادآوری می‌شود فردا مصاحبه کلاسی به عهده شما می‌باشد.\n"
                . "کلاس: {$class_title}\n"
                . "ساعت مصاحبه: {$time_str}\n"
                . "آموزشگاه زبان لرن‌مکس";

            $res_sup = interviews_send_sms(
                $pdo,
                (string)$sup['phone'],
                INTERVIEW_PATTERN_SUPERVISOR_REMINDER,
                [
                    'name' => $sup['fa_name'],
                    'class' => $class_title,
                    'time' => $time_str,
                ],
                $fallback_sup,
                $sup['name'],
                'supervisor',
                0
            );
            if (!empty($res_sup['ok'])) {
                $summary['supervisor_sms_sent']++;
                $sup_sent = true;
            }
        }

        $upd_sent->execute([$tomorrow_jalali, $cid]);
        $summary['details'][] = [
            'class_id' => $cid,
            'class_title' => $class_title,
            'students_notified' => $class_student_sent,
            'supervisor_notified' => $sup_sent,
        ];
    }

    return $summary;
}
