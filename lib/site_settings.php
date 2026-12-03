<?php
/**
 * Хранилище настроек портала в основной БД (site_settings). Патч v41.
 * Пока таблица не создана миграцией, все значения откатываются к умолчанию —
 * сайт продолжает работать как раньше.
 *
 * Патч v42: добавлены общие помощники для «Настроек портала» (admin_settings.php).
 * Правило приоритета: значение из БД (если непустое) перекрывает значение из
 * config.php / client.ini. Пустое значение в БД = «использовать значение из файлов».
 */
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function site_settings_get(string $key, string $default = ''): string
{
    try {
        $pdo = db('test');
        $st = $pdo->prepare('SELECT `value` FROM `site_settings` WHERE `key` = ? LIMIT 1');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? $default : (string)$v;
    } catch (Throwable $e) {
        return $default;
    }
}

function site_settings_set(string $key, string $value): void
{
    $pdo = db('test');
    $st = $pdo->prepare(
        'INSERT INTO `site_settings` (`key`, `value`) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    );
    $st->execute([$key, $value]);
}

/** Целочисленная настройка с резервным значением. */
function site_settings_int(string $key, int $default): int
{
    $v = trim(site_settings_get($key, ''));
    if ($v === '' || !preg_match('/^-?\d+$/', $v)) {
        return $default;
    }
    return (int)$v;
}

/** Все сохранённые настройки одним запросом (для страницы настроек). */
function site_settings_all(): array
{
    try {
        $rows = db('test')->query('SELECT `key`, `value` FROM `site_settings`')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[(string)$r['key']] = (string)$r['value'];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/** Настройка из БД, а если там пусто — резервное значение. */
function portal_setting(string $key, string $fallback): string
{
    $v = trim(site_settings_get($key, ''));
    return $v !== '' ? $v : $fallback;
}

/**
 * LDAP-параметры с учётом админки: сначала site_settings (ldap_host, ldap_base_dn,
 * ldap_user, ldap_password), затем config.php (ldap_config(), пароль — LDAP_PASSWORD).
 */
function portal_ldap_config(): array
{
    if (function_exists('ldap_config')) {
        $fallback = ldap_config();
    } else {
        $fallback = ['host' => '', 'base_dn' => '', 'user' => '', 'pass' => ''];
    }
    return [
        'host'    => portal_setting('ldap_host',     (string)($fallback['host'] ?? '')),
        'base_dn' => portal_setting('ldap_base_dn',  (string)($fallback['base_dn'] ?? '')),
        'user'    => portal_setting('ldap_user',     (string)($fallback['user'] ?? '')),
        'pass'    => portal_setting('ldap_password', (string)($fallback['pass'] ?? '')),
    ];
}

/**
 * SMTP-параметры для почты о заявках на транспорт.
 * Приоритет: site_settings (smtp_host, smtp_port, smtp_secure, smtp_user,
 * smtp_from, smtp_from_name, smtp_password) → константы config.php.
 */
function portal_smtp_config(): array
{
    $secure = portal_setting('smtp_secure', defined('SMTP_SECURE') ? SMTP_SECURE : 'ssl');
    if (!in_array($secure, ['tls', 'ssl'], true)) {
        $secure = 'ssl';
    }
    return [
        'host'      => portal_setting('smtp_host',      defined('SMTP_HOST')      ? SMTP_HOST      : ''),
        'port'      => site_settings_int('smtp_port',   defined('SMTP_PORT')      ? SMTP_PORT      : 465),
        'secure'    => $secure,
        'user'      => portal_setting('smtp_user',      defined('SMTP_USER')      ? SMTP_USER      : ''),
        'from'      => portal_setting('smtp_from',      defined('MAIL_FROM')      ? MAIL_FROM      : ''),
        'from_name' => portal_setting('smtp_from_name', defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : ''),
        'password'  => portal_setting('smtp_password',  function_exists('smtp_password') ? smtp_password() : ''),
    ];
}

/** Пароль редактирования заявок на транспорт (кнопка «Редактировать»). */
function portal_edit_password(): string
{
    return portal_setting('transport_edit_password', function_exists('edit_password') ? edit_password() : '');
}

/**
 * Активный режим авторизации.
 *   kerberos — единый вход через домен (как сейчас);
 *   ldap     — форма входа, пароль проверяется LDAP-привязкой к AD;
 *   local    — локальные учётки из таблицы local_users (демонстрация/перенос).
 */
function auth_mode(): string
{
    $m = site_settings_get('auth_mode', 'kerberos');
    return in_array($m, ['kerberos', 'ldap', 'local'], true) ? $m : 'kerberos';
}
