<?php
/*
 * Редактор вопросов тестирования — патч v70.
 * Вопросы хранятся в БД Test (таблица quiz_questions, миграция v70).
 * Только для администраторов портала (как admin_settings.php).
 * Возможности: список по типу теста с поиском и пагинацией, добавление и
 * редактирование, удаление, смена порядка (вверх/вниз), активация/деактивация,
 * экспорт JSON (бэкап) и импорт JSON с валидацией и предпросмотром до применения.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/page/testirovanie/quiz_config.php';

secure_session_start();

if (!is_admin()) {
    http_response_code(403);
    exit('Доступ только для администраторов портала.');
}

function ha(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

const QUIZ_ADMIN_MODES = ['official' => 'Официальный тест', 'practice' => 'Пробный тест'];
const QUIZ_ADMIN_MIN_OPTIONS = 2;
const QUIZ_ADMIN_MAX_OPTIONS = 10;
const QUIZ_ADMIN_MAX_FILE = 2097152; // 2 МБ

$pdo = quiz_database();

/** Устанавливает flash-сообщение и делает редирект на страницу редактора. */
function quiz_admin_redirect(string $type, string $text): void
{
    $_SESSION['quiz_admin_flash'] = ['type' => $type, 'text' => $text];
    header('Location: /admin_quiz_questions.php');
    exit;
}

/** Валидация одного вопроса из импортируемого JSON. Возвращает список ошибок. */
function quiz_admin_import_errors(array $q): array
{
    $errors = [];
    if (!isset($q['question']) || !is_string($q['question']) || trim($q['question']) === '') {
        $errors[] = 'нет текста вопроса';
    } elseif (mb_strlen($q['question'], 'UTF-8') > 5000) {
        $errors[] = 'текст вопроса длиннее 5000 символов';
    }
    if (!isset($q['options']) || !is_array($q['options'])
        || count($q['options']) < QUIZ_ADMIN_MIN_OPTIONS || count($q['options']) > QUIZ_ADMIN_MAX_OPTIONS) {
        $errors[] = 'вариантов должно быть от ' . QUIZ_ADMIN_MIN_OPTIONS . ' до ' . QUIZ_ADMIN_MAX_OPTIONS;
    } else {
        foreach ($q['options'] as $option) {
            if (!is_string($option) || trim($option) === '') {
                $errors[] = 'есть пустой вариант';
                break;
            }
        }
        if (!isset($q['correct']) || !is_int($q['correct'])) {
            $errors[] = 'correct не является целым числом';
        } elseif ($q['correct'] < 0 || $q['correct'] >= count($q['options'])) {
            $errors[] = 'correct вне диапазона вариантов';
        }
    }
    return $errors;
}

/** Разбор и валидация загруженного JSON. Возвращает [данные, ошибки]. */
function quiz_admin_parse_import(string $raw): array
{
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return [null, ['Файл не является корректным JSON: ' . json_last_error_msg()]];
    }
    // Допускается либо полный формат {official: [...], practice: [...]},
    // либо массив вопросов одного типа (тогда нужно указать тип в поле mode).
    $requestedMode = (string)($_POST['mode'] ?? '');
    if (!isset($data['official']) && !isset($data['practice'])) {
        // Возможно, это просто массив вопросов — применяем к выбранному типу.
        if (isset($data[0]) && is_array($data[0]) && array_key_exists($requestedMode, QUIZ_ADMIN_MODES)) {
            $data = [$requestedMode => $data];
        } else {
            return [null, ['Ожидается объект с ключами "official" и/или "practice" (массивы вопросов).']];
        }
    }
    $parsed = [];
    $errors = [];
    foreach ($data as $mode => $questions) {
        if (!array_key_exists($mode, QUIZ_ADMIN_MODES)) {
            $errors[] = "неизвестный тип теста: \"{$mode}\"";
            continue;
        }
        if (!is_array($questions)) {
            $errors[] = "набор \"{$mode}\" не является массивом";
            continue;
        }
        if (count($questions) > 10000) {
            $errors[] = "набор \"{$mode}\": слишком много вопросов (более 10000)";
            continue;
        }
        $clean = [];
        foreach ($questions as $i => $q) {
            $errs = quiz_admin_import_errors(is_array($q) ? $q : []);
            if ($errs !== []) {
                $errors[] = "{$mode}, вопрос №" . ($i + 1) . ": " . implode('; ', $errs);
            } else {
                $clean[] = [
                    'question' => trim($q['question']),
                    'options' => array_values(array_map('strval', $q['options'])),
                    'correct' => (int)$q['correct'],
                ];
            }
        }
        $parsed[$mode] = $clean;
    }
    if ($errors !== []) {
        return [null, $errors];
    }
    if ($parsed === []) {
        return [null, ['В файле нет ни одного набора вопросов.']];
    }
    return [$parsed, []];
}

