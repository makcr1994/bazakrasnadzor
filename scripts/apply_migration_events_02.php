<?php
/**
 * Миграция 02 календаря 716 кабинета (идемпотентная).
 *
 * Запуск на сервере:
 *   php /opt/baza1-src/scripts/apply_migration_events_02.php [путь к сайту]
 * Путь к сайту по умолчанию: /var/www/html
 *
 * Добавляет столбец login в таблицу events (база «Test»), чтобы можно было
 * надёжно отличать свои брони и разрешать отмену. IF NOT EXISTS — повторный
 * запуск ничего не меняет.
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

$sql = file_get_contents(__DIR__ . '/../migrations/events_02.sql');
if ($sql === false) {
    fwrite(STDERR, "Не найден migrations/events_02.sql.\n");
    exit(1);
}

foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    if ($statement === '' || strpos($statement, '--') === 0) {
        continue;
    }
    $pdo->exec($statement);
}

echo "events: столбец login готов.\n";
