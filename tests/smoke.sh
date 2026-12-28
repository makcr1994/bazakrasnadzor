#!/usr/bin/env bash
# Смоук-тест модуля «Анонимные опросы» (конвенция ci_smoke v68: file-SQLite + php -S).
# Прогон на GitLab CI или сервере: требует php c pdo_sqlite, zip, SimpleXML.
# Запускается из корня модуля: bash tests/smoke.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

command -v php >/dev/null 2>&1 || { echo "FAIL: php not found"; exit 1; }
php -v | head -1

echo "--- lint ---"
for f in src/bootstrap.php src/lib_xlsx.php src/views.php polls.php admin_polls.php tests/seed.php; do
  php -l "$f" >/dev/null || { echo "FAIL: php -l $f"; exit 1; }
done
ok() { echo "ok: $1"; }
fail() { echo "FAIL: $1"; exit 1; }

echo "--- sqlite schema ---"
rm -rf tests/var && mkdir -p tests/var
sqlite3 tests/var/polls.sqlite < tests/sqlite_schema.sql
ok "schema applies to sqlite"

echo "--- seed ---"
cp tests/config_smoke.php src/config_polls.php
php tests/seed.php >/dev/null

PORT1=8099 PORT2=8100
POLLS_SMOKE_USER=petrov.s php -S 127.0.0.1:$PORT1 -t . -d display_errors=1 -d error_reporting=E_ALL >/dev/null 2>&1 &
SRV1=$!
POLLS_SMOKE_USER=admin php -S 127.0.0.1:$PORT2 -t . -d display_errors=1 -d error_reporting=E_ALL >/dev/null 2>&1 &
SRV2=$!
trap 'kill $SRV1 $SRV2 2>/dev/null || true' EXIT
sleep 1

B1="http://127.0.0.1:$PORT1"
B2="http://127.0.0.1:$PORT2"
J="$PWD/tests/var/cookies.txt"
JA="$PWD/tests/var/cookies_admin.txt"

echo "--- 1. list (petrov.s) ---"
R=$(curl -s -c "$J" -b "$J" "$B1/polls.php")
echo "$R" | grep -q 'Анонимные опросы' || fail 'нет вкладки/заголовка'
echo "$R" | grep -q 'Устраивает ли график дежурств' || fail 'нет опроса из seed'
echo "$R" | grep -q 'Скрытый опрос' && fail 'скрытый опрос виден обычному пользователю в списке'
ok "list"

echo "--- 2. poll page + csrf ---"
R=$(curl -s -c "$J" -b "$J" "$B1/polls.php?page=poll&id=1")
TOK=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOK" ] || fail 'нет csrf-токена'
echo "$R" | grep -q 'Проголосовать' || fail 'нет формы голосования'
echo "$R" | grep -q 'Результаты появятся' || fail 'результаты before_vote не скрыты'
ok "poll page"

echo "--- 3. csrf: голос без токена отклоняется ---"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$J" --data-urlencode "action=vote" --data-urlencode "option_id=1" "$B1/polls.php?page=poll&id=1")
[ "$CODE" = "403" ] || fail "csrf: ожидался 403, получено $CODE"
ok "csrf enforced"

echo "--- 4. голосование ---"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J" -c "$J" \
  --data-urlencode "csrf=$TOK" --data-urlencode "action=vote" --data-urlencode "option_id=1" "$B1/polls.php?page=poll&id=1")
case "$LOC" in *err=*) fail "vote failed: $LOC";; esac
case "$LOC" in *voted=1*) ok "vote accepted -> $LOC";; *) fail "vote redirect: $LOC";; esac

echo "--- 5. повторное голосование отклоняется ---"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J" \
  --data-urlencode "csrf=$TOK" --data-urlencode "action=vote" --data-urlencode "option_id=2" "$B1/polls.php?page=poll&id=1")
[ -n "$LOC" ] || fail 'повторный голос: нет редиректа'
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=1")
echo "$R" | grep -q 'уже голосовали' || fail 'нет сообщения о повторном голосовании (flash err=already)'
ok "repeat vote rejected"

echo "--- 6. результаты после голосования ---"
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=1")
echo "$R" | grep -q 'Результаты' || fail 'нет блока результатов'
echo "$R" | grep -q 'лидирует' || fail 'не подсвечен лидер'
echo "$R" | grep -q 'pdonut' || fail 'нет донат-диаграммы'
ok "results + donut"

echo "--- 7. шаблон xlsx ---"
curl -s -b "$J" "$B1/polls.php?page=template" -o tests/var/tpl.xlsx
[ "$(head -c 2 tests/var/tpl.xlsx)" = "PK" ] || fail 'шаблон не xlsx (PK-магия)'
sqlite3 -readonly tests/var/polls.sqlite "SELECT COUNT(*) FROM polls" >/dev/null
ok "template xlsx"

echo "--- 8. импорт CSV в 3 шага (админ: импорт только для админов) ---"
R=$(curl -s -c "$JA" -b "$JA" "$B2/polls.php?page=import")
TOKA=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOKA" ] || fail 'нет csrf на странице импорта'
R=$(curl -s -b "$JA" -F "csrf=$TOKA" -F "action=import_preview" -F "file=@tests/fixtures/import.csv" "$B2/polls.php?page=import")
echo "$R" | grep -q 'Распознано опросов: 3' || fail 'предпросмотр: ожидалось 3 блока'
echo "$R" | grep -q 'вопрос без вариантов' && echo "$R" | grep -q 'нет ни одного варианта' || fail 'битый блок не помечен ошибкой'
R=$(curl -s -b "$JA" -F "csrf=$TOKA" -F "action=import_commit" "$B2/polls.php?page=import")
echo "$R" | grep -q 'Импортировано опросов: 2' || fail 'импортировано не 2 опроса'
R=$(curl -s -b "$J" "$B1/polls.php")
echo "$R" | grep -q 'Тестовый импорт: график работы дежурных' || fail 'импортированный опрос не в списке'
ok "import"

