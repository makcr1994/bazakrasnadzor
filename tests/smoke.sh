#!/usr/bin/env bash
# Смоук-тест модуля «Анонимные опросы» (v79: опрос = несколько вопросов + колокольчик).
# Прогон на GitLab CI или сервере: требует php c pdo_sqlite, zip, SimpleXML.
# Запускается из корня модуля: bash tests/smoke.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

command -v php >/dev/null 2>&1 || { echo "FAIL: php not found"; exit 1; }
php -v | head -1

echo "--- lint ---"
for f in src/bootstrap.php src/lib_xlsx.php src/views.php polls.php admin_polls.php src/poll-bell.php tests/seed.php; do
  php -l "$f" >/dev/null || { echo "FAIL: php -l $f"; exit 1; }
done
ok() { echo "ok: $1"; }
fail() { echo "FAIL: $1"; exit 1; }

echo "--- sqlite schema ---"
[ -f tests/sqlite_schema.sql ] || cp tests/polls-sqlite_schema.sql tests/sqlite_schema.sql
rm -rf tests/var && mkdir -p tests/var
sqlite3 tests/var/polls.sqlite < tests/sqlite_schema.sql
ok "schema applies to sqlite"

echo "--- seed ---"
cp tests/config_smoke.php src/config_polls.php
php tests/seed.php >/dev/null

# Заглушки для смоука: header.php (v79) тянет auth.php/config.php с сайта.
if [ ! -f auth.php ]; then cat > auth.php <<'PHP'
<?php
$smokeUser = getenv('POLLS_SMOKE_USER') ?: 'smoke';
$currentUser = ['full_name' => $smokeUser];
$GLOBALS['currentLogin'] = $smokeUser;
if (!function_exists('is_admin')) {
    function is_admin(): bool {
        $u = (string)($GLOBALS['currentLogin'] ?? '');
        return $u !== '' && $u === 'admin';
    }
}
PHP
fi
if [ ! -f config.php ]; then echo '<?php // smoke stub' > config.php; fi
if [ ! -f footer.php ]; then printf '</div></body></html>\n' > footer.php; fi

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
echo "$R" | grep -q 'Устройство дежурств и обучения' || fail 'нет опроса из seed'
echo "$R" | grep -q 'Скрытый опрос' && fail 'скрытый опрос виден обычному пользователю в списке'
ok "list"

echo "--- 1b. колокольчик до голосования ---"
R=$(curl -s -c "$J" -b "$J" "$B1/polls.php")
echo "$R" | grep -q '<span class="poll-bell-badge">' || fail 'нет колокольчика в шапке'
grep -q 'pollBell' header.php || fail 'нет колокольчика в header.php'
ok "bell before vote"

echo "--- 2. poll page + csrf ---"
R=$(curl -s -c "$J" -b "$J" "$B1/polls.php?page=poll&id=1")
TOK=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOK" ] || fail 'нет csrf-токена'
echo "$R" | grep -q 'Проголосовать' || fail 'нет формы голосования'
echo "$R" | grep -q 'Результаты появятся' || fail 'результаты before_vote не скрыты'
Q1=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_questions WHERE poll_id=1 ORDER BY sort_order LIMIT 1")
Q2=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_questions WHERE poll_id=1 ORDER BY sort_order LIMIT 1,1")
[ -n "$Q1" ] && [ -n "$Q2" ] || fail "нет вопросов в sqlite (Q1=$Q1 Q2=$Q2)"
ok "poll page (q1=$Q1 q2=$Q2)"

echo "--- 3. csrf: голос без токена отклоняется ---"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$J" --data-urlencode "action=vote" --data-urlencode "vote[$Q1]=1" "$B1/polls.php?page=poll&id=1")
[ "$CODE" = "403" ] || fail "csrf: ожидался 403, получено $CODE"
ok "csrf enforced"

echo "--- 4. голосование по обоим вопросам ---"
O11=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_options WHERE question_id=$Q1 ORDER BY id LIMIT 1")
O21=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_options WHERE question_id=$Q2 ORDER BY id LIMIT 1")
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J" -c "$J" \
  --data-urlencode "csrf=$TOK" --data-urlencode "action=vote" --data-urlencode "poll_id=1" \
  --data-urlencode "vote[$Q1]=$O11" --data-urlencode "vote[$Q2][]=$O21" \
  "$B1/polls.php?page=poll&id=1")
case "$LOC" in *voted=1*) ok "vote accepted -> $LOC";; *) fail "vote redirect: $LOC";; esac

echo "--- 5. повторное голосование отклоняется ---"
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$J" \
  --data-urlencode "csrf=$TOK" --data-urlencode "action=vote" --data-urlencode "vote[$Q1]=$O11" \
  "$B1/polls.php?page=poll&id=1")
