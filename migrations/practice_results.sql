-- Выполнить в существующей БД Test. Существующую test_results не изменять.
CREATE TABLE IF NOT EXISTS practice_test_results (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(255) NOT NULL,
    correct_answers INT UNSIGNED NOT NULL,
    total_questions INT UNSIGNED NOT NULL,
    test_date DATETIME NOT NULL,
    INDEX idx_practice_test_date (test_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
