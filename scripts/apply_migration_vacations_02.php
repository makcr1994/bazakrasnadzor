<?php
/**
 * Миграция 02 модуля «График отпусков» (идемпотентная): таблица шаблонов документов.
 * Запуск: php /opt/baza1-src/scripts/apply_migration_vacations_02.php [путь к сайту]
 */

declare(strict_types=1);

$sitePath = $argv[1] ?? '/var/www/html';

if (!is_file($sitePath . '/config.php')) {
    fwrite(STDERR, "Не найден config.php в \"{$sitePath}\". Укажите путь к сайту аргументом.\n");
    exit(1);
}

require_once $sitePath . '/config.php';

/** @var PDO $pdo */
$pdo = db('test');

$sql = file_get_contents(__DIR__ . '/../migrations/vacations_02.sql');
if ($sql === false) {
    fwrite(STDERR, "Не найден migrations/vacations_02.sql.\n");
    exit(1);
}

// Сначала удаляем строки-комментарии: иначе стейт, начинающийся с '--',
// отбрасывался целиком вместе с CREATE TABLE
$lines = preg_split('/\R/u', $sql);
$lines = array_values(array_filter($lines, function ($l) {
    $t = trim($l);
    return $t !== '' && strpos($t, '--') !== 0;
}));
$sql = implode("\n", $lines);

foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    if ($statement === '') {
        continue;
    }
    $pdo->exec($statement);
}

echo "Таблица vacation_templates готова.\n";
