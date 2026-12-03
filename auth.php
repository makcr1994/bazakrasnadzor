<?php
/*
 * Единая точка авторизации портала. Патч v41 — переключаемые режимы.
 * Режим задаётся в админке (admin_auth.php) и хранится в БД (site_settings.auth_mode).
 *
 *   kerberos — как раньше: Apache передаёт REMOTE_USER, человек ищется в кэше LDAP;
 *   ldap     — форма входа с доменным логином/паролем (проверка LDAP-привязкой);
 *              если браузер передал Kerberos-тикет, он используется (SSO остаётся);
 *   local    — локальные учётки из таблицы local_users (демонстрация, перенос в
 *              организацию без домена).
 *
 * Если таблица настроек недоступна — безопасный откат в режим kerberos.
 */

require_once __DIR__ . '/config.php';

$authMode = 'kerberos';
try {
    require_once __DIR__ . '/lib/site_settings.php';
    $authMode = auth_mode();
} catch (Throwable $e) {
    $authMode = 'kerberos';
}

$currentUser  = null;
$currentLogin = '';
$currentEmail = '';

if ($authMode === 'kerberos') {

    /* ---------- Режим kerberos: прежняя логика ---------- */

    $remoteUser = trim($_SERVER['REMOTE_USER'] ?? '');
    if ($remoteUser === '') {
        http_response_code(401);
        exit('Не удалось определить текущего пользователя.');
    }
    if (strpos($remoteUser, '\\') !== false) {
        $parts = explode('\\', $remoteUser);
        $remoteUser = trim(end($parts));
    }
    $currentEmail  = (strpos($remoteUser, '@') !== false) ? trim($remoteUser) : '';
    $currentLogin  = trim(preg_replace('/@.*$/u', '', $remoteUser));

    $cacheFile = __DIR__ . '/cache/employees.cache';
    if (!is_file($cacheFile)) {
        http_response_code(500);
        exit('Не найден кэш сотрудников (cache/employees.cache).');
    }
    $employees = @unserialize(file_get_contents($cacheFile));
    if (!is_array($employees)) {
        http_response_code(500);
        exit('Кэш сотрудников повреждён.');
    }

    foreach ($employees as $employee) {
        if (!empty($employee['login'])
            && mb_strtolower($employee['login'], 'UTF-8') === mb_strtolower($currentLogin, 'UTF-8')) {
            $currentUser = $employee;
            break;
        }
    }

    if ($currentUser === null) {
        http_response_code(403);
        $msg = 'Пользователь "' . htmlspecialchars($currentLogin, ENT_QUOTES, 'UTF-8') . '"';
        if ($currentEmail !== '') {
            $msg .= ' (email: ' . htmlspecialchars($currentEmail, ENT_QUOTES, 'UTF-8') . ')';
        }
        $msg .= ' не найден в справочнике сотрудников.';
        if (count($employees) === 0) {
            $msg .= ' Кэш сотрудников пуст.';
        }
        exit($msg);
    }

} else {

    /* ---------- Режимы ldap и local: сессия ---------- */

    secure_session_start();

    if (!empty($_SESSION['portal_auth'])) {
        $auth = $_SESSION['portal_auth'];
        $currentLogin = (string)$auth['login'];
        $currentEmail = (string)($auth['email'] ?? '');
        $currentUser  = [
            'login'     => $currentLogin,
            'full_name' => (string)($auth['full_name'] ?? $currentLogin),
            'email'     => $currentEmail,
        ];
        // Локальный администратор: расширяем список админов только в режиме local.
        if ($authMode === 'local' && !empty($auth['is_admin'])
            && !in_array($currentLogin, $ADMIN_LOGINS, true)) {
            $ADMIN_LOGINS[] = $currentLogin;
        }
    } else {
        require __DIR__ . '/login.php';
        exit;
    }
}

/* Шим для кода, читающего REMOTE_USER напрямую (в режимах ldap/local). */
if (trim((string)($_SERVER['REMOTE_USER'] ?? '')) === '') {
    $_SERVER['REMOTE_USER'] = $currentEmail !== '' ? $currentEmail : $currentLogin;
}

$currentUser['principal'] = $_SERVER['REMOTE_USER'];
