<?php

// LDAP-параметры
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/site_settings.php';
    // Патч v42: LDAP-параметры из «Настроек портала» (админка),
    // если там пусто — из config.php (пароль — переменная окружения LDAP_PASSWORD)
    $ldapCfg = portal_ldap_config();
    define('LDAP_HOST', $ldapCfg['host']);
    define('LDAP_BASE_DN', $ldapCfg['base_dn']);
    define('LDAP_USER', $ldapCfg['user']);
    define('LDAP_PASS', $ldapCfg['pass']);
// Функция получения списка сотрудников из LDAP
// Возвращает массив с ключами: login, full_name, email
// Функция получения списка сотрудников из LDAP
// Возвращает: login, full_name, email
function getEmployeesFromLDAP() {
    $ldapconn = ldap_connect(LDAP_HOST);

    if (!$ldapconn) {
        throw new Exception("Не удалось подключиться к LDAP-серверу");
    }

    ldap_set_option($ldapconn, LDAP_OPT_PROTOCOL_VERSION, 3);
    ldap_set_option($ldapconn, LDAP_OPT_REFERRALS, 0);

    $bind = ldap_bind($ldapconn, LDAP_USER, LDAP_PASS);

    if (!$bind) {
        throw new Exception(
            "Ошибка аутентификации LDAP: " . ldap_error($ldapconn)
        );
    }

    $filter = "(&(objectCategory=person)(|(objectClass=user)(objectClass=contact))(mail=*))";

    $attributes = [
        'sAMAccountName',
        'displayName',
        'cn',
        'mail'
    ];

    $result = ldap_search(
        $ldapconn,
        LDAP_BASE_DN,
        $filter,
        $attributes
    );

    if (!$result) {
        throw new Exception(
            "Ошибка поиска LDAP: " . ldap_error($ldapconn)
        );
    }

    $entries = ldap_get_entries($ldapconn, $result);
    $employees = [];

    for ($i = 0; $i < $entries['count']; $i++) {

        $login = trim(
            $entries[$i]['samaccountname'][0]
            ?? ''
        );

        $name = trim(
            $entries[$i]['displayname'][0]
            ?? $entries[$i]['cn'][0]
            ?? ''
        );
        
        if ($login === '' && $name !== '') {
            $nameParts = explode(' ', $name);
            $login = $nameParts[0] ?? '';
        }

        $email = trim(
            $entries[$i]['mail'][0]
            ?? ''
        );
         if ($login !== '' && $name !== '' && $email !== '') {
            $employees[] = [
                'login'     => $login,
                'full_name' => $name,
                'email'     => $email
            ];
        }
    }

    ldap_close($ldapconn);

    usort($employees, function($a, $b) {
        return strcmp($a['full_name'], $b['full_name']);
    });

    return $employees;
}