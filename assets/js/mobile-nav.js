(function () {
    'use strict';

    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function () {
        var toggle = document.getElementById('mobileMenuToggle');
        var sidebar = document.getElementById('mobileSidebar');
        if (!toggle || !sidebar) {
            return;
        }

        if (sidebar.parentElement !== document.body) {
            document.body.appendChild(sidebar);
        }

        toggle.setAttribute('type', 'button');
        toggle.setAttribute('aria-controls', 'mobileSidebar');
        toggle.setAttribute('aria-expanded', 'false');
        sidebar.setAttribute('aria-hidden', 'true');

        var backdrop = document.querySelector('.sidebar-backdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'sidebar-backdrop';
            document.body.appendChild(backdrop);
        }

        function setOpen(open) {
            sidebar.classList.toggle('show', open);
            backdrop.classList.toggle('show', open);
            toggle.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            sidebar.setAttribute('aria-hidden', open ? 'false' : 'true');
            document.body.style.overflow = open ? 'hidden' : '';
            document.documentElement.classList.toggle('mobile-nav-open', open);
        }

        function isOpen() {
            return sidebar.classList.contains('show');
        }

        toggle.addEventListener('pointerdown', function () {
            toggle.classList.add('is-pressed');
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (evt) {
            toggle.addEventListener(evt, function () {
                toggle.classList.remove('is-pressed');
            });
        });

        toggle.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            setOpen(!isOpen());
        });

        backdrop.addEventListener('click', function () {
            setOpen(false);
        });

        sidebar.querySelectorAll('a.nav-item').forEach(function (item) {
            item.addEventListener('click', function () {
                setOpen(false);
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && isOpen()) {
                setOpen(false);
            }
        });
    });
})();
