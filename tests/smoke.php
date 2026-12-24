<?php
// v68: runtime-смоук доски анонимных вопросов для GitLab CI.
// v70: добавлены сценарии тестирования (GET страницы + POST прохождения
// start/answer/finish против quiz_api.php на SQLite-фикстурах).
// Собирает тестовый docroot (SQLite in-memory + заглушки config/auth),
// поднимает php -S и прогоняет реальные GET/POST сценарии.
// Отлавливает рантайм-ошибки, которые не видит lint/SAST:
// headers already sent, сломанные редиректы, CSRF, отсутствие карточек.
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$ROOT = dirname(__DIR__);
$DOCROOT = sys_get_temp_dir() . '/qa-smoke-' . uniqid();
mkdir($DOCROOT, 0777, true);
$PORT = 8089;
$BASE = "http://127.0.0.1:$PORT/announcements.php";
$LOG  = $DOCROOT . '-server.log';

function copy_recursive(string $src, string $dst, array $skipNames): void
{
    $items = scandir($src);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..' || in_array($item, $skipNames, true)) {
            continue;
        }
        $s = $src . '/' . $item;
        $d = $dst . '/' . $item;
        if (is_dir($s)) {
            mkdir($d, 0777, true);
            copy_recursive($s, $d, $skipNames);
        } else {
            copy($s, $d);
        }
    }
}

function fail(string $msg, string $docroot, string $log): void
{
    echo "SMOKE FAIL: $msg\n";
    $body = $docroot . '/body.html';
    if (is_file($body)) {
        echo "--- последние 30 строк ответа ---\n";
        $lines = file($body);
        foreach (array_slice($lines, -30) as $l) {
            echo rtrim($l) . "\n";
        }
    }
    echo "--- лог php -S (последние 15 строк) ---\n";
    if (is_file($log)) {
        $lines = file($log);
        foreach (array_slice($lines, -15) as $l) {
            echo rtrim($l) . "\n";
        }
    }
    exit(1);
}

// --- docroot ---
if (!is_file($ROOT . '/tests/stub/config.php') || !is_file($ROOT . '/tests/stub/auth.php')) {
    fwrite(STDERR, "SMOKE FAIL: нет тестовых заглушек tests/stub/{config,auth}.php в репозитории\n");
    exit(1);
}
copy_recursive($ROOT, $DOCROOT, ['.git', 'tests']);
@mkdir($DOCROOT . '/cache', 0777, true);
copy($ROOT . '/tests/stub/config.php', $DOCROOT . '/config.php');
copy($ROOT . '/tests/stub/auth.php', $DOCROOT . '/auth.php');

// --- php -S ---
$cmd = PHP_BINARY . ' -S 127.0.0.1:' . $PORT . ' -t ' . escapeshellarg($DOCROOT);
$proc = proc_open($cmd, [['file', '/dev/null', 'r'], ['file', $LOG, 'w'], ['file', $LOG, 'a']], $pipes);
if (!is_resource($proc)) {
    echo "SMOKE FAIL: не удалось запустить php -S\n";
    exit(1);
}
usleep(800000);

