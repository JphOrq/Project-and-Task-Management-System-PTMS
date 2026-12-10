(() => {
    const mode = document.querySelector('#theme-mode');
    const color = document.querySelector('#theme-color');
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');

    function readPreference(key, fallback) {
        try {
            return localStorage.getItem(key) ?? fallback;
        } catch {
            return fallback;
        }
    }

    function savePreference(key, value) {
        try {
            localStorage.setItem(key, value);
        } catch {
            // Appearance can still be changed for the current page.
        }
    }

    function applyAppearance() {
        document.documentElement.dataset.scheme = mode.value === 'system'
            ? (systemTheme.matches ? 'dark' : 'light')
            : mode.value;
        document.documentElement.dataset.color = color.value;
    }

    if (mode && color) {
        const savedMode = readPreference('ptms-mode', 'system');
        const savedColor = readPreference('ptms-color', 'indigo');
        mode.value = ['system', 'light', 'dark'].includes(savedMode) ? savedMode : 'system';
        color.value = ['indigo', 'teal', 'amber'].includes(savedColor) ? savedColor : 'indigo';
        mode.addEventListener('change', () => {
            savePreference('ptms-mode', mode.value);
            applyAppearance();
        });
        color.addEventListener('change', () => {
            savePreference('ptms-color', color.value);
            applyAppearance();
        });
        systemTheme.addEventListener('change', applyAppearance);
        applyAppearance();
    }

    const resetCode = document.querySelector('#reset-code');
    if (resetCode && window.location.hash) {
        const code = new URLSearchParams(window.location.hash.slice(1)).get('token');
        if (code && /^[a-f0-9]{64}$/.test(code)) {
            resetCode.value = code;
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
        }
    }

    const indicator = document.querySelector('#page-loading');
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement)) {
            return;
        }
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }
        if (form.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            return;
        }
        form.setAttribute('aria-busy', 'true');
        indicator.hidden = false;
    });

    window.addEventListener('pageshow', () => {
        indicator.hidden = true;
        document.querySelectorAll('form[aria-busy]').forEach((form) => form.removeAttribute('aria-busy'));
    });

    document.querySelectorAll('[data-dismiss]').forEach((button) => {
        button.addEventListener('click', () => button.closest('.notice')?.remove());
    });
})();
