<?php
/**
 * Модуль «Анонимные опросы» — bootstrap: сессия, БД, CSRF, права, время.
 * Конвенции baza1: PHP 7.3, без composer, prepared statements.
 *
 * v77: интеграция с сайтом. На проде config.php автопрепендится, поэтому:
 *  - сессия: secure_session_start() сайта (fallback — собственная, для смоука);
 *  - логин: $currentLogin сайта (fallback — REMOTE_USER, затем смоук-переменная);
 *  - админы: $ADMIN_LOGINS сайта (fallback — ключ admins конфига модуля).
 */

if (!defined('POLLS_BOOTSTRAP')) {
    define('POLLS_BOOTSTRAP', 1);

    error_reporting(E_ALL);
    if (function_exists('mb_internal_encoding')) { mb_internal_encoding('UTF-8'); }

    $cfgFile = __DIR__ . '/config_polls.php';
    if (!is_file($cfgFile)) { $cfgFile = __DIR__ . '/config.example.php'; }
    $POLLS_CFG = require $cfgFile;
    if (!is_array($POLLS_CFG)) { http_response_code(500); exit('Ошибка конфигурации модуля опросов.'); }

    if (session_status() === PHP_SESSION_NONE) {
        if (function_exists('secure_session_start')) {
            secure_session_start(); // прод: общая сессия сайта (config.php уже подключён автопрепендом)
        } else {
            session_name($POLLS_CFG['session_name'] ?: 'BZSESSID');
            session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
            @session_start();
        }
    }
}

function poll_cfg($k, $d = null) {
    global $POLLS_CFG;
    return array_key_exists($k, $POLLS_CFG) ? $POLLS_CFG[$k] : $d;
}

function poll_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = poll_cfg('db');
        if (!empty($c['sqlite_file'])) {
            $pdo = new PDO('sqlite:' . $c['sqlite_file']);
        } else {
            $pdo = new PDO($c['dsn'], $c['user'], $c['pass']);
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }
    return $pdo;
}

