<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Конфликт интересов | База знаний</title>
    <?php include __DIR__ . '/../../../head_end.php'; ?>
    <link rel="stylesheet" href="/css/kadry.css?v=<?= @filemtime($_SERVER["DOCUMENT_ROOT"]."/css/kadry.css") ?: date("YmdHis") ?>">
</head>
<body>

    <div class="noise"></div>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <?php include __DIR__ . '/../../../header.php'; ?>

    <main>
        <div class="container">
<section id="view-konflikt" class="section-view">
        <a href="/page/kadry/" class="back-link"><i class="fas fa-arrow-left"></i> Все разделы</a>
        <div class="hero">
          <div class="hero-tag">
            <i class="fas fa-user-shield"></i> конфликт интересов
          </div>
          <h1 class="hero-title">
            Конфликт <span class="hero-accent">интересов</span>
          </h1>
          <p class="hero-desc">
            Алгоритм действий служащего и шаблоны документов
          </p>
        </div>

        <nav class="section-nav">
          <a href="/page/kadry/spor/"><i class="fas fa-balance-scale"></i> Индивидуальный служебный спор</a>
          <a href="/page/kadry/konflikt/" class="is-active"><i class="fas fa-user-shield"></i> Конфликт интересов</a>
          <a href="/page/kadry/zayavleniya/"><i class="fas fa-briefcase"></i> Шаблоны кадровых заявлений</a>
        </nav>

        <div class="section-split">

          <aside class="scheme-panel">
            <a href="/img/scheme_ki.webp" target="_blank" rel="noopener" class="scheme-frame" title="Открыть схему в полном размере">
              <img src="/img/scheme_ki.webp" alt="Алгоритм действия служащего при конфликте интересов" loading="lazy">
            </a>
            <div class="scheme-hint"><i class="fas fa-search-plus"></i> Нажмите на схему, чтобы открыть в полном размере</div>
          </aside>

          <div class="docs-panel">
            <div class="docs-list">

              <a href="/files/Состав комиссии.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Состав комиссии</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="/files/Уведомление.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Уведомление</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="/files/Указ Губернатора Красноярского края от 21_10_2024 N 310-уг.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Указ Губернатора Красноярского края от 21.10.2024 № 310-уг</span><span
                      class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

            </div>
          </div>

        </div>
      </section>
        </div>
    </main>

    <?php include __DIR__ . '/../../../footer.php'; ?>

</body>

</html>
