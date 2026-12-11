<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/interviews.php';
require_role('supervisor');

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'متد درخواست نامعتبر است.']);
    exit;
}

interviews_ensure_schema($pdo);

$action = trim((string)($_POST['action'] ?? ''));
$user_id = (int)($_SESSION['user_id'] ?? 0);

try {
    if ($action === 'save_eas_interview') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $res = interviews_save_eas($pdo, $class_id, [
            'has_interview' => !empty($_POST['has_interview']) ? 1 : 0,
            'toggle_only' => !empty($_POST['toggle_only']) ? 1 : 0,
            'interviewer_id' => (int)($_POST['interviewer_id'] ?? 0),
            'interviewer_name' => (string)($_POST['interviewer_name'] ?? ''),
            'interview_date' => (string)($_POST['interview_date'] ?? ''),
            'interview_time' => (string)($_POST['interview_time'] ?? ''),
            'interview_status' => !empty($_POST['interview_status']) ? 1 : 0,
        ]);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'toggle_done') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $done = !empty($_POST['interview_status']) ? 1 : 0;
        if ($class_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'شناسه کلاس نامعتبر است.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $st = $pdo->prepare("SELECT class_id FROM eas_management WHERE class_id = ?");
        $st->execute([$class_id]);
        if ($st->fetch()) {
            $pdo->prepare("UPDATE eas_management SET interview_status = ? WHERE class_id = ?")->execute([$done, $class_id]);
        } else {
            $pdo->prepare("INSERT INTO eas_management (class_id, has_interview, interview_status) VALUES (?, 1, ?)")->execute([$class_id, $done]);
        }
        echo json_encode([
            'success' => true,
            'interview_status' => $done,
            'message' => $done ? 'وضعیت مصاحبه به «انجام شد» تغییر یافت.' : 'وضعیت مصاحبه به «در انتظار انجام» تغییر یافت.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'request_transfer') {
        $class_id = (int)($_POST['class_id'] ?? 0);
        $to_sup_id = (int)($_POST['to_supervisor_id'] ?? 0);
        $note = trim((string)($_POST['note'] ?? ''));
        $res = interviews_request_transfer($pdo, $class_id, $user_id, $to_sup_id, $note);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'respond_transfer') {
        $transfer_id = (int)($_POST['transfer_id'] ?? 0);
        $decision = trim((string)($_POST['decision'] ?? ''));
        $res = interviews_respond_transfer($pdo, $transfer_id, $user_id, $decision);
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'run_tomorrow_reminders') {
        $summary = interviews_send_tomorrow_reminders($pdo, false);
        echo json_encode([
            'success' => true,
            'summary' => $summary,
            'message' => "بررسی مصاحبه‌های فردا ({$summary['tomorrow_jalali']}) انجام شد: {$summary['classes_matched']} کلاس، {$summary['student_sms_sent']} پیامک زبان‌آموز، {$summary['supervisor_sms_sent']} پیامک سوپروایزر.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'عملیات ناشناخته است.'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('ajax_interviews error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'خطای سیستمی: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
