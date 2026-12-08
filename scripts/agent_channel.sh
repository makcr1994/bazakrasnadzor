#!/bin/bash
# ============================================================
# agent_channel.sh v1.1 — канал «Алиса ↔ сервер» для портала baza1
# Транспорт: REST API Яндекса Диска (cloud-api.yandex.net).
#   v1 ходил через WebDAV, но WebDAV принимает только токены официальных
#   клиентов Диска; REST API работает с обычными OAuth-токенами с правами
#   «Яндекс Диск» (cloud_api:disk).
#
# Принцип работы:
#   1) Алиса кладёт план проверок на Диск: Алиса-канал/задания/текущий-план.txt
#   2) Скрипт (крон каждые 5 минут) скачивает план, выполняет ТОЛЬКО команды
#      из белого списка, собирает отчёт и кладёт его в Алиса-канал/отчёты/,
#      затем удаляет задание.
#   3) Алиса забирает отчёт с Диска.
#
# Безопасность:
#   - Произвольные команды НЕ выполняются: всё вне белого списка
#     (CHECK smoke|system|logs|git|cron, PAGE <путь>) фиксируется в отчёте
#     как «отклонено».
#   - Сервер ходит только НАРУЖУ к Яндексу, входящих портов не открывает.
#   - Каждый выполненный план остаётся в отчётах — полный аудит.
#
# Настройка (один раз):
#   sudo mkdir -p /etc/baza
#   sudo sh -c 'echo ТОКЕН > /etc/baza/yd_token'
#   sudo chmod 600 /etc/baza/yd_token && sudo chown makc:makc /etc/baza/yd_token
#   Крон от makc:
#   */5 * * * * bash /var/www/html/scripts/agent_channel.sh >> /tmp/agent_channel.log 2>&1
# ============================================================

set -u

TOKEN_FILE="${TOKEN_FILE:-/etc/baza/yd_token}"
API="${API:-https://cloud-api.yandex.net}"
FOLDER="${FOLDER:-Алиса-канал}"
TASK_PATH="$FOLDER/задания/текущий-план.txt"
REPORT_DIR="$FOLDER/отчёты"

WEBROOT="${WEBROOT:-/var/www/html}"
URL_BASE="${URL_BASE:-http://127.0.0.1}"
HOST_HEADER="${HOST_HEADER:-portal.krasnadzor.local}"
ERRLOG="${ERRLOG:-/var/log/apache2/mysite-error.log}"
PHP_INI="${PHP_INI:-/etc/php/7.3/apache2/php.ini}"

LOCK="/tmp/agent_channel.lock"

if ! mkdir "$LOCK" 2>/dev/null; then
  exit 0   # предыдущий запуск ещё работает
fi
trap 'rmdir "$LOCK" 2>/dev/null' EXIT

if [ ! -r "$TOKEN_FILE" ]; then
  echo "$(date '+%F %T') нет файла токена $TOKEN_FILE"
  exit 1
fi
TOKEN="$(head -n1 "$TOKEN_FILE" | tr -d '[:space:]')"
AUTH="Authorization: OAuth $TOKEN"

# --- вытащить href из JSON-ответа API (python3, при его отсутствии — sed) ---
href_of() {
  local RESP
  RESP="$(cat)"
  if command -v python3 >/dev/null 2>&1; then
    H="$(printf '%s' "$RESP" | python3 -c '
import json,sys
try:
    d = json.load(sys.stdin)
except Exception:
    sys.exit(2)
h = d.get("href", "")
sys.exit(2) if not h else print(h)
' 2>/dev/null)" && [ -n "$H" ] && { printf '%s' "$H"; return 0; }
  fi
  printf '%s' "$RESP" | sed -n 's/.*"href"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | head -n1
}