[ -n "$LOC" ] || fail 'повторный голос: нет редиректа'
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=1")
echo "$R" | grep -q 'уже голосовали' || fail 'нет сообщения о повторном голосовании (flash err=already)'
ok "repeat vote rejected"

echo "--- 5b. колокольчик после голосования ---"
R=$(curl -s -c "$J" -b "$J" "$B1/polls.php")
echo "$R" | grep -q '<span class="poll-bell-badge">' && fail 'колокольчик остался после голосования'
ok "bell after vote cleared"

echo "--- 6. результаты per-question ---"
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=1")
echo "$R" | grep -q 'Результаты' || fail 'нет блока результатов'
echo "$R" | grep -q 'лидирует' || fail 'не подсвечен лидер'
echo "$R" | grep -q '· 100%' || echo "$R" | grep -q 'pbar' || fail 'нет полос по вопросам'
echo "$R" | grep -q 'Участников: 5' || echo "$R" | grep -q 'участвуют: 5' || fail 'нет числа участников'
ok "results per-question"

echo "--- 7. шаблон xlsx ---"
curl -s -b "$J" "$B1/polls.php?page=template" -o tests/var/tpl.xlsx
[ "$(head -c 2 tests/var/tpl.xlsx)" = "PK" ] || fail 'шаблон не xlsx (PK-магия)'
ok "template xlsx"

echo "--- 8. импорт CSV в 3 шага (админ: импорт только для админов) ---"
R=$(curl -s -c "$JA" -b "$JA" "$B2/polls.php?page=import")
TOKA=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOKA" ] || fail 'нет csrf на странице импорта'
R=$(curl -s -b "$JA" -F "csrf=$TOKA" -F "action=import_preview" -F "file=@tests/fixtures/import.csv" "$B2/polls.php?page=import")
echo "$R" | grep -q 'Распознано вопросов: 3' || fail 'предпросмотр: ожидалось 3 блока'
echo "$R" | grep -q 'вопрос без вариантов' && echo "$R" | grep -q 'нет ни одного варианта' || fail 'битый блок не помечен ошибкой'
R=$(curl -s -b "$JA" -F "csrf=$TOKA" -F "action=import_commit" -F "poll_title=Опрос из импорта" "$B2/polls.php?page=import")
echo "$R" | grep -q 'Импортировано вопросов: 2' || fail 'импортировано не 2 вопроса'
R=$(curl -s -b "$J" "$B1/polls.php")
echo "$R" | grep -q 'Опрос из импорта' || fail 'импортированный опрос не в списке'
ok "import"

echo "--- 9. повторный импорт не создаёт дублей ---"
R=$(curl -s -b "$JA" -F "csrf=$TOKA" -F "action=import_preview" -F "file=@tests/fixtures/import.csv" "$B2/polls.php?page=import")
echo "$R" | grep -q 'уже есть (дубль)' || fail 'нет детекции дубля при повторном импорте'
ok "dedup"

echo "--- 10. создание опроса из нескольких вопросов + «Другое» ---"
R=$(curl -s -o /dev/null -w '%{http_code}' -b "$J" "$B1/polls.php?page=create")
[ "$R" = "403" ] || fail "create for non-admin: ожидался 403, получено $R"
R=$(curl -s -c "$JA" -b "$JA" "$B2/polls.php?page=create")
TOKC=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOKC" ] || fail 'нет csrf на форме создания'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" \
  --data-urlencode "csrf=$TOKC" --data-urlencode "action=create" \
  --data-urlencode "title=Опрос из смоука" \
  --data-urlencode "q[0][title]=Какая погода?" --data-urlencode "q[0][type]=single" \
  --data-urlencode "q[0][opts][]=Ясно" --data-urlencode "q[0][opts][]=Пасмурно" \
  --data-urlencode "q[1][title]=Чего не хватает?" --data-urlencode "q[1][type]=multi" \
  --data-urlencode "q[1][maxc]=2" --data-urlencode "q[1][allow_other]=1" \
  --data-urlencode "q[1][opts][]=Кофе" --data-urlencode "q[1][opts][]=Отдых" \
  --data-urlencode "deadline=" \
  "$B2/polls.php?page=create")
