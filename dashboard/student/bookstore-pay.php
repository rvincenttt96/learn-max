<?php
/**
 * Bookstore Online Payment Initiator (POST JSON) -> Zibal /v1/request -> Redirect URL
 * Delivery:
 *   - pickup: books sell_total only (postage = 0)
 *   - post:   books sell_total + 200,000 Tomans postage
 * Order is submitted to books.ghazalify.com ONLY after Zibal /v1/verify succeeds!
 */

require_once '../../includes/auth.php';
require_once '../../includes/db.php';
require_once '../../includes/bookstore.php';
require_once '../../includes/bookstore-internal.php';
require_once '../../includes/zibal.php';

require_role('student');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $pdo->prepare('SELECT id, full_name, username, phone FROM users WHERE id = ? AND is_deleted = 0 LIMIT 1');
$stmt->execute([(int)$_SESSION['user_id']]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$student) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'حساب کاربری پیدا نشد.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode((string)$raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$package_code = trim((string)($input['package'] ?? ''));
$books_raw = is_array($input['books'] ?? null) ? $input['books'] : [];
$delivery_type = trim((string)($input['delivery_type'] ?? 'pickup'));
$address = trim((string)($input['address'] ?? ''));
$postal_code = trim((string)($input['postal_code'] ?? ''));

$catalog = bs_student_priced_catalog($pdo);
if ($package_code === '' || !array_key_exists($package_code, $catalog)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'لطفاً یک سطح / پکیج معتبر انتخاب کنید.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pkgItems = is_array($catalog[$package_code]['items'] ?? null) ? $catalog[$package_code]['items'] : [];
$itemsByTitle = [];
$available = [];
foreach ($pkgItems as $it) {
    $t = trim((string)($it['title'] ?? ''));
    if ($t !== '') {
        $available[] = $t;
        $itemsByTitle[$t] = $it;
    }
}

$selected = [];
foreach ($books_raw as $title) {
    $title = trim((string)$title);
    if ($title !== '' && isset($itemsByTitle[$title])) {
        if (!in_array($title, $selected, true)) {
            $selected[] = $title;
        }
    }
}
if ($available !== [] && $selected === []) {
    $selected = $available;
}

$deliveryCheck = bookstore_validate_delivery($delivery_type, $address, $postal_code);
if (empty($deliveryCheck['ok'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => (string)($deliveryCheck['error'] ?? 'اطلاعات تحویل نامعتبر است.')], JSON_UNESCAPED_UNICODE);
    exit;
}

$sell_total = 0;
$buy_total = 0;
foreach ($selected as $t) {
    $sell_total += (int)($itemsByTitle[$t]['sell_price'] ?? 0);
    $buy_total += (int)($itemsByTitle[$t]['buy_price'] ?? 0);
}
if ($sell_total <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'قیمت کتاب‌های انتخاب‌شده هنوز در سیستم ثبت نشده است. لطفاً با دفتر تماس بگیرید.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$postage_fee = ($deliveryCheck['type'] === 'post') ? bookstore_postage_fee() : 0;
$grand_total = $sell_total + $postage_fee;
$gateway_fee = zibal_calc_gateway_fee_tomans($grand_total);
$amount_rial = ($grand_total + $gateway_fee) * 10;

zibal_bookstore_ensure_schema($pdo);

$user_id = (int)$student['id'];
$order_id = 'BOOK-' . date('YmdHis') . '-' . $user_id . '-' . random_int(1000, 9999);
$callback_url = 'https://edu.learnmaxacademy.ir/dashboard/student/bookstore-callback.php';
$desc = 'خرید کتاب ' . $package_code . ' (' . ($deliveryCheck['type'] === 'post' ? 'ارسال پستی' : 'تحویل حضوری') . ') - ' . $student['full_name'] . ' (' . $student['username'] . ')';

// Close older abandoned initiated attempts
$pdo->prepare("
    UPDATE zibal_bookstore_orders
    SET status = 'cancelled', error_message = 'جایگزین شده با سفارش جدید'
    WHERE user_id = ? AND status = 'initiated' AND submitted_to_books = 0
")->execute([$user_id]);

$ins = $pdo->prepare("
    INSERT INTO zibal_bookstore_orders (
        order_id, user_id, student_code, package_code, books_json,
        delivery_type, address, postal_code, sell_total, buy_total, postage_fee,
        amount_toman, amount_rial, status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'initiated')
");
$ins->execute([
    $order_id,
    $user_id,
    (string)($student['username'] ?? ''),
    $package_code,
    json_encode($selected, JSON_UNESCAPED_UNICODE),
    $deliveryCheck['type'],
    $deliveryCheck['address'],
    $deliveryCheck['postal_code'],
    $sell_total,
    $buy_total,
    $postage_fee,
    $grand_total,
    $amount_rial,
]);
$tx_id = (int)$pdo->lastInsertId();

$res = zibal_request($amount_rial, $callback_url, $order_id, $desc, (string)($student['phone'] ?? ''));
if (empty($res['ok']) || (int)($res['result'] ?? 0) !== 100 || empty($res['trackId'])) {
    $err = !empty($res['result']) ? zibal_result_message((int)$res['result']) : (string)($res['error'] ?? 'اتصال به درگاه زیبال ناموفق بود.');
    $pdo->prepare("UPDATE zibal_bookstore_orders SET status = 'failed', zibal_result = ?, error_message = ? WHERE id = ?")
        ->execute([(int)($res['result'] ?? 0), mb_substr($err, 0, 250, 'UTF-8'), $tx_id]);
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => $err], JSON_UNESCAPED_UNICODE);
    exit;
}

$track_id = (int)$res['trackId'];
$pdo->prepare("UPDATE zibal_bookstore_orders SET track_id = ?, zibal_result = 100 WHERE id = ?")
    ->execute([$track_id, $tx_id]);

echo json_encode([
    'ok' => true,
    'track_id' => $track_id,
    'redirect_url' => zibal_start_url($track_id),
], JSON_UNESCAPED_UNICODE);
