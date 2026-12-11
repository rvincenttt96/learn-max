<?php
/**
 * Bookstore Zibal Callback Handler (GET)
 * Verifies payment via POST /v1/verify and ONLY THEN submits the paid order
 * to books.ghazalify.com with status='pending' (no manual receipt needed).
 */

$title = 'نتیجه خرید کتاب';
$current_page = 'bookstore.php';
require_once 'layout.php';
require_once '../../includes/bookstore.php';
require_once '../../includes/bookstore-internal.php';
require_once '../../includes/zibal.php';

zibal_bookstore_ensure_schema($pdo);

$track_id = isset($_GET['trackId']) ? (int)preg_replace('/\D/', '', (string)$_GET['trackId']) : 0;
$success = (string)($_GET['success'] ?? '0');
$cb_status = isset($_GET['status']) ? (int)$_GET['status'] : -2;

$view = [
    'ok' => false,
    'title' => 'پرداخت کتاب انجام نشد',
    'message' => 'اطلاعات بازگشتی از درگاه پرداخت نامعتبر است.',
    'tx' => null,
    'ref_number' => '',
    'card_number' => '',
    'tracking_code' => '',
    'pickup_code' => '',
    'order_status_label' => '',
];

if ($track_id > 0) {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM zibal_bookstore_orders WHERE track_id = ? AND user_id = ? LIMIT 1 FOR UPDATE");
        $st->execute([$track_id, (int)$user_id]);
        $tx = $st->fetch(PDO::FETCH_ASSOC);

        if (!$tx) {
            $pdo->rollBack();
            $view['message'] = 'سفارش کتاب با این شناسه پیگیری یافت نشد.';
        } elseif ((int)$tx['submitted_to_books'] === 1 && $tx['status'] === 'verified') {
            $pdo->commit();
            $bsRow = $pdo->prepare('SELECT pickup_code, status FROM bs_orders WHERE zibal_track_id = ? LIMIT 1');
            $bsRow->execute([$track_id]);
            $bsOrd = $bsRow->fetch(PDO::FETCH_ASSOC) ?: [];
            $view['ok'] = true;
            $view['title'] = 'سفارش کتاب شما با موفقیت ثبت شده است';
            $view['message'] = 'پرداخت شما قبلاً تایید و سفارش در انبار آموزشگاه ثبت شده است.';
            $view['tx'] = $tx;
            $view['ref_number'] = (string)($tx['ref_number'] ?? '');
            $view['card_number'] = (string)($tx['card_number'] ?? '');
            $view['tracking_code'] = (string)($tx['books_tracking_code'] ?? '');
            $view['pickup_code'] = (string)($bsOrd['pickup_code'] ?? '');
            $view['order_status_label'] = !empty($bsOrd['status']) ? bs_order_status_label((string)$bsOrd['status']) : '';
        } elseif ($success !== '1') {
            $reason = zibal_status_message($cb_status);
            $pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'cancelled', zibal_status = ?, error_message = ? WHERE id = ?")
                ->execute([$cb_status, mb_substr($reason, 0, 250, 'UTF-8'), (int)$tx['id']]);
            $pdo->commit();
            $view['message'] = $reason . ' (سفارشی ثبت نشد و مبلغی کسر نشده است.)';
            $view['tx'] = $tx;
        } else {
            $ver = zibal_verify($track_id);
            $vr = (int)($ver['result'] ?? 0);
            $vs = (int)($ver['status'] ?? 0);
            $va = (int)($ver['amount'] ?? 0);

            if (!empty($ver['ok']) && ($vr === 100 || $vr === 201) && $vs === 1 && zibal_amount_matches($va, (int)$tx['amount_rial'])) {
                $ust = $pdo->prepare("SELECT id, full_name, username, phone FROM users WHERE id = ? LIMIT 1");
                $ust->execute([(int)$user_id]);
                $student = $ust->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => $display_name, 'username' => $username, 'phone' => ''];

                $books = json_decode((string)$tx['books_json'], true);
                if (!is_array($books)) $books = [];

                $v_ref = (string)($ver['refNumber'] ?? '');
                $v_card = (string)($ver['cardNumber'] ?? '');
                $v_paid = (string)($ver['paidAt'] ?? '');

                $sub = bs_create_order($pdo, [
                    'source' => 'online',
                    'user_id' => (int)$user_id,
                    'student_code' => (string)($student['username'] ?? $tx['student_code']),
                    'student_name' => (string)($student['full_name'] ?? $display_name),
                    'student_phone' => (string)($student['phone'] ?? ''),
                    'package_code' => (string)$tx['package_code'],
                    'books' => $books,
                    'delivery_type' => (string)$tx['delivery_type'],
                    'address' => (string)($tx['address'] ?? ''),
                    'postal_code' => (string)($tx['postal_code'] ?? ''),
                    'sell_total' => (int)$tx['sell_total'],
                    'buy_total' => (int)$tx['buy_total'],
                    'postage_fee' => (int)$tx['postage_fee'],
                    'zibal_track_id' => $track_id,
                    'zibal_ref_number' => $v_ref,
                    'actor' => 'زیبال آنلاین',
                ]);

                $books_code = (string)($sub['tracking_code'] ?? '');
                $pickup_code = (string)($sub['pickup_code'] ?? '');
                $ord_status = (string)($sub['status'] ?? '');

                $pdo->prepare("
                    UPDATE zibal_bookstore_orders
                    SET status = 'verified', zibal_result = ?, zibal_status = 1,
                        ref_number = ?, card_number = ?, paid_at = ?,
                        submitted_to_books = ?, books_tracking_code = ?, error_message = ?
                    WHERE id = ?
                ")->execute([
                    $vr,
                    $v_ref,
                    $v_card,
                    $v_paid,
                    !empty($sub['ok']) ? 1 : 0,
                    $books_code,
                    !empty($sub['ok']) ? null : mb_substr((string)($sub['error'] ?? ''), 0, 250, 'UTF-8'),
                    (int)$tx['id'],
                ]);
                $pdo->commit();

                $books_cnt = count($books);
                zibal_notify_mattermost([
                    'section' => 'کتابفروشی آنلاین',
                    'payer' => (string)($student['full_name'] ?? $tx['student_code']),
                    'code' => (string)($tx['student_code'] ?? ''),
                    'detail' => 'پکیج ' . (string)($tx['package_code'] ?? '') . ' (' . $books_cnt . ' جلد — ' . (($tx['delivery_type'] ?? '') === 'post' ? 'ارسال پستی' : 'تحویل حضوری') . ')' . ($pickup_code !== '' ? (' | کد تحویل: ' . $pickup_code) : ''),
                    'base_toman' => (int)$tx['amount_toman'],
                    'paid_rial' => (int)($ver['amount'] ?? $tx['amount_rial']),
                    'track_id' => (string)$track_id,
                    'ref_number' => $v_ref,
                    'card_number' => $v_card,
                ]);

                $view['ok'] = true;
                $view['tx'] = $tx;
                $view['ref_number'] = $v_ref;
                $view['card_number'] = $v_card;
                $view['tracking_code'] = $books_code;
                $view['pickup_code'] = $pickup_code;
                $view['order_status_label'] = $ord_status !== '' ? bs_order_status_label($ord_status) : '';
                if (!empty($sub['ok'])) {
                    $view['title'] = 'پرداخت موفق و سفارش کتاب ثبت شد';
                    $view['message'] = 'پرداخت آنلاین شما تایید شد. کد ۵ رقمی تحویل زیر را هنگام دریافت کتاب به پذیرش آموزشگاه اعلام کنید.';
                } else {
                    $view['title'] = 'پرداخت شما توسط بانک تایید شد';
                    $view['message'] = 'پرداخت انجام شد اما در ثبت سفارش کتاب خطایی رخ داد. لطفاً کد رهگیری زیر را به دفتر اطلاع دهید.';
                }
            } else {
                $err_reason = !empty($ver['result']) ? zibal_result_message($vr) : 'تایید تراکنش ناموفق بود.';
                $pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'failed', zibal_result = ?, zibal_status = ?, error_message = ? WHERE id = ?")
                    ->execute([$vr, $vs, mb_substr($err_reason, 0, 250, 'UTF-8'), (int)$tx['id']]);
                $pdo->commit();
                $view['message'] = $err_reason;
                $view['tx'] = $tx;
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $view['message'] = 'خطایی در پردازش نتیجه پرداخت رخ داد. لطفاً شماره پیگیری ' . $track_id . ' را ذخیره کنید.';
    }
}
?>