PID=$(echo "$LOC" | sed -n 's/.*id=\([0-9]*\)$/\1/p')
[ -n "$PID" ] || fail "не найден id нового опроса: $LOC"
CQ1=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_questions WHERE poll_id=$PID ORDER BY sort_order LIMIT 1")
CQ2=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_questions WHERE poll_id=$PID ORDER BY sort_order LIMIT 1,1")
[ -n "$CQ1" ] && [ -n "$CQ2" ] || fail "вопросы не создались (CQ1=$CQ1 CQ2=$CQ2)"
R=$(curl -s -b "$JA" "$B2/polls.php?page=poll&id=$PID")
TOK=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
CO1=$(sqlite3 tests/var/polls.sqlite "SELECT id FROM poll_options WHERE question_id=$CQ1 ORDER BY id LIMIT 1")
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" \
  --data-urlencode "csrf=$TOK" --data-urlencode "action=vote" --data-urlencode "poll_id=$PID" \
  --data-urlencode "vote[$CQ1]=$CO1" \
  --data-urlencode "vote[$CQ2][]=other" --data-urlencode "other[$CQ2]=Мой вариант" \
  "$B2/polls.php?page=poll&id=$PID")
case "$LOC" in *voted=1*) : ;; *) fail "vote with other redirect: $LOC";; esac
R=$(curl -s -b "$JA" "$B2/polls.php?page=poll&id=$PID")
echo "$R" | grep -q 'Мой вариант' || fail 'вариант «Другое» не появился в результатах'
ok "create multi-question + other"

echo "--- 11. админка: закрыть опрос ---"
R=$(curl -s -c "$JA" -b "$JA" "$B2/admin_polls.php")
echo "$R" | grep -q 'Все опросы (админка)' || fail 'нет админки'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" --data-urlencode "csrf=$TOKC" \
  --data-urlencode "action=close" --data-urlencode "id=1" "$B2/admin_polls.php")
N=$(sqlite3 tests/var/polls.sqlite "SELECT closed FROM polls WHERE id=1")
[ "$N" = "1" ] || fail "close не применился (closed=$N)"
ok "admin close"

echo "--- 12. JS: подсчёт radio и per-question лимиты ---"
grep -q 'allAnswered' assets/polls.js || fail 'JS не требует ответа на все вопросы'
grep -q 'bindPerQuestionLimits' assets/polls.js || fail 'нет per-question лимитов в JS'
ok "js checks"

echo "--- 13. результаты «только создателю» + завершить досрочно + удалить со страницы опроса ---"
R=$(curl -s -c "$JA" -b "$JA" "$B2/polls.php?page=create")
TOK2=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
[ -n "$TOK2" ] || fail 'нет csrf на форме создания (шаг 13)'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" \
  --data-urlencode "csrf=$TOK2" --data-urlencode "action=create" \
  --data-urlencode "title=Результаты только создателю" \
  --data-urlencode "q[0][title]=Согласны?" --data-urlencode "q[0][type]=single" \
  --data-urlencode "q[0][opts][]=Да" --data-urlencode "q[0][opts][]=Нет" \
  --data-urlencode "show_results=creator" \
  --data-urlencode "deadline=" \
  "$B2/polls.php?page=create")
PID2=$(echo "$LOC" | sed -n 's/.*id=\([0-9]*\)$/\1/p')
[ -n "$PID2" ] || fail "не найден id нового опроса: $LOC"
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=$PID2")
echo "$R" | grep -q 'только создателю' || fail 'не-создателю не показан статус «только создателю»'
R=$(curl -s -b "$JA" "$B2/polls.php?page=poll&id=$PID2")
echo "$R" | grep -q 'Завершить досрочно' || fail 'нет кнопки «Завершить досрочно»'
TOK3=$(echo "$R" | sed -n 's/.*name="csrf" value="\([0-9a-f]*\)".*/\1/p' | head -1)
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" --data-urlencode "csrf=$TOK3" \
  --data-urlencode "action=close" --data-urlencode "poll_id=$PID2" "$B2/polls.php?page=poll&id=$PID2")
N=$(sqlite3 tests/var/polls.sqlite "SELECT closed FROM polls WHERE id=$PID2")
[ "$N" = "1" ] || fail "close не применился (closed=$N)"
R=$(curl -s -b "$J" "$B1/polls.php?page=poll&id=$PID2")
echo "$R" | grep -q 'ph3">Результаты' && fail 'после close результаты видны не-создателю'
LOC=$(curl -s -o /dev/null -w '%{redirect_url}' -b "$JA" --data-urlencode "csrf=$TOK3" \
  --data-urlencode "action=delete" --data-urlencode "poll_id=$PID2" "$B2/polls.php?page=poll&id=$PID2")
N=$(sqlite3 tests/var/polls.sqlite "SELECT COUNT(*) FROM polls WHERE id=$PID2")
[ "$N" = "0" ] || fail "delete не сработал (строк=$N)"
ok "creator close/delete"

echo ""
echo "SMOKE OK"
