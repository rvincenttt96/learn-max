<?php
/**
 * Public 20-Minute Zibal Payment Link Page (No Login Required!)
 * URL: https://edu.learnmaxacademy.ir/pay.php?c={token}
 */

date_default_timezone_set('Asia/Tehran');
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/zibal-links.php';

zibal_links_ensure_schema($pdo);

$token = preg_replace('/[^a-zA-Z0-9]/', '', (string)($_GET['c'] ?? $_POST['c'] ?? ''));
$err_msg = trim((string)($_GET['err'] ?? ''));
$link = null;
$live_info = null;
$state = 'invalid'; // invalid | expired | paid | ready
$remaining_sec = 0;

$live_bundle = ['items' => [], 'total_toman' => 0, 'all_paid' => false];

if ($token !== '') {
    $st = $pdo->prepare("SELECT * FROM zibal_payment_links WHERE token = ? LIMIT 1");
    $st->execute([$token]);
    $link = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($link) {
        $live_bundle = zibal_link_live_items($link);
        $expires_ts = strtotime((string)$link['expires_at']);
        $remaining_sec = max(0, $expires_ts - time());

        if ($link['status'] === 'paid' || (int)$link['applied_to_acc'] === 1) {
            $state = 'paid';
        } elseif (!empty($live_bundle['all_paid'])) {
            $state = 'paid';
        } elseif ($link['status'] !== 'active' || $remaining_sec <= 0) {
            if ($link['status'] === 'active' && $remaining_sec <= 0) {
                $pdo->prepare("UPDATE zibal_payment_links SET status = 'expired' WHERE id = ? AND status = 'active'")
                    ->execute([(int)$link['id']]);
            }
            $state = 'expired';
        } else {
            $state = 'ready';
        }
    }
}

// Handle POST: start Zibal payment session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $state === 'ready' && $link) {
    $live_items = $live_bundle['items'];
    $amount_toman = (int)$live_bundle['total_toman'];
    if ($amount_toman <= 0) {
        $amount_toman = (int)$link['amount_toman'];
    }
    $fee_toman = zibal_calc_gateway_fee_tomans($amount_toman);
    $amount_rial = ($amount_toman + $fee_toman) * 10;
    $order_id = 'LINK-' . $link['id'] . '-' . time();
    $callback_url = 'https://edu.learnmaxacademy.ir/pay-callback.php?c=' . urlencode($token);
    $dept_fa = ($link['department'] === 'german') ? 'آلمانی' : 'انگلیسی';
    $desc = 'پرداخت شهریه ' . $dept_fa . ' (' . $link['term_label'] . ') - ' . $link['student_name'];

    $res = zibal_request($amount_rial, $callback_url, $order_id, $desc, (string)($link['student_phone'] ?? ''));
    if (!empty($res['ok']) && (int)($res['result'] ?? 0) === 100 && !empty($res['trackId'])) {
        $track_id = (int)$res['trackId'];
        $pdo->prepare("UPDATE zibal_payment_links SET track_id = ?, amount_toman = ?, amount_rial = ?, items_json = ? WHERE id = ?")
            ->execute([$track_id, $amount_toman, $amount_rial, json_encode($live_items, JSON_UNESCAPED_UNICODE), (int)$link['id']]);
        header('Referrer-Policy: origin-when-cross-origin');
        header('Location: ' . zibal_start_url($track_id));
        exit;
    }
    $err_msg = !empty($res['result']) ? zibal_result_message((int)$res['result']) : (string)($res['error'] ?? 'اتصال به درگاه زیبال ناموفق بود.');
}

