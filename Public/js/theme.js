(() => {
    const key = 'swiff-theme';
    const root = document.documentElement;
    const preferred = window.matchMedia('(prefers-color-scheme: dark)');
    let theme;
    try {
        theme = localStorage.getItem(key);
    } catch (error) {
        // Storage can be disabled. Switching still works on this page.
    }
    if (theme !== 'light' && theme !== 'dark') {
        theme = preferred.matches ? 'dark' : 'light';
    }
    root.dataset.bsTheme = theme;

    document.addEventListener('DOMContentLoaded', () => {
        const toggle = document.getElementById('theme-switch');
        toggle.checked = theme === 'dark';
        toggle.addEventListener('change', () => {
            root.dataset.bsTheme = toggle.checked ? 'dark' : 'light';
            try {
                localStorage.setItem(key, root.dataset.bsTheme);
            } catch (error) {
                // Keep the current selection in memory only.
            }
        });
        window.addEventListener('pageshow', () => {
            toggle.checked = root.dataset.bsTheme === 'dark';
        });
    });
})();
