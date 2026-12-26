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
        var dialog = document.querySelector('[data-confirm-dialog]');
        var backdrop = document.querySelector('[data-confirm-backdrop]');
        var messageEl = dialog ? dialog.querySelector('[data-confirm-message]') : null;
        var recordEl = dialog ? dialog.querySelector('[data-confirm-record]') : null;
        var accept = dialog ? dialog.querySelector('[data-confirm-accept]') : null;
        var cancel = dialog ? dialog.querySelector('[data-confirm-cancel]') : null;
        var pendingForm = null;
        var pendingSubmitter = null;

        function closeDialog(restoreFocus) {
            if (!dialog || dialog.hasAttribute('hidden')) {
                return;
            }
            dialog.setAttribute('hidden', '');
            if (backdrop) {
                backdrop.setAttribute('hidden', '');
            }
            document.body.classList.remove('modal-open');
            pendingForm = null;
            if (restoreFocus !== false && pendingSubmitter && pendingSubmitter.focus) {
                pendingSubmitter.focus();
            }
            pendingSubmitter = null;
        }

        function openDialog(form, message, submitter) {
            pendingForm = form;
            pendingSubmitter = submitter || null;
            if (messageEl) {
                messageEl.textContent = message;
            }
            if (recordEl) {
                recordEl.textContent = form.getAttribute('data-confirm-record') || '';
                recordEl.toggleAttribute('hidden', !form.getAttribute('data-confirm-record'));
            }
            dialog.removeAttribute('hidden');
            dialog.setAttribute('role', 'alertdialog');
            if (backdrop) {
                backdrop.removeAttribute('hidden');
            }
            document.body.classList.add('modal-open');
            if (cancel) {
                cancel.focus();
            } else {
                dialog.focus();
            }
        }

        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }
            if (form.hasAttribute('data-passkey-resume')) {
                form.removeAttribute('data-passkey-resume');
                return;
            }
            if (form.hasAttribute('data-confirm-bypass')) {
                form.removeAttribute('data-confirm-bypass');
                return;
            }
            var message = form.getAttribute('data-confirm');
            if (!message) {
                return;
            }
            if (!dialog) {
                return;
            }
            event.preventDefault();
            openDialog(form, message, event.submitter || document.activeElement);
        });

        if (accept) {
            accept.addEventListener('click', function () {
                var form = pendingForm;
                var submitter = pendingSubmitter;
                closeDialog(false);
                if (form) {
                    form.setAttribute('data-confirm-bypass', '1');
                    if (typeof form.requestSubmit === 'function') {
                        if (submitter && submitter.form === form) {
                            form.requestSubmit(submitter);
                        } else {
                            form.requestSubmit();
                        }
                    } else {
                        form.submit();
                    }
                }
            });
        }

        if (cancel) {
            cancel.addEventListener('click', function () {
                closeDialog();
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', function () {
                closeDialog();
            });
        }

        if (dialog) {
            dialog.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    closeDialog();
                    return;
                }
                trapTab(event, dialog);
            });
        }
    }

    function initButtonLoading() {
        var loadingForms = new WeakSet();

        document.addEventListener('submit', function (event) {
            if (event.defaultPrevented) {
                return;
            }
            var form = event.target;
            if (!(form instanceof HTMLFormElement)) {
                return;
            }
            if (loadingForms.has(form)) {
                event.preventDefault();
                return;
            }
            loadingForms.add(form);
            form.setAttribute('data-loading', 'true');
            form.setAttribute('aria-busy', 'true');
            var submitter = event.submitter || null;
            if (submitter && submitter.tagName === 'BUTTON') {
                submitter.setAttribute('data-loading', 'true');
                submitter.classList.add('is-loading');
                window.setTimeout(function () {
                    submitter.disabled = true;
                }, 0);
            }
        });
    }

    function initPasswordStrength() {
        var inputs = Array.prototype.slice.call(document.querySelectorAll('[data-password-strength-input]'));
        inputs.forEach(function (input) {
            var meter = document.querySelector('[data-password-strength][data-for="' + input.id + '"]');
            if (!meter) {
                return;
            }
            var bar = meter.querySelector('[data-password-strength-bar]');
            var text = meter.querySelector('[data-password-strength-text]');
            var lengthRule = meter.querySelector('[data-rule="length"]');

            function update() {
                var value = input.value || '';
                var lengthOk = value.length >= 15;
                var variety = 0;
                if (/[a-z]/.test(value)) { variety++; }
                if (/[A-Z]/.test(value)) { variety++; }
                if (/[0-9]/.test(value)) { variety++; }
                if (/[^A-Za-z0-9]/.test(value)) { variety++; }
                var score = 0;
                if (lengthOk) { score += 1; }
                if (value.length >= 20) { score += 1; }
                if (variety >= 3) { score += 1; }
                if (variety >= 4) { score += 1; }

                var label = 'Weak';
                var tone = 'weak';
                if (lengthOk) {
                    if (score <= 2) {
                        label = 'Fair';
                        tone = 'fair';
                    } else {
                        label = 'Strong';
                        tone = 'strong';
                    }
                }
                if (value === '') {
                    label = 'Weak';
                }
                if (text) {
                    text.textContent = lengthOk
                        ? label + ' — at least 15 characters met.'
                        : label + ' — At least 15 characters required.';
                }
                if (lengthRule) {
                    lengthRule.setAttribute('data-met', lengthOk ? 'true' : 'false');
                }
                if (bar) {
                    var width = Math.min(100, Math.round((score / 4) * 100));
                    bar.style.width = width + '%';
                }
                meter.setAttribute('data-strength', tone);
            }

            input.addEventListener('input', update);
            update();
        });
    }

    function initTableTools() {
        var toolbars = Array.prototype.slice.call(document.querySelectorAll('[data-table-tools]'));
        toolbars.forEach(function (toolbar) {
            var table = toolbar.parentElement ? toolbar.parentElement.querySelector('table[data-table-enhance]') : null;
            if (!table) {
                return;
            }
            var tbody = table.querySelector('tbody');
            if (!tbody) {
                return;
            }
            var headers = Array.prototype.slice.call(table.querySelectorAll('thead th'));
            var filter = toolbar.querySelector('[data-table-filter]');
            var density = toolbar.querySelector('[data-table-density]');
            var pageSize = toolbar.querySelector('[data-table-page-size]');
            var count = toolbar.querySelector('[data-table-count]');
            var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));

            function headerLabel(th) {
                var clone = th.cloneNode(true);
                clone.querySelectorAll('button, select, input').forEach(function (el) { el.remove(); });
                return (clone.textContent || '').trim();
            }

            headers.forEach(function (th, index) {
                var label = headerLabel(th);
                if (label !== '') {
                    rows.forEach(function (row) {
                        var cell = row.children[index];
                        if (cell && !cell.hasAttribute('data-label')) {
                            cell.setAttribute('data-label', label);
                        }
                    });
                }
                if (!th.querySelector('[data-sort-key]') && label !== '') {
                    var labelNode = document.createElement('button');
                    labelNode.type = 'button';
                    labelNode.className = 'sort-button';
                    labelNode.setAttribute('data-sort-key', 'col-' + index);
                    labelNode.textContent = label;
                    th.textContent = '';
                    th.appendChild(labelNode);
                }
            });

            var sortKey = null;
            var sortDirection = 1;

            function cellText(row, index) {
                var cell = row.children[index];
                return cell ? (cell.textContent || '').trim() : '';
            }

            function apply() {
                var term = filter ? filter.value.trim().toLowerCase() : '';
                var limit = pageSize ? parseInt(pageSize.value, 10) : 0;
                var matched = [];
                rows.forEach(function (row) {
                    var haystack = (row.textContent || '').toLowerCase();
                    var match = term === '' || haystack.indexOf(term) !== -1;
                    if (match) {
                        matched.push(row);
                    } else {
                        row.hidden = true;
                    }
                });

                var shown = 0;
                matched.forEach(function (row, index) {
                    var visible = limit === 0 || index < limit;
                    row.hidden = !visible;
                    if (visible) {
                        shown++;
                    }
                });

                if (count) {
                    count.textContent = 'Showing ' + shown + ' of ' + rows.length + ' rows';
                }
            }

            toolbar.addEventListener('click', function (event) {
                var button = event.target.closest('[data-sort-key]');
                if (!button) {
                    return;
                }
                var key = button.getAttribute('data-sort-key');
                var index = Array.prototype.indexOf.call(headers, button.closest('th'));
                if (index < 0) {
                    return;
                }
                sortDirection = sortKey === key ? -sortDirection : 1;
                sortKey = key;
                rows.sort(function (a, b) {
                    var av = cellText(a, index);
                    var bv = cellText(b, index);
                    var an = parseFloat(av.replace(/[^0-9.-]/g, ''));
                    var bn = parseFloat(bv.replace(/[^0-9.-]/g, ''));
                    var cmp;
                    if (!isNaN(an) && !isNaN(bn) && /^[^A-Za-z]*$/.test(av) && /^[^A-Za-z]*$/.test(bv)) {
                        cmp = an - bn;
                    } else {
                        cmp = av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' });
                    }
                    return cmp * sortDirection;
                });
                rows.forEach(function (row) {
                    tbody.appendChild(row);
                });
                headers.forEach(function (th) {
                    th.removeAttribute('aria-sort');
                });
                if (button.closest('th')) {
                    button.closest('th').setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');
                }
                apply();
            });

            if (filter) {
                filter.addEventListener('input', apply);
            }
            if (pageSize) {
                pageSize.addEventListener('change', apply);
            }
            if (density) {
                density.addEventListener('click', function () {
                    var compact = !table.classList.contains('table-compact');
                    table.classList.toggle('table-compact', compact);
                    density.setAttribute('aria-pressed', compact ? 'true' : 'false');
                });
            }

            apply();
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

    function initToasts() {
        var region = document.querySelector('[data-toast-region]');
        if (!region) {
            return;
        }
        window.BakasToast = function (message) {
            var toast = document.createElement('div');
            toast.className = 'toast toast--success';
            toast.setAttribute('role', 'status');
            toast.setAttribute('data-toast', '');
            toast.textContent = message;
            region.appendChild(toast);
        };
    }

    function initScrollableRegions() {
        document.querySelectorAll('.page-app .panel, .page-app .table-wrap, .page-app .gradebook-wrap').forEach(function (region) {
            if (region.scrollWidth > region.clientWidth + 1) {
                if (!region.hasAttribute('tabindex')) {
                    region.setAttribute('tabindex', '0');
                }
                if (!region.hasAttribute('role')) {
                    region.setAttribute('role', 'region');
                }
                if (!region.hasAttribute('aria-label')) {
                    region.setAttribute('aria-label', 'Scrollable content');
                }
            }
        });
    }

    function init() {
        initConfirmPrompts();
        initPasswordToggles();
        initButtonLoading();
        initPasswordStrength();
        initToasts();
        initTableTools();
        initSidebar();
        initCommandPalette();
        initScrollableRegions();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
