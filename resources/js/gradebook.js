/*
 * BAKAS gradebook grid enhancement (Batch U-3 + Excel Gradebook Batch C-2).
 *
 * Progressive enhancement over the per-row draft-save forms:
 * - v1 single-score and v2 multi-item (WEIGHTED_COMPONENTS_V2 / ITEMS_V1) grids;
 * - Excel-familiar keyboard navigation (Enter down, Shift+Enter up,
 *   ArrowUp/Down rows, ArrowLeft/Right cells at edges);
 * - Category collapse/expand toggles + mobile category tab filter;
 * - Multi-cell TSV paste from Excel/Sheets with matrix cap and 1 batch PUT;
 * - Fill-down (Ctrl+D / button) and Fill ungraded as 0 (confirmed via modal);
 * - Excuse note editing modal (optional, max 200 chars);
 * - Optimistic concurrency row_version_hex with 409 Conflict banner/toast;
 * - Advisory live preview using TOTAL_POINTS aggregation and Table 7-2 bands.
 * The server remains authoritative for every saved and submitted value.
 */
(function () {
    'use strict';

    var MAX_PASTE_ROWS = 500;
    var MAX_PASTE_COLS = 100;
    var DECIMAL_RE = /^\d+(?:\.\d{1,8})?$/;

    function readConfig() {
        var node = document.getElementById('gradebook-config');
        if (!node) {
            return null;
        }
        try {
            return JSON.parse(node.textContent || '{}');
        } catch (error) {
            return null;
        }
    }

    function roundHalfUpOne(value) {
        return Math.floor(value * 10 + 0.5 + 1e-9) / 10;
    }

    function convertNormalized(normalized, bands) {
        var grades = Object.keys(bands || {});
        for (var i = 0; i < grades.length; i++) {
            var band = bands[grades[i]];
            if (normalized >= parseFloat(band[0]) && normalized <= parseFloat(band[1])) {
                return grades[i];
            }
        }
        if (normalized < 75) {
            return '5.0';
        }
        return null;
    }

    function parseCellToken(rawValue, maxScore, itemLabel) {
        var trimmed = String(rawValue === null || typeof rawValue === 'undefined' ? '' : rawValue).trim();
        var upper = trimmed.toUpperCase();

        if (trimmed === '') {
            return { valid: true, status: 'UNSCORED', score: null, display: '' };
        }
        if (upper === 'M' || upper === 'MISSING') {
            return { valid: true, status: 'MISSING', score: null, display: 'M' };
        }
        if (upper === 'EX' || upper === 'EXCUSED') {
            return { valid: true, status: 'EXCUSED', score: null, display: 'EX' };
        }
        if (!DECIMAL_RE.test(trimmed)) {
            return {
                valid: false,
                status: 'INVALID',
                score: null,
                error: (itemLabel || 'Score') + ': enter a number (up to 8 decimals), M, or EX.',
            };
        }

        var numeric = parseFloat(trimmed);
        var max = parseFloat(maxScore);
        if (!isFinite(max) || max <= 0) {
            return {
                valid: false,
                status: 'INVALID',
                score: null,
                error: 'The formula maximum for this item is invalid.',
            };
        }
        if (!isFinite(numeric) || numeric < 0 || numeric > max) {
            return {
                valid: false,
                status: 'INVALID',
                score: null,
                error: (itemLabel || 'Score') + ' must be between 0 and ' + maxScore + '.',
            };
        }

        return { valid: true, status: 'SCORED', score: trimmed, display: trimmed };
    }

    function computeRow(components, scores, bands) {
        var raw = 0;
        var valid = true;
        var errors = {};
        var subtotals = {};

        (components || []).forEach(function (component) {
            var code = component.code;
            var max = parseFloat(component.maximum_score);
            var weight = parseFloat(component.weight_percent);
            var value = scores[code];
            var parsed = value === '' || value === null || typeof value === 'undefined' ? NaN : parseFloat(value);

            if (!isFinite(parsed) || isNaN(parsed)) {
                valid = false;
                errors[code] = 'Enter a score for ' + component.label + '.';
                subtotals[code] = null;
                return;
            }
            if (!isFinite(max) || max <= 0) {
                valid = false;
                errors[code] = 'The formula maximum for this component is invalid.';
                subtotals[code] = null;
                return;
            }
            if (parsed < 0 || parsed > max) {
                valid = false;
                errors[code] = component.label + ' must be between 0 and ' + component.maximum_score + '.';
                subtotals[code] = null;
                return;
            }

            var contribution = (parsed / max) * weight;
            raw += contribution;
            subtotals[code] = contribution;
        });

        if (!valid) {
            return { valid: false, raw: null, normalized: null, grade: null, errors: errors, subtotals: subtotals };
        }

        var normalized = roundHalfUpOne(raw);
        var grade = convertNormalized(normalized, bands);

        return {
            valid: true,
            raw: raw,
            normalized: normalized,
            grade: grade,
            errors: errors,
            subtotals: subtotals,
        };
    }

    function computeV2Row(components, itemStates, bands) {
        var total = 0;
        var complete = true;
        var valid = true;
        var errors = {};
        var categorySummaries = {};

        (components || []).forEach(function (component) {
            var catCode = component.code;
            var weight = parseFloat(component.weight_percent);
            var earned = 0;
            var possible = 0;
            var catIncomplete = false;
            var items = Array.isArray(component.items) ? component.items : [];

            items.forEach(function (item) {
                var itemCode = item.code;
                var cell = (itemStates[catCode] && itemStates[catCode][itemCode]) || { status: 'UNSCORED', score: null };

                if (cell.error) {
                    valid = false;
                    complete = false;
                    catIncomplete = true;
                    errors[itemCode] = cell.error;
                    return;
                }
                if (cell.status === 'UNSCORED' || cell.status === 'MISSING') {
                    complete = false;
                    catIncomplete = true;
                    return;
                }
                if (cell.status === 'EXCUSED') {
                    return;
                }
                if (cell.status === 'SCORED') {
                    var scoreNum = parseFloat(cell.score);
                    var maxNum = parseFloat(item.maximum_score);
                    if (!isFinite(scoreNum) || !isFinite(maxNum) || maxNum <= 0 || scoreNum < 0 || scoreNum > maxNum) {
                        valid = false;
                        complete = false;
                        catIncomplete = true;
                        errors[itemCode] = item.label + ' must be between 0 and ' + item.maximum_score + '.';
                        return;
                    }
                    earned += scoreNum;
                    possible += maxNum;
                }
            });

            var allExcused = !catIncomplete && possible === 0;
            var contribution = null;

            if (allExcused) {
                complete = false;
            } else if (!catIncomplete && possible > 0) {
                contribution = (earned / possible) * weight;
                total += contribution;
            }

            categorySummaries[catCode] = {
                earned: earned,
                possible: possible,
                contribution: contribution,
                allExcused: allExcused,
                incomplete: catIncomplete,
            };
        });

        if (!valid || !complete) {
            return {
                valid: valid,
                complete: false,
                raw: null,
                normalized: null,
                grade: null,
                errors: errors,
                categories: categorySummaries,
            };
        }

        var normalized = roundHalfUpOne(total);
        var grade = convertNormalized(normalized, bands);

        return {
            valid: true,
            complete: true,
            raw: total,
            normalized: normalized,
            grade: grade,
            errors: errors,
            categories: categorySummaries,
        };
    }

    function controlsForForm(form) {
        var seen = [];
        function add(list) {
            Array.prototype.forEach.call(list, function (element) {
                if (seen.indexOf(element) === -1) {
                    seen.push(element);
                }
            });
        }
        add(form.elements);
        if (form.id) {
            add(document.querySelectorAll('[form="' + form.id + '"]'));
        }
        return seen.filter(function (element) {
            return element.name && !element.disabled && element.type !== 'submit' && element.type !== 'button';
        });
    }

    function formDataFor(form) {
        var data = new FormData();
        controlsForForm(form).forEach(function (element) {
            if ((element.type === 'checkbox' || element.type === 'radio') && !element.checked) {
                return;
            }
            data.append(element.name, element.value);
        });
        return data;
    }

    function formatTime(date) {
        var hh = String(date.getHours()).padStart(2, '0');
        var mm = String(date.getMinutes()).padStart(2, '0');
        return hh + ':' + mm;
    }

    function toast(message, type) {
        if (typeof window.BakasToast === 'function') {
            window.BakasToast(message, { type: type || 'info' });
        }
    }

    function showDialog(id) {
        var dialog = document.getElementById(id);
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
            dialog.showModal();
        }
        return dialog;
    }

    function closeDialog(id) {
        var dialog = document.getElementById(id);
        if (dialog && typeof dialog.close === 'function' && dialog.open) {
            dialog.close();
        }
    }

    function initCorrectionModals() {
        document.querySelectorAll('[data-correction-item-status]').forEach(function (select) {
            function sync() {
                var row = select.closest('.correction-item-row');
                if (!row) {
                    return;
                }
                var scoreInput = row.querySelector('[data-correction-item-score]');
                var noteInput = row.querySelector('[data-correction-item-note]');
                var excused = select.value === 'EXCUSED';
                if (scoreInput) {
                    scoreInput.disabled = excused;
                    scoreInput.required = !excused;
                    if (excused) {
                        scoreInput.value = '';
                    }
                }
                if (noteInput) {
                    noteInput.disabled = !excused;
                    if (!excused) {
                        noteInput.value = '';
                    }
                }
            }
            select.addEventListener('change', sync);
            sync();
        });
    }

    function initGradebook() {
        initCorrectionModals();

        var grid = document.querySelector('[data-gradebook-grid]');
        var config = readConfig();
        if (!grid || !config || !Array.isArray(config.components)) {
            return;
        }

        var isV2 = Boolean(config.is_v2);
        var indicator = document.querySelector('[data-autosave-indicator]');
        var indicatorText = indicator ? indicator.querySelector('[data-autosave-text]') : null;
        var announceEl = document.querySelector('[data-grid-announce]');
        var conflictBanner = document.querySelector('[data-conflict-banner]');
        var conflictText = document.querySelector('[data-conflict-text]');
        var dirtyForms = new Set();
        var timers = new WeakMap();
        var inFlight = new WeakMap();
        var lastFocusedInput = null;
        var activeExcuseInput = null;
        var pendingFillDown = null;
        var pendingFillZeroCells = [];

        var conflictReloadBtn = document.querySelector('[data-conflict-reload]');
        if (conflictReloadBtn) {
            conflictReloadBtn.addEventListener('click', function () {
                dirtyForms.clear();
                window.location.reload();
            });
        }

        function announce(message) {
            if (announceEl) {
                announceEl.textContent = '';
                window.setTimeout(function () {
                    announceEl.textContent = message;
                }, 20);
            }
        }

        function setIndicator(state, text) {
            if (!indicator) {
                return;
            }
            indicator.setAttribute('data-state', state);
            if (indicatorText) {
                indicatorText.textContent = text;
            } else {
                indicator.textContent = text;
            }
        }

        function showConflict(message) {
            var msg = message || 'One or more rows were changed in another tab or window. Reload to continue.';
            if (conflictBanner) {
                conflictBanner.hidden = false;
            }
            if (conflictText) {
                conflictText.textContent = msg;
            }
            setIndicator('error', "Couldn't save: " + msg);
            toast(msg, 'error');
            announce(msg);
        }

        function updateRowVersionToken(row, hex) {
            if (!row || typeof hex !== 'string' || hex === '') {
                return;
            }
            row.setAttribute('data-row-version-hex', hex);
            var form = row.querySelector('[data-gradebook-form]');
            var hidden = (form && form.querySelector('[data-row-version]')) || row.querySelector('[data-row-version]');
            if (hidden) {
                hidden.value = hex;
            }
        }

        function editableRows() {
            return Array.prototype.slice.call(grid.querySelectorAll('[data-gradebook-row][data-editable="1"]'));
        }

        function scoreInputs(row) {
            return Array.prototype.slice.call(row.querySelectorAll('[data-score-input]'));
        }

        function visibleScoreInputs(row) {
            return scoreInputs(row).filter(function (input) {
                var cell = input.closest('td');
                return !input.disabled && (!cell || (!cell.classList.contains('is-collapsed') && cell.offsetParent !== null));
            });
        }

        function rowScores(row) {
            var scores = {};
            scoreInputs(row).forEach(function (input) {
                scores[input.getAttribute('data-component')] = input.value;
            });
            return scores;
        }

        function syncV2CellHidden(input, parsed) {
            var cell = input.closest('td');
            if (!cell) {
                return;
            }
            var statusInput = cell.querySelector('[data-item-field="status"]');
            var scoreInput = cell.querySelector('[data-item-field="score"]');
            var noteInput = cell.querySelector('[data-item-field="note"]');
            var pill = cell.querySelector('[data-status-pill]');
            var noteBtn = cell.querySelector('[data-excuse-note-btn]');

            cell.setAttribute('data-item-status', parsed.valid ? parsed.status : 'INVALID');

            if (parsed.valid) {
                if (statusInput) { statusInput.value = parsed.status; }
                if (scoreInput) { scoreInput.value = parsed.status === 'SCORED' ? parsed.score : ''; }
                if (noteInput && parsed.status !== 'EXCUSED') { noteInput.value = ''; }
            }

            if (pill) {
                if (parsed.valid && parsed.status === 'MISSING') {
                    pill.hidden = false;
                    pill.className = 'item-pill item-pill--missing';
                    pill.textContent = 'M';
                } else if (parsed.valid && parsed.status === 'EXCUSED') {
                    pill.hidden = false;
                    pill.className = 'item-pill item-pill--excused';
                    pill.textContent = 'EX';
                } else {
                    pill.hidden = true;
                    pill.textContent = '';
                }
            }

            if (noteBtn) {
                var showNote = parsed.valid && parsed.status === 'EXCUSED';
                noteBtn.hidden = !showNote;
                var noteVal = noteInput ? noteInput.value.trim() : '';
                noteBtn.textContent = noteVal !== '' ? 'Note*' : 'Note';
                noteBtn.title = noteVal !== '' ? noteVal : 'Add optional excuse note';
            }
        }

        function readV2RowState(row) {
            var state = {};
            scoreInputs(row).forEach(function (input) {
                var catCode = input.getAttribute('data-category-code');
                var itemCode = input.getAttribute('data-item-code');
                var itemLabel = input.getAttribute('data-item-label') || itemCode;
                var max = input.getAttribute('data-max');
                var parsed = parseCellToken(input.value, max, itemLabel);
                var cell = input.closest('td');
                var noteInput = cell ? cell.querySelector('[data-item-field="note"]') : null;
                var noteVal = parsed.status === 'EXCUSED' && noteInput ? noteInput.value.trim() : '';

                syncV2CellHidden(input, parsed);

                if (!state[catCode]) {
                    state[catCode] = {};
                }
                state[catCode][itemCode] = {
                    status: parsed.status,
                    score: parsed.score,
                    note: noteVal,
                    error: parsed.valid ? null : parsed.error,
                    valid: parsed.valid,
                };
            });
            return state;
        }

        function updateV2Row(row) {
            var markSelect = row.querySelector('[data-mark-type]');
            var markType = markSelect ? markSelect.value : 'NUMERIC';
            var inputs = scoreInputs(row);
            var rawCell = row.querySelector('[data-preview-raw]');
            var normalizedCell = row.querySelector('[data-preview-normalized]');
            var gradeCell = row.querySelector('[data-preview-grade]');

            if (markType !== 'NUMERIC') {
                inputs.forEach(function (input) {
                    input.disabled = true;
                    input.removeAttribute('aria-invalid');
                    input.setCustomValidity('');
                    var errorEl = document.getElementById(input.getAttribute('aria-describedby'));
                    if (errorEl) {
                        errorEl.textContent = '';
                    }
                    var cell = input.closest('td');
                    var noteBtn = cell ? cell.querySelector('[data-excuse-note-btn]') : null;
                    if (noteBtn) {
                        noteBtn.hidden = true;
                    }
                });
                row.querySelectorAll('[data-cat-sub-cell]').forEach(function (subCell) {
                    var valEl = subCell.querySelector('[data-cat-sub-value]');
                    var detEl = subCell.querySelector('[data-cat-sub-detail]');
                    if (valEl) { valEl.textContent = '—'; }
                    if (detEl) { detEl.textContent = ''; }
                    subCell.removeAttribute('data-all-excused');
                });
                if (rawCell) { rawCell.textContent = '—'; }
                if (normalizedCell) { normalizedCell.textContent = '—'; }
                if (gradeCell) { gradeCell.textContent = '—'; }
                return { valid: true, complete: true, nonNumeric: true };
            }

            inputs.forEach(function (input) {
                input.disabled = false;
            });

            var state = readV2RowState(row);
            var result = computeV2Row(config.components, state, config.bands);

            inputs.forEach(function (input) {
                var itemCode = input.getAttribute('data-item-code');
                var errorEl = document.getElementById(input.getAttribute('aria-describedby'));
                var err = result.errors[itemCode] || '';
                if (errorEl) {
                    errorEl.textContent = err;
                }
                if (err) {
                    input.setAttribute('aria-invalid', 'true');
                    input.setCustomValidity(err);
                } else {
                    input.removeAttribute('aria-invalid');
                    input.setCustomValidity('');
                }
            });

            Object.keys(result.categories).forEach(function (catCode) {
                var summary = result.categories[catCode];
                var subCell = row.querySelector('[data-cat-sub-cell="' + catCode + '"]');
                if (!subCell) {
                    return;
                }
                var valEl = subCell.querySelector('[data-cat-sub-value]');
                var detEl = subCell.querySelector('[data-cat-sub-detail]');
                if (summary.allExcused) {
                    subCell.setAttribute('data-all-excused', '1');
                    if (valEl) { valEl.textContent = 'All EX'; }
                    if (detEl) { detEl.textContent = 'Blocks submit'; }
                } else if (summary.contribution !== null) {
                    subCell.removeAttribute('data-all-excused');
                    if (valEl) { valEl.textContent = summary.contribution.toFixed(2) + ' pts'; }
                    if (detEl) { detEl.textContent = summary.earned.toFixed(2).replace(/\.00$/, '') + '/' + summary.possible.toFixed(2).replace(/\.00$/, ''); }
                } else {
                    subCell.removeAttribute('data-all-excused');
                    if (valEl) { valEl.textContent = '—'; }
                    if (detEl) {
                        detEl.textContent = summary.possible > 0
                            ? summary.earned.toFixed(2).replace(/\.00$/, '') + '/' + summary.possible.toFixed(2).replace(/\.00$/, '')
                            : '';
                    }
                }
            });

            if (rawCell) {
                rawCell.textContent = result.complete && result.raw !== null ? result.raw.toFixed(2) : '—';
            }
            if (normalizedCell) {
                normalizedCell.textContent = result.complete && result.normalized !== null ? result.normalized.toFixed(1) : '—';
            }
            if (gradeCell) {
                gradeCell.textContent = result.complete && result.grade !== null ? result.grade : '—';
            }

            return result;
        }

        function updateRow(row) {
            if (isV2) {
                return updateV2Row(row);
            }

            var markSelect = row.querySelector('[data-mark-type]');
            var markType = markSelect ? markSelect.value : 'NUMERIC';
            var inputs = scoreInputs(row);
            var rawCell = row.querySelector('[data-preview-raw]');
            var normalizedCell = row.querySelector('[data-preview-normalized]');
            var gradeCell = row.querySelector('[data-preview-grade]');

            if (markType !== 'NUMERIC') {
                inputs.forEach(function (input) {
                    input.disabled = true;
                    input.setCustomValidity('');
                    input.removeAttribute('aria-invalid');
                    var error = row.querySelector('[data-cell-error][data-for="' + input.getAttribute('data-component') + '"]')
                        || document.getElementById(input.getAttribute('aria-describedby'));
                    if (error) {
                        error.textContent = '';
                    }
                    var subtotal = input.parentElement.querySelector('[data-component-subtotal]');
                    if (subtotal) {
                        subtotal.textContent = '—';
                    }
                });
                if (rawCell) { rawCell.textContent = '—'; }
                if (normalizedCell) { normalizedCell.textContent = '—'; }
                if (gradeCell) { gradeCell.textContent = '—'; }
                return { valid: true, nonNumeric: true };
            }

            inputs.forEach(function (input) {
                input.disabled = false;
            });

            var result = computeRow(config.components, rowScores(row), config.bands);

            inputs.forEach(function (input) {
                var code = input.getAttribute('data-component');
                var errorEl = document.getElementById(input.getAttribute('aria-describedby'));
                if (errorEl) {
                    errorEl.textContent = result.errors[code]
                        || (result.valid ? '' : 'Complete every score to preview the grade.');
                }
                if (result.errors[code]) {
                    input.setAttribute('aria-invalid', 'true');
                    input.setCustomValidity(result.errors[code]);
                } else {
                    input.removeAttribute('aria-invalid');
                    input.setCustomValidity('');
                }
                var subtotal = input.parentElement.querySelector('[data-component-subtotal]');
                if (subtotal) {
                    var pts = result.subtotals[code];
                    subtotal.textContent = pts === null || typeof pts === 'undefined' ? '—' : pts.toFixed(2) + ' pts';
                }
            });

            if (rawCell) {
                rawCell.textContent = result.valid && result.raw !== null ? result.raw.toFixed(2) : '—';
            }
            if (normalizedCell) {
                normalizedCell.textContent = result.valid && result.normalized !== null ? result.normalized.toFixed(1) : '—';
            }
            if (gradeCell) {
                gradeCell.textContent = result.valid && result.grade !== null ? result.grade : '—';
            }

            return result;
        }

        function applyServerErrors(form, errors) {
            if (!errors) {
                return;
            }
            var row = form.closest('[data-gradebook-row]');
            if (!row) {
                return;
            }
            Object.keys(errors).forEach(function (key) {
                var first = Array.isArray(errors[key]) ? errors[key][0] : String(errors[key]);
                if (key === 'scores') {
                    var firstInput = row.querySelector('[data-score-input]');
                    if (firstInput) {
                        var target = document.getElementById(firstInput.getAttribute('aria-describedby'));
                        if (target) {
                            target.textContent = first;
                        }
                    }
                } else if (key === 'mark_type') {
                    var select = row.querySelector('[data-mark-type]');
                    if (select) {
                        select.setAttribute('aria-invalid', 'true');
                    }
                }
            });
        }

        function serializeRowForBatch(row) {
            var markSelect = row.querySelector('[data-mark-type]');
            var markType = markSelect ? markSelect.value : 'NUMERIC';
            var payload = {
                enrollment_id: parseInt(row.getAttribute('data-enrollment-id'), 10),
                mark_type: markType,
                row_version_hex: row.getAttribute('data-row-version-hex') || '',
            };

            if (markType === 'NUMERIC') {
                if (isV2) {
                    var items = {};
                    scoreInputs(row).forEach(function (input) {
                        var catCode = input.getAttribute('data-category-code');
                        var itemCode = input.getAttribute('data-item-code');
                        var cell = input.closest('td');
                        var statusInput = cell ? cell.querySelector('[data-item-field="status"]') : null;
                        var scoreInput = cell ? cell.querySelector('[data-item-field="score"]') : null;
                        var noteInput = cell ? cell.querySelector('[data-item-field="note"]') : null;
                        if (!items[catCode]) {
                            items[catCode] = {};
                        }
                        var status = statusInput ? statusInput.value : 'UNSCORED';
                        var cellObj = { status: status };
                        if (status === 'SCORED') {
                            cellObj.score = scoreInput ? scoreInput.value : '';
                        } else {
                            cellObj.score = null;
                            if (status === 'EXCUSED' && noteInput && noteInput.value.trim() !== '') {
                                cellObj.note = noteInput.value.trim();
                            }
                        }
                        items[catCode][itemCode] = cellObj;
                    });
                    payload.items = items;
                } else {
                    payload.scores = rowScores(row);
                }
            }

            return payload;
        }

        function batchSave(rows) {
            var batchUrl = config.batch_draft_url;
            if (!batchUrl || !Array.isArray(rows) || rows.length === 0) {
                return Promise.resolve({ saved: false });
            }

            var validRows = [];
            rows.forEach(function (row) {
                var res = updateRow(row);
                var form = row.querySelector('[data-gradebook-form]');
                if (res.valid) {
                    validRows.push(row);
                } else if (form) {
                    dirtyForms.add(form);
                }
            });

            if (validRows.length === 0) {
                setIndicator('error', "Couldn't save. Check highlighted cells");
                return Promise.resolve({ saved: false });
            }

            var body = {
                rows: validRows.map(serializeRowForBatch),
            };

            setIndicator('saving', 'Saving ' + validRows.length + ' row(s)…');

            return window.fetch(batchUrl, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': config.csrf_token || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(body),
            }).then(function (response) {
                if (response.ok) {
                    return response.json().then(function (json) {
                        var savedList = Array.isArray(json.rows) ? json.rows : [];
                        savedList.forEach(function (item) {
                            var rowEl = grid.querySelector('[data-gradebook-row][data-enrollment-id="' + item.enrollment_id + '"]');
                            if (rowEl) {
                                updateRowVersionToken(rowEl, item.row_version_hex);
                                var form = rowEl.querySelector('[data-gradebook-form]');
                                if (form) {
                                    dirtyForms.delete(form);
                                    if (timers.has(form)) {
                                        window.clearTimeout(timers.get(form));
                                        timers.delete(form);
                                    }
                                }
                            }
                        });
                        setIndicator('saved', 'Saved ' + formatTime(new Date()));
                        announce('Saved ' + savedList.length + ' student rows.');
                        return { saved: true, rows: savedList };
                    });
                }
                if (response.status === 409) {
                    return response.json().then(function (errBody) {
                        showConflict(errBody && errBody.message);
                        return { saved: false, conflict: true };
                    });
                }
                if (response.status === 422) {
                    return response.json().then(function (errBody) {
                        var errors = errBody && errBody.errors ? errBody.errors : {};
                        var firstMsg = 'Check highlighted cells.';
                        Object.keys(errors).forEach(function (k) {
                            if (firstMsg === 'Check highlighted cells.') {
                                firstMsg = Array.isArray(errors[k]) ? errors[k][0] : String(errors[k]);
                            }
                        });
                        setIndicator('error', "Couldn't save: " + firstMsg);
                        toast("Couldn't save: " + firstMsg, 'error');
                        return { saved: false, errors: errors };
                    });
                }
                setIndicator('error', "Couldn't save. Please retry");
                return { saved: false, status: response.status };
            }).catch(function () {
                setIndicator('error', "Couldn't save. Please retry");
                return { saved: false };
            });
        }

        function saveDraft(form, row) {
            var result = updateRow(row);
            if (!result.valid) {
                setIndicator('error', "Couldn't save. Check highlighted cells");
                return;
            }

            var current = inFlight.get(form);
            if (current) {
                return current;
            }

            setIndicator('saving', 'Saving…');
            var promise = window.fetch(form.getAttribute('action'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: formDataFor(form),
            }).then(function (response) {
                if (response.ok) {
                    return response.json().catch(function () { return {}; }).then(function (body) {
                        if (body && body.row_version_hex) {
                            updateRowVersionToken(row, body.row_version_hex);
                        }
                        dirtyForms.delete(form);
                        var message = 'Saved ' + formatTime(new Date());
                        setIndicator('saved', message);
                        return { saved: true, body: body };
                    });
                }
                if (response.status === 409) {
                    return response.json().catch(function () { return {}; }).then(function (body) {
                        showConflict(body && body.message);
                        return { saved: false, conflict: true };
                    });
                }
                if (response.status === 422) {
                    return response.json().then(function (body) {
                        var errors = body && body.errors ? body.errors : {};
                        applyServerErrors(form, errors);
                        var firstMessage = null;
                        Object.keys(errors).forEach(function (key) {
                            if (firstMessage === null) {
                                firstMessage = Array.isArray(errors[key]) ? errors[key][0] : String(errors[key]);
                            }
                        });
                        setIndicator('error', "Couldn't save: " + (firstMessage || 'check highlighted cells'));
                        toast("Couldn't save: " + (firstMessage || 'check highlighted cells'), 'error');
                        return { saved: false, errors: errors };
                    });
                }
                setIndicator('error', "Couldn't save. Please retry");
                return { saved: false, status: response.status };
            }).catch(function () {
                setIndicator('error', "Couldn't save. Please retry");
                return { saved: false };
            }).then(function (outcome) {
                inFlight.delete(form);
                return outcome;
            });

            inFlight.set(form, promise);
            return promise;
        }

        function scheduleSave(form, row) {
            dirtyForms.add(form);
            if (timers.has(form)) {
                window.clearTimeout(timers.get(form));
            }
            var result = updateRow(row);
            if (!result.valid) {
                return;
            }
            setIndicator('saving', 'Unsaved changes');
            timers.set(form, window.setTimeout(function () {
                timers.delete(form);
                saveDraft(form, row);
            }, 800));
        }

        // Category collapse / expand toggles (v2).
        function setCategoryCollapsed(catCode, collapsed) {
            var header = grid.querySelector('[data-cat-header="' + catCode + '"]');
            var toggle = grid.querySelector('[data-category-toggle="' + catCode + '"]');
            if (header) {
                var fullSpan = header.getAttribute('data-cat-full-colspan') || '2';
                header.setAttribute('colspan', collapsed ? '1' : fullSpan);
                header.setAttribute('data-collapsed', collapsed ? '1' : '0');
            }
            if (toggle) {
                toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                var chev = toggle.querySelector('.cat-toggle-chevron');
                if (chev) {
                    chev.textContent = collapsed ? '▸' : '▾';
                }
            }
            grid.querySelectorAll('[data-cat-col="' + catCode + '"]').forEach(function (cell) {
                cell.classList.toggle('is-collapsed', collapsed);
            });
            announce((collapsed ? 'Collapsed ' : 'Expanded ') + catCode + ' item columns.');
        }

        grid.querySelectorAll('[data-category-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var catCode = btn.getAttribute('data-category-toggle');
                var expanded = btn.getAttribute('aria-expanded') === 'true';
                setCategoryCollapsed(catCode, expanded);
            });
        });

        var expandAllBtn = document.querySelector('[data-expand-all]');
        if (expandAllBtn) {
            expandAllBtn.addEventListener('click', function () {
                grid.querySelectorAll('[data-category-toggle]').forEach(function (btn) {
                    setCategoryCollapsed(btn.getAttribute('data-category-toggle'), false);
                });
            });
        }

        var collapseAllBtn = document.querySelector('[data-collapse-all]');
        if (collapseAllBtn) {
            collapseAllBtn.addEventListener('click', function () {
                grid.querySelectorAll('[data-category-toggle]').forEach(function (btn) {
                    setCategoryCollapsed(btn.getAttribute('data-category-toggle'), true);
                });
            });
        }

        // Mobile category filter tabs (<768px).
        var tabStrip = document.querySelector('[data-mobile-category-tabs]');
        if (tabStrip) {
            tabStrip.querySelectorAll('[data-mobile-cat]').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    var selected = tab.getAttribute('data-mobile-cat');
                    tabStrip.querySelectorAll('[data-mobile-cat]').forEach(function (other) {
                        var active = other === tab;
                        other.classList.toggle('is-active', active);
                        other.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    grid.setAttribute('data-mobile-filter', selected);
                    grid.querySelectorAll('tbody td').forEach(function (cell) {
                        var match = selected !== 'ALL' && selected !== 'TOTALS'
                            && (cell.getAttribute('data-cat-col') === selected || cell.getAttribute('data-cat-sub') === selected);
                        cell.classList.toggle('is-mobile-match', match);
                    });
                    announce('Showing ' + tab.textContent.trim() + ' columns.');
                });
            });
        }

        // Fill-down (Ctrl+D or toolbar button).
        function executeFillDown(sourceInput, targets) {
            var touchedRows = new Set();
            targets.forEach(function (targetInput) {
                targetInput.value = sourceInput.value;
                var row = targetInput.closest('[data-gradebook-row]');
                if (row) {
                    touchedRows.add(row);
                }
            });
            var rowList = Array.from(touchedRows);
            rowList.forEach(updateRow);
            toast('Filled ' + targets.length + ' cell(s) down.', 'success');
            announce('Filled ' + targets.length + ' cells down.');
            batchSave(rowList);
        }

        function triggerFillDown(sourceInput) {
            if (!isV2 || !sourceInput || sourceInput.disabled) {
                toast('Focus an editable item score cell first, then press Ctrl+D.', 'info');
                return;
            }
            var itemCode = sourceInput.getAttribute('data-item-code');
            var currentRow = sourceInput.closest('[data-gradebook-row]');
            var rows = editableRows();
            var startIdx = rows.indexOf(currentRow);
            if (startIdx < 0 || startIdx >= rows.length - 1) {
                toast('No editable rows below this cell.', 'info');
                return;
            }
            var targets = [];
            var overwriteCount = 0;
            for (var r = startIdx + 1; r < rows.length; r++) {
                var markSel = rows[r].querySelector('[data-mark-type]');
                if (markSel && markSel.value !== 'NUMERIC') {
                    continue;
                }
                var candidate = rows[r].querySelector('[data-score-input][data-item-code="' + itemCode + '"]');
                if (candidate && !candidate.disabled) {
                    targets.push(candidate);
                    if (candidate.value.trim() !== '') {
                        overwriteCount++;
                    }
                }
            }
            if (targets.length === 0) {
                toast('No editable cells below to fill.', 'info');
                return;
            }
            if (overwriteCount > 0) {
                pendingFillDown = { sourceInput: sourceInput, targets: targets };
                var summary = document.querySelector('[data-fill-down-summary]');
                if (summary) {
                    summary.textContent = 'This will copy "' + (sourceInput.value || 'blank') + '" into '
                        + targets.length + ' cell(s) below, overwriting ' + overwriteCount + ' existing value(s).';
                }
                showDialog('fill-down-modal');
                return;
            }
            executeFillDown(sourceInput, targets);
        }

        var fillDownBtn = document.querySelector('[data-fill-down]');
        if (fillDownBtn) {
            fillDownBtn.addEventListener('click', function () {
                triggerFillDown(lastFocusedInput);
            });
        }

        var fillDownConfirm = document.querySelector('[data-fill-down-confirm]');
        if (fillDownConfirm) {
            fillDownConfirm.addEventListener('click', function () {
                closeDialog('fill-down-modal');
                if (pendingFillDown) {
                    executeFillDown(pendingFillDown.sourceInput, pendingFillDown.targets);
                    pendingFillDown = null;
                }
            });
        }

        // Fill ungraded/missing as 0 (confirmed via modal).
        var fillZeroBtn = document.querySelector('[data-fill-ungraded]');
        if (fillZeroBtn) {
            fillZeroBtn.addEventListener('click', function () {
                pendingFillZeroCells = [];
                editableRows().forEach(function (row) {
                    var markSel = row.querySelector('[data-mark-type]');
                    if (markSel && markSel.value !== 'NUMERIC') {
                        return;
                    }
                    scoreInputs(row).forEach(function (input) {
                        var cell = input.closest('td');
                        var status = cell ? cell.getAttribute('data-item-status') : 'UNSCORED';
                        if (!input.disabled && (status === 'UNSCORED' || status === 'MISSING' || input.value.trim() === '')) {
                            pendingFillZeroCells.push(input);
                        }
                    });
                });
                if (pendingFillZeroCells.length === 0) {
                    toast('No ungraded or missing cells to fill.', 'info');
                    return;
                }
                var summary = document.querySelector('[data-fill-zero-summary]');
                if (summary) {
                    summary.textContent = 'This will set ' + pendingFillZeroCells.length
                        + ' ungraded or missing cell(s) to 0 across editable numeric rows.';
                }
                showDialog('fill-zero-modal');
            });
        }

        var fillZeroConfirm = document.querySelector('[data-fill-zero-confirm]');
        if (fillZeroConfirm) {
            fillZeroConfirm.addEventListener('click', function () {
                closeDialog('fill-zero-modal');
                var touchedRows = new Set();
                pendingFillZeroCells.forEach(function (input) {
                    input.value = '0';
                    var row = input.closest('[data-gradebook-row]');
                    if (row) {
                        touchedRows.add(row);
                    }
                });
                var count = pendingFillZeroCells.length;
                pendingFillZeroCells = [];
                var rowList = Array.from(touchedRows);
                rowList.forEach(updateRow);
                toast('Filled ' + count + ' cell(s) with 0.', 'success');
                announce('Filled ' + count + ' cells with 0.');
                batchSave(rowList);
            });
        }

        // Excuse note modal for EX cells (v2).
        grid.addEventListener('click', function (event) {
            var btn = event.target && event.target.closest ? event.target.closest('[data-excuse-note-btn]') : null;
            if (!btn) {
                return;
            }
            var cell = btn.closest('td');
            var input = cell ? cell.querySelector('[data-score-input]') : null;
            var noteInput = cell ? cell.querySelector('[data-item-field="note"]') : null;
            if (!input || !noteInput) {
                return;
            }
            activeExcuseInput = { input: input, noteInput: noteInput, row: btn.closest('[data-gradebook-row]') };
            var modalInput = document.querySelector('[data-excuse-note-input]');
            var modalTarget = document.querySelector('[data-excuse-note-target]');
            if (modalInput) {
                modalInput.value = noteInput.value || '';
            }
            if (modalTarget) {
                modalTarget.textContent = 'Optional note for ' + (input.getAttribute('data-item-label') || 'item')
                    + ' (maximum 200 characters). Notes are excluded from grade calculations and student views.';
            }
            showDialog('excuse-note-modal');
        });

        var excuseSaveBtn = document.querySelector('[data-excuse-note-save]');
        if (excuseSaveBtn) {
            excuseSaveBtn.addEventListener('click', function () {
                var modalInput = document.querySelector('[data-excuse-note-input]');
                if (activeExcuseInput && modalInput) {
                    activeExcuseInput.noteInput.value = modalInput.value.trim().slice(0, 200);
                    var form = activeExcuseInput.row ? activeExcuseInput.row.querySelector('[data-gradebook-form]') : null;
                    if (form && activeExcuseInput.row) {
                        scheduleSave(form, activeExcuseInput.row);
                    }
                }
                closeDialog('excuse-note-modal');
                activeExcuseInput = null;
            });
        }

        var excuseClearBtn = document.querySelector('[data-excuse-note-clear]');
        if (excuseClearBtn) {
            excuseClearBtn.addEventListener('click', function () {
                var modalInput = document.querySelector('[data-excuse-note-input]');
                if (modalInput) {
                    modalInput.value = '';
                }
                if (activeExcuseInput) {
                    activeExcuseInput.noteInput.value = '';
                    var form = activeExcuseInput.row ? activeExcuseInput.row.querySelector('[data-gradebook-form]') : null;
                    if (form && activeExcuseInput.row) {
                        scheduleSave(form, activeExcuseInput.row);
                    }
                }
                closeDialog('excuse-note-modal');
                activeExcuseInput = null;
            });
        }

        // Bind row listeners and initial previews.
        editableRows().forEach(function (row) {
            var form = row.querySelector('[data-gradebook-form]');
            if (!form) {
                return;
            }
            updateRow(row);

            var handler = function (event) {
                if (event.target && event.target.matches && event.target.matches('[data-score-input]')) {
                    lastFocusedInput = event.target;
                }
                scheduleSave(form, row);
            };
            row.addEventListener('input', handler);
            row.addEventListener('change', handler);
            row.addEventListener('focusin', function (event) {
                if (event.target && event.target.matches && event.target.matches('[data-score-input]')) {
                    lastFocusedInput = event.target;
                }
            });
        });

        // Multi-cell TSV paste from Excel / Google Sheets.
        grid.addEventListener('paste', function (event) {
            var input = event.target;
            if (!input || !input.matches || !input.matches('[data-score-input]')) {
                return;
            }
            var clipboard = event.clipboardData || window.clipboardData;
            if (!clipboard) {
                return;
            }
            var text = clipboard.getData('text/plain');
            if (!text || (text.indexOf('\t') === -1 && text.indexOf('\n') === -1 && text.indexOf('\r') === -1)) {
                return;
            }

            event.preventDefault();

            var rawLines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
            if (rawLines.length > 1 && rawLines[rawLines.length - 1] === '') {
                rawLines.pop();
            }
            var matrix = rawLines.map(function (line) {
                return line.split('\t');
            });

            var maxCols = 0;
            matrix.forEach(function (r) {
                if (r.length > maxCols) {
                    maxCols = r.length;
                }
            });

            if (matrix.length > MAX_PASTE_ROWS || maxCols > MAX_PASTE_COLS) {
                toast('Paste rejected: maximum ' + MAX_PASTE_ROWS + ' rows by ' + MAX_PASTE_COLS + ' columns.', 'error');
                return;
            }

            var startRow = input.closest('[data-gradebook-row]');
            var rows = editableRows();
            var startRowIdx = rows.indexOf(startRow);
            if (startRowIdx < 0) {
                return;
            }
            var startRowInputs = visibleScoreInputs(startRow);
            var startColIdx = startRowInputs.indexOf(input);
            if (startColIdx < 0) {
                return;
            }

            var pasted = 0;
            var invalid = 0;
            var touchedRows = new Set();

            for (var r = 0; r < matrix.length; r++) {
                var targetRow = rows[startRowIdx + r];
                if (!targetRow) {
                    break;
                }
                var markSel = targetRow.querySelector('[data-mark-type]');
                if (markSel && markSel.value !== 'NUMERIC') {
                    continue;
                }
                var targetInputs = visibleScoreInputs(targetRow);
                for (var c = 0; c < matrix[r].length; c++) {
                    var targetInput = targetInputs[startColIdx + c];
                    if (!targetInput) {
                        break;
                    }
                    var cellText = String(matrix[r][c]).trim();
                    targetInput.value = cellText;
                    pasted++;
                    touchedRows.add(targetRow);
                    if (isV2) {
                        var parsed = parseCellToken(cellText, targetInput.getAttribute('data-max'), targetInput.getAttribute('data-item-label'));
                        if (!parsed.valid) {
                            invalid++;
                        }
                    } else {
                        var num = parseFloat(cellText);
                        var max = parseFloat(targetInput.getAttribute('data-max'));
                        if (cellText !== '' && (!isFinite(num) || num < 0 || num > max)) {
                            invalid++;
                        }
                    }
                }
            }

            var rowList = Array.from(touchedRows);
            rowList.forEach(updateRow);

            var msg = 'Pasted ' + pasted + ' cell' + (pasted === 1 ? '' : 's')
                + (invalid > 0 ? ' (' + invalid + ' invalid highlighted)' : '');
            toast(msg, invalid > 0 ? 'warning' : 'success');
            announce(msg);

            if (rowList.length > 0) {
                batchSave(rowList);
            }
        });

        // Grid keyboard navigation: Enter moves down (D10), Shift+Enter moves up,
        // ArrowUp/Down move vertically, ArrowLeft/Right move horizontally at edges,
        // Ctrl+D triggers fill-down.
        grid.addEventListener('keydown', function (event) {
            var input = event.target;
            if (!input.matches || !input.matches('[data-score-input]')) {
                return;
            }

            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'd') {
                event.preventDefault();
                triggerFillDown(input);
                return;
            }

            var row = input.closest('[data-gradebook-row]');
            var rows = editableRows();
            var rowIndex = rows.indexOf(row);
            var colKey = isV2 ? input.getAttribute('data-item-code') : input.getAttribute('data-component');
            var colAttr = isV2 ? 'data-item-code' : 'data-component';
            var rowInputs = visibleScoreInputs(row);
            var inputIndex = rowInputs.indexOf(input);

            function focusCell(targetRowIndex, targetInputIndex) {
                if (targetRowIndex < 0 || targetRowIndex >= rows.length) {
                    return;
                }
                var targetInputs = visibleScoreInputs(rows[targetRowIndex]);
                if (targetInputIndex < 0 || targetInputIndex >= targetInputs.length) {
                    return;
                }
                targetInputs[targetInputIndex].focus();
                if (typeof targetInputs[targetInputIndex].select === 'function') {
                    targetInputs[targetInputIndex].select();
                }
                event.preventDefault();
            }

            function sameColIndex(targetRow) {
                return visibleScoreInputs(targetRow).findIndex(function (el) {
                    return el.getAttribute(colAttr) === colKey;
                });
            }

            if (event.key === 'ArrowDown' || (event.key === 'Enter' && !event.shiftKey)) {
                var below = rows[rowIndex + 1];
                if (below) {
                    focusCell(rowIndex + 1, sameColIndex(below));
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                }
            } else if (event.key === 'ArrowUp' || (event.key === 'Enter' && event.shiftKey)) {
                var above = rows[rowIndex - 1];
                if (above) {
                    focusCell(rowIndex - 1, sameColIndex(above));
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                }
            } else if (event.key === 'ArrowRight') {
                if (typeof input.selectionStart !== 'number' || input.selectionStart === input.value.length) {
                    if (inputIndex < rowInputs.length - 1) {
                        focusCell(rowIndex, inputIndex + 1);
                    }
                }
            } else if (event.key === 'ArrowLeft') {
                if (typeof input.selectionStart !== 'number' || input.selectionStart === 0) {
                    if (inputIndex > 0) {
                        focusCell(rowIndex, inputIndex - 1);
                    }
                }
            }
        });

        window.addEventListener('beforeunload', function (event) {
            if (dirtyForms.size > 0) {
                event.preventDefault();
                event.returnValue = '';
                return '';
            }
            return undefined;
        });

        window.BakasGradebook = {
            computeRow: computeRow,
            computeV2Row: computeV2Row,
            parseCellToken: parseCellToken,
            roundHalfUpOne: roundHalfUpOne,
            convertNormalized: convertNormalized,
            saveDraft: saveDraft,
            batchSave: batchSave,
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGradebook);
    } else {
        initGradebook();
    }
})();