register_shutdown_function(function () use ($proc, $DOCROOT) {
    if (is_resource($proc)) {
        proc_terminate($proc);
    }
    if (is_dir($DOCROOT)) {
        foreach (new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($DOCROOT, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($DOCROOT);
    }
});

$cookie = '';

function http_req(string $url, string &$cookie, ?array $post = null, ?string $bodyPath = null): array
{
    $opts = ['http' => ['ignore_errors' => true, 'timeout' => 10, 'follow_location' => 0, 'max_redirects' => 1]];
    if ($cookie !== '') {
        $opts['http']['header'] = "Cookie: $cookie\r\n";
    }
    if ($post !== null) {
        $opts['http']['method'] = 'POST';
        $opts['http']['content'] = http_build_query($post);
        $opts['http']['header'] = ($cookie !== '' ? "Cookie: $cookie\r\n" : '')
            . "Content-Type: application/x-www-form-urlencoded\r\n";
    }
    $body = file_get_contents($url, false, stream_context_create($opts));
    $code = 0;
    foreach ($http_response_header as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
            $code = (int)$m[1];
        }
        if (preg_match('#^Set-Cookie: ([^;]+)#', $h, $m) && $cookie === '') {
            $cookie = trim($m[1]);
        }
    }
    if ($bodyPath !== null) {
        file_put_contents($bodyPath, $body);
    }
    return [$code, $body];
}

function csrf_of(string $body): string
{
    return preg_match('#name="csrf" value="([^"]*)"#', $body, $m) ? $m[1] : '';
}

$step = 0;
function ok(string $label): void
{
    echo "SMOKE OK: $label\n";
}

// 1. GET: полный рендер
[$code, $body] = http_req($BASE, $cookie, null, $DOCROOT . '/body.html');
if ($code !== 200) { fail("GET: ожидался 200, получен $code", $DOCROOT, $LOG); }
if (strpos($body, 'question-card') === false) { fail('GET: карточки вопросов не найдены', $DOCROOT, $LOG); }
if (strpos($body, '</html>') === false) { fail('GET: страница обрывается до конца (нет </html>)', $DOCROOT, $LOG); }
if (csrf_of($body) === '') { fail('GET: нет CSRF-токена в формах', $DOCROOT, $LOG); }
ok('1/10 GET: полный рендер карточек и CSRF');

// 2. POST вопроса -> 302
$csrf = csrf_of($body);
[$code, $body] = http_req($BASE, $cookie, [
    'question' => 'Смоук-вопрос после v68',
    'csrf' => $csrf,
], null, $DOCROOT . '/body.html');
if ($code !== 302) { fail("POST вопроса: ожидался 302 редирект, получен $code", $DOCROOT, $LOG); }
ok('2/10 POST вопроса -> 302');

// 3. GET: новый вопрос виден
[$code, $body] = http_req($BASE, $cookie, null, $DOCROOT . '/body.html');
if (strpos($body, 'Смоук-вопрос после v68') === false) { fail('GET после POST: новый вопрос не виден', $DOCROOT, $LOG); }
ok('3/10 вопрос появился в списке');

// 4. POST ответа -> 302
$csrf = csrf_of($body);
$faqId = preg_match('#name="faq_id" value="(\d+)"#', $body, $m) ? (int)$m[1] : 0;
if ($faqId <= 0) { fail('GET: не найден faq_id в форме ответа', $DOCROOT, $LOG); }
[$code, $body] = http_req($BASE, $cookie, [
    'faq_id' => (string)$faqId,
    'answer' => 'Смоук-ответ после v68',
    'author_name' => 'Тестовый Админ',
    'csrf' => $csrf,
], null, $DOCROOT . '/body.html');
if ($code !== 302) { fail("POST ответа: ожидался 302 редирект, получен $code", $DOCROOT, $LOG); }
ok('4/10 POST ответа -> 302');

// 5. GET: ответ рендерится
[$code, $body] = http_req($BASE, $cookie, null, $DOCROOT . '/body.html');
if (strpos($body, 'Смоук-ответ после v68') === false) { fail('GET после POST ответа: ответ не виден на карточке', $DOCROOT, $LOG); }
ok('5/10 ответ появился на карточке');

// ===== v70: сценарий тестирования =====
$QUIZ_PAGE = "http://127.0.0.1:$PORT/page/testirovanie/";
$QUIZ_API = $QUIZ_PAGE . 'quiz_api.php';

function json_req(string $url, string &$cookie, array $payload): array
{
    $opts = ['http' => [
        'ignore_errors' => true,
        'timeout' => 10,
        'follow_location' => 0,
        'max_redirects' => 1,
        'method' => 'POST',
        'content' => json_encode($payload),
        'header' => "Content-Type: application/json\r\nX-Quiz-Request: 1\r\n",
    ]];
    if ($cookie !== '') {
        $opts['http']['header'] .= "Cookie: $cookie\r\n";
    }
    $body = file_get_contents($url, false, stream_context_create($opts));
    $code = 0;
    foreach ($http_response_header as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) {
            $code = (int)$m[1];
        }
        if (preg_match('#^Set-Cookie: ([^;]+)#', $h, $m) && $cookie === '') {
            $cookie = trim($m[1]);
        }
    }
    return [$code, $body];
}

