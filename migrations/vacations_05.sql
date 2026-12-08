-- Миграция 05 модуля «График отпусков» (v36):
-- 1) отпуска без сохранения зарплаты: признак unpaid у интервала и отдельная заявка is_unpaid
-- 2) индивидуальные лимиты на каждый год: таблица vacation_personal_limits + год в истории лимитов
-- 3) актуальный год: флаг is_current в vacation_year_settings
-- Применение: sudo mysql Test < migrations/vacations_05.sql

ALTER TABLE vacation_intervals
    ADD COLUMN unpaid TINYINT(1) NOT NULL DEFAULT 0 AFTER bonus_requested;

ALTER TABLE vacation_requests
    ADD COLUMN is_unpaid TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE vacation_year_settings
    ADD COLUMN is_current TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE vacation_limit_history
    ADD COLUMN year SMALLINT UNSIGNED NULL AFTER employee_id;

CREATE TABLE IF NOT EXISTS vacation_personal_limits (
    employee_id INT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    personal_limit SMALLINT UNSIGNED NULL COMMENT 'NULL = базовый лимит года',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (employee_id, year),
    CONSTRAINT fk_vpl_employee FOREIGN KEY (employee_id) REFERENCES vacation_employees (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- актуальным назначается самый поздний из настроенных годов
UPDATE vacation_year_settings ys
SET ys.is_current = 1
WHERE ys.year = (SELECT mx FROM (SELECT MAX(year) AS mx FROM vacation_year_settings) t);

-- существующие личные лимиты переносятся в актуальный год
INSERT INTO vacation_personal_limits (employee_id, year, personal_limit)
SELECT ve.id, (SELECT mx FROM (SELECT MAX(year) AS mx FROM vacation_year_settings) t), ve.personal_limit
FROM vacation_employees ve
WHERE ve.personal_limit IS NOT NULL;

-- существующая история лимитов относится к актуальному году
UPDATE vacation_limit_history
SET year = (SELECT mx FROM (SELECT MAX(year) AS mx FROM vacation_year_settings) t)
WHERE year IS NULL;

-- 03.12.2026: уникальный ключ учитывает is_unpaid —
-- обычная заявка и заявка «без содержания» сосуществуют
ALTER TABLE vacation_requests
  DROP INDEX uq_employee_year,
  ADD UNIQUE KEY uq_employee_year (employee_id, year, is_unpaid);
-- 2026-12-08: ключ uq_employee_year учитывает is_unpaid (баг 1062 Duplicate '1-2027');
-- на сервере ALTER применён вручную, здесь фиксируется для свежих установок
ALTER TABLE vacation_intervals
  DROP INDEX uq_employee_year,
  ADD UNIQUE KEY uq_employee_year (employee_id, year, is_unpaid);

