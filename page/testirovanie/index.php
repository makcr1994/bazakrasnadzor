<?php
require_once __DIR__ . '/../../auth.php';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Тестирование | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    <style>
        .quiz-modes { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; margin: 20px 0; }
        .quiz-modes .action-btn { white-space: normal; }
        .quiz-password { margin: 20px auto; max-width: 380px; }
        .quiz-password input { display: block; width: 100%; box-sizing: border-box; margin: 10px 0; padding: 12px; border-radius: 8px; }
        .quiz-error { color: #fb7c7c; min-height: 1.4em; margin: 12px 0; }
        /* На время теста запрещаем выделение и копирование текста вопросов */
        #quizContainer.no-select,
        #quizContainer.no-select * {
            -webkit-user-select: none;
            -moz-user-select: none;
            user-select: none;
        }
        /* Печать страницы с вопросами не работает */
        @media print {
            #quizContainer { display: none !important; }
        }
        .answer-feedback { min-height: 1.5em; margin: 10px 0 2px; font-size: 0.95rem; }
        .answer-feedback.ok { color: #4ade80; }
        .answer-feedback.bad { color: #fb7c7c; }
        .option-btn.correct { border-color: #4ade80 !important; color: #4ade80; background: rgba(74, 222, 128, .12); }
        .option-btn.wrong { border-color: #fb7c7c !important; color: #fb7c7c; background: rgba(251, 124, 124, .12); }
        .option-btn.chosen { box-shadow: 0 0 0 2px rgba(155, 107, 195, .55) inset; }
        .option-btn:disabled { cursor: default; opacity: .85; }
    </style>
</head>
<body>
    <div class="noise"></div><div class="glow-orb orb-1"></div><div class="glow-orb orb-2"></div>
    <?php include __DIR__ . '/../../header.php'; ?>
    <div class="test-container">
        <div id="rulesSection" class="quiz-card rules-section">
            <h1><i class="fas fa-clipboard-list"></i> Тестирование</h1>
            <p>Основное тестирование: <strong>10 случайных вопросов за 2 минуты</strong>, доступ по паролю.<br>
               Пробное тестирование: <strong>25 случайных вопросов за 5 минут</strong>, без пароля.<br>
               Результаты двух режимов учитываются отдельно.</p>
            <p>Сотрудник: <strong><?= htmlspecialchars($currentUser['full_name'], ENT_QUOTES, 'UTF-8') ?></strong></p>
            <div class="quiz-modes">
                <button type="button" class="action-btn" id="officialBtn"><i class="fas fa-play"></i> Начать тестирование</button>
                <button type="button" class="action-btn secondary" id="practiceBtn"><i class="fas fa-book-open"></i> Пробное тестирование</button>
            </div>
            <div id="passwordPanel" class="quiz-password hidden" style="display:none">
                <label for="quizPassword">Пароль для основного тестирования</label>
                <input type="password" id="quizPassword" autocomplete="off" placeholder="Введите пароль">
                <button type="button" class="action-btn" id="confirmStartBtn">Начать основной тест</button>
            </div>
            <p class="quiz-error" id="startError" role="alert"></p>
        </div>
        <div id="quizContainer" class="hidden" style="display:none">
            <div class="quiz-card">
                <div class="quiz-header">
                    <h2><i class="fas fa-question-circle"></i> Вопрос <span id="currentQuestionNum">1</span>/<span id="totalQuestions">10</span></h2>
                    <div class="timer" id="timerDisplay">10:00</div>
                </div>
                <div class="question-text" id="questionText"></div>
                <div class="options-list" id="optionsContainer"></div>
                <div class="answer-feedback" id="answerFeedback" role="status"></div>
                <div class="question-counter" id="questionCounter"></div>
                <div class="nav-buttons">
                    <button type="button" class="action-btn secondary" id="prevBtn">Назад</button>
                    <button type="button" class="action-btn" id="nextBtn">Далее</button>
                </div>
            </div>
            <div style="text-align:center; margin-top:12px">
                <button type="button" class="action-btn success" id="finishBtn">Завершить тест</button>
                <p class="quiz-error" id="finishError" role="alert"></p>
            </div>
        </div>
        <div id="resultsContainer" class="hidden" style="display:none">
            <div class="quiz-card results-card">
                <h2>Результат <span id="resultMode"></span></h2>
                <div class="score" id="scoreDisplay"></div>
                <div class="score-label">правильных ответов</div>
                <div class="result-details"><p id="resultName"></p><p id="resultTime"></p></div>
                <button type="button" class="action-btn" onclick="location.reload()">Пройти ещё раз</button>
                <a id="resultsLink" href="results.php" class="action-btn secondary">Посмотреть результаты</a>
            </div>
        </div>
    </div>
    <div class="fixed-bottom-btn"><a href="results.php" class="action-btn secondary">Результаты</a></div>
    <?php include __DIR__ . '/../../footer.php'; ?>
    <script src="/js/testing.js" defer></script>
</body>
</html>
