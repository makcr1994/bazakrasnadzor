<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/site_settings.php';

// Два режима используют существующую БД Test и отдельные таблицы результатов.
// Патч v42: время и число вопросов берутся из «Настроек портала» (админка).
// Если настройка не задана — действуют значения ниже (как на сервере сейчас).
// Патч v70: банк вопросов хранится в БД (таблица quiz_questions, миграция v70).
// PHP-файлы quiz_*_questions.php существуют только до выполнения миграции v70
// и удаляются в v70.2 — читать вопросы из них код больше не должен.
// ВАЖНО: текст на странице Тестирования упоминает время и число вопросов —
// при изменении параметров поправьте и текст на странице.
// Патч v45.1: возвращена quiz_database(), потерянная при замене файла в v42
// (quiz_api.php и results.php на неё опираются).
// quiz_expected_password_hash() НЕ дублируем — она уже объявлена в config.php.
function quiz_modes(): array
{
    return [
        'official' => [
            'count'   => site_settings_int('quiz_count_official', 10),
            'seconds' => site_settings_int('quiz_seconds_official', 600),
            'table'   => 'test_results',
        ],
        'practice' => [
            'count'   => site_settings_int('quiz_count_practice', 25),
            'seconds' => site_settings_int('quiz_seconds_practice', 1500),
            'table'   => 'practice_test_results',
        ],
    ];
}

// v70: загрузка активных вопросов выбранного режима из БД.
// Формат вопроса в памяти остаётся прежним:
//   ['question' => string, 'options' => список строк, 'correct' => int]
// Возвращает null, если таблицы quiz_questions ещё нет (миграция v70 не выполнена).
function quiz_load_questions(string $mode): ?array
{
    if (!isset(quiz_modes()[$mode])) {
        return null;
    }
    try {
        $pdo = quiz_database();
        $statement = $pdo->prepare(
            'SELECT question_text, options_json, correct_index
             FROM quiz_questions
             WHERE mode = :mode AND is_active = 1
             ORDER BY sort_order ASC, id ASC'
        );
        $statement->execute([':mode' => $mode]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $error) {
        error_log('quiz load questions: ' . $error->getMessage());
        return null;
    }
    $questions = [];
    foreach ($rows as $row) {
        $options = json_decode((string)$row['options_json'], true);
        $correct = (int)$row['correct_index'];
        if (!is_string($row['question_text']) || trim($row['question_text']) === ''
            || !is_array($options) || count($options) < 2) {
            error_log('quiz load questions: битая строка вопроса id=' . ($row['id'] ?? '?'));
            continue;
        }
        $options = array_values($options);
        if ($correct < 0 || $correct >= count($options)) {
            error_log('quiz load questions: некорректный correct_index, id=' . ($row['id'] ?? '?'));
            continue;
        }
        $questions[] = [
            'question' => (string)$row['question_text'],
            'options'  => $options,
            'correct'  => $correct,
        ];
    }
    return $questions;
}

// Соединение с базой Test для хранения и чтения результатов тестирования.
function quiz_database(): PDO
{
    return db('test');
}

function quiz_official_password_valid(string $password): bool
{
    // Пароль задаётся в админке («Настройки портала», поле «Пароль входа в основной тест»).
    // v58: хранится как password_hash (bcrypt с солью). Прежние хранилища SHA-256
    // проверяются как есть и при успешном входе прозрачно перезаписываются в новый
    // формат. Если в настройках пусто — прежний механизм: переменная окружения
    // QUIZ_OFFICIAL_PASSWORD_SHA256, дефолт из config.php.
    $modern = trim(site_settings_get('quiz_official_password_hash', ''));
    if ($modern !== '') {
        if (substr($modern, 0, 1) === '$') {
            return password_verify($password, $modern);
        }
        // На всякий случай: в «новом» ключе оказалась 64-hex строка — это SHA-256,
        // проверяем её по старому алгоритму.
        if (preg_match('/^[0-9a-fA-F]{64}$/', $modern)
            && hash_equals(strtolower($modern), hash('sha256', $password))) { // nosemgrep
            return true;
        }
        return false;
    }

    // Прежнее хранилище: SHA-256 из старой версии админки (ключ quiz_official_password).
    // Правило baza-quiz-password-sha256 здесь подавлено: это легаси-совместимость,
    // при успешном входе значение перезаписывается в новый формат и ключ очищается.
    $legacy = strtolower(trim(site_settings_get('quiz_official_password', '')));
    if (preg_match('/^[0-9a-f]{64}$/', $legacy)
        && hash_equals($legacy, hash('sha256', $password))) { // nosemgrep
        site_settings_set('quiz_official_password_hash', password_hash($password, PASSWORD_DEFAULT));
        site_settings_set('quiz_official_password', '');
        return true;
    }

    // Пусто в настройках — переменная окружения / дефолт config.php (SHA-256).
    // Правило baza-quiz-password-sha256 подавлено: хеш задаётся осознанно в окружении.
    $envHash = strtolower(trim(quiz_expected_password_hash())); // nosemgrep
    if (preg_match('/^[0-9a-f]{64}$/', $envHash)
        && hash_equals($envHash, hash('sha256', $password))) { // nosemgrep
        return true;
    }
    return false;
}

// Используется в админке: true, если пароль основного теста ещё не установлен
// ни через настройки, ни через окружение — то есть действует дефолт из config.php.
function quiz_official_password_is_default(): bool
{
    if (trim(site_settings_get('quiz_official_password_hash', '')) !== '') {
        return false;
    }
    if (trim(site_settings_get('quiz_official_password', '')) !== '') {
        return false;
    }
    return true;
}
