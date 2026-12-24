<?php
require_once __DIR__ . '/config.php';

$pdo = null;
try {
    $pdo = db('admin_notification');
} catch (PDOException $e) {
    error_log('index db: ' . $e->getMessage());
    $pdo = null;
}

// ===== ПОЛУЧЕНИЕ УВЕДОМЛЕНИЯ =====
$notification_message = '';
$notification_active = false;
$notification_expires_at = null;

if ($pdo !== null) {
    try {
        $today = date('Y-m-d');
        $stmt = $pdo->prepare("
            SELECT message, expires_at 
            FROM admin_notification 
            WHERE id = 1 
              AND is_active = 1 
              AND (expires_at IS NULL OR expires_at >= :today)
        ");
        $stmt->execute([':today' => $today]);
        $notif = $stmt->fetch();

        if ($notif && !empty($notif['message'])) {
            $notification_message = $notif['message'];
            $notification_active = true;
            $notification_expires_at = $notif['expires_at'];
        }
    } catch (PDOException $e) {
        error_log('index notification: ' . $e->getMessage());
        $notification_message = '';
        $notification_active = false;
        $notification_expires_at = null;
    }
}
?>


<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>База знаний | Служба строительного надзора</title>    
    <?php include 'head_end.php'; ?>

    <!-- Intro.js: стили и темы тура -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intro.js/7.2.0/introjs.min.css">
    <style>
    /* === Стили онбординг-тура (Intro.js) — v2 === */
    .introjs-overlay {
        background: rgba(10, 10, 20, 0.75);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
        z-index: 99998;
    }
    .introjs-helperLayer {
        background: transparent;
        border: 2px solid var(--accent, #6a8fd4);
        border-radius: 12px;
        box-shadow: 0 0 30px rgba(145, 175, 247, 0.25);
        transition: all .3s ease;
        z-index: 99999;
    }
    .introjs-tooltip {
        box-sizing: border-box;
        max-width: 340px;
        background-color: var(--bg-card, #1a1a2e);
        border: 1px solid var(--accent-border, rgba(145,175,247,.2));
        border-radius: 16px;
        box-shadow: var(--shadow-card, 0 20px 30px -12px rgba(0,0,0,.3));
        padding: 20px;
        font-family: 'Inter', sans-serif;
        animation: introFadeIn .3s ease;
    }
    .introjs-tooltip-header {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        padding: 0 0 10px;
        border-bottom: 1px solid var(--accent-border, rgba(145,175,247,.2));
        margin-bottom: 12px;
    }
    .introjs-tooltip-title {
        width: auto;
        flex: 1;
        color: var(--accent-light, #a8c0f9);
        font-weight: 700;
        font-size: 1.15rem;
        min-height: 0;
    }
    .introjs-tooltiptext {
        color: var(--text-light, #c8c8d8);
        font-size: .95rem;
        line-height: 1.6;
        padding: 0;
    }
    .introjs-tooltipbuttons {
        border-top: none;
        padding: 14px 0 0;
        text-align: right;
        white-space: normal;          /* кнопки переносятся, а не вылезают */
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .introjs-button {
        box-sizing: border-box;
        padding: 8px 20px;
        background-color: var(--accent, #6a8fd4) !important;
        color: #fff !important;
        text-shadow: none !important;
        border: none;
        border-radius: 10px;
        font-weight: 600;
        font-size: .9rem;
        line-height: 1.4;
        transition: background-color .3s ease, transform .3s ease;
    }
    .introjs-button:hover {
        background-color: var(--accent-dark, #4a6fa8) !important;
        color: #fff !important;
        transform: translateY(-1px);
        box-shadow: none;
    }
    .introjs-button:focus {
        outline: none;
        box-shadow: 0 0 0 3px var(--accent-shadow, rgba(106,143,212,.25));
    }
    .introjs-prevbutton {
        background-color: var(--bg-input, rgba(0,0,0,.05)) !important;
        color: var(--text-light, #c8c8d8) !important;
        margin-right: auto;           /* «Назад» прижимается влево */
    }
    .introjs-prevbutton:hover {
        background-color: var(--bg-hover, rgba(0,0,0,.08)) !important;
        color: var(--text-body, #e8e8f0) !important;
    }
    /* Кнопка «Пропустить» — обычный текст, без absolute и фиксированной ширины крестика */
    .introjs-skipbutton {
        position: static;
        width: auto;
        height: auto;
        line-height: normal;
        font-size: .9rem;
        font-weight: 500;
        background: transparent;
        border: none;
        border-radius: 10px;
        color: var(--text-muted, #8a8a9e);
        padding: 8px 12px;
        cursor: pointer;
        text-decoration: none;
    }
    .introjs-skipbutton:hover,
    .introjs-skipbutton:focus {
        color: var(--text-body, #e8e8f0);
        background: var(--bg-hover, rgba(0,0,0,.08));
        text-decoration: none;
        outline: none;
    }
    .introjs-disabled {
        opacity: .45;
        cursor: default;
        background-color: var(--bg-input, rgba(0,0,0,.05)) !important;
        color: var(--text-muted, #8a8a9e) !important;
        box-shadow: none;
    }
    .introjs-progressbar {
        background: var(--accent-bg, rgba(145,175,247,.12));
        border-radius: 10px;
        height: 6px;
    }
    .introjs-progressbar .introjs-progress {
        background: var(--accent, #6a8fd4);
        border-radius: 10px;
        height: 100%;
    }
    .introjs-arrow { border: 10px solid transparent; }
    .introjs-arrow.top { border-bottom-color: var(--bg-card, #1a1a2e); }
    .introjs-arrow.bottom { border-top-color: var(--bg-card, #1a1a2e); }
    .introjs-arrow.left { border-right-color: var(--bg-card, #1a1a2e); }
    .introjs-arrow.right { border-left-color: var(--bg-card, #1a1a2e); }
    .introjs-helperNumberLayer {
        background: var(--accent, #6a8fd4);
        color: #fff;
        font-weight: 700;
        font-size: 13px;
        border-radius: 50%;
        width: 26px; height: 26px;
        line-height: 26px;
        text-align: center;
        box-shadow: 0 4px 16px var(--accent-shadow, rgba(106,143,212,.25));
    }
    @keyframes introFadeIn {
        from { opacity: 0; transform: translateY(20px); }
        to   { opacity: 1; transform: translateY(0); }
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
        
          <?php if (!empty($notification_message) && $notification_active): ?>
              
              <div class="site-notification">
              <div class="notification-title">Объявление</div>
                  <div class="notification-content">
                      <span class="notification-text"><?= htmlspecialchars($notification_message, ENT_QUOTES, 'UTF-8') ?></span>
              </div>
              </div>
          <?php endif; ?>
          
    
            <div class="hero" id="hero">
                <div class="hero-tag">
                    <i class="fas fa-database"></i> внутренний портал
                </div>
                <h1 class="hero-title">
                    База знаний<br>
                    <span class="hero-accent">Службы надзора</span>
                </h1>
                <p class="hero-desc">
                    Централизованная платформа для доступа к документам, журналам,<br>
                    инструкциям и сервисам
                </p>
            </div>

            <div class="section-header">
                <span class="section-tag">навигация</span>
                <h2 class="section-title">Выберите раздел</h2>
            </div>

            <div class="cards-grid" id="section-cards">
                <a href="page/zhurnaly/zhurnaly.php" class="card">
                    <div class="card-icon"><i class="fas fa-book"></i></div>
                    <h3>Журналы заявок</h3>
                    <p>ИТ, автотранспорт, журнал отсутствия</p>
                    <div class="card-footer">
                        <span class="card-badge">4 журнала</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="slide2.php" class="card">
                    <div class="card-icon"><i class="fas fa-user-graduate"></i></div>
                    <h3>Для новых сотрудников</h3>
                    <p>Пошаговые инструкции при поступлении</p>
                    <div class="card-footer">
                        <span class="card-badge">9 шагов</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="slide1.php" class="card">
                    <div class="card-icon"><i class="fas fa-briefcase"></i></div>
                    <h3>Кадровые вопросы</h3>
                    <p>Шаблоны документов</p>
                    <div class="card-footer">
                        <span class="card-badge">14 шаблонов</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>
                
                <a href="page/testirovanie/" class="card card-test" id="testCard">
                    <div class="card-icon"><i class="fas fa-clipboard-list"></i></div>
                    <h3>Тестирование</h3>
                    <p>Проверка знаний в области ИТ</p>
                    <div class="card-footer">
                        <span class="card-badge">Аттестация</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="excel.php" class="card">
                    <div class="card-icon"><i class="fas fa-scale-balanced"></i></div>
                    <h3>Обязательные требования</h3>
                    <p>ФГИС РОТ, нормативная база</p>
                    <div class="card-footer">
                        <span class="card-badge">Документы</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="announcements.php" class="card">
                    <div class="card-icon"><i class="fas fa-comment-dots"></i></div>
                    <h3>Анонимные вопросы</h3>
                    <p>Обратная связь, предложения</p>
                    <div class="card-footer">
                        <span class="card-badge">AI-поиск</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

                <a href="page/equipment/index.php" class="card">
                    <div class="card-icon"><i class="fas fa-box-open"></i></div>
                    <h3>Выдача оборудования</h3>
                    <p>Заявки на технику, склад и история выдач</p>
                    <div class="card-footer">
                        <span class="card-badge">Склад</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>

<?php if (is_admin()): ?>
                <a href="/doc-ack/" class="card">
                    <div class="card-icon"><i class="fas fa-folder-open"></i></div>
                    <h3>Работа ОРД</h3>
                    <p>Электронное ознакомление с документами</p>
                    <div class="card-footer">
                        <span class="card-badge">Документы</span>
                        <span class="card-arrow"><i class="fas fa-arrow-right"></i></span>
                    </div>
                </a>
<?php endif; ?>
            </div>
        </div>
    </main>

   <?php include 'footer.php'; ?>

 
  
    <!-- Intro.js: сам тур -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/intro.js/7.2.0/intro.min.js"></script>
    <script>
        (function() {
            const TOUR_KEY = 'baza_onboarding_seen_v1';
            const tourCompleted = localStorage.getItem(TOUR_KEY);

            function startTour() {
                if (typeof introJs === 'undefined') {
                    console.warn('Intro.js не загрузился (нет доступа к CDN?)');
                    return;
                }

                const steps = [];
                const add = (selector, title, intro, position) => {
                    const el = document.querySelector(selector);
                    if (!el) return;
                    steps.push({ element: el, title: title, intro: intro, position: position || 'auto' });
                };

                add('#hero', 'Добро пожаловать!',
                    'Это внутренний портал Службы: здесь документы, журналы, тестирование и сервисы. ' +
                    'Проведём короткий обзор — займёт пару минут.', 'bottom');
                add('#tourBtn', 'Обзор портала',
                    'Я — эта кнопка. Если захотите пройти обзор ещё раз — просто нажмите меня.', 'bottom');
                add('#logo', 'Домой — в один клик',
                    'Логотип всегда возвращает на главную страницу с любого раздела.', 'bottom');
                add('a[href="page/zhurnaly/zhurnaly.php"].card', 'Журналы заявок',
                    'Заявки на <strong>автотранспорт</strong>, журнал <strong>отсутствия</strong> сотрудников, ' +
                    'бронь <strong>716 кабинета</strong> и заявки в ИТ-отдел.', 'bottom');
                add('a[href="slide2.php"].card', 'Для новых сотрудников',
                    '<strong>9 обязательных шагов</strong> при поступлении: инструктажи, пароль, ЭП и доступы.', 'bottom');
                add('a[href="slide1.php"].card', 'Кадровые вопросы',
                    '<strong>14 шаблонов</strong> документов: заявления, справки, схемы процесса.', 'bottom');
                add('#testCard', 'Тестирование',
                    'Проверка знаний в области ИТ: пробный режим — 25 вопросов, ' +
                    'основной (аттестация) — по паролю.', 'bottom');
                add('a[href="excel.php"].card', 'Обязательные требования',
                    'Актуальная таблица <strong>ФГИС РОТ</strong> и нормативная база.', 'bottom');
                add('a[href="announcements.php"].card', 'Анонимные вопросы',
                    'Задайте вопрос или предложите идею <strong>анонимно</strong>. ' +
                    'Отвечают администраторы.', 'bottom');
                add('.current-user', 'Вы вошли как…',
                    'Ваши ФИО из доменной учётной записи. Под ними сохраняются все заявки и брони.', 'bottom');

                if (!steps.length) return;

                let intro = introJs();
                intro.setOptions({
                    steps: steps,
                    showProgress: true,
                    showBullets: false,
                    exitOnOverlayClick: false,
                    scrollToElement: true,
                    doneLabel: 'Готово',
                    nextLabel: 'Далее &rarr;',
                    prevLabel: '&larr; Назад',
                    skipLabel: 'Пропустить'
                });
                // Фикс «съехавшей» подсветки: Intro.js не следит за скроллом и ресайзом сам.
                const onViewportChange = () => { if (intro) intro.refresh(); };
                window.addEventListener('scroll', onViewportChange, { passive: true });
                window.addEventListener('resize', onViewportChange);


                intro.oncomplete(function() {
                    localStorage.setItem(TOUR_KEY, '1');
                    showNotification('Обучение пройдено! Если забудете — кнопка «Обзор портала» в шапке.');
                });

                intro.onexit(function() {
                    if (!localStorage.getItem(TOUR_KEY)) {
                        localStorage.setItem(TOUR_KEY, '1');
                        showNotification('Обзор пропущен. Запустить снова можно кнопкой «Обзор портала».');
                    }
                });

                intro.start();
            }

            function showNotification(text) {
                const div = document.createElement('div');
                div.style.cssText = [
                    'position: fixed', 'bottom: 90px', 'left: 50%', 'transform: translateX(-50%)',
                    'background: #1a3a2a', 'color: #8fdf9f', 'padding: 16px 32px',
                    'border-radius: 12px', 'border: 1px solid #28a745', 'font-size: 1rem',
                    'z-index: 99999', 'box-shadow: 0 8px 32px rgba(0,0,0,0.5)'
                ].join(';');
                div.textContent = text;
                document.body.appendChild(div);
                setTimeout(function() {
                    div.style.opacity = '0';
                    div.style.transition = 'opacity .5s';
                    setTimeout(function() { div.remove(); }, 500);
                }, 3000);
            }

            // Кнопка в шапке — всегда запускает тур заново.
            document.addEventListener('click', function(e) {
                const btn = e.target.closest('#tourBtn');
                if (btn) {
                    e.preventDefault();
                    startTour();
                }
            });

            // Автозапуск: первый визит или явный запрос ?tour=1 (диплинк).
            const forced = new URLSearchParams(window.location.search).get('tour') === '1';
            if (forced || !tourCompleted) {
                setTimeout(startTour, 600);
            }
        })();
    </script>

</body>

</html>
