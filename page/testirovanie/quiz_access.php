<?php
// Права администратора результатов — единый список в config.php ($ADMIN_LOGINS).
// Логин — это имя доменной учётной записи, та же величина, что и $currentLogin.
// Сравнение — без учёта регистра.

require_once __DIR__ . '/../../config.php';

$quiz_admin_logins = [
    'макс',
    'львов',
    'савков',
    'симендеева',
    // 'ростовцев',   // раскомментируйте, если ваш логин именно такой
];

// Возвращает true, если текущий сотрудник — администратор результатов.
function quiz_is_admin(array $currentUser): bool
{
    global $quiz_admin_logins;
    $login = mb_strtolower(trim((string)($currentUser['login'] ?? '')), 'UTF-8');
    if ($login === '') {
        return false;
    }
    return in_array($login, $quiz_admin_logins, true);
}

// Возвращает логин текущего пользователя для привязки результатов.
function quiz_user_login(array $currentUser): string
{
    return (string)($currentUser['login'] ?? '');
}
