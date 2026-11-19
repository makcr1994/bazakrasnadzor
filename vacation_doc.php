<?php
/**
 * Документы «График отпусков».
 *
 * GET  vacation_doc.php?interval_id=N                      — скачать заполненное уведомление (DOCX)
 *      по своему интервалу (кадровик/админ — по любому).
 * GET  vacation_doc.php?action=download_template&doc_type=notice — скачать исходный шаблон
 *      для правки в Word (кадровик/админ).
 * POST vacation_doc.php (multipart, action=upload_template) — загрузить шаблон (кадровик/админ).
 *
 * Подстановка плейсхолдеров {{KEY}} выполняется в word/document.xml и заголовках/подвалах.
 * Порядок: сначала берётся шаблон, загруженный через интерфейс (последний по типу),
 * если его нет — файл templates/<doc_type>_template.docx из каталога сайта.
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/vacation_repository.php';

secure_session_start();

function doc_json(array $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function doc_fail(string $message, int $status = 400): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        doc_json(['ok' => false, 'message' => $message], $status);
    }
    http_response_code($status);
    exit(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
}

function doc_template_type(?string $t): string
{
    return $t === 'transfer' ? 'transfer' : 'notice';
}

/* ---------- Русские даты и склонения ---------- */

function doc_months(): array
{
    return [1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля', 5 => 'мая', 6 => 'июня',
            7 => 'июля', 8 => 'августа', 9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря'];
}

function doc_name_parts(string $fullName): array
{
    // full_name хранится как «Фамилия Имя Отчество»
    $parts = preg_split('/\s+/u', trim($fullName)) ?: [];
    $surname = $parts[0] ?? '';
    $name = $parts[1] ?? '';
    $patronymic = $parts[2] ?? '';
    return [$surname, $name, $patronymic];
}

/** Фамилия в дательном падеже по типовым окончаниям. Сложные случаи — как есть (правятся в Word). */
function doc_dative_surname(string $surname): string
{
    $s = trim($surname);
    $low = mb_strtolower($s);
    if ($low === '') return $s;
    if (preg_match('/ая$/u', $low)) return mb_substr($s, 0, -2) . 'ой';
    if (preg_match('/а$/u', $low))  return mb_substr($s, 0, -1) . 'ой';
    if (preg_match('/я$/u', $low))  return mb_substr($s, 0, -1) . 'е';
    if (preg_match('/(ов|ев|ёв|ин|ын)$/u', $low)) return $s . 'у';
    if (preg_match('/(ский|цкий)$/u', $low)) return mb_substr($s, 0, -2) . 'ому';
    if (preg_match('/(ой|ый)$/u', $low))     return mb_substr($s, 0, -2) . 'ому';
    if (preg_match('/ий$/u', $low))          return mb_substr($s, 0, -2) . 'ему';
    return $s;
}

/** Должность в дательном падеже: склоняем только первое слово, остальное не трогаем. */
function doc_dative_position(string $position): string
{
    $pos = trim($position);
    if ($pos === '') return $pos;
    $parts = preg_split('/\s+/u', $pos) ?: [$pos];
    $first = array_shift($parts);
    $rest = $parts ? ' ' . implode(' ', $parts) : '';
    $low = mb_strtolower($first);
    if (preg_match('/(ый|ой)$/u', $low)) return mb_substr($first, 0, -2) . 'ому' . $rest;
    if (preg_match('/ий$/u', $low))      return mb_substr($first, 0, -2) . 'ему' . $rest;
    if (preg_match('/ая$/u', $low))      return mb_substr($first, 0, -2) . 'ой' . $rest;
    if (preg_match('/яя$/u', $low))      return mb_substr($first, 0, -2) . 'ей' . $rest;
    if (preg_match('/а$/u', $low))       return mb_substr($first, 0, -1) . 'е' . $rest;
    if (preg_match('/я$/u', $low))       return mb_substr($first, 0, -1) . 'е' . $rest;
    if (preg_match('/[а-яё]$/u', $low))  return $first . 'у' . $rest; // согласный: Консультант → Консультанту
    return $pos;
}

/** Диапазон дат: «с 14 по 19 декабря 2026 года.» / через месяц — «с 28 декабря 2026 по 11 января 2027 года.» */
function doc_date_range(string $start, string $end): string
{
    $m = doc_months();
    $d1 = strtotime($start);
    $d2 = strtotime($end);
    if (!$d1 || !$d2) return date('j.n.Y', strtotime($start)) . '–' . date('j.n.Y', strtotime($end));
    $j1 = (int)date('j', $d1); $n1 = (int)date('n', $d1); $y1 = (int)date('Y', $d1);
    $j2 = (int)date('j', $d2); $n2 = (int)date('n', $d2); $y2 = (int)date('Y', $d2);
    if ($j1 === $j2)   return $j1 . ' ' . $m[$n1] . ' ' . $y1 . ' года.';
    if ($n1 === $n2 && $y1 === $y2) return 'с ' . $j1 . ' по ' . $j2 . ' ' . $m[$n2] . ' ' . $y2 . ' года.';
    return 'с ' . $j1 . ' ' . $m[$n1] . ' ' . $y1 . ' по ' . $j2 . ' ' . $m[$n2] . ' ' . $y2 . ' года.';
}

/** Подстановка плейсхолдеров в DOCX (замена в XML-частях архива). */
function docx_render(string $content, array $subs): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Расширение PHP ZipArchive недоступно на сервере.');
    }
    $src = tempnam(sys_get_temp_dir(), 'docx_src_');
    $dst = tempnam(sys_get_temp_dir(), 'docx_dst_');
    file_put_contents($src, $content);
    @unlink($dst);

    $zip = new ZipArchive();
    if ($zip->open($src) !== true) {
        @unlink($src);
        throw new RuntimeException('Не удалось прочитать шаблон DOCX.');
    }
    if (!$zip->extractTo($dst)) {
        $zip->close();
        @unlink($src);
        throw new RuntimeException('Не удалось распаковать шаблон DOCX.');
    }
    $zip->close();

    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst));
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dst) + 1));
        if (!preg_match('~^word/(document|header\d+|footer\d+)\.xml$~', $rel)) continue;
        $xml = file_get_contents($file->getPathname());
        if ($xml === false) continue;
        foreach ($subs as $key => $val) {
            $xml = str_replace('{{' . $key . '}}', htmlspecialchars($val, ENT_XML1, 'UTF-8'), $xml);
        }
        file_put_contents($file->getPathname(), $xml);
    }

    // пересборка архива
    $out = tempnam(sys_get_temp_dir(), 'docx_out_');
    @unlink($out);
    $new = new ZipArchive();
    if ($new->open($out, ZipArchive::CREATE) !== true) {
        throw new RuntimeException('Не удалось собрать DOCX.');
    }
    $it2 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst));
    foreach ($it2 as $file) {
        if (!$file->isFile()) continue;
        $rel = substr($file->getPathname(), strlen($dst) + 1);
        $new->addFile($file->getPathname(), $rel);
    }
    $new->close();
    $res = file_get_contents($out);
    @unlink($src);
    @unlink($out);
    if ($res === false) throw new RuntimeException('Не удалось собрать DOCX.');
    return $res;
}

