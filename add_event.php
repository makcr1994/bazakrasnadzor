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

$meLogin = (string)($currentUser['login'] ?? '');
$meName  = (string)($currentUser['full_name'] ?? '');

function is_my_booking(array $row, string $meLogin, string $meName): bool
{
    // Новые записи несут login; старые (до миграции events_02) — только ФИО.
    if ($meLogin !== '' && $row['login'] !== null && $row['login'] === $meLogin) {
        return true;
    }
    if ($row['login'] === null && $meName !== '' && $row['author'] === $meName) {
        return true;
    }
    return false;
}

// ===== Загрузка событий =====
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['get_events'])) {
    $events = [];
    try {
        // История старше месяца не нужна календарю — не тянем лишнее.
        $stmt = $pdo->query(
            "SELECT id, title, start, `end`, author, login
             FROM events
             WHERE `end` >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             ORDER BY start"
        );
        while ($row = $stmt->fetch()) {
            try {
                $utcStart = new DateTime($row['start'], new DateTimeZone('UTC'));
                $utcEnd = new DateTime($row['end'], new DateTimeZone('UTC'));
                $events[] = [
                    'id' => (int)$row['id'],
                    'title' => $row['title'],
                    'start' => $utcStart->setTimezone(new DateTimeZone('Asia/Krasnoyarsk'))->format('c'),
                    'end' => $utcEnd->setTimezone(new DateTimeZone('Asia/Krasnoyarsk'))->format('c'),
                    'author' => $row['author'],
                    'login' => $row['login'],
                    'mine' => is_my_booking($row, $meLogin, $meName),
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

// ===== Отмена брони =====
if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['csrf'] ?? null);
    if (!csrf_valid($token)) {
        http_response_code(403);
        echo json_encode(['error' => 'Недействительный запрос. Обновите страницу и попробуйте снова.']);
        exit;
    }
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Не указана запись']);
        exit;
    }
    try {
        $stmt = $pdo->prepare("SELECT id, author, login FROM events WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            http_response_code(404);
            echo json_encode(['error' => 'Запись не найдена']);
            exit;
        }
        if (!is_my_booking($row, $meLogin, $meName)) {
            http_response_code(403);
            echo json_encode(['error' => 'Отменять можно только свои записи']);
            exit;
        }
        $del = $pdo->prepare("DELETE FROM events WHERE id = :id");
        $del->execute([':id' => $id]);
        echo json_encode(['status' => 'success']);
    } catch (Throwable $e) {
        error_log('add_event delete: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Ошибка при отмене брони']);
    }
    exit;
}

// ===== Добавление события =====
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Недопустимый метод']);
    exit;
}

// Форма присылает JSON; за совместимость принимаем и классический POST.
$payload = $_POST;
$raw = file_get_contents('php://input');
if ($raw !== '' && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

// Защита от подделки запросов (CSRF).
if (!csrf_valid($payload['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['error' => 'Недействительный запрос. Обновите страницу и попробуйте снова.']);
    exit;
}

$title = trim((string)($payload['title'] ?? ''));
// Автор — всегда аутентифицированный сотрудник; имя из запроса игнорируется.
$start = (string)($payload['start'] ?? '');
$end = (string)($payload['end'] ?? '');

if ($title === '' || $start === '' || $end === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Заполните все поля']);
    exit;
}
if (mb_strlen($title) > 200) {
    http_response_code(400);
    echo json_encode(['error' => 'Тема слишком длинная (до 200 символов)']);
    exit;
}

try {
    // Ожидаем ISO-строку с явным смещением (+07:00), как формирует календарь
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

// Длительность: от 15 минут до 4 часов.
$durationSec = $endDt->getTimestamp() - $startDt->getTimestamp();
if ($durationSec < 15 * 60) {
    http_response_code(400);
    echo json_encode(['error' => 'Минимальная длительность записи — 15 минут']);
    exit;
}
if ($durationSec > 4 * 3600) {
    http_response_code(400);
    echo json_encode(['error' => 'Максимальная длительность записи — 4 часа']);
    exit;
}

// Нельзя бронировать прошлое (допуск 2 минут на задержку сети).
if ($startDt->getTimestamp() < time() - 120) {
    http_response_code(400);
    echo json_encode(['error' => 'Нельзя записать в прошлое']);
    exit;
}

// И не дальше, чем на 180 дней вперёд.
if ($startDt->getTimestamp() > time() + 180 * 86400) {
    http_response_code(400);
    echo json_encode(['error' => 'Запись доступна не дальше чем на 180 дней вперёд']);
    exit;
}

// Храним в UTC
$utcStart = $startDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
$utcEnd = $endDt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

try {
    // Проверка пересечения броней: два интервала пересекаются, если
    // start_нового < end_существующего И end_нового > start_существующего.
    $check = $pdo->prepare("SELECT COUNT(*) FROM events WHERE start < :end AND `end` > :start");
    $check->execute([':start' => $utcStart, ':end' => $utcEnd]);
    if ((int)$check->fetchColumn() > 0) {
        http_response_code(409);
        echo json_encode(['error' => 'Это время уже занято. Выберите другой интервал.']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO events (title, start, `end`, author, login) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$title, $utcStart, $utcEnd, $meName, $meLogin !== '' ? $meLogin : null]);

    echo json_encode(['status' => 'success', 'id' => (int)$pdo->lastInsertId()]);
} catch (Throwable $e) {
    error_log('add_event insert: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Ошибка при сохранении брони']);
}
exit;
