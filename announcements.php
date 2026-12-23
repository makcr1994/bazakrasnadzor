<!DOCTYPE html>
<html lang="ru">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Анонимные вопросы | База знаний</title>
  <?php include 'head_end.php'; ?>
  <style>
    .qa-toolbar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin: 0 0 18px; }
    .qa-toolbar input[type="text"] { flex: 1 1 240px; min-width: 220px; padding: 10px 14px; border: 1px solid #c9d4e0; border-radius: 10px; font-size: .92rem; }
    .qa-filters { display: flex; gap: 6px; }
    .qa-filter { padding: 8px 14px; border: 1px solid #c9d4e0; background: #fff; border-radius: 10px; cursor: pointer; font-size: .85rem; color: #3a4a5a; }
    .qa-filter.is-active { background: #2e6fd0; border-color: #2e6fd0; color: #fff; }
    .qa-counter { font-size: .82rem; color: #5b6b7c; }
    .qa-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .72rem; font-weight: 600; margin-left: 8px; vertical-align: middle; white-space: nowrap; }
    .qa-answered { background: #e8f6ec; color: #20713a; }
    .qa-pending { background: #fdeec8; color: #8a5a00; }
  </style>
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
          if (!csrf_valid($_POST['csrf'] ?? null)) {
            die("Недействительный CSRF-токен. Обновите страницу и попробуйте снова.");
          }
          $question = trim((string)$_POST['question']);
          if ($question === '') {
            die("Вопрос не может быть пустым.");
          }

          // Анонимность: IP не сохраняется (в колонку пишется пустая строка,
          // чтобы не зависеть от схемы таблицы).
          $ip = '';

          $stmt = $pdo->prepare("INSERT INTO faq (question, ip_question) VALUES (?, ?)");
          $stmt->execute([$question, $ip]);

          // v61: письмо о новом вопросе (адрес — настройка qa_notify_email в админке).
          // Best-effort: ошибка отправки не мешает сохранению вопроса.
          try {
            require_once __DIR__ . '/lib/site_settings.php';
            $notifyTo = trim(site_settings_get('qa_notify_email', ''));
            if ($notifyTo !== '' && filter_var($notifyTo, FILTER_VALIDATE_EMAIL)) {
              $smtp = portal_smtp_config();
              if ($smtp['host'] !== '') {
                require_once __DIR__ . '/PHPMailer-master/src/Exception.php';
                require_once __DIR__ . '/PHPMailer-master/src/PHPMailer.php';
                require_once __DIR__ . '/PHPMailer-master/src/SMTP.php';
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host       = (string)$smtp['host'];
                $mail->SMTPAuth   = true;
                $mail->Username   = (string)$smtp['user'];
                $mail->Password   = (string)$smtp['password'];
                $mail->SMTPSecure = (string)$smtp['secure'];
                $mail->Port       = (int)$smtp['port'];
                $mail->setFrom((string)$smtp['from'], (string)$smtp['from_name']);
                $mail->addAddress($notifyTo);
                $mail->CharSet = 'UTF-8';
                $mail->isHTML(true);
                $mail->Subject = 'Новый вопрос на портале «База знаний»';
                $short = mb_substr($question, 0, 500, 'UTF-8');
                $safe = htmlspecialchars($short, ENT_QUOTES, 'UTF-8');
                $mail->Body = '<p>На доске анонимных вопросов появился новый вопрос:</p>'
                    . '<p style="border-left:3px solid #2e6fd0;padding-left:12px;"><em>' . $safe . '</em></p>'
                    . '<p>Дата: ' . date('d.m.Y H:i') . '</p>'
                    . '<p>Ответить: <a href="http://portal.krasnadzor.local/announcements.php">портал «База знаний» → Анонимные вопросы</a></p>';
                $mail->AltBody = 'Новый вопрос на портале (дата ' . date('d.m.Y H:i') . '): ' . $short;
                $mail->send();
              }
            }
          } catch (Throwable $e) {
            error_log('announcements notify: ' . $e->getMessage());
          }

          header('Location: ?');
          exit;
        }

        // Обработка добавления ответа — только администраторы
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['faq_id'])) {
          if (!$isAdmin) {
            http_response_code(403);
            die("Отвечать на вопросы могут только администраторы.");
          }

          if (!csrf_valid($_POST['csrf'] ?? null)) {
            die("Недействительный CSRF-токен. Обновите страницу и попробуйте снова.");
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

        // Отображение вопросов (v61: все строки сразу — нужны счётчик и фильтры)
        $rows = $pdo->query("SELECT * FROM faq ORDER BY created_at DESC")->fetchAll();
        $pendingCount = 0;
        foreach ($rows as $row) {
          if (empty($row['answer'])) {
            $pendingCount++;
          }
        }
        ?>
        <!-- Панель поиска и фильтров (v61) -->
        <div class="qa-toolbar">
          <input type="text" id="qaSearch" placeholder="Поиск по вопросам...">
          <div class="qa-filters">
            <button type="button" class="qa-filter is-active" data-filter="all">Все</button>
            <button type="button" class="qa-filter" data-filter="pending">Без ответа</button>
            <button type="button" class="qa-filter" data-filter="answered">С ответом</button>
          </div>
          <span class="qa-counter">Без ответа: <?= $pendingCount ?></span>
        </div>
        <?php foreach ($rows as $row): ?>
          ?>
          <div class="question-card" data-id="<?= (int)$row['id'] ?>" data-status="<?= $row['answer'] ? 'answered' : 'pending' ?>">
            <div class="question-header">
              <div>
                <div class="question-text">
                  <?= htmlspecialchars($row['question'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div class="question-meta">Добавлен:
                  <?= htmlspecialchars($row['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                  <span class="qa-badge <?= $row['answer'] ? 'qa-answered' : 'qa-pending' ?>"><?= $row['answer'] ? 'Отвечено' : 'Ждёт ответа' ?></span>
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
                  <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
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
        <?php endforeach; ?>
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
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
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

    // Поиск и фильтры (v61)
    const qaSearch = document.getElementById('qaSearch');
    const qaCards = Array.prototype.slice.call(document.querySelectorAll('.question-card'));
    let qaFilter = 'all';
    function applyQaFilters() {
      const term = (qaSearch.value || '').trim().toLowerCase();
      qaCards.forEach(function (card) {
        const textEl = card.querySelector('.question-text');
        const text = textEl ? textEl.textContent.toLowerCase() : '';
        const okTerm = term === '' || text.indexOf(term) !== -1;
        const okFilter = qaFilter === 'all' || card.dataset.status === qaFilter;
        card.style.display = (okTerm && okFilter) ? '' : 'none';
      });
    }
    if (qaSearch) {
      qaSearch.addEventListener('input', applyQaFilters);
    }
    document.querySelectorAll('.qa-filter').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.qa-filter').forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        qaFilter = btn.dataset.filter;
        applyQaFilters();
      });
    });
  </script>

</body>

</html>
