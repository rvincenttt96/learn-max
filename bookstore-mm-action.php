<?php
/**
 * Mattermost Interactive Message Action Handler for Bookseller Bot (#bookstore)
 * Handles:
 *  - mark_ordered: marks all awaiting_stock orders as ordered_supplier and updates post with "بار رسید" button
 *  - mark_arrived: marks ordered_supplier/awaiting_stock orders as ready_pickup and closes the action card
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/bookstore-internal.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$raw = file_get_contents('php://input');
$payload = json_decode((string)$raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ephemeral_text' => 'درخواست نامعتبر است.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ctx = is_array($payload['context'] ?? null) ? $payload['context'] : [];
$action = trim((string)($ctx['action'] ?? ''));
$date = trim((string)($ctx['date'] ?? ''));
$sig = trim((string)($ctx['sig'] ?? ''));
$actor = trim((string)($payload['user_name'] ?? 'مدیر'));

if ($action === '' || $date === '' || !bs_verify_action($action, $date, $sig)) {
    echo json_encode(['ephemeral_text' => 'امضای امنیتی دکمه معتبر نیست.'], JSON_UNESCAPED_UNICODE);
    exit;
}

date_default_timezone_set('Asia/Tehran');
$timeNow = date('H:i');
$hookUrl = 'https://edu.learnmaxacademy.ir/bookstore-mm-action.php';

if ($action === 'mark_ordered') {
    $res = bs_mark_supplier_ordered($pdo, '@' . $actor);
    $cntOrders = (int)($res['orders_updated'] ?? 0);
    $cntBooks = (int)($res['books_updated'] ?? 0);

    $summary = $cntOrders > 0
        ? "✅ **لیست به پخش سفارش داده شد** (توسط `{$actor}` در ساعت {$timeNow} — {$cntOrders} سفارش / {$cntBooks} جلد به حالت «سفارش داده شد» منتقل گردید)."
        : "✅ **تایید سفارش ثبت شد** (توسط `{$actor}` در ساعت {$timeNow} — همه سفارش‌ها از قبل در وضعیت سفارش داده شده بودند).";

    echo json_encode([
        'update' => [
            'props' => [
                'attachments' => [[
                    'color' => '#10b981',
                    'text' => $summary . "\nوقتی کتاب‌ها به آموزشگاه رسیدند، دکمه زیر را بزنید:",
                    'actions' => [[
                        'id' => 'bsmarkarrived',
                        'name' => '📦 بار رسید و آماده تحویل شد',
                        'style' => 'good',
                        'integration' => [
                            'url' => $hookUrl,
                            'context' => [
                                'action' => 'mark_arrived',
                                'date' => $date,
                                'sig' => bs_sign_action('mark_arrived', $date),
                            ],
                        ],
                    ]],
                ]],
            ],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'mark_arrived') {
    $res = bs_mark_supplier_arrived($pdo, '@' . $actor);
    $ready = (int)($res['orders_ready'] ?? 0);

    $summary = $ready > 0
        ? "📦 **بار کتاب‌ها رسید!** {$ready} سفارش به حالت **«آماده تحویل در آموزشگاه»** تغییر وضعیت یافت (ثبت توسط `{$actor}` در ساعت {$timeNow})."
        : "📦 **رسیدن بار ثبت شد** (توسط `{$actor}` در ساعت {$timeNow} — سفارش منتظری باقی نمانده بود).";

    echo json_encode([
        'update' => [
            'props' => [
                'attachments' => [[
                    'color' => '#3b82f6',
                    'text' => $summary,
                ]],
            ],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

echo json_encode(['ephemeral_text' => 'عملیات ناشناخته است.'], JSON_UNESCAPED_UNICODE);
