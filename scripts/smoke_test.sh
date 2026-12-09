#!/bin/bash
# ============================================================
# smoke_test.sh v3.1 — быстрая проверка здоровья портала baza1 (v44+v46: выдача оборудования)
#
# v3.1 (09.12.2026): исправлен перенос кавычек в SHOW COLUMNS ... LIKE \"user_login\"
#   (shell съедал кавычки — отсюда SQL-ошибка 1064); из списка quiz-функций убраны
#   несуществующие quiz_is_admin и quiz_user_login.
#
# Новое в v2 (08.12.2026):
#   - раздел 4: ключевые функции PHP (db, quiz_*, site_settings_*)
#     — ловит регрессии вида "Call to undefined function" сразу;
#   - раздел 5: таблицы в базе Test (результаты тестирования,
#     vacation-таблицы, site_settings, local_users, столбец user_login);
#   - раздел 3: крон-проверка толерантна (SKIP вместо ложного FAIL,
#     если crontab недоступен без sudo);
#   - раздел 7: попытка достать лог ошибок через sudo -n.
#
# Запуск на сервере от пользователя makc:
#   bash /var/www/html/scripts/smoke_test.sh
#
# Сохранить вывод в файл (для пересылки Алисе):
#   bash /var/www/html/scripts/smoke_test.sh > /tmp/smoke.txt
#
# Настройка через переменные окружения (по умолчанию как на проде):
#   URL_BASE     — куда стучаться (http://127.0.0.1)
#   HOST_HEADER  — заголовок Host (portal.krasnadzor.local)
#   WEBROOT      — каталог сайта (/var/www/html)
#   ERRLOG       — лог ошибок Apache
#   PHP_INI      — ini для CLI (по умолчанию апачевский)
# ============================================================

set -u

WEBROOT="${WEBROOT:-/var/www/html}"
URL_BASE="${URL_BASE:-http://127.0.0.1}"
HOST_HEADER="${HOST_HEADER:-portal.krasnadzor.local}"
ERRLOG="${ERRLOG:-/var/log/apache2/mysite-error.log}"
PHP_INI="${PHP_INI:-/etc/php/7.3/apache2/php.ini}"

PASS=0; FAIL=0; SKIP=0
ok()   { printf '  PASS: %s\n' "$1"; PASS=$((PASS+1)); }
bad()  { printf '  FAIL: %s\n' "$1"; FAIL=$((FAIL+1)); }
skip() { printf '  SKIP: %s\n' "$1"; SKIP=$((SKIP+1)); }
hr()   { printf '\n== %s ==\n' "$1"; }

echo "Проверка здоровья портала: $(date '+%Y-%m-%d %H:%M:%S')"
echo "Хост: $HOST_HEADER | Каталог: $WEBROOT"

# ---------- 1. Страницы отвечают ----------
hr "1. Страницы"
# curl не проходит Kerberos-SSO, поэтому 401/302 — это НОРМА (сервер жив и просит авторизацию).
# Тревожные коды: 500 (ошибка PHP), 403 (права), 000/timeout (сервер не отвечает).
check_page() {
  local path="$1"
  local code
  code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 \
          -H "Host: $HOST_HEADER" "$URL_BASE$path" 2>/dev/null || echo '000')"
  case "$code" in
    200|301|302|401) ok "$path -> HTTP $code" ;;
    *)               bad "$path -> HTTP $code (ожидались 200/301/302/401)" ;;
  esac
}
check_page "/"
check_page "/page/kadry/"
check_page "/page/novym-sotrudnikam/"
check_page "/page/testirovanie/"
check_page "/page/zhurnaly/"
check_page "/page/equipment/"

# ---------- 2. Базы данных ----------
hr "2. Базы данных"
export WEBROOT
if command -v php >/dev/null 2>&1; then
  PHP_ARGS=(-r)
  [ -f "$PHP_INI" ] && PHP_ARGS=(-c "$PHP_INI" -r)
  PHP_OUT="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    $bases = array("test","sotrudniki","admin_notification","excel_app","transport_requests","equipment");
    foreach ($bases as $b) {
      try {
        if (function_exists("db")) { $pdo = db($b); }
        else { throw new Exception("функция db() не найдена в config.php"); }
        $pdo->query("SELECT 1");
        echo "PASS: база $b подключается\n";
      } catch (Throwable $e) {
        echo "FAIL: база $b: " . $e->getMessage() . "\n";
      }
    }
  ' 2>/dev/null)"
  while IFS= read -r line; do
    [ -z "$line" ] && continue
    case "$line" in
      PASS*) ok "$line" ;;
      FAIL*) bad "$line" ;;
      *)     skip "php: $line" ;;
    esac
  done <<< "$PHP_OUT"
else
  skip "php CLI не найден — проверка баз пропущена"
fi

