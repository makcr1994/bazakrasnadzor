-- ПАТЧ v63: обсуждение вопросов (таблица ответов) для доски «Анонимные вопросы».
-- Выполнять от root по ОСНОВНОЙ базе сайта (переменная DB_TEST_NAME в config.php,
-- по умолчанию Test): mysql -u root -p Test < v63_faq_answers.sql
-- Или одной командой (см. сообщение к патчу).

CREATE TABLE IF NOT EXISTS `faq_answers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `faq_id` INT UNSIGNED NOT NULL,
  `answer` TEXT NOT NULL,
  `author_name` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_faq_id` (`faq_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Перенос старых ответов из легаси-колонок faq (однократно;
-- повторный запуск не создаст дублей).
INSERT INTO `faq_answers` (`faq_id`, `answer`, `author_name`, `created_at`)
SELECT f.`id`, f.`answer`, f.`author_name`, COALESCE(f.`answered_at`, f.`created_at`)
FROM `faq` f
WHERE f.`answer` IS NOT NULL AND f.`answer` <> ''
  AND NOT EXISTS (
    SELECT 1 FROM `faq_answers` a
    WHERE a.`faq_id` = f.`id` AND a.`answer` = f.`answer` AND a.`author_name` = f.`author_name`
  );
