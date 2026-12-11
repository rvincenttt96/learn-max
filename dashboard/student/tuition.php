<?php
/**
 * Student Registration & Online Tuition Payment (Zibal IPG)
 * 100% READ-ONLY on page load: NEVER creates or modifies any row in ghazali1_Acc!
 * Mid-term paid/settled students always show as «تسویه شده» with ZERO fake debt.
 */

$title = 'ثبت‌نام و پرداخت شهریه';
$current_page = 'tuition.php';
require_once 'layout.php';
require_once '../../includes/accounting.php';
require_once '../../includes/zibal.php';

zibal_ensure_schema($pdo);

if (empty($_SESSION['tuition_csrf'])) {
    $_SESSION['tuition_csrf'] = bin2hex(random_bytes(24));
}
$csrf_token = (string)$_SESSION['tuition_csrf'];

// Load student full profile (including phone for Zibal mobile pre-fill & acc fallback matching)
$st_user = $pdo->prepare("SELECT id, full_name, username, phone FROM users WHERE id = ? LIMIT 1");
$st_user->execute([$user_id]);
$student_profile = $st_user->fetch(PDO::FETCH_ASSOC) ?: [
    'id' => $user_id,
    'full_name' => $display_name,
    'username' => $username,
    'phone' => '',
];

// Current teaching classes (for suggesting level in upcoming term registration)
$st_cls = $pdo->prepare("
    SELECT c.id, c.title, c.class_type, t.title AS term_title, t.accounting_term_id
    FROM classes c
    JOIN class_students cs ON cs.class_id = c.id
    LEFT JOIN terms t ON t.id = c.term_id
    WHERE cs.user_id = ? AND c.is_deleted = 0 AND IFNULL(c.is_archived, 0) = 0
    ORDER BY c.id DESC
");
$st_cls->execute([$user_id]);
$student_classes = $st_cls->fetchAll(PDO::FETCH_ASSOC);

// Auto-reconcile any unfinished/abandoned Zibal sessions BEFORE loading accounting rows!
try {
    zibal_reconcile_student_payments($pdo, (int)$user_id, $student_profile);
} catch (Throwable $e) {
    // non-fatal
}

// Read-only accounting records from ghazali1_Acc
$acc_error = '';
$acc_rows = [];
$upcoming_terms_available = [];
try {
    $acc_rows = zibal_student_acc_rows($student_profile);

    // Find the immediate next upcoming term (e.g. زمستان 1) for optional online registration
    $next_upcoming = term_pick_upcoming(term_open_rows($pdo));
    if ($next_upcoming) {
        $aid = trim((string)($next_upcoming['accounting_term_id'] ?? ''));
        // Only show "new registration" card if student does NOT already have a row in ghazali1_Acc for this term
        if ($aid !== '' && !isset($acc_rows[$aid])) {
            $upcoming_terms_available[] = [
                'panel_term' => $next_upcoming,
                'acc_term_id' => $aid,
                'levels' => zibal_term_levels_with_fees($aid),
            ];
        }
    }
} catch (Throwable $e) {
    $acc_error = 'در حال حاضر امکان دریافت اطلاعات مالی از سیستم حسابداری وجود ندارد. لطفاً کمی بعد دوباره تلاش کنید.';
}

// Recent online Zibal payments by this student
$st_hist = $pdo->prepare("
    SELECT *
    FROM zibal_payments
    WHERE user_id = ?
    ORDER BY id DESC
    LIMIT 15
");
$st_hist->execute([$user_id]);
$payment_history = $st_hist->fetchAll(PDO::FETCH_ASSOC);

// Separate current-term debts vs past-term overdue debts (بدهی معوقه ترم‌های گذشته)
$current_debt_rows = [];
$overdue_debt_rows = [];
$settled_rows = [];
$total_current_debt = 0;
$total_overdue_debt = 0;

foreach ($acc_rows as $tid => $r) {
    $st_str = strtolower(trim((string)($r['status'] ?? '')));
    $debt = (int)($r['debt'] ?? 0);
    $term_status = strtolower(trim((string)($r['term_status'] ?? '')));

    if ($st_str === 'paid' || $debt <= 0) {
        $settled_rows[] = $r;
    } elseif ($st_str === 'unpaid' && $debt > 0) {
        if ($term_status === 'completed') {
            $overdue_debt_rows[] = $r;
            $total_overdue_debt += $debt;
        } else {
            $current_debt_rows[] = $r;
            $total_current_debt += $debt;
        }
    } elseif ($term_status === 'active') {
        $settled_rows[] = $r;
    }
}
$active_debt_rows = array_merge($current_debt_rows, $overdue_debt_rows);
$grand_total_debt = $total_current_debt + $total_overdue_debt;

$zibal_cfg = zibal_config();
$err_banner = trim((string)($_GET['err'] ?? ''));
?>

<style>
.tuition-wrap {
    max-width: 980px;
    margin: 0 auto;
    padding: 8px 4px 40px;
}
.tuition-card {
    background: rgba(255, 255, 255, 0.07);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 20px;
    padding: 22px;
    color: #fff;
    margin-bottom: 20px;
}
.tuition-card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 16px;
}
.tuition-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 0.85rem;
    font-weight: 600;
}
.tuition-badge.is-paid {
    background: rgba(16, 185, 129, 0.2);
    border: 1px solid rgba(16, 185, 129, 0.55);
    color: #6ee7b7;
}
.tuition-badge.is-debt {
    background: rgba(245, 158, 11, 0.2);
    border: 1px solid rgba(245, 158, 11, 0.6);
    color: #fcd34d;
}
.tuition-badge.is-overdue {
    background: rgba(239, 68, 68, 0.2);
    border: 1px solid rgba(239, 68, 68, 0.6);
    color: #7DD3D1;
}
.tuition-card.is-overdue-card {
    border-color: rgba(239, 68, 68, 0.35);
    background: rgba(239, 68, 68, 0.06);
}
.tuition-pay-btn.is-overdue-btn {
    background: linear-gradient(135deg, #1938B8, #51B5B2);
}
.tuition-badge.is-info {
    background: rgba(59, 130, 246, 0.2);
    border: 1px solid rgba(59, 130, 246, 0.55);
    color: #93c5fd;
}
.tuition-metrics {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 12px;
    margin-bottom: 16px;
}
.tuition-metric {
    background: rgba(0, 0, 0, 0.22);
    border-radius: 14px;
    padding: 12px 14px;
}
.tuition-metric-label {
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.68);
    margin-bottom: 4px;
}
.tuition-metric-val {
    font-size: 1.05rem;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.tuition-pay-btn {
    --ease-out: cubic-bezier(0.23, 1, 0.32, 1);
    background: linear-gradient(135deg, #2563eb, #4f46e5);
    border: none;
    color: #fff;
    font-weight: 700;
    padding: 11px 22px;
    border-radius: 12px;
    cursor: pointer;
    transition: transform 160ms var(--ease-out), opacity 150ms ease;
}
.tuition-pay-btn:hover {
    opacity: 0.94;
    color: #fff;
}
.tuition-pay-btn:active {
    transform: scale(0.97);
}
@media (prefers-reduced-motion: reduce) {
    .tuition-pay-btn { transition: none; }
}
.tuition-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.9rem;
}
.tuition-table th,
.tuition-table td {
    padding: 10px 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.09);
    text-align: right;
}
.tuition-table th {
    color: rgba(255, 255, 255, 0.7);
    font-weight: 600;
}
.tuition-select,
.tuition-input {
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.2);
    color: #fff;
    border-radius: 10px;
    padding: 10px 12px;
    width: 100%;
}
.tuition-select option {
    background: #141824;
    color: #fff;
}
</style>

