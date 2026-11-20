<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Шаблоны кадровых заявлений | База знаний</title>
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
<section id="view-kadry" class="section-view">
        <a href="/page/kadry/" class="back-link"><i class="fas fa-arrow-left"></i> Все разделы</a>
        <div class="hero">
          <div class="hero-tag">
            <i class="fas fa-briefcase"></i> кадровые вопросы
          </div>
          <h1 class="hero-title">
            Шаблоны <span class="hero-accent">документов</span>
          </h1>
          <p class="hero-desc">
            Заявления, уведомления и другие кадровые документы
          </p>
        </div>

        <nav class="section-nav">
          <a href="/page/kadry/spor/"><i class="fas fa-balance-scale"></i> Индивидуальный служебный спор</a>
          <a href="/page/kadry/konflikt/"><i class="fas fa-user-shield"></i> Конфликт интересов</a>
          <a href="/page/kadry/zayavleniya/" class="is-active"><i class="fas fa-briefcase"></i> Шаблоны кадровых заявлений</a>
        </nav>

        <!--
          ЗАГОТОВКА ДЛЯ СХЕМЫ (когда в папке раздела появится изображение):
          1) загрузите его в формате WebP в папку img/ под именем scheme_kadry.webp;
          2) раскомментируйте блок ниже и перенесите список .docs-list
             внутрь <div class="docs-panel">.

        <div class="section-split">

          <aside class="scheme-panel">
            <a href="/img/scheme_kadry.webp" target="_blank" rel="noopener" class="scheme-frame" title="Открыть схему в полном размере">
              <img src="/img/scheme_kadry.webp" alt="Схема раздела «Шаблоны кадровых заявлений»" loading="lazy">
            </a>
            <div class="scheme-hint"><i class="fas fa-search-plus"></i> Нажмите на схему, чтобы открыть в полном размере</div>
          </aside>

          <div class="docs-panel">
            <div class="docs-list">
        -->

        <div class="docs-list">

          <a href="/files/Заявление на день отдыха (донорство).doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на день отдыха (донорство)</span><span class="doc-ext">.doc</span>
              </div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на день сдачи крови.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на день сдачи крови</span><span class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление считать рабочим днем донарский день.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление считать рабочим днём донорский день</span><span
                  class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на выплату к отпуску.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на выплату к отпуску</span><span class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на выплату до 1,5 лет.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на выплату до 1,5 лет</span><span class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление пособие по уходу за ребенком.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление — пособие по уходу за ребёнком</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на дни отдыха по уходу за ребенком-инвалидом.rtf" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-alt"></i></div>
              <div><span class="doc-name">Заявление на дни отдыха по уходу за ребёнком-инвалидом</span><span
                  class="doc-ext">.rtf</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на изменение периода оплачиваемого отпуска.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на изменение периода отпуска</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на оплачиваемый отпуск после выхода из декрета.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на оплачиваемый отпуск после выхода из декрета</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на отпуск без сохранения зп.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на отпуск без сохранения зарплаты</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на мат помощь в связи с бракосочетанием.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Материальная помощь в связи с бракосочетанием</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на мат помощь в связи с рождением ребенка.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Материальная помощь в связи с рождением ребёнка</span><span
                  class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на мат помощь в связи со смертью родственника.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Материальная помощь в связи со смертью родственника</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление на увольнение.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на увольнение</span><span class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="/files/Заявление о смене фамилии.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление о смене фамилии</span><span class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

        </div>

        <!--
            </div>
          </div>
          (конец заготовки для схемы)
        -->
        </div>
    </main>

    <?php include __DIR__ . '/../../../footer.php'; ?>

</body>

</html>
