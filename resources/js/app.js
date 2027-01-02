/*
 * BAKAS shared frontend behaviour (loaded through Vite).
 *
 * 1. Confirmation prompt for destructive forms marked with data-confirm.
 *    A form resumed by the passkey step-up flow (data-passkey-resume) skips
 *    the prompt because the user already confirmed the action.
 * 2. Password visibility toggle for in-field [data-password-toggle] eye buttons.
 * 3. Shell sidebar: desktop collapse persisted in localStorage; mobile drawer
 *    with overlay, focus trap, Escape close and focus restoration.
 * 4. Command palette: Ctrl/Cmd+K toggle, Escape close, arrow navigation,
 *    Enter activation, type-to-filter and focus trap.
 * 5. Loading & assurance system (Design Polish V-1): top progress bar on
 *    navigation/form submit, present-tense button loading labels with spinner
 *    and double-submit guard, page-transition overlay after ~600 ms, skeleton
 *    placeholders for stat cards/tables/notification lists, and toast icons.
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

    var OVERLAY_DELAY_MS = 600;
    var SKELETON_DELAY_MS = 250;
    var DOWNLOAD_RESET_MS = 6000;

    function initLoadingAssurance() {
        var progress = document.querySelector('[data-top-progress]');
        var overlay = document.querySelector('[data-page-loading-overlay]');
        var overlayMessage = document.querySelector('[data-page-loading-message]');
        var loadingForms = new WeakSet();
        var buttonOriginals = new WeakMap();
        var active = false;
        var timersArmed = false;
        var skeletonTimer = null;
        var overlayTimer = null;
        var skeletonsVisible = false;
        var skeletonRegistry = [];

        function defaultMessage() {
            return 'Getting the info now, please wait…';
        }

        function startProgress(message, timed) {
            if (overlayMessage && message) {
                overlayMessage.textContent = message;
            }
            if (progress) {
                progress.hidden = false;
                progress.classList.add('is-active');
                progress.setAttribute('aria-hidden', 'false');
            }
            active = true;
            if (timed !== false && !timersArmed) {
                timersArmed = true;
                window.clearTimeout(skeletonTimer);
                window.clearTimeout(overlayTimer);
                skeletonTimer = window.setTimeout(function () {
                    if (active) {
                        showSkeletons();
                    }
                }, SKELETON_DELAY_MS);
                overlayTimer = window.setTimeout(function () {
                    if (active && overlay) {
                        overlay.hidden = false;
                    }
                }, OVERLAY_DELAY_MS);
            }
        }

        function stopProgress() {
            active = false;
            timersArmed = false;
            window.clearTimeout(skeletonTimer);
            window.clearTimeout(overlayTimer);
            if (progress) {
                progress.hidden = true;
                progress.classList.remove('is-active');
                progress.setAttribute('aria-hidden', 'true');
            }
            if (overlay) {
                overlay.hidden = true;
            }
            hideSkeletons();
        }

        function showSkeletons() {
            if (skeletonsVisible) {
                return;
            }
            skeletonsVisible = true;
            var main = document.querySelector('main') || document.body;

            Array.prototype.forEach.call(main.querySelectorAll('.stat-grid'), function (grid) {
                if (grid.closest('[data-loading-skeleton]') || grid.offsetParent === null) {
                    return;
                }
                var holder = document.createElement('div');
                holder.className = 'skeleton-stack skeleton-stack--stats';
                holder.setAttribute('data-loading-skeleton', '');
                holder.setAttribute('aria-hidden', 'true');
                var cardCount = Math.max(1, Math.min(grid.children.length || 4, 6));
                for (var i = 0; i < cardCount; i++) {
                    var card = document.createElement('div');
                    card.className = 'skeleton skeleton-card';
                    holder.appendChild(card);
                }
                grid.parentNode.insertBefore(holder, grid.nextSibling);
                grid.hidden = true;
                skeletonRegistry.push({ original: grid, placeholder: holder });
            });

            Array.prototype.forEach.call(main.querySelectorAll('table'), function (table) {
                if (table.closest('[data-loading-skeleton]') || table.offsetParent === null) {
                    return;
                }
                var columns = table.querySelectorAll('thead th').length || 4;
                var rowCount = Math.min(Math.max(3, table.querySelectorAll('tbody tr').length), 6);
                var holder = document.createElement('div');
                holder.className = 'skeleton-stack skeleton-stack--table';
                holder.setAttribute('data-loading-skeleton', '');
                holder.setAttribute('aria-hidden', 'true');
                var head = document.createElement('div');
                head.className = 'skeleton skeleton-row skeleton-row--head';
                holder.appendChild(head);
                for (var r = 0; r < rowCount; r++) {
                    var row = document.createElement('div');
                    row.className = 'skeleton-row';
                    for (var c = 0; c < columns; c++) {
                        var cell = document.createElement('span');
                        cell.className = 'skeleton skeleton-cell';
                        row.appendChild(cell);
                    }
                    holder.appendChild(row);
                }
                table.parentNode.insertBefore(holder, table.nextSibling);
                table.hidden = true;
                skeletonRegistry.push({ original: table, placeholder: holder });
            });

            Array.prototype.forEach.call(main.querySelectorAll('.notifications-list'), function (list) {
                if (list.closest('[data-loading-skeleton]') || list.offsetParent === null) {
                    return;
                }
                var holder = document.createElement('div');
                holder.className = 'skeleton-stack skeleton-stack--notifications';
                holder.setAttribute('data-loading-skeleton', '');
                holder.setAttribute('aria-hidden', 'true');
                for (var n = 0; n < 4; n++) {
                    var item = document.createElement('div');
                    item.className = 'skeleton-notification';
                    var avatar = document.createElement('span');
                    avatar.className = 'skeleton skeleton-avatar';
                    var lines = document.createElement('div');
                    lines.className = 'skeleton-lines';
                    var lineOne = document.createElement('span');
                    lineOne.className = 'skeleton skeleton-line';
                    var lineTwo = document.createElement('span');
                    lineTwo.className = 'skeleton skeleton-line skeleton-line--short';
                    lines.appendChild(lineOne);
                    lines.appendChild(lineTwo);
                    item.appendChild(avatar);
                    item.appendChild(lines);
                    holder.appendChild(item);
                }
                list.parentNode.insertBefore(holder, list.nextSibling);
                list.hidden = true;
                skeletonRegistry.push({ original: list, placeholder: holder });
            });
        }

        function hideSkeletons() {
            skeletonsVisible = false;
            skeletonRegistry.forEach(function (entry) {
                entry.original.hidden = false;
                if (entry.placeholder.parentNode) {
                    entry.placeholder.parentNode.removeChild(entry.placeholder);
                }
            });
            skeletonRegistry = [];
        }

        function applyButtonLoading(button, label) {
            if (!button || button.tagName !== 'BUTTON' || button.getAttribute('data-loading') === 'true') {
                return;
            }
            buttonOriginals.set(button, button.innerHTML);
            button.setAttribute('data-loading', 'true');
            button.setAttribute('aria-busy', 'true');
            button.classList.add('is-loading');
            button.textContent = '';
            var spinner = document.createElement('span');
            spinner.className = 'btn-spinner';
            spinner.setAttribute('aria-hidden', 'true');
            var text = document.createElement('span');
            text.className = 'btn-loading-label';
            text.textContent = label;
            button.appendChild(spinner);
            button.appendChild(text);
            window.setTimeout(function () {
                button.disabled = true;
            }, 0);
        }

        function resetButton(button) {
            if (!button || button.getAttribute('data-loading') !== 'true') {
                return;
            }
            if (buttonOriginals.has(button)) {
                button.innerHTML = buttonOriginals.get(button);
            }
            button.disabled = false;
            button.classList.remove('is-loading');
            button.removeAttribute('data-loading');
            button.removeAttribute('aria-busy');
        }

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
            var submitter = event.submitter || form.querySelector('button[type="submit"]');
            var label = (submitter && submitter.getAttribute('data-loading-label'))
                || form.getAttribute('data-loading-label')
                || 'Working…';
            var message = (submitter && submitter.getAttribute('data-loading-message'))
                || form.getAttribute('data-loading-message')
                || defaultMessage();
            if (submitter && submitter.tagName === 'BUTTON') {
                applyButtonLoading(submitter, label);
            }
            if (form.hasAttribute('data-loading-download') || form.getAttribute('target') === '_blank') {
                // A download response never replaces this page: show progress and the
                // button label without the blocking overlay, then return to idle.
                startProgress(message, false);
                window.clearTimeout(skeletonTimer);
                window.clearTimeout(overlayTimer);
                timersArmed = false;
                window.setTimeout(function () {
                    resetButton(submitter);
                    form.removeAttribute('data-loading');
                    form.removeAttribute('aria-busy');
                    loadingForms.delete(form);
                    stopProgress();
                }, DOWNLOAD_RESET_MS);
                return;
            }
            startProgress(message, true);
        });

        document.addEventListener('click', function (event) {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;
            if (!link) {
                return;
            }
            if (link.hasAttribute('data-no-loading') || link.hasAttribute('download')) {
                return;
            }
            var target = link.getAttribute('target');
            if (target && target !== '_self') {
                return;
            }
            var href = link.getAttribute('href') || '';
            if (href === '' || href.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(href)) {
                return;
            }
            if (link.host !== window.location.host) {
                return;
            }
            var message = link.getAttribute('data-loading-message') || defaultMessage();
            startProgress(message, true);
        });

        window.addEventListener('pageshow', function () {
            stopProgress();
        });

        window.BakasLoading = {
            start: function (message) {
                startProgress(message || defaultMessage(), true);
            },
            stop: stopProgress,
        };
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
            var summary = meter.querySelector('[data-password-strength-summary]');
            var tipNodes = Array.prototype.slice.call(meter.querySelectorAll('[data-password-tip]'));

            function update() {
                var value = input.value || '';
                var lengthOk = value.length >= 15;
                var variety = 0;
                if (/[a-z]/.test(value)) { variety++; }
                if (/[A-Z]/.test(value)) { variety++; }
                if (/[0-9]/.test(value)) { variety++; }
                if (/[^A-Za-z0-9]/.test(value)) { variety++; }

                var tips = {
                    length: lengthOk,
                    uppercase: /[A-Z]/.test(value),
                    lowercase: /[a-z]/.test(value),
                    number: /[0-9]/.test(value),
                    symbol: /[^A-Za-z0-9]/.test(value),
                };
                var metCount = 0;
                tipNodes.forEach(function (node) {
                    var key = node.getAttribute('data-password-tip');
                    var met = tips[key] === true;
                    node.setAttribute('data-met', met ? 'true' : 'false');
                    if (met) {
                        metCount++;
                    }
                });
                if (summary) {
                    summary.textContent = metCount + ' of 5 password tips met';
                }

                var score = 0;
                if (lengthOk) { score += 1; }
                if (value.length >= 20) { score += 1; }
                if (variety >= 3) { score += 1; }
                if (variety >= 4) { score += 1; }

                var missing = [];
                if (!tips.uppercase) { missing.push('an uppercase letter'); }
                if (!tips.lowercase) { missing.push('a lowercase letter'); }
                if (!tips.number) { missing.push('a number'); }
                if (!tips.symbol) { missing.push('a symbol'); }

                var label = 'Weak';
                var tone = 'weak';
                var width = 0;
                var detail = 'At least 15 characters required.';

                if (value !== '' && !lengthOk) {
                    var remaining = 15 - value.length;
                    width = Math.min(25, Math.round((value.length / 15) * 25));
                    detail = remaining + ' more character' + (remaining === 1 ? '' : 's') + ' required (minimum 15).';
                } else if (lengthOk) {
                    if (score <= 2) {
                        label = 'Fair';
                        tone = 'fair';
                        width = score === 1 ? 35 : 55;
                        detail = missing.length > 0
                            ? 'Meets the 15-character minimum; add ' + missing.join(', ') + ' to strengthen it.'
                            : 'Meets the 15-character minimum; reach 20+ characters for Strong.';
                    } else {
                        label = 'Strong';
                        tone = 'strong';
                        width = score === 3 ? 80 : 100;
                        detail = score === 4
                            ? '20+ characters with all 4 character types.'
                            : 'Meets the 15-character minimum with ' + variety + ' of 4 character types; reach 20+ characters and all 4 types for 100%.';
                    }
                }
                if (text) {
                    text.textContent = label + ': ' + detail;
                }
                if (bar) {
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
                    var labelText = document.createElement('span');
                    labelText.className = 'sort-label';
                    labelText.textContent = label;
                    var arrow = document.createElement('span');
                    arrow.className = 'sort-arrow';
                    arrow.setAttribute('aria-hidden', 'true');
                    arrow.innerHTML = '<svg class="icon icon-16" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m21 16-4 4-4-4" /><path d="M17 20V4" /><path d="m3 8 4-4 4 4" /><path d="M7 4v16" /></svg>';
                    labelNode.appendChild(labelText);
                    labelNode.appendChild(arrow);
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
        window.BakasToast = function (message, options) {
            var type = options && options.type === 'error' ? 'error' : 'success';
            var className = type === 'error' ? 'toast--error' : 'toast--success';
            var toast = null;
            var templatesHost = document.querySelector('[data-toast-templates]');
            var source = templatesHost && templatesHost.content
                ? templatesHost.content.querySelector('[data-toast-type="' + type + '"]')
                : null;
            if (source) {
                toast = source.cloneNode(true);
                var text = toast.querySelector('[data-toast-text]');
                if (text) {
                    text.textContent = message;
                } else {
                    toast.appendChild(document.createTextNode(message));
                }
            } else {
                toast = document.createElement('div');
                toast.className = 'toast ' + className;
                toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
                toast.setAttribute('data-toast', '');
                toast.textContent = message;
            }
            region.appendChild(toast);
            return toast;
        };
    }

    function initScrollableRegions() {
        function regionLabel(region) {
            var labelledBy = region.getAttribute('aria-labelledby');

            if (labelledBy) {
                var labelEl = document.getElementById(labelledBy);

                return labelEl ? labelEl.textContent.trim().replace(/\s+/g, ' ') : '';
            }

            return (region.getAttribute('aria-label') || '').trim();
        }

        function deriveLabel(region) {
            var heading = region.querySelector('h1, h2, h3, h4');

            if (heading) {
                return heading.textContent.trim().replace(/\s+/g, ' ');
            }

            var section = region.closest('section');

            if (section && section.getAttribute('aria-labelledby')) {
                var sectionLabelEl = document.getElementById(section.getAttribute('aria-labelledby'));

                if (sectionLabelEl) {
                    return sectionLabelEl.textContent.trim().replace(/\s+/g, ' ');
                }
            }

            var headings = document.querySelectorAll('h1, h2, h3, h4');

            for (var i = headings.length - 1; i >= 0; i--) {
                if (headings[i].compareDocumentPosition(region) & Node.DOCUMENT_POSITION_FOLLOWING) {
                    return headings[i].textContent.trim().replace(/\s+/g, ' ');
                }
            }

            return 'Scrollable content';
        }

        function updateScrollState(region, hint) {
            var overflowing = region.scrollWidth > region.clientWidth + 1;
            var canLeft = overflowing && region.scrollLeft > 1;
            var canRight = overflowing && region.scrollLeft < region.scrollWidth - region.clientWidth - 1;
            region.setAttribute('data-scroll-left', canLeft ? 'true' : 'false');
            region.setAttribute('data-scroll-right', canRight ? 'true' : 'false');
            if (hint) {
                hint.hidden = !overflowing;
            }
        }

        function ensureScrollHint(region) {
            if (!region.classList.contains('table-wrap') && !region.classList.contains('gradebook-wrap')) {
                return null;
            }
            var prev = region.previousElementSibling;
            if (prev && prev.hasAttribute('data-scroll-hint')) {
                return prev;
            }
            var hint = document.createElement('p');
            hint.className = 'scroll-hint note';
            hint.setAttribute('data-scroll-hint', '');
            hint.hidden = true;
            hint.textContent = 'Scroll horizontally to see more columns.';
            region.parentNode.insertBefore(hint, region);
            return hint;
        }

        function markScrollableRegions() {
            var usedLabels = {};

            // <section aria-labelledby> elements are implicit region landmarks,
            // so their names must be taken into account before labelling any
            // scrollable descendant region.
            document.querySelectorAll('section[aria-labelledby]').forEach(function (section) {
                var labelEl = document.getElementById(section.getAttribute('aria-labelledby'));
                var sectionLabel = labelEl ? labelEl.textContent.trim().replace(/\s+/g, ' ') : '';

                if (sectionLabel) {
                    usedLabels[sectionLabel] = true;
                }
            });

            document.querySelectorAll('.page-app .panel, .page-app .table-wrap, .page-app .gradebook-wrap').forEach(function (region) {
                var hint = ensureScrollHint(region);
                updateScrollState(region, hint);
                if (region.dataset.scrollBound !== '1') {
                    region.dataset.scrollBound = '1';
                    region.addEventListener('scroll', function () {
                        updateScrollState(region, hint);
                    }, { passive: true });
                }

                if (region.scrollWidth > region.clientWidth + 1) {
                    if (!region.hasAttribute('tabindex')) {
                        region.setAttribute('tabindex', '0');
                    }
                    if (!region.hasAttribute('role')) {
                        region.setAttribute('role', 'region');
                    }

                    var needsLabel = !region.hasAttribute('aria-label') && !region.hasAttribute('aria-labelledby');

                    if (needsLabel) {
                        var label = deriveLabel(region) || 'Scrollable content';
                        var ancestorSection = region.closest('section[aria-labelledby]');

                        if (ancestorSection && ancestorSection !== region) {
                            var ancestorLabelEl = document.getElementById(ancestorSection.getAttribute('aria-labelledby'));
                            var ancestorLabel = ancestorLabelEl ? ancestorLabelEl.textContent.trim().replace(/\s+/g, ' ') : '';

                            if (label === ancestorLabel) {
                                label += region.querySelector('table') ? ' table' : ' content';
                            }
                        }

                        var baseLabel = label;
                        var suffix = 2;

                        while (usedLabels[label]) {
                            label = baseLabel + ' ' + suffix;
                            suffix++;
                        }

                        region.setAttribute('aria-label', label);
                    }

                    var existingLabel = regionLabel(region);

                    if (existingLabel) {
                        usedLabels[existingLabel] = true;
                    }
                }
            });
        }

        markScrollableRegions();
        window.addEventListener('resize', markScrollableRegions);
    }

    function initModals() {
        var modalReturnFocus = new WeakMap();

        function restoreModalFocus(dialog) {
            var returnTarget = modalReturnFocus.get(dialog);
            modalReturnFocus.delete(dialog);
            if (returnTarget && document.contains(returnTarget) && typeof returnTarget.focus === 'function') {
                returnTarget.focus();
            }
        }

        document.querySelectorAll('dialog[data-app-modal]').forEach(function (dialog) {
            dialog.addEventListener('close', function () {
                restoreModalFocus(dialog);
            });
        });

        document.addEventListener('click', function (event) {
            var opener = event.target && event.target.closest ? event.target.closest('[data-modal-open]') : null;
            if (opener) {
                event.preventDefault();
                var dialog = document.getElementById(opener.getAttribute('data-modal-open'));
                var menu = opener.closest('details[data-row-menu]');
                // Closing the row menu hides the button inside it, so restore
                // focus to the menu's visible <summary> trigger on close/Esc.
                var returnTarget = menu ? menu.querySelector('summary') : opener;
                if (menu) {
                    menu.open = false;
                }
                if (dialog) {
                    if (returnTarget) {
                        modalReturnFocus.set(dialog, returnTarget);
                    }
                    if (typeof dialog.showModal === 'function') {
                        if (!dialog.open) {
                            dialog.showModal();
                        }
                    } else {
                        dialog.setAttribute('open', '');
                    }
                }
                return;
            }
            var closer = event.target && event.target.closest ? event.target.closest('[data-modal-close]') : null;
            if (closer) {
                var host = closer.closest('dialog');
                if (host) {
                    if (typeof host.close === 'function') {
                        host.close();
                    } else {
                        host.removeAttribute('open');
                        restoreModalFocus(host);
                    }
                }
                return;
            }
            if (event.target && event.target.matches && event.target.matches('[data-app-modal]')) {
                if (typeof event.target.close === 'function') {
                    event.target.close();
                } else {
                    event.target.removeAttribute('open');
                    restoreModalFocus(event.target);
                }
            }
            document.querySelectorAll('details[data-row-menu][open]').forEach(function (openMenu) {
                if (!openMenu.contains(event.target)) {
                    openMenu.open = false;
                }
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape' || event.defaultPrevented) {
                return;
            }
            if (document.querySelector('dialog[open]') || document.querySelector('[data-confirm-dialog]:not([hidden])')) {
                return;
            }
            var openMenus = document.querySelectorAll('details[data-row-menu][open]');
            if (openMenus.length === 0) {
                return;
            }
            var active = document.activeElement;
            var focusTarget = null;
            openMenus.forEach(function (openMenu) {
                if (active && openMenu.contains(active)) {
                    focusTarget = openMenu.querySelector('summary');
                }
                openMenu.open = false;
            });
            event.preventDefault();
            if (focusTarget && typeof focusTarget.focus === 'function') {
                focusTarget.focus();
            }
        });

        document.querySelectorAll('dialog[data-passkey-auto-open]').forEach(function (dialog) {
            if (typeof dialog.showModal === 'function') {
                if (!dialog.open) {
                    dialog.showModal();
                }
            } else {
                dialog.setAttribute('open', '');
            }
        });
    }

    function initRowMenus() {
        var menus = document.querySelectorAll('details[data-row-menu]');
        if (menus.length === 0) {
            return;
        }

        function setCellMenuOpen(menu, isOpen) {
            var cell = menu.closest('td.actions-cell');
            if (cell) {
                cell.classList.toggle('is-menu-open', isOpen);
            }
        }

        function resetMenuList(menu, list) {
            if (menu) {
                setCellMenuOpen(menu, false);
            }
            if (!list) {
                return;
            }
            list.removeAttribute('data-row-menu-floating');
            list.classList.remove('is-flipped');
            list.style.top = '';
            list.style.bottom = '';
            list.style.right = '';
            list.style.left = '';
            list.style.maxHeight = '';
        }

        function positionMenu(menu) {
            var summary = menu.querySelector('summary');
            var list = menu.querySelector('.row-menu-list');
            if (!summary || !list) {
                return;
            }

            setCellMenuOpen(menu, true);
            list.setAttribute('data-row-menu-floating', 'true');
            list.classList.remove('is-flipped');
            list.style.top = '0px';
            list.style.bottom = 'auto';
            list.style.left = 'auto';
            list.style.maxHeight = '';

            var triggerRect = summary.getBoundingClientRect();
            var rightOffset = Math.max(8, window.innerWidth - triggerRect.right);
            list.style.right = rightOffset + 'px';

            var naturalHeight = list.scrollHeight || list.getBoundingClientRect().height || 160;
            var spaceBelow = window.innerHeight - triggerRect.bottom - 12;
            var spaceAbove = triggerRect.top - 12;
            var shouldFlip = spaceBelow < naturalHeight && spaceAbove > spaceBelow;

            if (shouldFlip) {
                var availAbove = Math.max(80, spaceAbove);
                var usedHeight = Math.min(naturalHeight, availAbove);
                list.classList.add('is-flipped');
                list.style.maxHeight = availAbove + 'px';
                list.style.top = Math.max(8, triggerRect.top - usedHeight - 4) + 'px';
            } else {
                var availBelow = Math.max(80, spaceBelow);
                list.style.maxHeight = availBelow + 'px';
                list.style.top = Math.min(window.innerHeight - 88, triggerRect.bottom + 4) + 'px';
            }
        }

        function closeAllMenus(except) {
            document.querySelectorAll('details[data-row-menu][open]').forEach(function (openMenu) {
                if (openMenu !== except) {
                    openMenu.open = false;
                    resetMenuList(openMenu, openMenu.querySelector('.row-menu-list'));
                }
            });
        }

        menus.forEach(function (menu) {
            menu.addEventListener('toggle', function () {
                var list = menu.querySelector('.row-menu-list');
                if (menu.open) {
                    closeAllMenus(menu);
                    positionMenu(menu);
                } else {
                    resetMenuList(menu, list);
                }
            });
        });

        window.addEventListener('resize', function () {
            document.querySelectorAll('details[data-row-menu][open]').forEach(positionMenu);
        });

        window.addEventListener('scroll', function (event) {
            var openMenus = document.querySelectorAll('details[data-row-menu][open]');
            if (openMenus.length === 0) {
                return;
            }
            var target = event.target;
            if (target && target.closest && target.closest('.row-menu-list')) {
                return;
            }
            closeAllMenus(null);
        }, true);
    }

    function initCopyButtons() {
        var buttons = document.querySelectorAll('[data-copy-text]');
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                var targetId = button.getAttribute('data-copy-target');
                var targetEl = targetId ? document.getElementById(targetId) : null;
                var value = targetEl
                    ? (targetEl.textContent || '').trim()
                    : (button.getAttribute('data-copy-value') || '');
                var host = button.parentElement;
                var feedback = host ? host.querySelector('[data-copy-feedback]') : null;

                function announce(message) {
                    if (!feedback) {
                        return;
                    }
                    feedback.textContent = message;
                    feedback.hidden = message === '';
                }

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(value).then(function () {
                        announce('Copied.');
                    }, function () {
                        announce('Copy failed. Select and copy manually.');
                    });
                } else {
                    announce('Copy failed. Select and copy manually.');
                }
            });
        });
    }

    function initRecoveryCodes() {
        var containers = document.querySelectorAll('[data-recovery-codes]');
        var ackForm = document.querySelector('[data-recovery-ack-form]');
        var ackWarning = ackForm ? ackForm.querySelector('[data-recovery-ack-warning]') : null;
        var ackCancel = ackForm ? ackForm.querySelector('[data-recovery-ack-cancel]') : null;
        var ackOverride = ackForm ? ackForm.querySelector('[data-recovery-ack-override]') : null;

        containers.forEach(function (container) {
            var list = container.querySelector('[data-recovery-codes-list]');
            var copy = container.querySelector('[data-copy-codes]');
            var download = container.querySelector('[data-download-codes]');
            var print = container.querySelector('[data-print-codes]');
            var status = container.querySelector('[data-copy-status]');

            function codes() {
                if (!list) {
                    return [];
                }
                return Array.prototype.map.call(list.querySelectorAll('li code'), function (node) {
                    return node.textContent.trim();
                });
            }

            function announce(message) {
                if (!status) {
                    return;
                }
                status.textContent = message;
                status.hidden = message === '';
            }

            function markSaved() {
                container.dataset.codesSaved = 'true';
                if (ackWarning) {
                    ackWarning.hidden = true;
                }
            }

            if (copy) {
                copy.addEventListener('click', function () {
                    var values = codes();
                    var text = values.join('\n');
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).then(function () {
                            markSaved();
                            announce('Copied ' + values.length + ' codes.');
                        }, function () {
                            announce('Copy failed. Select and copy the codes manually.');
                        });
                    } else {
                        announce('Copy failed. Select and copy the codes manually.');
                    }
                });
            }

            if (download) {
                download.addEventListener('click', function () {
                    var filename = download.getAttribute('data-filename') || 'bakas-recovery-codes.txt';
                    var blob = new Blob([codes().join('\r\n') + '\r\n'], { type: 'text/plain;charset=utf-8' });
                    var url = URL.createObjectURL(blob);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = filename;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    window.setTimeout(function () {
                        URL.revokeObjectURL(url);
                    }, 1000);
                    markSaved();
                    announce('Downloaded ' + filename + '.');
                });
            }

            if (print) {
                print.addEventListener('click', function () {
                    markSaved();
                    window.print();
                });
            }
        });

        if (ackForm && ackWarning && containers.length > 0) {
            var primaryContainer = containers[0];

            ackForm.addEventListener('submit', function (event) {
                if (primaryContainer.dataset.codesSaved === 'true' || ackForm.dataset.recoveryAckConfirmed === 'true') {
                    return;
                }
                event.preventDefault();
                ackWarning.hidden = false;
                if (ackCancel && ackCancel.focus) {
                    ackCancel.focus();
                }
            }, true);

            if (ackCancel) {
                ackCancel.addEventListener('click', function () {
                    ackWarning.hidden = true;
                    var copyButton = primaryContainer.querySelector('[data-copy-codes]');
                    if (copyButton && copyButton.focus) {
                        copyButton.focus();
                    }
                });
            }

            if (ackOverride) {
                ackOverride.addEventListener('click', function () {
                    ackForm.dataset.recoveryAckConfirmed = 'true';
                });
            }
        }
    }

    function initNotificationPopover() {
        var menu = document.querySelector('[data-notification-menu]');

        if (!menu) {
            return;
        }

        var toggle = menu.querySelector('[data-notification-toggle]');
        var panel = menu.querySelector('[data-notification-popover]');

        if (!toggle || !panel) {
            return;
        }

        function isOpen() {
            return !panel.hasAttribute('hidden');
        }

        function openPanel() {
            panel.removeAttribute('hidden');
            toggle.setAttribute('aria-expanded', 'true');
        }

        function closePanel(restoreFocus) {
            if (!isOpen()) {
                return;
            }
            panel.setAttribute('hidden', '');
            toggle.setAttribute('aria-expanded', 'false');
            if (restoreFocus !== false) {
                toggle.focus();
            }
        }

        toggle.addEventListener('click', function () {
            if (isOpen()) {
                closePanel();
            } else {
                openPanel();
            }
        });

        document.addEventListener('click', function (event) {
            if (isOpen() && !menu.contains(event.target)) {
                closePanel(false);
            }
        });

        document.addEventListener('keydown', function (event) {
            if (isOpen() && event.key === 'Escape') {
                event.preventDefault();
                closePanel();
            }
        });
    }

    function initSearchableSelects() {
        var selects = Array.prototype.slice.call(document.querySelectorAll('select[data-searchable-select]'));

        selects.forEach(function (select) {
            if (select.dataset.comboboxEnhanced === '1') {
                return;
            }
            select.dataset.comboboxEnhanced = '1';

            var originalId = select.id || 'combobox-' + Math.random().toString(36).slice(2, 8);
            var listboxId = originalId + '-listbox';
            var labelEl = document.querySelector('label[for="' + originalId + '"]');
            var labelText = labelEl ? labelEl.textContent.trim().replace(/\s+/g, ' ') : 'Options';
            var emptyOption = Array.prototype.find.call(select.options, function (option) {
                return option.value === '';
            });
            var placeholder = select.getAttribute('data-placeholder')
                || (emptyOption ? emptyOption.textContent.trim() : 'Search…');
            var emptyMessage = select.getAttribute('data-empty-message') || 'No matching options.';
            var invalidMessage = select.getAttribute('data-invalid-message') || 'Select an option from the list.';
            var isRequired = select.required;
            var ariaInvalid = select.getAttribute('aria-invalid');
            var ariaDescribedBy = select.getAttribute('aria-describedby');

            var options = Array.prototype.slice.call(select.options)
                .filter(function (option) {
                    return option.value !== '';
                })
                .map(function (option) {
                    return {
                        value: option.value,
                        label: (option.textContent || '').trim().replace(/\s+/g, ' '),
                    };
                });

            var wrapper = document.createElement('div');
            wrapper.className = 'combobox';
            wrapper.setAttribute('data-combobox', '');

            var control = document.createElement('div');
            control.className = 'combobox-control';

            var input = document.createElement('input');
            input.type = 'text';
            input.id = originalId;
            input.className = 'combobox-input';
            input.setAttribute('role', 'combobox');
            input.setAttribute('autocomplete', 'off');
            input.setAttribute('aria-autocomplete', 'list');
            input.setAttribute('aria-expanded', 'false');
            input.setAttribute('aria-controls', listboxId);
            input.placeholder = placeholder;
            if (isRequired) {
                input.required = true;
            }
            if (ariaInvalid) {
                input.setAttribute('aria-invalid', ariaInvalid);
            }
            if (ariaDescribedBy) {
                input.setAttribute('aria-describedby', ariaDescribedBy);
            }

            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'combobox-toggle';
            toggle.tabIndex = -1;
            toggle.setAttribute('aria-hidden', 'true');
            toggle.innerHTML = '<svg class="icon icon-16" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6" /></svg>';

            var listbox = document.createElement('ul');
            listbox.id = listboxId;
            listbox.className = 'combobox-listbox';
            listbox.setAttribute('role', 'listbox');
            listbox.setAttribute('aria-label', labelText + ' options');
            listbox.hidden = true;

            var emptyState = document.createElement('p');
            emptyState.className = 'combobox-empty note';
            emptyState.setAttribute('role', 'status');
            emptyState.setAttribute('aria-live', 'polite');
            emptyState.textContent = emptyMessage;
            emptyState.hidden = true;

            var optionNodes = options.map(function (option, index) {
                var li = document.createElement('li');
                li.id = originalId + '-option-' + index;
                li.className = 'combobox-option';
                li.setAttribute('role', 'option');
                li.setAttribute('data-value', option.value);
                li.setAttribute('aria-selected', 'false');
                li.textContent = option.label;
                listbox.appendChild(li);
                return li;
            });

            select.id = originalId + '-value';
            select.hidden = true;
            select.tabIndex = -1;
            select.required = false;
            select.removeAttribute('aria-invalid');
            select.removeAttribute('aria-describedby');

            control.appendChild(input);
            control.appendChild(toggle);
            wrapper.appendChild(control);
            wrapper.appendChild(listbox);
            wrapper.appendChild(emptyState);
            select.parentNode.insertBefore(wrapper, select);
            wrapper.appendChild(select);

            var selectedLabel = '';
            var activeIndex = -1;
            var isOpen = false;

            if (select.value !== '') {
                var initial = options.find(function (option) {
                    return option.value === select.value;
                });
                if (initial) {
                    selectedLabel = initial.label;
                    input.value = initial.label;
                }
            }

            function syncSelectedAria() {
                optionNodes.forEach(function (node) {
                    var selected = select.value !== '' && node.getAttribute('data-value') === select.value;
                    node.setAttribute('aria-selected', selected ? 'true' : 'false');
                });
            }

            function visibleOptionNodes() {
                return optionNodes.filter(function (node) {
                    return !node.hidden;
                });
            }

            function setActiveIndex(index) {
                var visible = visibleOptionNodes();
                optionNodes.forEach(function (node) {
                    node.classList.remove('is-active');
                });
                if (visible.length === 0 || index < 0 || index >= visible.length) {
                    activeIndex = -1;
                    input.removeAttribute('aria-activedescendant');
                    return;
                }
                activeIndex = index;
                var target = visible[index];
                target.classList.add('is-active');
                input.setAttribute('aria-activedescendant', target.id);
                if (target.scrollIntoView) {
                    target.scrollIntoView({ block: 'nearest' });
                }
            }

            function filterOptions(showAll) {
                var query = showAll ? '' : input.value.trim().toLowerCase();
                var matches = 0;

                optionNodes.forEach(function (node) {
                    var label = (node.textContent || '').toLowerCase();
                    var match = query === '' || label.indexOf(query) !== -1;
                    node.hidden = !match;
                    if (match) {
                        matches++;
                    }
                });

                emptyState.hidden = matches !== 0;
                listbox.hidden = !isOpen || matches === 0;
                return matches;
            }

            function openListbox(showAll) {
                isOpen = true;
                input.setAttribute('aria-expanded', 'true');
                filterOptions(showAll === true);
                syncSelectedAria();
            }

            function closeListbox() {
                if (!isOpen && listbox.hidden && emptyState.hidden) {
                    return;
                }
                isOpen = false;
                listbox.hidden = true;
                emptyState.hidden = true;
                input.setAttribute('aria-expanded', 'false');
                setActiveIndex(-1);
            }

            function selectOption(node) {
                var value = node.getAttribute('data-value') || '';
                var label = (node.textContent || '').trim();
                select.value = value;
                selectedLabel = label;
                input.value = label;
                input.setCustomValidity('');
                syncSelectedAria();
                closeListbox();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                input.focus();
            }

            syncSelectedAria();

            input.addEventListener('input', function () {
                if (input.value.trim() !== selectedLabel) {
                    select.value = '';
                    selectedLabel = '';
                    syncSelectedAria();
                }
                input.setCustomValidity('');
                isOpen = true;
                input.setAttribute('aria-expanded', 'true');
                filterOptions(false);
                setActiveIndex(-1);
            });

            input.addEventListener('focus', function () {
                openListbox(input.value.trim() === '' || input.value.trim() === selectedLabel);
            });

            input.addEventListener('click', function () {
                openListbox(input.value.trim() === '' || input.value.trim() === selectedLabel);
            });

            toggle.addEventListener('mousedown', function (event) {
                event.preventDefault();
            });

            toggle.addEventListener('click', function () {
                if (isOpen) {
                    closeListbox();
                } else {
                    input.focus();
                    openListbox(true);
                }
            });

            listbox.addEventListener('mousedown', function (event) {
                if (event.target.closest('[role="option"]')) {
                    event.preventDefault();
                }
            });

            listbox.addEventListener('click', function (event) {
                var option = event.target.closest('[role="option"]');
                if (option && !option.hidden) {
                    selectOption(option);
                }
            });

            input.addEventListener('keydown', function (event) {
                var visible = visibleOptionNodes();
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    if (!isOpen) {
                        openListbox(input.value.trim() === '' || input.value.trim() === selectedLabel);
                        visible = visibleOptionNodes();
                    }
                    if (visible.length > 0) {
                        setActiveIndex(activeIndex < visible.length - 1 ? activeIndex + 1 : 0);
                    }
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (!isOpen) {
                        openListbox(input.value.trim() === '' || input.value.trim() === selectedLabel);
                        visible = visibleOptionNodes();
                    }
                    if (visible.length > 0) {
                        setActiveIndex(activeIndex > 0 ? activeIndex - 1 : visible.length - 1);
                    }
                } else if (event.key === 'Enter' && isOpen) {
                    var target = activeIndex >= 0 ? visible[activeIndex] : (visible.length === 1 ? visible[0] : null);
                    if (target) {
                        event.preventDefault();
                        selectOption(target);
                    }
                } else if (event.key === 'Escape' && isOpen) {
                    event.preventDefault();
                    event.stopPropagation();
                    closeListbox();
                }
            });

            wrapper.addEventListener('focusout', function (event) {
                if (!wrapper.contains(event.relatedTarget)) {
                    closeListbox();
                }
            });

            document.addEventListener('click', function (event) {
                if (isOpen && !wrapper.contains(event.target)) {
                    closeListbox();
                }
            });

            if (select.form) {
                // Capture phase so invalid combobox text blocks submit before
                // initLoadingAssurance locks the form and shows the progress bar.
                select.form.addEventListener('submit', function (event) {
                    if (select.value === '' && input.value.trim() !== '') {
                        event.preventDefault();
                        input.setCustomValidity(invalidMessage);
                        openListbox(false);
                        input.reportValidity();
                        input.focus();
                    }
                }, true);
            }
        });
    }

    function init() {
        initConfirmPrompts();
        initPasswordToggles();
        initLoadingAssurance();
        initPasswordStrength();
        initToasts();
        initTableTools();
        initSidebar();
        initCommandPalette();
        initNotificationPopover();
        initSearchableSelects();
        initScrollableRegions();
        initRowMenus();
        initModals();
        initCopyButtons();
        initRecoveryCodes();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
