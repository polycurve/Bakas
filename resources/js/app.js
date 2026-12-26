/*
 * BAKAS shared frontend behaviour (loaded through Vite).
 *
 * 1. Confirmation prompt for destructive forms marked with data-confirm.
 *    A form resumed by the passkey step-up flow (data-passkey-resume) skips
 *    the prompt because the user already confirmed the action.
 * 2. Password visibility toggle for [data-password-toggle] buttons.
 * 3. Shell sidebar: desktop collapse persisted in localStorage; mobile drawer
 *    with overlay, focus trap, Escape close and focus restoration.
 * 4. Command palette: Ctrl/Cmd+K toggle, Escape close, arrow navigation,
 *    Enter activation, type-to-filter and focus trap.
 */
(function () {
    'use strict';

    function initConfirmPrompts() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            var message = form instanceof HTMLFormElement ? form.getAttribute('data-confirm') : null;

            if (form instanceof HTMLFormElement && form.hasAttribute('data-passkey-resume')) {
                form.removeAttribute('data-passkey-resume');
                message = null;
            }

            if (message && !window.confirm(message)) {
                event.preventDefault();
            }
        });
    }

    function initPasswordToggles() {
        document.querySelectorAll('[data-password-toggle]').forEach(function (toggle) {
            var input = document.getElementById(toggle.getAttribute('aria-controls'));
            if (!input) {
                return;
            }
            toggle.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
                toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                toggle.textContent = show ? 'Hide' : 'Show';
                input.focus();
            });
        });
    }

    function focusableWithin(container) {
        return Array.prototype.filter.call(
            container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled])'),
            function (element) {
                return element.getClientRects().length > 0 && window.getComputedStyle(element).visibility !== 'hidden';
            }
        );
    }

    function trapTab(event, container) {
        if (event.key !== 'Tab') {
            return;
        }
        var focusable = focusableWithin(container);
        if (focusable.length === 0) {
            event.preventDefault();
            return;
        }
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        } else if (!container.contains(document.activeElement)) {
            event.preventDefault();
            first.focus();
        }
    }

    function initSidebar() {
        var body = document.body;
        var sidebar = document.querySelector('[data-sidebar]');
        var openButton = document.querySelector('[data-sidebar-open]');
        var overlay = document.querySelector('[data-sidebar-overlay]');
        var collapseButton = document.querySelector('[data-sidebar-collapse]');

        if (!sidebar || !openButton) {
            return;
        }

        function isDesktop() {
            return window.matchMedia('(min-width: 768px)').matches;
        }

        function openDrawer() {
            body.classList.add('nav-open');
            openButton.setAttribute('aria-expanded', 'true');
            window.requestAnimationFrame(function () {
                var focusable = focusableWithin(sidebar);
                if (focusable.length > 0) {
                    focusable[0].focus();
                }
            });
        }

        function closeDrawer(restoreFocus) {
            if (!body.classList.contains('nav-open')) {
                return;
            }
            body.classList.remove('nav-open');
            openButton.setAttribute('aria-expanded', 'false');
            if (restoreFocus !== false) {
                openButton.focus();
            }
        }

        openButton.addEventListener('click', function () {
            if (body.classList.contains('nav-open')) {
                closeDrawer();
            } else {
                openDrawer();
            }
        });

        if (overlay) {
            overlay.addEventListener('click', function () {
                closeDrawer();
            });
        }

        document.addEventListener('keydown', function (event) {
            if (!body.classList.contains('nav-open')) {
                return;
            }
            if (event.key === 'Escape') {
                event.preventDefault();
                closeDrawer();
                return;
            }
            trapTab(event, sidebar);
        });

        sidebar.querySelectorAll('a[href]').forEach(function (link) {
            link.addEventListener('click', function () {
                if (!isDesktop()) {
                    closeDrawer(false);
                }
            });
        });

        if (window.matchMedia) {
            var media = window.matchMedia('(min-width: 768px)');
            if (media.addEventListener) {
                media.addEventListener('change', function (event) {
                    if (event.matches) {
                        closeDrawer(false);
                    }
                });
            }
        }

        if (collapseButton) {
            var storageKey = 'bakas.sidebar.collapsed';
            function applyCollapsed(collapsed) {
                body.classList.toggle('sidebar-collapsed', collapsed);
                collapseButton.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                collapseButton.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
            }

            var stored = '0';
            try {
                stored = window.localStorage.getItem(storageKey) || '0';
            } catch (error) {
                stored = '0';
            }
            applyCollapsed(stored === '1');

            collapseButton.addEventListener('click', function () {
                var collapsed = !body.classList.contains('sidebar-collapsed');
                applyCollapsed(collapsed);
                try {
                    window.localStorage.setItem(storageKey, collapsed ? '1' : '0');
                } catch (error) {
                    // Storage unavailable (private mode); collapse still works for this page.
                }
            });
        }
    }

    function initCommandPalette() {
        var dialog = document.querySelector('[data-command-palette]');
        var backdrop = document.querySelector('[data-command-palette-backdrop]');
        var input = document.querySelector('[data-command-palette-input]');
        var closeButton = document.querySelector('[data-command-palette-close]');
        var emptyState = document.querySelector('[data-command-palette-empty]');
        var triggers = Array.prototype.slice.call(document.querySelectorAll('[data-command-palette-open]'));

        if (!dialog || !backdrop || !input || triggers.length === 0) {
            return;
        }

        var items = Array.prototype.slice.call(dialog.querySelectorAll('[data-command-item]'));
        var activeIndex = -1;
        var previousFocus = null;

        function isOpen() {
            return !dialog.hasAttribute('hidden');
        }

        function visibleItems() {
            return items.filter(function (item) {
                var wrapper = item.closest('li');
                return !wrapper || !wrapper.hasAttribute('hidden');
            });
        }

        function setActiveItem(index) {
            var visible = visibleItems();
            activeIndex = index;
            items.forEach(function (item) {
                item.classList.remove('is-active');
                item.removeAttribute('data-active');
            });
            if (visible.length === 0 || index < 0 || index >= visible.length) {
                activeIndex = -1;
                return;
            }
            visible[index].classList.add('is-active');
            visible[index].setAttribute('data-active', 'true');
            if (visible[index].scrollIntoView) {
                visible[index].scrollIntoView({ block: 'nearest' });
            }
        }

        function applyFilter() {
            var term = input.value.trim().toLowerCase();
            var shown = 0;
            items.forEach(function (item) {
                var wrapper = item.closest('li');
                var haystack = (item.getAttribute('data-command-keywords') || item.textContent || '').toLowerCase();
                var match = term === '' || haystack.indexOf(term) !== -1;
                if (wrapper) {
                    wrapper.toggleAttribute('hidden', !match);
                }
                if (match) {
                    shown++;
                }
            });
            if (emptyState) {
                emptyState.toggleAttribute('hidden', shown !== 0);
            }
            setActiveItem(-1);
        }

        function openPalette(trigger) {
            previousFocus = trigger || document.activeElement;
            backdrop.removeAttribute('hidden');
            dialog.removeAttribute('hidden');
            document.body.classList.add('palette-open');
            triggers.forEach(function (button) {
                button.setAttribute('aria-expanded', 'true');
            });
            input.value = '';
            applyFilter();
            input.focus();
        }

        function closePalette(restoreFocus) {
            if (!isOpen()) {
                return;
            }
            dialog.setAttribute('hidden', '');
            backdrop.setAttribute('hidden', '');
            document.body.classList.remove('palette-open');
            triggers.forEach(function (button) {
                button.setAttribute('aria-expanded', 'false');
            });
            if (restoreFocus !== false) {
                if (previousFocus && previousFocus !== document.body && previousFocus.focus) {
                    previousFocus.focus();
                } else if (triggers.length > 0) {
                    triggers[0].focus();
                }
            }
        }

        function togglePalette() {
            if (isOpen()) {
                closePalette();
            } else {
                openPalette(document.activeElement);
            }
        }

        triggers.forEach(function (trigger) {
            trigger.addEventListener('click', function () {
                if (isOpen()) {
                    closePalette();
                } else {
                    openPalette(trigger);
                }
            });
        });

        if (closeButton) {
            closeButton.addEventListener('click', function () {
                closePalette();
            });
        }

        backdrop.addEventListener('click', function () {
            closePalette();
        });

        input.addEventListener('input', applyFilter);

        input.addEventListener('keydown', function (event) {
            var visible = visibleItems();
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (visible.length > 0) {
                    setActiveItem(activeIndex < visible.length - 1 ? activeIndex + 1 : 0);
                }
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (visible.length > 0) {
                    setActiveItem(activeIndex > 0 ? activeIndex - 1 : visible.length - 1);
                }
            } else if (event.key === 'Enter') {
                var target = activeIndex >= 0 ? visible[activeIndex] : (visible.length === 1 ? visible[0] : null);
                if (target) {
                    event.preventDefault();
                    target.click();
                }
            }
        });

        items.forEach(function (item) {
            item.addEventListener('click', function () {
                closePalette(false);
            });
        });

        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                closePalette();
                return;
            }
            trapTab(event, dialog);
        });

        document.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && (event.key === 'k' || event.key === 'K')) {
                event.preventDefault();
                togglePalette();
                return;
            }
            if (event.key === 'Escape' && isOpen()) {
                event.preventDefault();
                closePalette();
            }
        });
    }

    function init() {
        initConfirmPrompts();
        initPasswordToggles();
        initSidebar();
        initCommandPalette();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
