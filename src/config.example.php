<?php
// Скопируйте в src/config_polls.php и заполните. config_polls.php НЕ должен попадать в git
// (добавить в .gitignore). Для смоука копируйте tests/config_smoke.php вместо него.

return [
    'db' => [
        // Основной вариант — MySQL/MariaDB сайта:
        'dsn'  => 'mysql:host=127.0.0.1;dbname=baza1;charset=utf8mb4',
        'user' => 'baza1',
        'pass' => 'CHANGE_ME',

        // Для смоука/локальной разработки: файл SQLite (тогда dsn не используется)
        'sqlite_file' => '',
    ],

    'session_name' => 'BZSESSID',
    'timezone'     => 'Asia/Krasnoyarsk',

    // Соль для хеша логина (полл_voters.login_hash). Меняете — «уже голосовал» сбрасывается.
    'secret' => 'CHANGE_ME_SALT',

    // Логины Kerberos с правами админа модуля
    'admins' => ['макс', 'львов', 'савков', 'симендеева'],

    // Куда редиректить незалогиненного (общий Kerberos-гейт сайта)
    'login_url' => '/',

    // Существующая страница анонимных вопросов (поправить на фактический путь)
    'questions_url' => '/anonymous_questions.php',

    // Сам модуль (если файл в корне сайта — оставить как есть)
    'self_url' => '/polls.php',

    // Только для смоука: подставной REMOTE_USER
    'smoke_user' => '',
];
