<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function quiz_response(int $status, array $body)
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' ||
    strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0 ||
    ($_SERVER['HTTP_X_QUIZ_REQUEST'] ?? '') !== '1') {
    quiz_response(405, ['message' => 'Недопустимый запрос.']);
}

require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/quiz_config.php';
require_once __DIR__ . '/quiz_access.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secureCookie = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'httponly' => true,
            'secure' => $secureCookie,
            'samesite' => 'Strict',
        ]);
    } else {
        session_set_cookie_params(0, '/', '', $secureCookie, true);
    }
    session_start();
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    quiz_response(400, ['message' => 'Некорректные данные.']);
}

$action = $payload['action'] ?? null;
$mode = $payload['mode'] ?? null;
$modes = quiz_modes();
if (!is_string($mode) || !isset($modes[$mode])) {
    quiz_response(400, ['message' => 'Неизвестный режим тестирования.']);
}

// Возвращает активную попытку или завершает запрос.
function quiz_current_attempt(string $mode): array
{
    global $currentUser;
    $attempt = $_SESSION['quiz_attempt'] ?? null;
    if (!is_array($attempt) || $attempt['mode'] !== $mode || $attempt['user'] !== $currentUser['principal']) {
        quiz_response(409, ['message' => 'Тест не начат или уже завершён.']);
    }
    return $attempt;
}

if ($action === 'start') {
    if ($mode === 'official') {
        $password = $payload['password'] ?? null;
        if (!is_string($password) || !quiz_official_password_valid($password)) {
            $attempts = $_SESSION['quiz_wrong_password'] ?? [];
            $attempts = array_values(array_filter($attempts, static function ($time) {
                return $time > time() - 900;
            }));
            $attempts[] = time();
            $_SESSION['quiz_wrong_password'] = $attempts;
            quiz_response(count($attempts) >= 5 ? 429 : 403,
                ['message' => count($attempts) >= 5 ? 'Слишком много попыток. Повторите через 15 минут.' : 'Неверный пароль.']);
        }
        $attempts = $_SESSION['quiz_wrong_password'] ?? [];
        $attempts = array_filter($attempts, static function ($time) {
            return $time > time() - 900;
        });
        if (count($attempts) >= 5) {
            quiz_response(429, ['message' => 'Слишком много попыток. Повторите через 15 минут.']);
        }
        unset($_SESSION['quiz_wrong_password']);
    }

    // v70: вопросы берутся из БД (таблица quiz_questions). null = таблицы нет,
    // миграция v70 не выполнена — на проде это видно по отдельному сообщению.
    $questions = quiz_load_questions($mode);
    if ($questions === null) {
        error_log('quiz start: таблица quiz_questions отсутствует (не выполнена миграция v70)');
        quiz_response(500, ['message' => 'Банк вопросов теста ещё не готов. Обратитесь к администратору.']);
    }
    if (count($questions) < $modes[$mode]['count']) {
        error_log('quiz start: недостаточно вопросов в наборе ' . $mode . ': активных ' . count($questions));
        quiz_response(500, ['message' => 'В банке недостаточно активных вопросов. Обратитесь к администратору.']);
    }
    shuffle($questions);
    $questions = array_slice($questions, 0, $modes[$mode]['count']);
    foreach ($questions as $question) {
        if (!is_string($question['question'] ?? null) || !is_array($question['options'] ?? null) ||
            !isset($question['correct']) || !is_int($question['correct']) ||
            !isset($question['options'][$question['correct']])) {
            error_log('quiz start: ошибка формата вопроса в наборе ' . $mode);
            quiz_response(500, ['message' => 'Не удалось загрузить вопросы.']);
        }
    }

    try {
        $pdo = quiz_database();
        $table = $modes[$mode]['table'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            quiz_response(400, ['message' => 'Неизвестный режим тестирования.']);
        }
        $pdo->query("SELECT 1 FROM {$table} LIMIT 0");
    } catch (Throwable $error) {
        error_log('quiz preflight: ' . $error->getMessage());
        quiz_response(500, ['message' => 'Хранилище результатов пока не готово. Обратитесь к администратору.']);
    }

    $_SESSION['quiz_attempt'] = [
        'mode' => $mode,
        'user' => $currentUser['principal'],
        'name' => $currentUser['full_name'],
        'login' => quiz_user_login($currentUser),
        'questions' => $questions,
        'answers' => array_fill(0, count($questions), null),
        'deadline' => time() + $modes[$mode]['seconds'],
    ];
    $visible = array_map(static function ($question) {
        return [
            'question' => $question['question'],
            'options' => array_values($question['options']),
        ];
    }, $questions);
    quiz_response(200, ['questions' => $visible, 'seconds' => $modes[$mode]['seconds']]);
}

