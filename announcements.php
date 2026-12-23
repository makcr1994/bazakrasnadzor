<!DOCTYPE html>
<html lang="ru">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Анонимные вопросы | База знаний</title>
  <?php include 'head_end.php'; ?>
</head>

<body>

  <div class="noise"></div>
  <div class="glow-orb orb-1"></div>
  <div class="glow-orb orb-2"></div>
  
  <?php include 'header.php'; ?>

  <main>
    <div class="container">
      <div class="hero">
        <div class="hero-tag">
          <i class="fas fa-comment-dots"></i> анонимные вопросы
        </div>
        <h1 class="hero-title">
          Доска <span class="hero-accent">вопросов</span>
        </h1>
        <p class="hero-desc">
          Любые вопросы, благодарности коллегам, жалобы, предложения по работе Службы.<br>
          <strong>Вопросы отправляются анонимно: IP-адрес не сохраняется.</strong>
          Отвечать могут только администраторы.
        </p>
      </div>

      <!-- Кнопка "Задать вопрос" -->
      <div class="btn-center">
        <button class="ask-btn" id="openQuestionModal">
          <i class="fas fa-pen"></i> Задать вопрос
        </button>
      </div>

      <!-- Список вопросов -->
      <div class="questions-grid">
        <?php
        require_once __DIR__ . '/config.php';
        $isAdmin = is_admin();

        try {
          $pdo = db('test');
        } catch (\PDOException $e) {
          error_log('announcements db: ' . $e->getMessage());
          die("Сервис временно недоступен. Попробуйте позже.");
        }

        // Обработка отправки вопроса
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['question'])) {
          $question = trim((string)$_POST['question']);
          if ($question === '') {
            die("Вопрос не может быть пустым.");
          }

          // Анонимность: IP не сохраняется (в колонку пишется пустая строка,
          // чтобы не зависеть от схемы таблицы).
          $ip = '';

          $stmt = $pdo->prepare("INSERT INTO faq (question, ip_question) VALUES (?, ?)");
          $stmt->execute([$question, $ip]);
          header('Location: ?');
          exit;
        }

        // Обработка добавления ответа — только администраторы
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['faq_id'])) {
          if (!$isAdmin) {
            http_response_code(403);
            die("Отвечать на вопросы могут только администраторы.");
          }

          if (!isset($_POST['answer'], $_POST['author_name'])) {
            die("Все поля обязательны.");
          }

          $faq_id = (int)$_POST['faq_id'];
          $answer = trim((string)$_POST['answer']);
          $author_name = trim((string)$_POST['author_name']);
          $ip_answer = '';

          if ($answer === '') {
            die("Ответ не может быть пустым.");
          }

          $stmt = $pdo->prepare("UPDATE faq SET answer = ?, author_name = ?, ip_answer = ?, answered_at = NOW() WHERE id = ?");
          $stmt->execute([$answer, $author_name, $ip_answer, $faq_id]);
          if ($stmt->rowCount() === 0) {
            die("Ошибка: запись не найдена или не обновлена.");
          }
          header('Location: ?');
          exit;
        }

        // Отображение вопросов
        $stmt = $pdo->query("SELECT * FROM faq ORDER BY created_at DESC");
        while ($row = $stmt->fetch()):
          ?>
          <div class="question-card" data-id="<?= (int)$row['id'] ?>">
            <div class="question-header">
              <div>
                <div class="question-text">
                  <?= htmlspecialchars($row['question'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div class="question-meta">Добавлен:
                  <?= htmlspecialchars($row['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                </div>
              </div>
              <button class="question-toggle" data-id="<?= (int)$row['id'] ?>">
                <i class="fas fa-chevron-down"></i> Ответ
              </button>
            </div>

            <div class="question-answer" id="answer-<?= (int)$row['id'] ?>">
              <?php if ($row['answer']): ?>
                <div class="answer-text">
                  <?= nl2br(htmlspecialchars($row['answer'], ENT_QUOTES, 'UTF-8')) ?>
                </div>
                <div class="answer-author">—
                  <?= htmlspecialchars($row['author_name'], ENT_QUOTES, 'UTF-8') ?>
                </div>
              <?php elseif ($isAdmin): ?>
                <form action="" method="POST" class="answer-form">
                  <input type="hidden" name="faq_id" value="<?= (int)$row['id'] ?>">
                  <textarea name="answer" placeholder="Введите ответ..." required></textarea>
                  <input type="text" name="author_name" placeholder="Ваше ФИО" required>
                  <button type="submit">Добавить ответ</button>
                </form>
              <?php else: ?>
                <div class="answer-text" style="opacity:.7">
                  Ответ появится после обработки администратором.
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endwhile; ?>
      </div>
    </div>
  </main>

  <?php include 'footer.php'; ?>

  <!-- Модальное окно для вопроса -->
  <div class="modal-overlay" id="questionModal">
    <div class="modal-box">
    <h3><i class="fas fa-pen"></i>Задать вопрос</h3>
      <form action="" method="POST">
        <textarea name="question" placeholder="Введите ваш вопрос..." required></textarea>
        <div class="modal-buttons">
          <button type="button" class="cancel" id="closeQuestionModal">Отмена</button>
          <button type="submit" class="submit">Отправить</button>
        </div>
      </form>
    </div>
  </div>

  <!-- JavaScript -->
  <script>
    // Toggle ответа
    document.querySelectorAll('.question-toggle').forEach(btn => {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        const id = this.dataset.id;
        const answerBlock = document.getElementById('answer-' + id);
        if (answerBlock) {
          answerBlock.classList.toggle('open');
          this.innerHTML = answerBlock.classList.contains('open')
            ? '<i class="fas fa-chevron-up"></i> Скрыть'
            : '<i class="fas fa-chevron-down"></i> Ответ';
        }
      });
    });

    // Клик по карточке — тоже открывает ответ
    document.querySelectorAll('.question-card').forEach(card => {
    card.addEventListener('click', function (e) {
      // Не закрываем блок при работе с формой
      if (
        e.target.closest(
          'input, textarea, select, button, form, a'
        )
      ) {
        return;
      }
      const toggleBtn =
        this.querySelector('.question-toggle');
      if (toggleBtn) {
        toggleBtn.click();
      }
    });
  });

    // Модальное окно
    const modal = document.getElementById('questionModal');
    const openBtn = document.getElementById('openQuestionModal');
    const closeBtn = document.getElementById('closeQuestionModal');

    openBtn.addEventListener('click', () => modal.classList.add('active'));
    closeBtn.addEventListener('click', () => modal.classList.remove('active'));
    modal.addEventListener('click', (e) => {
      if (e.target === modal) modal.classList.remove('active');
    });
  </script>

</body>

</html>