<div class="tuition-wrap">
    <?php if ($zibal_cfg['sandbox']): ?>
        <div class="alert alert-warning" role="alert" style="border-radius: 14px;">
            <strong>حالت تست درگاه زیبال:</strong> کد مرچنت واقعی هنوز در تنظیمات سرور قرار نگرفته است و درگاه روی حالت تستی (<code>merchant: zibal</code>) قرار دارد.
        </div>
    <?php endif; ?>

    <?php if ($err_banner !== ''): ?>
        <div class="alert alert-danger" role="alert" style="border-radius: 14px;">
            <?= htmlspecialchars($err_banner, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($acc_error !== ''): ?>
        <div class="alert alert-danger" role="alert" style="border-radius: 14px;">
            <?= htmlspecialchars($acc_error, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php else: ?>

        <!-- Section 1: Active Debts & Past-Term Overdue Debts -->
        <?php if (!empty($active_debt_rows)): ?>
            <?php if (!empty($overdue_debt_rows) && count($active_debt_rows) > 1): ?>
                <div class="tuition-card is-overdue-card">
                    <div class="tuition-card-head mb-2">
                        <div>
                            <h5 class="mb-1">جمع کل بدهی شما (ترم جاری + معوقه ترم‌های گذشته)</h5>
                            <small style="color: rgba(255,255,255,0.75);">می‌توانید هر ترم را به صورت جداگانه از کارت‌های زیر تسویه کنید.</small>
                        </div>
                        <span class="tuition-badge is-overdue"><?= count($active_debt_rows) ?> ترم دارای مانده</span>
                    </div>
                    <div class="tuition-metrics mb-0">
                        <div class="tuition-metric">
                            <div class="tuition-metric-label">بدهی ترم جاری</div>
                            <div class="tuition-metric-val" style="color: #fcd34d;"><?= htmlspecialchars(zibal_format_toman($total_current_debt), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div class="tuition-metric">
                            <div class="tuition-metric-label">بدهی معوقه ترم‌های گذشته</div>
                            <div class="tuition-metric-val" style="color: #7DD3D1;"><?= htmlspecialchars(zibal_format_toman($total_overdue_debt), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div class="tuition-metric">
                            <div class="tuition-metric-label">مجموع کل قابل پرداخت</div>
                            <div class="tuition-metric-val" style="color: #fff;"><?= htmlspecialchars(zibal_format_toman($grand_total_debt), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php foreach ($active_debt_rows as $row): ?>
                <?php
                $row_debt = (int)$row['debt'];
                $row_total = (int)$row['totalPayable'];
                $row_paid = (int)$row['amountPaid'];
                $row_term_name = (string)($row['term_name'] ?: ('ترم ' . $row['termId']));
                $is_overdue = strtolower(trim((string)($row['term_status'] ?? ''))) === 'completed';
                ?>
                <div class="tuition-card <?= $is_overdue ? 'is-overdue-card' : '' ?>">
                    <div class="tuition-card-head">
                        <div>
                            <h5 class="mb-1">
                                <?= $is_overdue ? 'بدهی معوقه ترم گذشته' : 'پرداخت مانده شهریه' ?> — <?= htmlspecialchars($row_term_name, ENT_QUOTES, 'UTF-8') ?>
                            </h5>
                            <small style="color: rgba(255,255,255,0.72);">
                                سطح: <strong><?= htmlspecialchars((string)$row['level'], ENT_QUOTES, 'UTF-8') ?></strong>
                                &nbsp;|&nbsp;
                                نوع کلاس: <strong><?= htmlspecialchars((string)$row['classType'], ENT_QUOTES, 'UTF-8') ?></strong>
                            </small>
                        </div>
                        <span class="tuition-badge <?= $is_overdue ? 'is-overdue' : 'is-debt' ?>">
                            <?= $is_overdue ? 'بدهی معوقه (ترم گذشته)' : 'مانده ترم جاری' ?>
                        </span>
                    </div>

                    <div class="tuition-metrics">
                        <div class="tuition-metric">
                            <div class="tuition-metric-label">جمع کل شهریه</div>
                            <div class="tuition-metric-val"><?= htmlspecialchars(zibal_format_toman($row_total), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div class="tuition-metric">
                            <div class="tuition-metric-label">پرداخت‌شده تا الان</div>
                            <div class="tuition-metric-val" style="color: #6ee7b7;"><?= htmlspecialchars(zibal_format_toman($row_paid), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div class="tuition-metric">
                            <div class="tuition-metric-label"><?= $is_overdue ? 'مانده بدهی معوقه' : 'مانده بدهی' ?></div>
                            <div class="tuition-metric-val" style="color: <?= $is_overdue ? '#7DD3D1' : '#fcd34d' ?>;"><?= htmlspecialchars(zibal_format_toman($row_debt), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                    <?php
                    $row_fee = zibal_calc_gateway_fee_tomans($row_debt);
                    $row_payable = $row_debt + $row_fee;
                    ?>
                    <form method="post" action="tuition-pay.php" class="d-flex flex-wrap align-items-end gap-3" data-fee-form="debt">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="payment_type" value="debt_settlement">
                        <input type="hidden" name="acc_term_id" value="<?= htmlspecialchars((string)$row['termId'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="acc_student_id" value="<?= (int)$row['id'] ?>">

                        <div style="min-width: 220px; flex: 1;">
                            <label class="form-label mb-1" style="font-size: 0.85rem; color: rgba(255,255,255,0.8);">
                                مبلغ پرداختی به تومان (پیش‌فرض: کل مانده)
                            </label>
                            <input type="number" name="custom_amount" class="tuition-input"
                                   min="10000" max="<?= $row_debt ?>" step="1000"
                                   value="<?= $row_debt ?>" required data-fee-input>
                        </div>

                        <button type="submit" class="tuition-pay-btn <?= $is_overdue ? 'is-overdue-btn' : '' ?>">
                            <?= $is_overdue ? 'تسویه بدهی معوقه با زیبال' : 'پرداخت آنلاین با درگاه زیبال' ?>
                        </button>
                    </form>
                    <div class="mt-2" style="font-size: 0.82rem; color: rgba(226,232,240,0.78); font-variant-numeric: tabular-nums;" data-fee-preview>
                        کارمزد درگاه بانکی زیبال: <strong data-fee-val><?= htmlspecialchars(zibal_format_toman($row_fee), ENT_QUOTES, 'UTF-8') ?></strong>
                        &nbsp;|&nbsp;
                        مبلغ نهایی قابل پرداخت: <strong style="color: #93c5fd;" data-total-val><?= htmlspecialchars(zibal_format_toman($row_payable), ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="tuition-card">
                <div class="tuition-card-head mb-0">
                    <div>
                        <h5 class="mb-1">وضعیت مالی فعلی شما</h5>
                        <?php if (!empty($settled_rows)): ?>
                            <p class="mb-0" style="color: rgba(255,255,255,0.8);">
                                هیچ مانده بدهی ثبت‌شده‌ای ندارید. شهریه شما در سیستم حسابداری تسویه شده است.
                            </p>
                        <?php else: ?>
                            <p class="mb-0" style="color: rgba(255,255,255,0.8);">
                                در حال حاضر بدهی ثبت‌شده‌ای برای حساب شما در سیستم حسابداری وجود ندارد. در صورت پرداخت قبلی یا نیاز به ثبت پرونده، با دفتر آموزشگاه هماهنگ کنید.
                            </p>
                        <?php endif; ?>
                    </div>
                    <span class="tuition-badge is-paid">✓ بدون بدهی</span>
                </div>
            </div>
        <?php endif; ?>

        <!-- Section 2: Optional Online Registration for Upcoming Term -->
        <?php if (!empty($upcoming_terms_available)): ?>
            <?php foreach ($upcoming_terms_available as $up): ?>
                <?php
                $pt = $up['panel_term'];
                $aid = $up['acc_term_id'];
                $levels = $up['levels'];
                if (empty($levels)) {
                    continue;
                }
                ?>
                <div class="tuition-card">
                    <div class="tuition-card-head">
                        <div>
                            <h5 class="mb-1">ثبت‌نام آنلاین ترم آینده — <?= htmlspecialchars((string)$pt['title'], ENT_QUOTES, 'UTF-8') ?></h5>
                            <small style="color: rgba(255,255,255,0.72);">
                                تاریخ شروع: <?= htmlspecialchars(term_display_date($pt['starts_on'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </div>
                        <span class="tuition-badge is-info">ثبت‌نام باز است</span>
                    </div>

                    <form method="post" action="tuition-pay.php" class="row g-3 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="payment_type" value="term_registration">
                        <input type="hidden" name="acc_term_id" value="<?= htmlspecialchars($aid, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="col-md-5">
                            <label class="form-label mb-1" style="font-size: 0.85rem;">انتخاب سطح</label>
                            <select name="level_name" class="tuition-select" required data-fee-select="<?= htmlspecialchars($aid, ENT_QUOTES, 'UTF-8') ?>">
                                <option value="">— سطح مورد نظر را انتخاب کنید —</option>
                                <?php foreach ($levels as $lvl): ?>
                                    <option value="<?= htmlspecialchars($lvl['name'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-fee="<?= (int)$lvl['fee'] ?>">
                                        <?= htmlspecialchars($lvl['name'], ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars(zibal_format_toman((int)$lvl['fee']), ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label mb-1" style="font-size: 0.85rem;">نوع کلاس</label>
                            <select name="class_type" class="tuition-select" required>
                                <option value="حضوری">حضوری</option>
                                <option value="آنلاین">آنلاین</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <button type="submit" class="tuition-pay-btn w-100">
                                ثبت‌نام و پرداخت آنلاین
                            </button>
                        </div>
                    </form>
                    <div class="mt-2" style="font-size: 0.82rem; color: rgba(226,232,240,0.78); font-variant-numeric: tabular-nums; display:none;" data-reg-fee-preview="<?= htmlspecialchars($aid, ENT_QUOTES, 'UTF-8') ?>">
                        کارمزد درگاه بانکی زیبال: <strong data-fee-val>—</strong>
                        &nbsp;|&nbsp;
                        مبلغ نهایی قابل پرداخت: <strong style="color: #93c5fd;" data-total-val>—</strong>
                    </div>
                    <p class="mt-2 mb-0" style="font-size: 0.8rem; color: rgba(255,255,255,0.65);">
                        نکته: ثبت‌نام شما تنها پس از پرداخت موفق و تایید بانک در سیستم حسابداری ثبت می‌شود.
                    </p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Section 3: Settled / Financial Records from Accounting -->
        <?php if (!empty($settled_rows)): ?>
            <div class="tuition-card">
                <h5 class="mb-3">سوابق شهریه ثبت‌شده در حسابداری</h5>
                <div class="table-responsive">
                    <table class="tuition-table">
                        <thead>
                            <tr>
                                <th>ترم</th>
                                <th>سطح</th>
                                <th>نوع کلاس</th>
                                <th>جمع شهریه</th>
                                <th>پرداخت‌شده</th>
                                <th>وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($settled_rows as $r): ?>
                                <tr>
                                    <td><?= htmlspecialchars((string)($r['term_name'] ?: ('ترم ' . $r['termId'])), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string)$r['level'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string)$r['classType'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(zibal_format_toman((int)$r['totalPayable']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(zibal_format_toman((int)$r['amountPaid']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if (strtolower(trim((string)$r['status'])) === 'paid' || (int)$r['debt'] <= 0): ?>
                                            <span class="tuition-badge is-paid">تسویه شده</span>
                                        <?php else: ?>
                                            <span class="tuition-badge is-info">ثبت اولیه</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Section 4: Online Zibal Transaction History -->
        <?php if (!empty($payment_history)): ?>
            <div class="tuition-card">
                <h5 class="mb-3">تراکنش‌های پرداخت آنلاین (زیبال)</h5>
                <div class="table-responsive">
                    <table class="tuition-table">
                        <thead>
                            <tr>
                                <th>تاریخ</th>
                                <th>مبلغ</th>
                                <th>کد پیگیری (trackId)</th>
                                <th>کد مرجع بانکی</th>
                                <th>وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payment_history as $h): ?>
                                <tr>
                                    <td dir="ltr"><?= htmlspecialchars(zibal_format_datetime_jalali((string)$h['created_at']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(zibal_format_toman((int)$h['amount_toman']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td dir="ltr"><?= htmlspecialchars((string)($h['track_id'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td dir="ltr"><?= htmlspecialchars((string)($h['ref_number'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <?php if ($h['status'] === 'verified'): ?>
                                            <span class="tuition-badge is-paid">موفق و ثبت‌شده</span>
                                        <?php elseif ($h['status'] === 'initiated'): ?>
                                            <span class="tuition-badge" style="background: rgba(148,163,184,0.18); border: 1px solid rgba(148,163,184,0.4); color: #cbd5e1;">ناتمام (پرداخت نشده)</span>
                                        <?php else: ?>
                                            <span class="tuition-badge is-debt">ناموفق / لغوشده</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<script>
(function () {
    function calcZibalFee(base) {
        if (!base || base <= 0) return 0;
        var fee = Math.ceil(base / 0.99) - base;
        if (fee < 2000) fee = 2000;
        if (fee > 20000) fee = 20000;
        return fee;
    }
    function fmtToman(n) {
        return Number(n || 0).toLocaleString('fa-IR') + ' تومان';
    }
    document.querySelectorAll('form[data-fee-form="debt"]').forEach(function (form) {
        var inp = form.querySelector('[data-fee-input]');
        var box = form.nextElementSibling;
        if (!inp || !box || !box.hasAttribute('data-fee-preview')) return;
        var feeEl = box.querySelector('[data-fee-val]');
        var totEl = box.querySelector('[data-total-val]');
        function refresh() {
            var base = Math.max(0, parseInt(inp.value, 10) || 0);
            var fee = calcZibalFee(base);
            if (feeEl) feeEl.textContent = fmtToman(fee);
            if (totEl) totEl.textContent = fmtToman(base + fee);
        }
        inp.addEventListener('input', refresh);
        refresh();
    });
    document.querySelectorAll('select[data-fee-select]').forEach(function (sel) {
        var aid = sel.getAttribute('data-fee-select');
        var box = document.querySelector('[data-reg-fee-preview="' + aid + '"]');
        if (!box) return;
        var feeEl = box.querySelector('[data-fee-val]');
        var totEl = box.querySelector('[data-total-val]');
        function refresh() {
            var opt = sel.options[sel.selectedIndex];
            var base = opt ? (parseInt(opt.getAttribute('data-fee'), 10) || 0) : 0;
            if (!base) { box.style.display = 'none'; return; }
            var fee = calcZibalFee(base);
            if (feeEl) feeEl.textContent = fmtToman(fee);
            if (totEl) totEl.textContent = fmtToman(base + fee);
            box.style.display = '';
        }
        sel.addEventListener('change', refresh);
        refresh();
    });
})();
</script>
<?php require_once 'layout-end.php'; ?>
