<?php
/**
 * Teacher AJAX / page access helpers.
 * Require auth.php (or layout) before calling these when a session is already started.
 */

function teacher_session_id(): int
{
    return (int)($_SESSION['user_id'] ?? 0);
}

/**
 * Boot teacher auth for JSON endpoints. Returns teacher user id or exits with 401 JSON.
 */
function teacher_ajax_require(): int
{
    require_once __DIR__ . '/auth.php';
    if (empty($_SESSION['logged_in']) || ($_SESSION['role'] ?? '') !== 'teacher') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'نشست منقضی شده است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $teacher_id = teacher_session_id();
    if ($teacher_id <= 0) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'نشست منقضی شده است.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $teacher_id;
}

function teacher_owns_class(PDO $pdo, int $class_id, int $teacher_id): bool
{
    if ($class_id <= 0 || $teacher_id <= 0) {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT id FROM classes WHERE id = ? AND teacher_id = ? AND IFNULL(is_deleted, 0) = 0 LIMIT 1'
    );
    $stmt->execute([$class_id, $teacher_id]);
    return (bool)$stmt->fetchColumn();
}

/**
 * Require the logged-in teacher owns $class_id. Exits with JSON 403 or HTML redirect.
 */
function teacher_require_class(PDO $pdo, int $class_id, int $teacher_id, bool $json = true): void
{
    if (teacher_owns_class($pdo, $class_id, $teacher_id)) {
        return;
    }
    if ($json) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'دسترسی غیرمجاز.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: classes.php?error=' . rawurlencode('دسترسی غیرمجاز.'));
    exit;
}
