-- Миграция 02 модуля «График отпусков»: шаблоны документов.
-- Таблица vacation_templates — загруженные админом/кадровиком шаблоны DOCX.
-- Идемпотентная: CREATE TABLE IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS vacation_templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doc_type VARCHAR(30) NOT NULL COMMENT 'notice = уведомление о начале отпуска, transfer = уведомление о переносе',
    filename VARCHAR(255) NOT NULL DEFAULT '',
    content LONGBLOB NOT NULL,
    uploaded_by VARCHAR(100) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_type (doc_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
