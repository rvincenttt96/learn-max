<?php
require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/qc.php';
require_role('supervisor');

$title = 'Teacher QC Management';
$current_page = 'qc.php';
require_once 'layout.php';

qc_ensure_schema($pdo);

// Available terms
$open_terms = term_open_rows($pdo);
$selected_term_id = (int)($_GET['term_id'] ?? 0);
if (!$selected_term_id) {
    $teaching_term = term_pick_teaching($open_terms);
    $selected_term_id = $teaching_term ? (int)$teaching_term['id'] : (!empty($open_terms[0]['id']) ? (int)$open_terms[0]['id'] : 0);
}

// Find all teachers who have classes in this term (or all active teachers)
$st_teachers = $pdo->prepare("
    SELECT DISTINCT u.id, u.full_name, u.username, u.avatar
    FROM users u
    JOIN classes c ON u.id = c.teacher_id
    WHERE u.role = 'teacher'
      AND IFNULL(u.is_deleted, 0) = 0
      AND c.term_id = ?
      AND c.is_deleted = 0
    ORDER BY u.full_name ASC
");
$st_teachers->execute([$selected_term_id]);
$teachers = $st_teachers->fetchAll(PDO::FETCH_ASSOC);

// If no teachers in that term, load all teachers
if (empty($teachers)) {
    $st_all = $pdo->query("SELECT id, full_name, username, avatar FROM users WHERE role = 'teacher' AND IFNULL(is_deleted, 0) = 0 ORDER BY full_name ASC");
    $teachers = $st_all->fetchAll(PDO::FETCH_ASSOC);
}

// Pre-calculate QC data for each teacher
$teacher_data = [];
foreach ($teachers as $t) {
    $t_qc = qc_calculate_teacher_overall($pdo, $t['id'], $selected_term_id);
    $teacher_data[] = [
        'teacher' => $t,
        'qc' => $t_qc,
    ];
}
?>

<style>
.sqc-shell {
    display: flex;
    flex-direction: column;
    gap: 20px;
    padding-bottom: 50px;
}
.sqc-header-card {
    background: rgba(255, 255, 255, 0.05);
    border: 1.5px solid rgba(255, 255, 255, 0.12);
    backdrop-filter: blur(14px);
    border-radius: 20px;
    padding: 24px;
}
.sqc-teacher-card {
    background: rgba(255, 255, 255, 0.035);
    border: 1px solid rgba(255, 255, 255, 0.09);
    border-radius: 18px;
    padding: 20px 24px;
    transition: all 0.2s ease;
}
.sqc-teacher-card:hover {
    border-color: rgba(244, 63, 94, 0.35);
}
.sqc-score-badge {
    font-size: 1.35rem;
    font-weight: 900;
    font-family: 'YekanBakhFaNum', sans-serif;
    padding: 6px 16px;
    border-radius: 14px;
    display: inline-block;
}
.sqc-num-input {
    width: 65px;
    text-align: center;
    font-weight: 700;
    font-family: 'YekanBakhFaNum', monospace;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.2);
    color: #fff;
    border-radius: 10px;
    padding: 5px;
}
.sqc-num-input:focus {
    background: rgba(255, 255, 255, 0.15);
    border-color: #f43f5e;
    color: #fff;
    outline: none;
}
.sqc-item-label {
    font-size: 0.75rem;
    color: #94a3b8;
    font-weight: 600;
    margin-bottom: 3px;
    display: block;
}
</style>

