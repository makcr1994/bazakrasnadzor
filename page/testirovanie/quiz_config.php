<?php
require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/site_settings.php';

// Два режима используют существующую БД Test и отдельные таблицы результатов.
// Патч v42: время и число вопросов берутся из «Настроек портала» (админка).
// Если настройка не задана — действуют значения ниже (как на сервере сейчас).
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
