<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/site_settings.php';

// Два режима используют существующую БД Test и отдельные таблицы результатов.
// Патч v42: время и число вопросов берутся из «Настроек портала» (админка).
// Если настройка не задана — действуют значения ниже (как на сервере сейчас).
// ВАЖНО: текст на странице Тестирования упоминает время и число вопросов —
// при изменении параметров поправьте и текст на странице.
// Патч v45: возвращены функции quiz_database() и quiz_expected_password_hash(),
// потерянные при замене файла в v42 (quiz_api.php и results.php на них опираются).
function quiz_modes(): array
{
    return [
        'official' => [
            'count'   => site_settings_int('quiz_count_official', 10),
            'seconds' => site_settings_int('quiz_seconds_official', 600),
            'bank'    => __DIR__ . '/quiz_official_questions.php',
            'table'   => 'test_results',
        ],
        'practice' => [
            'count'   => site_settings_int('quiz_count_practice', 25),
            'seconds' => site_settings_int('quiz_seconds_practice', 1500),
            'bank'    => __DIR__ . '/quiz_practice_questions.php',
            'table'   => 'practice_test_results',
        ],
    ];
}

// Соединение с базой Test для хранения и чтения результатов тестирования.
function quiz_database(): PDO
{
    return db('test');
}

function quiz_official_password_valid(string $password): bool
{
    // Пароль задаётся в админке («Настройки портала», поле «Пароль основного теста»).
    // Хранится как SHA-256. Если в настройках пусто — действует прежний механизм:
    // переменная окружения QUIZ_OFFICIAL_PASSWORD_SHA256, по умолчанию пароль 123456.
    $hash = strtolower(trim(site_settings_get('quiz_official_password_hash', '')));
    if ($hash === '') {
        $hash = quiz_expected_password_hash();
    }
    return hash_equals($hash, hash('sha256', $password));
}

// Резервный источник пароля основного теста: переменная окружения или дефолт.
function quiz_expected_password_hash(): string
{
    $envHash = strtolower(trim((string)getenv('QUIZ_OFFICIAL_PASSWORD_SHA256')));
    return $envHash !== '' ? $envHash : hash('sha256', '123456');
}
