
document.addEventListener('DOMContentLoaded', () => {

    const themeToggle = document.getElementById('theme-toggle');
    const themeIcon = document.getElementById('theme-toggle-icon');
    const themeText = document.getElementById('theme-toggle-text');

    function applyTheme(theme) {

        document.body.dataset.theme = theme;

        if (theme === 'dark') {

            if (themeIcon) themeIcon.textContent = '☀️';
            if (themeText) themeText.textContent = 'Light mode';

        } else {

            if (themeIcon) themeIcon.textContent = '🌙';
            if (themeText) themeText.textContent = 'Dark mode';

        }
    }

    const savedTheme = localStorage.getItem('verlofuren-theme') || 'light';

    applyTheme(savedTheme);

    if (themeToggle) {

        themeToggle.addEventListener('click', () => {

            const newTheme =
                document.body.dataset.theme === 'dark' ? 'light' : 'dark';

            localStorage.setItem('verlofuren-theme', newTheme);

            applyTheme(newTheme);

        });
    }

});
