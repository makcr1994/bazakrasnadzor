<?php
/*
 * Настройки портала — значения, которые раньше жили в конфигурационных файлах.
 * Только для администраторов. Патч v42.
 *
 * Правило приоритета: значение из БД (site_settings) перекрывает значение из
 * config.php / client.ini. Пустое значение в БД = «использовать значение из файлов».
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/site_settings.php';
require_once __DIR__ . '/lib/mail_profiles.php'; // v51: три почтовых профиля
require_once __DIR__ . '/lib/max_transport_client.php';

secure_session_start();

if (!is_admin()) {
    http_response_code(403);
    exit('Доступ только для администраторов портала.');
}

function ha(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/*
 * Реестр настраиваемых параметров.
 * type: text | password | int | select
 * fallback — значение из конфигурационных файлов (показывается как «из файлов»).
 */
$sections = [
    'ldap' => [
        'title' => 'LDAP и домен',
        'desc'  => 'Используются в режиме авторизации «Доменная учётная запись» (форма входа) и для ежедневного обновления кеша сотрудников. Пустое значение = параметр из config.php (переменные окружения LDAP_*).',
        'fields' => [
            ['key' => 'ldap_host',     'label' => 'Адрес контроллера домена (LDAP)', 'type' => 'text'],
            ['key' => 'ldap_base_dn',  'label' => 'Базовое DN для поиска сотрудников', 'type' => 'text'],
            ['key' => 'ldap_user',     'label' => 'Служебная учётная запись LDAP', 'type' => 'text'],
            ['key' => 'ldap_password', 'label' => 'Пароль служебной учётной записи', 'type' => 'password'],
        ],
    ],
    'quiz' => [
        'title' => 'Тестирование',
        'desc'  => 'Время и число вопросов для тестов. Внимание: тексты на странице раздела «Тестирование» упоминают конкретные значения — после изменения проверьте и при необходимости поправьте текст.',
        'fields' => [
            ['key' => 'quiz_seconds_official',  'label' => 'Время основного теста, секунд',      'type' => 'int', 'min' => 60,    'max' => 7200, 'fallback' => 600],
            ['key' => 'quiz_seconds_practice',  'label' => 'Время тренировочного теста, секунд', 'type' => 'int', 'min' => 60,    'max' => 7200, 'fallback' => 1500],
            ['key' => 'quiz_count_official',    'label' => 'Число вопросов основного теста',     'type' => 'int', 'min' => 5,     'max' => 50,   'fallback' => 10],
            ['key' => 'quiz_count_practice',    'label' => 'Число вопросов тренировочного теста','type' => 'int', 'min' => 5,     'max' => 50,   'fallback' => 25],
            ['key' => 'quiz_official_password_hash', 'label' => 'Пароль входа в основной тест',  'type' => 'password',
             'note' => 'Хранится как безопасный хеш (password_hash) — увидеть сохранённый пароль нельзя, только задать новый. Если поле пусто, действует прежний пароль (см. config.php).'],
        ],
    ],
    'max' => [
        'title' => 'Бот MAX (заявки на автотранспорт)',
        'desc'  => 'Перекрывают файл client.ini (prazdniki/transport-max/client.ini) и для сайта, и для cron-скрипта напоминаний. Неверные значения проявятся как ошибки отправки уведомлений о транспорте.',
        'fields' => [
            ['key' => 'max_base_url',           'label' => 'Адрес сервера бота MAX', 'type' => 'text'],
            ['key' => 'max_api_key',            'label' => 'API-ключ бота', 'type' => 'password'],
            ['key' => 'max_employee_id_secret', 'label' => 'Секрет хеширования сотрудников', 'type' => 'password',
             'note' => 'Если сменить его, сотрудники получат новые идентификаторы и потеряют уже настроенную привязку MAX — не меняйте без необходимости.'],
            ['key' => 'max_connect_timeout',    'label' => 'Ожидание соединения, секунд', 'type' => 'int', 'min' => 1, 'max' => 60,  'fallback' => 3],
            ['key' => 'max_timeout',            'label' => 'Ожидание ответа, секунд',     'type' => 'int', 'min' => 1, 'max' => 120, 'fallback' => 7],
        ],
    ],
    'mail' => [
        'title' => 'Почта (письма по заявкам на автотранспорт)',
        'scope' => 'transport',
        'desc'  => 'Используются при отправке писем о заявках на транспорт. Пустое значение = константы config.php; пароль — переменная окружения SMTP_PASSWORD. Это общая почта: она же по умолчанию работает для «Графика отпусков» и «Выдачи оборудования», пока там не заданы свои настройки.',
        'fields' => [
            ['key' => 'smtp_host',      'label' => 'Сервер SMTP', 'type' => 'text'],
            ['key' => 'smtp_port',      'label' => 'Порт SMTP',   'type' => 'int', 'min' => 1, 'max' => 65535, 'fallback' => 465],
            ['key' => 'smtp_secure',    'label' => 'Защита соединения', 'type' => 'select', 'options' => ['ssl', 'tls']],
            ['key' => 'smtp_user',      'label' => 'Логин отправителя', 'type' => 'text'],
            ['key' => 'smtp_from',      'label' => 'Адрес отправителя (From)', 'type' => 'text'],
            ['key' => 'smtp_from_name', 'label' => 'Имя отправителя', 'type' => 'text'],
            ['key' => 'smtp_password',  'label' => 'Пароль SMTP', 'type' => 'password'],
        ],
    ],
    'mail_vac' => [
        'title' => 'Почта — график отпусков',
        'scope' => 'vacation',
        'desc'  => 'Отдельный ящик отправки для уведомлений «Графика отпусков»: согласования руководителей, подтверждения ОК, напоминания об отпуске. Пустое значение = те же настройки, что у почты автотранспорта выше. Тестовое письмо отправляется по УЖЕ СОХРАНЁННЫМ настройкам — сначала нажмите «Сохранить настройки».',
        'fields' => [
            ['key' => 'vac_smtp_host',      'label' => 'Сервер SMTP', 'type' => 'text'],
            ['key' => 'vac_smtp_port',      'label' => 'Порт SMTP',   'type' => 'int', 'min' => 1, 'max' => 65535, 'fallback' => 465],
            ['key' => 'vac_smtp_secure',    'label' => 'Защита соединения', 'type' => 'select', 'options' => ['', 'ssl', 'tls'],
             'note' => '«— как у автотранспорта —» наследует общий профиль; выбранный вариант (ssl/tls) фиксируется явно.'],
            ['key' => 'vac_smtp_user',      'label' => 'Логин отправителя', 'type' => 'text'],
            ['key' => 'vac_smtp_from',      'label' => 'Адрес отправителя (From)', 'type' => 'text'],
            ['key' => 'vac_smtp_from_name', 'label' => 'Имя отправителя', 'type' => 'text'],
            ['key' => 'vac_smtp_password',  'label' => 'Пароль SMTP', 'type' => 'password',
             'note' => 'Пусто = тот же пароль, что в общих почтовых настройках.'],
        ],
    ],
    'mail_eq' => [
        'title' => 'Почта — выдача оборудования',
        'scope' => 'equipment',
        'desc'  => 'Отдельный ящик отправки для писем «Выдачи оборудования»: о выдаче, возврате и напоминания о неподтверждённой выдаче. Пустое значение = те же настройки, что у почты автотранспорта выше. Тестовое письмо отправляется по УЖЕ СОХРАНЁННЫМ настройкам — сначала нажмите «Сохранить настройки».',
        'fields' => [
            ['key' => 'eq_smtp_host',      'label' => 'Сервер SMTP', 'type' => 'text'],
            ['key' => 'eq_smtp_port',      'label' => 'Порт SMTP',   'type' => 'int', 'min' => 1, 'max' => 65535, 'fallback' => 465],
            ['key' => 'eq_smtp_secure',    'label' => 'Защита соединения', 'type' => 'select', 'options' => ['', 'ssl', 'tls'],
             'note' => '«— как у автотранспорта —» наследует общий профиль; выбранный вариант (ssl/tls) фиксируется явно.'],
            ['key' => 'eq_smtp_user',      'label' => 'Логин отправителя', 'type' => 'text'],
            ['key' => 'eq_smtp_from',      'label' => 'Адрес отправителя (From)', 'type' => 'text'],
            ['key' => 'eq_smtp_from_name', 'label' => 'Имя отправителя', 'type' => 'text'],
            ['key' => 'eq_smtp_password',  'label' => 'Пароль SMTP', 'type' => 'password',
             'note' => 'Пусто = тот же пароль, что в общих почтовых настройках.'],
        ],
    ],
    'misc' => [
        'title' => 'Прочее',
        'desc'  => '',
        'fields' => [
            ['key' => 'qa_notify_email', 'label' => 'E-mail уведомлений о новых вопросах',
             'type' => 'text',
             'note' => 'Адрес, на который придёт письмо при появлении нового вопроса на доске «Анонимные вопросы». Пусто = уведомления выключены.'],
            ['key' => 'transport_edit_password', 'label' => 'Пароль редактирования заявок на транспорт',
             'type' => 'password', 'note' => 'Пароль, который просят при кнопке «Редактировать» на странице журнала заявок. Пусто в настройках = значение из config.php.'],
        ],
    ],
];

