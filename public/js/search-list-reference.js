/*
 * Present references in GLPI's native ID column when the plugin reference
 * search option is present. Keep both search options and native ID sorting.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(() => {
    'use strict';

    const pages = [
        ['/front/ticket.php', '/front/ticket.form.php'],
        ['/front/change.php', '/front/change.form.php'],
        ['/front/problem.php', '/front/problem.form.php']
    ];
    const page = pages.find(([path]) => location.pathname.endsWith(path));
    if (!page) {
        return;
    }

    const detailPath = page[1];
    const idSelector = 'td[data-searchopt-content-id="2"]';
    const referenceSelector = 'td[data-searchopt-content-id="950001"]';
    const nativeIds = new WeakMap();
    const nativeIdPattern = /^[1-9][0-9]*$/;

    function displayedId(cell) {
        const span = cell?.querySelector('span.text-nowrap');
        const text = span?.firstChild;
        return text?.nodeType === Node.TEXT_NODE && text === span.lastChild ? text : null;
    }

    function linkedId(row) {
        const link = row.querySelector('td[data-searchopt-content-id="1"] a[href]');
        if (!link) {
            return '';
        }

        const url = new URL(link.href, document.baseURI);
        return url.origin === location.origin && url.pathname.endsWith(detailPath)
            ? url.searchParams.get('id') ?? ''
            : '';
    }

    function headerText(header) {
        return [...header.childNodes].find(node => node.nodeType === Node.TEXT_NODE && node.data.trim());
    }

    function applyToTable(table) {
        const referenceHeader = table.querySelector('thead th[data-searchopt-id="950001"]');
        if (!referenceHeader) {
            return;
        }

        const idHeader = table.querySelector('thead th[data-searchopt-id="2"]');
        const idLabel = idHeader && headerText(idHeader);
        // GLPI prepends its translated plugin group to the configured label.
        const referenceLabel = headerText(referenceHeader)?.data.trim().split(' - ').slice(1).join(' - ');
        const rows = [];

        for (const cell of table.querySelectorAll(referenceSelector)) {
            const row = cell.closest('tr');
            const idText = displayedId(row.querySelector(idSelector));
            const id = (idText && (nativeIds.get(idText) ?? idText.data.trim())) || linkedId(row);
            const reference = cell.querySelector('.cn-native-id-fallback') ? '' : cell.textContent.trim();
            rows.push({ cell, idText, id, reference });
        }

        if (idLabel && referenceLabel && rows.length && rows.every(
            ({ idText, id }) => idText && nativeIdPattern.test(id)
        )) {
            for (const { cell, idText, id, reference } of rows) {
                nativeIds.set(idText, id);
                const display = reference || id;
                if (idText.data !== display) {
                    idText.data = display;
                }
                cell.hidden = true;
            }
            if (idLabel.data.trim() !== referenceLabel) {
                idLabel.data = referenceLabel + ' ';
                idHeader.title = 'Sort by native GLPI ID';
            }
            referenceHeader.hidden = true;
            return;
        }

        // Preserve an independently displayed reference column when the ID
        // column is absent. Derive its numeric fallback from the native link.
        for (const { cell, id, reference } of rows) {
            if (!reference && nativeIdPattern.test(id) && !cell.querySelector('.cn-native-id-fallback')) {
                const fallback = document.createElement('span');
                fallback.className = 'cn-native-id-fallback';
                fallback.textContent = id;
                cell.replaceChildren(fallback);
            }
        }
    }

    function apply() {
        document.querySelectorAll('table.search-results').forEach(applyToTable);
    }

    let scheduled = false;
    const observer = new MutationObserver(() => {
        if (!scheduled) {
            scheduled = true;
            window.requestAnimationFrame(() => {
                scheduled = false;
                apply();
            });
        }
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('DOMContentLoaded', apply, { once: true });
    apply();
})();
