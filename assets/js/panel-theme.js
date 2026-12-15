(function () {
    'use strict';

    var KEY = 'lm-edu-color-scheme';

    function currentTheme() {
        var attr = document.documentElement.getAttribute('data-theme');
        if (attr === 'light' || attr === 'dark') {
            return attr;
        }
        try {
            var stored = localStorage.getItem(KEY);
            if (stored === 'light' || stored === 'dark') {
                return stored;
            }
        } catch (e) {}
        return 'dark';
    }

    function applyTheme(theme) {
        var next = theme === 'light' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        document.documentElement.style.colorScheme = next;
        var meta = document.querySelector('meta[name="color-scheme"]');
        if (meta) {
            meta.content = next;
        }
        var tc = document.getElementById('lm-theme-color');
        if (tc) {
            tc.content = next === 'light' ? '#f5f5f7' : '#000000';
        }
        try {
            localStorage.setItem(KEY, next);
        } catch (e) {}
        syncControls(next);
    }

    function syncControls(theme) {
        var isLight = theme === 'light';
        document.querySelectorAll('[data-lm-theme-toggle]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', isLight ? 'true' : 'false');
            btn.setAttribute('aria-label', isLight ? 'رفتن به حالت تاریک' : 'رفتن به حالت روشن');
        });
    }

    function toggleTheme() {
        applyTheme(currentTheme() === 'light' ? 'dark' : 'light');
    }

    function bind() {
        document.querySelectorAll('[data-lm-theme-toggle]').forEach(function (btn) {
            if (btn.dataset.lmBound === '1') {
                return;
            }
            btn.dataset.lmBound = '1';
            btn.addEventListener('click', function (ev) {
                ev.preventDefault();
                toggleTheme();
            });
        });
        syncControls(currentTheme());
    }

    window.lmPanelTheme = {
        apply: applyTheme,
        current: currentTheme,
        toggle: toggleTheme
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }

    window.addEventListener('storage', function (ev) {
        if (ev.key === KEY && (ev.newValue === 'light' || ev.newValue === 'dark')) {
            applyTheme(ev.newValue);
        }
    });
})();
