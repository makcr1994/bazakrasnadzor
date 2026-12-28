<?php
// v63: сессия и CSRF-токен должны быть инициализированы до любого вывода HTML,
// иначе csrf_valid() при POST не видит сессию (headers already sent) и всегда
// выдаёт «Недействительный CSRF-токен».
require_once __DIR__ . '/config.php';
secure_session_start();
require_once __DIR__ . '/auth.php';
$myFullName = trim((string)($currentUser['full_name'] ?? ''));
header('Cache-Control: no-store');

try {
  $pdo = db('test');
} catch (\PDOException $e) {
  error_log('announcements db: ' . $e->getMessage());
  die("Сервис временно недоступен. Попробуйте позже.");
}

// v66/v67: POST-обработчики выполняются ДО любого вывода HTML.
// Если они идут после вывода (hero и пр.), Apache уже отправил заголовки,
// header('Location: ...') не работает (headers already sent), и браузер
// показывает недостроенную страницу вместо возврата к списку.
$isAdmin = is_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_faq') {
  if (!$isAdmin) {
    http_response_code(403);
    die("Удалять вопросы могут только администраторы.");
  }
  if (!csrf_valid($_POST['csrf'] ?? null)) {
    die("Недействительный CSRF-токен. Обновите страницу и попробуйте снова.");
  }
  $delId = (int)($_POST['faq_id'] ?? 0);
  if ($delId > 0) {
    try {
      $pdo->prepare('DELETE FROM faq_answers WHERE faq_id = ?')->execute([$delId]);
    } catch (Throwable $e) {
      // таблица faq_answers может ещё не существовать (до миграции v63)
    }
    try {
      $pdo->prepare('DELETE FROM faq WHERE id = ?')->execute([$delId]);
    } catch (Throwable $e) {
      error_log('announcements delete: ' . $e->getMessage());
      die("Не удалось удалить вопрос: " . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
  }
  header('Location: /announcements.php');
  exit;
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

  header('Location: /announcements.php');
  exit;
}

// v63/v67: добавление ответа — открыт для всех сотрудников (обсуждение)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['faq_id'])) {
  if (!csrf_valid($_POST['csrf'] ?? null)) {
    die("Недействительный CSRF-токен. Обновите страницу и попробуйте снова.");
  }

  if (!isset($_POST['answer'], $_POST['author_name'])) {
    die("Все поля обязательны.");
  }

  $faq_id = (int)$_POST['faq_id'];
  $answer = trim((string)$_POST['answer']);
  // v64: ФИО берём из справочника по текущему логину (подделать нельзя),
  // ручной ввод — только если сотрудник не найден в кеше.
  $author_name = ($myFullName !== '') ? $myFullName : trim((string)$_POST['author_name']);

  if ($answer === '') {
    die("Ответ не может быть пустым.");
  }
  if ($faq_id <= 0) {
    die("Вопрос не найден.");
  }

  try {
    $stmt = $pdo->prepare("INSERT INTO faq_answers (faq_id, answer, author_name, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$faq_id, $answer, $author_name]);
  } catch (Throwable $e) {
    error_log('announcements answer: ' . $e->getMessage());
    die("Не удалось добавить ответ. Скорее всего не выполнена миграция v63_faq_answers.sql. Обновите страницу и попробуйте позже.");
  }
  header('Location: /announcements.php');
  exit;
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Анонимные вопросы | База знаний</title>
  <?php include 'head_end.php'; ?>
  <style>
    .qa-toolbar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin: 0 0 18px; }
    .qa-views { color: #5b6b7c; font-size: .75rem; margin-left: 8px; white-space: nowrap; }
    .qa-delete-form { display: inline; margin-left: 8px; }
    .qa-delete-btn { border: 0; background: transparent; color: #c0392b; cursor: pointer; font-size: .85rem; padding: 4px 6px; }
    .qa-delete-btn:hover { color: #8b1e12; }
    .qa-filters { display: flex; gap: 6px; }
    .qa-filter { padding: 8px 14px; border: 1px solid #c9d4e0; background: #fff; border-radius: 10px; cursor: pointer; font-size: .85rem; color: #3a4a5a; }
    .qa-filter.is-active { background: #2e6fd0; border-color: #2e6fd0; color: #fff; }
    .qa-counter { font-size: .82rem; color: #5b6b7c; }
    .answer-item + .answer-item { margin-top: 10px; padding-top: 10px; border-top: 1px solid #edf1f6; }
    .answer-date { color: #7b8794; font-size: .72rem; margin-left: 6px; }
    .qa-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: .72rem; font-weight: 600; margin-left: 8px; vertical-align: middle; white-space: nowrap; }
    .qa-answered { background: #e8f6ec; color: #20713a; }
    .qa-pending { background: #fdeec8; color: #8a5a00; }
    .qa-tabs { display: flex; gap: 8px; margin: 0 0 18px; flex-wrap: wrap; justify-content: center; }
    .qa-tabs a { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border: 1px solid #c9d4e0; background: #fff; border-radius: 999px; font-size: .85rem; color: #3a4a5a; text-decoration: none; }
    .qa-tabs a.is-active { background: #2e6fd0; border-color: #2e6fd0; color: #fff; }
    .qa-tabs a:hover:not(.is-active) { background: #f0f4fa; }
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
          Любые вопросы, благодарности коллегам, жалобы, предложения по работе Службы.
          Отвечать может любой сотрудник — ФИО подставляется автоматически из справочника.
        </p>
      </div>

      <!-- Вкладки раздела (v76.2): Анонимные вопросы | Анонимные опросы -->
      <nav class="qa-tabs">
        <a class="is-active" href="/announcements.php"><i class="fas fa-comment-dots"></i> Анонимные вопросы</a>
        <a href="/polls.php"><i class="fas fa-poll"></i> Анонимные опросы</a>
      </nav>

      <!-- Кнопка "Задать вопрос" -->
      <div class="btn-center">
        <button class="ask-btn" id="openQuestionModal">
          <i class="fas fa-pen"></i> Задать вопрос
        </button>
      </div>

      <!-- Список вопросов -->
      <div class="questions-grid">
        <?php
        // Отображение вопросов (v64: список faq не зависит от таблицы ответов)
        $sortMode = (($_GET['sort'] ?? '') === 'views') ? 'views' : 'date';
        $orderBy = $sortMode === 'views' ? 'views DESC, created_at DESC' : 'created_at DESC';
        $listError = '';
        try {
          $rows = $pdo->query("SELECT * FROM faq ORDER BY " . $orderBy)->fetchAll();
        } catch (Throwable $e) {
          error_log('announcements list: ' . $e->getMessage());
          $rows = [];
          $listError = $e->getMessage();
        }
        $answersByFaq = [];
        try {
          foreach ($pdo->query("SELECT faq_id, answer, author_name, created_at FROM faq_answers ORDER BY created_at ASC")->fetchAll() as $a) {
            $answersByFaq[(int)$a['faq_id']][] = $a;
          }
        } catch (Throwable $e) {
          // Таблица faq_answers ещё не создана (миграция v63 не выполнена) —
          // вопросы видны, ответы пусты, добавление ответов вернёт ошибку БД.
          $answersByFaq = [];
        }
        $pendingCount = 0;
        foreach ($rows as $row) {
          if (count($answersByFaq[(int)$row['id']] ?? []) === 0) {
            $pendingCount++;
          }
        }
        ?>
        <?php if ($listError !== ''): ?>
        <div style="padding:14px 18px;border:1px solid #e4b3a8;background:#fdf3f1;border-radius:12px;color:#8b1e12;margin-bottom:16px;">
          <strong>Не удалось загрузить вопросы.</strong>
          <div style="font-size:.82rem;margin-top:4px;word-break:break-word;"><?= htmlspecialchars($listError, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <?php endif; ?>
        <!-- Панель фильтров (v62) -->
        <div class="qa-toolbar">
          <div class="qa-filters">
            <button type="button" class="qa-filter <?= $sortMode === 'views' ? '' : 'is-active' ?>" data-filter="all">Все</button>
            <button type="button" class="qa-filter" data-filter="pending">Без ответа</button>
            <button type="button" class="qa-filter" data-filter="answered">С ответом</button>
            <button type="button" class="qa-filter <?= $sortMode === 'views' ? 'is-active' : '' ?>" data-sort="views"><i class="fas fa-fire"></i> Популярные</button>
          </div>
          <span class="qa-counter">Без ответа: <?= $pendingCount ?></span>
        </div>
        <?php foreach ($rows as $row): ?>
          <?php $rowAnswerCount = count($answersByFaq[(int)$row['id']] ?? []); ?>
          <div class="question-card" data-id="<?= (int)$row['id'] ?>" data-status="<?= $rowAnswerCount > 0 ? 'answered' : 'pending' ?>">
            <div class="question-header">
              <div>
                <div class="question-text">
                  <?= htmlspecialchars($row['question'], ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div class="question-meta">Добавлен:
                  <?= htmlspecialchars($row['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                  <span class="qa-badge <?= $rowAnswerCount > 0 ? 'qa-answered' : 'qa-pending' ?>"><?= $rowAnswerCount > 0 ? 'Отвечено' : 'Ждёт ответа' ?></span>
                  <span class="qa-views"><i class="fas fa-eye"></i> <?= isset($row['views']) ? (int)$row['views'] : 0 ?></span>
                </div>
              </div>
              <button class="question-toggle" data-id="<?= (int)$row['id'] ?>" data-count="<?= $rowAnswerCount ?>">
                <i class="fas fa-chevron-down"></i> Ответы (<?= $rowAnswerCount ?>)
              </button>
              <?php if ($isAdmin): ?>
              <form method="POST" class="qa-delete-form">
                <input type="hidden" name="action" value="delete_faq">
                <input type="hidden" name="faq_id" value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="qa-delete-btn" title="Удалить вопрос"><i class="fas fa-trash"></i></button>
              </form>
              <?php endif; ?>
            </div>

            <div class="question-answer" id="answer-<?= (int)$row['id'] ?>">
              <?php foreach ($answersByFaq[$row['id']] ?? [] as $ansRow): ?>
                <div class="answer-item">
                  <div class="answer-text">
                    <?= nl2br(htmlspecialchars($ansRow['answer'], ENT_QUOTES, 'UTF-8')) ?>
                  </div>
                  <div class="answer-author">—
                    <?= htmlspecialchars($ansRow['author_name'], ENT_QUOTES, 'UTF-8') ?>
                    <span class="answer-date"><?= htmlspecialchars($ansRow['created_at'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                  </div>
                </div>
              <?php endforeach; ?>
              <form action="" method="POST" class="answer-form">
                <input type="hidden" name="faq_id" value="<?= (int)$row['id'] ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <textarea name="answer" placeholder="Добавить ответ или продолжить обсуждение..." required></textarea>
                <?php if ($myFullName !== ''): ?>
                <input type="text" name="author_name" value="<?= htmlspecialchars($myFullName, ENT_QUOTES, 'UTF-8') ?>" readonly title="ФИО подставлено из справочника сотрудников">
                <?php else: ?>
                <input type="text" name="author_name" placeholder="Ваше ФИО" required>
                <?php endif; ?>
                <button type="submit">Добавить ответ</button>
              </form>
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
          const isOpen = answerBlock.classList.contains('open');
          this.innerHTML = isOpen
            ? '<i class="fas fa-chevron-up"></i> Скрыть'
            : '<i class="fas fa-chevron-down"></i> Ответы (' + (this.dataset.count || 0) + ')';
          if (isOpen) {
            markViewed(this.closest('.question-card'));
          }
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

    // Фильтры, просмотры и удаление (v62)
    const qaCards = Array.prototype.slice.call(document.querySelectorAll('.question-card'));
    let qaFilter = 'all';
    function applyQaFilters() {
      qaCards.forEach(function (card) {
        card.style.display = (qaFilter === 'all' || card.dataset.status === qaFilter) ? '' : 'none';
      });
    }
    document.querySelectorAll('.qa-filter[data-filter]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.qa-filter[data-filter]').forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        qaFilter = btn.dataset.filter;
        applyQaFilters();
      });
    });
    document.querySelectorAll('.qa-sort-btn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        window.location.href = btn.classList.contains('is-active') ? '?' : '?sort=views';
      });
    });

    // Просмотры: один вопрос — не более одного просмотра за сессию браузера
    function markViewed(card) {
      if (!card) return;
      const id = card.dataset.id;
      if (!id) return;
      let seen = [];
      try { seen = JSON.parse(sessionStorage.getItem('qa_viewed') || '[]'); } catch (e) { seen = []; }
      if (seen.indexOf(id) !== -1) return;
      seen.push(id);
      try { sessionStorage.setItem('qa_viewed', JSON.stringify(seen)); } catch (e) {}
      const fd = new FormData();
      fd.append('id', id);
      fetch('/qa_view.php', { method: 'POST', body: fd }).catch(function () {});
    }

    // Удаление вопроса — с подтверждением
    document.querySelectorAll('.qa-delete-form').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (!window.confirm('Удалить вопрос без возможности восстановления?')) {
          e.preventDefault();
        }
      });
    });
  </script>

</body>

</html>
