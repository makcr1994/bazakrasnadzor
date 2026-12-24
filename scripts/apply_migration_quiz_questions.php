<?php
declare(strict_types=1);

/**
 * v70: одноразовая идемпотентная миграция банка вопросов тестирования.
 *
 * Что делает:
 *   1) создаёт таблицу quiz_questions в БД Test (если её ещё нет);
 *   2) если таблица пуста — зачитывает вопросы из текущих PHP-банков
 *      (page/testirovanie/quiz_official_questions.php и quiz_practice_questions.php)
 *      и вносит их в таблицу (sort_order = порядок в файле, is_active = 1);
 *   3) сверяет количество внесённых вопросов с количеством в файлах и
 *      подробно докладывает; любое расхождение — WARNING и код возврата 1.
 *
 * Запуск на сервере:
 *   sudo php /opt/baza1-src/scripts/apply_migration_quiz_questions.php [путь к сайту]
 * Путь к сайту по умолчанию: /var/www/html (оттуда берётся config.php).
 *
 * Повторный запуск безопасен: уже наполненная таблица не трогается
 * (сообщение «миграция пропущена», код возврата 0).
 */

$sitePath = $argv[1] ?? '/var/www/html';

if (!is_file($sitePath . '/config.php')) {
    fwrite(STDERR, "Не найден config.php в \"{$sitePath}\". Укажите путь к сайту аргументом.\n");
    exit(1);
}

require_once $sitePath . '/config.php';

/** Разбор SQL-файла: убирает комментарии и пустые строки, делит на стейтменты. */
function migration_statements(string $sqlFile): array
{
    if (!is_file($sqlFile)) {
        fwrite(STDERR, "Файл миграции не найден: {$sqlFile}\n");
        exit(1);
    }
    $sql = (string)file_get_contents($sqlFile);
    $lines = preg_split('/\R/u', $sql);
    $lines = array_values(array_filter($lines, static function ($l) {
        $t = trim($l);
        return $t !== '' && strpos($t, '--') !== 0;
    }));
    $sql = implode("\n", $lines);
    return array_values(array_filter(array_map('trim', explode(';', $sql)), static function ($s) {
        return $s !== '';
    }));
}

/** Строгая валидация одного вопроса из PHP-банка. Возвращает список ошибок. */
function migration_question_errors($question): array
{
    if (!is_array($question)) {
        return ['элемент не является массивом'];
    }
    $errors = [];
    if (!isset($question['question']) || !is_string($question['question']) || trim($question['question']) === '') {
        $errors[] = 'нет текста вопроса';
    }
    if (!isset($question['options']) || !is_array($question['options']) || count($question['options']) < 2) {
        $errors[] = 'вариантов меньше двух';
    } else {
        foreach ($question['options'] as $option) {
            if (!is_string($option) || trim($option) === '') {
                $errors[] = 'есть пустой или нестроковый вариант';
                break;
            }
        }
        if (!isset($question['correct']) || !is_int($question['correct'])) {
            $errors[] = 'correct не является целым числом';
        } elseif ($question['correct'] < 0 || $question['correct'] >= count($question['options'])) {
            $errors[] = 'correct вне диапазона вариантов (' . $question['correct'] . ')';
        }
    }
    return $errors;
}

$pdo = db('test');

// --- 1. Таблица ---
$created = false;
foreach (migration_statements(__DIR__ . '/../migrations/quiz_questions.sql') as $statement) {
    $pdo->exec($statement);
    if (strpos($statement, 'CREATE TABLE') !== false) {
        $created = true;
    }
}
echo $created ? "Таблица quiz_questions создана (или уже существовала).\n" : "Таблица quiz_questions уже существует.\n";

$total = (int)$pdo->query('SELECT COUNT(*) FROM quiz_questions')->fetchColumn();
if ($total > 0) {
    echo "Таблица уже наполнена ({$total} вопросов) — миграция пропущена, данные не тронуты.\n";
    $byMode = $pdo->query("SELECT mode, COUNT(*) AS c FROM quiz_questions GROUP BY mode")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($byMode as $row) {
        echo sprintf("  %s: %d\n", $row['mode'], (int)$row['c']);
    }
    echo "Готово.\n";
    exit(0);
}

// --- 2. Читаем PHP-банки (на момент миграции они ещё в репо и на проде) ---
$banks = [
    'official' => __DIR__ . '/../page/testirovanie/quiz_official_questions.php',
    'practice' => __DIR__ . '/../page/testirovanie/quiz_practice_questions.php',
];

$toInsert = [];
$hasErrors = false;
foreach ($banks as $mode => $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "ОШИБКА: банк не найден: {$file}\nМиграция не выполнена.\n");
        exit(1);
    }
    $questions = require $file;
    if (!is_array($questions)) {
        fwrite(STDERR, "ОШИБКА: банк {$mode} не вернул массив.\nМиграция не выполнена.\n");
        exit(1);
    }
    echo "Банк {$mode}: в файле вопросов — " . count($questions) . ".\n";
    $order = 0;
    foreach ($questions as $i => $question) {
        $errors = migration_question_errors($question);
        if ($errors !== []) {
            fwrite(STDERR, sprintf("ОШИБКА: банк %s, вопрос №%d: %s\nМиграция не выполнена.\n",
                $mode, $i + 1, implode('; ', $errors)));
            $hasErrors = true;
            continue;
        }
        $toInsert[] = [
            'mode' => $mode,
            'question' => trim((string)$question['question']),
            'options' => array_values(array_map('strval', $question['options'])),
            'correct' => (int)$question['correct'],
            'sort' => $order++,
        ];
    }
}
if ($hasErrors) {
    fwrite(STDERR, "ОШИБКА: в банках найдены битые вопросы (см. выше) — данные не вносились.\n");
    exit(1);
}

// --- 3. Вносим одной транзакцией ---
$pdo->beginTransaction();
try {
    $insert = $pdo->prepare(
        'INSERT INTO quiz_questions (mode, question_text, options_json, correct_index, is_active, sort_order)
         VALUES (:mode, :question, :options, :correct, 1, :sort)'
    );
    foreach ($toInsert as $q) {
        $insert->execute([
            ':mode' => $q['mode'],
            ':question' => $q['question'],
            ':options' => json_encode($q['options'], JSON_UNESCAPED_UNICODE),
            ':correct' => $q['correct'],
            ':sort' => $q['sort'],
        ]);
    }
    $pdo->commit();
} catch (Throwable $error) {
    $pdo->rollBack();
    fwrite(STDERR, "ОШИБКА при вставке: " . $error->getMessage() . "\nДанные откатаны, миграция не выполнена.\n");
    exit(1);
}

// --- 4. Сверка и отчёт ---
echo "\n=== Отчёт миграции v70 ===\n";
$ok = true;
foreach ($banks as $mode => $file) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM quiz_questions WHERE mode = :mode');
    $stmt->execute([':mode' => $mode]);
    $inDb = (int)$stmt->fetchColumn();
    $fileCount = 0;
    foreach ($toInsert as $q) {
        if ($q['mode'] === $mode) {
            $fileCount++;
        }
    }
    $status = ($inDb === $fileCount) ? 'OK' : 'РАСХОЖДЕНИЕ!';
    if ($inDb !== $fileCount) {
        $ok = false;
    }
    echo sprintf("%-9s внесено в БД: %4d, в файле: %4d — %s\n", $mode, $inDb, $fileCount, $status);
}
echo $ok ? "Миграция завершена успешно.\n" : "ВНИМАНИЕ: обнаружено расхождение — сверьте данные вручную.\n";
exit($ok ? 0 : 1);
