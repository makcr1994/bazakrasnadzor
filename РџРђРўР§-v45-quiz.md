# Патч v45 — фикс регрессии тестирования после v42

## Признак
При нажатии «Пробное тестирование» (и при старте основного теста) появляется
«Хранилище результатов пока не готово. Обратитесь к администратору.»
В /var/log/apache2/mysite-error.log: `quiz preflight: Call to undefined function quiz_database()`.

## Причина
Патч v42 заменил `page/testirovanie/quiz_config.php`, но в новой версии файла
не оказались функции `quiz_database()` (соединение с базой Test) и
`quiz_expected_password_hash()` (резервный хеш пароля основного теста).
Их вызывают `quiz_api.php` (preflight при старте, фиксация ответа, сохранение
результата) и `page/testirovanie/results.php` (страница результатов).
Тестирование не работало с 03.12.2026.

## Состав патча
- `page/testirovanie/quiz_config.php` — к версии v42 добавлены
  `quiz_database()` (через штатный `db('test')` из config.php) и
  `quiz_expected_password_hash()` (env `QUIZ_OFFICIAL_PASSWORD_SHA256`,
  иначе SHA-256 от `123456`).

## Установка
```bash
cd /opt/baza1-src
unzip -o /путь/до/baza-patch-v45-quiz-fix.zip
git add page/testirovanie/quiz_config.php
git commit -m "v45: возврат quiz_database() и quiz_expected_password_hash() в quiz_config.php (регрессия v42)"
git push
bash deploy.sh
```

## Проверка
1. Ctrl+F5 на /page/testirovanie/ → «Пробное тестирование» → появляются вопросы,
   отвечать и дойти до конца.
2. Если сохранение результата не происходит — в базе Test должны существовать
   таблицы `test_results` и `practice_test_results` со столбцом `user_login`:
   ```bash
   mysql -u halcheeva -p Test -e "SHOW TABLES LIKE '%results%';"
   mysql -u halcheeva -p Test < migrations/practice_results.sql
   mysql -u halcheeva -p Test < migrations/quiz_results_access.sql
   ```
   (если столбец `user_login` уже есть — второй файл не выполнять, ALTER упадёт)
3. Пароль основного теста: если он задан в «Настройках портала»
   (поле «Пароль основного теста») — механизм не изменился. Если НЕ задан —
   действует прежний дефолт (переменная окружения `QUIZ_OFFICIAL_PASSWORD_SHA256`,
   иначе пароль `123456`); сверьте с тем, что знают сотрудники.
