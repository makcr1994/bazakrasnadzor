<?php
/**
 * diag_polls_cli.php — CLI-диагностика модуля «Анонимные опросы» (v76.5/76.6).
 * Запускается каналом: php scripts/diag_polls_cli.php
 * Показывает: bootstrap, таймзону, коннект БД, таблицы; при отсутствии таблиц применяет миграцию.
 * Секреты и пароли не печатает.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');
echo 'PHP ' . PHP_VERSION . "\n";
if (class_exists('PDO')) { echo 'pdo drivers: ' . implode(',', PDO::getAvailableDrivers()) . "\n"; }
else { echo "pdo: класс PDO отсутствует!\n"; exit(1); }

try {
    require __DIR__ . '/../src/bootstrap.php';
    echo "bootstrap: OK\n";
} catch (Throwable $ex) {
    echo 'bootstrap: FAIL — ' . get_class($ex) . ': ' . $ex->getMessage()
        . ' @ ' . $ex->getFile() . ':' . $ex->getLine() . "\n";
    exit(1);
}

try {
    echo 'tz: ' . poll_tz()->getName() . ', now=' . now_s() . "\n";
} catch (Throwable $ex) {
    echo 'tz: FAIL — ' . $ex->getMessage() . "\n";
}

$c = poll_cfg('db');
if (!is_array($c)) { echo "db cfg: ключ 'db' отсутствует или не массив!\n"; exit(1); }
echo 'db dsn: ' . (isset($c['dsn']) ? (string)$c['dsn'] : '(нет dsn)') .
     '; user: ' . (isset($c['user']) ? (string)$c['user'] : '(нет user)') . "\n";

try {
    db();
    echo "db connect: OK\n";
} catch (Throwable $ex) {
    echo 'db connect: FAIL — ' . $ex->getMessage() . "\n";
    exit(1);
}

$need = ['polls', 'poll_options', 'poll_votes', 'poll_voters', 'poll_settings'];
foreach ($need as $t) {
    try {
        $n = q("SELECT COUNT(*) AS n FROM `" . $t . "`")->fetch();
        echo 'table ' . $t . ': OK (' . (int)$n['n'] . " строк)\n";
    } catch (Throwable $ex) {
        echo 'table ' . $t . ': FAIL — ' . $ex->getMessage() . "\n";
    }
}

$missing = [];
foreach ($need as $t) {
    try { q("SELECT 1 FROM `" . $t . "` LIMIT 1"); }
    catch (Throwable $ex) { $missing[] = $t; }
}
if ($missing) {
    echo "миграция: недостающие таблицы: " . implode(', ', $missing) . " — применяю\n";
    $sqlFile = __DIR__ . '/../sql/mysql_migration.sql';
    if (!is_file($sqlFile)) { $sqlFile = __DIR__ . '/../sql/polls-mysql_migration.sql'; }
    if (!is_file($sqlFile)) {
        echo "миграция: файл не найден (ни sql/mysql_migration.sql, ни sql/polls-mysql_migration.sql)\n";
        exit(1);
    }
    $sql = file_get_contents($sqlFile);
    $buf = '';
    foreach (preg_split('/\R/', $sql) as $line) {
        if (preg_match('/^\s*(--|#)/', $line)) { continue; }
        $buf .= $line . "\n";
    }
    $applied = 0;
    try {
        foreach (preg_split('/;\s*\R?/', $buf) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') { continue; }
            db()->exec($stmt);
            $applied++;
        }
        echo 'миграция: выполнено запросов: ' . $applied . "\n";
    } catch (Throwable $ex) {
        echo 'миграция: FAIL после ' . $applied . ' запросов — ' . $ex->getMessage() . "\n";
        exit(1);
    }
    foreach ($need as $t) {
        try {
            $n = q("SELECT COUNT(*) AS n FROM `" . $t . "`")->fetch();
            echo 'table ' . $t . ': OK (' . (int)$n['n'] . " строк)\n";
        } catch (Throwable $ex) {
            echo 'table ' . $t . ': FAIL — ' . $ex->getMessage() . "\n";
        }
    }
}

try {
    $rows = q("SELECT * FROM polls ORDER BY created_at DESC, id DESC")->fetchAll();
    echo 'запрос списка: OK, опросов: ' . count($rows) . "\n";
} catch (Throwable $ex) {
    echo 'запрос списка: FAIL — ' . $ex->getMessage() . "\n";
}
echo "--- diag cli done ---\n";
