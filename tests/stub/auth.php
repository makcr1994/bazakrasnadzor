<?php
// Тестовая заглушка auth.php для smoke-пайплайна GitLab (v68).
// v70: добавлен principal для API тестирования.
// Имитирует доменного пользователя «Тестовый Админ».
declare(strict_types=1);

$currentUser = [
    'login'     => 'testadmin',
    'full_name' => 'Тестовый Админ',
    'email'     => 'testadmin@example.local',
    // v70: principal нужен API тестирования (привязка попытки к пользователю).
    'principal' => 'testadmin',
];
$currentLogin = 'testadmin';
$currentEmail = 'testadmin@example.local';