/* ==================== POST-действия ==================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Недействительный CSRF-токен.');
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $mode = (string)($_POST['mode'] ?? '');
        $question = trim((string)($_POST['question_text'] ?? ''));
        // Пустые строки допустимы только в хвосте списка: иначе индекс
        // правильного ответа сдвинется. Так радиокнопка всегда показывает
        // ровно тот вариант, который отметил администратор.
        $rawOptions = array_map('trim', (array)($_POST['options'] ?? []));
        $lastFilled = -1;
        foreach ($rawOptions as $i => $o) {
            if ($o !== '') {
                $lastFilled = (int)$i;
            }
        }
        $correct = isset($_POST['correct']) ? (int)$_POST['correct'] : -1;
        $hasGap = false;
        for ($i = 0; $i <= $lastFilled; $i++) {
            if (!isset($rawOptions[$i]) || $rawOptions[$i] === '') {
                $hasGap = true;
                break;
            }
        }
        if ($hasGap) {
            quiz_admin_redirect('error', 'Среди вариантов есть пустое поле — заполните его или очистите лишние поля в конце списка.');
        }
        $options = $lastFilled >= 0 ? array_slice($rawOptions, 0, $lastFilled + 1) : [];

        if (!array_key_exists($mode, QUIZ_ADMIN_MODES)) {
            quiz_admin_redirect('error', 'Неизвестный тип теста.');
        }
        if ($question === '' || mb_strlen($question, 'UTF-8') > 5000) {
            quiz_admin_redirect('error', 'Текст вопроса обязателен и не длиннее 5000 символов.');
        }
        if (count($options) < QUIZ_ADMIN_MIN_OPTIONS || count($options) > QUIZ_ADMIN_MAX_OPTIONS) {
            quiz_admin_redirect('error', 'Вариантов должно быть от ' . QUIZ_ADMIN_MIN_OPTIONS . ' до ' . QUIZ_ADMIN_MAX_OPTIONS . '.');
        }
        if ($correct < 0 || $correct >= count($options)) {
            quiz_admin_redirect('error', 'Правильный ответ должен быть одним из заполненных вариантов (отметьте радиокнопкой).');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT id FROM quiz_questions WHERE id = :id');
            $stmt->execute([':id' => $id]);
            if (!$stmt->fetch()) {
                quiz_admin_redirect('error', 'Вопрос не найден.');
            }
            $update = $pdo->prepare(
                'UPDATE quiz_questions
                 SET mode = :mode, question_text = :question, options_json = :options,
                     correct_index = :correct, updated_at = NOW()
                 WHERE id = :id'
            );
            $update->execute([
                ':mode' => $mode,
                ':question' => $question,
                ':options' => json_encode($options, JSON_UNESCAPED_UNICODE),
                ':correct' => $correct,
                ':id' => $id,
            ]);
            quiz_admin_redirect('ok', 'Вопрос №' . $id . ' обновлён.');
        }

        // Новый вопрос: в конец списка выбранного типа.
        $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM quiz_questions WHERE mode = :mode');
        $maxStmt->execute([':mode' => $mode]);
        $nextSort = (int)$maxStmt->fetchColumn() + 1;
        $insert = $pdo->prepare(
            'INSERT INTO quiz_questions (mode, question_text, options_json, correct_index, is_active, sort_order)
             VALUES (:mode, :question, :options, :correct, 1, :sort)'
        );
        $insert->execute([
            ':mode' => $mode,
            ':question' => $question,
            ':options' => json_encode($options, JSON_UNESCAPED_UNICODE),
            ':correct' => $correct,
            ':sort' => $nextSort,
        ]);
        quiz_admin_redirect('ok', 'Вопрос добавлен в набор «' . QUIZ_ADMIN_MODES[$mode] . '» (№' . $pdo->lastInsertId() . ').');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $delete = $pdo->prepare('DELETE FROM quiz_questions WHERE id = :id');
        $delete->execute([':id' => $id]);
        quiz_admin_redirect('ok', 'Вопрос №' . $id . ' удалён.');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $update = $pdo->prepare('UPDATE quiz_questions SET is_active = 1 - is_active, updated_at = NOW() WHERE id = :id');
        $update->execute([':id' => $id]);
        quiz_admin_redirect('ok', 'Активность вопроса №' . $id . ' переключена.');
    }

    if ($action === 'move') {
        $id = (int)($_POST['id'] ?? 0);
        $dir = ($_POST['dir'] ?? '') === 'up' ? 'up' : 'down';
        $stmt = $pdo->prepare('SELECT id, mode, sort_order FROM quiz_questions WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $current = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$current) {
            quiz_admin_redirect('error', 'Вопрос не найден.');
        }
        $allStmt = $pdo->prepare('SELECT id, sort_order FROM quiz_questions WHERE mode = :mode ORDER BY sort_order ASC, id ASC');
        $allStmt->execute([':mode' => $current['mode']]);
        $all = $allStmt->fetchAll(PDO::FETCH_ASSOC);
        $index = null;
        foreach ($all as $i => $row) {
            if ((int)$row['id'] === $id) {
                $index = $i;
                break;
            }
        }
        if ($index === null) {
            quiz_admin_redirect('error', 'Вопрос не найден в наборе.');
        }
        $swapIndex = $dir === 'up' ? $index - 1 : $index + 1;
        if ($swapIndex < 0 || $swapIndex >= count($all)) {
            quiz_admin_redirect('ok', 'Вопрос уже в крайнем положении.');
        }
        $a = $all[$index];
        $b = $all[$swapIndex];
        $update = $pdo->prepare('UPDATE quiz_questions SET sort_order = :sort, updated_at = NOW() WHERE id = :id');
        $update->execute([':sort' => $b['sort_order'], ':id' => $a['id']]);
        $update->execute([':sort' => $a['sort_order'], ':id' => $b['id']]);
        quiz_admin_redirect('ok', 'Порядок изменён.');
    }

    if ($action === 'import_preview') {
        if (!isset($_FILES['import_file']) || !is_uploaded_file($_FILES['import_file']['tmp_name'] ?? '')) {
            quiz_admin_redirect('error', 'Файл не загружен.');
        }
        if (($_FILES['import_file']['size'] ?? 0) > QUIZ_ADMIN_MAX_FILE) {
            quiz_admin_redirect('error', 'Файл больше 2 МБ — проверьте содержимое.');
        }
        $raw = (string)file_get_contents($_FILES['import_file']['tmp_name']);
        [$parsed, $errors] = quiz_admin_parse_import($raw);
        if ($parsed === null) {
            $_SESSION['quiz_admin_flash'] = ['type' => 'error', 'text' => 'Файл отклонён: ' . implode(' | ', array_slice($errors, 0, 10))];
            header('Location: /admin_quiz_questions.php');
            exit;
        }
        // Счётчики существующих — для предпросмотра «было N, станет M».
        $existing = [];
        foreach (array_keys($parsed) as $m) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM quiz_questions WHERE mode = :mode');
            $stmt->execute([':mode' => $m]);
            $existing[$m] = (int)$stmt->fetchColumn();
        }
        $_SESSION['quiz_admin_import'] = [
            'data' => $parsed,
            'existing' => $existing,
            'ts' => time(),
        ];
        header('Location: /admin_quiz_questions.php?import_preview=1');
        exit;
    }

    if ($action === 'import_apply') {
        $stored = $_SESSION['quiz_admin_import'] ?? null;
        if (!is_array($stored) || !isset($stored['data']) || time() - (int)($stored['ts'] ?? 0) > 3600) {
            quiz_admin_redirect('error', 'Предпросмотр импорта устарел — загрузите файл заново.');
        }
        $parsed = $stored['data'];
        $applied = [];
        try {
            $pdo->beginTransaction();
            $delete = $pdo->prepare('DELETE FROM quiz_questions WHERE mode = :mode');
            $insert = $pdo->prepare(
                'INSERT INTO quiz_questions (mode, question_text, options_json, correct_index, is_active, sort_order)
                 VALUES (:mode, :question, :options, :correct, 1, :sort)'
            );
            foreach ($parsed as $mode => $questions) {
                $delete->execute([':mode' => $mode]);
                foreach ($questions as $sort => $q) {
                    $insert->execute([
                        ':mode' => $mode,
                        ':question' => $q['question'],
                        ':options' => json_encode($q['options'], JSON_UNESCAPED_UNICODE),
                        ':correct' => $q['correct'],
                        ':sort' => $sort,
                    ]);
                }
                $applied[] = QUIZ_ADMIN_MODES[$mode] . ': ' . count($questions);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            quiz_admin_redirect('error', 'Ошибка импорта: ' . $error->getMessage());
        }
        unset($_SESSION['quiz_admin_import']);
        quiz_admin_redirect('ok', 'Импорт применён (замена): ' . implode(', ', $applied) . '.');
    }

    quiz_admin_redirect('error', 'Неизвестное действие.');
}

/* ==================== Экспорт ==================== */