hr "2.1. Таблицы базы equipment (v46)"
if command -v php >/dev/null 2>&1; then
  PHP_ARGS=(-r)
  [ -f "$PHP_INI" ] && PHP_ARGS=(-c "$PHP_INI" -r)
  PHP_OUT="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    try {
      $pdo = db("equipment");
      $want = array("equipment_items","equipment_issues","equipment_edit_log","equipment_notify_log");
      $have = array();
      foreach ($pdo->query("SHOW TABLES") as $row) { $have[] = reset($row); }
      foreach ($want as $t) {
        if (in_array($t, $have)) { echo "PASS: таблица $t есть\n"; }
        else { echo "FAIL: таблицы $t нет — примените migrations/equipment_01.sql\n"; }
      }
    } catch (Throwable $e) {
      echo "SKIP: база equipment: " . $e->getMessage() . "\n";
    }
  ' 2>/dev/null)"
  while IFS= read -r line; do
    [ -z "$line" ] && continue
    case "$line" in
      PASS*) ok "$line" ;;
      FAIL*) bad "$line" ;;
      SKIP*) skip "${line#SKIP: }" ;;
      *)     skip "php: $line" ;;
    esac
  done <<< "$PHP_OUT"
else
  skip "php CLI не найден — проверка таблиц пропущена"
fi

# ---------- 3. Крон (v44: напоминания об отпуске) ----------
hr "3. Крон (v44: напоминания об отпуске)"
CRON_HIT=""
if command -v crontab >/dev/null 2>&1; then
  if crontab -l 2>/dev/null | grep -q "vacation_reminders.php"; then
    CRON_HIT="own"
  elif sudo -n crontab -l 2>/dev/null | grep -q "vacation_reminders.php"; then
    CRON_HIT="root"
  fi
fi
case "$CRON_HIT" in
  own)  ok "vacation_reminders.php есть в crontab текущего пользователя" ;;
  root) ok "vacation_reminders.php есть в root-crontab (через sudo -n)" ;;
  *)    skip "vacation_reminders.php не виден в crontab без sudo — проверьте вручную: sudo crontab -l | grep vacation" ;;
esac

# ---------- 4. Ключевые функции PHP ----------
hr "4. Ключевые функции (после патчей)"
if command -v php >/dev/null 2>&1; then
  # 4a. Функции из config.php и lib/ (безопасно грузить целиком)
  PHP_OUT_F="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    require_once $root . "/lib/site_settings.php";
    foreach (array("db","site_settings_get","site_settings_int") as $f) {
      if (function_exists($f)) { echo "PASS: функция $f на месте\n"; }
      else { echo "FAIL: функция $f ОТСУТСТВУЕТ\n"; }
    }
  ' 2>/dev/null)"
  while IFS= read -r line; do
    [ -z "$line" ] && continue
    case "$line" in
      PASS*) ok "$line" ;;
      FAIL*) bad "$line" ;;
      *)     skip "php: $line" ;;
    esac
  done <<< "$PHP_OUT_F"

  # 4b. quiz_*: грузим отдельным запуском (фатал "Cannot redeclare" не ловится try/catch,
  #     поэтому оцениваем по наличию LOAD_OK в выводе; stderr показываем в SKIP-строке)
  PHP_OUT_Q="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    try {
      require $root . "/page/testirovanie/quiz_config.php";
      foreach (array("quiz_database","quiz_modes","quiz_official_password_valid",
                     "quiz_expected_password_hash") as $f) {
        if (function_exists($f)) { echo "PASS: функция $f на месте\n"; }
        else { echo "FAIL: функция $f ОТСУТСТВУЕТ\n"; }
      }
    } catch (Throwable $e) {
      echo "FAIL: quiz_config не загрузился: " . $e->getMessage() . "\n";
    }
  ' 2>&1)"
  if printf '%s' "$PHP_OUT_Q" | grep -q 'PASS: функция quiz_database на месте'; then
    while IFS= read -r line; do
      case "$line" in
        PASS*) ok "${line#PASS: }" ;;
        FAIL*) bad "${line#FAIL: }" ;;
      esac
    done <<< "$(printf '%s' "$PHP_OUT_Q" | grep -E '^(PASS|FAIL):')"
  else
    ERR1="$(printf '%s' "$PHP_OUT_Q" | grep -m1 -E 'Fatal|Parse|Warning|Error' || true)"
    if [ -n "$ERR1" ]; then
      bad "quiz_config.php не загружается: $ERR1"
    else
      bad "quiz_config.php не дал ожидаемого вывода (проверьте php -l)"
    fi
  fi
else
  skip "php CLI не найден — проверка функций пропущена"
fi

