<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../includes/webinar.php';

function webinar_json($data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $raw = file_get_contents('php://input');
    $input = [];
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $input = json_decode($raw ?: '[]', true) ?: [];
    } else {
        $input = $_POST ?: [];
    }
    $action = (string)($input['action'] ?? $_GET['action'] ?? '');

    if ($action === 'boot') {
        $row = webinar_create_draft($pdo, 'inside-the-book');
        $cfg = webinar_config();
        $price = webinar_price_meta($cfg);
        webinar_json([
            'ok' => true,
            'registration' => webinar_public_fields($row),
            'meta' => [
                'title' => $cfg['title_fa'] ?? $cfg['title'],
                'subtitle' => $cfg['subtitle'] ?? '',
                'amount_toman' => $price['amount_toman'],
                'amount_label' => $price['amount_label'],
                'list_price_toman' => $price['list_price_toman'],
                'list_price_label' => $price['list_price_label'],
                'has_discount' => $price['has_discount'],
                'age_groups' => webinar_age_groups(),
                'share_url' => $cfg['share_url'] ?? '',
            ],
        ]);
    }

    if ($action === 'save') {
        $token = trim((string)($input['token'] ?? ''));
        if ($token === '') {
            throw new Exception('توکن نامعتبر است.');
        }
        $row = webinar_save_registration($pdo, $token, $input);
        $price = webinar_price_meta();
        // Gateway fee is added only when starting Zibal payment — not shown on the form.
        webinar_json([
            'ok' => true,
            'registration' => webinar_public_fields($row),
            'list_price_label' => $price['list_price_label'],
            'has_discount' => $price['has_discount'],
        ]);
    }

    if ($action === 'apply_code') {
        $token = trim((string)($input['token'] ?? ''));
        if ($token === '') {
            throw new Exception('توکن نامعتبر است.');
        }
        $code = (string)($input['discount_code'] ?? $input['code'] ?? '');
        $row = webinar_apply_discount_code($pdo, $token, $code);
        $fields = webinar_public_fields($row);
        $msg = $fields['discount_code'] !== ''
            ? ('کد ' . $fields['discount_code'] . ' اعمال شد — ' . (int)$fields['discount_percent'] . '٪ تخفیف')
            : 'کد تخفیف برداشته شد.';
        webinar_json([
            'ok' => true,
            'message' => $msg,
            'registration' => $fields,
            'list_price_label' => $fields['list_price_label'],
            'has_discount' => $fields['has_discount'],
        ]);
    }

    if ($action === 'pay') {
        $token = trim((string)($input['token'] ?? ''));
        if ($token === '') {
            throw new Exception('توکن نامعتبر است.');
        }
        $pay = webinar_start_payment($pdo, $token);
        webinar_json(['ok' => true, 'payment' => $pay]);
    }

    if ($action === 'status') {
        $token = trim((string)($input['token'] ?? $_GET['token'] ?? ''));
        $row = webinar_find_by_token($pdo, $token);
        if (!$row) {
            throw new Exception('ثبت‌نام پیدا نشد.');
        }
        webinar_json(['ok' => true, 'registration' => webinar_public_fields($row)]);
    }

    throw new Exception('درخواست نامعتبر است.');
} catch (Throwable $e) {
    $code = $e instanceof PDOException ? 500 : 400;
    if ($e instanceof PDOException && function_exists('ghazal_error_report')) {
        ghazal_error_report('WEBINAR-API', 'خطای دیتابیس وبینار', ghazal_error_trim($e->getMessage()));
    }
    webinar_json(['ok' => false, 'message' => $e->getMessage()], $code);
}
