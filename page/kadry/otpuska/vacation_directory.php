<?php
/**
 * Загрузка списка сотрудников модуля «График отпусков» из единого справочника
 * doc-ack (база doc-akt). Патч v40, «путь А». Только для администраторов.
 *
 * Правила:
 *  - совпадение по логину, при отсутствии — по e-mail (логин подставится);
 *  - обновляются ФИО, e-mail, отдел; должность, личный лимит и роли
 *    (руководитель, кадровик) НЕ трогаются — они остаются ручными;
 *  - существующие записи не деактивируются: если сотрудник есть в файле,
 *    но исчез из AD, он остаётся активным (отчёт покажет количество).
 * Ответ: JSON { ok, added, updated, linked, in_directory, no_login, outside, warnings[] }.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

error_reporting(E_ALL);
ini_set('display_errors', '0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Недопустимый запрос.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../lib/employees.php';
require_once __DIR__ . '/../../../includes/vacation_repository.php';

secure_session_start();

/*
 * Запрос приходит как JSON (vacation.js шлёт fetch с Content-Type: application/json),
 * поэтому $_POST пуст — читаем тело запроса и достаём csrf из JSON.
 * (Как это делает vacation_api.php.)
 */
$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$csrf = (string)($input['csrf'] ?? ($_POST['csrf'] ?? ''));

if (!csrf_valid($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Недействительный CSRF-токен. Обновите страницу.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!is_admin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Раздел доступен только администраторам портала.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $directory = directory_employees(true);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = db('test');

// текущие записи: map по логину и по e-mail
$byLogin = [];
$byEmail = [];
foreach ($pdo->query('SELECT id, login, email FROM vacation_employees') as $row) {
    $login = mb_strtolower(trim((string)$row['login']), 'UTF-8');
    $email = mb_strtolower(trim((string)$row['email']), 'UTF-8');
    if ($login !== '' && !isset($byLogin[$login])) {
        $byLogin[$login] = (int)$row['id'];
    }
    if ($email !== '' && !isset($byEmail[$email])) {
        $byEmail[$email] = (int)$row['id'];
    }
}

$added = 0; $updated = 0; $linked = 0; $noLogin = 0; $warnings = [];
$matchedLogins = [];

foreach ($directory as $emp) {
    try {
        if ($emp['login'] === '') {
            $noLogin++;
            continue;
        }

        $login = $emp['login'];
        $targetId = null;

        if (isset($byLogin[$login])) {
            $targetId = $byLogin[$login];
        } elseif ($emp['email'] !== '' && isset($byEmail[mb_strtolower($emp['email'], 'UTF-8')])) {
            $targetId = $byEmail[mb_strtolower($emp['email'], 'UTF-8')];
            $linked++;
        }

        if ($targetId === null) {
            $pdo->prepare(
                'INSERT INTO vacation_employees (login, full_name, email, department, is_manager, is_hr)
                 VALUES (?, ?, ?, ?, 0, 0)'
            )->execute([
                $login,
                $emp['full_name'] !== '' ? $emp['full_name'] : $login,
                $emp['email'],
                $emp['department'],
            ]);
            $added++;
        } else {
            $pdo->prepare(
                'UPDATE vacation_employees
                 SET login = ?,
                     full_name = COALESCE(NULLIF(?, \'\'), full_name),
                     email = COALESCE(NULLIF(?, \'\'), email),
                     department = COALESCE(NULLIF(?, \'\'), department),
                     active = 1,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = ?'
            )->execute([$login, $emp['full_name'], $emp['email'], $emp['department'], $targetId]);
            $updated++;
        }

        $matchedLogins[$login] = true;
        $byLogin[$login] = $targetId ?? -1;
    } catch (Throwable $rowError) {
        error_log('vacation_directory: ' . $emp['full_name'] . ': ' . $rowError->getMessage());
    }
}

// записи в отпусках, которых нет в справочнике (не трогаем, только информируем)
$outside = 0;
foreach ($byLogin as $login => $id) {
    if ($id > 0 && !isset($matchedLogins[$login]) && !preg_match('/^pending:/', $login)) {
        $outside++;
    }
}

echo json_encode([
    'ok' => true,
    'added' => $added,
    'updated' => $updated,
    'linked' => $linked,
    'in_directory' => count($directory),
    'no_login' => $noLogin,
    'outside' => $outside,
    'warnings' => array_slice($warnings, 0, 20),
], JSON_UNESCAPED_UNICODE);
