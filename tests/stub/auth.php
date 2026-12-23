<?php
// Тестовая заглушка auth.php для smoke-пайплайна GitLab (v68).
// Имитирует доменного пользователя «Тестовый Админ».
declare(strict_types=1);

$currentUser = [
    'login'     => 'testadmin',
    'full_name' => 'Тестовый Админ',
    'email'     => 'testadmin@example.local',
];
$currentLogin = 'testadmin';
$currentEmail = 'testadmin@example.local';
