<?php
/**
 * Daily Cron Job: Send reminder SMS to students and interviewer for tomorrow's interviews
 */
date_default_timezone_set('Asia/Tehran');
@set_time_limit(180);
ignore_user_abort(true);

require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/interviews.php';

try {
    $summary = interviews_send_tomorrow_reminders($pdo, false);
    if (PHP_SAPI === 'cli' || !empty($_GET['debug'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'summary' => $summary], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
} catch (Throwable $e) {
    error_log(date('[Y-m-d H:i:s] ') . "Interview Reminder Cron Error: " . $e->getMessage() . "\n", 3, __DIR__ . '/cron_error_log.txt');
}
