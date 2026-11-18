<?php
/**
 * Загрузка списка сотрудников из Excel (.xlsx) или CSV в модуль «График отпусков».
 * Столбцы: ФИО, отдел, должность, логин, e-mail, лимит, руководитель (да/нет/1/0).
 * Логин и e-mail сверяются с LDAP-кэшем (cache/employees.cache).
 * Ответ: JSON { ok, loaded, updated, not_in_ldap, warnings[] }.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Недопустимый запрос.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/vacation_repository.php';

secure_session_start();

if (!csrf_valid($_POST['csrf'] ?? null)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Недействительный CSRF-токен. Обновите страницу.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_FILES['file']['tmp_name']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Файл не выбран.'], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Читает первую строку .xlsx (общие строки + ячейки). */
function vacation_xlsx_rows(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Расширение PHP ZipArchive недоступно — сохраните список как CSV (UTF-8) и загрузите его.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Не удалось открыть файл .xlsx.');
    }
    $shared = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $xml = simplexml_load_string($ss);
        if ($xml !== false) {
            foreach ($xml->si as $si) {
                $text = '';
                foreach ($si->xpath('.//t') as $t) {
                    $text .= (string)$t;
                }
                $shared[] = $text;
            }
        }
    }
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheet === false) {
        throw new RuntimeException('В файле нет листа с данными.');
    }
    $xml = simplexml_load_string($sheet);
    if ($xml === false) {
        throw new RuntimeException('Не удалось разобрать лист Excel.');
    }
    $rows = [];
    foreach ($xml->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r'];
            $colLetters = preg_replace('/[^A-Z]/', '', $ref);
            $col = 0;
            for ($i = 0, $n = strlen($colLetters); $i < $n; $i++) {
                $col = $col * 26 + (ord($colLetters[$i]) - 64);
            }
            $type = (string)$c['t'];
            if ($type === 's') {
                $idx = (int)$c->v;
                $cells[$col - 1] = isset($shared[$idx]) ? (string)$shared[$idx] : '';
            } elseif ($type === 'inlineStr') {
                $text = '';
                foreach ($c->is->xpath('.//t') as $t) {
                    $text .= (string)$t;
                }
                $cells[$col - 1] = $text;
            } else {
                $cells[$col - 1] = (string)$c->v;
            }
        }
        $max = $cells ? max(array_keys($cells)) + 1 : 0;
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $out[] = $cells[$i] ?? '';
        }
        $rows[] = $out;
    }
    return $rows;
}

function vacation_csv_rows(string $path): array
{
    $content = file_get_contents($path);
    if ($content === false) {
        throw new RuntimeException('Не удалось прочитать файл.');
    }
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        $content = substr($content, 3);
    }
    $lines = preg_split('/\r\n|\r|\n/', $content);
    $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $sep = substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
        $fields = str_getcsv($line, $sep);
        $rows[] = $fields;
    }
    return $rows;
}

/** LDAP-кэш: map логин -> {full_name, email} */
function vacation_ldap_map(): array
{
    $cacheFile = __DIR__ . '/cache/employees.cache';
    $map = [];
    if (is_file($cacheFile)) {
        $employees = @unserialize(file_get_contents($cacheFile));
        if (is_array($employees)) {
            foreach ($employees as $emp) {
                $login = mb_strtolower(trim((string)($emp['login'] ?? '')), 'UTF-8');
                if ($login !== '') {
                    $map[$login] = [
                        'full_name' => trim((string)($emp['full_name'] ?? '')),
                        'email' => trim((string)($emp['email'] ?? '')),
                    ];
                }
            }
        }
    }
    return $map;
}

function vacation_ends_with(string $haystack, string $needle): bool
{
    return substr($haystack, -strlen($needle)) === $needle;
}

function vacation_bool($v): bool
{
    $v = mb_strtolower(trim((string)$v), 'UTF-8');
    return in_array($v, ['1', 'да', 'yes', 'true', 'руководитель'], true);
}

try {
    $name = strtolower((string)($_FILES['file']['name'] ?? ''));
    if (vacation_ends_with($name, '.xlsx')) {
        $rows = vacation_xlsx_rows($_FILES['file']['tmp_name']);
    } elseif (vacation_ends_with($name, '.csv') || vacation_ends_with($name, '.txt')) {
        $rows = vacation_csv_rows($_FILES['file']['tmp_name']);
    } else {
        throw new RuntimeException('Поддерживаются файлы .xlsx и .csv (UTF-8).');
    }
} catch (RuntimeException $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$rows) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Файл пуст.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Столбцы по порядку: ФИО, отдел, должность, логин, e-mail, лимит, руководитель
$ldap = vacation_ldap_map();
$pdo = db('test');
/** @var VacationRepository $repo */
$repo = new VacationRepository($pdo);

$loaded = 0; $notInLdap = 0; $warnings = [];
foreach ($rows as $idx => $row) {
    $fullName = trim((string)($row[0] ?? ''));
    $department = trim((string)($row[1] ?? ''));
    $position = trim((string)($row[2] ?? ''));
    $login = mb_strtolower(trim((string)($row[3] ?? '')), 'UTF-8');
    $email = trim((string)($row[4] ?? ''));
    $limitRaw = trim((string)($row[5] ?? ''));
    $managerRaw = (string)($row[6] ?? '');

    if ($fullName === '' && $login === '') {
        continue;
    }
    if ($login === '') {
        $warnings[] = 'Строка ' . ($idx + 1) . ': не указан логин — пропущена.';
        continue;
    }

    $inLdap = isset($ldap[$login]);
    if (!$inLdap) {
        $notInLdap++;
    }
    if ($fullName === '') {
        $fullName = $inLdap ? $ldap[$login]['full_name'] : $login;
    }
    if ($email === '' && $inLdap) {
        $email = $ldap[$login]['email'];
    }

    $personalLimit = ($limitRaw !== '') ? (int)$limitRaw : null;
    if ($personalLimit !== null && ($personalLimit < 1 || $personalLimit > 365)) {
        $personalLimit = null;
        $warnings[] = 'Строка ' . ($idx + 1) . ": некорректный лимит для {$login} — проигнорирован.";
    }
    $isManager = $managerRaw !== '' ? (int)vacation_bool($managerRaw) : null;

    $stmt = $pdo->prepare('SELECT id FROM vacation_employees WHERE login = ?');
    $stmt->execute([$login]);
    $existing = $stmt->fetchColumn();

    if ($existing) {
        $pdo->prepare(
            'UPDATE vacation_employees
             SET full_name = ?, email = COALESCE(NULLIF(?, \'\'), email),
                 department = COALESCE(NULLIF(?, \'\'), department),
                 position = COALESCE(NULLIF(?, \'\'), position),
                 personal_limit = ?, is_manager = COALESCE(?, is_manager), active = 1,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        )->execute([$fullName, $email, $department, $position, $personalLimit, $isManager, (int)$existing]);
        $updated = true;
    } else {
        $pdo->prepare(
            'INSERT INTO vacation_employees (login, full_name, email, department, position, personal_limit, is_manager)
             VALUES (?, ?, ?, ?, ?, ?, COALESCE(?, 0))'
        )->execute([$login, $fullName, $email, $department, $position, $personalLimit, $isManager]);
    }
    $loaded++;
}

echo json_encode([
    'ok' => true,
    'loaded' => $loaded,
    'not_in_ldap' => $notInLdap,
    'warnings' => array_slice($warnings, 0, 20),
], JSON_UNESCAPED_UNICODE);
