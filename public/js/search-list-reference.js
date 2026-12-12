/*
 * Put GLPI's sortable reference column in the native ID column's position.
 * GLPI controls the search criteria, result order and pagination.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(() => {
    'use strict';

    const pages = ['/front/ticket.php', '/front/change.php', '/front/problem.php'];
    if (!pages.some(path => location.pathname.endsWith(path))) {
        return;
    }

    const normalizedHeaders = new WeakSet();
    const referenceCell = 'td[data-searchopt-content-id="950001"]';
    const idCell = 'td[data-searchopt-content-id="2"]';

    function moveToIdPosition(reference, nativeId) {
        if (nativeId && !nativeId.hidden) {
            // Move the original node so GLPI keeps the reference option and sort indicator.
            nativeId.before(reference);
            nativeId.hidden = true;
        }
    }

    function applyToTable(table) {
        const referenceHeader = table.querySelector('thead th[data-searchopt-id="950001"]');
        const nativeHeader = table.querySelector('thead th[data-searchopt-id="2"]');
        if (!referenceHeader || table.querySelector('.cn-reference-preference-removed')) {
            if (referenceHeader) {
                referenceHeader.hidden = true;
                table.querySelectorAll(referenceCell).forEach(cell => { cell.hidden = true; });
            }

            // The modal refresh can keep the old sort in the live GLPI table instance.
            // Synchronize it with the server's replacement before another AJAX request.
            const view = window.jQuery?.(table.closest('.ajax-container')).data('js_class')?.getView();
            if (view?.sort_state?.sort.some(id => String(id) === '950001')) {
                view.setSortStateFromColumns();
            }
            return;
        }

        if (!normalizedHeaders.has(referenceHeader)) {
            const label = [...referenceHeader.childNodes].find(node => node.nodeType === Node.TEXT_NODE && node.data.trim());
            const groupSeparator = label?.data.indexOf(' - ') ?? -1;
            if (groupSeparator !== -1) {
                label.data = label.data.slice(groupSeparator + 3).trim() + ' ';
            }
            normalizedHeaders.add(referenceHeader);
        }

        if (!table.querySelector(referenceCell)) {
            return;
        }
        moveToIdPosition(referenceHeader, nativeHeader);
        for (const reference of table.querySelectorAll(referenceCell)) {
            moveToIdPosition(reference, reference.closest('tr').querySelector(idCell));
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
