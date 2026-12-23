-- ПАТЧ v62: счётчик просмотров вопросов доски «Анонимные вопросы».
-- Выполнять от root по ОСНОВНОЙ базе сайта (переменная DB_TEST_NAME в config.php,
-- по умолчанию Test): mysql -u root -p Test < v62_faq_views.sql
-- (или одной командой через config.php прод-версии — см. сообщение к патчу).

ALTER TABLE `faq` ADD COLUMN IF NOT EXISTS `views` INT UNSIGNED NOT NULL DEFAULT 0;
