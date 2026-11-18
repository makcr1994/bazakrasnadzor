<!DOCTYPE html>
<html lang="ru">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>База знаний</title>
  <?php include 'head_end.php'; ?>
  <style>
    /* ===== Главная страница: карточки разделов ===== */
    .sections-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 340px));
      justify-content: center;
      gap: 22px;
      margin: 36px 0 20px;
    }

    .section-card {
      display: flex;
      flex-direction: column;
      gap: 14px;
      padding: 28px 26px;
      border: 1px solid rgba(128, 128, 128, .22);
      border-radius: 20px;
      background: rgba(128, 128, 128, .06);
      text-decoration: none;
      color: inherit;
      transition: border-color .2s, transform .2s;
    }

    .section-card:hover {
      border-color: rgba(128, 128, 128, .55);
      transform: translateY(-2px);
    }

    .section-card .card-icon {
      width: 52px;
      height: 52px;
      border-radius: 14px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 22px;
      background: rgba(128, 128, 128, .12);
    }

    .section-card h2 {
      margin: 0;
      font-size: 20px;
    }

    .section-card p {
      margin: 0;
      font-size: 14px;
      opacity: .7;
      flex: 1;
    }

    .section-card .card-count {
      font-size: 13px;
      opacity: .65;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    /* ===== Кнопка «назад» в разделе ===== */
    .back-link {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      font-size: 14px;
      opacity: .7;
      text-decoration: none;
      color: inherit;
      margin-bottom: 18px;
    }

    .back-link:hover {
      opacity: 1;
    }

    /* ===== Навигация между разделами ===== */
    .section-nav {
      display: flex;
      justify-content: center;
      gap: 10px;
      flex-wrap: wrap;
      margin: 18px 0 34px;
    }

    .section-nav a {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 9px 16px;
      border-radius: 999px;
      text-decoration: none;
      font-size: 14px;
      border: 1px solid rgba(128, 128, 128, .28);
      color: inherit;
      transition: border-color .2s;
    }

    .section-nav a:hover {
      border-color: rgba(128, 128, 128, .6);
    }

    .section-nav a.is-active {
      opacity: .55;
      pointer-events: none;
    }

    /* ===== Раскладка раздела: схема слева + документы справа ===== */
    .section-split {
      display: grid;
      grid-template-columns: minmax(0, 5fr) minmax(0, 5.5fr);
      gap: 28px;
      align-items: start;
    }

    /* На широких экранах расширяем рабочую область раздела за пределы
       контейнера, чтобы схема и документы занимали больше места */
    @media (min-width: 1200px) {
      .section-split {
        width: calc(100% + 320px);
        margin-left: -160px;
      }
    }

    .scheme-panel {
      position: sticky;
      top: 24px;
      margin: 0;
    }

    .scheme-frame {
      display: block;
      border: none;
      background: transparent;
      padding: 0;
      margin: 0;
    }

    .scheme-frame img {
      display: block;
      width: 100%;
      height: auto;
      border: 1px solid rgba(128, 128, 128, .22);
      border-radius: 16px;
      cursor: zoom-in;
    }

    .scheme-hint {
      display: flex;
      align-items: center;
      gap: 8px;
      justify-content: center;
      margin-top: 10px;
      font-size: 13px;
      opacity: .65;
    }

    .docs-panel {
      margin-top: 0;
    }

    .docs-panel .docs-list {
      margin-top: 0;
    }

    @media (max-width: 920px) {
      .section-split {
        grid-template-columns: 1fr;
      }

      .scheme-panel {
        position: static;
      }
    }
  </style>
</head>

<body>

  <div class="noise"></div>
  <div class="glow-orb orb-1"></div>
  <div class="glow-orb orb-2"></div>

  <?php include 'header.php'; ?>

  <main>
    <div class="container">

      <!-- ================= ГЛАВНАЯ: ВЫБОР РАЗДЕЛА ================= -->
      <div id="view-home">
        <div class="hero">
          <div class="hero-tag">
            <i class="fas fa-book-open"></i> база знаний
          </div>
          <h1 class="hero-title">
            База <span class="hero-accent">знаний</span>
          </h1>
          <p class="hero-desc">
            Выберите раздел — схемы и шаблоны документов
          </p>
        </div>

        <div class="sections-grid">

          <a class="section-card" href="#spor">
            <div class="card-icon"><i class="fas fa-balance-scale"></i></div>
            <h2>Индивидуальный служебный спор</h2>
            <p>Порядок рассмотрения служебного спора и шаблоны документов</p>
            <span class="card-count"><i class="fas fa-file-lines"></i> 6 документов</span>
          </a>

          <a class="section-card" href="#konflikt">
            <div class="card-icon"><i class="fas fa-user-shield"></i></div>
            <h2>Конфликт интересов</h2>
            <p>Алгоритм действий служащего и шаблоны документов</p>
            <span class="card-count"><i class="fas fa-file-lines"></i> 3 документа</span>
          </a>

          <a class="section-card" href="vacation.php">
            <div class="card-icon"><i class="fas fa-umbrella-beach"></i></div>
            <h2>График отпусков</h2>
            <p>Распределение дней отпуска, согласование руководителем, витрина отдела кадров</p>
            <span class="card-count"><i class="fas fa-calendar-days"></i> Планирование года</span>
          </a>

          <a class="section-card" href="#kadry">
            <div class="card-icon"><i class="fas fa-briefcase"></i></div>
            <h2>Шаблоны кадровых заявлений</h2>
            <p>Заявления, уведомления и другие кадровые документы</p>
            <span class="card-count"><i class="fas fa-file-lines"></i> 15 документов</span>
          </a>

        </div>
      </div>

      <!-- ================= РАЗДЕЛ: ИНДИВИДУАЛЬНЫЙ СЛУЖЕБНЫЙ СПОР ================= -->
      <section id="view-spor" class="section-view" hidden>
        <a href="#" class="back-link"><i class="fas fa-arrow-left"></i> Все разделы</a>
        <div class="hero">
          <div class="hero-tag">
            <i class="fas fa-balance-scale"></i> индивидуальный служебный спор
          </div>
          <h1 class="hero-title">
            Индивидуальный <span class="hero-accent">служебный спор</span>
          </h1>
          <p class="hero-desc">
            Порядок рассмотрения служебного спора и шаблоны документов
          </p>
        </div>

        <nav class="section-nav">
          <a href="#spor" class="is-active"><i class="fas fa-balance-scale"></i> Индивидуальный служебный спор</a>
          <a href="#konflikt"><i class="fas fa-user-shield"></i> Конфликт интересов</a>
          <a href="#kadry"><i class="fas fa-briefcase"></i> Шаблоны кадровых заявлений</a>
        </nav>

        <div class="section-split">

          <aside class="scheme-panel">
            <a href="img/scheme_spor.webp" target="_blank" rel="noopener" class="scheme-frame" title="Открыть схему в полном размере">
              <img src="img/scheme_spor.webp" alt="Алгоритм действий служащего при индивидуальном служебном споре" loading="lazy">
            </a>
            <div class="scheme-hint"><i class="fas fa-search-plus"></i> Нажмите на схему, чтобы открыть в полном размере</div>
          </aside>

          <div class="docs-panel">
            <div class="docs-list">

              <a href="files/Заявление о разрешении инд.служебного спора.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Заявление о разрешении индивидуального служебного спора</span><span
                      class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Положение.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Положение</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Протокол заседания комиссии.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Протокол заседания комиссии</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Решение комиссии.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Решение комиссии</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Состав комиссии.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Состав комиссии</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Уведомление о заседании комиссии.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Уведомление о заседании комиссии</span><span class="doc-ext">.docx</span>
                  </div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

            </div>
          </div>

        </div>
      </section>

      <!-- ================= РАЗДЕЛ: КОНФЛИКТ ИНТЕРЕСОВ ================= -->
      <section id="view-konflikt" class="section-view" hidden>
        <a href="#" class="back-link"><i class="fas fa-arrow-left"></i> Все разделы</a>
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
          <a href="#spor"><i class="fas fa-balance-scale"></i> Индивидуальный служебный спор</a>
          <a href="#konflikt" class="is-active"><i class="fas fa-user-shield"></i> Конфликт интересов</a>
          <a href="#kadry"><i class="fas fa-briefcase"></i> Шаблоны кадровых заявлений</a>
        </nav>

        <div class="section-split">

          <aside class="scheme-panel">
            <a href="img/scheme_ki.webp" target="_blank" rel="noopener" class="scheme-frame" title="Открыть схему в полном размере">
              <img src="img/scheme_ki.webp" alt="Алгоритм действия служащего при конфликте интересов" loading="lazy">
            </a>
            <div class="scheme-hint"><i class="fas fa-search-plus"></i> Нажмите на схему, чтобы открыть в полном размере</div>
          </aside>

          <div class="docs-panel">
            <div class="docs-list">

              <a href="files/Состав комиссии.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Состав комиссии</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Уведомление.docx" class="doc-item" download>
                <div class="doc-info">
                  <div class="doc-icon"><i class="fas fa-file-word"></i></div>
                  <div><span class="doc-name">Уведомление</span><span class="doc-ext">.docx</span></div>
                </div>
                <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
              </a>

              <a href="files/Указ Губернатора Красноярского края от 21_10_2024 N 310-уг.docx" class="doc-item" download>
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

      <!-- ================= РАЗДЕЛ: ШАБЛОНЫ КАДРОВЫХ ЗАЯВЛЕНИЙ ================= -->
      <section id="view-kadry" class="section-view" hidden>
        <a href="#" class="back-link"><i class="fas fa-arrow-left"></i> Все разделы</a>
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
          <a href="#spor"><i class="fas fa-balance-scale"></i> Индивидуальный служебный спор</a>
          <a href="#konflikt"><i class="fas fa-user-shield"></i> Конфликт интересов</a>
          <a href="#kadry" class="is-active"><i class="fas fa-briefcase"></i> Шаблоны кадровых заявлений</a>
        </nav>

        <!--
          ЗАГОТОВКА ДЛЯ СХЕМЫ (когда в папке раздела появится изображение):
          1) загрузите его в формате WebP в папку img/ под именем scheme_kadry.webp;
          2) раскомментируйте блок ниже и перенесите список .docs-list
             внутрь <div class="docs-panel">.

        <div class="section-split">

          <aside class="scheme-panel">
            <a href="img/scheme_kadry.webp" target="_blank" rel="noopener" class="scheme-frame" title="Открыть схему в полном размере">
              <img src="img/scheme_kadry.webp" alt="Схема раздела «Шаблоны кадровых заявлений»" loading="lazy">
            </a>
            <div class="scheme-hint"><i class="fas fa-search-plus"></i> Нажмите на схему, чтобы открыть в полном размере</div>
          </aside>

          <div class="docs-panel">
            <div class="docs-list">
        -->

        <div class="docs-list">

          <a href="files/Заявление на день отдыха (донорство).doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на день отдыха (донорство)</span><span class="doc-ext">.doc</span>
              </div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на день сдачи крови.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на день сдачи крови</span><span class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление считать рабочим днем донарский день.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление считать рабочим днём донорский день</span><span
                  class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на выплату к отпуску.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на выплату к отпуску</span><span class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на выплату до 1,5 лет.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на выплату до 1,5 лет</span><span class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление пособие по уходу за ребенком.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление — пособие по уходу за ребёнком</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на дни отдыха по уходу за ребенком-инвалидом.rtf" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-alt"></i></div>
              <div><span class="doc-name">Заявление на дни отдыха по уходу за ребёнком-инвалидом</span><span
                  class="doc-ext">.rtf</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на изменение периода оплачиваемого отпуска.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на изменение периода отпуска</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на оплачиваемый отпуск после выхода из декрета.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на оплачиваемый отпуск после выхода из декрета</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на отпуск без сохранения зп.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на отпуск без сохранения зарплаты</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на мат помощь в связи с бракосочетанием.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Материальная помощь в связи с бракосочетанием</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на мат помощь в связи с рождением ребенка.doc" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Материальная помощь в связи с рождением ребёнка</span><span
                  class="doc-ext">.doc</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на мат помощь в связи со смертью родственника.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Материальная помощь в связи со смертью родственника</span><span
                  class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление на увольнение.docx" class="doc-item" download>
            <div class="doc-info">
              <div class="doc-icon"><i class="fas fa-file-word"></i></div>
              <div><span class="doc-name">Заявление на увольнение</span><span class="doc-ext">.docx</span></div>
            </div>
            <div class="doc-download"><i class="fas fa-download"></i> Скачать</div>
          </a>

          <a href="files/Заявление о смене фамилии.doc" class="doc-item" download>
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
      </section>

    </div>
  </main>

  <?php include 'footer.php'; ?>

  <script>
    (function () {
      var home = document.getElementById('view-home');
      var views = {
        spor: document.getElementById('view-spor'),
        konflikt: document.getElementById('view-konflikt'),
        kadry: document.getElementById('view-kadry')
      };

      function show(name) {
        home.hidden = (name !== 'home');
        for (var key in views) {
          views[key].hidden = (key !== name);
        }
        if (name !== 'home') {
          window.scrollTo({ top: 0 });
        }
      }

      function fromHash() {
        var name = location.hash.replace('#', '');
        show(views[name] ? name : 'home');
      }

      window.addEventListener('hashchange', fromHash);
      fromHash();
    })();
  </script>

</body>

</html>
