<?php
// Конфиг для смоука. Копируется скриптом tests/smoke.sh в src/config_polls.php.
// SQLite file-режим — конвенция смоука (ci_smoke v68). Секретов нет.
return [
    'db' => [
        'dsn'  => '',
        'user' => '',
        'pass' => '',
        'sqlite_file' => __DIR__ . '/../tests/var/polls.sqlite',
    ],
    'session_name' => 'BZSESSID',
    'timezone'     => 'Europe/Krasnoyarsk',
    'secret'       => 'smoke-salt',
    'admins'       => ['admin'],
    'login_url'    => '/',
    'questions_url' => '/questions.php',
    'self_url'     => '/polls.php',
    'smoke_user'   => 'petrov.s',
];
