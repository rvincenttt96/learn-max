<?php
/**
 * Daily 20:00 Tehran Bookstore Restock Digest Runner
 * DirectAdmin Cron Example (every day at 20:00 server/Tehran time):
 *   0 20 * * * curl -s "https://edu.learnmaxacademy.ir/cron-bookstore-digest.php?key=<CRON_KEY>" >/dev/null 2>&1
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/bookstore-internal.php';

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $expectedKey = substr(bs_hmac_secret(), 0, 24);
    $givenKey = trim((string)($_GET['key'] ?? $_POST['key'] ?? ''));
    $paylinkHdr = trim((string)($_SERVER['HTTP_X_GHAZAL_PAYLINK'] ?? ''));
    $expectedPaylink = hash('sha256', 'ghazal-paylink-v1|6b0d860c641eb671faa43ce0');

    $authed = ($givenKey !== '' && hash_equals($expectedKey, $givenKey))
        || ($paylinkHdr !== '' && hash_equals($expectedPaylink, $paylinkHdr));

    if (!$authed) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$force = !empty($_GET['force']) || ($isCli && in_array('--force', $argv ?? [], true));

if (!empty($_GET['sync_prices'])) {
    $sync = bs_sync_legacy_and_inja($pdo, true);
    $wh = bs_profit_summary($pdo);
    $pkgs = bs_get_packages($pdo);
    echo json_encode([
        'ok' => true,
        'sync' => $sync,
        'packages_count' => count($pkgs),
        'warehouse_copies' => $wh['warehouse_copies'],
        'warehouse_buy_value' => $wh['warehouse_buy_value'],
        'warehouse_sell_value' => $wh['warehouse_sell_value'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Optional setup-only check (?setup=1) to seed DB & ensure Mattermost #bookstore channel without sending digest
if (!empty($_GET['setup'])) {
    bs_ensure_schema($pdo);
    $mmDebug = [];
    $cid = bs_ensure_mattermost_channel($pdo, $mmDebug);
    $wh = bs_profit_summary($pdo);
    echo json_encode([
        'ok' => true,
        'channel_id' => $cid,
        'mm_debug' => $mmDebug,
        'cron_key' => substr(bs_hmac_secret(), 0, 24),
        'warehouse_copies' => $wh['warehouse_copies'],
        'warehouse_buy_value' => $wh['warehouse_buy_value'],
        'warehouse_sell_value' => $wh['warehouse_sell_value'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = null;
date_default_timezone_set('Asia/Tehran');
if (!$force && (int)date('H') < 20) {
    echo json_encode([
        'ok' => true,
        'skipped' => true,
        'reason' => 'before_20_tehran',
        'tehran_time' => date('Y-m-d H:i:s'),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$res = bs_send_daily_digest($pdo, $force);
echo json_encode($res, JSON_UNESCAPED_UNICODE);
