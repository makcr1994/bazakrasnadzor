#!/bin/bash
# ============================================================
# smoke_test.sh v4 — быстрая проверка здоровья портала baza1
#
# Новое в v4 (09.12.2026, патч v48):
#   - проверка cache-bust ?v=48 и фильтра по категориям (js) в разделе оборудования.
#
# Новое в v3 (09.12.2026, патч v47):
#   - раздел оборудования: база equipment, таблицы, столбец
#     inventory_by_employee (проверка миграции v46.6), функции lib/equipment.php,
#     dry-run крона cron/equipment_reminders.php;
#   - крон-проверка теперь и для equipment_reminders.php (v47).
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

# ---------- 3. Крон (v44: отпуска, v47: оборудование) ----------
hr "3. Крон (v44: отпуска, v47: оборудование)"
check_cron() {
  local name="$1" pattern="$2" hit=""
  if command -v crontab >/dev/null 2>&1; then
    if crontab -l 2>/dev/null | grep -q "$pattern"; then
      hit="own"
    elif sudo -n crontab -l 2>/dev/null | grep -q "$pattern"; then
      hit="root"
    fi
  fi
  case "$hit" in
    own)  ok "$name есть в crontab текущего пользователя" ;;
    root) ok "$name есть в root-crontab (через sudo -n)" ;;
    *)    skip "$name не виден в crontab без sudo — проверьте вручную: sudo crontab -l | grep $pattern" ;;
  esac
}
check_cron "vacation_reminders.php"  "vacation_reminders.php"
check_cron "equipment_reminders.php" "equipment_reminders.php"

# dry-run крона оборудования (v47): код выхода 0 и разборчивый вывод
if [ -f "$WEBROOT/cron/equipment_reminders.php" ]; then
  if [ -f "$PHP_INI" ]; then
    CRON_OUT="$(php -c "$PHP_INI" "$WEBROOT/cron/equipment_reminders.php" --dry-run 2>&1)"
  else
    CRON_OUT="$(php "$WEBROOT/cron/equipment_reminders.php" --dry-run 2>&1)"
  fi
  CRON_RC=$?
  if [ "$CRON_RC" -eq 0 ]; then
    ok "equipment_reminders.php --dry-run: код выхода 0"
  else
    bad "equipment_reminders.php --dry-run: код выхода $CRON_RC"
  fi
  echo "$CRON_OUT" | sed "s/^/    /"
else
  bad "нет $WEBROOT/cron/equipment_reminders.php (v47)"
fi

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
                     "quiz_expected_password_hash","quiz_is_admin","quiz_user_login") as $f) {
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
  # 4c. equipment_*: грузим отдельным запуском (lib/equipment.php)
  PHP_OUT_E="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    require_once $root . "/lib/equipment.php";
    foreach (array("equipment_pdo","equipment_admin","equipment_employee_by_login",
                   "equipment_mail_remind","equipment_log_notify") as $f) {
      if (function_exists($f)) { echo "PASS: функция $f на месте\n"; }
      else { echo "FAIL: функция $f ОТСУТСТВУЕТ\n"; }
    }
  ' 2>&1)"
  if printf '%s' "$PHP_OUT_E" | grep -q "PASS: функция equipment_pdo на месте"; then
    while IFS= read -r line; do
      case "$line" in
        PASS*) ok "${line#PASS: }" ;;
        FAIL*) bad "${line#FAIL: }" ;;
      esac
    done <<< "$(printf '%s' "$PHP_OUT_E" | grep -E "^(PASS|FAIL):")"
  else
    ERR1="$(printf '%s' "$PHP_OUT_E" | grep -m1 -E "Fatal|Parse|Warning|Error" || true)"
    if [ -n "$ERR1" ]; then
      bad "lib/equipment.php не загружается: $ERR1"
    else
      bad "lib/equipment.php не дал ожидаемого вывода (проверьте php -l)"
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
        $st = $pdo->query("SHOW COLUMNS FROM `$t` LIKE 'user_login'");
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
  # 5b. База equipment (v46) и миграция v46.6
  PHP_OUT_EQ="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    try {
      $pdo = db("equipment");
      $pdo->query("SELECT 1");
      echo "PASS: база equipment подключается\n";
      foreach (array("equipment_items","equipment_issues","equipment_notify_log") as $t) {
        $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($t));
        if ($st && $st->fetchColumn()) { echo "PASS: таблица $t есть\n"; }
        else { echo "FAIL: таблицы $t НЕТ\n"; }
      }
      $q = $pdo->quote("inventory_by_employee");
      $st = $pdo->query("SHOW COLUMNS FROM equipment_issues LIKE " . $q);
      if ($st && $st->fetchColumn()) {
        echo "PASS: equipment_issues.inventory_by_employee есть (миграция v46.6 применена)\n";
      } else {
        echo "FAIL: нет столбца inventory_by_employee — примените migrations/equipment_02.sql\n";
      }
    } catch (Throwable $e) {
      echo "FAIL: база equipment: " . $e->getMessage() . "\n";
    }
  ' 2>&1)"
  while IFS= read -r line; do
    case "$line" in
      PASS*) ok "${line#PASS: }" ;;
      FAIL*) bad "${line#FAIL: }" ;;
      *)     [ -n "$line" ] && skip "php: $line" ;;
    esac
  done <<< "$PHP_OUT_EQ"
