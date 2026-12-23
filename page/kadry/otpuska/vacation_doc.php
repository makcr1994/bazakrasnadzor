<?php
/**
 * Документы «График отпусков». DOCX собирается через ZipArchive, если расширение
 * доступно, иначе — классом ZipNative на чистом PHP (deflate через gzinflate,
 * сборка методом store). Все исключения возвращаются JSON-ом и пишутся в error_log.
 *
 * GET  vacation_doc.php?interval_id=N                      — скачать заполненное уведомление (DOCX)
 *      по своему интервалу (кадровик/админ — по любому).
 * GET  vacation_doc.php?action=download_template&doc_type=notice — скачать исходный шаблон
 *      для правки в Word (кадровик/админ).
 * POST vacation_doc.php (multipart, action=upload_template) — загрузить шаблон (кадровик/админ).
 */

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../../auth.php';
require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/vacation_repository.php';

secure_session_start();

/** Мини-реализация ZIP (только то, что нужно для DOCX): чтение deflate/store + сборка store. */
final class ZipNative
{
    /** @return array<string,string> имя файла внутри архива => содержимое */
    public static function extractAll(string $bytes): array
    {
        $eocdPos = strrpos($bytes, "PK\x05\x06");
        if ($eocdPos === false) {
            throw new RuntimeException('Файл не является ZIP-архивом.');
        }
        $e = unpack('Vsig/vdisk/vcddisk/ventries_disk/vtotal/Vcdsize/Vcdoffset/vcomment', substr($bytes, $eocdPos, 22));
        $pos = $e['cdoffset'];
        $files = [];
        for ($i = 0; $i < $e['total']; $i++) {
            if (substr($bytes, $pos, 4) !== "PK\x01\x02") {
                throw new RuntimeException('Повреждённая структура ZIP (центральный каталог).');
            }
            $h = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen/vcommentlen/vdiskn/viattr/Veattr/Vlocal', substr($bytes, $pos, 46));
            $name = substr($bytes, $pos + 46, $h['namelen']);
            $pos += 46 + $h['namelen'] + $h['extralen'] + $h['commentlen'];
            $lo = $h['local'];
            $lh = unpack('Vsig/vver/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen', substr($bytes, $lo, 30));
            $dataStart = $lo + 30 + $lh['namelen'] + $lh['extralen'];
            // для потоковых ZIP (бит 3) размеры берём из центрального каталога
            $csize = ($lh['flags'] & 0x08) ? $h['csize'] : $lh['csize'];
            $method = ($lh['flags'] & 0x08) ? $h['method'] : $lh['method'];
            $raw = substr($bytes, $dataStart, $csize);
            if ((int)$method === 8) {
                $content = gzinflate($raw);
                if ($content === false) {
                    throw new RuntimeException('Не удалось распаковать запись ' . $name . '.');
                }
            } else {
                $content = $raw;
            }
            if (substr($name, -1) === '/') {
                continue; // каталог
            }
            $files[$name] = (string)$content;
        }
        return $files;
    }

    /** Собирает ZIP (метод store, без сжатия) из массива имя => содержимое. */
    public static function buildZip(array $files): string
    {
        $t = getdate();
        $dosTime = (($t['hours'] & 0x1f) << 11) | (($t['minutes'] & 0x3f) << 5) | (($t['seconds'] >> 1) & 0x1f);
        $dosDate = ((($t['year'] - 1980) & 0x7f) << 9) | (($t['mon'] & 0xf) << 5) | ($t['mday'] & 0x1f);
        $out = '';
        $cd = '';
        $offset = 0;
        foreach ($files as $name => $content) {
            $nb = str_replace('\\', '/', (string)$name);
            $content = (string)$content;
            $crc = (int)sprintf('%u', crc32($content));
            $len = strlen($content);
            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $len, $len, strlen($nb), 0)
                  . $nb . $content;
            $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate, $crc, $len, $len, strlen($nb), 0, 0, 0, 0, 0, $offset)
                 . $nb;
            $offset += 30 + strlen($nb) + $len;
        }
        $out .= $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($cd), $offset, 0);
        return $out;
    }
}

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
    return $t === 'transfer' ? 'transfer' : ($t === 'unpaid' ? 'unpaid' : 'notice');
}

/* ---------- Русские даты и склонения ---------- */

