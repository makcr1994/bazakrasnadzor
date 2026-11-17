(function() {
    const html = document.documentElement;
    const themeToggle = document.getElementById('themeToggle'); // Это чекбокс!
    const storageKey = 'site-theme';

    // 1. Определяем системную тему
    function getSystemTheme() {
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    // 2. Получаем сохранённую тему
    function getStoredTheme() {
        return localStorage.getItem(storageKey);
    }

    // 3. Определяем начальную тему
    function getInitialTheme() {
        const stored = getStoredTheme();
        if (stored) {
            return stored;
        }
        return getSystemTheme();
    }

    // 4. Устанавливаем тему
    function setTheme(theme) {
        html.setAttribute('data-theme', theme);
        localStorage.setItem(storageKey, theme);
        
        // ✅ Синхронизируем чекбокс с темой
        if (themeToggle) {
            themeToggle.checked = (theme === 'dark');
        }
    }

    // 5. Инициализация
    function init() {
        const initialTheme = getInitialTheme();
        setTheme(initialTheme);

        if (themeToggle) {
            // ✅ Слушаем событие change (для чекбокса)
            themeToggle.addEventListener('change', function() {
                const next = this.checked ? 'dark' : 'light';
                setTheme(next);
            });
        }

        // Следим за системной темой (только если нет сохранённой)
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
            if (!getStoredTheme()) {
                setTheme(e.matches ? 'dark' : 'light');
            }
        });
    }

    // Запускаем
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();