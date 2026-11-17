<?php

$remoteUser = trim($_SERVER['REMOTE_USER'] ?? '');

if ($remoteUser === '') {
    http_response_code(401);
    exit('Не удалось определить текущего пользователя.');
}

if (strpos($remoteUser, '\\') !== false) {
    $parts = explode('\\', $remoteUser);
    $remoteUser = trim(end($parts));
}

$currentEmail = '';
if (strpos($remoteUser, '@') !== false) {
    $currentEmail = trim($remoteUser);
}

$currentLogin = preg_replace('/@.*$/u', '', $remoteUser);
$currentLogin = trim($currentLogin);

$cacheFile = __DIR__ . '/cache/employees.cache';

if (!is_file($cacheFile)) {
    http_response_code(500);
    exit('Не найден кэш сотрудников.');
}

$employees = @unserialize(file_get_contents($cacheFile));

if (!is_array($employees)) {
    http_response_code(500);
    exit('Кэш сотрудников повреждён.');
}

$currentUser = null;

foreach ($employees as $employee) {
      $found = false;

    if (!empty($employee['login']) && !empty($currentLogin)) {
            if (mb_strtolower($employee['login'], 'UTF-8') === 
                mb_strtolower($currentLogin, 'UTF-8')) {
                $found = true;
            }
        }
        
    if ($found) {
        $currentUser = $employee;
        break;
        }
}

if ($currentUser === null) {
    http_response_code(403);
    
    $errorMessage = 'Пользователь "' . htmlspecialchars($currentLogin, ENT_QUOTES, 'UTF-8') . '"';
    
    if (!empty($currentEmail)) {
        $errorMessage .= ' (email: ' . htmlspecialchars($currentEmail, ENT_QUOTES, 'UTF-8') . ')';
    }
    
    $errorMessage .= ' не найден в справочнике сотрудников.';
    
    // Проверяем, есть ли вообще сотрудники в кеше
    if (count($employees) === 0) {
        $errorMessage .= ' Кэш сотрудников пуст.';
    }
    
    exit($errorMessage);
    

}

$currentUser['principal'] = $remoteUser;


