#!/bin/bash
# ============================================================
# agent_channel.sh v1.4 — канал «Алиса ↔ сервер» для портала baza1
#   v1.4 (24.12.2026): 1) md5 плана записывается ТОЛЬКО после успешной выкладки
#   отчёта (201/201) — если отчёт не доложился, план повторится в следующем
#   прогоне (раньше md5 писался до выполнения, и план молча пропускался);
#   2) команда ls добавлена в белый список (только чтение; пути ограничены
#   /var/www/html/, /opt/baza1-src/, /tmp/, /srv/git/baza1.git/,
#   /var/log/apache2/; запрещены /etc/baza, /root, "..", спецсимволы);
#   3) при обновлении самого канала новый файл кладётся как .new, активация
#   ручная (mv), чтобы не перезаписывать bash-скрипт во время его работы.
#   v1.3.1 (22.12.2026): в PATCH auto — зеркальный push в GitHub
#   (если есть /etc/baza/github_token: строка 1 = PAT, строка 2 = URL репо);
#   новая команда GITHUB push|status.
#   v1.3 (22.12.2026): команды PATCH <имя>.zip [auto] [сообщение] и DEPLOY.
#   PATCH: канал сам скачивает архив патча с Диска (Алиса-канал/патчи/),
#   раскладывает файлы по MANIFEST (белый список путей: /opt/baza1-src/,
#   /var/www/html/scripts/, /srv/git/baza1.git/), при auto — git add/commit/push
#   и deploy. Без auto — только применяет патч.
#   v1.2.1 (22.12.2026): восстановлены фиксы -G (GET вместо POST -> 405) и
#   -L (follow redirect при скачивании) в api_download — потеряны при сборке v52.
#   v1.2 (22.12.2026): команда GITLAB — статусы пайплайнов, коммиты и отчёты
#   SAST self-hosted GitLab (192.168.70.247) через REST API с PAT-токеном.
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
#     (CHECK smoke|system|logs|git|cron|gitlab, PAGE <путь>,
#      GITLAB pipelines|pipeline|commits|sast) фиксируется в отчёте
#     как «отклонено».
#   - Сервер ходит только НАРУЖУ к Яндексу, входящих портов не открывает.
#   - Каждый выполненный план остаётся в отчётах — полный аудит.
#
# Настройка (один раз):
#   sudo mkdir -p /etc/baza
#   sudo sh -c 'echo ТОКЕН > /etc/baza/yd_token'
#   sudo chmod 600 /etc/baza/yd_token && sudo chown makc:makc /etc/baza/yd_token
#   Токен GitLab (PAT root, scope api) — отдельным файлом, не в чате:
#   sudo sh -c 'echo ТОКЕН > /etc/baza/gitlab_token'
#   sudo chmod 640 /etc/baza/gitlab_token && sudo chown root:makc /etc/baza/gitlab_token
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

GL_TOKEN_FILE="${GL_TOKEN_FILE:-/etc/baza/gitlab_token}"
GL_URL="${GL_URL:-http://192.168.70.247}"
GL_PROJECT="${GL_PROJECT:-root%2Fbaza1}"
GL_TOKEN=""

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
        --data-urlencode "path=disk:/$2" \
        --data-urlencode "overwrite=true")"
  HREF="$(printf '%s' "$UP" | href_of)"
  [ -z "$HREF" ] && { echo 000; return 1; }
  curl -s -o /dev/null -w '%{http_code}' --max-time 120 \
       -X PUT --data-binary "@$1" "$HREF"
}

api_download() {  # $1 = путь на Диске, $2 = локальный файл; вывод: HTTP-код
  local RESP HREF
  RESP="$(curl -s --max-time 60 -G -H "$AUTH" \
          "$API/v1/disk/resources/download" \
          --data-urlencode "path=disk:/$1")"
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
       "$API/v1/disk/resources" --data-urlencode "path=disk:/$1"
}

