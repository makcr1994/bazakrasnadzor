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
                    <a href="/admin.php" class="admin-btn">
                        <i class="fas fa-cog"></i> Админ-панель
                    </a>
                    <a href="/admin_auth.php" class="admin-btn">
                        <i class="fas fa-key"></i> Авторизация
                    </a>
                    <a href="/admin_settings.php" class="admin-btn">
                        <i class="fas fa-sliders-h"></i> Настройки
                    </a>
                <?php endif; ?>
            </div>
            
            <div class="header-actions">
            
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
</style>

<script src="/js/themes_change.js"> </script>
