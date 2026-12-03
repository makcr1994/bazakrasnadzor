<?php
/* Выход из портала (ldap/local). В режиме kerberos достаточно закрыть сессию
 * PHP — доменная авторизация Apache пересоздаст её при следующем запросе. Патч v41. */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/site_settings.php';

secure_session_start();
session_destroy();

if (auth_mode() === 'kerberos') {
    header('Location: /index.php');
} else {
    header('Location: /login.php');
}
exit;