/* ---------- Основная логика ---------- */

try {
    $repo = new VacationRepository(db('test'));
} catch (Throwable $e) {
    doc_fail('Модуль «График отпусков»: не настроена база данных. Выполните миграцию scripts/apply_migration_vacations_02.php.', 500);
}

$employee = $repo->ensureEmployee($currentUser);
$isAdmin = is_admin();
$isHr = (int)($employee['is_hr'] ?? 0) === 1;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ---------- Загрузка шаблона ---------- */
if ($method === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        doc_json(['ok' => false, 'message' => 'Недействительный CSRF-токен. Обновите страницу.'], 403);
    }
    if (($_POST['action'] ?? '') !== 'upload_template') {
        doc_json(['ok' => false, 'message' => 'Неизвестное действие.'], 400);
    }
    if (!$isHr && !$isAdmin) {
        doc_json(['ok' => false, 'message' => 'Загрузка шаблонов доступна кадровым сотрудникам и администратору.'], 403);
    }
    $type = doc_template_type($_POST['doc_type'] ?? 'notice');
    $file = $_FILES['file'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        doc_json(['ok' => false, 'message' => 'Файл не выбран.'], 400);
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        doc_json(['ok' => false, 'message' => 'Файл больше 5 МБ.'], 400);
    }
    if (!preg_match('/\.docx$/iu', (string)$file['name'])) {
        doc_json(['ok' => false, 'message' => 'Нужен файл .docx (не .doc). Сохраните документ в формате DOCX.'], 400);
    }
    if (!class_exists('ZipArchive')) {
        doc_json(['ok' => false, 'message' => 'Расширение PHP ZipArchive недоступно.'], 500);
    }
    $z = new ZipArchive();
    if ($z->open($file['tmp_name']) !== true || $z->locateName('word/document.xml') === false) {
        doc_json(['ok' => false, 'message' => 'Файл не является документом DOCX.'], 400);
    }
    $z->close();
    $content = file_get_contents($file['tmp_name']);
    if ($content === false) {
        doc_json(['ok' => false, 'message' => 'Не удалось прочитать файл.'], 500);
    }
    $repo->templateSave($type, (string)$file['name'], $content, $currentUser);
    doc_json(['ok' => true]);
}