$dept_label = ($link && $link['department'] === 'german') ? 'دپارتمان زبان آلمانی' : 'دپارتمان زبان انگلیسی';
$display_items = $live_bundle['items'] ?: [];
$display_base_toman = (int)$live_bundle['total_toman'];
if ($display_base_toman <= 0 && $link) {
    $display_base_toman = (int)$link['amount_toman'];
}
$display_fee_toman = zibal_calc_gateway_fee_tomans($display_base_toman);
$display_total_toman = $display_base_toman + $display_fee_toman;
$ttl_label = zibal_link_ttl_label((int)($link['ttl_minutes'] ?? 180));
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>پرداخت آنلاین شهریه — آموزشگاه زبان لرن‌مکس</title>
    <style>
        @font-face {
            font-family: "YekanBakhFaNum";
            src: url("/fonts/YekanBakhFaNum-Regular.ttf") format("truetype");
            font-display: swap;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "YekanBakhFaNum", Tahoma, sans-serif;
            background: radial-gradient(circle at top right, #1e1b4b, #09090f 65%);
            color: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            width: 100%;
            max-width: 480px;
            background: rgba(255, 255, 255, 0.06);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.14);
            border-radius: 24px;
            padding: 28px 24px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
        }
        .brand {
            text-align: center;
            margin-bottom: 20px;
        }
        .brand h1 {
            margin: 0 0 6px;
            font-size: 1.3rem;
        }
        .brand span {
            font-size: 0.85rem;
            color: #94a3b8;
        }
        .timer-bar {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: rgba(245, 158, 11, 0.16);
            border: 1px solid rgba(245, 158, 11, 0.45);
            color: #fcd34d;
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 0.9rem;
            margin-bottom: 18px;
        }
        .rows {
            background: rgba(0, 0, 0, 0.25);
            border-radius: 16px;
            padding: 12px 16px;
            margin-bottom: 20px;
        }
        .row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 0.95rem;
        }
        .row:last-child { border-bottom: none; }
        .row .lbl { color: #94a3b8; }
        .row .val { font-weight: 700; color: #fff; }
        .amount-box {
            text-align: center;
            padding: 14px;
            background: rgba(37, 99, 235, 0.16);
            border: 1px solid rgba(59, 130, 246, 0.4);
            border-radius: 14px;
            margin-bottom: 18px;
        }
        .amount-box small { display: block; color: #93c5fd; margin-bottom: 4px; }
        .amount-box strong { font-size: 1.45rem; color: #fff; font-variant-numeric: tabular-nums; }
        #countdown { font-variant-numeric: tabular-nums; }
        .btn-pay {
            --ease-out: cubic-bezier(0.23, 1, 0.32, 1);
            width: 100%;
            background: linear-gradient(135deg, #2563eb, #4f46e5);
            color: #fff;
            border: none;
            border-radius: 14px;
            padding: 14px;
            font-size: 1.05rem;
            font-weight: 700;
            font-family: inherit;
            cursor: pointer;
            transition: transform 160ms var(--ease-out), opacity 150ms ease;
        }
        .btn-pay:hover { opacity: 0.94; }
        .btn-pay:active { transform: scale(0.97); }
        @media (prefers-reduced-motion: reduce) { .btn-pay { transition: none; } }
        .alert {
            background: rgba(239, 68, 68, 0.18);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #7DD3D1;
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 16px;
            font-size: 0.9rem;
            text-align: center;
        }
        .state-box {
            text-align: center;
            padding: 18px 10px;
        }
        .state-icon {
            width: 68px; height: 68px; border-radius: 50%; margin: 0 auto 14px;
            display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 700;
        }
        .state-icon.ok { background: rgba(16,185,129,.2); border: 2px solid #34d399; color: #34d399; }
        .state-icon.err { background: rgba(239,68,68,.2); border: 2px solid #5B8DEF; color: #5B8DEF; }
    </style>
</head>
<body>
<div class="card">
    <div class="brand">
        <h1>آموزشگاه زبان لرن‌مکس</h1>
        <span><?= htmlspecialchars($dept_label, ENT_QUOTES, 'UTF-8') ?> — پرداخت امن زیبال</span>
    </div>

    <?php if ($err_msg !== ''): ?>
        <div class="alert"><?= htmlspecialchars($err_msg, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($state === 'ready'): ?>
        <div class="timer-bar">
            <span>زمان باقی‌مانده اعتبار لینک:</span>
            <strong id="countdown" dir="ltr">--:--</strong>
        </div>

        <div class="rows">
            <div class="row">
                <span class="lbl">نام زبان‌آموز</span>
                <span class="val"><?= htmlspecialchars((string)$link['student_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <?php if (count($display_items) > 1): ?>
                <?php foreach ($display_items as $it): ?>
                    <div class="row">
                        <span class="lbl">
                            <bdi><?= htmlspecialchars((string)($it['term_label'] ?: 'ترم'), ENT_QUOTES, 'UTF-8') ?></bdi>
                            <?php if (!empty($it['level_name'])): ?>
                                <small style="color:#64748b;">(<bdi><?= htmlspecialchars((string)$it['level_name'], ENT_QUOTES, 'UTF-8') ?></bdi>)</small>
                            <?php endif; ?>
                        </span>
                        <span class="val" style="font-variant-numeric: tabular-nums;"><?= htmlspecialchars(zibal_format_toman((int)$it['amount_toman']), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="row">
                    <span class="lbl" style="color:#cbd5e1;font-weight:700;">جمع کل شهریه (<?= count($display_items) ?> ترم)</span>
                    <span class="val" style="font-variant-numeric: tabular-nums;"><?= htmlspecialchars(zibal_format_toman($display_base_toman), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php else: ?>
                <?php if (!empty($link['term_label'])): ?>
                    <div class="row">
                        <span class="lbl">ترم / دوره</span>
                        <span class="val"><bdi><?= htmlspecialchars((string)$link['term_label'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($link['level_name'])): ?>
                    <div class="row">
                        <span class="lbl">سطح</span>
                        <span class="val"><bdi><?= htmlspecialchars((string)$link['level_name'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
                    </div>
                <?php endif; ?>
                <div class="row">
                    <span class="lbl">مبلغ شهریه</span>
                    <span class="val" style="font-variant-numeric: tabular-nums;"><?= htmlspecialchars(zibal_format_toman($display_base_toman), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>
            <div class="row">
                <span class="lbl">کارمزد درگاه بانکی زیبال</span>
                <span class="val" style="color: #cbd5e1; font-variant-numeric: tabular-nums;"><?= htmlspecialchars(zibal_format_toman($display_fee_toman), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="amount-box">
            <small>مبلغ نهایی قابل پرداخت</small>
            <strong><?= htmlspecialchars(zibal_format_toman($display_total_toman), ENT_QUOTES, 'UTF-8') ?></strong>
        </div>

        <form method="post">
            <input type="hidden" name="c" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <button type="submit" class="btn-pay" id="payBtn">پرداخت آنلاین با درگاه زیبال</button>
        </form>

        <script>
        (function () {
            var sec = <?= (int)$remaining_sec ?>;
            var el = document.getElementById('countdown');
            var btn = document.getElementById('payBtn');
            function tick() {
                if (sec <= 0) {
                    el.textContent = '00:00:00';
                    if (btn) { btn.disabled = true; btn.textContent = 'اعتبار لینک به پایان رسید'; }
                    return;
                }
                var d = Math.floor(sec / 86400);
                var h = Math.floor((sec % 86400) / 3600);
                var m = Math.floor((sec % 3600) / 60);
                var s = sec % 60;
                var hms = ((h > 0 || d > 0) ? ((h < 10 ? '0' : '') + h + ':') : '') + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
                el.textContent = d > 0 ? (d + 'd ' + hms) : hms;
                sec--;
                setTimeout(tick, 1000);
            }
            tick();
        })();
        </script>

    <?php elseif ($state === 'paid'): ?>
        <div class="state-box">
            <div class="state-icon ok">✓</div>
            <h3 style="margin:0 0 8px">شهریه شما تسویه شده است</h3>
            <p style="color:#94a3b8; line-height:1.8; margin:0">
                پرداخت مربوط به <?= htmlspecialchars((string)($link['student_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?> قبلاً تایید و در سیستم حسابداری آموزشگاه ثبت شده است.
            </p>
        </div>
    <?php elseif ($state === 'expired'): ?>
        <div class="state-box">
            <div class="state-icon err">⏱</div>
            <h3 style="margin:0 0 8px">اعتبار لینک پرداخت به پایان رسید</h3>
            <p style="color:#94a3b8; line-height:1.8; margin:0">
                مهلت <?= htmlspecialchars($ttl_label, ENT_QUOTES, 'UTF-8') ?> این لینک پرداخت منقضی شده است. لطفاً برای دریافت لینک جدید با دفتر آموزشگاه تماس بگیرید.
            </p>
        </div>
    <?php else: ?>
        <div class="state-box">
            <div class="state-icon err">✕</div>
            <h3 style="margin:0 0 8px">لینک پرداخت نامعتبر است</h3>
            <p style="color:#94a3b8; line-height:1.8; margin:0">
                لینک وارد شده در سیستم یافت نشد. لطفاً لینک ارسال‌شده از طرف آموزشگاه را مجدداً بررسی کنید.
            </p>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