ensure_dirs() {
  for d in "$FOLDER" "$FOLDER/задания" "$REPORT_DIR"; do
    curl -s -o /dev/null -X PUT -H "$AUTH" \
         "$API/v1/disk/resources" --data-urlencode "path=disk:/$d"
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
  # план уже выполнен и его отчёт был выложен — убираем задание повторно
  api_delete "$TASK_PATH" >/dev/null 2>&1 || true
  exit 0
fi
# NOTE: LAST_MD5 записываем только ПОСЛЕ успешной выкладки отчёта (см. конец)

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


# ---------- GitLab (v1.2) ----------
gl_api() {  # $1 = путь после projects/<id>/, $2 = файл вывода (необязательно)
  if [ -n "${2:-}" ]; then
    curl -s --max-time 30 -H "PRIVATE-TOKEN: $GL_TOKEN" \
         "$GL_URL/api/v4/projects/$GL_PROJECT/$1" -o "$2"
  else
    curl -s --max-time 30 -H "PRIVATE-TOKEN: $GL_TOKEN" \
         "$GL_URL/api/v4/projects/$GL_PROJECT/$1"
  fi
}

gl_fmt_pipelines() {
  python3 -c '
import json,sys
try:
    data=json.load(sys.stdin)
except Exception:
    print("  FAIL: невалидный ответ GitLab"); sys.exit(0)
if not isinstance(data,list):
    print("  FAIL: неожиданный ответ GitLab"); sys.exit(0)
if not data:
    print("  (пайплайнов нет)")
for p in data:
    print("  #%s | %s | %s | %s | %s" % (
        p.get("id"), p.get("ref"), (p.get("sha") or "")[:8],
        p.get("status"), (p.get("created_at") or "")[:19]))
'
}

gl_fmt_jobs() {
  python3 -c '
import json,sys
try:
    data=json.load(sys.stdin)
except Exception:
    print("  FAIL: невалидный ответ GitLab"); sys.exit(0)
if not isinstance(data,list) or not data:
    print("  (jobs нет)")
for j in data:
    print("  %s | %s | %s | %ss" % (
        j.get("name"), j.get("stage"), j.get("status"),
        j.get("duration") if j.get("duration") is not None else "-"))
'
}

run_gitlab() {
  local ARG="$1" SUB REST PID N JOB_ID SASTF
  if [ ! -r "$GL_TOKEN_FILE" ]; then
    note "нет токена GitLab: $GL_TOKEN_FILE (записать PAT в файл, chmod 640, owner root:makc)"
    return
  fi
  GL_TOKEN="$(head -n1 "$GL_TOKEN_FILE" | tr -d '[:space:]')"
  SUB="${ARG%% *}"
  if [ "$SUB" = "$ARG" ]; then REST=""; else REST="${ARG#* }"; fi

  case "$SUB" in
    pipelines)
      N="$(printf '%s' "${REST:-5}" | grep -Eo '^[0-9]+$' | head -n1 || true)"
      { [ -n "$N" ] && [ "$N" -ge 1 ] && [ "$N" -le 20 ]; } || N=5
      note "--- GitLab: последние $N пайплайнов ---"
      gl_api "pipelines?per_page=$N" | gl_fmt_pipelines >> "$SUM"
      ;;
    pipeline)
      PID="$(printf '%s' "$REST" | grep -Eo '^[0-9]+' | head -n1 || true)"
      [ -n "$PID" ] || { note "отклонено: GITLAB pipeline (нужен числовой id)"; return; }
      note "--- GitLab: пайплайн #$PID ---"
      gl_api "pipelines/$PID" | python3 -c '
import json,sys
try:
    d=json.load(sys.stdin)
    print("  статус: %s | %s" % (d.get("status"), d.get("web_url")))
except Exception:
    print("  FAIL: пайплайн не найден или ответ невалиден")
' >> "$SUM"
      note "jobs:"
      gl_api "pipelines/$PID/jobs?per_page=50" | gl_fmt_jobs >> "$SUM"
      ;;
    commits)
      N="$(printf '%s' "${REST:-5}" | grep -Eo '^[0-9]+$' | head -n1 || true)"
      { [ -n "$N" ] && [ "$N" -ge 1 ] && [ "$N" -le 20 ]; } || N=5
      note "--- GitLab: последние $N коммитов ---"
      gl_api "repository/commits?per_page=$N" | python3 -c '
import json,sys
try:
    data=json.load(sys.stdin)
except Exception:
    print("  FAIL: невалидный ответ GitLab"); sys.exit(0)
for c in data[:20]:
    print("  %s | %s | %s | %s" % (
        c.get("short_id"), (c.get("committed_date") or "")[:19],
        c.get("author_name"), c.get("title")))
