/**
 * Custom Numbering — native GLPI search-list presentation.
 *
 * Replaces visible numeric ID text only when the corresponding
 * custom-reference search option is present.
 *
 * Preserves native IDs, links, sorting and backend data.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(() => {
    'use strict';

    const pages = [
        ['/front/ticket.php', 'Ticket #', '/front/ticket.form.php'],
        ['/front/change.php', 'Change #', '/front/change.form.php'],
        ['/front/problem.php', 'Problem #', '/front/problem.form.php']
    ];

    const page = pages.find(
        ([path]) => location.pathname.endsWith(path)
    );

    if (!page) {
        return;
    }

    const [, label, detailPath] = page;

    const idSelector = 'td[data-searchopt-content-id="2"]';
    const refSelector = 'td[data-searchopt-content-id="950001"]';
    const titleSelector =
        'td[data-searchopt-content-id="1"] a[href]';

    function findHeaderLabel(header, configuredLabel) {
        const walker = document.createTreeWalker(
            header,
            NodeFilter.SHOW_TEXT
        );

        let node;

        while ((node = walker.nextNode())) {
            const text = node.nodeValue.trim();

            if (
                text === 'ID' ||
                text === label ||
                text === configuredLabel
            ) {
                return node;
            }
        }

        return null;
    }

    function updateTable(table) {
        const headerRow = table.querySelector('thead tr');
        const rows = [...table.querySelectorAll('tbody tr')];

        if (!headerRow || rows.length === 0) {
            return;
        }

        const sample = rows.find(
            row => row.querySelector(idSelector) &&
                row.querySelector(refSelector)
        );

        if (!sample) {
            return;
        }

        const sampleCells = [...sample.children];
        const headers = [...headerRow.children];

        const idIndex = sampleCells.findIndex(
            cell => cell.dataset.searchoptContentId === '2'
        );

        const refIndex = sampleCells.findIndex(
            cell => cell.dataset.searchoptContentId === '950001'
        );

        if (
            idIndex < 0 ||
            refIndex < 0 ||
            !headers[idIndex] ||
            !headers[refIndex] ||
            idIndex === refIndex
        ) {
            return;
        }

        const refHeader = headers[refIndex];

        // The GLPI plugin-search header contains the configured
        // column name, preceded by its translated group label.
        const rawLabel = [...refHeader.childNodes]
            .filter(node => node.nodeType === Node.TEXT_NODE)
            .map(node => node.nodeValue)
            .join(' ')
            .replace(/\s+/g, ' ')
            .trim();

        const separator = ' - ';
        const position = rawLabel.indexOf(separator);

        if (position < 1) {
            return;
        }

        const configuredLabel = rawLabel
            .slice(position + separator.length)
            .trim();

        // Match the plugin's existing plain-text label policy.
        if (
            !/^[\p{L}\p{N}][\p{L}\p{N} ._#\/()&+\-:]{0,39}$/u
                .test(configuredLabel)
        ) {
            return;
        }

        const labelNode = findHeaderLabel(
            headers[idIndex],
            configuredLabel
        );

        if (!labelNode) {
            return;
        }

        const validated = [];

        for (const row of rows) {
            const idCell = row.querySelector(idSelector);
            const refCell = row.querySelector(refSelector);

            // Ignore non-record rows, but fail closed if a
            // partially rendered record row is encountered.
            if (!idCell && !refCell) {
                continue;
            }

            if (!idCell || !refCell) {
                return;
            }

            const idSpan = idCell.querySelector('span.text-nowrap');
            const titleLink = row.querySelector(titleSelector);

            if (!idSpan || !titleLink) {
                return;
            }

            let url;

            try {
                url = new URL(
                    titleLink.getAttribute('href'),
                    document.baseURI
                );
            } catch {
                return;
            }

            const nativeId = url.searchParams.get('id');

            if (
                url.origin !== location.origin ||
                !url.pathname.endsWith(detailPath) ||
                !nativeId ||
                !/^[1-9][0-9]*$/.test(nativeId)
            ) {
                return;
            }

            const reference = refCell.textContent.trim();
            const current = idSpan.textContent.trim();

            // Accept only an untouched numeric ID or a value
            // previously set by this display transformation.
            if (
                current !== nativeId &&
                (reference === '' || current !== reference)
            ) {
                return;
            }

            validated.push({
                idSpan,
                refCell,
                nativeId,
                reference
            });
        }

        if (validated.length === 0) {
            return;
        }

        // All record rows have passed validation.
        for (const item of validated) {
            const desired = item.reference || item.nativeId;

            if (item.idSpan.textContent.trim() !== desired) {
                item.idSpan.textContent = desired;
            }

            if (
                item.refCell.style.getPropertyValue('display') !==
                'none'
            ) {
                item.refCell.style.setProperty(
                    'display', 'none', 'important'
                );
            }
        }

        if (labelNode.nodeValue.trim() !== configuredLabel) {
            labelNode.nodeValue = configuredLabel;
        }

        if (
            refHeader.style.getPropertyValue('display') !==
            'none'
        ) {
            refHeader.style.setProperty(
                'display', 'none', 'important'
            );
        }
    }

    function apply() {
        document.querySelectorAll('table.search-results')
            .forEach(updateTable);
    }

    // GLPI may replace search rows after filtering, sorting
    // or pagination. Reapply at most once per animation frame.
    let scheduled = false;

    const observer = new MutationObserver(() => {
        if (scheduled) {
            return;
        }

        scheduled = true;

        window.requestAnimationFrame(() => {
            scheduled = false;
            apply();
        });
    });

    if (document.documentElement) {
        observer.observe(document.documentElement, {
            childList: true,
            subtree: true
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            apply,
            { once: true }
        );
    }

    apply();
})();
