-- Выполнить в существующей БД Test.
-- Добавляет столбец user_login в обе таблицы результатов.
-- Старые строки получат пустое значение — они останутся видимыми только администраторам.

ALTER TABLE test_results
    ADD COLUMN user_login VARCHAR(64) NOT NULL DEFAULT '' AFTER full_name;

ALTER TABLE practice_test_results
    ADD COLUMN user_login VARCHAR(64) NOT NULL DEFAULT '' AFTER full_name;
