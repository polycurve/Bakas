/*
 * BAKAS structured formula editor.
 *
 * Progressive enhancement for the instructor formula forms: component rows
 * (code / label / maximum score / weight %) are serialized into the hidden
 * `definition_json` field the server already validates
 * (App\Support\Grades\FormulaEngine). Without JavaScript, a plain JSON
 * textarea fallback (rendered inside <noscript>) is submitted instead.
 * Client-side weight checking is advisory only — the server re-validates.
 */
(function () {
    'use strict';

    function buildDefinition(rows) {
        var components = [];
        (rows || []).forEach(function (row) {
            var code = String(row.code || '').trim();
            var label = String(row.label || '').trim();
            var maximum = String(row.maximum_score || '').trim();
            var weight = String(row.weight_percent || '').trim();
            if (!code && !label && !maximum && !weight) {
                return;
            }
            components.push({
                code: code,
                label: label,
                maximum_score: maximum,
                weight_percent: weight,
            });
        });
        return {
            formula_type: 'WEIGHTED_COMPONENTS',
            components: components,
        };
    }

    // Sum weights in integer hundredths to avoid float drift (30.00 style).
    function weightTotalHundredths(rows) {
        var total = 0;
        (rows || []).forEach(function (row) {
            var value = parseFloat(row.weight_percent);
            if (isFinite(value)) {
                total += Math.round(value * 100);
            }
        });
        return total;
    }

    function readRows(form) {
        return Array.prototype.map.call(
            form.querySelectorAll('[data-component-row]'),
            function (row) {
                function field(name) {
                    var input = row.querySelector('[data-field="' + name + '"]');
                    return input ? input.value : '';
                }
                return {
                    code: field('code'),
                    label: field('label'),
                    maximum_score: field('maximum_score'),
                    weight_percent: field('weight_percent'),
                };
            }
        );
    }

    function syncForm(form) {
        var rows = readRows(form);
        var definition = buildDefinition(rows);
        var hidden = form.querySelector('input[name="definition_json"]');
        if (hidden) {
            hidden.value = JSON.stringify(definition);
        }
        var preview = form.querySelector('[data-formula-preview]');
        if (preview) {
            preview.textContent = JSON.stringify(definition, null, 2);
        }
        var total = weightTotalHundredths(rows);
        var totalEl = form.querySelector('[data-weight-total]');
        if (totalEl) {
            totalEl.textContent = 'Total weight: ' + (total / 100).toFixed(2) + '%'
                + (total === 10000 ? ' (ready)' : ' — must equal 100.00%');
        }
        return total;
    }

    function renumber(form) {
        form.querySelectorAll('[data-component-row]').forEach(function (row, index) {
            var legend = row.querySelector('legend');
            if (legend) {
                legend.textContent = 'Component ' + (index + 1);
            }
        });
    }

    function initForm(form) {
        var rowsContainer = form.querySelector('[data-formula-rows]');
        if (!rowsContainer) {
            return;
        }

        form.addEventListener('input', function () { syncForm(form); });
        form.addEventListener('change', function () { syncForm(form); });

        var addButton = form.querySelector('[data-add-component]');
        if (addButton) {
            addButton.addEventListener('click', function () {
                var firstRow = rowsContainer.querySelector('[data-component-row]');
                if (!firstRow) {
                    return;
                }
                var clone = firstRow.cloneNode(true);
                clone.querySelectorAll('input').forEach(function (input) {
                    input.value = '';
                });
                rowsContainer.appendChild(clone);
                var firstInput = clone.querySelector('input');
                if (firstInput) {
                    firstInput.focus();
                }
                renumber(form);
                syncForm(form);
            });
        }

        rowsContainer.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-remove-component]');
            if (!remove) {
                return;
            }
            var rows = rowsContainer.querySelectorAll('[data-component-row]');
            if (rows.length <= 1) {
                return;
            }
            var rowEl = remove.closest('[data-component-row]');
            if (rowEl) {
                rowEl.remove();
            }
            renumber(form);
            syncForm(form);
        });

        form.addEventListener('submit', function (event) {
            var total = syncForm(form);
            if (total !== 10000) {
                event.preventDefault();
                var totalEl = form.querySelector('[data-weight-total]');
                if (totalEl) {
                    totalEl.textContent = 'Total weight: ' + (total / 100).toFixed(2)
                        + '% — component weights must total exactly 100.00% before saving.';
                    totalEl.focus && totalEl.focus();
                }
            }
        });

        syncForm(form);
    }

    function init() {
        document.querySelectorAll('form[data-formula-editor]').forEach(initForm);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.BakasFormula = {
        buildDefinition: buildDefinition,
        weightTotalHundredths: weightTotalHundredths,
        readRows: readRows,
        syncForm: syncForm,
    };
})();
