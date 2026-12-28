<?php
/**
 * diag_polls.php — веб-диагностика модуля опросов (v76.7). Временный файл, удалить после починки.
 * Открывать в браузере как /diag_polls.php (требуется Kerberos, как и весь сайт).
 * Показывает opcache, состояние модуля и БД; при запуске сбрасывает кэш opcache.
 * Секреты и пароли не печатает.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
header('Content-Type: text/plain; charset=utf-8');
echo 'PHP ' . PHP_VERSION . ' (SAPI: ' . php_sapi_name() . ")\n";
echo 'REMOTE_USER: ' . (isset($_SERVER['REMOTE_USER']) && $_SERVER['REMOTE_USER'] !== '' ? 'есть' : 'пусто') . "\n";

echo "opcache.enable=" . (ini_get('opcache.enable') !== false ? var_export((bool)ini_get('opcache.enable'), true) : '?') .
     " validate_timestamps=" . (ini_get('opcache.validate_timestamps') !== false ? var_export((bool)ini_get('opcache.validate_timestamps'), true) : '?') .
     " revalidate_freq=" . (ini_get('opcache.revalidate_freq') !== false ? var_export(ini_get('opcache.revalidate_freq'), true) : '?') . "\n";
if (ini_get('opcache.validate_timestamps') === '0') {
    echo "ВНИМАНИЕ: opcache не перечитывает изменённые файлы — Apache может исполнять СТАРЫЙ код.\n";
}
if (function_exists('opcache_invalidate')) {
    foreach (['/var/www/html/polls.php', '/var/www/html/src/bootstrap.php', '/var/www/html/src/views.php', '/var/www/html/src/lib_xlsx.php'] as $f) {
        echo 'opcache_invalidate ' . basename($f) . ': ' . (opcache_invalidate($f, true) ? 'OK' : 'не удалось/не кэширован') . "\n";
    }
} else { echo "opcache_invalidate: функция недоступна\n"; }
if (function_exists('opcache_reset')) {
    echo 'opcache_reset: ' . (opcache_reset() ? 'OK (кэш сброшен)' : 'не удалось') . "\n";
} else { echo "opcache_reset: функция недоступна\n"; }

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
try { require __DIR__ . '/src/views.php'; echo "views.php: OK\n"; }
catch (Throwable $ex) { echo 'views.php: FAIL — ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine() . "\n"; exit; }
try { require __DIR__ . '/src/lib_xlsx.php'; echo "lib_xlsx.php: OK\n"; }
catch (Throwable $ex) { echo 'lib_xlsx.php: FAIL — ' . get_class($ex) . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine() . "\n"; exit; }
try {
    echo 'tz: ' . poll_tz()->getName() . ', now=' . now_s() . "\n";
} catch (Throwable $ex) { echo 'tz: FAIL — ' . $ex->getMessage() . "\n"; }
try {
    db();
    echo "db connect: OK\n";
} catch (Throwable $ex) { echo 'db connect: FAIL — ' . $ex->getMessage() . "\n"; exit; }
foreach (['polls', 'poll_options', 'poll_votes', 'poll_voters', 'poll_settings'] as $t) {
    try {
        $n = q("SELECT COUNT(*) AS n FROM `" . $t . "`")->fetch();
        echo 'table ' . $t . ': OK (' . (int)$n['n'] . " строк)\n";
    } catch (Throwable $ex) { echo 'table ' . $t . ': FAIL — ' . $ex->getMessage() . "\n"; }
}
echo "--- diag done: если все строки OK — /polls.php должен открываться (обновите страницу Ctrl+F5) ---\n";
