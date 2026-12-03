<?php
/*
 * Очистка журналов портала — патч v43.
 *
 * Журналы и их хранилища:
 *  - Журнал отсутствия          → база sotrudniki, таблица records;
 *  - Заявки на автотранспорт    → база transport_requests, таблица transport_requests
 *    (справочник автомобилей vehicles НЕ трогаем);
 *  - Записи в 716 кабинет       → база test, таблица events.
 *
 * Только для администраторов. Удаление подтверждается вводом слова «УДАЛИТЬ».
 * Перед очисткой журнал можно выгрузить в CSV (Excel-совместимо).
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

secure_session_start();

if (!is_admin()) {
    http_response_code(403);
    exit('Доступ только для администраторов портала.');
}

function ha(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

$journals = [
    'otsutstviya' => [
        'title'    => 'Журнал отсутствия сотрудников',
        'db'       => 'sotrudniki',
        'table'    => 'records',
        'date_col' => 'date_entry',
        'url'      => '/page/zhurnaly/zhurnal-otsutstviya.php',
        'note'     => 'Все строки журнала отсутствия: кто, когда и куда убыл/прибыл.',
    ],
    'transport' => [
        'title'    => 'Заявки на автотранспорт',
        'db'       => 'transport_requests',
        'table'    => 'transport_requests',
        'date_col' => 'date_entered',
        'url'      => '/page/zhurnaly/zhurnaly-zayavok-na-transport.php',
        'note'     => 'Удаляются только заявки. Справочник автомобилей (vehicles), пароль редактирования и настройки MAX остаются.',
    ],
    'kabinet716' => [
        'title'    => 'Записи в 716 кабинет',
        'db'       => 'test',
        'table'    => 'events',
        'date_col' => 'start',
        'url'      => '/page/zhurnaly/kabinet-716.php',
        'note'     => 'Все брони переговорной. После очистки календарь станет пустым.',
    ],
];

$messages = [];

// Выгрузка CSV (только чтение) — отдаём до любого вывода.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'export') {
    $key = (string)($_GET['journal'] ?? '');
    if (isset($journals[$key])) {
        $j = $journals[$key];
        try {
            $pdo = db($j['db']);
            $stmt = $pdo->prepare('SELECT * FROM ' . $j['table']);
            $stmt->execute();
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $key . '-zhurnal-' . date('Ymd-His') . '.csv"');
            header('Cache-Control: no-store');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $first = true;
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if ($first) {
                    fputcsv($out, array_keys($row), ';');
                    $first = false;
                }
                fputcsv($out, $row, ';');
            }
            exit;
        } catch (Throwable $e) {
            error_log('admin_journals export: ' . $e->getMessage());
            $messages[] = ['t' => 'err', 'm' => 'Не удалось выгрузить журнал: база недоступна.'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        $messages[] = ['t' => 'err', 'm' => 'Недействительный CSRF-токен. Обновите страницу.'];
    } else {
        $key = (string)($_POST['journal'] ?? '');
        if (!isset($journals[$key])) {
            $messages[] = ['t' => 'err', 'm' => 'Неизвестный журнал.'];
        } elseif (mb_strtoupper(trim((string)($_POST['confirm_text'] ?? '')), 'UTF-8') !== 'УДАЛИТЬ') {
            $messages[] = ['t' => 'err', 'm' => 'Подтверждение не введено (или введено неверно) — журнал не очищен.'];
        } else {
            $j = $journals[$key];
            try {
                $pdo = db($j['db']);
                $stmt = $pdo->prepare('DELETE FROM ' . $j['table']);
                $stmt->execute();
                $messages[] = ['t' => 'ok', 'm' => '«' . ha($j['title']) . '»: удалено записей — ' . $stmt->rowCount() . '.'];
            } catch (Throwable $e) {
                error_log('admin_journals clear: ' . $e->getMessage());
                $messages[] = ['t' => 'err', 'm' => 'Ошибка базы данных при очистке журнала. Ничего не удалено, либо удалено частично — проверьте журнал.'];
            }
        }
    }
}

// Счётчики записей для отображения
$info = [];
foreach ($journals as $key => $j) {
    $info[$key] = null;
    try {
        $pdo = db($j['db']);
        $stmt = $pdo->prepare('SELECT COUNT(*) AS cnt, MIN(' . $j['date_col'] . ') AS oldest FROM ' . $j['table']);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $info[$key] = [
            'count'  => (int)$row['cnt'],
            'oldest' => (string)($row['oldest'] ?? ''),
        ];
    } catch (Throwable $e) {
        error_log('admin_journals count: ' . $e->getMessage());
    }
}

$csrf = csrf_token();
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Журналы — очистка | База знаний</title>
<style>
    body { margin:0; background:#f2f4f8; font-family:"Segoe UI",Arial,sans-serif; color:#1c2733; }
    .wrap { max-width:860px; margin:30px auto; padding:0 16px; }
    .card { background:#fff; border-radius:12px; box-shadow:0 4px 18px rgba(20,40,70,.08);
            padding:24px 26px; margin-bottom:20px; }
    h1 { font-size:1.3rem; margin:0 0 4px; }
    h2 { font-size:1.05rem; margin:0 0 8px; }
    .muted { color:#5b6b7c; font-size:.85rem; }
    .msg { border-radius:8px; padding:10px 12px; font-size:.85rem; margin-bottom:10px; }
    .ok  { background:#e8f6ec; color:#20713a; }
    .err { background:#fdecec; color:#a33; }
    .stat { font-size:.92rem; margin:6px 0 2px; }
    .stat b { font-size:1.05rem; }
    a.link, button, input[type=submit] { font: inherit; }
    a.btn { display:inline-block; margin-top:10px; padding:8px 16px; border-radius:8px;
            background:#eef2f8; color:#2e6fd0; text-decoration:none; font-size:.85rem; }
    details { margin-top:12px; border-top:1px solid #e4eaf1; padding-top:10px; }
    summary { cursor:pointer; color:#a33; font-size:.88rem; font-weight:600; }
    details form { margin-top:10px; }
    label { display:block; font-size:.8rem; color:#5b6b7c; margin:6px 0 4px; }
    input[type=text] { width:220px; box-sizing:border-box; padding:8px 10px; font-size:.9rem;
            border:1px solid #c9d4e0; border-radius:8px; }
    button { margin-top:8px; padding:8px 16px; border:0; border-radius:8px;
             background:#c0392b; color:#fff; font-size:.88rem; cursor:pointer; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Журналы — очистка</h1>
    <p class="muted">
        Текущий пользователь: <?= ha($currentUser['full_name'] ?? ($currentLogin ?? '')) ?> ·
        <a href="/admin.php">← админ-панель</a> · <a href="/admin_settings.php">настройки</a>
    </p>

    <div class="card">
        <p class="muted">
            Очистка удаляет <b>все</b> записи журнала без возможности восстановления.
            Кнопка «Скачать CSV» сохраняет полную выгрузку текущего журнала — сделайте её
            перед удалением, если данные могут понадобиться (файл открывается в Excel).
        </p>
    </div>

    <?php foreach ($messages as $m): ?>
        <p class="msg <?= $m['t'] === 'ok' ? 'ok' : 'err' ?>"><?= $m['m'] ?></p>
    <?php endforeach; ?>

    <?php foreach ($journals as $key => $j): ?>
        <?php $i = $info[$key]; ?>
        <div class="card">
            <h2><?= ha($j['title']) ?></h2>
            <p class="muted">
                Хранилище: база <?= ha($j['db']) ?>, таблица <?= ha($j['table']) ?> ·
                <a href="<?= ha($j['url']) ?>">открыть журнал</a>
            </p>
            <p class="stat">
                <?php if ($i === null): ?>
                    Нет данных (база недоступна?) — очистка сейчас безопасно заблокирована.
                <?php else: ?>
                    Записей: <b><?= $i['count'] ?></b><?php if ($i['oldest'] !== ''): ?>
                        · самая старая: <b><?= ha(mb_substr($i['oldest'], 0, 16)) ?></b><?php endif; ?>
                <?php endif; ?>
            </p>
            <p class="muted"><?= ha($j['note']) ?></p>
            <a class="btn" href="?action=export&amp;journal=<?= ha($key) ?>">Скачать CSV</a>
            <?php if ($i !== null): ?>
                <details>
                    <summary>Очистить журнал (<?= $i['count'] ?> записей)</summary>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= ha($csrf) ?>">
                        <input type="hidden" name="journal" value="<?= ha($key) ?>">
                        <label>Введите слово «УДАЛИТЬ» заглавными, чтобы подтвердить:</label>
                        <input type="text" name="confirm_text" autocomplete="off" required>
                        <div><button type="submit" onclick="return confirm('Удалить все <?= $i['count'] ?> записей журнала? Это необратимо.');">
                            Удалить все записи</button></div>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
</body>
</html>