<div class="container-fluid sqc-shell">

    <!-- Header & Filters -->
    <div class="sqc-header-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h1 class="h3 fw-bold text-white mb-1">🎯 سیستم کنترل کیفیت اساتید (Teacher QC)</h1>
                <p class="text-muted small mb-0">نمرات کلاسی بر اساس الگوریتم ۶ گانه خودکار و ارزیابی مستقیم سوپروایزر (۴۰ نمره)</p>
            </div>
            <div class="d-flex align-items-center gap-3">
                <form method="GET" class="d-flex align-items-center gap-2">
                    <label class="text-muted small mb-0">ترم:</label>
                    <select name="term_id" class="form-select form-select-sm bg-dark text-white border-secondary" onchange="this.form.submit()">
                        <?php foreach ($open_terms as $ot): ?>
                            <option value="<?= (int)$ot['id'] ?>" <?= $selected_term_id == $ot['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ot['title'] ?? ('ترم ' . $ot['id'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>

        <hr class="my-3 border-secondary">

        <div class="row align-items-center g-3">
            <div class="col-md-6">
                <input type="text" id="teacherSearch" class="form-control form-control-sm bg-dark text-white border-secondary" placeholder="جستجوی نام یا نام‌کاربری معلم..." oninput="filterTeachers()">
            </div>
            <div class="col-md-6 text-md-start">
                <span class="badge bg-secondary">تعداد اساتید: <span id="teacherCount"><?= count($teacher_data) ?></span></span>
            </div>
        </div>
    </div>

    <!-- Teacher Cards List -->
    <div class="d-flex flex-column gap-3" id="teachersContainer">
        <?php foreach ($teacher_data as $td): 
            $t = $td['teacher'];
            $qc = $td['qc'];
            $tid = (int)$t['id'];
            $sup = $qc['supervisor_scores'];
            $ov = $qc['overall_mark'];

            $ov_badge_class = 'bg-danger text-white';
            if ($ov >= 90) $ov_badge_class = 'bg-success text-white';
            elseif ($ov >= 75) $ov_badge_class = 'bg-info text-dark';
            elseif ($ov >= 60) $ov_badge_class = 'bg-warning text-dark';
        ?>
        <div class="sqc-teacher-card" data-teacher-name="<?= htmlspecialchars(mb_strtolower($t['full_name'] . ' ' . $t['username'], 'UTF-8')) ?>">
            <div class="row align-items-center g-3">
                <!-- Teacher Info -->
                <div class="col-lg-3 col-md-4">
                    <div class="d-flex align-items-center gap-3">
                        <img src="<?= $t['avatar'] ? htmlspecialchars($t['avatar']) : '../../uploads/avatars/daweid-icon-7797704_640.png' ?>" 
                             class="rounded-circle" width="50" height="50" style="object-fit:cover;">
                        <div>
                            <div class="fw-bold text-white"><?= htmlspecialchars($t['full_name']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($t['username']) ?> · <?= count($qc['classes']) ?> کلاس</small>
                        </div>
                    </div>
                </div>

                <!-- Automated Class Average -->
                <div class="col-lg-2 col-md-3 text-center">
                    <span class="sqc-item-label">میانگین کلاس‌ها</span>
                    <span class="h5 fw-bold text-warning mb-0" id="sup-teacher-avg-<?= $tid ?>" style="font-family:'YekanBakhFaNum'"><?= $qc['classes_avg_60'] ?></span>
                    <small class="text-muted"> / ۶۰</small>
                </div>

                <!-- Supervisor 4 Manual Inputs -->
                <div class="col-lg-5 col-md-5">
                    <form onsubmit="saveSupervisorScores(event, <?= $tid ?>)" class="d-flex align-items-center justify-content-between flex-wrap gap-2" id="form-sup-<?= $tid ?>">
                        <input type="hidden" name="teacher_id" value="<?= $tid ?>">
                        <input type="hidden" name="term_id" value="<?= $selected_term_id ?>">

                        <?php 
                        $manual_defs = [
                            'observation' => 'Observation',
                            'poll' => 'Poll',
                            'subs' => 'Subs',
                            'courses_attendance' => 'Attendance',
                        ];
                        foreach ($manual_defs as $mkey => $mlabel): 
                            $is_m_ex = !empty($sup['is_exempt'][$mkey]);
                        ?>
                        <div class="text-center" id="man-box-<?= $tid ?>-<?= $mkey ?>">
                            <div class="d-flex align-items-center justify-content-between gap-1 mb-1">
                                <span class="sqc-item-label mb-0 item-label <?= $is_m_ex ? 'text-muted text-decoration-line-through' : '' ?>"><?= $mlabel ?></span>
                                <button type="button" 
                                        class="btn btn-link p-0 text-decoration-none btn-ex-toggle <?= $is_m_ex ? 'text-info' : 'text-danger' ?>" 
                                        style="font-size:0.65rem; line-height:1;" 
                                        onclick="toggleManualExemption(<?= $tid ?>, <?= $selected_term_id ?>, '<?= $mkey ?>')"
                                        title="<?= $is_m_ex ? 'فعال‌سازی مجدد این پارامتر دستی' : 'بی‌اثر کردن این پارامتر دستی و توزیع ۴۰ نمره بین سایر پارامترهای دستی فعال' ?>">
                                    <?= $is_m_ex ? '↺ فعال' : '× بی‌اثر' ?>
                                </button>
                            </div>
                            <input type="number" step="0.5" min="0" max="10" name="<?= $mkey ?>" 
                                   class="sqc-num-input <?= $is_m_ex ? 'opacity-25' : '' ?>" 
                                   value="<?= $sup[$mkey] ?>" 
                                   <?= $is_m_ex ? 'readonly style="pointer-events:none; opacity:0.35;"' : '' ?>>
                        </div>
                        <?php endforeach; ?>

                        <div class="d-flex align-items-end">
                            <button type="submit" class="btn btn-sm btn-outline-info" title="ذخیره نمرات ارزیابی">
                                ✓ ذخیره
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Overall Mark & Drilldown Button -->
                <div class="col-lg-2 col-md-12 text-center text-lg-start d-flex align-items-center justify-content-center justify-content-lg-end gap-3">
                    <div class="text-center">
                        <span class="sqc-item-label">نمره کل QC</span>
                        <span class="sqc-score-badge <?= $ov_badge_class ?>" id="badge-overall-<?= $tid ?>"><?= $ov ?></span>
                    </div>
                    <button class="btn btn-sm btn-outline-light" type="button" data-bs-toggle="collapse" data-bs-target="#drillDownSup-<?= $tid ?>">
                        کلاس‌ها ▼
                    </button>
                </div>
            </div>

            <!-- Drilldown of Classes for this teacher -->
            <div class="collapse mt-3" id="drillDownSup-<?= $tid ?>">
                <div class="p-3 rounded" style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06);">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="text-white fw-bold mb-0">ریز نمرات ۶ پارامتر کلاسی (با امکان بی‌اثر کردن به تفکیک کلاس):</h6>
                        <small class="text-muted">در صورت بی‌اثر شدن هر پارامتر، نمره ۱۰ امتیازی آن بین سایرین بازتوزیع می‌شود.</small>
                    </div>
                    <?php if (empty($qc['classes'])): ?>
                        <small class="text-muted">کلاسی در این ترم برای این استاد یافت نشد.</small>
                    <?php else: ?>
                        <div class="row g-2">
                            <?php 
                            $item_map = [
                                'roll_call' => 'رول‌کال',
                                'quizzes' => 'کوییز و نمرات',
                                'session_plan' => 'ترم پلن',
                                'error_gravity' => 'ارور گرویتی',
                                'assignments' => 'تکالیف',
                                'voice_plan' => 'ویس پلن',
                            ];
                            foreach ($qc['classes'] as $c): 
                                $cid = (int)$c['class_id'];
                                $it = $c['items'];
                            ?>
                            <div class="col-md-6" id="sup-class-card-<?= $cid ?>">
                                <div class="p-2 rounded" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06);">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <strong class="text-white small"><?= htmlspecialchars($c['class_title']) ?></strong>
                                        <span class="badge bg-dark border border-secondary" id="sup-class-score-<?= $cid ?>"><?= $c['total_score'] ?> / ۶۰</span>
                                    </div>
                                    <div class="d-flex gap-2 flex-wrap small">
                                        <?php foreach ($item_map as $ikey => $ilabel):
                                            $it_data = $it[$ikey] ?? [];
                                            $is_ex = !empty($it_data['is_exempt']);
                                        ?>
                                        <div class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded <?= $is_ex ? 'bg-secondary bg-opacity-25 border border-secondary border-dashed' : 'bg-secondary bg-opacity-50 border border-secondary' ?>" 
                                             id="sup-item-<?= $cid ?>-<?= $ikey ?>" style="font-size:0.75rem;">
                                            <span class="item-text <?= $is_ex ? 'text-muted text-decoration-line-through' : 'text-light' ?>"><?= $ilabel ?>:</span>
                                            <span class="item-score">
                                                <?php if ($is_ex): ?>
                                                    <span class="text-warning fw-bold">بی‌اثر</span>
                                                <?php else: ?>
                                                    <strong><?= $it_data['score'] ?? 0 ?></strong>/<?= round($c['item_weight'] ?? 10, 1) ?>
                                                <?php endif; ?>
                                            </span>
                                            <button type="button" 
                                                    class="btn btn-link p-0 text-decoration-none <?= $is_ex ? 'text-info' : 'text-danger' ?> ms-1" 
                                                    style="font-size:0.7rem; line-height:1;" 
                                                    onclick="toggleItemExemption(<?= $cid ?>, '<?= $ikey ?>', <?= $tid ?>, <?= $selected_term_id ?>)"
                                                    title="<?= $is_ex ? 'فعال‌سازی مجدد این پارامتر برای این کلاس' : 'بی‌اثر کردن این پارامتر برای این کلاس و تقسیم نمره آن بین سایر پارامترها' ?>">
                                                <?= $is_ex ? '↺ فعال' : '× بی‌اثر' ?>
                                            </button>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