if (($_GET['export'] ?? '') === 'json') {
    $export = [];
    foreach (QUIZ_ADMIN_MODES as $mode => $label) {
        $stmt = $pdo->prepare('SELECT question_text, options_json, correct_index FROM quiz_questions WHERE mode = :mode ORDER BY sort_order ASC, id ASC');
        $stmt->execute([':mode' => $mode]);
        $export[$mode] = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $export[$mode][] = [
                'question' => $row['question_text'],
                'options' => json_decode((string)$row['options_json'], true),
                'correct' => (int)$row['correct_index'],
            ];
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="quiz_questions_' . date('Ymd-His') . '.json"');
    echo json_encode($export, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/* ==================== Данные для страницы ==================== */

$flash = $_SESSION['quiz_admin_flash'] ?? null;
unset($_SESSION['quiz_admin_flash']);

$importPreview = null;
if (isset($_GET['import_preview'])) {
    $stored = $_SESSION['quiz_admin_import'] ?? null;
    if (is_array($stored) && isset($stored['data']) && time() - (int)($stored['ts'] ?? 0) <= 3600) {
        $importPreview = $stored;
    }
}

$mode = array_key_exists($_GET['mode'] ?? '', QUIZ_ADMIN_MODES) ? $_GET['mode'] : 'official';
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$where = 'mode = :mode';
$params = [':mode' => $mode];
if ($search !== '') {
    $where .= ' AND question_text LIKE :search';
    $params[':search'] = '%' . strtr($search, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
}

$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM quiz_questions WHERE {$where}");
$totalStmt->execute($params);
$totalRows = (int)$totalStmt->fetchColumn();

$listStmt = $pdo->prepare("SELECT id, question_text, options_json, correct_index, is_active, sort_order FROM quiz_questions WHERE {$where} ORDER BY sort_order ASC, id ASC LIMIT {$perPage} OFFSET {$offset}");
$listStmt->execute($params);
$rows = $listStmt->fetchAll(PDO::FETCH_ASSOC);

$totalByMode = [];
foreach (QUIZ_ADMIN_MODES as $m => $label) {
    $stmt = $pdo->prepare('SELECT COUNT(*), SUM(is_active = 1) FROM quiz_questions WHERE mode = :mode');
    $stmt->execute([':mode' => $m]);
    [$cnt, $active] = $stmt->fetch(PDO::FETCH_NUM);
    $totalByMode[$m] = ['total' => (int)$cnt, 'active' => (int)$active];
}

$editing = null;
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT id, mode, question_text, options_json, correct_index FROM quiz_questions WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $editing = $stmt->fetch(PDO::FETCH_ASSOC);
}

$pages = max(1, (int)ceil($totalRows / $perPage));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вопросы тестирования | База знаний</title>
    <?php include __DIR__ . '/head_end.php'; ?>
    <style>
        .qq-toolbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin: 16px 0; }
        .qq-toolbar form { display: flex; gap: 8px; align-items: center; margin: 0; }
        .qq-toolbar input[type=text] { padding: 8px 10px; border-radius: 8px; border: 1px solid var(--accent-border); background: var(--bg-input); color: var(--text-body); }
        .qq-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .qq-table th, .qq-table td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--border-table); vertical-align: middle; font-size: .92rem; }
        .qq-table th { color: var(--accent); font-weight: 600; }
        .qq-table td.qtext { max-width: 380px; }
        .qq-badge { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: .75rem; white-space: nowrap; }
        .qq-badge.on { background: var(--color-success-bg); color: var(--color-success); }
        .qq-badge.off { background: var(--color-danger-bg); color: var(--color-error); }
        .qq-actions { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
        .qq-actions form { display: inline-flex; margin: 0; }
        .qq-actions .action-btn { margin: 0; padding: 6px 12px; border-radius: 8px; font-size: .8rem; white-space: nowrap; }
        .qq-card .action-btn { margin-bottom: 0; }
        .qq-flash { padding: 12px 16px; border-radius: 12px; margin: 12px 0; }
        .qq-flash.ok { background: var(--color-success-bg); color: var(--color-success); border: 1px solid var(--color-success-border); }
        .qq-flash.error { background: var(--color-danger-bg); color: var(--color-error); border: 1px solid var(--color-danger-border); }
        .qq-card { background: var(--bg-card); border: 1px solid var(--border-card); border-radius: 20px; padding: 24px; margin: 16px 0; box-shadow: var(--shadow-card); }
        .qq-card h2 { margin-top: 0; color: var(--text-body); }
        .qq-form label { display: block; margin: 12px 0 4px; color: var(--accent); }
        .qq-form textarea, .qq-form input[type=text] { width: 100%; box-sizing: border-box; padding: 10px; border-radius: 8px; border: 1px solid var(--accent-border); background: var(--bg-input); color: var(--text-body); font-family: inherit; }
        .qq-option-row { display: flex; gap: 8px; align-items: center; margin: 6px 0; }
        .qq-option-row input[type=text] { flex: 1; }
        .qq-option-row input[type=radio] { flex: 0 0 auto; }
        .qq-option-row .opt-label { font-size: .8rem; color: var(--text-muted); white-space: nowrap; }
        .qq-pager { margin: 12px 0; display: flex; gap: 8px; flex-wrap: wrap; }
        .qq-pager a, .qq-pager span.current { padding: 6px 12px; border-radius: 8px; border: 1px solid var(--accent-border); color: var(--accent); text-decoration: none; }
        .qq-pager span.current { background: var(--accent-bg-selected); }
        .qq-summary { color: var(--text-muted); font-size: .9rem; }
        .qq-mode-link { color: var(--accent); text-decoration: none; }
        .qq-mode-link.current { font-weight: 700; text-decoration: underline; }
        .qq-import-box textarea { width: 100%; box-sizing: border-box; min-height: 120px; }
        .qq-import-box input[type=file] { color: var(--text-body); }
    </style>
</head>
<body>
    <div class="noise"></div><div class="glow-orb orb-1"></div><div class="glow-orb orb-2"></div>
    <?php include __DIR__ . '/header.php'; ?>
    <main>
        <div class="container">
            <div class="hero">
                <div class="hero-tag"><i class="fas fa-question-circle"></i> администрирование</div>
                <h1 class="hero-title">Вопросы <span class="hero-accent">тестирования</span></h1>
                <p class="hero-desc">Банк вопросов хранится в БД. Изменения видны в тестах сразу, без деплоя.</p>
            </div>

            <?php if ($flash !== null): ?>
                <div class="qq-flash <?= $flash['type'] === 'ok' ? 'ok' : 'error' ?>"><?= ha($flash['text']) ?></div>
            <?php endif; ?>

            <div class="qq-card">
                <h2><i class="fas fa-chart-simple"></i> Сводка</h2>
                <?php foreach (QUIZ_ADMIN_MODES as $m => $label): ?>
                    <p class="qq-summary"><?= ha($label) ?>: всего <?= (int)$totalByMode[$m]['total'] ?>, активных <?= (int)$totalByMode[$m]['active'] ?>.</p>
                <?php endforeach; ?>
                <p class="qq-summary">Не забудьте резервную копию: <a href="/admin_quiz_questions.php?export=json" class="action-btn secondary"><i class="fas fa-download"></i> Скачать JSON</a></p>
            </div>

            <?php if ($importPreview !== null): $p = $importPreview; ?>
                <div class="qq-card">
                    <h2><i class="fas fa-file-import"></i> Предпросмотр импорта</h2>
                    <p class="qq-summary">Проверьте данные перед применением. Применение <strong>заменяет</strong> существующие вопросы наборов из файла.</p>
                    <?php foreach ($p['data'] as $m => $questions): ?>
                        <h3><?= ha(QUIZ_ADMIN_MODES[$m] ?? $m) ?></h3>
                        <p class="qq-summary">Сейчас в БД: <?= (int)($p['existing'][$m] ?? 0) ?> вопросов. Станет после замены: <?= count($questions) ?>.</p>
                        <table class="qq-table">
                            <tr><th>№</th><th>Текст вопроса</th><th>Варианты</th><th>Правильный</th></tr>
                            <?php foreach (array_slice($questions, 0, 20) as $i => $q): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td class="qtext"><?= ha($q['question']) ?></td>
                                    <td><?= ha(implode(' | ', $q['options'])) ?></td>
                                    <td><?= ha($q['options'][$q['correct']]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (count($questions) > 20): ?>
                                <tr><td colspan="4" class="qq-summary">…и ещё <?= count($questions) - 20 ?> вопросов (полный список появится в базе).</td></tr>
                            <?php endif; ?>
                        </table>
                    <?php endforeach; ?>
                    <form method="post" style="margin-top:12px">
                        <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                        <input type="hidden" name="action" value="import_apply">
                        <button type="submit" class="action-btn"><i class="fas fa-check"></i> Применить импорт (заменить наборы)</button>
                        <a href="/admin_quiz_questions.php" class="action-btn secondary">Отменить</a>
                    </form>
                </div>
            <?php endif; ?>

            <div class="qq-card">
                <h2><i class="fas fa-upload"></i> Импорт JSON (замена наборов)</h2>
                <p class="qq-summary">Файл — такой же, как при экспорте: {"official": [...], "practice": [...]}. Допускается и массив вопросов одного типа (тип берётся из списка ниже). Структура и значения проверяются до применения.</p>
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                    <input type="hidden" name="action" value="import_preview">
                    <div class="qq-option-row">
                        <select name="mode">
                            <?php foreach (QUIZ_ADMIN_MODES as $m => $label): ?>
                                <option value="<?= ha($m) ?>" <?= $m === $mode ? 'selected' : '' ?>><?= ha($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="file" name="import_file" accept=".json,application/json" required>
                    </div>
                    <button type="submit" class="action-btn" style="margin-top:10px"><i class="fas fa-magnifying-glass"></i> Проверить и показать предпросмотр</button>
                </form>
            </div>

            <div class="qq-card">
                <h2><?= $editing !== null ? '<i class="fas fa-pen"></i> Редактирование вопроса №' . (int)$editing['id'] : '<i class="fas fa-plus"></i> Новый вопрос' ?></h2>
                <form method="post" class="qq-form" id="questionForm">
                    <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= $editing !== null ? (int)$editing['id'] : 0 ?>">
                    <label for="fMode">Тип теста</label>
                    <select name="mode" id="fMode">
                        <?php $editMode = $editing !== null ? $editing['mode'] : $mode; ?>
                        <?php foreach (QUIZ_ADMIN_MODES as $m => $label): ?>
                            <option value="<?= ha($m) ?>" <?= $m === $editMode ? 'selected' : '' ?>><?= ha($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label for="fQuestion">Текст вопроса</label>
                    <textarea name="question_text" id="fQuestion" rows="3" required><?= $editing !== null ? ha($editing['question_text']) : '' ?></textarea>
                    <label>Варианты (радиокнопкой отметьте правильный; пустые строки игнорируются)</label>
                    <div id="optionsContainer">
                        <?php
                        $existingOptions = $editing !== null ? (json_decode((string)$editing['options_json'], true) ?: []) : [];
                        $existingOptions = array_slice($existingOptions, 0, QUIZ_ADMIN_MAX_OPTIONS);
                        $correctIndex = $editing !== null ? (int)$editing['correct_index'] : 0;
                        $rendered = count($existingOptions);
                        for ($i = 0; $i < max($rendered, QUIZ_ADMIN_MIN_OPTIONS); $i++): ?>
                            <div class="qq-option-row">
                                <input type="radio" name="correct" value="<?= $i ?>" <?= $i === $correctIndex ? 'checked' : '' ?> title="Правильный ответ">
                                <span class="opt-label"><?= $i + 1 ?></span>
                                <input type="text" name="options[]" value="<?= isset($existingOptions[$i]) ? ha($existingOptions[$i]) : '' ?>">
                            </div>
                        <?php endfor; ?>
                    </div>
                    <button type="button" class="action-btn secondary" id="addOptionBtn" style="margin-top:8px"><i class="fas fa-plus"></i> Добавить вариант</button>
                    <div style="margin-top:16px">
                        <button type="submit" class="action-btn"><i class="fas fa-save"></i> Сохранить</button>
                        <?php if ($editing !== null): ?>
                            <a href="/admin_quiz_questions.php?mode=<?= ha($mode) ?>" class="action-btn secondary">Отменить редактирование</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <div class="qq-card">
                <div class="qq-toolbar">
                    <h2 style="margin:0"><i class="fas fa-list"></i> Список</h2>
                    <span class="qq-summary">
                        <?php foreach (QUIZ_ADMIN_MODES as $m => $label): ?>
                            <a href="/admin_quiz_questions.php?mode=<?= ha($m) ?>" class="qq-mode-link<?= $m === $mode ? ' current' : '' ?>"><?= ha($label) ?></a>&nbsp;
                        <?php endforeach; ?>
                    </span>
                    <form method="get">
                        <input type="hidden" name="mode" value="<?= ha($mode) ?>">
                        <input type="text" name="q" value="<?= ha($search) ?>" placeholder="Поиск по тексту…">
                        <button type="submit" class="action-btn secondary">Найти</button>
                    </form>
                    <span class="qq-summary">Найдено: <?= $totalRows ?></span>
                </div>

                <?php if ($rows === []): ?>
                    <p class="qq-summary">Вопросов нет.</p>
                <?php else: ?>
                    <table class="qq-table">
                        <tr><th>№</th><th>Порядок</th><th>Текст вопроса</th><th>Варианты</th><th>Правильный</th><th>Статус</th><th>Действия</th></tr>
                        <?php $n = $offset; ?>
                        <?php foreach ($rows as $row): $n++; $opts = json_decode((string)$row['options_json'], true) ?: []; ?>
                            <tr>
                                <td><?= (int)$row['id'] ?></td>
                                <td class="qq-actions">
                                    <form method="post" onsubmit="return confirm('Переместить вопрос вверх?');">
                                        <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="dir" value="up">
                                        <button type="submit" class="action-btn secondary" title="Вверх">↑</button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Переместить вопрос вниз?');">
                                        <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="move"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="dir" value="down">
                                        <button type="submit" class="action-btn secondary" title="Вниз">↓</button>
                                    </form>
                                </td>
                                <td class="qtext"><?= ha($row['question_text']) ?></td>
                                <td><?= ha(implode(' | ', $opts)) ?></td>
                                <td><?= ha($opts[$row['correct_index']] ?? '—') ?></td>
                                <td><span class="qq-badge <?= (int)$row['is_active'] === 1 ? 'on' : 'off' ?>"><?= (int)$row['is_active'] === 1 ? 'активен' : 'скрыт' ?></span></td>
                                <td class="qq-actions">
                                    <a class="action-btn secondary" href="/admin_quiz_questions.php?mode=<?= ha($mode) ?>&edit=<?= (int)$row['id'] ?>">Править</a>
                                    <form method="post" onsubmit="return confirm('Точно удалить вопрос №<?= (int)$row['id'] ?>? Действие необратимо.');">
                                        <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="action-btn secondary">Удалить</button>
                                    </form>
                                    <form method="post" onsubmit="return true;">
                                        <input type="hidden" name="csrf" value="<?= ha(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="action-btn secondary"><?= (int)$row['is_active'] === 1 ? 'Скрыть' : 'Включить' ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    <?php if ($pages > 1): ?>
                        <div class="qq-pager">
                            <?php for ($p = 1; $p <= $pages; $p++): ?>
                                <?php $url = '/admin_quiz_questions.php?mode=' . urlencode($mode) . '&page=' . $p . ($search !== '' ? '&q=' . urlencode($search) : ''); ?>
                                <?= $p === $page ? '<span class="current">' . $p . '</span>' : '<a href="' . ha($url) . '">' . $p . '</a>' ?>
                            <?php endfor; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/footer.php'; ?>
    <script>
        // ES5: добавление поля варианта в форме вопроса.
        (function () {
            var btn = document.getElementById('addOptionBtn');
            if (!btn) { return; }
            btn.addEventListener('click', function () {
                var container = document.getElementById('optionsContainer');
                var count = container.querySelectorAll('.qq-option-row').length;
                if (count >= <?= QUIZ_ADMIN_MAX_OPTIONS ?>) { return; }
                var row = document.createElement('div');
                row.className = 'qq-option-row';
                var radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'correct';
                radio.value = String(count);
                radio.title = 'Правильный ответ';
                var label = document.createElement('span');
                label.className = 'opt-label';
                label.appendChild(document.createTextNode(String(count + 1)));
                var input = document.createElement('input');
                input.type = 'text';
                input.name = 'options[]';
                row.appendChild(radio);
                row.appendChild(label);
                row.appendChild(input);
                container.appendChild(row);
            });
        })();
    </script>
</body>
</html>