$messages = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $messages[] = ['t' => 'err', 'm' => 'Недействительный CSRF-токен. Обновите страницу.'];
    } elseif ($action === 'save_settings') {
        try {
            foreach ($sections as $section) {
                foreach ($section['fields'] as $field) {
                    $key = $field['key'];
                    if (!array_key_exists($key, $_POST) && empty($_POST[$key . '__clear'])) {
                        continue;
                    }
                    $raw = (string)($_POST[$key] ?? '');

                    if ($field['type'] === 'password') {
                        if (!empty($_POST[$key . '__clear'])) {
                            site_settings_set($key, '');
                            $messages[] = ['t' => 'ok', 'm' => '«' . ha($field['label']) . '» сброшен на значение из конфигурационных файлов.'];
                        } elseif (trim($raw) !== '') {
                            if ($key === 'quiz_official_password_hash') {
                                site_settings_set($key, password_hash(trim($raw), PASSWORD_DEFAULT));
                            } else {
                                site_settings_set($key, trim($raw));
                            }
                            $messages[] = ['t' => 'ok', 'm' => '«' . ha($field['label']) . '» обновлён.'];
                        }
                        // Пустое поле без галочки — значение не меняли.
                    } elseif ($field['type'] === 'int') {
                        $v = trim($raw);
                        if ($v === '') {
                            site_settings_set($key, '');
                            continue;
                        }
                        if (!preg_match('/^\d+$/', $v)) {
                            $messages[] = ['t' => 'err', 'm' => '«' . ha($field['label']) . '»: должно быть целое число.'];
                            continue;
                        }
                        $n = (int)$v;
                        if ($n < (int)($field['min'] ?? 1) || $n > (int)($field['max'] ?? 999999)) {
                            $messages[] = ['t' => 'err', 'm' => '«' . ha($field['label']) . '»: допустимо от ' . (int)$field['min'] . ' до ' . (int)$field['max'] . '.'];
                            continue;
                        }
                        site_settings_set($key, $v);
                    } elseif ($field['type'] === 'select') {
                        $v = trim($raw);
                        if (in_array($v, $field['options'], true)) {
                            site_settings_set($key, $v);
                        } else {
                            $messages[] = ['t' => 'err', 'm' => '«' . ha($field['label']) . '»: недопустимое значение.'];
                        }
                    } else {
                        site_settings_set($key, trim($raw));
                    }
                }
            }
            $messages[] = ['t' => 'ok', 'm' => 'Настройки сохранены. Часть значений действует сразу, cron-скрипты подхватят их при следующем запуске.'];
        } catch (Throwable $e) {
            $messages[] = ['t' => 'err', 'm' => 'Ошибка сохранения в базу данных. Проверьте, что миграция v41 выполнена.'];
        }
    } elseif ($action === 'test_ldap') {
        try {
            $cfg = portal_ldap_config();
            $conn = @ldap_connect($cfg['host']);
            if (!$conn) {
                throw new RuntimeException('Не удалось создать подключение.');
            }
            ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
            if (@ldap_bind($conn, $cfg['user'], $cfg['pass'])) {
                $messages[] = ['t' => 'ok', 'm' => 'LDAP-подключение с текущими параметрами работает.'];
            } else {
                $messages[] = ['t' => 'err', 'm' => 'Привязка не удалась: ' . @ldap_error($conn)];
            }
            ldap_close($conn);
        } catch (Throwable $e) {
            $messages[] = ['t' => 'err', 'm' => 'Ошибка проверки LDAP: ' . ha($e->getMessage())];
        }
    } elseif (strpos($action, 'test_mail_') === 0) {
        // v51: тестовая отправка почтового профиля (transport | vacation | equipment)
        $scope  = substr($action, strlen('test_mail_'));
        $titles = ['transport' => 'автотранспорт', 'vacation' => 'график отпусков', 'equipment' => 'выдача оборудования'];
        if (!isset($titles[$scope])) {
            $messages[] = ['t' => 'err', 'm' => 'Неизвестный почтовый профиль.'];
        } else {
            $to = trim((string)($_POST['test_to_' . $scope] ?? ''));
            try {
                $res = mail_profile_test($scope, $to);
                $messages[] = [
                    't' => $res['ok'] ? 'ok' : 'err',
                    'm' => 'Почта («' . $titles[$scope] . '»): ' . ha($res['msg']),
                ];
            } catch (Throwable $e) {
                $messages[] = ['t' => 'err', 'm' => 'Ошибка тестовой отправки: ' . ha($e->getMessage())];
            }
        }
    }
}

