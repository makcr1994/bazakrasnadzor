<?php
declare(strict_types=1);

/**
 * Применение миграции 03 модуля «График отпусков».
 * Запуск: php scripts/apply_migration_vacations_03.php
 * Расширяет ENUM статусов заявки (перенос: transfer_pending, hr_review).
 */

require_once __DIR__ . '/../config.php';

$pdo = db('test');

$sqlFile = __DIR__ . '/../migrations/vacations_03.sql';
if (!is_file($sqlFile)) {
    fwrite(STDERR, "Файл миграции не найден: {$sqlFile}\n");
    exit(1);
}
$sql = (string)file_get_contents($sqlFile);

// Сначала удаляем строки-комментарии, иначе стейт, начинающийся с '--',
// отбрасывался целиком вместе с ALTER TABLE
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

echo "Статусы заявки расширены (transfer_pending, hr_review).\n";