</div>

<script>
function filterTeachers() {
    const q = (document.getElementById('teacherSearch').value || '').trim().toLowerCase();
    const cards = document.querySelectorAll('.sqc-teacher-card');
    let visible = 0;
    cards.forEach(c => {
        const name = c.getAttribute('data-teacher-name') || '';
        if (q === '' || name.includes(q)) {
            c.style.display = 'block';
            visible++;
        } else {
            c.style.display = 'none';
        }
    });
    document.getElementById('teacherCount').textContent = visible;
}

function saveSupervisorScores(e, teacherId) {
    e.preventDefault();
    const form = document.getElementById('form-sup-teacher-' + teacherId) || document.getElementById('form-sup-' + teacherId);
    const fd = new FormData(form);

    fetch('ajax_qc_save.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const badge = document.getElementById('badge-overall-' + teacherId);
            if (badge && data.overall_mark !== undefined) {
                badge.textContent = data.overall_mark;
                badge.className = 'sqc-score-badge ' + (
                    data.overall_mark >= 90 ? 'bg-success text-white' :
                    data.overall_mark >= 75 ? 'bg-info text-dark' :
                    data.overall_mark >= 60 ? 'bg-warning text-dark' : 'bg-danger text-white'
                );
            }
            alert(data.message || 'ارزیابی ذخیره شد.');
        } else {
            alert('خطا: ' + (data.message || 'خطا در ذخیره'));
        }
    })
    .catch(err => {
        alert('خطا در برقراری ارتباط با سرور.');
    });
}

