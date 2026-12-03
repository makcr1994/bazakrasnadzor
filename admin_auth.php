<?php
/*
 * Управление режимом авторизации и локальными учётными записями.
 * Только для администраторов портала. Патч v41.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib/site_settings.php';

secure_session_start();

if (!is_admin()) {
    http_response_code(403);
    exit('Доступ только для администраторов портала.');
}

$messages = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $messages[] = ['t' => 'err', 'm' => 'Недействительный CSRF-токен. Обновите страницу.'];
    } elseif ($action === 'set_mode') {
        $newMode = (string)($_POST['mode'] ?? '');
        if (in_array($newMode, ['kerberos', 'ldap', 'local'], true)) {
            site_settings_set('auth_mode', $newMode);
            $messages[] = ['t' => 'ok', 'm' => 'Режим авторизации переключён на «' . $newMode . '». Действует сразу для всех посетителей.'];
        } else {
            $messages[] = ['t' => 'err', 'm' => 'Неизвестный режим авторизации.'];
        }
    } elseif ($action === 'create_user') {
        $login = mb_strtolower(trim((string)($_POST['new_login'] ?? '')), 'UTF-8');
        $pass  = (string)($_POST['new_password'] ?? '');
        if ($login === '' || !preg_match('/^[\p{L}\p{N}_.@-]{2,64}$/u', $login)) {
            $messages[] = ['t' => 'err', 'm' => 'Некорректный логин: 2–64 символа, буквы, цифры, точка, дефис, подчёркивание, @.'];
        } elseif (strlen($pass) < 8) {
            $messages[] = ['t' => 'err', 'm' => 'Пароль — минимум 8 символов.'];
        } else {
            try {
                $st = db('test')->prepare(
                    'INSERT INTO `local_users` (`login`, `password_hash`, `full_name`, `email`, `is_admin`, `is_active`)
                     VALUES (?, ?, ?, ?, ?, 1)
                     ON DUPLICATE KEY UPDATE `password_hash` = VALUES(`password_hash`),
                                            `full_name` = VALUES(`full_name`),
                                            `email` = VALUES(`email`),
                                            `is_admin` = VALUES(`is_admin`),
                                            `is_active` = 1'
                );
                $st->execute([
                    $login,
                    password_hash($pass, PASSWORD_DEFAULT),
                    trim((string)($_POST['new_name'] ?? '')),
                    trim((string)($_POST['new_email'] ?? '')),
                    !empty($_POST['new_is_admin']) ? 1 : 0,
                ]);
                $messages[] = ['t' => 'ok', 'm' => 'Учётная запись «' . htmlspecialchars($login, ENT_QUOTES, 'UTF-8') . '» создана (или пароль/данные обновлены).'];
            } catch (Throwable $e) {
                $messages[] = ['t' => 'err', 'm' => 'Ошибка БД: не удалось создать учётную запись.'];
            }
        }
    } elseif ($action === 'set_password') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $pass = (string)($_POST['password'] ?? '');
        if ($uid <= 0 || strlen($pass) < 8) {
            $messages[] = ['t' => 'err', 'm' => 'Пароль — минимум 8 символов.'];
        } else {
            $st = db('test')->prepare('UPDATE `local_users` SET `password_hash` = ? WHERE `id` = ?');
            $st->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
            $messages[] = ['t' => 'ok', 'm' => 'Пароль обновлён.'];
        }
    } elseif ($action === 'toggle_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $st = db('test')->prepare('UPDATE `local_users` SET `is_active` = 1 - `is_active` WHERE `id` = ?');
        $st->execute([$uid]);
        $messages[] = ['t' => 'ok', 'm' => 'Статус учётной записи изменён.'];
    } elseif ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        try {
            $cnt = (int)db('test')->query('SELECT COUNT(*) FROM `local_users` WHERE `is_admin` = 1 AND `is_active` = 1')->fetchColumn();
            $st = db('test')->prepare('SELECT `is_admin`, `is_active`, `login` FROM `local_users` WHERE `id` = ?');
            $st->execute([$uid]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u && (int)$u['is_admin'] === 1 && (int)$u['is_active'] === 1 && $cnt <= 1) {
                $messages[] = ['t' => 'err', 'm' => 'Нельзя удалить последнюю активную учётную запись администратора.'];
            } else {
                $st = db('test')->prepare('DELETE FROM `local_users` WHERE `id` = ?');
                $st->execute([$uid]);
                $messages[] = ['t' => 'ok', 'm' => 'Учётная запись удалена.'];
            }
        } catch (Throwable $e) {
            $messages[] = ['t' => 'err', 'm' => 'Ошибка БД при удалении.'];
        }
    }
}

$mode = auth_mode();
try {
    $users = db('test')->query(
        'SELECT `id`, `login`, `full_name`, `email`, `is_admin`, `is_active`, `created_at`, `updated_at`
         FROM `local_users` ORDER BY `is_active` DESC, `login`'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $users = [];
}

$csrf = csrf_token();

function ha(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Авторизация — админ-панель</title>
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
    input[type=text], input[type=password] { width:100%; box-sizing:border-box; padding:8px 10px;
            font-size:.9rem; border:1px solid #c9d4e0; border-radius:8px; }
    button { margin-top:10px; padding:8px 18px; border:0; border-radius:8px;
             background:#2e6fd0; color:#fff; font-size:.88rem; cursor:pointer; }
    button.ghost { background:#eef2f8; color:#2e6fd0; }
    button.danger { background:#fff; color:#a33; border:1px solid #e2b3b3; }
    table { width:100%; border-collapse:collapse; font-size:.85rem; }
    th, td { text-align:left; padding:8px 8px; border-bottom:1px solid #e8edf3; vertical-align:top; }
    .radio { display:flex; gap:10px; align-items:flex-start; margin:10px 0; }
    .radio b { font-size:.9rem; }
    .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.72rem; }
    .b-on  { background:#e8f6ec; color:#20713a; }
    .b-off { background:#fdecec; color:#a33; }
    .warn { background:#fff7e6; border-radius:8px; padding:10px 12px; font-size:.82rem; }
    .rowform { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .rowform input { width:140px; padding:6px 8px; font-size:.8rem; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Авторизация портала</h1>
    <p class="muted">Текущий пользователь: <?= ha($currentUser['full_name'] ?? $currentLogin) ?> ·
       <a href="/admin.php">← админ-панель</a></p>

    <?php foreach ($messages as $m): ?>
        <p class="msg <?= $m['t'] === 'ok' ? 'ok' : 'err' ?>"><?= $m['m'] ?></p>
    <?php endforeach; ?>

    <div class="card">
        <h2>Режим авторизации</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= ha($csrf) ?>">
            <input type="hidden" name="action" value="set_mode">
            <div class="radio">
                <input type="radio" name="mode" value="kerberos" id="m-k" <?= $mode === 'kerberos' ? 'checked' : '' ?>>
                <div><label for="m-k" style="margin:0"><b>Kerberos (единый вход)</b></label>
                     <div class="muted">Как сейчас: вход по доменной сессии Windows, без пароля. Нужен доступ к контроллеру домена и настроенный Apache.</div></div>
            </div>
            <div class="radio">
                <input type="radio" name="mode" value="ldap" id="m-l" <?= $mode === 'ldap' ? 'checked' : '' ?>>
                <div><label for="m-l" style="margin:0"><b>Доменная учётная запись (форма входа)</b></label>
                     <div class="muted">Логин и пароль проверяются через AD. Учётки те же, что в домене; keytab не нужен.</div></div>
            </div>
            <div class="radio">
                <input type="radio" name="mode" value="local" id="m-o" <?= $mode === 'local' ? 'checked' : '' ?>>
                <div><label for="m-o" style="margin:0"><b>Локальные учётные записи</b></label>
                     <div class="muted">Вход по учёткам из таблицы ниже — для демонстраций и работы без домена.</div></div>
            </div>
            <p class="warn">Переключение действует сразу для всех посетителей. В режимах ldap/local пользователю показывается форма входа;
               в режиме kerberos нужен домен и настроенный keytab. Если вы вошли сейчас по локальной учётке, не переключайтесь на
               kerberos с этой машины — доступ вернётся только с доменного компьютера (или через SQL: UPDATE site_settings SET value='kerberos' WHERE `key`='auth_mode').</p>
            <button type="submit">Применить режим</button>
        </form>
    </div>

    <div class="card">
        <h2>Локальные учётные записи</h2>
        <?php if ($users === []): ?>
            <p class="muted">Таблица пуста или недоступна. Выполните миграцию v41 (см. ПАТЧ-v41.md).</p>
        <?php else: ?>
            <table>
                <tr><th>Логин</th><th>ФИО</th><th>Email</th><th>Роль</th><th>Статус</th><th>Смена пароля</th><th></th></tr>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><b><?= ha($u['login']) ?></b></td>
                        <td><?= ha($u['full_name']) ?></td>
                        <td><?= ha($u['email']) ?></td>
                        <td><?= ((int)$u['is_admin'] === 1) ? 'админ' : 'пользователь' ?></td>
                        <td><span class="badge <?= (int)$u['is_active'] === 1 ? 'b-on' : 'b-off' ?>"><?= (int)$u['is_active'] === 1 ? 'активна' : 'отключена' ?></span></td>
                        <td>
                            <form method="post" class="rowform">
                                <input type="hidden" name="csrf" value="<?= ha($csrf) ?>">
                                <input type="hidden" name="action" value="set_password">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <input type="password" name="password" placeholder="новый пароль" minlength="8" required>
                                <button type="submit" class="ghost">Сменить</button>
                            </form>
                        </td>
                        <td>
                            <form method="post" class="rowform" onsubmit="return confirm('Изменить/удалить учётную запись <?= ha($u['login']) ?>?');">
                                <input type="hidden" name="csrf" value="<?= ha($csrf) ?>">
                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <button type="submit" name="action" value="toggle_user" class="ghost"><?= (int)$u['is_active'] === 1 ? 'Отключить' : 'Включить' ?></button>
                                <button type="submit" name="action" value="delete_user" class="danger">Удалить</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <h2 style="margin-top:22px">Добавить учётную запись</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= ha($csrf) ?>">
            <input type="hidden" name="action" value="create_user">
            <div class="rowform">
                <div><label>Логин</label><input type="text" name="new_login" required></div>
                <div><label>Пароль (мин. 8)</label><input type="password" name="new_password" minlength="8" required></div>
                <div><label>ФИО</label><input type="text" name="new_name"></div>
                <div><label>Email</label><input type="text" name="new_email"></div>
                <div><label>Админ</label><input type="checkbox" name="new_is_admin" value="1"></div>
            </div>
            <button type="submit">Создать</button>
        </form>

        <p class="muted" style="margin-top:14px">Пароли хранятся хешами (bcrypt). Удалять последнюю активную учётку
           администратора нельзя — это защита от самоблокировки.</p>
    </div>

    <div class="card">
        <h2>Справка по режимам</h2>
        <p class="muted">
            <b>kerberos</b> — прозрачный вход, как сейчас. В новой организации потребуется SPN/keytab на их контроллере домена.<br>
            <b>ldap</b> — форма входа с доменным логином/паролем; адрес контроллера домена берётся из config.php. Kerberos-тикет, если он есть, подхватывается автоматически.<br>
            <b>local</b> — локальные учётки выше; права админа задаются галочкой «Админ». Настройки сервера, SMTP и прочее по-прежнему в конфигурационных файлах (см. инструкцию патча).
        </p>
    </div>
</div>
</body>
</html>
