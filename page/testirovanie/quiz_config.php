<?php
require_once __DIR__ . '/../../config.php';

// Два режима используют существующую БД Test и отдельные таблицы результатов.
function quiz_database(): PDO
{
    return db('test');
}

function quiz_modes(): array
{
    return [
        // Время согласовано с текстом на странице testirovanie.php:
        // «10 вопросов за 2 минут» и «25 вопросов за 5 минут».
        // Если решите сократить время — поправьте и текст на странице.
        'official' => [
            'count' => 10,
            'seconds' => 120,
            'bank' => __DIR__ . '/quiz_official_questions.php',
            'table' => 'test_results',
        ],
        'practice' => [
            'count' => 25,
            'seconds' => 300,
            'bank' => __DIR__ . '/quiz_practice_questions.php',
            'table' => 'practice_test_results',
        ],
    ];
}

function quiz_official_password_valid(string $password): bool
{
    // Хеш задаётся на сервере переменной QUIZ_OFFICIAL_PASSWORD_SHA256
    // (см. config.php и INSTRUCTION.md). Пока не задан — действует прежний
    // пароль раздела (123456). Обязательно смените его перед реальным тестированием.
    $expected = quiz_expected_password_hash();
    return hash_equals($expected, hash('sha256', $password));
}