function toggleItemExemption(classId, itemKey, teacherId, termId) {
    const fd = new FormData();
    fd.append('class_id', classId);
    fd.append('item_key', itemKey);
    fd.append('teacher_id', teacherId);
    fd.append('term_id', termId);

    fetch('ajax_qc_exemption.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const pill = document.getElementById('sup-item-' + classId + '-' + itemKey);
            if (pill) {
                const btn = pill.querySelector('button');
                const textSpan = pill.querySelector('.item-text');
                const scoreSpan = pill.querySelector('.item-score');

                if (data.is_exempt) {
                    pill.className = 'd-inline-flex align-items-center gap-1 px-2 py-1 rounded bg-secondary bg-opacity-25 border border-secondary border-dashed';
                    if (textSpan) {
                        textSpan.classList.add('text-muted', 'text-decoration-line-through');
                    }
                    if (scoreSpan) {
                        scoreSpan.innerHTML = '<span class="text-warning fw-bold">بی‌اثر</span>';
                    }
                    if (btn) {
                        btn.className = 'btn btn-link p-0 text-decoration-none text-info ms-1';
                        btn.innerHTML = '↺ فعال';
                        btn.title = 'فعال‌سازی مجدد این پارامتر برای این کلاس';
                    }
                } else {
                    pill.className = 'd-inline-flex align-items-center gap-1 px-2 py-1 rounded bg-secondary bg-opacity-50 border border-secondary';
                    if (textSpan) {
                        textSpan.classList.remove('text-muted', 'text-decoration-line-through');
                    }
                    if (scoreSpan) {
                        scoreSpan.innerHTML = '<strong>' + data.item_score + '</strong>/' + (data.item_weight || 10);
                    }
                    if (btn) {
                        btn.className = 'btn btn-link p-0 text-decoration-none text-danger ms-1';
                        btn.innerHTML = '× بی‌اثر';
                        btn.title = 'بی‌اثر کردن این پارامتر برای این کلاس و تقسیم نمره آن بین سایر پارامترها';
                    }
                }
            }

            // Update class total score badge
            const clsBadge = document.getElementById('sup-class-score-' + classId);
            if (clsBadge) {
                clsBadge.textContent = data.class_score + ' / ۶۰';
            }

            // Update teacher class average
            const avgBadge = document.getElementById('sup-teacher-avg-' + teacherId);
            if (avgBadge) {
                avgBadge.textContent = data.classes_avg_60;
            }

            // Update overall score badge
            const ovBadge = document.getElementById('badge-overall-' + teacherId);
            if (ovBadge && data.overall_mark !== undefined) {
                ovBadge.textContent = data.overall_mark;
                ovBadge.className = 'sqc-score-badge ' + (
                    data.overall_mark >= 90 ? 'bg-success text-white' :
                    data.overall_mark >= 75 ? 'bg-info text-dark' :
                    data.overall_mark >= 60 ? 'bg-warning text-dark' : 'bg-danger text-white'
                );
            }
        } else {
            alert('خطا: ' + (data.message || 'خطا در عملیات'));
        }
    })
    .catch(err => {
        alert('خطا در برقراری ارتباط با سرور.');
    });
}

