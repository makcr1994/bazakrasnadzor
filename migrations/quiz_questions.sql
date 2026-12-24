-- v70: банк вопросов тестирования переносится из PHP-файлов в БД Test.
-- Таблица quiz_questions: сами вопросы (текст, варианты JSON-строкой, индекс
-- правильного ответа), признак активности и порядок для редактора.
-- Применение: php scripts/apply_migration_quiz_questions.php (создаёт таблицу
-- и наполняет её из PHP-банков; повторный запуск безопасен).

CREATE TABLE IF NOT EXISTS quiz_questions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mode VARCHAR(16) NOT NULL,
    question_text TEXT NOT NULL,
    options_json TEXT NOT NULL,
    correct_index TINYINT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    INDEX idx_quiz_questions_lookup (mode, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
