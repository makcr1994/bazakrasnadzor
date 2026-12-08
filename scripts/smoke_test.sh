#!/bin/bash
# ============================================================
# smoke_test.sh v1 — быстрая проверка здоровья портала baza1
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

# ---------- 2. Базы данных ----------
hr "2. Базы данных"
export WEBROOT
if command -v php >/dev/null 2>&1; then
  PHP_ARGS=(-r)
  [ -f "$PHP_INI" ] && PHP_ARGS=(-c "$PHP_INI" -r)
  PHP_OUT="$(php "${PHP_ARGS[@]}" '
    $root = getenv("WEBROOT") ?: "/var/www/html";
    require $root . "/config.php";
    $bases = array("test","sotrudniki","admin_notification","excel_app","transport_requests");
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

# ---------- 3. Крон ----------
hr "3. Крон (v44: напоминания об отпуске)"
if command -v crontab >/dev/null 2>&1; then
  if crontab -l 2>/dev/null | grep -q "vacation_reminders.php"; then
    ok "задача vacation_reminders.php есть в crontab"
  else
    bad "задачи vacation_reminders.php НЕТ в crontab текущего пользователя"
  fi
else
  skip "crontab недоступен"
fi

# ---------- 4. Файлы и права ----------
hr "4. Файлы и права"
if [ -d "$WEBROOT" ]; then ok "веб-каталог существует"; else bad "нет каталога $WEBROOT"; fi
if [ -f "$WEBROOT/config.php" ]; then ok "config.php на месте"; else bad "config.php отсутствует"; fi
if [ -f "$WEBROOT/auth.php" ]; then ok "auth.php на месте (v41)"; else bad "auth.php отсутствует (v41)"; fi
if [ -f "$WEBROOT/cron/vacation_reminders.php" ]; then ok "cron/vacation_reminders.php на месте (v44)"; else bad "нет cron/vacation_reminders.php (v44)"; fi
if [ -f /var/www/doc-ack/admin_panel/check_users.php ]; then ok "doc-ack/admin_panel/check_users.php на месте"; else bad "нет /var/www/doc-ack/admin_panel/check_users.php (обязателен вне html)"; fi
OWNER="$(stat -c '%U:%G' "$WEBROOT" 2>/dev/null || echo '?')"
if [ "$OWNER" = "makc:makc" ]; then ok "владелец $WEBROOT = makc:makc"; else bad "владелец $WEBROOT = $OWNER (ожидался makc:makc)"; fi

# ---------- 5. Свежие ошибки Apache ----------
hr "5. Свежие ошибки Apache (последние 10 строк)"
if [ -r "$ERRLOG" ]; then
  LINES="$(tail -n 10 "$ERRLOG" 2>/dev/null || true)"
  if [ -n "$LINES" ]; then
    echo "$LINES"
    skip "выше лог — разбор передаём Алисе"
  else
    ok "error-лог пуст"
  fi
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
