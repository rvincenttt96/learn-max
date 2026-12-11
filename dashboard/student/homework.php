<?php
$title = 'وضعیت تکالیف';
require_once 'layout.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/jdate.php';
require_role('student');

$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT c.id, c.title, c.schedule, c.schedule_type
    FROM classes c
    JOIN class_students cs ON c.id = cs.class_id
    JOIN terms t ON c.term_id = t.id
    WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0 AND " . term_sql_teaching('t') . "
    ORDER BY c.title
");
$stmt->execute([$user_id]);
$classes = $stmt->fetchAll();

$class_sessions = [];
foreach ($classes as $class) {
    $stmt = $pdo->prepare("
        SELECT d AS class_date FROM (
            SELECT DISTINCT class_date AS d
            FROM attendance
            WHERE class_date != '0000-00-00'
              AND class_date IS NOT NULL
              AND class_date >= '1900-01-01'
              AND class_id = ?
            UNION
            SELECT DISTINCT homework_date AS d
            FROM homework_status
            WHERE homework_date != '0000-00-00'
              AND homework_date IS NOT NULL
              AND homework_date >= '1900-01-01'
              AND class_id = ?
        ) dates
        ORDER BY d ASC
        LIMIT 14
    ");
    $stmt->execute([$class['id'], $class['id']]);
    $sessions = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    sort($sessions);
    while (count($sessions) < 14) {
        $sessions[] = null;
    }
    $class_sessions[$class['id']] = $sessions;
}
?>

<link href="../../assets/css/student/student-homework.css?v=<?= time() ?>" rel="stylesheet">


<?php if (empty($classes)): ?>
    <div class="card">
        <div class="card-body text-center py-5">
            <div style="font-size: 3rem; margin-bottom: 20px;">📝</div>
            <h4>کلاسی برای شما ثبت نشده است</h4>
        </div>
    </div>
<?php else: ?>
    <?php foreach ($classes as $class): ?>
    <div class="card mb-4">
        <div class="card-header text-white">
            <h5 class="mb-0"><?= htmlspecialchars($class['title']) ?><?= class_live_dot($class) ?></h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <?php for ($i = 1; $i <= 14; $i++): ?>
                                <th><?= st_t('homework_item', 'تکلیف') ?> <?= $i ?></th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
						<?php
						// Load all published assignments + student submission/review for this class
						$asgReviews = [];
						$asgList = [];
						try {
							$asgSt = $pdo->prepare("
								SELECT a.id AS asg_id, a.session_no, a.title,
								       s.id AS sub_id, s.stored_name, s.submitted_at,
								       s.review_status, s.feedback, s.graded_at
								FROM assignments a
								LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.student_id = ?
								WHERE a.class_id = ? AND a.status = 'published'
								ORDER BY a.session_no ASC, a.id DESC
							");
							$asgSt->execute([$user_id, $class['id']]);
							foreach ($asgSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
								$asgList[] = $ar;
								$sn = (int)$ar['session_no'];
								$rev = trim((string)($ar['review_status'] ?? ''));
								if ($sn >= 1 && $sn <= 14 && $rev !== '' && !isset($asgReviews[$sn])) {
									$asgReviews[$sn] = $ar;
								}
							}
						} catch (Throwable $e) {}
						?>
						<?php for ($i = 0; $i < 14; $i++): ?>
							<?php 
							$date = $class_sessions[$class['id']][$i];
							$asgRev = $asgReviews[$i + 1] ?? null;
							$status = false;
							if ($date) {
								$stmt = $pdo->prepare("
									SELECT status FROM homework_status 
									WHERE class_id = ? AND user_id = ? AND homework_date = ?
								");
								$stmt->execute([$class['id'], $user_id, $date]);
								$status = $stmt->fetchColumn();
							}
							// Teacher's explicit review in Assignments always takes precedence for that session
							if ($asgRev && !empty($asgRev['review_status'])) {
								$status = $asgRev['review_status'];
							}
							if ($date || $asgRev):
								$status_class = '';
								$status_text = '';
								switch($status) {
									case 'complete':
										$status_class = 'bg-success';
										$status_text = st_t('hw_done', 'کامل / انجام شده');
										break;
									case 'incomplete':
										$status_class = 'bg-warning';
										$status_text = st_t('hw_incomplete', 'ناقص');
										break;
									case 'not_submitted':
										$status_class = 'bg-danger';
										$status_text = st_t('hw_not_submitted', 'عدم تحویل');
										break;
									default:
										$status_class = 'bg-secondary';
										$status_text = st_t('hw_none', 'بدون تکلیف');
								}
							?>
							<td class="text-center <?= $status_class ?> text-white"<?= ($asgRev && !empty($asgRev['feedback'])) ? (' title="' . htmlspecialchars((string)$asgRev['feedback'], ENT_QUOTES, 'UTF-8') . '"') : '' ?>>
								<div><?= $date ? (st_is_en() ? date('M d', strtotime($date)) : jdate('m/d', strtotime($date))) : ('جلسه ' . ($i + 1)) ?></div>
								<small><?= $status_text ?></small>
							</td>
							<?php else: ?>
							<td class="text-center text-muted">-</td>
							<?php endif; ?>
						<?php endfor; ?>
                        </tr>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($asgList)): ?>
            <div class="mt-3 pt-3" style="border-top: 1px solid rgba(255,255,255,0.1);">
                <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                    <strong style="font-size:0.92rem;color:#f8fafc;">نتیجه بررسی تکالیف ارسالی (Assignments)</strong>
                    <a href="assignments.php" style="font-size:0.82rem;color:#93c5fd;text-decoration:none;">مشاهده و ارسال تکالیف ←</a>
                </div>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($asgList as $al):
                        $rev = trim((string)($al['review_status'] ?? ''));
                        $hasSub = !empty($al['stored_name']) || !empty($al['submitted_at']);
                        if ($rev === 'complete') {
                            $badgeBg = 'rgba(16,185,129,0.2)'; $badgeBorder = 'rgba(52,211,153,0.55)'; $badgeColor = '#6ee7b7'; $badgeText = 'کامل';
                        } elseif ($rev === 'incomplete') {
                            $badgeBg = 'rgba(245,158,11,0.2)'; $badgeBorder = 'rgba(251,191,36,0.55)'; $badgeColor = '#fde68a'; $badgeText = 'ناقص';
                        } elseif ($rev === 'not_submitted') {
                            $badgeBg = 'rgba(239,68,68,0.2)'; $badgeBorder = 'rgba(248,113,113,0.55)'; $badgeColor = '#7DD3D1'; $badgeText = 'عدم تحویل';
                        } elseif ($hasSub) {
                            $badgeBg = 'rgba(59,130,246,0.18)'; $badgeBorder = 'rgba(96,165,250,0.45)'; $badgeColor = '#93c5fd'; $badgeText = 'ارسال‌شده · در انتظار بررسی معلم';
                        } else {
                            $badgeBg = 'rgba(148,163,184,0.14)'; $badgeBorder = 'rgba(148,163,184,0.35)'; $badgeColor = '#cbd5e1'; $badgeText = 'تحویل نشده';
                        }
                    ?>
                    <a href="assignment.php?id=<?= (int)$al['asg_id'] ?>" class="text-decoration-none d-flex align-items-start justify-content-between flex-wrap gap-2 p-2 px-3" style="border-radius:10px;border:1px solid rgba(255,255,255,0.1);background:rgba(15,23,42,0.55);">
                        <div style="min-width:0;flex:1 1 200px;">
                            <div style="font-size:0.88rem;font-weight:700;color:#f8fafc;">
                                <span dir="ltr" style="color:#93c5fd;margin-left:6px;font-variant-numeric:tabular-nums;">S.<?= (int)$al['session_no'] ?></span>
                                <?= htmlspecialchars((string)$al['title'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            <?php if (trim((string)($al['feedback'] ?? '')) !== ''): ?>
                                <div style="font-size:0.82rem;color:#e2e8f0;margin-top:4px;line-height:1.5;">توضیح معلم: <?= htmlspecialchars((string)$al['feedback'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                        </div>
                        <span style="font-size:0.78rem;font-weight:700;padding:4px 10px;border-radius:999px;background:<?= $badgeBg ?>;border:1px solid <?= $badgeBorder ?>;color:<?= $badgeColor ?>;white-space:nowrap;"><?= $badgeText ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once 'layout-end.php'; ?>