echo "--- 9. повторный импорт не создаёт дублей ---"
R=$(curl -s -b "$JA" -F "csrf=$TOKA" -F "action=import_preview" -F "file=@tests/fixtures/import.csv" "$B2/polls.php?page=import")
echo "$R" | grep -q 'уже есть (дубль)' || fail 'нет детекции дубля при повторном импорте'
ok "dedup"

echo "--- 10. создание опроса недоступно обычному, доступно админу ---"
R=$(curl -s -o /dev/null -w '%{http_code}' -b "$J" "$B1/polls.php?page=create")
[ "$R" = "403" ] || fail "create for non-admin: ожидался 403, получено $R"
R=$(curl -s -c "$JA" -b "$JA" "$B2/polls.php?page=create")
TOKA=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOKA" ] || fail 'нет csrf на форме создания'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" \
  --data-urlencode "csrf=$TOKA" --data-urlencode "action=create" \
  --data-urlencode "title=Опрос из смоука" \
  --data-urlencode "poll_type=multi" --data-urlencode "max_choices=2" \
  --data-urlencode "options[]=Вариант один" --data-urlencode "options[]=Вариант два" --data-urlencode "options[]=Вариант три" \
  --data-urlencode "deadline=" \
  "$B2/polls.php?page=create")
case "$LOC" in *page=poll\&id=*) ok "create ok -> $LOC";; *) fail "create redirect: $LOC";; esac
R=$(curl -s -b "$JA" "$B2/polls.php")
echo "$R" | grep -q 'Опрос из смоука' || fail 'созданный опрос не в списке'
ok "create as admin"

echo "--- 11. админка: закрыть опрос ---"
R=$(curl -s -c "$JA" -b "$JA" "$B2/admin_polls.php")
echo "$R" | grep -q 'Все опросы (админка)' || fail 'нет админки'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" --data-urlencode "csrf=$TOKA" \
  --data-urlencode "action=close" --data-urlencode "id=1" "$B2/admin_polls.php")
N=$(sqlite3 tests/var/polls.sqlite "SELECT closed FROM polls WHERE id=1")
[ "$N" = "1" ] || fail "close не применился (closed=$N)"
ok "admin close"


echo "--- 12. JS: кнопка «Проголосовать» учитывает radio (single-опрос) ---"
R=$(curl -s -b "$J" "$B1/polls.php?page=js")
echo "$R" | grep -q "input\\[type=checkbox\\], input\\[type=radio\\]" || fail 'JS не считает radio — кнопка остаётся disabled'
ok "js radio fix"

echo "--- 13. результаты «только создателю» + завершить досрочно + удалить со страницы опроса ---"
R=$(curl -s -c "$JA" -b "$JA" "$B2/polls.php?page=create")
TOK2=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOK2" ] || fail 'нет csrf на форме создания (шаг 13)'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" \
  --data-urlencode "csrf=$TOK2" --data-urlencode "action=create" \
  --data-urlencode "title=Результаты только создателю" \
  --data-urlencode "poll_type=single" \
  --data-urlencode "options[]=Да" --data-urlencode "options[]=Нет" \
  --data-urlencode "show_results=creator" \
  --data-urlencode "deadline=" \
  "$B2/polls.php?page=create")
PID=$(echo "$LOC" | sed -n 's/.*id=\([0-9]*\)$/\1/p')
[ -n "$PID" ] || fail "не найден id нового опроса: $LOC"
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=$PID")
echo "$R" | grep -q 'только создателю' || fail 'не-создателю не показан статус «только создателю»'
echo "$R" | grep -q 'Результаты появятся' && fail 'не-создатель видит результаты (не должен)'
R=$(curl -s -b "$JA" "$B2/polls.php?page=poll&id=$PID")
echo "$R" | grep -q 'Результаты' || fail 'создатель не видит результаты'
echo "$R" | grep -q 'Завершить досрочно' || fail 'нет кнопки «Завершить досрочно»'
TOK3=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" --data-urlencode "csrf=$TOK3" \
  --data-urlencode "action=close" --data-urlencode "poll_id=$PID" "$B2/polls.php?page=poll&id=$PID")
N=$(sqlite3 tests/var/polls.sqlite "SELECT closed FROM polls WHERE id=$PID")
[ "$N" = "1" ] || fail "close не применился (closed=$N)"
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=$PID")
echo "$R" | grep -q 'ph3">Результаты' && fail 'после close результаты видны не-создателю'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" --data-urlencode "csrf=$TOK3" \
  --data-urlencode "action=delete" --data-urlencode "poll_id=$PID" "$B2/polls.php?page=poll&id=$PID")
N=$(sqlite3 tests/var/polls.sqlite "SELECT COUNT(*) FROM polls WHERE id=$PID")
[ "$N" = "0" ] || fail "delete не сработал (строк=$N)"
ok "creator close/delete"

echo ""
echo "SMOKE OK"
