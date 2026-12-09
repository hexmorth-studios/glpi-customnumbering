/* SPDX-License-Identifier: GPL-3.0-or-later */
(() => {
    'use strict';

    const root = document.getElementById('cn-admin');
    if (!root) {
        return;
    }

    const audit = root.querySelector('.cn-audit-filters');
    if (audit) {
        const loading = audit.querySelector('#cn-audit-loading');
        audit.addEventListener('submit', () => { loading.hidden = false; });
        window.addEventListener('pageshow', () => { loading.hidden = true; });
    }

    const form = root.querySelector('.cn-settings[data-locked="0"][data-available="1"]');
    if (!form) {
        return;
    }

    const { prefix, digits, start_number: start, min_glpi_id: minimum, numbering_mode: mode, enabled } = form.elements;
    const seriesProposal = form.dataset.seriesProposal === '1';
    const next = form.dataset.savedNext;
    const savedStart = form.dataset.savedStart;
    const maxId = form.dataset.maxId;
    const modeHelp = form.querySelector('#cn-mode-help');
    const preview = form.querySelector('#cn-draft-preview');
    const warning = form.querySelector('#cn-preview-warning');
    const state = form.querySelector('#cn-draft-state');

    function update() {
        const isAdvanced = mode.value === 'advanced';
        minimum.readOnly = !isAdvanced;
        const help = mode.selectedOptions[0]?.dataset.help || 'Choose a mode to see its eligibility rules.';
        if (modeHelp.textContent !== help) {
            modeHelp.textContent = help;
        }

        const width = Number(digits.value);
        const editedStart = start.value !== savedStart;
        const number = seriesProposal || editedStart ? start.value : next;
        const id = minimum.value;
        let error = '';
        if (!mode.value) {
            error = 'Select a numbering mode.';
        } else if (!/^[\p{L}\p{N}._\/-]{0,32}$/u.test(prefix.value)) {
            error = 'Enter a valid prefix of up to 32 characters.';
        } else if (!/^(?:[1-9]|1[0-8])$/.test(digits.value)) {
            error = 'Enter a width from 1 to 18.';
        } else if (!/^[1-9][0-9]{0,17}$/.test(start.value) || start.value.length > width) {
            error = 'Enter an initial number that fits the selected width.';
        } else if (isAdvanced && (!/^[1-9][0-9]*$/.test(id) || id.length > maxId.length ||
            (id.length === maxId.length && id > maxId))) {
            error = 'Enter a positive supported native GLPI ID.';
        } else if (!seriesProposal && editedStart && next !== savedStart) {
            error = 'The initial number cannot change after the counter has advanced.';
        } else if (number.length > width) {
            error = 'The saved counter exceeds the selected width.';
        }

        const reference = error ? 'Invalid draft' : prefix.value + number.padStart(width, '0');
        if (preview.textContent !== reference) {
            preview.textContent = reference;
        }
        preview.classList.toggle('cn-reference-invalid', Boolean(error));
        if (warning.textContent !== error) {
            warning.textContent = error;
        }
        warning.hidden = !error;
        const isEnabled = seriesProposal ? form.dataset.enabled === '1' : enabled.checked;
        const status = isEnabled ? 'Preview only' : 'Preview only · numbering disabled';
        if (state.textContent !== status) {
            state.textContent = status;
        }
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
})();
