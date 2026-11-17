-- Выполнить в существующей БД Test.
-- Таблица подробного лога ответов: хранит вопрос, ответ сотрудника и правильный ответ по каждой попытке.

CREATE TABLE IF NOT EXISTS quiz_answer_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    result_id BIGINT UNSIGNED NOT NULL,
    user_login VARCHAR(64) NOT NULL DEFAULT '',
    full_name VARCHAR(255) NOT NULL,
    mode VARCHAR(16) NOT NULL,
    test_date DATETIME NOT NULL,
    question_index INT UNSIGNED NOT NULL,
    question_text TEXT NOT NULL,
    selected_text TEXT NOT NULL,
    correct_text TEXT NOT NULL,
    is_correct TINYINT(1) NOT NULL,
    INDEX idx_log_result (result_id, mode),
    INDEX idx_log_user (user_login),
    INDEX idx_log_date (test_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
