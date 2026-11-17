<?php
declare(strict_types=1);

/*
 * Единая конфигурация портала «База знаний».
 *
 * Файл закрыт от прямого доступа из браузера через .htaccess (входит в архив).
 * Подключать: require_once __DIR__ . '/config.php';
 *
 * ВАЖНО: значения по умолчанию — те же пароли, что были в старом коде,
 * оставлены ТОЛЬКО чтобы сайт продолжил работать сразу после замены файлов.
 * Обязательно:
 *   1) смените пароли (БД, LDAP, SMTP);
 *   2) обновите их здесь или задайте через переменные окружения —
 *      в Apache это делается директивой SetEnv (пример в INSTRUCTION.md).
 * Переменные окружения имеют приоритет над значениями по умолчанию.
 */

function env_or(string $name, string $fallback): string
{
    foreach ([
        getenv($name),
        $_SERVER[$name] ?? null,   // для SetEnv в Apache
    ] as $value) {
        if ($value !== null && $value !== false && trim((string)$value) !== '') {
            return trim((string)$value);
        }
    }
    return $fallback;
}

/* ==================== Базы данных ==================== */

function db(string $name): PDO
{
    static $configs = [
        // Раздел «Тестирование» (результаты), доска вопросов, календарь, стикеры
        'test' => [
            'host' => 'DB_TEST_HOST',           'name' => 'DB_TEST_NAME',
            'user' => 'DB_TEST_USER',           'pass' => 'DB_TEST_PASSWORD',
            'def_host' => 'localhost',          'def_name' => 'Test',
            'def_user' => 'ЗАДАЙТЕ_ПОЛЬЗОВАТЕЛЯ_БД',          'def_pass' => 'ЗАДАЙТЕ_ПАРОЛЬ_БД',
        ],
        // Журнал отсутствия (sotrudniki.php)
        'sotrudniki' => [
            'host' => 'DB_SOTRUDNIKI_HOST',     'name' => 'DB_SOTRUDNIKI_NAME',
            'user' => 'DB_SOTRUDNIKI_USER',     'pass' => 'DB_SOTRUDNIKI_PASSWORD',
            'def_host' => 'localhost',          'def_name' => 'sotrudniki',
            'def_user' => 'ЗАДАЙТЕ_ПОЛЬЗОВАТЕЛЯ_БД',          'def_pass' => 'ЗАДАЙТЕ_ПАРОЛЬ_БД',
        ],
        // Уведомления на главной (index.php, admin.php)
        'admin_notification' => [
            'host' => 'DB_NOTIF_HOST',          'name' => 'DB_NOTIF_NAME',
            'user' => 'DB_NOTIF_USER',          'pass' => 'DB_NOTIF_PASSWORD',
            'def_host' => 'localhost',          'def_name' => 'admin_notification',
            'def_user' => 'ЗАДАЙТЕ_ПОЛЬЗОВАТЕЛЯ_БД',           'def_pass' => 'ЗАДАЙТЕ_ПАРОЛЬ_БД',
        ],
        // Таблица ФГИС РОТ (excel.php)
        'excel_app' => [
            'host' => 'DB_EXCEL_HOST',          'name' => 'DB_EXCEL_NAME',
            'user' => 'DB_EXCEL_USER',          'pass' => 'DB_EXCEL_PASSWORD',
            'def_host' => 'localhost',          'def_name' => 'excel_app',
            'def_user' => 'ЗАДАЙТЕ_ПОЛЬЗОВАТЕЛЯ_БД',               'def_pass' => 'ЗАДАЙТЕ_ПАРОЛЬ_БД',
        ],
        // Заявки на автотранспорт (baza.php, transport-max)
        'transport_requests' => [
            'host' => 'DB_TRANSPORT_HOST',      'name' => 'DB_TRANSPORT_NAME',
            'user' => 'DB_TRANSPORT_USER',      'pass' => 'DB_TRANSPORT_PASSWORD',
            'def_host' => 'localhost',          'def_name' => 'transport_requests',
            'def_user' => 'ЗАДАЙТЕ_ПОЛЬЗОВАТЕЛЯ_БД',           'def_pass' => 'ЗАДАЙТЕ_ПАРОЛЬ_БД',
        ],
    ];

    if (!isset($configs[$name])) {
        throw new InvalidArgumentException("Неизвестная база: {$name}");
    }

    $c = $configs[$name];
    return new PDO(
        "mysql:host=" . env_or($c['host'], $c['def_host']) .
        ";dbname=" . env_or($c['name'], $c['def_name']) .
        ";charset=utf8mb4",
        env_or($c['user'], $c['def_user']),
        env_or($c['pass'], $c['def_pass']),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

/* ==================== Почта (для baza.php) ==================== */

const SMTP_HOST      = 'smtp.yandex.ru';
const SMTP_PORT      = 465;                     // 587 для TLS, 465 для SSL
const SMTP_SECURE    = 'ssl';                   // 'tls' или 'ssl'
const SMTP_USER      = 'artishev-yv@krasnadzor.ru';
const MAIL_FROM      = 'artishev-yv@krasnadzor.ru';
const MAIL_FROM_NAME = 'Отдел автоматизации';

// Пароль SMTP задаётся переменной окружения SMTP_PASSWORD (SetEnv в Apache).
// По умолчанию — прежнее значение из baza.php, обязательно смените его.
function smtp_password(): string
{
    return env_or('SMTP_PASSWORD', 'ЗАДАЙТЕ_ЗНАЧЕНИЕ_ЧЕРЕЗ_ОКРУЖЕНИЕ');
}

/* ==================== LDAP ==================== */

// Возвращает [host, base_dn, user, pass]. Пароль задаётся окружением LDAP_PASSWORD.
function ldap_config(): array
{
    return [
        'host'    => env_or('LDAP_HOST', 'ЗАДАЙТЕ_ЗНАЧЕНИЕ_ЧЕРЕЗ_ОКРУЖЕНИЕ'),
        'base_dn' => env_or('LDAP_BASE_DN', 'ЗАДАЙТЕ_ЗНАЧЕНИЕ_ЧЕРЕЗ_ОКРУЖЕНИЕ'),
        'user'    => env_or('LDAP_USER', 'ЗАДАЙТЕ_ЗНАЧЕНИЕ_ЧЕРЕЗ_ОКРУЖЕНИЕ'),
        'pass'    => env_or('LDAP_PASSWORD', 'ЗАДАЙТЕ_ЗНАЧЕНИЕ_ЧЕРЕЗ_ОКРУЖЕНИЕ'),
    ];
}

/* ==================== Администраторы ==================== */

/*
 * Единый список администраторов портала (используется admin.php, header.php,
 * announcements.php, excel.php). Логины сравниваются без учёта регистра.
 * Раньше списки дублировались в четырёх файлах и расходились — теперь он один.
 */
$ADMIN_LOGINS = [
    'макс',
    'львов',
    'савков',
    'симендеева',
    // 'ростовцев',   // раскомментируйте при необходимости
];

function is_admin(): bool
{
    global $currentLogin, $ADMIN_LOGINS;
    $login = mb_strtolower(trim((string)$currentLogin), 'UTF-8');
    if ($login === '') {
        return false;
    }
    return in_array($login, $ADMIN_LOGINS, true);
}

/* ==================== CSRF ==================== */

function secure_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'httponly' => true,
            'secure'   => $secureCookie,
            'samesite' => 'Strict',
        ]);
    } else {
        session_set_cookie_params(0, '/', '', $secureCookie, true);
    }
    session_start();
}

function csrf_token(): string
{
    secure_session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

function csrf_valid(?string $token): bool
{
    secure_session_start();
    $session = (string)($_SESSION['csrf_token'] ?? '');
    return $session !== '' && $token !== null && $token !== ''
        && hash_equals($session, (string)$token);
}

/* ==================== Пароль основного теста ==================== */

// Хеш SHA-256 задаётся переменной окружения QUIZ_OFFICIAL_PASSWORD_SHA256.
// Пока не задан — действует прежний пароль (123456). Смените его!
function quiz_expected_password_hash(): string
{
    return strtolower(env_or(
        'QUIZ_OFFICIAL_PASSWORD_SHA256',
        'ЗАДАЙТЕ_SHA256_ОТ_НОВОГО_ПАРОЛЯ'
    ));
}

/* ==================== Прочее ==================== */

// Пароль редактирования/удаления заявок на автотранспорт (baza.php).
// Задайте переменной окружения EDIT_PASSWORD и смените значение по умолчанию.
function edit_password(): string
{
    return env_or('EDIT_PASSWORD', 'ЗАДАЙТЕ_ЗНАЧЕНИЕ_ЧЕРЕЗ_ОКРУЖЕНИЕ');
}
