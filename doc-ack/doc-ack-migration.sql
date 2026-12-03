-- Патч v40 («путь А»): doc-ack — единый справочник сотрудников.
-- Выполнять от root в MySQL (mysql -u root -p < doc-ack-migration.sql).
-- Порядок: сначала миграция, затем замена sync_worker.php и обновление сайта.

-- 1. Логин сотрудника в справочнике (нужен сайту для привязки по sAMAccountName)
ALTER TABLE `doc-akt`.`employees`
    ADD COLUMN `login` VARCHAR(64) NULL AFTER `GUID_emp`;
ALTER TABLE `doc-akt`.`employees`
    ADD INDEX `idx_employees_login` (`login`);

-- 2. Право на чтение doc-akt для пользователя основного подключения сайта (Test).
-- Подставьте реального пользователя из config.php (переменная DB_TEST_USER;
-- по умолчанию в config.php — halcheeva). Если сайт и БД на разных серверах,
-- замените также хост.
GRANT SELECT ON `doc-akt`.* TO 'halcheeva'@'localhost';
FLUSH PRIVILEGES;