/*
 * Текущие эффективные значения для отображения.
 */
$ldapEffective = portal_ldap_config();
$smtpEffective = portal_smtp_config();
$vacEffective  = mail_profile('vacation');  // v51
$eqEffective   = mail_profile('equipment'); // v51
$maxFallback   = [];
try {
    $maxFallback = maxTransportConfig();
} catch (Throwable $e) {
    $maxFallback = [];
}
$overrides = site_settings_all();

$fieldValue = function (array $field) use ($ldapEffective, $smtpEffective, $maxFallback, $overrides): string {
    switch ($field['key']) {
        case 'ldap_host':     return $ldapEffective['host'];
        case 'ldap_base_dn':  return $ldapEffective['base_dn'];
        case 'ldap_user':     return $ldapEffective['user'];
        case 'smtp_host':     return $smtpEffective['host'];
        case 'smtp_port':     return (string)$smtpEffective['port'];
        case 'smtp_secure':   return $smtpEffective['secure'];
        case 'smtp_user':     return $smtpEffective['user'];
        case 'smtp_from':     return $smtpEffective['from'];
        case 'smtp_from_name':return $smtpEffective['from_name'];
        // v51: почтовые профили отпусков и оборудования — показываем эффективные значения
        case 'vac_smtp_host':      return (string)$vacEffective['host'];
        case 'vac_smtp_port':      return (string)$vacEffective['port'];
        case 'vac_smtp_secure':    return (string)$vacEffective['secure'];
        case 'vac_smtp_user':      return (string)$vacEffective['user'];
        case 'vac_smtp_from':      return (string)$vacEffective['from'];
        case 'vac_smtp_from_name': return (string)$vacEffective['from_name'];
        case 'eq_smtp_host':      return (string)$eqEffective['host'];
        case 'eq_smtp_port':      return (string)$eqEffective['port'];
        case 'eq_smtp_secure':    return (string)$eqEffective['secure'];
        case 'eq_smtp_user':      return (string)$eqEffective['user'];
        case 'eq_smtp_from':      return (string)$eqEffective['from'];
        case 'eq_smtp_from_name': return (string)$eqEffective['from_name'];
        case 'max_base_url':  return (string)($maxFallback['base_url'] ?? '');
        case 'max_connect_timeout': return (string)($maxFallback['connect_timeout'] ?? 3);
        case 'max_timeout':   return (string)($maxFallback['timeout'] ?? 7);
    }
    if ($field['type'] === 'int') {
        return (string)site_settings_int($field['key'], (int)($field['fallback'] ?? 0));
    }
    if (isset($overrides[$field['key']])) {
        return $overrides[$field['key']];
    }
    return '';
};