api_upload() {  # $1 = локальный файл, $2 = путь на Диске; вывод: HTTP-код загрузки
  local UP HREF C
  UP="$(curl -s --max-time 60 -G -H "$AUTH" \
        "$API/v1/disk/resources/upload" \
        -G --data-urlencode "path=disk:/$2" \
        -G --data-urlencode "overwrite=true")"
  HREF="$(printf '%s' "$UP" | href_of)"
  [ -z "$HREF" ] && { echo 000; return 1; }
  curl -s -o /dev/null -w '%{http_code}' --max-time 120 \
       -X PUT --data-binary "@$1" "$HREF"
}

api_download() {  # $1 = путь на Диске, $2 = локальный файл; вывод: HTTP-код
  local RESP HREF
  RESP="$(curl -s --max-time 60 -H "$AUTH" \
          "$API/v1/disk/resources/download" \
          -G --data-urlencode "path=disk:/$1")"
  HREF="$(printf '%s' "$RESP" | href_of)"
  if [ -z "$HREF" ]; then
    if printf '%s' "$RESP" | grep -q '"error"'; then
      echo "$(date '+%F %T') Диск ответил ошибкой: $(printf '%s' "$RESP" | head -c 200)"
    fi
    return 1
  fi
  curl -s -o "$2" -w '%{http_code}' --max-time 60 -L "$HREF"
}

api_delete() {  # $1 = путь на Диске
  curl -s -o /dev/null -X DELETE -H "$AUTH" \
       "$API/v1/disk/resources" -G --data-urlencode "path=disk:/$1"
}

ensure_dirs() {
  for d in "$FOLDER" "$FOLDER/задания" "$REPORT_DIR"; do
    curl -s -o /dev/null -X PUT -H "$AUTH" \
         "$API/v1/disk/resources" -G --data-urlencode "path=disk:/$d"
  done
}

ensure_dirs

# ---------- получаем план ----------
TMP_PLAN="/tmp/plan_download.$$"
CODE="$(api_download "$TASK_PATH" "$TMP_PLAN")" || CODE="000"
if [ "${CODE:-000}" != "200" ]; then
  rm -f "$TMP_PLAN"
  exit 0   # заданий нет — тихо выходим
fi
PLAN="$(cat "$TMP_PLAN")"
rm -f "$TMP_PLAN"

PLAN_MD5="$(printf '%s' "$PLAN" | md5sum | cut -d' ' -f1)"
LAST_MD5="$(cat /tmp/agent_channel.last 2>/dev/null || echo '')"
if [ "$PLAN_MD5" = "$LAST_MD5" ]; then
  exit 0   # этот план уже выполняли
fi
printf '%s' "$PLAN_MD5" > /tmp/agent_channel.last

# ---------- рабочая папка отчёта ----------
TS="$(date '+%Y%m%d-%H%M%S')"
WORK="/tmp/agent_report_$TS"
mkdir -p "$WORK/pages"
SUM="$WORK/summary.txt"

echo "Отчёт: $TS"  > "$SUM"
echo "План от Алисы:" >> "$SUM"
echo "$PLAN" | sed 's/^/    /' >> "$SUM"
echo "" >> "$SUM"

ok()   { echo "  PASS: $1" >> "$SUM"; }
bad()  { echo "  FAIL: $1" >> "$SUM"; }
note() { echo "  INFO: $1" >> "$SUM"; }

# ---------- модули (белый список) ----------
run_smoke() {
  if [ -f "$WEBROOT/scripts/smoke_test.sh" ]; then
    echo "  --- smoke_test.sh ---" >> "$SUM"
    bash "$WEBROOT/scripts/smoke_test.sh" >> "$SUM" 2>&1 || true
  else
    bad "smoke_test.sh не найден в $WEBROOT/scripts/"
  fi
}

run_system() {
  note "--- система ---"
  note "uname: $(uname -r)"
  note "uptime: $(uptime | sed 's/.*up/up/')"
  note "диск: $(df -h / | awk 'NR==2{print $4" свободно из "$2}')"
  APACHE="$(systemctl is-active apache2 2>/dev/null || echo 'не определено')"
  note "apache2: $APACHE"
  note "php: $(php -v 2>/dev/null | head -n1 || echo 'нет')"
}

