-- ПАТЧ v41: переключаемая авторизация (kerberos | ldap | local).
-- Выполнять от root по ОСНОВНОЙ базе сайта (переменная DB_TEST_NAME в config.php,
-- по умолчанию Test): mysql -u root -p Test < v41_auth_modes.sql

CREATE TABLE IF NOT EXISTS `site_settings` (
  `key` VARCHAR(64) NOT NULL PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL DEFAULT '',
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Текущий режим: kerberos (сайт работает как раньше, пока режим не сменят в админке)
INSERT INTO `site_settings` (`key`, `value`) VALUES ('auth_mode', 'kerberos')
  ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

CREATE TABLE IF NOT EXISTS `local_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `login` VARCHAR(64) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(255) NOT NULL DEFAULT '',
  `email` VARCHAR(255) NOT NULL DEFAULT '',
  `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Демонстрационная (техническая) учётная запись.
-- Пароль по умолчанию: Demo-Portal-2026 — СМЕНИТЕ его в админке сразу после установки!
-- Повторный запуск миграции сбрасывает пароль demo на исходный, но НЕ включает
-- отключённую учётку (is_active сохраняется как есть). На проде демо-учётка
-- должна быть отключена: UPDATE local_users SET is_active = 0 WHERE login = 'demo';
INSERT INTO `local_users` (`login`, `password_hash`, `full_name`, `email`, `is_admin`, `is_active`)
VALUES ('demo', '$2a$10$5UE5uGydIIim0OFuFPenfu8o4N0AvhEgpI2nZGdXO/KsGk37yytS6', 'Демонстрационный доступ', '', 1, 1)
ON DUPLICATE KEY UPDATE `password_hash` = VALUES(`password_hash`);

-- Грант не нужен: таблицы создаются в основной базе сайта, её пользователь уже имеет к ней доступ.
