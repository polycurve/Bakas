/*
 * BAKAS gradebook grid enhancement (Batch U-3).
 *
 * Progressive enhancement over the existing per-row draft-save forms:
 * - sticky grid keyboard navigation (ArrowUp/Down rows, ArrowLeft/Right
 *   components at field edges, Enter next cell);
 * - inline per-cell validation and advisory live preview using the same
 *   weighted-component formula and conversion bands sent by the server;
 * - autosave using the EXISTING PUT draft endpoint/form action (debounced
 *   fetch, no new routes) with Saving… / Saved HH:MM / Couldn't save — retry
 *   indicator states aligned with the V-1 loading system;
 * - unsaved-changes beforeunload guard.
 * The server remains authoritative for every saved value.
 */
(function () {
    'use strict';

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

    function initGradebook() {
        var grid = document.querySelector('[data-gradebook-grid]');
        var config = readConfig();
        if (!grid || !config || !Array.isArray(config.components)) {
            return;
        }

        var indicator = document.querySelector('[data-autosave-indicator]');
        var indicatorText = indicator ? indicator.querySelector('[data-autosave-text]') : null;
        var dirtyForms = new Set();
        var timers = new WeakMap();
        var inFlight = new WeakMap();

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

        function editableRows() {
            return Array.prototype.slice.call(grid.querySelectorAll('[data-gradebook-row][data-editable="1"]'));
        }

        function scoreInputs(row) {
            return Array.prototype.slice.call(row.querySelectorAll('[data-score-input]'));
        }

        function rowScores(row) {
            var scores = {};
            scoreInputs(row).forEach(function (input) {
                scores[input.getAttribute('data-component')] = input.value;
            });
            return scores;
        }

        function updateRow(row) {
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
                    dirtyForms.delete(form);
                    var message = 'Saved ' + formatTime(new Date());
                    setIndicator('saved', message);
                    return { saved: true };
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
                        if (typeof window.BakasToast === 'function') {
                            window.BakasToast("Couldn't save: " + (firstMessage || 'check highlighted cells'), { type: 'error' });
                        }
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
            timers.set(form, window.setTimeout(function () {
                timers.delete(form);
                saveDraft(form, row);
            }, 800));
        }

        editableRows().forEach(function (row) {
            var form = row.querySelector('[data-gradebook-form]');
            if (!form) {
                return;
            }
            updateRow(row);

            var handler = function () {
                scheduleSave(form, row);
            };
            row.addEventListener('input', handler);
            row.addEventListener('change', handler);
        });

        // Grid keyboard navigation between score inputs.
        grid.addEventListener('keydown', function (event) {
            var input = event.target;
            if (!input.matches || !input.matches('[data-score-input]')) {
                return;
            }
            var row = input.closest('[data-gradebook-row]');
            var rows = editableRows();
            var rowIndex = rows.indexOf(row);
            var component = input.getAttribute('data-component');
            var rowInputs = scoreInputs(row);
            var inputIndex = rowInputs.indexOf(input);

            function focusCell(targetRowIndex, targetInputIndex) {
                if (targetRowIndex < 0 || targetRowIndex >= rows.length) {
                    return;
                }
                var targetInputs = scoreInputs(rows[targetRowIndex]);
                if (targetInputIndex < 0 || targetInputIndex >= targetInputs.length) {
                    return;
                }
                targetInputs[targetInputIndex].focus();
                if (typeof targetInputs[targetInputIndex].select === 'function') {
                    targetInputs[targetInputIndex].select();
                }
                event.preventDefault();
            }

            if (event.key === 'ArrowDown') {
                var below = rows[rowIndex + 1];
                if (below) {
                    focusCell(rowIndex + 1, scoreInputs(below).findIndex(function (el) {
                        return el.getAttribute('data-component') === component;
                    }));
                }
            } else if (event.key === 'ArrowUp') {
                var above = rows[rowIndex - 1];
                if (above) {
                    focusCell(rowIndex - 1, scoreInputs(above).findIndex(function (el) {
                        return el.getAttribute('data-component') === component;
                    }));
                }
            } else if (event.key === 'Enter') {
                if (inputIndex < rowInputs.length - 1) {
                    focusCell(rowIndex, inputIndex + 1);
                } else if (rowIndex < rows.length - 1) {
                    focusCell(rowIndex + 1, 0);
                }
            } else if (event.key === 'ArrowRight') {
                if (input.selectionStart === input.value.length && inputIndex < rowInputs.length - 1) {
                    focusCell(rowIndex, inputIndex + 1);
                }
            } else if (event.key === 'ArrowLeft') {
                if (input.selectionStart === 0 && inputIndex > 0) {
                    focusCell(rowIndex, inputIndex - 1);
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
            roundHalfUpOne: roundHalfUpOne,
            convertNormalized: convertNormalized,
            saveDraft: saveDraft,
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGradebook);
    } else {
        initGradebook();
    }
})();