run_logs() {
  note "--- error-лог Apache (последние 100 строк) ---"
  if [ -r "$ERRLOG" ]; then
    tail -n 100 "$ERRLOG" 2>/dev/null >> "$SUM" || note "лог пуст"
    [ -s "$ERRLOG" ] || note "лог пуст"
  else
    note "нет права чтения $ERRLOG (запускайте от root или дайте право makc)"
  fi
}

run_git() {
  note "--- репозиторий ---"
  if [ -d /opt/baza1-src/.git ]; then
    ( cd /opt/baza1-src
      echo "  ветка: $(git rev-parse --abbrev-ref HEAD 2>/dev/null)" >> "$SUM"
      echo "  последние коммиты:" >> "$SUM"
      git log --oneline -5 >> "$SUM" 2>/dev/null
      echo "  изменённые файлы:" >> "$SUM"
      git status --porcelain >> "$SUM" 2>/dev/null
    )
  else
    note "репозиторий /opt/baza1-src не найден"
  fi
}

run_cron() {
  note "--- crontab пользователя ---"
  crontab -l 2>/dev/null | grep -v '^#' | grep -v '^$' >> "$SUM" || note "crontab пуст"
}

run_check() {
  case "$1" in
    smoke)  run_smoke ;;
    system) run_system ;;
    logs)   run_logs ;;
    git)    run_git ;;
    cron)   run_cron ;;
    *)      note "отклонено: CHECK $1 (нет в белом списке)" ;;
  esac
}

# ---------- разбор плана ----------
while IFS= read -r line; do
  line="$(printf '%s' "$line" | sed 's/\r$//;s/^[[:space:]]*//;s/[[:space:]]*$//')"
  [ -z "$line" ] && continue
  case "$line" in \#*) continue ;; esac

  CMD="${line%% *}"
  if [ "$CMD" = "$line" ]; then ARG=""; else ARG="${line#* }"; fi

  case "$CMD" in
    CHECK)
      run_check "$ARG"
      ;;
    PAGE)
      if printf '%s' "$ARG" | grep -Eq '^/[A-Za-z0-9/_.-]*$'; then
        slug="$(printf '%s' "$ARG" | tr '/' '_' | sed 's/^_//;s/_$//')"
        [ -z "$slug" ] && slug="index"
        code="$(curl -s -o "$WORK/pages/$slug.html" -w '%{http_code}' \
                --max-time 15 -H "Host: $HOST_HEADER" "$URL_BASE$ARG" 2>/dev/null || echo '000')"
        note "PAGE $ARG -> HTTP $code (HTML в pages/$slug.html)"
      else
        note "отклонено: PAGE $ARG (недопустимый путь)"
      fi
      ;;
    *)
      note "отклонено: $line (команда не из белого списка)"
      ;;
  esac
done <<< "$PLAN"

# ---------- упаковка и отправка отчёта ----------
echo "" >> "$SUM"
echo "PASS/FAIL считайте по меткам выше; страницы — в pages/ внутри архива." >> "$SUM"

( cd "$WORK" && tar czf "/tmp/otchet-$TS.tar.gz" summary.txt pages 2>/dev/null )

C1="$(api_upload "/tmp/otchet-$TS.tar.gz" "$REPORT_DIR/otchet-$TS.tar.gz")"
C2="$(api_upload "$SUM" "$REPORT_DIR/otchet-$TS-summary.txt")"
echo "$(date '+%F %T') план $PLAN_MD5 выполнен, отчёт отправлен ($C1/$C2): otchet-$TS.tar.gz"

rm -rf "$WORK" "/tmp/otchet-$TS.tar.gz"

# ---------- помечаем задание выполненным ----------
api_delete "$TASK_PATH"
exit 0
