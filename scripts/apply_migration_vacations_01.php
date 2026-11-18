<?php
/**
 * Миграция 01 модуля «График отпусков» (идемпотентная).
 *
 * Запуск на сервере:
 *   php /opt/baza1-src/scripts/apply_migration_vacations_01.php [путь к сайту]
 * Путь к сайту по умолчанию: /var/www/html
 *
 * Скрипт создаёт таблицы vacation_* в базе «Test» и вносит базовые данные:
 * настройки года, справочник праздников.
 * Проверка прав: пользователь базы «Test» должен иметь право CREATE TABLE
 * на эту базу. Если нет — выполните migrations/vacations_01.sql вручную
 * от администратора БД, затем запустите этот скрипт (он внесёт только данные).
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

$sql = file_get_contents(__DIR__ . '/../migrations/vacations_01.sql');
if ($sql === false) {
    fwrite(STDERR, "Не найден migrations/vacations_01.sql.\n");
    exit(1);
}

// Выполняем по одному стейту (PDO не умеет несколько за один prepare)
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
    if ($statement === '' || strpos($statement, '--') === 0) {
        continue;
    }
    $pdo->exec($statement);
}
echo "Таблицы vacation_* готовы.\n";

// ---- Настройки года: если года нет — создаём ----
$nextYear = (int)date('Y') + 1;
$collect = sprintf('%04d-12-01', (int)date('Y'));
$sign = sprintf('%04d-12-15', (int)date('Y'));

$pdo->prepare(
    'INSERT INTO vacation_year_settings (year, default_limit, collect_deadline, sign_deadline, remind_days, collect_open)
     VALUES (?, 28, ?, ?, 30, 1)
     ON DUPLICATE KEY UPDATE year = year'
)->execute([$nextYear, $collect, $sign]);
echo "Настройки года {$nextYear}: ок. Дедлайны: распределение до {$collect}, ознакомление до {$sign}.\n";

// ---- Праздники: фиксированные даты (переносы добавит админ в интерфейсе) ----
$year = $nextYear;
$holidays = [
    ["{$year}-01-01", 'Новогодние каникулы'],
    ["{$year}-01-02", 'Новогодние каникулы'],
    ["{$year}-01-03", 'Новогодние каникулы'],
    ["{$year}-01-04", 'Новогодние каникулы'],
    ["{$year}-01-05", 'Новогодние каникулы'],
    ["{$year}-01-06", 'Новогодние каникулы'],
    ["{$year}-01-07", 'Рождество Христово'],
    ["{$year}-01-08", 'Новогодние каникулы'],
    ["{$year}-02-23", 'День защитника Отечества'],
    ["{$year}-03-08", 'Международный женский день'],
    ["{$year}-05-01", 'Праздник Весны и Труда'],
    ["{$year}-05-09", 'День Победы'],
    ["{$year}-06-12", 'День России'],
    ["{$year}-11-04", 'День народного единства'],
];
$stmt = $pdo->prepare('INSERT IGNORE INTO vacation_holidays (holiday_date, title) VALUES (?, ?)');
foreach ($holidays as [$d, $t]) {
    $stmt->execute([$d, $t]);
}
echo "Праздники {$year}: ок (" . count($holidays) . " дней).\n";

echo "Готово.\n";
