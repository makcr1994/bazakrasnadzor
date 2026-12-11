-- v46: очередь писем согласования «Графика отпусков».
-- 1) Новый статус 'record' — строки-события без письма (журнал для администратора).
-- 2) Старые записи журнала (без письма в payload) переводятся в 'record'.
-- Скрипт идемпотентен: повторный запуск не наносит вреда.

ALTER TABLE vacation_notifications
    MODIFY COLUMN status ENUM('queued','sent','failed','record') NOT NULL DEFAULT 'queued';

UPDATE vacation_notifications
   SET status = 'record'
 WHERE status = 'queued'
   AND (payload IS NULL OR payload NOT LIKE '%"to"%');
