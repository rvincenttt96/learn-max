<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
$title = 'کارنامه';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/jdate.php';
require_role('supervisor');

$tab = $_GET['tab'] ?? 'odd';
$tab = in_array($tab, ['odd', 'even']) ? $tab : 'odd';

$schedule_condition = $tab === 'odd' ? "c.schedule_type = 'odd'" : "c.schedule_type = 'even'";

// Find current teaching term
$current_term_stmt = $pdo->query("SELECT id, title FROM terms t WHERE " . term_sql_teaching('t') . " ORDER BY id DESC LIMIT 1");
$current_term = $current_term_stmt->fetch(PDO::FETCH_ASSOC);
$current_term_id = $current_term ? (int)$current_term['id'] : 0;

// All terms that have classes, ordered by id DESC
$terms_stmt = $pdo->query("
    SELECT t.id, t.title, t.is_archived, COUNT(c.id) as class_count
    FROM terms t
    JOIN classes c ON c.term_id = t.id AND c.is_deleted = 0
    WHERE t.is_deleted = 0
    GROUP BY t.id, t.title, t.is_archived
    ORDER BY t.id DESC
");
$available_terms = $terms_stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$current_term_id && !empty($available_terms)) {
    $current_term_id = (int)$available_terms[0]['id'];
}

$previous_term_id = 0;
foreach ($available_terms as $t) {
    if ((int)$t['id'] < $current_term_id) {
        $previous_term_id = (int)$t['id'];
        break;
    }
}

// Selected term (default to current term)
$selected_term_id = isset($_GET['term_id']) ? (int)$_GET['term_id'] : $current_term_id;
$valid_term_ids = array_column($available_terms, 'id');
if (!in_array($selected_term_id, $valid_term_ids) && !empty($valid_term_ids)) {
    $selected_term_id = $current_term_id;
}

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.schedule, c.schedule_type, u.full_name as teacher_name, t.title as term_title
    FROM classes c
    JOIN users u ON c.teacher_id = u.id
    LEFT JOIN terms t ON c.term_id = t.id
    WHERE c.term_id = :term_id
    AND c.is_deleted = 0
    AND ($schedule_condition)
    ORDER BY c.title
");
$stmt->execute([':term_id' => $selected_term_id]); 
$classes = $stmt->fetchAll();
?>

<link href="../../assets/css/supervisor/supervisor-report-card.css?v=<?= time() ?>" rel="stylesheet">

<div class="report-card-top-bar mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <!-- Term Dropdown -->
        <div class="d-flex align-items-center gap-2 term-select-group">
            <span class="term-label">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="me-1 text-danger"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                انتخاب ترم:
            </span>
            <select id="termSelect" class="form-select custom-term-select" onchange="switchTerm(this.value)">
                <?php foreach ($available_terms as $t): ?>
                    <?php 
                        $t_title = htmlspecialchars($t['title']);
                        $extra = '';
                        if ($t['id'] == $current_term_id) {
                            $extra = ' (ترم جاری)';
                        } elseif ($t['id'] == $previous_term_id) {
                            $extra = ' (ترم قبل)';
                        }
                    ?>
                    <option value="<?= $t['id'] ?>" <?= $selected_term_id == $t['id'] ? 'selected' : '' ?>>
                        <?= $t_title . $extra ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Day Tabs -->
        <ul class="nav nav-tabs schedule-tabs mb-0">
            <li class="nav-item">
                <a class="nav-link text-white <?= $tab == 'odd' ? 'active' : '' ?>" href="?tab=odd&term_id=<?= $selected_term_id ?>">Sun/Tue/Thu</a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-white <?= $tab == 'even' ? 'active' : '' ?>" href="?tab=even&term_id=<?= $selected_term_id ?>">Sat/Mon/Wed</a>
            </li>
        </ul>
    </div>
</div>

<script>
function switchTerm(termId) {
    const url = new URL(window.location.href);
    url.searchParams.set('term_id', termId);
    window.location.href = url.toString();
}
</script>

<?php if (empty($classes)): ?>
    <div class="card">
        <div class="card-header">
            Featured
        </div>
        <div class="card-body text-center py-5">
            <div style="font-size: 3rem; margin-bottom: 20px;">📊</div>
            <h4>کلاسی در این ترم و بازه زمانی یافت نشد...</h4>
        </div>
    </div>
<?php else: ?>
    <div class="row">
        <?php foreach ($classes as $class): ?>
        <div class="col-12 col-md-6 col-lg-4 mb-4">
            <div class="report-card-class">
                <div class="class-header">
                    <h5 class="mb-1"><?= htmlspecialchars($class['title']) ?><?= function_exists('class_live_dot') ? class_live_dot($class) : '' ?></h5>
                    <small class="text-muted">Instructor: <?= htmlspecialchars($class['teacher_name']) ?></small>
                </div>
                <div class="class-body">
                    <a href="view-class-report.php?class_id=<?= $class['id'] ?>" class="btn btn-primary w-100">
                        Check the Report card 
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>