$csrf = csrf_token();
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Настройки портала</title>
<style>
    body { margin:0; background:#f2f4f8; font-family:"Segoe UI",Arial,sans-serif; color:#1c2733; }
    .wrap { max-width:860px; margin:30px auto; padding:0 16px; }
    .card { background:#fff; border-radius:12px; box-shadow:0 4px 18px rgba(20,40,70,.08);
            padding:24px 26px; margin-bottom:20px; }
    h1 { font-size:1.3rem; margin:0 0 4px; }
    h2 { font-size:1.05rem; margin:0 0 12px; }
    .muted { color:#5b6b7c; font-size:.85rem; }
    .msg { border-radius:8px; padding:10px 12px; font-size:.85rem; margin-bottom:10px; }
    .ok  { background:#e8f6ec; color:#20713a; }
    .err { background:#fdecec; color:#a33; }
    label { display:block; font-size:.8rem; color:#5b6b7c; margin:10px 0 4px; }
    input[type=text], input[type=password], select { width:100%; box-sizing:border-box; padding:8px 10px;
            font-size:.9rem; border:1px solid #c9d4e0; border-radius:8px; }
    button { margin-top:10px; padding:8px 18px; border:0; border-radius:8px;
             background:#2e6fd0; color:#fff; font-size:.88rem; cursor:pointer; }
    button.ghost { background:#eef2f8; color:#2e6fd0; }
    .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.72rem; }
    .b-on  { background:#e8f6ec; color:#20713a; }
    .b-off { background:#f2f4f8; color:#5b6b7c; }
    .note { color:#5b6b7c; font-size:.78rem; margin-top:4px; }
    .clear-row { margin-top:6px; font-size:.8rem; color:#5b6b7c; }
    .field { margin-bottom:14px; }
    .warn { background:#fff7e6; border-radius:8px; padding:10px 12px; font-size:.82rem; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Настройки портала</h1>
    <p class="muted">Текущий пользователь: <?= ha($currentUser['full_name'] ?? $currentLogin) ?> ·
       <a href="/admin.php">← админ-панель</a> · <a href="/admin_auth.php">авторизация</a></p>

    <?php foreach ($messages as $m): ?>
        <p class="msg <?= $m['t'] === 'ok' ? 'ok' : 'err' ?>"><?= $m['m'] ?></p>
    <?php endforeach; ?>

    <div class="card">
        <h2>Режим авторизации и билеты Kerberos</h2>
        <p class="muted">
            Текущий режим: <b><?= ha(auth_mode()) ?></b> — меняется на странице
            <a href="/admin_auth.php">«Авторизация»</a>.<br>
            Сменить сам доменный пароль служебной учётной записи Kerberos (билет/keytab)
            через админку нельзя: пароль живёт в Active Directory, а файл keytab — на сервере
            (/etc/apache2/portal.keytab) и обновляется утилитой ktpass. В режиме
            «Доменная учётная запись» keytab не нужен — достаточно параметров LDAP ниже.
        </p>
        <p class="muted">
            Параметры баз данных намеренно не редактируются через админку: без подключения
            к базе настройки прочитать нельзя. Они задаются в config.php и переменных
            окружения Apache.
        </p>
    </div>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= ha($csrf) ?>">
        <input type="hidden" name="action" value="save_settings">

        <?php foreach ($sections as $section): ?>
            <div class="card">
                <h2><?= ha($section['title']) ?></h2>
                <?php if ($section['desc'] !== ''): ?>
                    <p class="muted"><?= ha($section['desc']) ?></p>
                <?php endif; ?>
                <?php foreach ($section['fields'] as $field): ?>
                    <?php $key = $field['key']; $val = $fieldValue($field); ?>
                    <div class="field">
                        <label for="f-<?= ha($key) ?>"><?= ha($field['label']) ?>
                            <?php if ($field['type'] === 'password'): ?>
                                <?php if (trim((string)($overrides[$key] ?? '')) !== ''): ?>
                                    <span class="badge b-on">задано в настройках</span>
                                <?php else: ?>
                                    <span class="badge b-off">из файлов</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php if (trim((string)($overrides[$key] ?? '')) !== ''): ?>
                                    <span class="badge b-on">из настроек</span>
                                <?php else: ?>
                                    <span class="badge b-off">из файлов</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </label>
                        <?php if ($field['type'] === 'password'): ?>
                            <input type="password" id="f-<?= ha($key) ?>" name="<?= ha($key) ?>"
                                   autocomplete="new-password" placeholder="оставьте пустым, чтобы не менять">
                            <div class="clear-row">
                                <label style="margin:0; display:inline;"><input type="checkbox"
                                       name="<?= ha($key) ?>__clear" value="1" style="width:auto;">
                                       сбросить на значение из конфигурационных файлов</label>
                            </div>
                        <?php elseif ($field['type'] === 'int'): ?>
                            <input type="number" id="f-<?= ha($key) ?>" name="<?= ha($key) ?>"
                                   value="<?= ha($val) ?>" min="<?= (int)$field['min'] ?>" max="<?= (int)$field['max'] ?>">
                        <?php elseif ($field['type'] === 'select'): ?>
                            <select id="f-<?= ha($key) ?>" name="<?= ha($key) ?>">
                                <?php foreach ($field['options'] as $opt): ?>
                                    <option value="<?= ha($opt) ?>" <?= $val === $opt ? 'selected' : '' ?>><?=
                                        $opt === ''
                                            ? (strpos($key, 'smtp_') === 0 ? '— как в config.php —' : '— как у автотранспорта —')
                                            : ha($opt)
                                    ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" id="f-<?= ha($key) ?>" name="<?= ha($key) ?>" value="<?= ha($val) ?>">
                        <?php endif; ?>
                        <?php if (!empty($field['note'])): ?>
                            <div class="note"><?= ha($field['note']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($section['title'] === 'LDAP и домен'): ?>
                    <button type="submit" name="action" value="test_ldap" class="ghost">Проверить LDAP-подключение</button>
                <?php endif; ?>
                <?php if (!empty($section['scope'])): // v51: тестовая отправка почты ?>
                    <label for="test-to-<?= ha($section['scope']) ?>" style="margin-top:16px;">Адрес для тестового письма</label>
                    <input type="text" id="test-to-<?= ha($section['scope']) ?>" name="test_to_<?= ha($section['scope']) ?>"
                           placeholder="напр. ivanov@krasnadzor.ru">
                    <button type="submit" name="action" value="test_mail_<?= ha($section['scope']) ?>" class="ghost">
                        Отправить тестовое письмо</button>
                    <div class="note">Письмо уйдёт с уже сохранёнными настройками — сначала «Сохранить настройки», затем тест.</div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <div class="card">
            <p class="warn">Значение из поля применяется после нажатия кнопки ниже. Пустое поле
               (кроме пароля) сбрасывает параметр на значение из конфигурационных файлов.</p>
            <button type="submit" onclick="return confirm('Сохранить все настройки?');">Сохранить настройки</button>
        </div>
    </form>
</div>
</body>
</html>