# ---------- 5. Таблицы в базе Test ----------
hr "5. Таблицы и столбцы (база Test)"
if command -v php >/dev/null 2>&1; then
  PHP_OUT_T="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    try {
      $pdo = db("test");
      foreach (array("test_results","practice_test_results","vacation_intervals",
                     "vacation_reminder_log","site_settings","local_users") as $t) {
        $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t));
        if ($st && $st->fetchColumn()) { echo "PASS: таблица $t есть\n"; }
        else { echo "FAIL: таблицы $t НЕТ\n"; }
      }
      foreach (array("test_results","practice_test_results") as $t) {
        $st = $pdo->query("SHOW COLUMNS FROM `$t` LIKE \"user_login\"");
        if ($st && $st->fetchColumn()) { echo "PASS: $t.user_login есть\n"; }
        else { echo "FAIL: в $t нет столбца user_login\n"; }
      }
    } catch (Throwable $e) {
      echo "FAIL: проверка таблиц: " . $e->getMessage() . "\n";
    }
  ' 2>/dev/null)"
  while IFS= read -r line; do
    [ -z "$line" ] && continue
    case "$line" in
      PASS*) ok "$line" ;;
      FAIL*) bad "$line" ;;
      *)     skip "php: $line" ;;
    esac
  done <<< "$PHP_OUT_T"
else
  skip "php CLI не найден — проверка таблиц пропущена"
fi

# ---------- 6. Файлы и права ----------
hr "6. Файлы и права"
if [ -d "$WEBROOT" ]; then ok "веб-каталог существует"; else bad "нет каталога $WEBROOT"; fi
if [ -f "$WEBROOT/config.php" ]; then ok "config.php на месте"; else bad "config.php отсутствует"; fi
if [ -f "$WEBROOT/auth.php" ]; then ok "auth.php на месте (v41)"; else bad "auth.php отсутствует (v41)"; fi
if [ -f "$WEBROOT/cron/vacation_reminders.php" ]; then ok "cron/vacation_reminders.php на месте (v44)"; else bad "нет cron/vacation_reminders.php (v44)"; fi
for f in page/equipment/index.php page/equipment/api.php page/equipment/export.php lib/equipment.php css/equipment.css js/equipment.js; do
  if [ -f "$WEBROOT/$f" ]; then ok "$f на месте (v46)"; else bad "нет $WEBROOT/$f (v46)"; fi
done
if grep -q "page/equipment" "$WEBROOT/index.php" 2>/dev/null; then
  ok "карточка «Выдача оборудования» есть на главной (v46)"
else
  bad "на главной НЕТ карточки «Выдача оборудования» (v46)"
fi
if grep -q "page/equipment/index.php" "$WEBROOT/header.php" 2>/dev/null; then
  ok "пункт меню «Выдача оборудования» есть в header.php (v46)"
else
  bad "в header.php НЕТ пункта «Выдача оборудования» (v46)"
fi
if [ -f "$WEBROOT/page/testirovanie/quiz_official_questions.php" ]; then ok "банк вопросов (основной) на месте"; else bad "нет page/testirovanie/quiz_official_questions.php"; fi
if [ -f "$WEBROOT/page/testirovanie/quiz_practice_questions.php" ]; then ok "банк вопросов (пробный) на месте"; else bad "нет page/testirovanie/quiz_practice_questions.php"; fi
if [ -f /var/www/doc-ack/admin_panel/check_users.php ]; then ok "doc-ack/admin_panel/check_users.php на месте"; else bad "нет /var/www/doc-ack/admin_panel/check_users.php (обязателен вне html)"; fi
OWNER="$(stat -c '%U:%G' "$WEBROOT" 2>/dev/null || echo '?')"
if [ "$OWNER" = "makc:makc" ]; then ok "владелец $WEBROOT = makc:makc"; else bad "владелец $WEBROOT = $OWNER (ожидался makc:makc)"; fi

# ---------- 7. Свежие ошибки Apache ----------
hr "7. Свежие ошибки Apache (последние 10 строк)"
LOG_SHOW=""
if [ -r "$ERRLOG" ]; then
  LOG_SHOW="$(tail -n 10 "$ERRLOG" 2>/dev/null || true)"
elif sudo -n tail -n 10 "$ERRLOG" >/dev/null 2>&1; then
  LOG_SHOW="$(sudo -n tail -n 10 "$ERRLOG" 2>/dev/null || true)"
fi
if [ -n "$LOG_SHOW" ]; then
  echo "$LOG_SHOW"
  skip "выше лог — разбор передаём Алисе"
else
  skip "нет доступа к $ERRLOG (запустите скрипт с sudo)"
fi

# ---------- Итог ----------
hr "Итог"
echo "PASS: $PASS   FAIL: $FAIL   SKIP: $SKIP"
if [ "$FAIL" -gt 0 ]; then
  echo "Есть сбои — пришлите весь вывод Алисе."
  exit 1
fi
echo "Всё зелёное."
exit 0