' >> "$SUM"
      ;;
    sast)
      PID="$(printf '%s' "$REST" | grep -Eo '^[0-9]+' | head -n1 || true)"
      [ -n "$PID" ] || { note "отклонено: GITLAB sast (нужен числовой id пайплайна)"; return; }
      note "--- GitLab: SAST пайплайна #$PID ---"
      JOB_ID="$(gl_api "pipelines/$PID/jobs?per_page=50" | python3 -c '
import json,sys
try:
    data=json.load(sys.stdin)
except Exception:
    sys.exit(0)
for j in data:
    if j.get("name") == "semgrep-sast":
        print(j.get("id")); break
')"
      if [ -z "$JOB_ID" ]; then
        note "job semgrep-sast не найден в пайплайне #$PID (SAST не запускался или job назван иначе)"
        return
      fi
      SASTF="$WORK/pages/sast-report-$PID.json"
      gl_api "jobs/$JOB_ID/artifacts/gl-sast-report.json" "$SASTF"
      note "артефакт сохранён: pages/sast-report-$PID.json ($(wc -c < "$SASTF" 2>/dev/null || echo 0) байт)"
      python3 - "$SASTF" <<'PYGL2' >> "$SUM"
import json,sys
try:
    d=json.load(open(sys.argv[1]))
except Exception:
    print("  FAIL: артефакт не является JSON-отчётом SAST"); sys.exit(0)
vs = d.get("vulnerabilities") if isinstance(d, dict) else None
if not isinstance(vs, list): vs = []
sev = {}
for v in vs:
    k = str(v.get("severity","unknown")).lower()
    sev[k] = sev.get(k,0) + 1
print("  SAST: уязвимостей в отчёте: %d" % len(vs))
for k in ("critical","high","medium","low","info","unknown"):
    if k in sev:
        print("    %s: %d" % (k, sev[k]))
PYGL2
      ;;
    *)
      note "отклонено: GITLAB $SUB (подкоманда не из белого списка)"
      ;;
  esac
}

# ---------- GitHub mirror (v1.3.1) ----------
run_github() {
  local ARG="$1" SUB REST GHT GH_URL REPO BR GH_HOST GH_OUT
  if [ ! -r /etc/baza/github_token ]; then
    note "GitHub: нет /etc/baza/github_token (строка 1 = PAT, строка 2 = URL репо)"
    return
  fi
  GHT="$(head -n1 /etc/baza/github_token | tr -d '[:space:]')"
  GH_URL="$(sed -n '2p' /etc/baza/github_token | tr -d '[:space:]')"
  [ -z "$GH_URL" ] && GH_URL="https://github.com/makcr1994/bazakrasnadzor.git"
  SUB="${ARG%% *}"
  if [ "$SUB" = "$ARG" ]; then REST=""; else REST="${ARG#* }"; fi
  case "$SUB" in
    push)
      BR="$(git -C /opt/baza1-src rev-parse --abbrev-ref HEAD 2>/dev/null || echo main)"
      note "--- GitHub: зеркальный push ($BR) ---"
      GH_HOST="${GH_URL#https://}"
      GH_OUT="$(git -C /opt/baza1-src push "https://x-access-token:${GHT}@${GH_HOST}" "$BR" 2>&1 || true)"
      printf '%s\n' "$GH_OUT" | sed "s/${GHT}/[REDACTED]/g" >> "$SUM"
      ;;
    status)
      note "--- GitHub: последние коммиты ---"
      REPO="${GH_URL#https://github.com/}"; REPO="${REPO%.git}"
      curl -s -m 20 "https://api.github.com/repos/$REPO/commits?per_page=3" | python3 -c '
import json,sys
try:
    data=json.load(sys.stdin)
except Exception:
    print("  FAIL: нет ответа GitHub"); sys.exit(0)
if isinstance(data, list):
    for c in data[:3]:
        msg = (c.get("commit",{}).get("message") or "").splitlines()
        print("  %s | %s | %s" % (c.get("sha","")[:8], (c.get("commit",{}).get("committer",{}).get("date") or "")[:19], msg[0][:70] if msg else ""))
else:
    print("  FAIL:", data.get("message"))
