<?php
/**
 * Проверка доменного логина и пароля по AD (LDAP-привязка). Патч v41.
 * Алгоритм: служебной учёткой ищем пользователя по sAMAccountName, получаем DN,
 * затем выполняем bind с DN пользователя и его паролем — так пароль проверяет AD.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function ldap_auth_filter_escape(string $s): string
{
    return strtr($s, ['\\' => '\\5c', '*' => '\\2a', '(' => '\\28', ')' => '\\29', "\0" => '\\00']);
}

/**
 * Возвращает информацию о пользователе AD: dn, full_name, email, disabled.
 * null — пользователь не найден. Кидает исключение при проблемах связи.
 */
function ldap_auth_user_info(string $login): ?array
{
    $cfg = portal_ldap_config();
    $conn = @ldap_connect($cfg['host']);
    if (!$conn) {
        throw new RuntimeException('Не удалось подключиться к контроллеру домена.');
    }
    ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
    ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
    ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, 5);
    ldap_set_option($conn, LDAP_OPT_TIMELIMIT, 5);
    if (!@ldap_bind($conn, $cfg['user'], $cfg['pass'])) {
        ldap_close($conn);
        error_log('LDAP bind failed: ' . @ldap_error($conn));
        throw new RuntimeException('Служебная учётка LDAP недоступна.');
    }

    $filter = '(&(objectCategory=person)(sAMAccountName=' . ldap_auth_filter_escape($login) . '))';
    $res = @ldap_search($conn, $cfg['base_dn'], $filter, ['distinguishedName', 'displayName', 'mail', 'userAccountControl']);
    if (!$res) {
        ldap_close($conn);
        error_log('LDAP search failed: ' . @ldap_error($conn));
        throw new RuntimeException('Ошибка поиска в домене.');
    }
    $entries = ldap_get_entries($conn, $res);
    if ((int)$entries['count'] === 0) {
        ldap_close($conn);
        return null;
    }
    $e = $entries[0];
    $dn = (string)($e['distinguishedname'][0] ?? '');
    $uac = (int)($e['useraccountcontrol'][0] ?? 0);
    $info = [
        'dn'        => $dn,
        'full_name' => trim((string)($e['displayname'][0] ?? '')),
        'email'     => trim((string)($e['mail'][0] ?? '')),
        'disabled'  => ($uac & 2) === 2,
    ];
    ldap_close($conn);
    if ($dn === '') {
        return null;
    }
    return $info;
}

/** Привязка с паролем пользователя. */
function ldap_auth_check_password(array $info, string $password): bool
{
    if ($info['disabled'] || $password === '') {
        return false;
    }
    $cfg = portal_ldap_config();
    $conn = @ldap_connect($cfg['host']);
    if (!$conn) {
        return false;
    }
    ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
    ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
    ldap_set_option($conn, LDAP_OPT_NETWORK_TIMEOUT, 5);
    ldap_set_option($conn, LDAP_OPT_TIMELIMIT, 5);
    $ok = @ldap_bind($conn, $info['dn'], $password);
    if ($conn) {
        ldap_close($conn);
    }
    return $ok;
}
