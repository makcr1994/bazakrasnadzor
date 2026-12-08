-- Патч v44: лог отправленных напоминаний об отпуске.
-- Гарантирует, что письмо «за N дней» уйдёт один раз на каждый интервал отпуска.
-- kind — за сколько дней до начала напоминание (30, 10; берётся из настроек vac_remind_days_1/2).
-- При удалении интервала (перенос, сброс года) записи лога удаляются каскадом.

CREATE TABLE IF NOT EXISTS vacation_reminder_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    interval_id INT UNSIGNED NOT NULL,
    kind VARCHAR(8) NOT NULL,
    sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_interval_kind (interval_id, kind),
    CONSTRAINT fk_vrem_interval FOREIGN KEY (interval_id)
        REFERENCES vacation_intervals (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