// Ответ на один вопрос: фиксируется на сервере сразу и больше не меняется.
if ($action === 'answer') {
    $attempt = quiz_current_attempt($mode);
    if (time() > $attempt['deadline'] + 5) {
        unset($_SESSION['quiz_attempt']);
        quiz_response(409, ['message' => 'Время теста истекло. Начните заново.']);
    }
    $index = $payload['index'] ?? null;
    $answer = $payload['answer'] ?? null;
    if (!is_int($index) || $index < 0 || $index >= count($attempt['questions'])) {
        quiz_response(400, ['message' => 'Некорректный номер вопроса.']);
    }
    $question = $attempt['questions'][$index];
    if ($answer !== null && (!is_int($answer) || !array_key_exists($answer, $question['options']))) {
        quiz_response(400, ['message' => 'Некорректный ответ на вопрос.']);
    }
    if (is_array($attempt['answers'][$index] ?? null)) {
        // Ответ на этот вопрос уже зафиксирован — повторно изменить нельзя.
        $previous = $attempt['answers'][$index];
        quiz_response(200, [
            'accepted' => false,
            'selected' => (int)$previous['selected'],
            'correct' => $previous['correct'],
            'correctIndex' => (int)$previous['correctIndex'],
        ]);
    }
    $correct = $answer === $question['correct'];
    $attempt['answers'][$index] = [
        'selected' => $answer,
        'correct' => $correct,
        'correctIndex' => $question['correct'],
    ];
    $_SESSION['quiz_attempt'] = $attempt;
    quiz_response(200, [
        'accepted' => true,
        'selected' => $answer,
        'correct' => $correct,
        'correctIndex' => $question['correct'],
    ]);
}

if ($action === 'finish') {
    $attempt = quiz_current_attempt($mode);
    if (time() > $attempt['deadline'] + 5) {
        unset($_SESSION['quiz_attempt']);
        quiz_response(409, ['message' => 'Время теста истекло. Начните заново.']);
    }
    // Ответы берутся только из сессии: то, что зафиксировано в момент ответа на вопрос.
    $answers = $attempt['answers'];
    $questions = $attempt['questions'];
    $correct = 0;
    $answeredCount = 0;
    foreach ($questions as $index => $question) {
        $recorded = $answers[$index] ?? null;
        if (is_array($recorded)) {
            $answeredCount++;
            if ($recorded['selected'] === $question['correct']) {
                $correct++;
            }
        }
    }
    if ($answeredCount < count($questions)) {
        quiz_response(409, ['message' => 'Ответьте на все вопросы перед завершением теста.']);
    }

    $resultId = 0;
    try {
        $pdo = quiz_database();
        // Названия таблиц выбираются только из конфига, клиент их не передаёт.
        $table = $modes[$mode]['table'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            quiz_response(400, ['message' => 'Неизвестный режим тестирования.']);
        }
        $statement = $pdo->prepare(
            "INSERT INTO {$table} (full_name, user_login, correct_answers, total_questions, test_date) VALUES (?, ?, ?, ?, NOW())"
        );
        $statement->execute([$attempt['name'], $attempt['login'], $correct, count($questions)]);
        $resultId = (int)$pdo->lastInsertId();
    } catch (Throwable $error) {
        error_log('quiz finish: ' . $error->getMessage());
        quiz_response(500, ['message' => 'Результат не сохранён. Повторите завершение теста.']);
    }

    // Подробный лог ответов по каждому вопросу (для страницы «Ответы» и выгрузки в CSV).
    try {
        $logStmt = $pdo->prepare(
            "INSERT INTO quiz_answer_log (result_id, user_login, full_name, mode, test_date, question_index, question_text, selected_text, correct_text, is_correct) VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)"
        );
        foreach ($questions as $index => $question) {
            $recorded = $answers[$index];
            $logStmt->execute([
                $resultId,
                $attempt['login'],
                $attempt['name'],
                $mode,
                $index + 1,
                $question['question'],
                $question['options'][$recorded['selected']],
                $question['options'][$question['correct']],
                $recorded['selected'] === $question['correct'] ? 1 : 0,
            ]);
        }
    } catch (Throwable $error) {
        error_log('quiz answer log: ' . $error->getMessage());
        // Лог не критичен для итога теста: основной результат уже сохранён.
    }
    unset($_SESSION['quiz_attempt']);
    quiz_response(200, ['correct' => $correct, 'total' => count($questions), 'name' => $attempt['name'], 'saved' => true]);
}

quiz_response(400, ['message' => 'Неизвестное действие.']);
