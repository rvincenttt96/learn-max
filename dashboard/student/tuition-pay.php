<?php
/**
 * Student Tuition Payment Initiator (POST) -> Zibal /v1/request -> Redirect to /start/{trackId}
 *
 * Strictly validates:
 *   - Student session + CSRF token
 *   - Payment mode:
 *       1) 'debt_settlement': must match an existing ghazali1_Acc.students row belonging to this student
 *          with status != 'paid' and debt > 0. Amount <= debt (min 1,000 Tomans or full debt).
 *       2) 'term_registration': must be an upcoming panel term with an active accounting_term_id
 *          where the student does NOT already have a 'paid' row. Amount is strictly read from
 *          ghazali1_Acc (term_level_fees / levels) — NEVER trusted from client POST!
 *
 * NEVER creates or modifies any row in ghazali1_Acc before Zibal /v1/verify succeeds!
 */

require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/terms.php';
require_once '../../includes/accounting.php';
require_once '../../includes/zibal.php';

require_role('student');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: tuition.php');
    exit;
}

$csrf = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['tuition_csrf']) || !hash_equals((string)$_SESSION['tuition_csrf'], $csrf)) {
    header('Location: tuition.php?err=' . urlencode('نشست امنیتی منقضی شده است. لطفاً صفحه را رفرش کرده و دوباره تلاش کنید.'));
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$st = $pdo->prepare("SELECT id, full_name, username, phone FROM users WHERE id = ? AND is_deleted = 0 LIMIT 1");
$st->execute([$user_id]);
$student = $st->fetch(PDO::FETCH_ASSOC);
if (!$student) {
    header('Location: tuition.php?err=' . urlencode('اطلاعات کاربری یافت نشد.'));
    exit;
}

zibal_ensure_schema($pdo);

$payment_type = trim((string)($_POST['payment_type'] ?? ''));
$acc_term_id = trim((string)($_POST['acc_term_id'] ?? ''));
$acc_student_id = (int)($_POST['acc_student_id'] ?? 0);

$amount_toman = 0;
$level_name = '';
$class_type = 'حضوری';
$description = '';

try {
    $acc_rows = zibal_student_acc_rows($student);

    if ($payment_type === 'debt_settlement') {
        if ($acc_term_id === '' || !isset($acc_rows[$acc_term_id])) {
            throw new Exception('پرونده مالی مورد نظر برای حساب کاربری شما یافت نشد.');
        }
        $row = $acc_rows[$acc_term_id];
        if ($acc_student_id > 0 && (int)$row['id'] !== $acc_student_id) {
            throw new Exception('شناسه پرونده مالی معتبر نیست.');
        }
        $acc_student_id = (int)$row['id'];
        $status = strtolower(trim((string)($row['status'] ?? '')));
        $debt = (int)($row['debt'] ?? 0);
        if ($status === 'paid' || $debt <= 0) {
            throw new Exception('این ترم قبلاً به صورت کامل تسویه شده است.');
        }

        // Default to full remaining debt (or custom partial amount if explicitly allowed & valid)
        $custom_raw = preg_replace('/[^\d]/', '', (string)($_POST['custom_amount'] ?? ''));
        if ($custom_raw !== '') {
            $custom_val = (int)$custom_raw;
            if ($custom_val < 10000) {
                throw new Exception('حداقل مبلغ پرداخت آنلاین ۱۰٬۰۰۰ تومان است.');
            }
            if ($custom_val > $debt) {
                throw new Exception('مبلغ واردشده نمی‌تواند از مانده بدهی (' . number_format($debt) . ' تومان) بیشتر باشد.');
            }
            $amount_toman = $custom_val;
        } else {
            $amount_toman = $debt;
        }

        $level_name = (string)($row['level'] ?? '');
        $class_type = (string)($row['classType'] ?? 'حضوری');
        $term_label = (string)($row['term_name'] ?? ('ترم ' . $acc_term_id));
        $description = 'تسویه شهریه ' . $term_label . ' - ' . $student['full_name'] . ' (' . $student['username'] . ')';
    } elseif ($payment_type === 'term_registration') {
        // Verify this acc_term_id belongs to an open upcoming panel term
        $open_terms = term_open_rows($pdo);
        $matched_term = null;
        foreach ($open_terms as $t) {
            if (term_row_is_upcoming($t) && trim((string)($t['accounting_term_id'] ?? '')) === $acc_term_id) {
                $matched_term = $t;
                break;
            }
        }
        if (!$matched_term || $acc_term_id === '') {
            throw new Exception('ترم انتخاب‌شده در حال حاضر برای ثبت‌نام آنلاین باز نیست.');
        }

        // Prevent duplicate registration if student ALREADY has a row for this upcoming term
        if (isset($acc_rows[$acc_term_id])) {
            $existing = $acc_rows[$acc_term_id];
            if (strtolower(trim((string)$existing['status'])) === 'paid' || (int)$existing['debt'] <= 0) {
                throw new Exception('شما قبلاً برای این ترم ثبت‌نام و تسویه کرده‌اید.');
            }
            throw new Exception('پرونده مالی شما برای این ترم از قبل ثبت شده است؛ لطفاً از بخش پرداخت مانده بدهی اقدام کنید.');
        }

        $selected_level = trim((string)($_POST['level_name'] ?? ''));
        $selected_type = trim((string)($_POST['class_type'] ?? 'حضوری'));
        if (!in_array($selected_type, ['حضوری', 'آنلاین'], true)) {
            $selected_type = 'حضوری';
        }

        // Look up authoritative fee from ghazali1_Acc (never trust client price!)
        $levels = zibal_term_levels_with_fees($acc_term_id);
        $matched_level = null;
        foreach ($levels as $lvl) {
            if (strcasecmp($lvl['name'], $selected_level) === 0) {
                $matched_level = $lvl;
                break;
            }
        }
        if (!$matched_level || (int)$matched_level['fee'] <= 0) {
            throw new Exception('سطح انتخاب‌شده معتبر نیست یا شهریه‌ای برای آن تعریف نشده است.');
        }

        $acc_student_id = 0;
        $amount_toman = (int)$matched_level['fee'];
        $level_name = $matched_level['name'];
        $class_type = $selected_type;
        $description = 'ثبت‌نام آنلاین ' . ($matched_term['title'] ?? '') . ' (' . $level_name . ' - ' . $class_type . ') - ' . $student['full_name'] . ' (' . $student['username'] . ')';
    } else {
        throw new Exception('نوع درخواست پرداخت نامعتبر است.');
    }

    if ($amount_toman < 100) {
        throw new Exception('مبلغ قابل پرداخت کمتر از حداقل مجاز درگاه است.');
    }

    // Zibal requires amount in RIALS ((Base Tuition + Zibal Gateway Fee) * 10)
    // Note: amount_toman stored in zibal_payments remains the exact net tuition applied to ghazali1_Acc!
    $gateway_fee_toman = zibal_calc_gateway_fee_tomans($amount_toman);
    $amount_rial = ($amount_toman + $gateway_fee_toman) * 10;
    if ($amount_rial > 1000000000) {
        throw new Exception('مبلغ تراکنش از سقف مجاز درگاه پرداخت بیشتر است.');
    }

    $order_id = 'GHZ-' . date('YmdHis') . '-' . $user_id . '-' . random_int(1000, 9999);
    $cfg = zibal_config();
    $callback_url = $cfg['callback_url'];

    // Close any older abandoned 'initiated' attempts by this user before starting a fresh one
    $pdo->prepare("
        UPDATE zibal_payments
        SET status = 'cancelled', error_message = 'جایگزین شده با درخواست پرداخت جدید'
        WHERE user_id = ? AND status = 'initiated' AND applied_to_acc = 0
    ")->execute([$user_id]);

    // 1. Insert initiated transaction log in panel DB (ghazali1_Acc is NOT touched yet!)
    $ins = $pdo->prepare("
        INSERT INTO zibal_payments (
            order_id, user_id, student_code, acc_term_id, acc_student_id,
            payment_type, level_name, class_type, amount_toman, amount_rial, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'initiated')
    ");
    $ins->execute([
        $order_id,
        $user_id,
        (string)($student['username'] ?? ''),
        $acc_term_id,
        $acc_student_id > 0 ? $acc_student_id : null,
        $payment_type,
        $level_name,
        $class_type,
        $amount_toman,
        $amount_rial,
    ]);
    $tx_id = (int)$pdo->lastInsertId();

    // 2. Call Zibal POST /v1/request
    $res = zibal_request(
        $amount_rial,
        $callback_url,
        $order_id,
        $description,
        (string)($student['phone'] ?? '')
    );

    if (empty($res['ok'])) {
        $err_msg = (string)($res['error'] ?? 'خطا در اتصال به درگاه پرداخت زیبال.');
        $pdo->prepare("UPDATE zibal_payments SET status = 'failed', error_message = ? WHERE id = ?")
            ->execute([mb_substr($err_msg, 0, 250, 'UTF-8'), $tx_id]);
        throw new Exception($err_msg);
    }

    $z_result = (int)($res['result'] ?? 0);
    $track_id = isset($res['trackId']) ? (int)$res['trackId'] : 0;

    if ($z_result !== 100 || $track_id <= 0) {
        $err_msg = zibal_result_message($z_result);
        $pdo->prepare("UPDATE zibal_payments SET status = 'failed', zibal_result = ?, error_message = ? WHERE id = ?")
            ->execute([$z_result, mb_substr($err_msg, 0, 250, 'UTF-8'), $tx_id]);
        throw new Exception($err_msg);
    }

    // 3. Save trackId and redirect user to Zibal /start/{trackId}
    // Note: Zibal requires Referer header matching ghazalify.com; using a normal 302 redirect
    // or a clean HTML meta/JS redirect from edu.learnmaxacademy.ir preserves Referer automatically.
    $pdo->prepare("UPDATE zibal_payments SET track_id = ?, zibal_result = 100 WHERE id = ?")
        ->execute([$track_id, $tx_id]);

    $start_url = zibal_start_url($track_id);
    header('Referrer-Policy: origin-when-cross-origin');
    header('Location: ' . $start_url);
    exit;
} catch (Throwable $e) {
    header('Location: tuition.php?err=' . urlencode($e->getMessage()));
    exit;
}
