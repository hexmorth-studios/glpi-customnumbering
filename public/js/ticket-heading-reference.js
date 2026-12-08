/**
 * Custom Numbering — Ticket heading display only.
 *
 * Uses an existing server-provided custom reference.
 * Never changes GLPI IDs, links, forms or stored data.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
(() => {
    'use strict';

    // Only operate on supported native ITIL detail pages.
    const pages = [
        ['/front/ticket.form.php', 'Ticket'],
        ['/front/change.form.php', 'Change'],
        ['/front/problem.form.php', 'Problem']
    ];

    const expectedItemType = pages.find(
        ([path]) => location.pathname.endsWith(path)
    )?.[1] ?? null;

    if (expectedItemType === null) {
        return;
    }

    const markerSelector = '.cn-ticket-heading-data';
    const headingSelector =
        '#navigationheader h1.navigationheader-title';

    function applyTicketHeadingReference() {
        const markers = document.querySelectorAll(
            markerSelector
        );

        if (markers.length !== 1) {
            return false;
        }

        const ticketId = markers[0].dataset.cnTicketId;
        const reference = markers[0].dataset.cnReference;
        const markerItemType = markers[0].dataset.cnItemtype;

        if (
            markerItemType !== expectedItemType ||
            !ticketId ||
            !/^[1-9][0-9]*$/.test(ticketId) ||
            !reference ||
            reference.trim() === ''
        ) {
            return false;
        }

        const heading = document.querySelector(
            headingSelector
        );

        if (!heading) {
            return false;
        }

        // Preserve icons, status and other heading elements.
        // Replace only the final parenthesised GLPI ID.
        for (const node of heading.childNodes) {
            if (node.nodeType !== Node.TEXT_NODE) {
                continue;
            }

            const original = node.nodeValue;
            const match = original.match(
                /(\s*)\(([0-9]+)\)(\s*)$/u
            );

            if (!match || match[2] !== ticketId) {
                continue;
            }

            node.nodeValue =
                original.slice(0, match.index) +
                match[1] +
                '(' + reference + ')' +
                match[3];

            if (!heading.hasAttribute('title')) {
                heading.title = 'GLPI ID ' + ticketId;
            }
            return true;
        }

        return false;
    }

    // First attempt: heading and marker may already exist.
    if (applyTicketHeadingReference()) {
        return;
    }

    // GLPI may render the Ticket content after this script.
    // Watch for DOM insertion, then disconnect on success.
    const observer = new MutationObserver(() => {
        if (applyTicketHeadingReference()) {
            observer.disconnect();
        }
    });

    observer.observe(document.documentElement, {
        childList: true,
        subtree: true
    });

    // Also retry when the initial HTML document is ready.
    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            () => {
                if (applyTicketHeadingReference()) {
                    observer.disconnect();
                }
            },
            { once: true }
        );
    }

    // Do not leave an observer running indefinitely.
    window.setTimeout(() => {
        observer.disconnect();
    }, 20000);
})();
