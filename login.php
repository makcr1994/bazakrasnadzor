<?php
/*
 * Форма входа для режимов ldap и local. Патч v41.
 * В режиме kerberos сюда заходят только напрямую — показываем пояснение про SSO.
 * Подключается из auth.php, когда в сессии нет вошедшего пользователя.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/site_settings.php';

secure_session_start();
$mode = auth_mode();

$error = '';
$next = (string)($_GET['next'] ?? ($_POST['next'] ?? ''));
if ($next === '' || substr($next, 0, 1) !== '/' || substr($next, 0, 2) === '//') {
    $next = '/index.php';
}

/* SSO-автовход в режиме ldap: Apache передал Kerberos-тикет */
if ($mode === 'ldap' && empty($_POST['login']) && trim((string)($_SERVER['REMOTE_USER'] ?? '')) !== '') {
    $remoteUser = trim($_SERVER['REMOTE_USER']);
    if (strpos($remoteUser, '\\') !== false) {
        $remoteUser = trim(end(explode('\\', $remoteUser)));
    }
    $login = mb_strtolower(trim(preg_replace('/@.*$/u', '', $remoteUser)), 'UTF-8');
    $employees = @unserialize(@file_get_contents(__DIR__ . '/cache/employees.cache'));
    $found = null;
    if (is_array($employees)) {
        foreach ($employees as $e) {
            if (!empty($e['login']) && mb_strtolower($e['login'], 'UTF-8') === $login) {
                $found = $e;
                break;
            }
        }
    }
    if ($found) {
        session_regenerate_id(true);
        $_SESSION['portal_auth'] = [
            'login'     => $login,
            'full_name' => (string)($found['full_name'] ?? $login),
            'email'     => (string)($found['email'] ?? ''),
            'source'    => 'kerberos',
        ];
        header('Location: ' . $next);
        exit;
    }
}

if ($mode === 'kerberos') {
    $modeTitle = 'Сайт работает через единый вход (Kerberos)';
    $modeHint  = 'Войдите с помощью доменной сессии: обновите страницу (F5). Если вход не проходит — обратитесь к администратору портала.';
} elseif ($mode === 'ldap') {
    $modeTitle = 'Вход через доменную учётную запись';
    $modeHint  = 'Используйте логин и пароль, как на рабочем компьютере.';
} else {
    $modeTitle = 'Вход на портал';
    $modeHint  = 'Используйте локальную учётную запись, выданную администратором портала.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $mode !== 'kerberos') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $error = 'Недействительный CSRF-токен. Обновите страницу и попробуйте снова.';
    } elseif (!empty($_SESSION['login_lock_until']) && time() < (int)$_SESSION['login_lock_until']) {
        $wait = max(1, (int)$_SESSION['login_lock_until'] - time());
        $error = 'Слишком много неудачных попыток. Подождите ' . $wait . ' сек.';
    } else {
        $login    = mb_strtolower(trim((string)($_POST['login'] ?? '')), 'UTF-8');
        $password = (string)($_POST['password'] ?? '');

        if ($login === '' || $password === '') {
            $error = 'Введите логин и пароль.';
        } elseif (!preg_match('/^[\p{L}\p{N}_.@-]{2,64}$/u', $login)) {
            $error = 'Некорректный логин.';
        } else {
            $authenticated = null;

            if ($mode === 'ldap') {
                try {
                    require_once __DIR__ . '/lib/auth_ldap.php';
                    $info = ldap_auth_user_info($login);
                    if ($info === null) {
                        $error = 'Пользователь не найден в домене.';
                    } elseif ($info['disabled']) {
                        $error = 'Учётная запись заблокирована в домене.';
                    } elseif (ldap_auth_check_password($info, $password)) {
                        $authenticated = [
                            'login'     => $login,
                            'full_name' => $info['full_name'] !== '' ? $info['full_name'] : $login,
                            'email'     => $info['email'],
                            'source'    => 'ldap',
                        ];
                    } else {
                        $error = 'Неверный логин или пароль.';
                    }
                } catch (Throwable $e) {
                    $error = 'Ошибка связи с доменом: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
                }
            } else { // local
                try {
                    $pdo = db('test');
                    $st = $pdo->prepare('SELECT * FROM `local_users` WHERE `login` = ? AND `is_active` = 1 LIMIT 1');
                    $st->execute([$login]);
                    $u = $st->fetch(PDO::FETCH_ASSOC);
                    if ($u && password_verify($password, $u['password_hash'])) {
                        $authenticated = [
                            'login'     => $login,
                            'full_name' => (string)$u['full_name'],
                            'email'     => (string)$u['email'],
                            'source'    => 'local',
                            'is_admin'  => (int)$u['is_admin'] === 1,
                        ];
                    } else {
                        $error = 'Неверный логин или пароль.';
                    }
                } catch (Throwable $e) {
                    $error = 'Ошибка базы данных. Обратитесь к администратору.';
                }
            }

            if ($authenticated !== null) {
                session_regenerate_id(true);
                unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
                $_SESSION['portal_auth'] = $authenticated;
                header('Location: ' . $next);
                exit;
            }

            $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
            $_SESSION['login_attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['login_lock_until'] = time() + 300;
                unset($_SESSION['login_attempts']);
                $error = 'Слишком много неудачных попыток. Повторите через 5 минут.';
            }
        }
    }
}
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Вход — База знаний</title>
<style>
    body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center;
           background:#f2f4f8; font-family:"Segoe UI",Arial,sans-serif; color:#1c2733; }
    .box { width:340px; max-width:92vw; background:#fff; border-radius:12px;
           box-shadow:0 8px 30px rgba(20,40,70,.12); padding:32px 28px; }
    h1 { font-size:1.25rem; margin:0 0 4px; }
    .sub { font-size:.8rem; color:#5b6b7c; margin:0 0 18px; }
    .hint { font-size:.82rem; color:#3a4a5a; background:#eef3fb; border-radius:8px;
            padding:10px 12px; margin:0 0 16px; }
    label { display:block; font-size:.8rem; color:#5b6b7c; margin:12px 0 4px; }
    input { width:100%; box-sizing:border-box; padding:9px 10px; font-size:.95rem;
            border:1px solid #c9d4e0; border-radius:8px; }
    input:focus { outline:none; border-color:#4a7dd4; }
    button { width:100%; margin-top:20px; padding:10px; border:0; border-radius:8px;
             background:#2e6fd0; color:#fff; font-size:.95rem; cursor:pointer; }
    button:hover { background:#255cb3; }
    .err { background:#fdecec; color:#a33; border-radius:8px; padding:10px 12px;
           font-size:.82rem; margin:0 0 12px; }
    .back { display:block; text-align:center; margin-top:14px; font-size:.8rem; color:#4a7dd4; text-decoration:none; }
</style>
</head>
<body>
<form method="post" class="box" autocomplete="off">
    <h1>База знаний</h1>
    <p class="sub">Служба строительного надзора</p>
    <?php if ($error !== ''): ?>
        <p class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <p class="hint"><?= htmlspecialchars($modeTitle, ENT_QUOTES, 'UTF-8') ?>. <?= htmlspecialchars($modeHint, ENT_QUOTES, 'UTF-8') ?></p>
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($mode !== 'kerberos'): ?>
        <label>Логин</label>
        <input type="text" name="login" value="<?= htmlspecialchars($_POST['login'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required autofocus>
        <label>Пароль</label>
        <input type="password" name="password" required>
        <button type="submit">Войти</button>
    <?php endif; ?>
    <a class="back" href="/index.php">На главную</a>
</form>
</body>
</html>
