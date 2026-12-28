<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';

$fullName = trim($currentUser['full_name'] ?? '');

$shortName = $fullName;

if ($fullName !== '') {
    $nameParts = preg_split('/\s+/u', $fullName);

    if (count($nameParts) >= 2) {
        $surname = $nameParts[0];
        $firstName = $nameParts[1];

        $initial = mb_substr($firstName, 0, 1, 'UTF-8');

        $shortName = $surname . ' ' . $initial . '.';
    }
}

?>

<?php
// Единая проверка администратора — список логинов в config.php ($ADMIN_LOGINS).
$isAdmin = is_admin();
?>

<?php
// Общие уведомления шапки (v80): единая точка notify_items() из src/notify.php.
// Разделы добавляют свои пункты провайдерами в src/notify-providers/ — header.php не правится.
$notifyItems = [];
if (!empty($GLOBALS['currentLogin'])) {
    try {
        if (is_file(__DIR__ . '/src/notify.php')) {
            require_once __DIR__ . '/src/notify.php';
            $notifyItems = notify_items();
        }
    } catch (Throwable $e) { $notifyItems = []; }
}
$notifyBadge = 0;
foreach ($notifyItems as $ni) { $notifyBadge += max(0, (int)$ni['count']); }
?>

<header class="header">
    <div class="container">
        <div class="header-inner">
            <a href="/" class="logo" id="logo">
                <img src="/images/logo.png" alt="Логотип">
                <div>
                    <div class="logo-title">База знаний</div>
                    <div class="logo-subtitle">Служба строительного надзора</div>
                </div>
            </a>
            
            <div class="header-center">
                <?php if ($isAdmin): ?>
                <div class="admin-menu" id="adminMenu">
                    <button type="button" class="admin-btn" id="adminMenuBtn" aria-haspopup="true" aria-expanded="false">
                        <i class="fas fa-cog"></i> Админ-панель
                        <i class="fas fa-chevron-down" style="font-size:.7rem;margin-left:4px;"></i>
                    </button>
                    <div class="admin-menu-list">
                        <a href="/admin.php"><i class="fas fa-bell"></i> Уведомления</a>
                        <a href="/admin_journals.php"><i class="fas fa-broom"></i> Журналы</a>
                        <a href="/admin_auth.php"><i class="fas fa-key"></i> Авторизация</a>
                        <a href="/admin_settings.php"><i class="fas fa-sliders-h"></i> Настройки</a>
                        <a href="/admin_quiz_questions.php"><i class="fas fa-question-circle"></i> Вопросы тестов</a>
                        <a href="/page/equipment/index.php"><i class="fas fa-box-open"></i> Выдача оборудования</a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="header-actions">
            
            <?php if (!empty($notifyItems) && $notifyBadge > 0): ?>
            <div class="poll-bell" id="pollBell">
                <button type="button" class="poll-bell-btn" id="pollBellBtn" aria-haspopup="true" aria-expanded="false"
                        title="Ожидает вас">
                    <i class="fas fa-bell"></i>
                    <span class="poll-bell-badge"><?= $notifyBadge ?></span>
                </button>
                <div class="poll-bell-list" id="pollBellList">
                    <div class="poll-bell-head">Ожидает вас</div>
                    <?php foreach ($notifyItems as $ni): ?>
                    <a href="<?= htmlspecialchars($ni['url'], ENT_QUOTES, 'UTF-8') ?>">
                        <i class="fas <?= htmlspecialchars($ni['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                        <?= htmlspecialchars($ni['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
                        <button type="button" class="tour-btn" id="tourBtn" title="Обзор портала: что где находится">
                <i class="fas fa-graduation-cap"></i>
                <span class="tour-btn-text">Обзор портала</span>
            </button>

            <div class="theme-switch-wrapper">
                <span class="icon-label" id="lightLabel">
                    <i class="fas fa-sun"></i>
                </span>
                <label class="theme-switch" for="themeToggle" aria-label="Переключить тему">
                    <input type="checkbox" id="themeToggle">
                    <span class="slider"></span>
                </label>
                <span class="icon-label" id="darkLabel">
                    <i class="fas fa-moon"></i>
                </span>
            </div>
            
            <div class="current-user"
               title="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>">
              <i class="fas fa-user-circle"></i>
              <span>
                  <?= htmlspecialchars($shortName, ENT_QUOTES, 'UTF-8') ?>
              </span>
            </div>
    </div>
    
    
    </div> 
    </div>
