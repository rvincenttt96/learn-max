<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/terms.php';
require_once __DIR__ . '/../../includes/interviews.php';
require_role('supervisor');

interviews_ensure_schema($pdo);

$current_page = 'my-interviews.php';
$title = 'My Interviews';

$user_id = (int)($_SESSION['user_id'] ?? 0);
$supervisors = interviews_supervisors_catalog($pdo);
$sup_by_id = [];
foreach ($supervisors as $s) {
    $sup_by_id[(int)$s['id']] = $s;
}

$my_sup = interviews_find_supervisor($pdo, $user_id);
if (!$my_sup && !empty($_SESSION['username'])) {
    $my_sup = interviews_find_supervisor($pdo, $_SESSION['username']);
}
$my_sup_id = $my_sup ? (int)$my_sup['id'] : 0;

// Filter tab: default to logged-in supervisor's own interviews (or 'all' if non-interviewer admin account)
$view_sup = isset($_GET['sup']) ? trim((string)$_GET['sup']) : ($my_sup_id > 0 ? (string)$my_sup_id : 'all');

$today_jalali = interviews_normalize_jdate(jdate('Y/m/d'));
$tomorrow_jalali = interviews_normalize_jdate(jdate('Y/m/d', strtotime('+1 day')));

// 1. Load incoming pending transfers for this supervisor (or all if general admin)
$incoming_transfers = [];
$st_inc = $pdo->query("
    SELECT tr.*, c.title as class_title, c.class_type, c.schedule, c.schedule_type,
           u_t.full_name as teacher_name
    FROM interview_transfers tr
    JOIN classes c ON tr.class_id = c.id
    LEFT JOIN users u_t ON c.teacher_id = u_t.id
    WHERE tr.status = 'pending' AND c.is_deleted = 0
    ORDER BY tr.created_at DESC
");
$all_pending_transfers = $st_inc->fetchAll(PDO::FETCH_ASSOC);
$pending_by_class = [];
foreach ($all_pending_transfers as $tr) {
    $cid = (int)$tr['class_id'];
    $pending_by_class[$cid] = $tr;
    if ($my_sup_id > 0) {
        if ((int)$tr['to_supervisor_id'] === $my_sup_id) {
            $incoming_transfers[] = $tr;
        }
    } else {
        $incoming_transfers[] = $tr;
    }
}

// 2. Load all active classes that have an interview enabled
$stmt = $pdo->query("
    SELECT c.id as class_id, c.title as class_title, c.schedule_type, c.class_type, c.schedule,
           u_t.full_name as teacher_name,
           t.title as term_title,
           e.has_interview, e.interview_status, e.interview_date, e.interview_time,
           e.interviewer_id, e.interviewer_name, e.interview_reminder_sent_for
    FROM classes c
    JOIN terms t ON c.term_id = t.id
    JOIN eas_management e ON c.id = e.class_id
    LEFT JOIN users u_t ON c.teacher_id = u_t.id
    WHERE c.is_deleted = 0
      AND (c.is_archived = 0 OR c.is_archived IS NULL)
      AND " . term_sql_teaching('t') . "
      AND (e.has_interview = 1 OR (e.interview_date IS NOT NULL AND e.interview_date != '') OR (e.interviewer_name IS NOT NULL AND e.interviewer_name != ''))
    ORDER BY e.interview_date ASC, e.interview_time ASC, c.id DESC
");
$all_interviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Load students for these classes
$students_by_class = [];
$cids = array_map(fn($r) => (int)$r['class_id'], $all_interviews);
if ($cids) {
    $in = implode(',', array_fill(0, count($cids), '?'));
    $st_stu = $pdo->prepare("
        SELECT cs.class_id, u.id, u.full_name, u.username, u.phone
        FROM class_students cs
        JOIN users u ON cs.user_id = u.id
        WHERE cs.class_id IN ($in) AND u.is_deleted = 0
        ORDER BY u.full_name ASC
    ");
    $st_stu->execute($cids);
    while ($srow = $st_stu->fetch(PDO::FETCH_ASSOC)) {
        $students_by_class[(int)$srow['class_id']][] = $srow;
    }
}

// Normalize interviewer info & filter
$filtered_interviews = [];
$counts_by_sup = ['all' => 0];
foreach ($supervisors as $s) {
    $counts_by_sup[(int)$s['id']] = 0;
}

foreach ($all_interviews as $row) {
    $sup = interviews_find_supervisor($pdo, $row['interviewer_id'] ?: ($row['interviewer_name'] ?? ''));
    $sid = $sup ? (int)$sup['id'] : 0;
    $row['_resolved_sup_id'] = $sid;
    $row['_resolved_sup_name'] = $sup ? $sup['name'] : ($row['interviewer_name'] ?: 'تعیین نشده');
    $row['_resolved_sup_fa'] = $sup ? $sup['fa_name'] : ($row['interviewer_name'] ?: 'تعیین نشده');
    $row['_norm_date'] = interviews_normalize_jdate($row['interview_date'] ?? '');
    $row['_norm_time'] = interviews_normalize_time($row['interview_time'] ?? '');
    if ($row['_norm_time'] === '' && !empty($row['interviewer_name'])) {
        $row['_norm_time'] = interviews_extract_legacy_time((string)$row['interviewer_name']);
    }

    $counts_by_sup['all']++;
    if ($sid > 0 && isset($counts_by_sup[$sid])) {
        $counts_by_sup[$sid]++;
    }

    if ($view_sup === 'all' || (int)$view_sup === $sid) {
        $filtered_interviews[] = $row;
    }
}

$total_shown = count($filtered_interviews);
$done_shown = 0;
$pending_shown = 0;
foreach ($filtered_interviews as $fi) {
    if (!empty($fi['interview_status'])) {
        $done_shown++;
    } else {
        $pending_shown++;
    }
}

require_once 'layout.php';
?>

<style>
#myInterviewsApp,
#myInterviewsApp input,
#myInterviewsApp select,
#myInterviewsApp option,
#myInterviewsApp button,
#myInterviewsApp textarea {
    font-family: 'YekanBakhFaNum', Tahoma, sans-serif !important;
}
#myInterviewsApp {
    color: #0f172a;
    padding: 16px 12px 48px;
    max-width: 1440px;
    margin: 0 auto;
}
#myInterviewsApp .mi-panel {
    background: rgba(255, 255, 255, 0.97) !important;
    border: 1.5px solid #cbd5e1 !important;
    border-radius: 18px !important;
    padding: 20px 24px !important;
    box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08) !important;
    margin-bottom: 18px;
    color: #0f172a !important;
}
.mi-header-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
}
.mi-title-wrap h1 {
    font-size: 1.45rem;
    font-weight: 900;
    color: #0f172a !important;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}
.mi-title-wrap p {
    margin: 4px 0 0;
    font-size: 0.85rem;
    color: #475569 !important;
    font-weight: 600;
}
.mi-stats-row {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}
.mi-stat-pill {
    background: #f8fafc;
    border: 1.5px solid #cbd5e1;
    border-radius: 12px;
    padding: 8px 14px;
    font-size: 0.83rem;
    font-weight: 800;
    color: #0f172a !important;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.mi-stat-pill.is-done { background: #dcfce7; border-color: #86efac; color: #14532d !important; }
.mi-stat-pill.is-wait { background: #fef3c7; border-color: #fde68a; color: #78350f !important; }
.mi-stat-pill.is-transfer { background: #ffe4e6; border-color: #93C5FD; color: #881337 !important; }

.mi-reminder-btn {
    background: #0f172a !important;
    color: #ffffff !important;
    border: 1.5px solid #0f172a !important;
    border-radius: 11px;
    padding: 9px 15px;
    font-size: 0.82rem;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: 0.2s;
}
.mi-reminder-btn:hover {
    background: #1e293b !important;
}

.mi-sup-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 16px;
    padding-top: 14px;
    border-top: 1px solid #e2e8f0;
}
.mi-sup-tab {
    text-decoration: none;
    background: #f1f5f9;
    color: #334155 !important;
    border: 1.5px solid #cbd5e1;
    padding: 7px 14px;
    border-radius: 10px;
    font-size: 0.82rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: 0.2s;
}
.mi-sup-tab:hover {
    background: #e2e8f0;
    color: #0f172a !important;
}
.mi-sup-tab.active {
    background: #51B5B2 !important;
    color: #ffffff !important;
    border-color: #152A8C !important;
    box-shadow: 0 4px 12px rgba(81, 181, 178, 0.25);
}
.mi-sup-tab .mi-tab-count {
    background: rgba(15, 23, 42, 0.12);
    padding: 1px 7px;
    border-radius: 999px;
    font-size: 0.74rem;
}
.mi-sup-tab.active .mi-tab-count {
    background: rgba(255, 255, 255, 0.25);
    color: #ffffff !important;
}

/* Incoming Transfers Alert Box */
.mi-incoming-box {
    background: #fff1f2 !important;
    border: 2px solid #f43f5e !important;
    border-radius: 18px !important;
    padding: 18px 22px !important;
    margin-bottom: 20px;
    box-shadow: 0 10px 25px rgba(244, 63, 94, 0.12) !important;
}
.mi-incoming-title {
    font-size: 1.05rem;
    font-weight: 900;
    color: #881337 !important;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.mi-incoming-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
    gap: 12px;
}
.mi-incoming-card {
    background: #ffffff;
    border: 1.5px solid #BFDBFE;
    border-radius: 14px;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.mi-incoming-actions {
    display: flex;
    gap: 8px;
}
.mi-btn-accept {
    flex: 1;
    background: #15803d !important;
    color: #ffffff !important;
    border: none;
    border-radius: 9px;
    padding: 8px 12px;
    font-weight: 800;
    font-size: 0.82rem;
    cursor: pointer;
}
.mi-btn-reject {
    flex: 1;
    background: #1D4ED8 !important;
    color: #ffffff !important;
    border: none;
    border-radius: 9px;
    padding: 8px 12px;
    font-weight: 800;
    font-size: 0.82rem;
    cursor: pointer;
}

/* Filter bar */
.mi-filters-bar {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
}
.mi-search-input, .mi-status-select {
    background: #ffffff !important;
    color: #0f172a !important;
    border: 1.5px solid #cbd5e1 !important;
    border-radius: 10px;
    padding: 8px 13px;
    font-size: 0.85rem;
    font-weight: 700;
    outline: none;
}

/* Interview Cards Grid */
.mi-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(370px, 1fr));
    gap: 18px;
}
.mi-card {
    background: #ffffff !important;
    border: 1.5px solid #cbd5e1 !important;
    border-radius: 18px !important;
    padding: 18px !important;
    box-shadow: 0 8px 22px rgba(15, 23, 42, 0.07) !important;
    display: flex;
    flex-direction: column;
    gap: 13px;
    color: #0f172a !important;
    transition: transform 0.2s, border-color 0.2s;
}
.mi-card:hover {
    transform: translateY(-2px);
    border-color: #94a3b8 !important;
}
.mi-card.is-completed {
    border-color: #86efac !important;
    background: #f0fdf4 !important;
}
.mi-card-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
    padding-bottom: 11px;
    border-bottom: 1.5px solid #e2e8f0;
}
.mi-class-title {
    font-size: 1.15rem;
    font-weight: 900;
    color: #0f172a !important;
    margin: 0;
}
.mi-teacher-sub {
    font-size: 0.82rem;
    font-weight: 700;
    color: #475569 !important;
    margin-top: 3px;
}
.mi-done-toggle {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background: #f8fafc;
    border: 1.5px solid #cbd5e1;
    padding: 6px 11px;
    border-radius: 10px;
    font-size: 0.8rem;
    font-weight: 800;
    color: #0f172a !important;
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
}
.mi-card.is-completed .mi-done-toggle {
    background: #dcfce7;
    border-color: #4ade80;
    color: #14532d !important;
}
.mi-done-toggle input {
    width: 17px;
    height: 17px;
    accent-color: #16a34a;
    cursor: pointer;
}

.mi-datetime-banner {
    background: #f8fafc;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    padding: 11px 14px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
.mi-datetime-banner.is-tomorrow {
    background: #fffbeb;
    border-color: #fcd34d;
}
.mi-datetime-banner.is-today {
    background: #fff1f2;
    border-color: #93C5FD;
}
.mi-dt-item {
    font-size: 0.86rem;
    font-weight: 800;
    color: #0f172a !important;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.mi-sup-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.78rem;
    font-weight: 800;
    background: #e0f2fe;
    color: #075985 !important;
    border: 1px solid #bae6fd;
    padding: 4px 10px;
    border-radius: 8px;
}

.mi-students-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 11px;
    padding: 10px 12px;
}
.mi-students-label {
    font-size: 0.76rem;
    font-weight: 800;
    color: #475569 !important;
    margin-bottom: 7px;
    display: flex;
    justify-content: space-between;
}
.mi-student-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.mi-student-chip {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 7px;
    padding: 3px 9px;
    font-size: 0.76rem;
    font-weight: 700;
    color: #1e293b !important;
}

/* Transfer Section inside Card */
.mi-transfer-box {
    background: #f8fafc;
    border: 1.5px dashed #cbd5e1;
    border-radius: 12px;
    padding: 11px 12px;
    margin-top: auto;
}
.mi-transfer-label {
    font-size: 0.75rem;
    font-weight: 800;
    color: #334155 !important;
    margin-bottom: 7px;
    display: block;
}
.mi-transfer-controls {
    display: flex;
    gap: 8px;
}
.mi-transfer-select {
    flex: 1;
    background: #ffffff !important;
    color: #0f172a !important;
    border: 1.5px solid #cbd5e1 !important;
    border-radius: 9px;
    padding: 6px 10px;
    font-size: 0.8rem;
    font-weight: 700;
    outline: none;
}
.mi-transfer-btn {
    background: #51B5B2 !important;
    color: #ffffff !important;
    border: none;
    border-radius: 9px;
    padding: 7px 13px;
    font-size: 0.8rem;
    font-weight: 800;
    cursor: pointer;
    white-space: nowrap;
}
.mi-transfer-btn:hover { background: #152A8C !important; }
.mi-transfer-pending-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    background: #fef3c7;
    border: 1px solid #fde68a;
    border-radius: 9px;
    padding: 7px 10px;
    font-size: 0.78rem;
    font-weight: 800;
    color: #78350f !important;
}
.mi-btn-cancel-tr {
    background: #78350f;
    color: #ffffff !important;
    border: none;
    border-radius: 6px;
    padding: 4px 9px;
    font-size: 0.73rem;
    font-weight: 700;
    cursor: pointer;
}

.mi-toast {
    position: fixed;
    bottom: 24px;
    left: 24px;
    z-index: 3000;
    background: #0f172a;
    color: #ffffff;
    padding: 11px 18px;
    border-radius: 12px;
    font-size: 0.85rem;
    font-weight: 700;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.35);
    opacity: 0;
    transform: translateY(10px);
    pointer-events: none;
    transition: opacity 0.2s, transform 0.2s;
}
.mi-toast.show { opacity: 1; transform: translateY(0); }
.mi-toast.ok { border-right: 4px solid #22c55e; }
.mi-toast.err { border-right: 4px solid #ef4444; }
</style>

<div id="myInterviewsApp">
    <div class="mi-panel">
        <div class="mi-header-top">
            <div class="mi-title-wrap">
                <h1>
                    🎙 مصاحبه‌های من (My Interviews)
                    <?php if ($my_sup): ?>
                        <span class="mi-sup-badge"><?= htmlspecialchars($my_sup['name']) ?> — <?= htmlspecialchars($my_sup['fa_name']) ?></span>
                    <?php endif; ?>
                </h1>
                <p>مدیریت مصاحبه‌های اختصاص‌یافته، ثبت وضعیت انجام، و امکان واگذاری مصاحبه به سایر سوپروایزرین با تایید طرف مقابل</p>
            </div>
            <div class="mi-stats-row">
                <span class="mi-stat-pill">📋 کل: <?= $total_shown ?></span>
                <span class="mi-stat-pill is-wait">⏳ در انتظار: <?= $pending_shown ?></span>
                <span class="mi-stat-pill is-done">✅ انجام شده: <?= $done_shown ?></span>
                <?php if (count($incoming_transfers) > 0): ?>
                    <span class="mi-stat-pill is-transfer">🔔 درخواست واگذاری جدید: <?= count($incoming_transfers) ?></span>
                <?php endif; ?>
                <button type="button" class="mi-reminder-btn" onclick="triggerTomorrowReminders(this)">
                    📲 ارسال پیامک یادآوری مصاحبه‌های فردا (<?= htmlspecialchars($tomorrow_jalali) ?>)
                </button>
            </div>
        </div>

        <div class="mi-sup-tabs">
            <?php if ($my_sup_id > 0): ?>
                <a href="my-interviews.php?sup=<?= $my_sup_id ?>" class="mi-sup-tab <?= ((string)$view_sup === (string)$my_sup_id) ? 'active' : '' ?>">
                    👤 مصاحبه‌های من (<?= htmlspecialchars($my_sup['fa_name']) ?>)
                    <span class="mi-tab-count"><?= (int)($counts_by_sup[$my_sup_id] ?? 0) ?></span>
                </a>
            <?php endif; ?>
            <a href="my-interviews.php?sup=all" class="mi-sup-tab <?= ($view_sup === 'all') ? 'active' : '' ?>">
                🌐 همه مصاحبه‌ها
                <span class="mi-tab-count"><?= (int)$counts_by_sup['all'] ?></span>
            </a>
            <?php foreach ($supervisors as $s): ?>
                <?php if ((int)$s['id'] === $my_sup_id) continue; ?>
                <a href="my-interviews.php?sup=<?= (int)$s['id'] ?>" class="mi-sup-tab <?= ((int)$view_sup === (int)$s['id']) ? 'active' : '' ?>">
                    <?= htmlspecialchars($s['fa_name']) ?> (<?= htmlspecialchars($s['name']) ?>)
                    <span class="mi-tab-count"><?= (int)($counts_by_sup[(int)$s['id']] ?? 0) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($incoming_transfers)): ?>
        <div class="mi-incoming-box">
            <div class="mi-incoming-title">
                🔔 درخواست‌های واگذاری مصاحبه به شما (نیازمند تایید یا رد)
            </div>
            <div class="mi-incoming-grid">
                <?php foreach ($incoming_transfers as $tr):
                    $from_sup = interviews_find_supervisor($pdo, (int)$tr['from_supervisor_id']);
                    $to_sup = interviews_find_supervisor($pdo, (int)$tr['to_supervisor_id']);
                    $from_label = $from_sup ? ($from_sup['name'] . ' / ' . $from_sup['fa_name']) : 'همکار سوپروایزر';
                    $to_label = $to_sup ? ($to_sup['name'] . ' / ' . $to_sup['fa_name']) : '';
                ?>
                    <div class="mi-incoming-card" id="tr-card-<?= (int)$tr['id'] ?>">
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <strong style="font-size:1rem; color:#0f172a;"><?= htmlspecialchars($tr['class_title']) ?></strong>
                            <span style="font-size:0.75rem; font-weight:800; background:#ffe4e6; color:#152A8C; padding:3px 8px; border-radius:7px;">
                                درخواست از: <?= htmlspecialchars($from_label) ?>
                            </span>
                        </div>
                        <div style="font-size:0.82rem; color:#334155; font-weight:700; line-height:1.7;">
                            <div>👩‍🏫 مدرس کلاس: <?= htmlspecialchars($tr['teacher_name'] ?? 'نامشخص') ?></div>
                            <div>📅 زمان مصاحبه: <strong dir="ltr"><?= htmlspecialchars($tr['interview_date'] ?: 'تعیین نشده') ?><?= !empty($tr['interview_time']) ? ' - ' . htmlspecialchars($tr['interview_time']) : '' ?></strong></div>
                            <?php if ($my_sup_id === 0 && $to_label !== ''): ?>
                                <div>🎯 مقصد واگذاری: <?= htmlspecialchars($to_label) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($tr['note'])): ?>
                                <div>💬 توضیح: <?= htmlspecialchars($tr['note']) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="mi-incoming-actions">
                            <button type="button" class="mi-btn-accept" onclick="respondTransfer(<?= (int)$tr['id'] ?>, 'accept', this)">
                                ✅ تایید و پذیرش مصاحبه
                            </button>
                            <button type="button" class="mi-btn-reject" onclick="respondTransfer(<?= (int)$tr['id'] ?>, 'reject', this)">
                                ❌ رد درخواست
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="mi-panel">
        <div class="mi-filters-bar">
            <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; flex:1;">
                <input type="text" id="miSearchInput" class="mi-search-input" style="min-width:260px;" placeholder="🔍 جستجوی نام کلاس، مدرس، زبان‌آموز یا تاریخ..." oninput="filterMiCards()">
                <select id="miStatusFilter" class="mi-status-select" onchange="filterMiCards()">
                    <option value="all">همه وضعیت‌ها</option>
                    <option value="pending">⏳ در انتظار برگزاری</option>
                    <option value="done">✅ انجام شده</option>
                </select>
            </div>
            <div style="font-size:0.82rem; font-weight:800; color:#475569;" id="miVisibleCount">
                نمایش <?= count($filtered_interviews) ?> مصاحبه
            </div>
        </div>
    </div>

    <?php if (empty($filtered_interviews)): ?>
        <div class="mi-panel" style="text-align:center; padding:48px 20px !important;">
            <div style="font-size:2.6rem; margin-bottom:10px;">🎙</div>
            <h3 style="font-size:1.1rem; font-weight:900; color:#0f172a; margin-bottom:6px;">مصاحبه‌ای در این بخش ثبت نشده است</h3>
            <p style="font-size:0.86rem; color:#64748b; margin:0;">می‌توانید از بخش <strong>EAS</strong> برای هر کلاس مصاحبه فعال کرده و سوپروایزر، تاریخ و ساعت آن را ثبت نمایید.</p>
        </div>
    <?php else: ?>
        <div class="mi-cards-grid" id="miCardsGrid">
            <?php foreach ($filtered_interviews as $item):
                $cid = (int)$item['class_id'];
                $is_done = !empty($item['interview_status']) && (int)$item['interview_status'] === 1;
                $students = $students_by_class[$cid] ?? [];
                $stu_names = implode(' ', array_map(fn($s) => $s['full_name'] . ' ' . $s['username'], $students));
                $search_blob = strtolower($item['class_title'] . ' ' . ($item['teacher_name'] ?? '') . ' ' . $item['_resolved_sup_name'] . ' ' . $item['_resolved_sup_fa'] . ' ' . $item['_norm_date'] . ' ' . $stu_names);
                $is_today = ($item['_norm_date'] !== '' && $item['_norm_date'] === $today_jalali);
                $is_tomorrow = ($item['_norm_date'] !== '' && $item['_norm_date'] === $tomorrow_jalali);
                $pending_tr = $pending_by_class[$cid] ?? null;
                $class_type_fa = $item['class_type'] === 'online' ? 'آنلاین' : ($item['class_type'] === 'private' ? 'خصوصی' : 'حضوری');
            ?>
                <div class="mi-card <?= $is_done ? 'is-completed' : '' ?>"
                     id="mi-card-<?= $cid ?>"
                     data-status="<?= $is_done ? 'done' : 'pending' ?>"
                     data-search="<?= htmlspecialchars($search_blob) ?>">

                    <div class="mi-card-head">
                        <div>
                            <h3 class="mi-class-title">
                                <?= htmlspecialchars($item['class_title']) ?>
                                <span style="font-size:0.73rem; font-weight:800; background:#f1f5f9; border:1px solid #cbd5e1; padding:2px 8px; border-radius:6px; margin-right:6px;">
                                    <?= $class_type_fa ?>
                                </span>
                            </h3>
                            <div class="mi-teacher-sub">
                                👩‍🏫 مدرس: <?= htmlspecialchars($item['teacher_name'] ?: 'تعیین نشده') ?>
                                <?php if (!empty($item['schedule'])): ?>
                                    | 🕒 کلاس: <?= htmlspecialchars($item['schedule']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <label class="mi-done-toggle">
                            <input type="checkbox" <?= $is_done ? 'checked' : '' ?> onchange="toggleMiDone(<?= $cid ?>, this)">
                            <span class="js-done-label"><?= $is_done ? 'انجام شد' : 'ثبت انجام' ?></span>
                        </label>
                    </div>

                    <div class="mi-datetime-banner <?= $is_today ? 'is-today' : ($is_tomorrow ? 'is-tomorrow' : '') ?>">
                        <div class="mi-dt-item">
                            📅 تاریخ: <span dir="ltr"><?= htmlspecialchars($item['_norm_date'] ?: 'تعیین نشده') ?></span>
                            <?php if ($is_today): ?>
                                <span style="background:#51B5B2; color:#fff; font-size:0.7rem; padding:2px 7px; border-radius:999px;">امروز</span>
                            <?php elseif ($is_tomorrow): ?>
                                <span style="background:#d97706; color:#fff; font-size:0.7rem; padding:2px 7px; border-radius:999px;">فردا</span>
                            <?php endif; ?>
                        </div>
                        <div class="mi-dt-item">
                            ⏰ ساعت: <span dir="ltr"><?= htmlspecialchars($item['_norm_time'] ?: '--:--') ?></span>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                        <span class="mi-sup-badge">
                            🎙 مصاحبه‌گیرنده: <?= htmlspecialchars($item['_resolved_sup_name']) ?> (<?= htmlspecialchars($item['_resolved_sup_fa']) ?>)
                        </span>
                        <?php if (!empty($item['interview_reminder_sent_for']) && $item['interview_reminder_sent_for'] === $item['_norm_date']): ?>
                            <span style="font-size:0.72rem; font-weight:800; color:#15803d; background:#dcfce7; padding:3px 8px; border-radius:7px;">
                                📩 پیامک یادآوری ارسال شده
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="mi-students-box">
                        <div class="mi-students-label">
                            <span>👥 زبان‌آموزان کلاس (<?= count($students) ?> نفر)</span>
                        </div>
                        <div class="mi-student-chips">
                            <?php if (empty($students)): ?>
                                <span style="font-size:0.76rem; color:#64748b;">بدون زبان‌آموز ثبت‌شده</span>
                            <?php else: ?>
                                <?php foreach ($students as $st_u): ?>
                                    <span class="mi-student-chip" title="کد: <?= htmlspecialchars($st_u['username']) ?> | تلفن: <?= htmlspecialchars($st_u['phone'] ?? '-') ?>">
                                        <?= htmlspecialchars($st_u['full_name']) ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mi-transfer-box">
                        <?php if ($pending_tr):
                            $tr_to_sup = interviews_find_supervisor($pdo, (int)$pending_tr['to_supervisor_id']);
                            $tr_to_name = $tr_to_sup ? ($tr_to_sup['name'] . ' / ' . $tr_to_sup['fa_name']) : 'سوپروایزر دیگر';
                        ?>
                            <div class="mi-transfer-pending-bar">
                                <span>⏳ در انتظار تایید انتقال توسط: <strong><?= htmlspecialchars($tr_to_name) ?></strong></span>
                                <button type="button" class="mi-btn-cancel-tr" onclick="respondTransfer(<?= (int)$pending_tr['id'] ?>, 'cancel', this)">
                                    لغو درخواست
                                </button>
                            </div>
                        <?php else: ?>
                            <label class="mi-transfer-label">🔄 تخصیص / واگذاری این مصاحبه به سوپروایزر دیگر:</label>
                            <div class="mi-transfer-controls">
                                <select class="mi-transfer-select" id="tr-select-<?= $cid ?>">
                                    <option value="">انتخاب سوپروایزر مقصد...</option>
                                    <?php foreach ($supervisors as $s): ?>
                                        <?php if ((int)$s['id'] === (int)$item['_resolved_sup_id']) continue; ?>
                                        <option value="<?= (int)$s['id'] ?>">
                                            <?= htmlspecialchars($s['fa_name']) ?> (<?= htmlspecialchars($s['name']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="mi-transfer-btn" onclick="requestTransfer(<?= $cid ?>, this)">
                                    ارسال درخواست
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="mi-toast" id="miToast"></div>

<script>
let miToastTimer = null;
function showMiToast(msg, isErr) {
    const el = document.getElementById('miToast');
    if (!el) return;
    el.textContent = msg;
    el.className = 'mi-toast show ' + (isErr ? 'err' : 'ok');
    clearTimeout(miToastTimer);
    miToastTimer = setTimeout(() => el.classList.remove('show'), 3200);
}

function toggleMiDone(classId, chk) {
    const card = document.getElementById('mi-card-' + classId);
    const done = chk.checked ? 1 : 0;
    const lbl = card ? card.querySelector('.js-done-label') : null;

    let fd = new FormData();
    fd.append('action', 'toggle_done');
    fd.append('class_id', classId);
    fd.append('interview_status', done);

    fetch('ajax_interviews.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res && res.success) {
                if (card) {
                    card.classList.toggle('is-completed', done === 1);
                    card.setAttribute('data-status', done === 1 ? 'done' : 'pending');
                }
                if (lbl) lbl.textContent = done === 1 ? 'انجام شد' : 'ثبت انجام';
                showMiToast('✓ ' + res.message, false);
            } else {
                chk.checked = !chk.checked;
                showMiToast((res && res.message) || 'خطا در ثبت وضعیت', true);
            }
        })
        .catch(() => {
            chk.checked = !chk.checked;
            showMiToast('خطا در ارتباط با سرور', true);
        });
}

function requestTransfer(classId, btn) {
    const sel = document.getElementById('tr-select-' + classId);
    const toId = sel ? sel.value : '';
    if (!toId) {
        showMiToast('لطفاً ابتدا سوپروایزر مقصد را از لیست انتخاب کنید.', true);
        return;
    }

    const orig = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'در حال ارسال...';

    let fd = new FormData();
    fd.append('action', 'request_transfer');
    fd.append('class_id', classId);
    fd.append('to_supervisor_id', toId);

    fetch('ajax_interviews.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res && res.success) {
                showMiToast('✓ ' + res.message, false);
                setTimeout(() => window.location.reload(), 1000);
            } else {
                btn.disabled = false;
                btn.textContent = orig;
                showMiToast((res && res.message) || 'خطا در ثبت درخواست واگذاری', true);
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.textContent = orig;
            showMiToast('خطا در ارتباط با سرور', true);
        });
}