function doc_months(): array
{
    return [1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля', 5 => 'мая', 6 => 'июня',
            7 => 'июля', 8 => 'августа', 9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря'];
}

/** full_name хранится как «Фамилия Имя Отчество» — разбираем на части. */
function doc_name_parts(string $fullName): array
{
    $parts = preg_split('/\s+/u', trim($fullName)) ?: [];
    return [$parts[0] ?? '', $parts[1] ?? '', $parts[2] ?? ''];
}

/** Фамилия в дательном падеже по типовым окончаниям. Сложные случаи остаются как есть (правятся в Word). */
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

/** Должность в дательном падеже: склоняем только первое слово, остальное — как есть. */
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


/** Родительный падеж должности («государственного инспектора») — для шапки заявления. */
function doc_genitive_position(string $position): string
{
    $pos = trim($position);
    if ($pos === '') return $pos;
    $parts = preg_split('/\s+/u', $pos) ?: [$pos];
    $first = array_shift($parts);
    $rest = $parts ? ' ' . implode(' ', $parts) : '';
    $low = mb_strtolower($first);
    if (preg_match('/(ый|ой)$/u', $low)) return mb_substr($first, 0, -2) . 'ого' . $rest;
    if (preg_match('/ий$/u', $low))      return mb_substr($first, 0, -2) . 'его' . $rest;
    if (preg_match('/ая$/u', $low))      return mb_substr($first, 0, -2) . 'ой' . $rest;
    if (preg_match('/яя$/u', $low))      return mb_substr($first, 0, -2) . 'ей' . $rest;
    if (preg_match('/а$/u', $low))       return mb_substr($first, 0, -1) . 'ы' . $rest;
    if (preg_match('/я$/u', $low))       return mb_substr($first, 0, -1) . 'и' . $rest;
    if (preg_match('/[а-яё]$/u', $low))  return $first . 'а' . $rest;
    return $pos;
}

/** Отдел для «отдела …» в родительном падеже: слово «Отдел…» в начале отсекается. */
function doc_department_gen(string $department): string
{
    $dep = trim((string)$department);
    if ($dep === '') return '';
    if (mb_stripos($dep, 'отдел') === 0) {
        $dep = trim(mb_substr($dep, 5));
    }
    return $dep;
}

/** Диапазон дат: «с 14 по 19 декабря 2026 года.» / через месяц — «с 28 декабря 2026 по 11 января 2027 года.» */
function doc_date_range(string $start, string $end): string
{
    $m = doc_months();
    $d1 = strtotime($start);
    $d2 = strtotime($end);
    if (!$d1 || !$d2) return date('j.n.Y', (int)$d1) . '–' . date('j.n.Y', (int)$d2);
    $j1 = (int)date('j', $d1); $n1 = (int)date('n', $d1); $y1 = (int)date('Y', $d1);
    $j2 = (int)date('j', $d2); $n2 = (int)date('n', $d2); $y2 = (int)date('Y', $d2);
    if ($j1 === $j2)   return $j1 . ' ' . $m[$n1] . ' ' . $y1 . ' года.';
    if ($n1 === $n2 && $y1 === $y2) return 'с ' . $j1 . ' по ' . $j2 . ' ' . $m[$n2] . ' ' . $y2 . ' года.';
    return 'с ' . $j1 . ' ' . $m[$n1] . ' ' . $y1 . ' по ' . $j2 . ' ' . $m[$n2] . ' ' . $y2 . ' года.';
}

/** Замена плейсхолдеров {{KEY}} в строке XML. */
function docx_substitute(string $xml, array $subs): string
{
    foreach ($subs as $key => $val) {
        $xml = str_replace('{{' . $key . '}}', htmlspecialchars((string)$val, ENT_XML1, 'UTF-8', ENT_QUOTES, 'UTF-8'), $xml);
    }
    return $xml;
}

/** Подстановка плейсхолдеров {{KEY}} в XML-части DOCX. */
function docx_render(string $content, array $subs): string
{
    if (class_exists('ZipArchive')) {
        $src = tempnam(sys_get_temp_dir(), 'docx_src_');
        $dir = sys_get_temp_dir() . '/docx_dir_' . uniqid('', true);
        file_put_contents($src, $content);
        $zip = new ZipArchive();
        if ($zip->open($src) !== true) {
            @unlink($src);
            throw new RuntimeException('Не удалось прочитать шаблон DOCX.');
        }
        if (!$zip->extractTo($dir)) {
            $zip->close();
            @unlink($src);
            throw new RuntimeException('Не удалось распаковать шаблон DOCX.');
        }
        $zip->close();
        @unlink($src);

        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            if (!preg_match('~^word/(document|header\d+|footer\d+)\.xml$~', $rel)) continue;
            $xml = file_get_contents($file->getPathname());
            if ($xml !== false) {
                file_put_contents($file->getPathname(), docx_substitute($xml, $subs));
            }
        }

        $out = tempnam(sys_get_temp_dir(), 'docx_out_');
        @unlink($out);
        $new = new ZipArchive();
        if ($new->open($out, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Не удалось собрать DOCX.');
        }
        $it2 = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($it2 as $file) {
            if (!$file->isFile()) continue;
            $new->addFile($file->getPathname(), substr($file->getPathname(), strlen($dir) + 1));
        }
        $new->close();
        $res = file_get_contents($out);
        @unlink($out);
        doc_rrmdir($dir);
        if ($res === false) throw new RuntimeException('Не удалось собрать DOCX.');
        return $res;
    }

    // fallback: чистый PHP без ZipArchive
    $files = ZipNative::extractAll($content);
    if (!isset($files['word/document.xml'])) {
        throw new RuntimeException('В шаблоне нет word/document.xml — это не DOCX.');
    }
    foreach ($files as $name => &$xml) {
        if (!preg_match('~^word/(document|header\d+|footer\d+)\.xml$~', $name)) continue;
        $xml = docx_substitute($xml, $subs);
    }
    unset($xml);
    return ZipNative::buildZip($files);
}

function doc_rrmdir(string $dir): void
{
    foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $item) {
        $path = $dir . '/' . $item;
        is_dir($path) ? doc_rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}

/* ---------- Основная логика ---------- */

try {
    $repo = new VacationRepository(db('test'));
} catch (Throwable $e) {
    doc_fail('Модуль «График отпусков»: не настроена база данных. Выполните миграцию scripts/apply_migration_vacations_02.php.', 500);
}

function doc_admin_detail(Throwable $e): string
{
    $msg = $e->getMessage();
    return $msg !== '' ? $msg : 'внутренняя ошибка (см. error.log)';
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
    $content = file_get_contents($file['tmp_name']);
    if ($content === false) {
        doc_json(['ok' => false, 'message' => 'Не удалось прочитать файл.'], 500);
    }
    try {
        if (class_exists('ZipArchive')) {
            $z = new ZipArchive();
            $checkHasDoc = ($z->open($file['tmp_name']) === true && $z->locateName('word/document.xml') !== false);
            $z->close();
        } else {
            $checkHasDoc = isset(ZipNative::extractAll($content)['word/document.xml']);
        }
    } catch (Throwable $e) {
        doc_json(['ok' => false, 'message' => 'Файл не является документом DOCX: ' . $e->getMessage()], 400);
    }
    if (!$checkHasDoc) {
        doc_json(['ok' => false, 'message' => 'В файле нет word/document.xml — это не DOCX.'], 400);
    }
    try {
        $repo->templateSave($type, (string)$file['name'], $content, (string)($employee['login'] ?? ''));
    } catch (Throwable $e) {
        error_log('vacation_doc upload_template: ' . $e->__toString());
        $detail = ($isHr || $isAdmin) ? doc_admin_detail($e) : '';
        $msg = $e instanceof PDOException || stripos($e->getMessage(), 'exist') !== false
            ? 'Таблица vacation_templates не создана. Выполните миграцию: php /opt/baza1-src/scripts/apply_migration_vacations_02.php'
            : 'Ошибка сохранения шаблона: ' . doc_admin_detail($e);
        doc_json(['ok' => false, 'message' => $msg], 500);
    }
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
        $path = __DIR__ . '/../../../templates/' . $type . '_template.docx';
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
try {
    $stmt->execute([$intervalId]);
} catch (Throwable $e) {
    error_log('vacation_doc interval: ' . $e->__toString());
    doc_fail('Таблица vacation_intervals недоступна: ' . doc_admin_detail($e), 500);
}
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
    $content = (string)$row['content'];
} else {
    $path = __DIR__ . '/../../../templates/' . $type . '_template.docx';
    if (!is_file($path)) doc_fail('Шаблон не загружен: загрузите его в «Настройках» или положите файл templates/' . $type . '_template.docx.', 404);
    $content = (string)file_get_contents($path);
}

[$surname, $name, $patronymic] = doc_name_parts((string)$owner['full_name']);
$initials = mb_substr($name, 0, 1) . '.' . ($patronymic !== '' ? mb_substr($patronymic, 0, 1) . '.' : '');
$fioInitials = trim($surname . ' ' . $initials);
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
    'FULL_NAME'       => (string)$owner['full_name'],
    'POSITION_NOM'    => trim((string)($owner['position'] ?? '')),
    'POSITION_GEN'    => doc_genitive_position((string)($owner['position'] ?? '')),
    'DEPARTMENT'      => doc_department_gen((string)($owner['department'] ?? '')),
    'DOC_DATE'        => date('d.m.Y'),
];

try {
    $out = docx_render($content, $subs);
} catch (Throwable $e) {
    error_log('vacation_doc render: ' . $e->__toString());
    doc_fail('Ошибка генерации документа: ' . doc_admin_detail($e), 500);
}

$downloadName = ($type === 'transfer' ? 'Заявление_о_переносе_' : ($type === 'unpaid' ? 'Заявление_без_содержания_' : 'Уведомление_'))
    . str_replace(' ', '_', $fioInitials) . '_с_' . date('d.m.Y', strtotime((string)$iv['start_date'])) . '.docx';
header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Length: ' . strlen($out));
header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('X-Content-Type-Options: nosniff');
echo $out;
exit;