/** Подготовленный запрос. */
function poll_q(string $sql, array $params = []): PDOStatement {
    $st = poll_db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** Нормализация логина: trim, нижний регистр, «user@REALM» → «user» (как у сайта). */
function poll_migrate(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    // v79.2: блоки миграций выполняются независимо (v79.1-bug: гуард v78_enum делал return до v79-блока).
    if (poll_db()->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { return; }
    // v78: расширение enum show_results (+creator)
    try {
        $row = poll_q("SELECT value FROM poll_settings WHERE k = 'v78_enum'")->fetch();
        if (!$row) {
            poll_q("ALTER TABLE polls MODIFY show_results ENUM('after_vote','after_close','creator') NOT NULL DEFAULT 'after_vote'");
            poll_q("INSERT INTO poll_settings (k, value) VALUES ('v78_enum', '1')");
            error_log('[polls] v78: show_results enum extended (creator)');
        }
    } catch (Throwable $ex) {
        error_log('[polls] v78 migrate: ' . $ex->getMessage());
    }
    // v79: вопросы опроса (poll_questions + question_id)
    try {
        $row = poll_q("SELECT value FROM poll_settings WHERE k = 'v79_questions'")->fetch();
        if (!$row) {
            poll_q("CREATE TABLE IF NOT EXISTS poll_questions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                poll_id INT UNSIGNED NOT NULL,
                title VARCHAR(255) NOT NULL,
                poll_type ENUM('single','multi') NOT NULL DEFAULT 'single',
                max_choices INT UNSIGNED NULL,
                allow_other TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                INDEX idx_questions_poll (poll_id, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            poll_q("ALTER TABLE poll_options ADD COLUMN question_id INT UNSIGNED NOT NULL DEFAULT 0");
            poll_q("ALTER TABLE poll_votes ADD COLUMN question_id INT UNSIGNED NOT NULL DEFAULT 0");
            poll_q("INSERT INTO poll_questions (poll_id, title, poll_type, max_choices, allow_other, sort_order)
                SELECT id, title, poll_type, max_choices, allow_other, 0 FROM polls");
            poll_q("UPDATE poll_options o JOIN poll_questions q ON q.poll_id = o.poll_id AND q.sort_order = 0 SET o.question_id = q.id");
            poll_q("UPDATE poll_votes v JOIN poll_options o ON o.id = v.option_id SET v.question_id = o.question_id");
            poll_q("INSERT INTO poll_settings (k, value) VALUES ('v79_questions', '1')");
            error_log('[polls] v79: questions migration done');
        }
    } catch (Throwable $ex) {
        error_log('[polls] v79 migrate: ' . $ex->getMessage());
    }
}

function poll_norm_login(string $s): string {
    $s = trim($s);
    $at = strpos($s, '@');
    if ($at !== false) { $s = substr($s, 0, $at); }
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** Текущий пользователь: логин сайта ($currentLogin) → REMOTE_USER → смоук. */
function current_user(): string {
    global $currentLogin;
    $u = isset($currentLogin) && is_string($currentLogin) ? poll_norm_login($currentLogin) : '';
    if ($u === '') {
        $u = isset($_SERVER['REMOTE_USER']) ? poll_norm_login((string)$_SERVER['REMOTE_USER']) : '';
    }
    if ($u === '') {
        $envUser = getenv('POLLS_SMOKE_USER');
        if ($envUser !== false && $envUser !== '') { return (string)$envUser; }
    }
    if ($u === '' && poll_cfg('smoke_user')) { $u = (string)poll_cfg('smoke_user'); }
    return $u;
}

function require_user(): string {
    $u = current_user();
    if ($u === '') { header('Location: ' . poll_cfg('login_url', '/')); exit; }
    return $u;
}

/** Полное имя текущего пользователя сайта (для подписи создателя), если доступно. */
function site_full_name(): string {
    global $currentUser;
    if (isset($currentUser) && is_array($currentUser)) {
        $n = (string)($currentUser['full_name'] ?? '');
        return trim($n);
    }
    return '';
}

/** Отображение создателя: ФИО, если это текущий пользователь сайта, иначе сохранённое значение. */
function creator_label(string $saved): string {
    if (trim($saved) === '') { return '—'; }
    if (poll_norm_login($saved) === poll_norm_login(current_user())) {
        $fn = site_full_name();
        if ($fn !== '') { return $fn; }
    }
    return $saved;
}

/** Хеш логина для poll_voters (соль из config.secret). Сам логин в БД не попадает. */
function login_hash(string $user): string {
    return hash_hmac('sha256', $user, (string)poll_cfg('secret', 'change-me'));
}

function poll_csrf_token(): string {
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return (string)$_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . poll_csrf_token() . '">'; }
function poll_csrf_field(): string { return csrf_field(); }
function csrf_check(): void {
    $t = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    if ($t === '' || !hash_equals(poll_csrf_token(), $t)) { http_response_code(403); exit('CSRF-проверка не пройдена.'); }
}

/** Администратор модуля: приоритет — список $ADMIN_LOGINS сайта, fallback — конфиг модуля. */
function poll_is_admin(string $user = ''): bool {
    $u = $user !== '' ? poll_norm_login($user) : current_user();
    if ($u === '') { return false; }
    global $ADMIN_LOGINS;
    if (is_array($ADMIN_LOGINS) && $ADMIN_LOGINS !== []) {
        foreach ($ADMIN_LOGINS as $a) {
            if (poll_norm_login((string)$a) === $u) { return true; }
        }
        return false;
    }
    foreach ((array)poll_cfg('admins', []) as $a) {
        if (poll_norm_login((string)$a) === $u) { return true; }
    }
    return false;
}

function creator_mode(): string {
    $r = poll_q("SELECT value FROM poll_settings WHERE k = 'creator_mode'")->fetch();
    return $r && $r['value'] === 'all' ? 'all' : 'admins';
}
function can_create(): bool { return creator_mode() === 'all' || poll_is_admin(); }

/** Текущее время как строка 'Y-m-d H:i:s' в таймзоне модуля (сравнение строками, не strtotime). */
function now_s(): string { return (new DateTime('now', poll_tz()))->format('Y-m-d H:i:s'); }

function poll_tz(): DateTimeZone {
    static $tzObj = null;
    if ($tzObj === null) {
        $tzObj = new DateTimeZone('UTC');
        foreach ([(string)poll_cfg('timezone', ''), 'Asia/Krasnoyarsk', date_default_timezone_get()] as $c) {
            if ($c === '') { continue; }
            try { $tzObj = new DateTimeZone($c); break; } catch (Throwable $e) { error_log('[polls] bad timezone, fallback: '.$c); }
        }
    }
    return $tzObj;
}

/** Парсинг ввода дедлайна (datetime-local, дд.мм.гггг) → 'Y-m-d H:i:s'. null если не распознано. */
function parse_dt_local(?string $s): ?string {
    $s = trim((string)$s);
    if ($s === '') { return null; }
    foreach (['Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd.m.Y H:i', 'd.m.Y'] as $fmt) {
        $d = DateTime::createFromFormat($fmt, $s, poll_tz());
        if ($d !== false && $d->format($fmt) === $s) { return $d->format('Y-m-d H:i:s'); }
    }
    return null;
}

function fmt_dt(?string $s): string {
    if (!$s) { return ''; }
    $d = DateTime::createFromFormat('Y-m-d H:i:s', (string)$s);
    return $d ? $d->format('d.m.Y H:i') : '';
}

function days_left(?string $deadline): ?int {
    if (!$deadline) { return null; }
    $end = DateTime::createFromFormat('Y-m-d H:i:s', (string)$deadline, poll_tz());
    if (!$end) { return null; }
    $now = new DateTime('now', poll_tz());
    return (int)ceil(($end->getTimestamp() - $now->getTimestamp()) / 86400);
}

/** Опрос закрыт: ручной признак или дедлайн прошёл (строковое сравнение локального времени). */
function poll_is_closed(array $poll): bool {
    if ((int)$poll['closed'] === 1) { return true; }
    if (!empty($poll['deadline'])) { return now_s() >= (string)$poll['deadline']; }
    return false;
}

function lc(string $s): string {
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

/** Нормализация заголовка для дедупликации импорта. */
function norm_title(string $s): string {
    $s = preg_replace('/\s+/u', ' ', trim($s));
    return lc($s);
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function flash(string $key, ?string $val = null) {
    if ($val !== null) { $_SESSION['flash'][$key] = $val; return null; }
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) { return null; }
    $v = array_key_exists($key, $_SESSION['flash']) ? $_SESSION['flash'][$key] : null;
    if ($v !== null) { unset($_SESSION['flash'][$key]); }
    return $v;
}