/* ---------- Скачивание исходного шаблона ---------- */
if (($_GET['action'] ?? '') === 'download_template') {
    if (!$isHr && !$isAdmin) {
        doc_fail('Только для кадровых сотрудников и администратора.', 403);
    }
    $type = doc_template_type($_GET['doc_type'] ?? 'notice');
    $row = $repo->templateLatest($type);
    if ($row) {
        $filename = (string)$row['filename'];
        $content = (string)$row['content'];
    } else {
        $path = __DIR__ . '/templates/' . $type . '_template.docx';
        if (!is_file($path)) doc_fail('Шаблон не загружен: нет записи в базе и файла по умолчанию ' . $type . '_template.docx.', 404);
        $filename = basename($path);
        $content = (string)file_get_contents($path);
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Length: ' . strlen($content));
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
    echo $content;
    exit;
}

/* ---------- Уведомление по интервалу ---------- */
$intervalId = (int)($_GET['interval_id'] ?? 0);
if ($intervalId <= 0) doc_fail('Не указан интервал отпуска (interval_id).');

$pdo = db('test');
$stmt = $pdo->prepare(
    'SELECT vi.*, vr.employee_id, vr.year, vr.status AS request_status
     FROM vacation_intervals vi JOIN vacation_requests vr ON vr.id = vi.request_id
     WHERE vi.id = ?'
);
$stmt->execute([$intervalId]);
$iv = $stmt->fetch();
if (!$iv || $iv['status'] !== 'active') doc_fail('Интервал не найден или уже отозван.', 404);

$ownerId = (int)$iv['employee_id'];
if ($ownerId !== (int)$employee['id'] && !$isHr && !$isAdmin) {
    doc_fail('Уведомление можно скачать только по своему интервалу.', 403);
}

$owner = $repo->employeeById($ownerId);
if (!$owner) doc_fail('Сотрудник не найден.', 404);

$type = doc_template_type($_GET['doc_type'] ?? 'notice');
$row = $repo->templateLatest($type);
if ($row) {
    $templateName = (string)$row['filename'];
    $content = (string)$row['content'];
} else {
    $path = __DIR__ . '/templates/' . $type . '_template.docx';
    if (!is_file($path)) doc_fail('Шаблон не загружен: загрузите его в «Настройках» или положите файл templates/' . $type . '_template.docx.', 404);
    $templateName = basename($path);
    $content = (string)file_get_contents($path);
}

[$surname, $name, $patronymic] = doc_name_parts((string)$owner['full_name']);
$initials = mb_substr($name, 0, 1) . '.' . ($patronymic !== '' ? mb_substr($patronymic, 0, 1) . '.' : '');
$fioInitials = $surname . ' ' . $initials;
$fioDative = doc_dative_surname($surname) . ' ' . $initials;
$greetingWord = (preg_match('/на$/u', mb_strtolower($patronymic))) ? 'Уважаемая' : 'Уважаемый';
$noticeDate = '«' . date('j') . '».' . date('m.Y');

$subs = [
    'POSITION_DATIVE' => doc_dative_position((string)($owner['position'] ?? '')),
    'FIO_DATIVE'      => $fioDative,
    'NAME_PATRONYMIC' => trim($name . ' ' . $patronymic),
    'GREETING'        => $greetingWord . ' ' . trim($name . ' ' . $patronymic) . ',',
    'YEAR'            => (string)$iv['year'],
    'DAYS'            => (string)$iv['days'],
    'DATE_RANGE'      => doc_date_range((string)$iv['start_date'], (string)$iv['end_date']),
    'NOTICE_DATE'     => $noticeDate,
    'FIO_INITIALS'    => $fioInitials,
];

try {
    $out = docx_render($content, $subs);
} catch (Throwable $e) {
    doc_fail('Ошибка генерации документа: ' . $e->getMessage(), 500);
}

$downloadName = 'Уведомление_' . str_replace(' ', '_', $fioInitials) . '_с_' . date('d.m.Y', strtotime((string)$iv['start_date'])) . '.docx';
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Length: ' . strlen($out));
header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('X-Content-Type-Options: nosniff');
echo $out;
exit;
