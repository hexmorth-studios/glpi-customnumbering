/*
 * Custom Numbering — browser-only reference preview.
 * No network calls or data persistence.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(() => {
    'use strict';

    const root = document.getElementById('cn-config');
    if (!root) {
        return;
    }

    const prefixPattern = /^[\p{L}\p{N}._\/-]{0,32}$/u;
    const digitsPattern = /^(?:[1-9]|1[0-8])$/;
    const startPattern = /^[1-9][0-9]{0,17}$/;
    const glpiIdPattern = /^[1-9][0-9]*$/;

    function inRange(value, max) {
        return glpiIdPattern.test(value) &&
            (value.length < max.length ||
                (value.length === max.length && value <= max));
    }

    function update(panel) {
        const prefix = panel.querySelector('.cn-prefix').value;
        const digits = panel.querySelector('.cn-digits').value;
        const start = panel.querySelector('.cn-start').value;
        const minimumId = panel.querySelector('.cn-min-glpi-id').value;
        const enabled = panel.querySelector('.cn-enabled').checked;
        const locked = panel.dataset.cnLocked === '1';
        const next = panel.dataset.cnNext || '';
        const maximumId = panel.dataset.cnMaxId || '9223372036854775807';
        const referenceNumber = locked ? next : start;

        const preview = panel.querySelector('.cn-preview');
        const warning = panel.querySelector('.cn-warning');
        const state = panel.querySelector('.cn-state');

        let error = '';

        if (!prefixPattern.test(prefix)) {
            error = 'Prefix contains unsupported characters or exceeds 32 characters.';
        } else if (!digitsPattern.test(digits)) {
            error = 'Digits must be a number between 1 and 18.';
        } else if (!startPattern.test(start)) {
            error = 'Starting number must contain 1 to 18 digits and be positive.';
        } else if (!inRange(minimumId, maximumId)) {
            error = 'Start from GLPI ID must be a positive supported integer.';
        } else if (!startPattern.test(referenceNumber) ||
                   referenceNumber.length > Number(digits)) {
            error = locked
                ? 'Next reference exceeds the configured width.'
                : 'Initial sequence number does not fit the selected width.';
        }

        warning.textContent = error;
        warning.hidden = error === '';

        preview.textContent = error
            ? 'Invalid reference'
            : prefix + referenceNumber.padStart(Number(digits), '0');

        state.textContent = locked
            ? (enabled ? 'Enabled — settings locked' : 'Disabled — settings locked')
            : (enabled ? 'Enabled — setup editable' : 'Disabled — setup editable');
    }

    const panels = root.querySelectorAll('.cn-panel');

    panels.forEach(update);

    function handleEdit(event) {
        const panel = event.target.closest('.cn-panel');
        if (panel && root.contains(panel)) {
            update(panel);
        }
    }

    root.addEventListener('input', handleEdit);
    root.addEventListener('change', handleEdit);
})();
