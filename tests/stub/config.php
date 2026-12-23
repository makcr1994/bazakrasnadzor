<?php
// Тестовая заглушка config.php для smoke-пайплайна GitLab (v68.7).
// НЕ для продакшена: db() отдаёт SQLite в памяти с фикстурами,
// SMTP отключён, сессия и CSRF работают как на проде.
// Все функции обёрнуты в function_exists, чтобы не конфликтовать
// с реальными библиотеками (например, lib/site_settings.php).
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Krasnoyarsk');

$ADMIN_LOGINS = ['testadmin'];

if (!function_exists('auth_mode')) {
    function auth_mode(): string
    {
        return 'kerberos';
    }
}

if (!function_exists('db')) {
    function db(string $name = 'test'): PDO
    {
        static $pdo = null;
        if ($pdo !== null) {
            return $pdo;
        }
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // NOW() как в MySQL (используется в INSERT faq_answers)
        $pdo->sqliteCreateFunction('NOW', function () {
            return date('Y-m-d H:i:s');
        });
        $pdo->exec('CREATE TABLE faq (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            question TEXT NOT NULL,
            ip_question TEXT DEFAULT "",
            answer TEXT DEFAULT "",
            author_name TEXT DEFAULT "",
            ip_answer TEXT DEFAULT "",
            answered_at DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            views INTEGER DEFAULT 0
        )');
        $pdo->exec('CREATE TABLE faq_answers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            faq_id INTEGER NOT NULL,
            answer TEXT NOT NULL,
            author_name TEXT DEFAULT "",
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )');
        $pdo->exec('CREATE TABLE site_settings (`key` TEXT PRIMARY KEY, `value` TEXT)');
        // Фикстуры: один вопрос с готовым ответом
        $pdo->exec("INSERT INTO faq (question, answer, author_name, views) VALUES ('Тестовый вопрос из фикстуры смоука', '', '', 3)");
        $pdo->exec("INSERT INTO faq_answers (faq_id, answer, author_name) VALUES (1, 'Тестовый ответ из фикстуры', 'Тестовый Админ')");
        return $pdo;
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        global $ADMIN_LOGINS;
        $login = function_exists('current_login') ? current_login() : ($_SERVER['REMOTE_USER'] ?? '');
        return in_array($login, (array)$ADMIN_LOGINS, true);
    }
}

if (!function_exists('secure_session_start')) {
    function secure_session_start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
        }
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return (string)($_SESSION['csrf_token'] ?? '');
    }
}

if (!function_exists('csrf_valid')) {
    function csrf_valid($token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
    }
}

if (!function_exists('portal_smtp_config')) {
    function portal_smtp_config(): array
    {
        return ['host' => '', 'port' => 0, 'user' => '', 'password' => '', 'secure' => '', 'from' => 'test@example.local', 'from_name' => 'Smoke'];
    }
}