function respondTransfer(transferId, decision, btn) {
    btn.disabled = true;
    let fd = new FormData();
    fd.append('action', 'respond_transfer');
    fd.append('transfer_id', transferId);
    fd.append('decision', decision);

    fetch('ajax_interviews.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res && res.success) {
                showMiToast('✓ ' + res.message, false);
                setTimeout(() => window.location.reload(), 900);
            } else {
                btn.disabled = false;
                showMiToast((res && res.message) || 'خطا در انجام عملیات', true);
            }
        })
        .catch(() => {
            btn.disabled = false;
            showMiToast('خطا در ارتباط با سرور', true);
        });
}

function triggerTomorrowReminders(btn) {
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '⏳ در حال بررسی و ارسال پیامک‌ها...';

    let fd = new FormData();
    fd.append('action', 'run_tomorrow_reminders');

    fetch('ajax_interviews.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            btn.disabled = false;
            btn.innerHTML = orig;
            if (res && res.success) {
                showMiToast('✓ ' + res.message, false);
            } else {
                showMiToast((res && res.message) || 'خطا در ارسال یادآوری‌ها', true);
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = orig;
            showMiToast('خطا در ارتباط با سرور', true);
        });
}

function filterMiCards() {
    const q = (document.getElementById('miSearchInput')?.value || '').trim().toLowerCase();
    const st = document.getElementById('miStatusFilter')?.value || 'all';
    const cards = document.querySelectorAll('.mi-card');
    let shown = 0;

    cards.forEach(c => {
        const cSearch = (c.getAttribute('data-search') || '').toLowerCase();
        const cStatus = c.getAttribute('data-status') || 'pending';
        const matchQ = (q === '' || cSearch.includes(q));
        const matchSt = (st === 'all' || cStatus === st);

        if (matchQ && matchSt) {
            c.style.display = 'flex';
            shown++;
        } else {
            c.style.display = 'none';
        }
    });

    const countEl = document.getElementById('miVisibleCount');
    if (countEl) countEl.textContent = 'نمایش ' + shown + ' مصاحبه';
}
</script>

<?php require_once 'layout-end.php'; ?>