<style>
.book-rcpt-wrap { max-width: 620px; margin: 24px auto; }
.book-rcpt-card {
    background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 22px;
    padding: 28px 24px;
    color: #fff;
    text-align: center;
}
.book-rcpt-icon {
    width: 72px; height: 72px; border-radius: 50%; margin: 0 auto 16px;
    display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 700;
}
.book-rcpt-icon.is-ok { background: rgba(16,185,129,.22); border: 2px solid rgba(16,185,129,.7); color: #34d399; }
.book-rcpt-icon.is-fail { background: rgba(239,68,68,.2); border: 2px solid rgba(239,68,68,.65); color: #5B8DEF; }
.book-rcpt-rows { margin: 22px 0; background: rgba(0,0,0,.22); border-radius: 14px; padding: 14px 18px; text-align: right; }
.book-rcpt-row { display: flex; justify-content: space-between; align-items: center; padding: 9px 0; border-bottom: 1px solid rgba(255,255,255,.08); font-size: 0.95rem; }
.book-rcpt-row:last-child { border-bottom: none; }
</style>

<div class="book-rcpt-wrap">
    <div class="book-rcpt-card">
        <div class="book-rcpt-icon <?= $view['ok'] ? 'is-ok' : 'is-fail' ?>"><?= $view['ok'] ? '✓' : '✕' ?></div>
        <h4 class="mb-2"><?= htmlspecialchars($view['title'], ENT_QUOTES, 'UTF-8') ?></h4>
        <p class="mb-3" style="color: rgba(255,255,255,.82); line-height: 1.8;"><?= htmlspecialchars($view['message'], ENT_QUOTES, 'UTF-8') ?></p>

        <?php if (!empty($view['pickup_code'])): ?>
            <div style="margin:18px auto 6px;padding:14px 18px;border-radius:16px;background:rgba(16,185,129,.16);border:1.5px dashed rgba(52,211,153,.65);">
                <div style="font-size:.86rem;color:#d1fae5;margin-bottom:6px;">کد ۵ رقمی تحویل کتاب (هنگام دریافت به پذیرش اعلام کنید)</div>
                <bdi dir="ltr" style="display:inline-block;font-size:2rem;font-weight:900;letter-spacing:.26em;color:#34d399;font-variant-numeric:tabular-nums;background:rgba(0,0,0,.3);padding:4px 18px;border-radius:12px;"><?= htmlspecialchars($view['pickup_code'], ENT_QUOTES, 'UTF-8') ?></bdi>
                <?php if (!empty($view['order_status_label'])): ?>
                    <div style="font-size:.82rem;color:#e2e8f0;margin-top:8px;">وضعیت سفارش: <strong><?= htmlspecialchars($view['order_status_label'], ENT_QUOTES, 'UTF-8') ?></strong></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($view['tx']): ?>
            <div class="book-rcpt-rows">
                <div class="book-rcpt-row">
                    <span style="color:rgba(255,255,255,.7)">پکیج / سطح</span>
                    <strong><?= htmlspecialchars((string)$view['tx']['package_code'], ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="book-rcpt-row">
                    <span style="color:rgba(255,255,255,.7)">روش تحویل</span>
                    <strong><?= $view['tx']['delivery_type'] === 'post' ? 'ارسال با پست (+ ۲۰۰٬۰۰۰ تومان)' : 'تحویل از آموزشگاه' ?></strong>
                </div>
                <div class="book-rcpt-row">
                    <span style="color:rgba(255,255,255,.7)">مبلغ پرداختی</span>
                    <strong><?= htmlspecialchars(zibal_format_toman((int)$view['tx']['amount_toman']), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <?php if ($view['tracking_code'] !== ''): ?>
                    <div class="book-rcpt-row">
                        <span style="color:rgba(255,255,255,.7)">کد سفارش کتاب‌فروشی</span>
                        <strong dir="ltr"><?= htmlspecialchars($view['tracking_code'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                <?php endif; ?>
                <?php if ($view['ref_number'] !== ''): ?>
                    <div class="book-rcpt-row">
                        <span style="color:rgba(255,255,255,.7)">شماره مرجع بانکی</span>
                        <strong dir="ltr"><?= htmlspecialchars($view['ref_number'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                <?php endif; ?>
                <div class="book-rcpt-row">
                    <span style="color:rgba(255,255,255,.7)">شناسه پیگیری زیبال</span>
                    <strong dir="ltr"><?= htmlspecialchars((string)$track_id, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        <?php endif; ?>

        <div class="d-flex gap-2 justify-content-center flex-wrap mt-3">
            <a href="bookstore.php#history" class="btn btn-primary px-4">بازگشت به سفارش کتاب</a>
            <a href="index.php" class="btn btn-outline-light px-4">داشبورد</a>
        </div>
    </div>
</div>

<?php require_once 'layout-end.php'; ?>
