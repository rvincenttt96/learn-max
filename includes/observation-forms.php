<?php
/**
 * Observation form schema bootstrap.
 * Live hosts may still have a minimal payload-only table; panel code expects wide columns.
 */

function observation_forms_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS observation_forms (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                class_id INT UNSIGNED NOT NULL,
                teacher_id INT UNSIGNED NULL,
                observer_id INT UNSIGNED NULL,
                observer_name VARCHAR(191) NULL,
                date DATE NULL,
                class_level VARCHAR(64) NULL,
                number_of_students INT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_obs_class (class_id),
                KEY idx_obs_teacher (teacher_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        error_log('observation_forms create: ' . $e->getMessage());
    }

    $need = [
        'teacher_id' => "INT UNSIGNED NULL",
        'observer_id' => "INT UNSIGNED NULL",
        'observer_name' => "VARCHAR(191) NULL",
        'date' => "DATE NULL",
        'class_level' => "VARCHAR(64) NULL",
        'number_of_students' => "INT NULL",
        'lesson_aims' => "TINYINT(1) NULL DEFAULT 0",
        'lesson_stages' => "TINYINT(1) NULL DEFAULT 0",
        'lesson_timing' => "TINYINT(1) NULL DEFAULT 0",
        'anticipates_problems' => "TINYINT(1) NULL DEFAULT 0",
        'lesson_comments' => "TEXT NULL",
        'seating_arrangement' => "TINYINT(1) NULL DEFAULT 0",
        'clear_instructions' => "TINYINT(1) NULL DEFAULT 0",
        'monitoring_students' => "TINYINT(1) NULL DEFAULT 0",
        'fair_attention' => "TINYINT(1) NULL DEFAULT 0",
        'management_comments' => "TEXT NULL",
        'stt_vs_ttt' => "TINYINT(1) NULL DEFAULT 0",
        'elicitation_ccqs' => "TINYINT(1) NULL DEFAULT 0",
        'error_correction' => "TINYINT(1) NULL DEFAULT 0",
        'interaction_patterns' => "TINYINT(1) NULL DEFAULT 0",
        'methodology_comments' => "TEXT NULL",
        'graded_language' => "TINYINT(1) NULL DEFAULT 0",
        'models_language' => "TINYINT(1) NULL DEFAULT 0",
        'uses_visuals' => "TINYINT(1) NULL DEFAULT 0",
        'language_comments' => "TEXT NULL",
        'encourages_english' => "TINYINT(1) NULL DEFAULT 0",
        'shows_motivation' => "TINYINT(1) NULL DEFAULT 0",
        'equal_opportunities' => "TINYINT(1) NULL DEFAULT 0",
        'checks_understanding' => "TINYINT(1) NULL DEFAULT 0",
        'engagement_comments' => "TEXT NULL",
        'relevant_materials' => "TINYINT(1) NULL DEFAULT 0",
        'clear_boardwork' => "TINYINT(1) NULL DEFAULT 0",
        'technology_supports' => "TINYINT(1) NULL DEFAULT 0",
        'materials_comments' => "TEXT NULL",
        'punctual_prepared' => "TINYINT(1) NULL DEFAULT 0",
        'positive_rapport' => "TINYINT(1) NULL DEFAULT 0",
        'encourages_confidence' => "TINYINT(1) NULL DEFAULT 0",
        'enthusiasm_patience' => "TINYINT(1) NULL DEFAULT 0",
        'attitude_comments' => "TEXT NULL",
        'constructive_feedback' => "TINYINT(1) NULL DEFAULT 0",
        'formative_assessment' => "TINYINT(1) NULL DEFAULT 0",
        'tracks_progress' => "TINYINT(1) NULL DEFAULT 0",
        'clear_summary' => "TINYINT(1) NULL DEFAULT 0",
        'assessment_comments' => "TEXT NULL",
        'strengths' => "TEXT NULL",
        'areas_for_improvement' => "TEXT NULL",
        'suggestions' => "TEXT NULL",
        'additional_notes' => "TEXT NULL",
        'created_at' => "DATETIME NULL DEFAULT CURRENT_TIMESTAMP",
    ];

    try {
        $have = array_flip($pdo->query('SHOW COLUMNS FROM observation_forms')->fetchAll(PDO::FETCH_COLUMN) ?: []);
        foreach ($need as $col => $def) {
            if (!isset($have[$col])) {
                $pdo->exec("ALTER TABLE observation_forms ADD COLUMN `{$col}` {$def}");
            }
        }
        // Map legacy supervisor_id → observer_id when present.
        $have = array_flip($pdo->query('SHOW COLUMNS FROM observation_forms')->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if (isset($have['supervisor_id'], $have['observer_id'])) {
            $pdo->exec("UPDATE observation_forms SET observer_id = supervisor_id WHERE observer_id IS NULL AND supervisor_id IS NOT NULL");
        }
    } catch (Throwable $e) {
        error_log('observation_forms ensure: ' . $e->getMessage());
    }
}
