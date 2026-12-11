<?php
/**
 * Public 20-Minute Zibal Payment Link Callback
 * URL: https://edu.learnmaxacademy.ir/pay-callback.php?c={token}&trackId=...&success=1&status=2
 */

date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/zibal-links.php';

zibal_links_ensure_schema($pdo);

$token = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['c'] ?? ''));
$track_id = isset($_GET['trackId']) ? (int)preg_replace('/\D/', '', (string)$_GET['trackId']) : 0;
$success = (string)($_GET['success'] ?? '0');
$cb_status = isset($_GET['status']) ? (int)$_GET['status'] : -2;

$ok = false;
$title = 'پرداخت انجام نشد';
$message = 'اطلاعات بازگشتی از درگاه پرداخت نامعتبر است.';
$ref_number = '';
$card_number = '';
$link = null;
$new_debt = null;

if ($token !== '' && $track_id > 0) {
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM zibal_payment_links WHERE token = ? LIMIT 1 FOR UPDATE");
        $st->execute([$token]);
        $link = $st->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$link) {
            $pdo->rollBack();
            $message = 'لینک پرداخت یافت نشد.';
        } elseif ((int)$link['applied_to_acc'] === 1 && $link['status'] === 'paid') {
            $pdo->commit();
            $ok = true;
            $title = 'پرداخت شما با موفقیت ثبت شده است';
            $message = 'این پرداخت قبلاً تایید و در سیستم حسابداری آموزشگاه ثبت شده است.';
            $ref_number = (string)($link['ref_number'] ?? '');
            $card_number = (string)($link['card_number'] ?? '');
        } elseif ($success !== '1') {
            $pdo->commit();
            $title = 'پرداخت لغو شد';
            $message = zibal_status_message($cb_status) . ' (مبلغی کسر نشده است.)';
        } else {
            $ver = zibal_verify($track_id);
            $vr = (int)($ver['result'] ?? 0);
            $vs = (int)($ver['status'] ?? 0);
            $va = (int)($ver['amount'] ?? 0);

            if (!empty($ver['ok']) && ($vr === 100 || $vr === 201) && $vs === 1 && zibal_amount_matches($va, (int)$link['amount_rial'])) {
                $ref_number = (string)($ver['refNumber'] ?? $track_id);
                $card_number = (string)($ver['cardNumber'] ?? '');
                $paid_at = (string)($ver['paidAt'] ?? '');
                $link['track_id'] = $track_id;

                $apply = zibal_link_apply_settlement($link, $ref_number);
                if ($apply['ok']) {
                    $pdo->prepare("
                        UPDATE zibal_payment_links
                        SET status = 'paid', track_id = ?, ref_number = ?, card_number = ?, paid_at = ?,
                            applied_to_acc = 1, acc_receipt_id = ?, error_message = NULL
                        WHERE id = ?
                    ")->execute([$track_id, $ref_number, $card_number, $paid_at, (int)$apply['acc_receipt_id'], (int)$link['id']]);
                    $pdo->commit();
                    zibal_notify_mattermost([
                        'section' => (($link['department'] ?? '') === 'german') ? 'لینک پرداخت شهریه آلمانی' : 'لینک پرداخت شهریه انگلیسی',
                        'payer' => (string)($link['student_name'] ?? '—'),
                        'code' => (string)($link['student_phone'] ?? ''),
                        'detail' => trim((string)($link['term_label'] ?? '')) . (!empty($link['level_name']) ? (' — ' . $link['level_name']) : ''),
                        'base_toman' => (int)$link['amount_toman'],
                        'paid_rial' => (int)($ver['amount'] ?? $link['amount_rial']),
                        'track_id' => (string)$track_id,
                        'ref_number' => $ref_number,
                        'card_number' => $card_number,
                        'new_debt' => (int)$apply['new_debt'],
                    ]);
                    $ok = true;
                    $title = 'پرداخت با موفقیت انجام و ثبت شد';
                    $message = 'مبلغ شهریه با موفقیت تایید و در سیستم حسابداری آموزشگاه زبان لرن‌مکس ثبت گردید.';
                    $new_debt = (int)$apply['new_debt'];
                } else {
                    $pdo->prepare("
                        UPDATE zibal_payment_links
                        SET status = 'paid', track_id = ?, ref_number = ?, card_number = ?, paid_at = ?,
                            applied_to_acc = 0, error_message = ?
                        WHERE id = ?
                    ")->execute([$track_id, $ref_number, $card_number, $paid_at, mb_substr($apply['error'], 0, 250, 'UTF-8'), (int)$link['id']]);
                    $pdo->commit();
                    zibal_notify_mattermost([
                        'section' => (($link['department'] ?? '') === 'german') ? 'لینک پرداخت شهریه آلمانی' : 'لینک پرداخت شهریه انگلیسی',
                        'payer' => (string)($link['student_name'] ?? '—'),
                        'code' => (string)($link['student_phone'] ?? ''),
                        'detail' => trim((string)($link['term_label'] ?? '')) . (!empty($link['level_name']) ? (' — ' . $link['level_name']) : ''),
                        'base_toman' => (int)$link['amount_toman'],
                        'paid_rial' => (int)($ver['amount'] ?? $link['amount_rial']),
                        'track_id' => (string)$track_id,
                        'ref_number' => $ref_number,
                        'card_number' => $card_number,
                        'new_debt' => (int)$apply['new_debt'],
                    ]);
                    $ok = true;
                    $title = 'پرداخت توسط بانک تایید شد';
                    $message = 'پرداخت شما انجام شد؛ لطفاً کد رهگیری زیر را به دفتر آموزشگاه ارائه دهید.';
                }
            } else {
                $pdo->commit();
                $title = 'تایید پرداخت ناموفق بود';
                $message = !empty($ver['result']) ? zibal_result_message($vr) : 'تایید تراکنش با خطا مواجه شد.';
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message = 'خطای سیستمی در پردازش رسید. لطفاً شماره پیگیری ' . $track_id . ' را ذخیره کنید.';
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>نتیجه پرداخت — آموزشگاه زبان لرن‌مکس</title>
    <style>
        @font-face {
            font-family: "YekanBakhFaNum";
            src: url("/fonts/YekanBakhFaNum-Regular.ttf") format("truetype");
            font-display: swap;
        }
        body {
            margin: 0; min-height: 100vh; font-family: "YekanBakhFaNum", Tahoma, sans-serif;
            background: radial-gradient(circle at top right, #1e1b4b, #09090f 65%);
            color: #f8fafc; display: flex; align-items: center; justify-content: center; padding: 20px;
        }
        .card {
            width: 100%; max-width: 480px; background: rgba(255,255,255,.06); backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,.14); border-radius: 24px; padding: 28px 24px; text-align: center;
        }
        .icon {
            width: 72px; height: 72px; border-radius: 50%; margin: 0 auto 14px;
            display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 700;
        }
        .icon.ok { background: rgba(16,185,129,.2); border: 2px solid #34d399; color: #34d399; }
        .icon.err { background: rgba(239,68,68,.2); border: 2px solid #5B8DEF; color: #5B8DEF; }
        .rows { background: rgba(0,0,0,.25); border-radius: 16px; padding: 12px 16px; margin: 18px 0; text-align: right; }
        .row { display: flex; justify-content: space-between; padding: 9px 0; border-bottom: 1px solid rgba(255,255,255,.08); font-size: 0.92rem; }
        .row:last-child { border-bottom: none; }
        .btn { display: inline-block; margin-top: 10px; padding: 11px 24px; border-radius: 12px; text-decoration: none; background: #2563eb; color: #fff; font-weight: 700; }
    </style>
</head>
<body>
<div class="card">
    <div class="icon <?= $ok ? 'ok' : 'err' ?>"><?= $ok ? '✓' : '✕' ?></div>
    <h2 style="margin:0 0 8px"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h2>
    <p style="color:#cbd5e1; line-height:1.8; margin:0"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>

    <?php if ($link): ?>
        <div class="rows">
            <div class="row"><span>زبان‌آموز</span><strong><?= htmlspecialchars((string)$link['student_name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="row"><span>مبلغ</span><strong><?= htmlspecialchars(zibal_format_toman((int)$link['amount_toman']), ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="row"><span>شناسه پیگیری زیبال</span><strong dir="ltr"><?= htmlspecialchars((string)$track_id, ENT_QUOTES, 'UTF-8') ?></strong></div>
            <?php if ($ref_number !== ''): ?>
                <div class="row"><span>شماره مرجع بانکی</span><strong dir="ltr"><?= htmlspecialchars($ref_number, ENT_QUOTES, 'UTF-8') ?></strong></div>
            <?php endif; ?>
            <?php if ($new_debt !== null): ?>
                <div class="row"><span>مانده جدید</span><strong style="color:<?= $new_debt <= 0 ? '#34d399' : '#fcd34d' ?>"><?= $new_debt <= 0 ? 'تسویه کامل' : htmlspecialchars(zibal_format_toman($new_debt), ENT_QUOTES, 'UTF-8') ?></strong></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!$ok && $token !== ''): ?>
        <a class="btn" href="pay.php?c=<?= urlencode($token) ?>">تلاش مجدد برای پرداخت</a>
    <?php endif; ?>
</div>
</body>
</html>
