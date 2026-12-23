<?php
/**
 * Миграция 03 календаря 716 кабинета (идемпотентная).
 *
 * Запуск на сервере:
 *   php /opt/baza1-src/scripts/apply_migration_events_03.php [путь к сайту]
 * Путь к сайту по умолчанию: /var/www/html
 *
 * Добавляет столбец login в таблицу events (база «Test»), чтобы можно было
 * надёжно отличать свои брони и разрешать отмену. IF NOT EXISTS — повторный
 * запуск ничего не меняет.
 *
 * Парсер: перед разрезом по ";" из SQL удаляются строки-комментарии, чтобы
 * точка с запятой внутри текста комментария не отправляла кусок комментария
 * в MariaDB (урок events_02: 1064 «старые остаются с login = NULL...»).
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

$raw = file_get_contents(__DIR__ . '/../migrations/events_03.sql');
if ($raw === false) {
    fwrite(STDERR, "Не найден migrations/events_03.sql.\n");
    exit(1);
}

// Строки-комментарии удаляем целиком до разрезания по ";".
$lines = array_filter(explode("\n", $raw), function (string $line): bool {
    return trim($line) !== '' && strpos(ltrim($line), '--') !== 0;
});
$sql = implode("\n", $lines);

$executed = 0;
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    if ($statement === '') {
        continue;
    }
    try {
        $pdo->exec($statement);
        $executed++;
    } catch (PDOException $e) {
        // Повторный запуск не должен падать на уже выполненных стейтах.
        if (strpos($e->getMessage(), 'Duplicate column') !== false) {
            continue;
        }
        throw $e;
    }
}

echo "events: столбец login готов (выполнено стейтов: {$executed}).\n";
