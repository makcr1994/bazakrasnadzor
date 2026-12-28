<?php
/**
 * diag_polls_cli.php — CLI-диагностика модуля «Анонимные опросы» (v76.8).
 * Запускается каналом: php scripts/diag_polls_cli.php
 * Дополнительно печатает список функций из /var/www/html/config.php (для сверки коллизий).
 * Секреты и пароли не печатает.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
echo 'PHP ' . PHP_VERSION . "\n";
if (class_exists('PDO')) { echo 'pdo drivers: ' . implode(',', PDO::getAvailableDrivers()) . "\n"; }
else { echo "pdo: класс PDO отсутствует!\n"; exit(1); }

$cfg = '/var/www/html/config.php';
if (is_file($cfg)) {
    $before = get_defined_functions()['user'];
    try { include $cfg; } catch (Throwable $ex) { echo 'config.php include: FAIL — ' . $ex->getMessage() . "\n"; }
    $after = get_defined_functions()['user'];
    $new = array_values(array_diff($after, $before));
    echo 'config.php функции: ' . implode(', ', $new) . "\n";
} else {
    echo "config.php: файл не найден\n";
}

try {
    require __DIR__ . '/../src/bootstrap.php';
    echo "bootstrap: OK\n";
} catch (Throwable $ex) {
    echo 'bootstrap: FAIL — ' . get_class($ex) . ': ' . $ex->getMessage()
        . ' @ ' . $ex->getFile() . ':' . $ex->getLine() . "\n";
    exit(1);
}
try { echo 'tz: ' . poll_tz()->getName() . ', now=' . now_s() . "\n"; }
catch (Throwable $ex) { echo 'tz: FAIL — ' . $ex->getMessage() . "\n"; }
$c = poll_cfg('db');
if (!is_array($c)) { echo "db cfg: ключ 'db' отсутствует или не массив!\n"; exit(1); }
echo 'db dsn: ' . (isset($c['dsn']) ? (string)$c['dsn'] : '(нет dsn)') .
     '; user: ' . (isset($c['user']) ? (string)$c['user'] : '(нет user)') . "\n";
try { poll_db(); echo "poll_db connect: OK\n"; }
catch (Throwable $ex) { echo 'poll_db connect: FAIL — ' . $ex->getMessage() . "\n"; exit(1); }
$need = ['polls', 'poll_options', 'poll_votes', 'poll_voters', 'poll_settings'];
foreach ($need as $t) {
    try {
        $n = poll_q("SELECT COUNT(*) AS n FROM `" . $t . "`")->fetch();
        echo 'table ' . $t . ': OK (' . (int)$n['n'] . " строк)\n";
    } catch (Throwable $ex) { echo 'table ' . $t . ': FAIL — ' . $ex->getMessage() . "\n"; }
}
try {
    $rows = poll_q("SELECT * FROM polls ORDER BY created_at DESC, id DESC")->fetchAll();
    echo 'запрос списка: OK, опросов: ' . count($rows) . "\n";
} catch (Throwable $ex) { echo 'запрос списка: FAIL — ' . $ex->getMessage() . "\n"; }
echo "--- diag cli done ---\n";
