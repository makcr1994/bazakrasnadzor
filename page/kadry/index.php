<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Кадровые вопросы | База знаний</title>
    <?php include __DIR__ . '/../../head_end.php'; ?>
    <link rel="stylesheet" href="/css/kadry.css?v=<?= @filemtime($_SERVER["DOCUMENT_ROOT"]."/css/kadry.css") ?: date("YmdHis") ?>">
</head>
<body>

    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <?php include __DIR__ . '/../../header.php'; ?>

    <main>
        <div class="container">
<div id="view-home">
        <div class="hero">
          <div class="hero-tag">
            <i class="fas fa-briefcase"></i> кадровые вопросы
          </div>
          <h1 class="hero-title">
            Кадровые <span class="hero-accent">вопросы</span>
          </h1>
          <p class="hero-desc">
            Шаблоны документов, схемы процессов и график отпусков
          </p>
        </div>

        <div class="sections-grid">

          <a class="section-card" href="/page/kadry/spor/">
            <div class="card-icon"><i class="fas fa-balance-scale"></i></div>
            <h2>Индивидуальный служебный спор</h2>
            <p>Порядок рассмотрения служебного спора и шаблоны документов</p>
            <span class="card-count"><i class="fas fa-file-lines"></i> 6 документов</span>
          </a>

          <a class="section-card" href="/page/kadry/konflikt/">
            <div class="card-icon"><i class="fas fa-user-shield"></i></div>
            <h2>Конфликт интересов</h2>
            <p>Алгоритм действий служащего и шаблоны документов</p>
            <span class="card-count"><i class="fas fa-file-lines"></i> 3 документа</span>
          </a>

          <a class="section-card" href="/page/kadry/otpuska/">
            <div class="card-icon"><i class="fas fa-umbrella-beach"></i></div>
            <h2>График отпусков</h2>
            <p>Распределение дней отпуска, согласование руководителем, витрина отдела кадров</p>
            <span class="card-count"><i class="fas fa-calendar-days"></i> Планирование года</span>
          </a>

          <a class="section-card" href="/page/kadry/zayavleniya/">
            <div class="card-icon"><i class="fas fa-briefcase"></i></div>
            <h2>Шаблоны кадровых заявлений</h2>
            <p>Заявления, уведомления и другие кадровые документы</p>
            <span class="card-count"><i class="fas fa-file-lines"></i> 15 документов</span>
          </a>

        </div>
      </div>
        </div>
    </main>

    <?php include __DIR__ . '/../../footer.php'; ?>

</body>

</html>