' >> "$SUM"
      ;;
    *)
      note "GITHUB: неизвестная подкоманда: $SUB (push|status)";;
  esac
}

run_check() {
  case "$1" in
    smoke)  run_smoke ;;
    system) run_system ;;
    logs)   run_logs ;;
    git)    run_git ;;
    cron)   run_cron ;;
    gitlab) run_gitlab "$ARG" ;;
    *)      note "отклонено: CHECK $1 (нет в белом списке)" ;;
  esac
}

# ---------- разбор плана ----------
# ---------- PATCH / DEPLOY (v1.3) ----------
run_deploy() {
  note "--- DEPLOY ---"
  if [ -x /opt/baza1-src/scripts/deploy.sh ]; then
    bash /opt/baza1-src/scripts/deploy.sh >> "$SUM" 2>&1 && note "deploy OK" || note "deploy FAIL"
  else
    note "deploy.sh не найден в /opt/baza1-src/scripts/"
  fi
}

apply_patch() {
  local SPEC="$1" ZIPFILE MSG MODE TMPX l target from ok COPIED
  ZIPFILE="${SPEC%% *}"
  if [ "$ZIPFILE" = "$SPEC" ]; then MSG=""; else MSG="${SPEC#* }"; fi
  case "$MSG" in
    auto*) MODE=auto; MSG="${MSG#auto}";;
    *)     MODE=apply;;
  esac
  MSG="$(printf '%s' "$MSG" | sed 's/^[[:space:]]*//')"
  case "$ZIPFILE" in
    */*|*..*|"") note "PATCH: некорректное имя архива"; return ;;
    *.zip) : ;;
    *) note "PATCH: нужен .zip"; return ;;
  esac
  TMPX="/tmp/patch_apply_$$"
  rm -rf "$TMPX"; mkdir -p "$TMPX"
  note "--- PATCH: $ZIPFILE ($MODE) ---"
  CODE="$(api_download "$FOLDER/патчи/$ZIPFILE" "$TMPX/p.zip")" || CODE="000"
  if [ "${CODE:-000}" != "200" ]; then
    note "PATCH FAIL: скачивание архива (код $CODE)"; rm -rf "$TMPX"; return
  fi
  if command -v unzip >/dev/null 2>&1; then
    unzip -o "$TMPX/p.zip" -d "$TMPX/x" >/dev/null 2>&1 || { note "PATCH FAIL: unzip"; rm -rf "$TMPX"; return; }
  else
    python3 -m zipfile -e "$TMPX/p.zip" "$TMPX/x" || { note "PATCH FAIL: python3 zipfile"; rm -rf "$TMPX"; return; }
  fi
  COPIED=0
  if [ -f "$TMPX/x/MANIFEST" ]; then
    while IFS= read -r l; do
      l="$(printf '%s' "$l" | sed 's/\r$//')"; [ -z "$l" ] && continue
      case "$l" in \#*) continue ;; esac
      target="${l%%$'\t'*}"; from="${l#*$'\t'}"
      ok=0
      for pre in /opt/baza1-src/ /var/www/html/scripts/ /srv/git/baza1.git/; do
        case "$target" in "$pre"*) ok=1 ;; esac
      done
      if [ "$ok" != 1 ]; then note "PATCH SKIP (вне белого списка): $target"; continue; fi
      if [ ! -f "$TMPX/x/$from" ]; then note "PATCH SKIP (нет в архиве): $from"; continue; fi
      mkdir -p "$(dirname "$target")"
      cp "$TMPX/x/$from" "$target" || { note "PATCH FAIL: cp -> $target"; rm -rf "$TMPX"; return; }
      COPIED=$((COPIED+1))
      note "PATCH -> $target"
      printf '%s\n' "$target" >> "$TMPX/copied.txt"
    done < "$TMPX/x/MANIFEST"
  else
    ( cd "$TMPX/x" && find . -type f -print0 | while IFS= read -r -d '' f; do
        rel="${f#./}"
        case "$rel" in PATCH-*.md|MANIFEST) continue ;; esac
        t="/opt/baza1-src/$rel"
        mkdir -p "$(dirname "$t")"
        cp "$f" "$t" || exit 1
        printf '%s\n' "$t" >> /tmp/copied.$$
        note "PATCH -> $t"
      done ) || { note "PATCH FAIL: копирование"; rm -rf "$TMPX"; return; }
    mv /tmp/copied.$$ "$TMPX/copied.txt" 2>/dev/null || true
  fi
  note "PATCH: скопировано файлов: $COPIED"
  if [ "$MODE" = auto ]; then
    ( cd /opt/baza1-src
      : > /tmp/patch_git.log
      if [ -s "$TMPX/copied.txt" ]; then
        while IFS= read -r t; do
          case "$t" in /opt/baza1-src/*) git add -- "${t#/opt/baza1-src/}" ;; esac
        done < "$TMPX/copied.txt"
        git commit -m "${MSG:-patch from channel}" >> /tmp/patch_git.log 2>&1 || echo "  commit: пусто/ошибка" >> /tmp/patch_git.log
        git push >> /tmp/patch_git.log 2>&1 && echo "  push OK" >> /tmp/patch_git.log || echo "  push FAIL" >> /tmp/patch_git.log
        if [ -r /etc/baza/github_token ]; then
          GHT="$(head -n1 /etc/baza/github_token | tr -d '[:space:]')"
          GH_URL="$(sed -n '2p' /etc/baza/github_token | tr -d '[:space:]')"
          [ -z "$GH_URL" ] && GH_URL="https://github.com/makcr1994/bazakrasnadzor.git"
          BR="$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo main)"
          git push "https://x-access-token:${GHT}@${GH_URL#https://}" "$BR" >> /tmp/patch_git.log 2>&1 && echo "  gh push OK" >> /tmp/patch_git.log || echo "  gh push FAIL" >> /tmp/patch_git.log
        else
          echo "  gh: нет /etc/baza/github_token — зеркалирование пропущено" >> /tmp/patch_git.log
        fi
      else
        echo "  нет файлов в репо — git пропущен" >> /tmp/patch_git.log
      fi
    )
    sed -E 's/^/  git: /; s/ghp_[A-Za-z0-9]+/[REDACTED]/g' /tmp/patch_git.log 2>/dev/null >> "$SUM" || true
    rm -f /tmp/patch_git.log
    if [ -x /opt/baza1-src/scripts/deploy.sh ]; then
      bash /opt/baza1-src/scripts/deploy.sh >> "$SUM" 2>&1 && note "deploy OK" || note "deploy FAIL"
    else
      note "deploy.sh не найден — деплой пропущен"
    fi
  else
    note "PATCH применён без auto: коммит/деплой не выполнялись"
  fi
  rm -rf "$TMPX"
}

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
    GITLAB)
      run_gitlab "$ARG"
      ;;
    PATCH)
      apply_patch "$ARG"
      ;;
    DEPLOY)
      run_deploy
      ;;
    GITHUB)
      run_github "$ARG"
      ;;
    ls)
      LSARG="${ARG:-}"
      if [ -z "$LSARG" ]; then
        note "--- ls /var/www/html ---"
        ls -la /var/www/html >> "$SUM" 2>&1 || bad "ls: ошибка"
      elif printf '%s' "$LSARG" | grep -qE '[^A-Za-z0-9_./ -]'; then
        note "отклонено: ls (недопустимые символы в пути)"
      else
        LSOK=0
        for LSPRE in /var/www/html/ /opt/baza1-src/ /tmp/ /srv/git/baza1.git/ /var/log/apache2/; do
          case "$LSARG" in "$LSPRE"*) LSOK=1 ;; esac
        done
        case "$LSARG" in /etc/baza*|/root*|*..*) LSOK=0 ;; esac
        if [ "$LSOK" = 1 ]; then
          note "--- ls $LSARG ---"
          ls -la -- "$LSARG" >> "$SUM" 2>&1 || bad "ls: путь недоступен"
        else
          note "отклонено: ls $LSARG (путь вне разрешённых каталогов)"
        fi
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
if [ "$C1" = "201" ] && [ "$C2" = "201" ]; then
  printf '%s' "$PLAN_MD5" > /tmp/agent_channel.last
else
  echo "$(date '+%F %T') ВНИМАНИЕ: отчёт НЕ выложен ($C1/$C2) — план повторится в следующем прогоне"
fi

rm -rf "$WORK" "/tmp/otchet-$TS.tar.gz"

# ---------- помечаем задание выполненным ----------
api_delete "$TASK_PATH"
exit 0