function toggleManualExemption(teacherId, termId, itemKey) {
    const fd = new FormData();
    fd.append('is_manual', '1');
    fd.append('teacher_id', teacherId);
    fd.append('term_id', termId);
    fd.append('item_key', itemKey);

    fetch('ajax_qc_exemption.php', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const box = document.getElementById('man-box-' + teacherId + '-' + itemKey);
            if (box) {
                const btn = box.querySelector('.btn-ex-toggle') || box.querySelector('button');
                const label = box.querySelector('.item-label') || box.querySelector('.sqc-item-label');
                const input = box.querySelector('input');

                if (data.is_exempt) {
                    if (label) label.classList.add('text-muted', 'text-decoration-line-through');
                    if (input) {
                        input.style.pointerEvents = 'none';
                        input.style.opacity = '0.35';
                        input.readOnly = true;
                    }
                    if (btn) {
                        btn.className = 'btn btn-link p-0 text-decoration-none btn-ex-toggle text-info';
                        btn.innerHTML = '↺ فعال';
                        btn.title = 'فعال‌سازی مجدد این پارامتر دستی';
                    }
                } else {
                    if (label) label.classList.remove('text-muted', 'text-decoration-line-through');
                    if (input) {
                        input.style.pointerEvents = '';
                        input.style.opacity = '1';
                        input.readOnly = false;
                    }
                    if (btn) {
                        btn.className = 'btn btn-link p-0 text-decoration-none btn-ex-toggle text-danger';
                        btn.innerHTML = '× بی‌اثر';
                        btn.title = 'بی‌اثر کردن این پارامتر دستی و توزیع ۴۰ نمره بین سایر پارامترهای فعال';
                    }
                }
            }

            // Update overall score badge
            const ovBadge = document.getElementById('badge-overall-' + teacherId);
            if (ovBadge && data.overall_mark !== undefined) {
                ovBadge.textContent = data.overall_mark;
                ovBadge.className = 'sqc-score-badge ' + (
                    data.overall_mark >= 90 ? 'bg-success text-white' :
                    data.overall_mark >= 75 ? 'bg-info text-dark' :
                    data.overall_mark >= 60 ? 'bg-warning text-dark' : 'bg-danger text-white'
                );
            }
        } else {
            alert('خطا: ' + (data.message || 'خطا در عملیات'));
        }
    })
    .catch(err => {
        alert('خطا در برقراری ارتباط با سرور.');
    });
}
</script>

<?php require_once 'layout-end.php'; ?>
