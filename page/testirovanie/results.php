<?php
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/quiz_config.php';
require_once __DIR__ . '/quiz_access.php';

$mode = ($_GET['mode'] ?? 'official') === 'practice' ? 'practice' : 'official';
$table = quiz_modes()[$mode]['table'];
$perPage = 5;
$page = max(1, (int)($_GET['page'] ?? 1));
$isAdmin = quiz_is_admin($currentUser);
$userLogin = quiz_user_login($currentUser);

// ===== Просмотр подробных ответов по попытке (свои — для сотрудника, все — для администратора) =====
$view = ($_GET['view'] ?? '') === 'attempt' ? 'attempt' : 'list';
$attemptId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($view === 'attempt') {
    $logTable = 'quiz_answer_log';
    try {
        $pdo = quiz_database();
        $stmt = $pdo->prepare("SELECT user_login, full_name, test_date FROM {$logTable} WHERE result_id = :id AND mode = :mode LIMIT 1");
        $stmt->execute([':id' => $attemptId, ':mode' => $mode]);
        $attemptInfo = $stmt->fetch();
        if ($attemptInfo === false) {
            http_response_code(404);
            exit('Попытка не найдена или подробные данные по ней не сохранялись.');
        }
        if (!$isAdmin && $attemptInfo['user_login'] !== $userLogin) {
            http_response_code(403);
            exit('Доступ запрещён.');
        }
        $stmt = $pdo->prepare("SELECT question_index, question_text, selected_text, correct_text, is_correct FROM {$logTable} WHERE result_id = :id AND mode = :mode ORDER BY question_index");
        $stmt->execute([':id' => $attemptId, ':mode' => $mode]);
        $logRows = $stmt->fetchAll();
    } catch (Throwable $error) {
        error_log('quiz attempt view: ' . $error->getMessage());
        http_response_code(500);
        exit('Данные по попытке временно недоступны.');
    }

    if (($_GET['export'] ?? '') === 'csv') {
        $csvField = static function ($value) {
            return '"' . str_replace('"', '""', (string)$value) . '"';
        };
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="answers_' . preg_replace('/[^a-z]/', '', $mode) . '_' . $attemptId . '.csv"');
        echo "\xEF\xBB\xBF"; // BOM, чтобы Excel корректно открыл кириллицу
        echo implode(';', array_map($csvField, ['ФИО', 'Дата', '№', 'Вопрос', 'Ответ сотрудника', 'Правильный ответ', 'Результат'])), "\r\n";
        foreach ($logRows as $logRow) {
            echo implode(';', array_map($csvField, [
                $attemptInfo['full_name'],
                $attemptInfo['test_date'],
                (string)$logRow['question_index'],
                $logRow['question_text'],
                $logRow['selected_text'],
                $logRow['correct_text'],
                $logRow['is_correct'] ? 'верно' : 'неверно',
            ])), "\r\n";
        }
        exit;
    }
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Ответы на вопросы | База знаний</title>
        <?php include __DIR__ . '/../../head_end.php'; ?>
        <style>
            .log-ok { color: #4ade80; font-weight: 600; }
            .log-bad { color: #fb7c7c; font-weight: 600; }
            .log-question { text-align: left; }
            .log-cell { text-align: left; }
        </style>
    </head>
    <body>
        <div class="noise"></div>
        <div class="glow-orb orb-1"></div>
        <div class="glow-orb orb-2"></div>
        <?php include __DIR__ . '/../../header.php'; ?>
        <div class="results-container">
            <div class="page-header">
                <h1><i class="fas fa-list-ul"></i> Ответы на вопросы</h1>
                <p><?= $mode === 'practice' ? 'Пробное тестирование' : 'Основное тестирование' ?> ·
                   <?= htmlspecialchars($attemptInfo['full_name'], ENT_QUOTES, 'UTF-8') ?> ·
                   <?= htmlspecialchars($attemptInfo['test_date'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="table-card">
                <table class="results-table">
                    <thead>
                        <tr>
                            <th>№</th>
                            <th>Вопрос</th>
                            <th>Ответ сотрудника</th>
                            <th>Правильный ответ</th>
                            <th>Результат</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logRows as $logRow): ?>
                            <tr>
                                <td><?= (int)$logRow['question_index'] ?></td>
                                <td class="log-question"><?= htmlspecialchars($logRow['question_text'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="log-cell"><?= htmlspecialchars($logRow['selected_text'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="log-cell"><?= htmlspecialchars($logRow['correct_text'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="<?= $logRow['is_correct'] ? 'log-ok' : 'log-bad' ?>"><?= $logRow['is_correct'] ? '✓ верно' : '✗ неверно' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="btn-center">
                <a href="results.php?mode=<?= urlencode($mode) ?>&view=attempt&id=<?= $attemptId ?>&export=csv" class="action-btn"><i class="fas fa-download"></i> Скачать CSV</a>
                <a href="results.php?mode=<?= urlencode($mode) ?>" class="action-btn secondary"><i class="fas fa-arrow-left"></i> К результатам</a>
                <a href="/" class="action-btn secondary"><i class="fas fa-home"></i> На главную</a>
            </div>
        </div>
        <?php include __DIR__ . '/../../footer.php'; ?>
    </body>
    </html>
    <?php
    exit;
}

try {
    $pdo = quiz_database();
    if ($isAdmin) {
        $totalRecords = (int)$pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        $totalPages = (int)ceil($totalRecords / $perPage);
        $page = $totalPages ? min($page, $totalPages) : 1;
        $stmt = $pdo->prepare("SELECT id, full_name, user_login, correct_answers, total_questions, test_date FROM {$table} ORDER BY id DESC LIMIT :limit OFFSET :offset");
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll();
    } elseif ($userLogin !== '') {
        // Обычный сотрудник видит только свои результаты.
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE user_login = :login");
        $stmt->bindValue(':login', $userLogin, PDO::PARAM_STR);
        $stmt->execute();
        $totalRecords = (int)$stmt->fetchColumn();
        $totalPages = (int)ceil($totalRecords / $perPage);
        $page = $totalPages ? min($page, $totalPages) : 1;
        $stmt = $pdo->prepare("SELECT id, full_name, user_login, correct_answers, total_questions, test_date FROM {$table} WHERE user_login = :login ORDER BY id DESC LIMIT :limit OFFSET :offset");
        $stmt->bindValue(':login', $userLogin, PDO::PARAM_STR);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $stmt->execute();
        $results = $stmt->fetchAll();
    } else {
        $totalRecords = 0;
        $totalPages = 0;
        $page = 1;
        $results = [];
    }
} catch (Throwable $error) {
    error_log('quiz results: ' . $error->getMessage());
    http_response_code(500);
    exit('Результаты временно недоступны. Проверьте создание таблицы результатов.');
}

function getPaginationPages(int $currentPage, int $totalPages): array {
    if ($totalPages <= 7) return range(1, $totalPages);
    $pages = [1];
    for ($i = 2; $i < $totalPages; $i++) {
        if (abs($i - $currentPage) <= 2 || ($currentPage <= 3 && $i <= 4) || ($currentPage >= $totalPages - 2 && $i >= $totalPages - 3)) {
            $pages[] = $i;
        } elseif (end($pages) !== '...') {
            $pages[] = '...';
        }
    }
    $pages[] = $totalPages;
    return $pages;
}
$paginationPages = getPaginationPages($page, $totalPages);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Результаты тестирования | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
</head>

<body>

    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <?php include __DIR__ . '/../../header.php'; ?>

    <div class="results-container">
        <div class="page-header">
                    <h1><i class="fas fa-chart-bar"></i>Результаты тестирования</h1>
            <p><?= $mode === 'practice' ? 'Пробное тестирование' : 'Основное тестирование' ?>: <?= $isAdmin ? 'результаты всех сотрудников' : 'ваши результаты' ?></p>
            <div class="quiz-modes" style="display:flex; gap:12px; flex-wrap:wrap; margin:16px 0">
                <a href="results.php?mode=official" class="action-btn <?= $mode === 'official' ? '' : 'secondary' ?>">Основное</a>
                <a href="results.php?mode=practice" class="action-btn <?= $mode === 'practice' ? '' : 'secondary' ?>">Пробное</a>
            </div>
        </div>

        <div class="table-card">
            <table class="results-table">
                <thead>
                    <tr>
<!--                         <th>#</th> -->
                        <th>ФИО</th>
                        <th>Правильных ответов</th>
                        <th>Всего вопросов</th>
                        <th>Результат</th>
                        <th>Дата</th>
                        <th>Ответы</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($results) === 0): ?>
                        <tr class="empty-row">
                            <td colspan="6">Нет данных для отображения</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($results as $row): ?>
                            <?php
                            $score = (int)$row['total_questions'] > 0 ? $row['correct_answers'] / $row['total_questions'] * 100 : 0;
                            $badgeClass = 'score-medium';
                            if ($score >= 80)
                                $badgeClass = 'score-high';
                            else if ($score < 50)
                                $badgeClass = 'score-low';
                            ?>
                            <tr>
<!--                                 <td> -->
<!--                                     <?= htmlspecialchars($row['id'], ENT_QUOTES, 'UTF-8') ?> -->
<!--                                 </td> -->
                                <td>
                                    <?= htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($row['correct_answers'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($row['total_questions'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td><span class="score-badge <?= $badgeClass ?>">
                                        <?= round($score) ?>%
                                    </span></td>
                                <td>
                                    <?= htmlspecialchars($row['test_date'], ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td>
                                    <?php $canViewDetail = $isAdmin ? ($row['user_login'] ?? '') !== '' : true; ?>
                                    <?php if ($canViewDetail): ?>
                                        <a href="results.php?mode=<?= urlencode($mode) ?>&view=attempt&id=<?= (int)$row['id'] ?>" class="action-btn secondary">Ответы</a>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <!-- Назад -->
                <?php if ($page > 1): ?>
                    <?php
                        $query = array_merge($_GET, ['page' => $page - 1]);
                        $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                        $url = '?' . http_build_query($query);
                    ?>
                    <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="pagination-link nav">&laquo;</a>
                <?php endif; ?>

                <?php foreach ($paginationPages as $p): ?>
                    <?php if ($p === '...'): ?>
                        <span class="pagination-dots">…</span>
                    <?php else: ?>
                        <?php
                            $active = ($p == $page) ? 'active' : '';
                            $query = array_merge($_GET, ['page' => $p]);
                            $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                            $url = '?' . http_build_query($query);
                        ?>
                        <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="pagination-link <?= $active ?>">
                            <?= $p ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <!-- Вперед -->
                <?php if ($page < $totalPages): ?>
                    <?php
                        $query = array_merge($_GET, ['page' => $page + 1]);
                        $query = array_filter($query, function($v) { return $v !== '' && $v !== null; });
                        $url = '?' . http_build_query($query);
                    ?>
                    <a href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" class="pagination-link nav">&raquo;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="btn-center">
            <a href="index.php" class="action-btn"><i class="fas fa-redo"></i> Пройти тест</a>
            <a href="/" class="action-btn secondary"><i class="fas fa-home"></i> На главную</a>
        </div>
    </div>

    <?php include __DIR__ . '/../../footer.php'; ?>

</body>

</html>
