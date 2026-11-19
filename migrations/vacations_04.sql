-- Миграция 04 модуля «График отпусков»:
-- признак интервала, созданного как запрос на перенос (после закрытия окна сбора)
ALTER TABLE vacation_intervals
    ADD COLUMN is_transfer TINYINT(1) NOT NULL DEFAULT 0;
