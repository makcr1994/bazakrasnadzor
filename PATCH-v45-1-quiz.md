ПАТЧ v45.1 — исправление патча v45 (quiz_config.php)

Проблема:
Патч v45 вернул в page/testirovanie/quiz_config.php функцию quiz_expected_password_hash(),
но она уже объявлена в config.php (строка 189) — в Apache: "Cannot redeclare quiz_expected_password_hash()",
страница тестирования отвечает HTTP 500.

Решение:
Оставляем в quiz_config.php только quiz_database() (её нет нигде — подтверждено ошибками
"Call to undefined function quiz_database()" в логе с 03.12), дубликат quiz_expected_password_hash() убран.

Установка:
  cd /opt/baza1-src
  unzip -o /tmp/v451.zip
  git add page/testirovanie/quiz_config.php
  git commit -m "v45.1: убрать дубликат quiz_expected_password_hash (она уже в config.php); остаётся quiz_database()"
  git push
  bash scripts/deploy.sh

Проверка:
  php -l /var/www/html/page/testirovanie/quiz_config.php   # должна пройти
  Ctrl+F5 на /page/testirovanie/ — 500 должен исчезнуть.
  Если таблиц результатов нет — появится прежнее сообщение
  "Хранилище результатов пока не готово" + строка "quiz results:" в логе;
  тогда выполняются migrations/practice_results.sql и, при отсутствии столбца user_login, quiz_results_access.sql.