else
  skip "php CLI не найден — проверка таблиц пропущена"
fi

# ---------- 6. Файлы и права ----------
hr "6. Файлы и права"
if [ -d "$WEBROOT" ]; then ok "веб-каталог существует"; else bad "нет каталога $WEBROOT"; fi
if [ -f "$WEBROOT/config.php" ]; then ok "config.php на месте"; else bad "config.php отсутствует"; fi
if [ -f "$WEBROOT/auth.php" ]; then ok "auth.php на месте (v41)"; else bad "auth.php отсутствует (v41)"; fi
if [ -f "$WEBROOT/cron/vacation_reminders.php" ]; then ok "cron/vacation_reminders.php на месте (v44)"; else bad "нет cron/vacation_reminders.php (v44)"; fi
if [ -f "$WEBROOT/page/testirovanie/quiz_official_questions.php" ]; then ok "банк вопросов (основной) на месте"; else bad "нет page/testirovanie/quiz_official_questions.php"; fi
if [ -f "$WEBROOT/page/testirovanie/quiz_practice_questions.php" ]; then ok "банк вопросов (пробный) на месте"; else bad "нет page/testirovanie/quiz_practice_questions.php"; fi
if [ -f "$WEBROOT/page/equipment/index.php" ]; then ok "page/equipment/index.php на месте (v46)"; else bad "нет page/equipment/index.php (v46)"; fi
if [ -f "$WEBROOT/lib/equipment.php" ]; then ok "lib/equipment.php на месте (v46)"; else bad "нет lib/equipment.php (v46)"; fi
if [ -f "$WEBROOT/cron/equipment_reminders.php" ]; then ok "cron/equipment_reminders.php на месте (v47)"; else bad "нет cron/equipment_reminders.php (v47)"; fi
if [ -f "$WEBROOT/fonts/fontawesome/css/all.min.css" ]; then ok "Font Awesome локально (v46.10)"; else bad "нет fonts/fontawesome/css/all.min.css (v46.10)"; fi
if grep -q 'equipment.css?v=48' "$WEBROOT/page/equipment/index.php" && grep -q 'equipment.js?v=48' "$WEBROOT/page/equipment/index.php"; then ok "cache-bust ?v=48 (v48)"; else bad "нет ?v=48 в page/equipment/index.php (v48)"; fi
if grep -q 'category: C_CAT' "$WEBROOT/js/equipment.js"; then ok "фильтр склада по категориям (v48)"; else bad "нет category: C_CAT в js/equipment.js (v48)"; fi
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
