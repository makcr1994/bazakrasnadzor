<?php
/**
 * diag_polls.php — временная диагностика модуля опросов (v76.4). Удалить после починки.
 * Выводит: версию PHP, статус bootstrap, таймзону, коннект БД, таблицы. Не печатает секреты/пароли.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
header('Content-Type: text/plain; charset=utf-8');
echo 'PHP ' . PHP_VERSION . "\n";

register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
        echo "\nFATAL: " . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line'] . "\n";
    }
});

try {
    require __DIR__ . '/src/bootstrap.php';
    echo "bootstrap: OK\n";
} catch (Throwable $ex) {
    echo 'bootstrap: FAIL — ' . get_class($ex) . ': ' . $ex->getMessage()
        . ' @ ' . $ex->getFile() . ':' . $ex->getLine() . "\n";
    exit;
}

$u = current_user();
echo 'user: ' . ($u !== '' ? $u : '(пусто)') . "\n";
echo 'tz cfg: ' . var_export(poll_cfg('timezone'), true) . "\n";
try {
    echo 'tz: ' . poll_tz()->getName() . ', now=' . now_s() . "\n";
} catch (Throwable $ex) {
    echo 'tz: FAIL — ' . $ex->getMessage() . "\n";
}
$c = poll_cfg('db');
if (is_array($c)) {
    echo 'db cfg: dsn=' . (isset($c['dsn']) ? (string)$c['dsn'] : '(нет dsn)') .
         '; sqlite=' . (isset($c['sqlite_file']) ? (string)$c['sqlite_file'] : '-') . "\n";
} else {
    echo "db cfg: ключ 'db' отсутствует или не массив!\n";
}
try {
    db();
    echo "db connect: OK\n";
} catch (Throwable $ex) {
    echo 'db connect: FAIL — ' . $ex->getMessage() . "\n";
    exit;
}
foreach (['polls', 'poll_options', 'poll_votes', 'poll_voters', 'poll_settings'] as $t) {
    try {
        $n = q("SELECT COUNT(*) AS n FROM `" . $t . "`")->fetch();
        echo 'table ' . $t . ': OK (' . (int)$n['n'] . " строк)\n";
    } catch (Throwable $ex) {
        echo 'table ' . $t . ': FAIL — ' . $ex->getMessage() . "\n";
    }
}
try {
    $r = q("SELECT value FROM poll_settings WHERE k = 'creator_mode'")->fetch();
    echo 'creator_mode: ' . ($r ? (string)$r['value'] : '(нет настройки)') . "\n";
} catch (Throwable $ex) {
    echo 'creator_mode: FAIL — ' . $ex->getMessage() . "\n";
}
echo "--- diag done ---\n";