</header>

<style>
    .tour-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: transparent;
        border: 1px solid var(--accent-border);
        border-radius: 999px;
        color: var(--accent-light);
        font-family: inherit;
        font-size: .9rem;
        font-weight: 500;
        padding: 8px 16px;
        cursor: pointer;
        transition: background .3s ease, transform .3s ease;
    }
    .tour-btn:hover {
        background: var(--accent-bg);
        transform: translateY(-1px);
    }
    @media (max-width: 720px) {
        .tour-btn-text { display: none; }
        .tour-btn { padding: 8px 12px; }
    }
    /* Выпадающее меню «Админ-панель» (патч v43) */
    .admin-menu { position: relative; display: inline-block; }
    .admin-menu .admin-btn { white-space: nowrap; }
    .admin-menu-list {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        min-width: 210px;
        background: var(--card-bg, #ffffff);
        color: var(--text-primary, #1c2733);
        border: 1px solid var(--accent-border, #d7dee8);
        border-radius: 12px;
        box-shadow: 0 12px 30px rgba(20, 40, 70, .18);
        padding: 6px;
        display: none;
        z-index: 1000;
    }
    .admin-menu:hover .admin-menu-list,
    .admin-menu.open .admin-menu-list { display: block; }
    .admin-menu-list a {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 8px;
        color: var(--text-primary, #1c2733);
        text-decoration: none;
        font-size: .9rem;
        white-space: nowrap;
    }
    .admin-menu-list a:hover { background: var(--accent-bg, #eef2f8); }
    /* Колокольчик непройденных опросов (v79) */
    .poll-bell { position: relative; display: inline-block; }
    .poll-bell-btn {
        position: relative;
        background: transparent;
        border: 1px solid var(--accent-border);
        border-radius: 999px;
        color: var(--accent-light);
        width: 38px;
        height: 38px;
        font-size: 1rem;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background .3s ease, transform .3s ease;
    }
    .poll-bell-btn:hover { background: var(--accent-bg); transform: translateY(-1px); }
    .poll-bell-badge {
        position: absolute;
        top: -5px;
        right: -5px;
        background: #e5484d;
        color: #fff;
        border-radius: 999px;
        font-size: .68rem;
        font-weight: 700;
        line-height: 1;
        padding: 3px 6px;
        min-width: 16px;
        text-align: center;
    }
    .poll-bell-list {
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        min-width: 280px;
        max-width: 340px;
        background: var(--card-bg, #ffffff);
        color: var(--text-primary, #1c2733);
        border: 1px solid var(--accent-border, #d7dee8);
        border-radius: 12px;
        box-shadow: 0 12px 30px rgba(20, 40, 70, .18);
        padding: 6px;
        display: none;
        z-index: 1000;
    }
    .poll-bell.open .poll-bell-list { display: block; }
    .poll-bell-head {
        padding: 8px 12px;
        font-size: .78rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: var(--text-muted, #7a8899);
    }
    .poll-bell-list a {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 8px;
        color: var(--text-primary, #1c2733);
        text-decoration: none;
        font-size: .9rem;
        line-height: 1.3;
    }
    .poll-bell-list a i { color: var(--accent-light, #2e6fd0); flex: none; }
    .poll-bell-list a:hover { background: var(--accent-bg, #eef2f8); }
</style>

<script src="/js/themes_change.js"> </script>

<script>
    // Выпадающее меню «Админ-панель»: клик открывает/закрывает, клик мимо — закрывает.
    (function () {
        var btn = document.getElementById('adminMenuBtn');
        var menu = document.getElementById('adminMenu');
        if (!btn || !menu) return;
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var open = menu.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (!menu.contains(e.target)) {
                menu.classList.remove('open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    })();

    // Колокольчик опросов: клик открывает/закрывает, клик мимо — закрывает.
    (function () {
        var wrap = document.getElementById('pollBell');
        var btn = document.getElementById('pollBellBtn');
        if (!wrap || !btn) return;
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var open = wrap.classList.toggle('open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) {
                wrap.classList.remove('open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    })();
</script>
