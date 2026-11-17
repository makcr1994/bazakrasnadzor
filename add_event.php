<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

// Все времена хранятся в UTC, отдаются в зоне Asia/Krasnoyarsk (+7).
date_default_timezone_set('Asia/Krasnoyarsk');

header('Content-Type: application/json; charset=utf-8');
// Календарь всегда должен получать свежие данные: без этого браузер
// или прокси могут показать устаревший ответ из кэша.
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

try {
    $pdo = db('test');
} catch (Throwable $e) {
    error_log('add_event db: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'База данных недоступна']);
    exit;
}

// ===== Загрузка событий =====
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['get_events'])) {
    $events = [];
    try {
        $stmt = $pdo->query("SELECT title, start, end, author FROM events");
        while ($row = $stmt->fetch()) {
            try {
                $utcStart = new DateTime($row['start'], new DateTimeZone('UTC'));
                $utcEnd = new DateTime($row['end'], new DateTimeZone('UTC'));
                $events[] = [
                    'title' => $row['title'],
                    'start' => $utcStart->setTimezone(new DateTimeZone('Asia/Krasnoyarsk'))->format('c'),
                    'end' => $utcEnd->setTimezone(new DateTimeZone('Asia/Krasnoyarsk'))->format('c'),
                    'author' => $row['author'],
                ];
            } catch (Exception $e) {
                continue; // пропускаем события с некорректной датой
            }
        }
    } catch (Throwable $e) {
        error_log('add_event list: ' . $e->getMessage());
    }
    echo json_encode($events);
    exit;
}

// ===== Добавление события =====
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Недопустимый метод']);
    exit;
}

// Защита от подделки запросов (CSRF): токен генерируется в kalendar.php
if (!csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Недействительный запрос. Обновите страницу и попробуйте снова.']);
    exit;
}

$title = trim((string)($_POST['title'] ?? ''));
// Автор — всегда аутентифицированный сотрудник, имя из формы игнорируется.
$author = (string)($currentUser['full_name'] ?? '');
$start = (string)($_POST['start'] ?? '');
$end = (string)($_POST['end'] ?? '');

if ($title === '' || $start === '' || $end === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Заполните все поля']);
    exit;
}

try {
    // Ожидаем ISO-строку с явным смещением (+07:00), как формирует kalendar.php
    $startDt = new DateTime($start);
    $endDt = new DateTime($end);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => 'Некорректные даты']);
    exit;
}

if ($endDt <= $startDt) {
    http_response_code(400);
    echo json_encode(['error' => 'Время окончания должно быть позже времени начала']);
    exit;
}

// Храним в UTC
$utcStart = $startDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$utcEnd = $endDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

try {
    // Проверка пересечения броней: два интервала пересекаются, если
    // start_нового < end_существующего И end_нового > start_существующего.
    $check = $pdo->prepare("SELECT COUNT(*) FROM events WHERE start < :end AND end > :start");
    $check->execute([':start' => $utcStart, ':end' => $utcEnd]);
    if ((int)$check->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['error' => 'Это время уже занято. Выберите другой интервал.']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO events (title, start, end, author) VALUES (?, ?, ?, ?)");
    $stmt->execute([$title, $utcStart, $utcEnd, $author]);

    echo json_encode(['status' => 'success']);
} catch (Throwable $e) {
    error_log('add_event insert: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка при сохранении брони']);
}
exit;
