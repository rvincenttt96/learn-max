<?php
/**
 * German Department Accounting + 20-Minute Zibal Payment Link API
 * Hosted on acccounting.ghazalify.com/german-api.php
 * Uses dedicated tables (german_students, german_receipts, german_salaries) in ghazali1_Acc
 * so existing English students/salaries are 100% untouched!
 */

date_default_timezone_set('Asia/Tehran');
if (is_file(__DIR__ . '/api/config.php')) {
    require_once __DIR__ . '/api/config.php';
} else {
    require_once __DIR__ . '/config.php';
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = $_SESSION['user'] ?? null;
if (!is_array($user) || empty($user['username'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'ابتدا وارد پنل حسابداری شوید.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = getDbConnection();

function ga_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS german_students (
            id INT AUTO_INCREMENT PRIMARY KEY,
            termId VARCHAR(64) NOT NULL DEFAULT '',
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
            INDEX idx_german_term_id (termId),
            INDEX idx_german_term (manualTerm)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    try {
        if (!$pdo->query("SHOW COLUMNS FROM german_students LIKE 'termId'")->fetch()) {
            $pdo->exec("ALTER TABLE german_students ADD COLUMN termId VARCHAR(64) NOT NULL DEFAULT '' AFTER id");
        }
    } catch (Throwable $e) {}
    $pdo->exec("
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
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS german_salaries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            termId VARCHAR(64) NOT NULL DEFAULT '',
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
            INDEX idx_gs_status (status),
            INDEX idx_gs_term_id (termId)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    try {
        if (!$pdo->query("SHOW COLUMNS FROM german_salaries LIKE 'termId'")->fetch()) {
            $pdo->exec("ALTER TABLE german_salaries ADD COLUMN termId VARCHAR(64) NOT NULL DEFAULT '' AFTER id");
        }
    } catch (Throwable $e) {}

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS german_teachers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            fullName VARCHAR(150) NOT NULL,
            ratePrivateA1 INT NOT NULL DEFAULT 520000,
            ratePrivateA2 INT NOT NULL DEFAULT 550000,
            ratePrivateB1 INT NOT NULL DEFAULT 600000,
            ratePrivateB2 INT NOT NULL DEFAULT 730000,
            rateGroupA1 INT NOT NULL DEFAULT 330000,
            rateGroupA2 INT NOT NULL DEFAULT 400000,
            rateGroupB1 INT NOT NULL DEFAULT 500000,
            rateGroupB2 INT NOT NULL DEFAULT 600000,
            isActive TINYINT(1) NOT NULL DEFAULT 1,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_gt_name (fullName)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    try {
        $seed = [
            ['هلیا پرتاجلی', 520000, 550000, 600000, 730000, 330000, 400000, 500000, 600000],
            ['نیما طهرانی', 200000, 550000, 600000, 730000, 200000, 400000, 500000, 600000],
            ['مهران شاهین خو', 200000, 550000, 600000, 730000, 200000, 400000, 500000, 600000],
            ['طیبه میرزایی', 200000, 550000, 600000, 730000, 200000, 400000, 500000, 600000],
        ];
        $insT = $pdo->prepare("
            INSERT IGNORE INTO german_teachers
                (fullName, ratePrivateA1, ratePrivateA2, ratePrivateB1, ratePrivateB2, rateGroupA1, rateGroupA2, rateGroupB1, rateGroupB2)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($seed as $row) {
            $insT->execute($row);
        }
    } catch (Throwable $e) {}

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS german_classes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            termId VARCHAR(64) NOT NULL DEFAULT '',
            teacherName VARCHAR(150) NOT NULL,
            title VARCHAR(120) NOT NULL DEFAULT '',
            classType ENUM('group','private') NOT NULL DEFAULT 'group',
            level VARCHAR(16) NOT NULL DEFAULT 'A1',
            sessionsCount INT NOT NULL DEFAULT 0,
            ratePerSession INT NOT NULL DEFAULT 0,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_gc_term_teacher (termId, teacherName)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function ga_seed_default_classes(PDO $pdo, string $termId = ''): void
{
    try {
        $targetTerm = trim($termId);
        if ($targetTerm === '' || $targetTerm === 'all') {
            $tRow = $pdo->query("SELECT id FROM terms ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            $targetTerm = $tRow ? (string)$tRow['id'] : '';
        }
        $chk = $pdo->query("SELECT COUNT(*) FROM german_classes")->fetchColumn();
        if ((int)$chk > 0) {
            return;
        }
        $defaults = [
            ['هلیا پرتاجلی', 'زوج ۹:۳۰ تا ۱۱', 'group', 'A1', 12, 330000],
            ['هلیا پرتاجلی', 'شنبه و دوشنبه ۱۱ تا ۱۲:۳۰ (وحید غلامعلی)', 'private', 'A2', 8, 550000],
            ['هلیا پرتاجلی', 'زوج ۱۲:۴۵ تا ۱۴:۱۵', 'group', 'A2', 12, 400000],
            ['هلیا پرتاجلی', 'دوشنبه و چهارشنبه ۱۴:۳۰ تا ۱۶ (کیمیا محمدی)', 'private', 'A1', 8, 520000],
            ['هلیا پرتاجلی', 'زوج ۱۶:۱۵ تا ۱۷:۱۵ (تمنا سلمانزاده)', 'private', 'A1', 12, 520000],
            ['هلیا پرتاجلی', 'دوشنبه و چهارشنبه ۱۹:۳۰ تا ۲۱ (جواد احمدی)', 'private', 'A1', 8, 520000],
            ['نیما طهرانی', 'فرد ۱۶:۱۵ تا ۱۷:۴۵', 'group', 'A1', 12, 200000],
            ['نیما طهرانی', 'فرد ۱۸ تا ۱۹:۳۰ (نیمه‌گروهی)', 'group', 'A1', 12, 200000],
            ['نیما طهرانی', 'فرد ۱۹:۳۰ تا ۲۱ (نیمه‌گروهی)', 'group', 'A1', 12, 200000],
            ['مهران شاهین خو', 'زوج ۱۸:۱۵ تا ۱۹:۴۵', 'group', 'A1', 12, 200000],
            ['مهران شاهین خو', 'زوج ۲۰ تا ۲۱:۳۰ (ریحانه تکلو)', 'group', 'A1', 12, 200000],
            ['طیبه میرزایی', 'شنبه (۱۱–۱۲:۳۰ و ۱۲:۴۵–۱۴:۱۵) + چهارشنبه ۱۱–۱۲:۳۰', 'group', 'A1', 12, 200000],
        ];
        $ins = $pdo->prepare("
            INSERT INTO german_classes (termId, teacherName, title, classType, level, sessionsCount, ratePerSession)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($defaults as $d) {
            $ins->execute([$targetTerm, $d[0], $d[1], $d[2], $d[3], $d[4], $d[5]]);
        }
    } catch (Throwable $e) {
        // Non-fatal
    }
}

function ga_status(int $total, int $paid): string
{
    if ($total <= 0 && $paid <= 0) return 'pending';
    return ($total - $paid) <= 0 ? 'paid' : 'unpaid';
}

function ga_paylink_secret(): string
{
    return hash('sha256', 'ghazal-paylink-v1|6b0d860c641eb671faa43ce0');
}

function ga_json_input(): array
{
    $raw = file_get_contents('php://input');
    $dec = json_decode((string)$raw, true);
    return is_array($dec) ? $dec : ($_POST ?: []);
}

ga_ensure_schema($pdo);

$action = trim((string)($_GET['action'] ?? ''));

try {
    if ($action === 'students') {
        $q = trim((string)($_GET['q'] ?? ''));
        $termId = trim((string)($_GET['termId'] ?? ''));
        $where = [];
        $params = [];
        if ($termId !== '' && $termId !== 'all') {
            $where[] = 'termId = ?';
            $params[] = $termId;
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(firstName LIKE ? OR lastName LIKE ? OR phone LIKE ? OR teacherName LIKE ? OR manualTerm LIKE ? OR level LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $sql = 'SELECT * FROM german_students' . ($where ? (' WHERE ' . implode(' AND ', $where)) : '') . ' ORDER BY id DESC';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $summary = ['count' => count($rows), 'totalPayable' => 0, 'amountPaid' => 0, 'debt' => 0, 'paidCount' => 0, 'unpaidCount' => 0];
        foreach ($rows as $r) {
            $summary['totalPayable'] += (int)$r['totalPayable'];
            $summary['amountPaid'] += (int)$r['amountPaid'];
            $summary['debt'] += max(0, (int)$r['debt']);
            if ($r['status'] === 'paid') $summary['paidCount']++;
            elseif ($r['status'] === 'unpaid') $summary['unpaidCount']++;
        }
        echo json_encode(['ok' => true, 'students' => $rows, 'summary' => $summary], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create_student' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $first = trim((string)($in['firstName'] ?? ''));
        $last = trim((string)($in['lastName'] ?? ''));
        if ($first === '') throw new RuntimeException('نام دانش‌آموز الزامی است.');
        $termId = trim((string)($in['termId'] ?? ''));
        $phone = trim((string)($in['phone'] ?? ''));
        $level = trim((string)($in['level'] ?? ''));
        $classType = trim((string)($in['classType'] ?? 'حضوری'));
        $teacher = trim((string)($in['teacherName'] ?? ''));
        $term = trim((string)($in['manualTerm'] ?? ''));
        if ($term === '' && $termId !== '') {
            $tst = $pdo->prepare("SELECT name FROM terms WHERE id = ? LIMIT 1");
            $tst->execute([$termId]);
            $term = (string)($tst->fetchColumn() ?: '');
        }
        $sessions = max(0, (int)($in['sessionsCount'] ?? 0));
        $total = max(0, (int)($in['totalPayable'] ?? 0));
        $paid = max(0, (int)($in['amountPaid'] ?? 0));
        $debt = max(0, $total - $paid);
        $status = ga_status($total, $paid);
        $note = trim((string)($in['note'] ?? ''));

        $st = $pdo->prepare("
            INSERT INTO german_students (termId, firstName, lastName, phone, level, classType, teacherName, manualTerm, sessionsCount, totalPayable, amountPaid, debt, status, note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $st->execute([$termId, $first, $last, $phone, $level, $classType, $teacher, $term, $sessions, $total, $paid, $debt, $status, $note]);
        $id = (int)$pdo->lastInsertId();
        if ($paid > 0) {
            $pdo->prepare("INSERT INTO german_receipts (studentId, paidAmount, date, note) VALUES (?, ?, ?, ?)")
                ->execute([$id, $paid, date('Y-m-d'), 'پرداخت اولیه ثبت‌نام آلمانی']);
        }
        echo json_encode(['ok' => true, 'id' => $id], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'add_sessions' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        $delta = (int)($in['delta'] ?? 1);
        $extraFee = max(0, (int)($in['extraFee'] ?? 0));
        if ($id <= 0 || $delta === 0) throw new RuntimeException('اطلاعات نامعتبر است.');

        $st = $pdo->prepare("SELECT * FROM german_students WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('دانش‌آموز یافت نشد.');

        $newSessions = max(0, (int)$row['sessionsCount'] + $delta);
        $newTotal = (int)$row['totalPayable'] + $extraFee;
        $paid = (int)$row['amountPaid'];
        $newDebt = max(0, $newTotal - $paid);
        $newStatus = ga_status($newTotal, $paid);

        $pdo->prepare("UPDATE german_students SET sessionsCount = ?, totalPayable = ?, debt = ?, status = ? WHERE id = ?")
            ->execute([$newSessions, $newTotal, $newDebt, $newStatus, $id]);

        echo json_encode(['ok' => true, 'sessionsCount' => $newSessions, 'totalPayable' => $newTotal, 'debt' => $newDebt, 'status' => $newStatus], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'add_payment' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        $amount = max(0, (int)($in['amount'] ?? 0));
        $note = trim((string)($in['note'] ?? 'پرداخت دستی آلمانی'));
        if ($id <= 0 || $amount <= 0) throw new RuntimeException('مبلغ پرداخت معتبر نیست.');

        $st = $pdo->prepare("SELECT * FROM german_students WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('دانش‌آموز یافت نشد.');

        $total = (int)$row['totalPayable'];
        $newPaid = (int)$row['amountPaid'] + $amount;
        $newDebt = max(0, $total - $newPaid);
        $newStatus = ga_status($total, $newPaid);

        $pdo->prepare("UPDATE german_students SET amountPaid = ?, debt = ?, status = ? WHERE id = ?")
            ->execute([$newPaid, $newDebt, $newStatus, $id]);
        $pdo->prepare("INSERT INTO german_receipts (studentId, paidAmount, date, note) VALUES (?, ?, ?, ?)")
            ->execute([$id, $amount, date('Y-m-d'), mb_substr($note, 0, 190, 'UTF-8')]);

        echo json_encode(['ok' => true, 'amountPaid' => $newPaid, 'debt' => $newDebt, 'status' => $newStatus], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_student' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('شناسه نامعتبر است.');
        $pdo->prepare("DELETE FROM german_students WHERE id = ?")->execute([$id]);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'teachers') {
        $teachers = $pdo->query("SELECT * FROM german_teachers WHERE isActive = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'teachers' => $teachers], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create_teacher' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $name = trim((string)($in['fullName'] ?? ''));
        if ($name === '') throw new RuntimeException('نام استاد الزامی است.');
        $pdo->prepare("
            INSERT INTO german_teachers
                (fullName, ratePrivateA1, ratePrivateA2, ratePrivateB1, ratePrivateB2, rateGroupA1, rateGroupA2, rateGroupB1, rateGroupB2)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE isActive = 1
        ")->execute([
            $name,
            max(0, (int)($in['ratePrivateA1'] ?? 520000)),
            max(0, (int)($in['ratePrivateA2'] ?? 550000)),
            max(0, (int)($in['ratePrivateB1'] ?? 600000)),
            max(0, (int)($in['ratePrivateB2'] ?? 730000)),
            max(0, (int)($in['rateGroupA1'] ?? 330000)),
            max(0, (int)($in['rateGroupA2'] ?? 400000)),
            max(0, (int)($in['rateGroupB1'] ?? 500000)),
            max(0, (int)($in['rateGroupB2'] ?? 600000)),
        ]);
        $teachers = $pdo->query("SELECT * FROM german_teachers WHERE isActive = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'teachers' => $teachers], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create_class' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $teacher = trim((string)($in['teacherName'] ?? ''));
        if ($teacher === '') throw new RuntimeException('نام استاد الزامی است.');
        $termId = trim((string)($in['termId'] ?? ''));
        $title = trim((string)($in['title'] ?? ''));
        $classType = (($in['classType'] ?? '') === 'private') ? 'private' : 'group';
        $level = strtoupper(trim((string)($in['level'] ?? 'A1')));
        if (!in_array($level, ['A1', 'A2', 'B1', 'B2'], true)) $level = 'A1';
        $sessions = max(0, (int)($in['sessionsCount'] ?? 0));
        $rate = max(0, (int)($in['ratePerSession'] ?? 0));
        $pdo->prepare("
            INSERT INTO german_classes (termId, teacherName, title, classType, level, sessionsCount, ratePerSession)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$termId, $teacher, $title, $classType, $level, $sessions, $rate]);
        echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'update_class_sessions' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('شناسه کلاس نامعتبر است.');
        if (isset($in['delta'])) {
            $delta = (int)$in['delta'];
            $pdo->prepare("UPDATE german_classes SET sessionsCount = GREATEST(0, sessionsCount + ?) WHERE id = ?")->execute([$delta, $id]);
        } else {
            $sess = max(0, (int)($in['sessionsCount'] ?? 0));
            $pdo->prepare("UPDATE german_classes SET sessionsCount = ? WHERE id = ?")->execute([$sess, $id]);
        }
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_class' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('شناسه کلاس نامعتبر است.');
        $pdo->prepare("DELETE FROM german_classes WHERE id = ?")->execute([$id]);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'salaries') {
        $termId = trim((string)($_GET['termId'] ?? ''));
        ga_seed_default_classes($pdo, $termId);
        $teachers = $pdo->query("SELECT * FROM german_teachers WHERE isActive = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        if ($termId !== '' && $termId !== 'all') {
            $st = $pdo->prepare("SELECT * FROM german_salaries WHERE termId = ? ORDER BY id DESC");
            $st->execute([$termId]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);

            $stuSt = $pdo->prepare("SELECT teacherName, classType, level, sessionsCount FROM german_students WHERE termId = ? AND teacherName <> ''");
            $stuSt->execute([$termId]);
            $stuRows = $stuSt->fetchAll(PDO::FETCH_ASSOC);

            $clsSt = $pdo->prepare("SELECT * FROM german_classes WHERE termId = ? ORDER BY id ASC");
            $clsSt->execute([$termId]);
            $clsRows = $clsSt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = $pdo->query("SELECT * FROM german_salaries ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
            $stuRows = $pdo->query("SELECT teacherName, classType, level, sessionsCount FROM german_students WHERE teacherName <> ''")->fetchAll(PDO::FETCH_ASSOC);
            $clsRows = $pdo->query("SELECT * FROM german_classes ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        }
        $summary = ['count' => count($rows), 'total' => 0, 'paid' => 0, 'unpaid' => 0];
        foreach ($rows as $r) {
            $amt = (int)$r['amount'];
            $summary['total'] += $amt;
            if ($r['status'] === 'paid') $summary['paid'] += $amt;
            else $summary['unpaid'] += $amt;
        }
        echo json_encode(['ok' => true, 'salaries' => $rows, 'teachers' => $teachers, 'classes' => $clsRows, 'student_rows' => $stuRows, 'summary' => $summary], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create_salary' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $teacher = trim((string)($in['teacherName'] ?? ''));
        if ($teacher === '') throw new RuntimeException('نام استاد الزامی است.');
        $termId = trim((string)($in['termId'] ?? ''));
        $term = trim((string)($in['manualTerm'] ?? ''));
        if ($term === '' && $termId !== '') {
            $tst = $pdo->prepare("SELECT name FROM terms WHERE id = ? LIMIT 1");
            $tst->execute([$termId]);
            $term = (string)($tst->fetchColumn() ?: '');
        }
        $role = trim((string)($in['role'] ?? 'استاد آلمانی'));
        $sessions = max(0, (int)($in['sessionsCount'] ?? 0));
        $rate = max(0, (int)($in['ratePerSession'] ?? 0));
        $amount = max(0, (int)($in['amount'] ?? 0));
        if ($amount <= 0 && $sessions > 0 && $rate > 0) {
            $amount = $sessions * $rate;
        }
        $status = (($in['status'] ?? '') === 'paid') ? 'paid' : 'unpaid';
        $note = trim((string)($in['note'] ?? ''));

        $pdo->prepare("
            INSERT INTO german_salaries (termId, teacherName, manualTerm, role, sessionsCount, ratePerSession, amount, status, note)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([$termId, $teacher, $term, $role, $sessions, $rate, $amount, $status, $note]);

        echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'toggle_salary' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('شناسه نامعتبر است.');
        $st = $pdo->prepare("SELECT status FROM german_salaries WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $cur = $st->fetchColumn();
        if (!$cur) throw new RuntimeException('رکورد حقوق یافت نشد.');
        $next = ($cur === 'paid') ? 'unpaid' : 'paid';
        $pdo->prepare("UPDATE german_salaries SET status = ? WHERE id = ?")->execute([$next, $id]);
        echo json_encode(['ok' => true, 'status' => $next], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'delete_salary' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) throw new RuntimeException('شناسه نامعتبر است.');
        $pdo->prepare("DELETE FROM german_salaries WHERE id = ?")->execute([$id]);
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'english_debtors') {
        $termId = trim((string)($_GET['termId'] ?? ''));
        if ($termId !== '' && $termId !== 'all') {
            $st = $pdo->prepare("SELECT id, firstName, lastName, phone, debt, status, termId, studentCode FROM students WHERE termId = ? AND status <> 'paid' AND debt > 0 ORDER BY id DESC");
            $st->execute([$termId]);
        } else {
            $st = $pdo->query("
                SELECT s.id, s.firstName, s.lastName, s.phone, s.debt, s.status, s.termId, s.studentCode
                FROM students s
                WHERE s.status <> 'paid' AND s.debt > 0
                ORDER BY s.id DESC
            ");
        }
        echo json_encode(['ok' => true, 'debtors' => $st->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'bookstore_profit') {
        $termId = trim((string)($_GET['termId'] ?? ''));
        $payload = json_encode([
            'action' => 'bookstore_profit',
            'term_id' => $termId,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://edu.learnmaxacademy.ir/api-paylink.php');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_RESOLVE => ['edu.learnmaxacademy.ir:443:195.28.169.44'],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Ghazal-Paylink: ' . ga_paylink_secret(),
            ],
        ]);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('خطا در اتصال به سرور کتابفروشی: ' . $err);
        }
        $dec = json_decode((string)$raw, true);
        if (!is_array($dec) || empty($dec['ok'])) {
            throw new RuntimeException((string)($dec['error'] ?? ('خطای محاسبه سود کتابفروشی (HTTP ' . $http . ')')));
        }
        echo json_encode($dec, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'financial_report') {
        $termId = trim((string)($_GET['termId'] ?? ''));
        ga_seed_default_classes($pdo, $termId);
        $filterTerm = ($termId !== '' && $termId !== 'all');

        // 1. English tuition (read-only)
        $en = ['count' => 0, 'total' => 0, 'paid' => 0, 'debt' => 0, 'paidCount' => 0, 'unpaidCount' => 0];
        try {
            if ($filterTerm) {
                $st = $pdo->prepare("SELECT totalPayable, amountPaid, debt, status FROM students WHERE termId = ?");
                $st->execute([$termId]);
            } else {
                $st = $pdo->query("SELECT totalPayable, amountPaid, debt, status FROM students");
            }
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $en['count']++;
                $paid = max(0, (int)($r['amountPaid'] ?? 0));
                $debt = max(0, (int)($r['debt'] ?? 0));
                $tot = (int)($r['totalPayable'] ?? 0);
                if ($tot <= 0) $tot = $paid + $debt;
                $en['total'] += $tot;
                $en['paid'] += $paid;
                $en['debt'] += $debt;
                if (($r['status'] ?? '') === 'paid' || $debt <= 0) $en['paidCount']++;
                else $en['unpaidCount']++;
            }
        } catch (Throwable $e) {}

        // 2. German tuition (read-only)
        $de = ['count' => 0, 'total' => 0, 'paid' => 0, 'debt' => 0, 'paidCount' => 0, 'unpaidCount' => 0];
        try {
            if ($filterTerm) {
                $st = $pdo->prepare("SELECT totalPayable, amountPaid, debt, status FROM german_students WHERE termId = ?");
                $st->execute([$termId]);
            } else {
                $st = $pdo->query("SELECT totalPayable, amountPaid, debt, status FROM german_students");
            }
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $de['count']++;
                $paid = max(0, (int)($r['amountPaid'] ?? 0));
                $debt = max(0, (int)($r['debt'] ?? 0));
                $tot = max(0, (int)($r['totalPayable'] ?? 0));
                $de['total'] += $tot;
                $de['paid'] += $paid;
                $de['debt'] += $debt;
                if (($r['status'] ?? '') === 'paid' || $debt <= 0) $de['paidCount']++;
                else $de['unpaidCount']++;
            }
        } catch (Throwable $e) {}

        // 3. German teacher liabilities (german_classes + german_salaries)
        $dePay = ['total' => 0, 'paid' => 0, 'unpaid' => 0, 'classesCount' => 0, 'sessionsCount' => 0, 'byTeacher' => []];
        try {
            if ($filterTerm) {
                $stC = $pdo->prepare("SELECT * FROM german_classes WHERE termId = ? OR termId = '' ORDER BY id ASC");
                $stC->execute([$termId]);
                $stS = $pdo->prepare("SELECT * FROM german_salaries WHERE termId = ? ORDER BY id DESC");
                $stS->execute([$termId]);
            } else {
                $stC = $pdo->query("SELECT * FROM german_classes ORDER BY id ASC");
                $stS = $pdo->query("SELECT * FROM german_salaries ORDER BY id DESC");
            }
            $clsRows = $stC->fetchAll(PDO::FETCH_ASSOC);
            $salRows = $stS->fetchAll(PDO::FETCH_ASSOC);
            $byT = [];
            foreach ($clsRows as $c) {
                $tName = trim((string)($c['teacherName'] ?? ''));
                if ($tName === '') continue;
                if (!isset($byT[$tName])) {
                    $byT[$tName] = ['teacherName' => $tName, 'classes' => 0, 'sessions' => 0, 'calculated' => 0, 'paid' => 0];
                }
                $sess = max(0, (int)($c['sessionsCount'] ?? 0));
                $rate = max(0, (int)($c['ratePerSession'] ?? 0));
                $amt = $sess * $rate;
                $byT[$tName]['classes']++;
                $byT[$tName]['sessions'] += $sess;
                $byT[$tName]['calculated'] += $amt;
                $dePay['classesCount']++;
                $dePay['sessionsCount'] += $sess;
                $dePay['total'] += $amt;
            }
            foreach ($salRows as $s) {
                $tName = trim((string)($s['teacherName'] ?? ''));
                $amt = max(0, (int)($s['amount'] ?? 0));
                if (($s['status'] ?? '') === 'paid') {
                    $dePay['paid'] += $amt;
                    if ($tName !== '' && isset($byT[$tName])) {
                        $byT[$tName]['paid'] += $amt;
                    }
                }
            }
            $dePay['unpaid'] = max(0, $dePay['total'] - $dePay['paid']);
            $dePay['byTeacher'] = array_values($byT);
        } catch (Throwable $e) {}

        // 4. Staff salaries (read-only from salaries table — ONLY real staff, exclude teacher & duplicate German slips)
        $staffPay = ['count' => 0, 'total' => 0, 'paid' => 0, 'unpaid' => 0];
        try {
            $cols = [];
            foreach ($pdo->query("SHOW COLUMNS FROM salaries")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                $cols[strtolower((string)$col['Field'])] = (string)$col['Field'];
            }
            $amtCol = $cols['amount'] ?? ($cols['salary'] ?? ($cols['total'] ?? 'amount'));
            $statusCol = $cols['status'] ?? '';
            $termCol = $cols['termid'] ?? ($cols['term_id'] ?? '');
            $kindCol = $cols['kind'] ?? '';
            $roleCol = $cols['role'] ?? '';
            $nameCol = $cols['name'] ?? ($cols['staffname'] ?? ($cols['title'] ?? ''));
            if ($filterTerm && $termCol !== '') {
                $st = $pdo->prepare("SELECT * FROM salaries WHERE `$termCol` = ?");
                $st->execute([$termId]);
            } else {
                $st = $pdo->query("SELECT * FROM salaries");
            }
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $kVal = $kindCol !== '' ? strtolower(trim((string)($r[$kindCol] ?? ''))) : '';
                $rVal = $roleCol !== '' ? trim((string)($r[$roleCol] ?? '')) : '';
                if ($kVal === 'teacher' || $rVal === 'استاد') {
                    continue; // Already counted in English Teachers Payroll
                }
                if ($dePay['total'] > 0 && $nameCol !== '') {
                    $nmLow = mb_strtolower(trim((string)($r[$nameCol] ?? '')), 'UTF-8');
                    if (preg_match('/partajli|پرتاجلی|tehran|طهرانی|المانی|آلمانی|shahinkhoo|شاهین/u', $nmLow)) {
                        continue; // Already counted in German Teachers Payroll
                    }
                }
                $amt = max(0, (int)($r[$amtCol] ?? 0));
                $staffPay['count']++;
                $staffPay['total'] += $amt;
                $stVal = $statusCol !== '' ? strtolower((string)($r[$statusCol] ?? '')) : '';
                if ($stVal === 'paid') $staffPay['paid'] += $amt;
                else $staffPay['unpaid'] += $amt;
            }
        } catch (Throwable $e) {}

        // 5. Operating expenses (read-only from expenses table)
        $exp = ['count' => 0, 'total' => 0, 'byCategory' => []];
        try {
            $cols = [];
            foreach ($pdo->query("SHOW COLUMNS FROM expenses")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                $cols[strtolower((string)$col['Field'])] = (string)$col['Field'];
            }
            $amtCol = $cols['amount'] ?? ($cols['cost'] ?? 'amount');
            $catCol = $cols['category'] ?? ($cols['title'] ?? ($cols['type'] ?? ''));
            $termCol = $cols['termid'] ?? ($cols['term_id'] ?? '');
            if ($filterTerm && $termCol !== '') {
                $st = $pdo->prepare("SELECT * FROM expenses WHERE `$termCol` = ?");
                $st->execute([$termId]);
            } else {
                $st = $pdo->query("SELECT * FROM expenses");
            }
            $cats = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $amt = max(0, (int)($r[$amtCol] ?? 0));
                $exp['count']++;
                $exp['total'] += $amt;
                $cName = $catCol !== '' ? trim((string)($r[$catCol] ?? 'سایر هزینه‌ها')) : 'سایر هزینه‌ها';
                if ($cName === '') $cName = 'سایر هزینه‌ها';
                $cats[$cName] = ($cats[$cName] ?? 0) + $amt;
            }
            arsort($cats);
            foreach ($cats as $k => $v) {
                $exp['byCategory'][] = ['name' => $k, 'amount' => $v];
            }
        } catch (Throwable $e) {}

        // 6. Bookstore profit (from edu.learnmaxacademy.ir)
        $books = ['sales_total' => 0, 'buy_total' => 0, 'net_profit' => 0, 'postage_total' => 0, 'order_count' => 0];
        try {
            $payload = json_encode(['action' => 'bookstore_profit', 'term_id' => $termId], JSON_UNESCAPED_UNICODE);
            $ch = curl_init('https://edu.learnmaxacademy.ir/api-paylink.php');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_RESOLVE => ['edu.learnmaxacademy.ir:443:195.28.169.44'],
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json',
                    'X-Ghazal-Paylink: ' . ga_paylink_secret(),
                ],
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $dec = json_decode((string)$raw, true);
            if (is_array($dec) && !empty($dec['ok'])) {
                $books = [
                    'sales_total' => (int)($dec['sales_total'] ?? 0),
                    'buy_total' => (int)($dec['buy_total'] ?? 0),
                    'net_profit' => (int)($dec['net_profit'] ?? 0),
                    'postage_total' => (int)($dec['postage_total'] ?? 0),
                    'order_count' => (int)($dec['order_count'] ?? 0),
                ];
            }
        } catch (Throwable $e) {}

        echo json_encode([
            'ok' => true,
            'termId' => $termId,
            'english' => $en,
            'german' => $de,
            'german_payroll' => $dePay,
            'staff_payroll' => $staffPay,
            'expenses' => $exp,
            'bookstore' => $books,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'send_paylink_sms' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $payload = json_encode([
            'action' => 'send_sms',
            'token' => trim((string)($in['token'] ?? '')),
            'phone' => trim((string)($in['phone'] ?? '')),
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://edu.learnmaxacademy.ir/api-paylink.php');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_RESOLVE => ['edu.learnmaxacademy.ir:443:195.28.169.44'],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Ghazal-Paylink: ' . ga_paylink_secret(),
            ],
        ]);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $cerr !== '') {
            throw new RuntimeException('خطا در ارتباط با سرویس پیامک: ' . $cerr);
        }
        $dec = json_decode((string)$raw, true);
        if (!is_array($dec) || empty($dec['ok'])) {
            $detail = '';
            if (is_array($dec['detail'] ?? null)) {
                $detail = (string)($dec['detail']['message'] ?? json_encode($dec['detail'], JSON_UNESCAPED_UNICODE));
            } elseif (!empty($dec['detail'])) {
                $detail = (string)$dec['detail'];
            }
            $msg = (string)($dec['error'] ?? ('خطای ارسال پیامک (HTTP ' . $http . ')'));
            if ($detail !== '') $msg .= ' — ' . $detail;
            throw new RuntimeException($msg);
        }
        echo json_encode($dec, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'consolidated_debtors') {
        $dept = (trim((string)($_GET['department'] ?? 'english')) === 'german') ? 'german' : 'english';
        $normPhone = static function ($raw) {
            $d = strtr((string)$raw, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
            $d = preg_replace('/\D+/', '', $d);
            return strlen($d) >= 10 ? substr($d, -10) : '';
        };
        $normName = static function ($f, $l) {
            $s = trim(preg_replace('/\s+/u', ' ', (string)$f . ' ' . (string)$l));
            return mb_strtolower(strtr($s, ['ي' => 'ی', 'ك' => 'ک']), 'UTF-8');
        };

        if ($dept === 'german') {
            $rows = $pdo->query("
                SELECT g.id, g.firstName, g.lastName, g.phone, g.debt, g.status, g.termId, g.manualTerm, g.level,
                       t.name AS termName, t.status AS termStatus
                FROM german_students g
                LEFT JOIN terms t ON t.id = g.termId
                WHERE g.status <> 'paid' AND g.debt > 0
                ORDER BY CAST(COALESCE(g.termId, 0) AS UNSIGNED) ASC, g.id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = $pdo->query("
                SELECT s.id, s.firstName, s.lastName, s.phone, s.debt, s.status, s.termId, s.level, s.studentCode,
                       t.name AS termName, t.status AS termStatus
                FROM students s
                LEFT JOIN terms t ON t.id = s.termId
                WHERE s.status <> 'paid' AND s.debt > 0
                ORDER BY CAST(COALESCE(s.termId, 0) AS UNSIGNED) ASC, s.id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
        }

        $groups = [];
        foreach ($rows as $r) {
            $p10 = $normPhone($r['phone'] ?? '');
            $code = trim((string)($r['studentCode'] ?? ''));
            $nm = $normName($r['firstName'] ?? '', $r['lastName'] ?? '');
            if ($dept === 'english' && $code !== '') {
                $key = 'code:' . mb_strtolower($code, 'UTF-8');
            } elseif ($p10 !== '') {
                $key = 'ph:' . $p10;
            } else {
                $key = 'nm:' . $nm . ':' . (int)$r['id'];
            }
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'firstName' => (string)($r['firstName'] ?? ''),
                    'lastName' => (string)($r['lastName'] ?? ''),
                    'phone' => (string)($r['phone'] ?? ''),
                    'studentCode' => $code,
                    'debt' => 0,
                    'status' => 'unpaid',
                    'student_ids' => [],
                    'items' => [],
                ];
            }
            if ($groups[$key]['phone'] === '' && !empty($r['phone'])) {
                $groups[$key]['phone'] = (string)$r['phone'];
            }
            $tLabel = trim((string)($r['termName'] ?? ($r['manualTerm'] ?? '')));
            if ($tLabel === '') $tLabel = 'ترم ' . (string)($r['termId'] ?? '');
            $dVal = (int)$r['debt'];
            $groups[$key]['debt'] += $dVal;
            $groups[$key]['student_ids'][] = (int)$r['id'];
            $groups[$key]['items'][] = [
                'id' => (int)$r['id'],
                'termId' => (string)($r['termId'] ?? ''),
                'termName' => $tLabel,
                'level' => (string)($r['level'] ?? ''),
                'debt' => $dVal,
                'isPast' => strtolower((string)($r['termStatus'] ?? '')) !== 'active',
            ];
        }

        $out = array_values($groups);
        usort($out, static function ($a, $b) {
            $ca = count($a['items']);
            $cb = count($b['items']);
            if ($ca !== $cb) return $cb <=> $ca;
            return (int)$b['debt'] <=> (int)$a['debt'];
        });
        echo json_encode(['ok' => true, 'debtors' => $out], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create_paylink' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $dept = (($in['department'] ?? '') === 'german') ? 'german' : 'english';
        $student_id = (int)($in['student_id'] ?? 0);
        $student_ids = is_array($in['student_ids'] ?? null) ? array_values(array_filter(array_map('intval', $in['student_ids']))) : [];
        $amount = max(0, (int)($in['amount'] ?? 0));
        $ttl = (int)($in['ttl_minutes'] ?? 180);
        if ($ttl <= 0) $ttl = 180;

        $payload = json_encode([
            'department' => $dept,
            'student_id' => $student_id,
            'student_ids' => $student_ids,
            'amount' => $amount,
            'ttl_minutes' => $ttl,
            'created_by' => (string)($user['username'] ?? 'accounting'),
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init('https://edu.learnmaxacademy.ir/api-paylink.php');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_RESOLVE => ['edu.learnmaxacademy.ir:443:195.28.169.44'],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Ghazal-Paylink: ' . ga_paylink_secret(),
            ],
        ]);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $cerr !== '') {
            throw new RuntimeException('خطا در ارتباط با سرور لینک پرداخت: ' . $cerr);
        }
        $dec = json_decode((string)$raw, true);
        if (!is_array($dec) || empty($dec['ok'])) {
            throw new RuntimeException((string)($dec['error'] ?? ('خطای ساخت لینک (HTTP ' . $http . ')')));
        }
        echo json_encode($dec, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'update_english_phone' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = ga_json_input();
        $sid = (int)($in['student_id'] ?? 0);
        $rawPhone = trim((string)($in['phone'] ?? ''));
        $phone = strtr($rawPhone, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
        $phone = preg_replace('/\D+/', '', $phone);
        if (strlen($phone) === 10 && strpos($phone, '9') === 0) $phone = '0' . $phone;
        if ($sid <= 0) {
            throw new RuntimeException('شناسه دانش‌آموز نامعتبر است.');
        }
        if ($phone !== '' && !preg_match('/^09\d{9}$/', $phone)) {
            throw new RuntimeException('شماره موبایل باید ۱۱ رقم و با 09 شروع شود.');
        }
        $st = $pdo->prepare('SELECT id, studentCode FROM students WHERE id = ? LIMIT 1');
        $st->execute([$sid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('دانش‌آموز یافت نشد.');
        }
        $pdo->prepare('UPDATE students SET phone = ? WHERE id = ?')->execute([$phone, $sid]);
        $synced = 0;
        $code = trim((string)($row['studentCode'] ?? ''));
        if ($phone !== '' && $code !== '') {
            $u2 = $pdo->prepare("UPDATE students SET phone = ? WHERE studentCode = ? AND (phone IS NULL OR TRIM(phone) = '')");
            $u2->execute([$phone, $code]);
            $synced = $u2->rowCount();
        }
        echo json_encode(['ok' => true, 'phone' => $phone, 'synced_other_terms' => $synced], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'backfill_english_phones') {
        // Fill any empty phone in students from another term's row with the exact same studentCode
        $rows = $pdo->query("SELECT studentCode, phone FROM students WHERE studentCode IS NOT NULL AND TRIM(studentCode) <> '' AND phone IS NOT NULL AND TRIM(phone) <> '' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        $byCode = [];
        foreach ($rows as $r) {
            $c = trim((string)$r['studentCode']);
            if ($c !== '' && !isset($byCode[$c])) {
                $byCode[$c] = trim((string)$r['phone']);
            }
        }
        $updated = 0;
        $upd = $pdo->prepare("UPDATE students SET phone = ? WHERE studentCode = ? AND (phone IS NULL OR TRIM(phone) = '')");
        foreach ($byCode as $c => $ph) {
            $upd->execute([$ph, $c]);
            $updated += $upd->rowCount();
        }
        echo json_encode(['ok' => true, 'updated_rows' => $updated], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'bs_admin') {
        $in = ($_SERVER['REQUEST_METHOD'] === 'POST') ? ga_json_input() : [];
        if (!is_array($in)) $in = [];
        $in['action'] = 'bookstore_admin';
        if (empty($in['sub'])) {
            $in['sub'] = trim((string)($_GET['sub'] ?? 'dashboard'));
        }
        $in['actor'] = (string)($user['username'] ?? 'حسابداری');

        $ch = curl_init('https://edu.learnmaxacademy.ir/api-paylink.php');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($in, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_RESOLVE => ['edu.learnmaxacademy.ir:443:195.28.169.44'],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Ghazal-Paylink: ' . ga_paylink_secret(),
            ],
        ]);
        $raw = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $cerr !== '') {
            throw new RuntimeException('خطا در ارتباط با انبار کتاب‌فروشی: ' . $cerr);
        }
        $dec = json_decode((string)$raw, true);
        if (!is_array($dec)) {
            throw new RuntimeException('پاسخ نامعتبر از سرویس کتاب‌فروشی (HTTP ' . $http . ')');
        }
        if ($http >= 400) {
            http_response_code($http);
        }
        echo json_encode($dec, JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'unknown_action'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