// 6. GET страницы тестирования: полный рендер
[$code, $body] = http_req($QUIZ_PAGE, $cookie, null, $DOCROOT . '/body.html');
if ($code !== 200) { fail("GET тестирования: ожидался 200, получен $code", $DOCROOT, $LOG); }
if (strpos($body, 'Тестирование') === false) { fail('GET тестирования: страница отрендерилась не полностью', $DOCROOT, $LOG); }
if (strpos($body, '</html>') === false) { fail('GET тестирования: страница обрывается до конца', $DOCROOT, $LOG); }
ok('6/10 GET страницы тестирования');

// 7. POST start (practice): 200 + 3 вопроса из фикстур
[$code, $body] = json_req($QUIZ_API, $cookie, ['action' => 'start', 'mode' => 'practice']);
if ($code !== 200) { fail("quiz start: ожидался 200, получен $code; тело: " . substr($body, 0, 300), $DOCROOT, $LOG); }
$data = json_decode($body, true);
if (!is_array($data) || !isset($data['questions']) || count($data['questions']) !== 3) {
    fail('quiz start: ожидались 3 вопроса из фикстур; тело: ' . substr($body, 0, 300), $DOCROOT, $LOG);
}
foreach ($data['questions'] as $q) {
    if (array_key_exists('correct', $q)) {
        fail('quiz start: в видимых вопросах утёк правильный ответ (correct)', $DOCROOT, $LOG);
    }
}
ok('7/10 start: 3 вопроса, correct не утекает');

// 8. POST answer по каждому вопросу: фиксация на сервере
for ($i = 0; $i < 3; $i++) {
    [$code, $body] = json_req($QUIZ_API, $cookie, ['action' => 'answer', 'mode' => 'practice', 'index' => $i, 'answer' => 0]);
    if ($code !== 200) { fail("quiz answer #$i: ожидался 200, получен $code; тело: " . substr($body, 0, 300), $DOCROOT, $LOG); }
    $d = json_decode($body, true);
    if (!is_array($d) || !array_key_exists('accepted', $d)) {
        fail("quiz answer #$i: в ответе нет accepted", $DOCROOT, $LOG);
    }
}
ok('8/10 answer: ответы фиксируются');

// 9. POST finish: результат сохранён в practice_test_results
[$code, $body] = json_req($QUIZ_API, $cookie, ['action' => 'finish', 'mode' => 'practice']);
if ($code !== 200) { fail("quiz finish: ожидался 200, получен $code; тело: " . substr($body, 0, 300), $DOCROOT, $LOG); }
$d = json_decode($body, true);
if (!is_array($d) || ($d['saved'] ?? false) !== true) {
    fail('quiz finish: результат не сохранён (saved != true); тело: ' . substr($body, 0, 300), $DOCROOT, $LOG);
}
ok('9/10 finish: результат сохранён');

// 10. Повторный start без попытки уже завершённой сессии — новая попытка разрешена
[$code, $body] = json_req($QUIZ_API, $cookie, ['action' => 'start', 'mode' => 'practice']);
if ($code !== 200) { fail("quiz restart: ожидался 200, получен $code", $DOCROOT, $LOG); }
ok('10/10 повторный start после завершения');


// ===== v71: страница «новым сотрудникам» =====
[$code, $body] = http_req("http://127.0.0.1:$PORT/page/novym-sotrudnikam/", $cookie, null, $DOCROOT . '/body.html');
if ($code !== 200) { fail("GET нов-сотр: ожидался 200, получен $code", $DOCROOT, $LOG); }
if (strpos($body, 'Пошаговые инструкции') === false) { fail('GET нов-сотр: hero не отрендерился', $DOCROOT, $LOG); }
if (strpos($body, 'step-item') === false) { fail('GET нов-сотр: шаги не отрендерились', $DOCROOT, $LOG); }
if (strpos($body, '</html>') === false) { fail('GET нов-сотр: страница обрывается до конца', $DOCROOT, $LOG); }
ok('11/11 страница «новым сотрудникам»');

echo "SMOKE PASS: доска вопросов и тестирование — GET/POST/redirect/CSRF/прогон работают\n";
exit(0);
