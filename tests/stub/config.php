<?php
// Тестовая заглушка config.php для smoke-пайплайна GitLab (v68.11).
// НЕ для продакшена.
// База — файл SQLite рядом с заглушкой (php -S переживает запросы,
// а in-memory база сбрасывается на каждом запросе и POST-данные теряются).
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Krasnoyarsk');

$ADMIN_LOGINS = ['testadmin'];

if (!function_exists('db')) {
    function db(string $name = 'test'): PDO
    {
        static $pdo = null;
        if ($pdo !== null) {
            return $pdo;
        }
        $path = __DIR__ . '/smoke.sqlite';
        $fresh = !file_exists($path);
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // NOW() как в MySQL (используется в INSERT faq_answers)
        $pdo->sqliteCreateFunction('NOW', function () {
            return date('Y-m-d H:i:s');
        });
        if (!$fresh) {
            return $pdo;
        }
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

        // v70: таблицы тестирования (MySQL-совместимые определения для SQLite).
        $pdo->exec('CREATE TABLE quiz_questions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            mode TEXT NOT NULL,
            question_text TEXT NOT NULL,
            options_json TEXT NOT NULL,
            correct_index INTEGER NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME
        )');
        $pdo->exec('CREATE TABLE test_results (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            user_login TEXT NOT NULL DEFAULT "",
            correct_answers INTEGER NOT NULL,
            total_questions INTEGER NOT NULL,
            test_date DATETIME
        )');
        $pdo->exec('CREATE TABLE practice_test_results (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            full_name TEXT NOT NULL,
            user_login TEXT NOT NULL DEFAULT "",
            correct_answers INTEGER NOT NULL,
            total_questions INTEGER NOT NULL,
            test_date DATETIME
        )');
        $pdo->exec('CREATE TABLE quiz_answer_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            result_id INTEGER NOT NULL,
            user_login TEXT NOT NULL DEFAULT "",
            full_name TEXT NOT NULL,
            mode TEXT NOT NULL,
            test_date DATETIME,
            question_index INTEGER NOT NULL,
            question_text TEXT NOT NULL,
            selected_text TEXT NOT NULL,
            correct_text TEXT NOT NULL,
            is_correct INTEGER NOT NULL
        )');

        // Фикстуры вопросов: 3 официальных и 3 пробных.
        // В смоук-сценарии число вопросов уменьшено настройками ниже,
        // чтобы POST-прохождение теста укладывалось в фикстуры.
        $qq = $pdo->prepare('INSERT INTO quiz_questions (mode, question_text, options_json, correct_index, is_active, sort_order) VALUES (?, ?, ?, ?, 1, ?)');
        $qq->execute(['official', 'Смоук-вопрос 1?', '["Вариант А","Вариант Б"]', 0, 0]);
        $qq->execute(['official', 'Смоук-вопрос 2?', '["Вариант А","Вариант Б"]', 1, 1]);
        $qq->execute(['official', 'Смоук-вопрос 3?', '["Вариант А","Вариант Б"]', 0, 2]);
        $qq->execute(['practice', 'Смоук-пробный 1?', '["Да","Нет"]', 0, 0]);
        $qq->execute(['practice', 'Смоук-пробный 2?', '["Да","Нет"]', 1, 1]);
        $qq->execute(['practice', 'Смоук-пробный 3?', '["Да","Нет"]', 1, 2]);

        // Число вопросов для смоука — меньше реального (25 из банка не набирается).
        $pdo->exec("INSERT INTO site_settings (`key`, `value`) VALUES ('quiz_count_official', '3')");
        $pdo->exec("INSERT INTO site_settings (`key`, `value`) VALUES ('quiz_count_practice', '3')");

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
