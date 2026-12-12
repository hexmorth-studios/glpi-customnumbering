#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""Measure GLPI list and administration routes on the private benchmark server."""

import argparse
import json
import os
from pathlib import Path
import runpy
import subprocess
from time import perf_counter_ns
from urllib.parse import urlencode

FIXTURES = Path(__file__).resolve().parents[1]
m4 = runpy.run_path(str(FIXTURES / 'm4' / 'http-checks.py'))
sorting = runpy.run_path(str(FIXTURES / 'm4' / 'sorting-http.py'))
CONFIG = m4['config']
PAGE_SIZE = sorting['PAGE_SIZE']


def measure(label, request, validate):
    payloads = []
    for attempt in range(4):
        started = perf_counter_ns()
        response = request()
        elapsed_ms = (perf_counter_ns() - started) / 1e6
        value = validate(response)
        payloads.append(value)
        print(json.dumps({'event': 'http', 'label': label, 'sample': attempt + 1,
                          'ms': elapsed_ms, 'bytes': len(response[2].encode())}), flush=True)
    return payloads[-1]


def ticket_path(field, direction, start=0, query=None):
    criteria = {'criteria[0][field]': '1', 'criteria[0][searchtype]': 'contains', 'criteria[0][value]': 'M6B'}
    if query is not None:
        name, operator, value = query
        criteria |= {'criteria[1][field]': name, 'criteria[1][searchtype]': operator,
                     'criteria[1][value]': value, 'criteria[1][link]': 'AND'}
    return '/front/ticket.php?' + urlencode(criteria | {
        'reset': 'reset', 'sort[]': field, 'order[]': direction, 'glpilist_limit': PAGE_SIZE, 'start': start,
    })


def rows(response):
    if response[0] != 200 or 'An error occurred during the search' in response[2]:
        raise RuntimeError('Native ticket result failed.')
    parsed = sorting['Results'](response[2]).rows
    for row in parsed:
        row['2'] = ''.join(row['2'].split())
    if not parsed or any(not row.get('link', '').endswith('id=' + row['2']) for row in parsed):
        raise RuntimeError('Ticket results or native identity links are unavailable.')
    return parsed


def assert_text(*markers):
    def validate(response):
        if response[0] != 200 or any(marker not in response[2] for marker in markers):
            raise RuntimeError('Expected protected GLPI view was not rendered.')
        return response[2]
    return validate


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--port', type=int, required=True)
    parser.add_argument('--seed', type=int, choices=(100, 10_000, 100_000), required=True)
    parser.add_argument('--stage', choices=('lists', 'history', 'cold', 'reset-limit'), required=True)
    args = parser.parse_args()
    root = Path(os.environ['GLPI_CUSTOMNUMBERING_M6B_ROOT']).resolve()
    runtime = root.parent
    if not (runtime / 'run' / 'db.sock').is_socket():
        raise RuntimeError('Missing private benchmark runtime.')
    launch = runtime / 'php'
    workload = Path(__file__).with_name('workload.php')
    password_path = runtime / 'run' / 'http-password'
    password = password_path.read_text(encoding='utf-8')
    base = 'http://127.0.0.1:' + str(args.port)
    if args.stage == 'lists':
        subprocess.run([launch, workload, 'columns-native'], check=True, timeout=30)
        admin = m4['login'](base, 'admin', password)
        native = measure('native-sort-without-reference-column',
                         lambda: admin.request(ticket_path('2', 'DESC')), rows)
        if any('950001' in row for row in native):
            raise RuntimeError('Native baseline unexpectedly contains the reference column.')
        subprocess.run([launch, workload, 'columns-reference'], check=True, timeout=30)
        admin = m4['login'](base, 'admin', password)
        with_ref = measure('native-sort-with-reference-column',
                           lambda: admin.request(ticket_path('2', 'DESC')), rows)
        if [row['2'] for row in with_ref] != [row['2'] for row in native] or not all('950001' in row for row in with_ref):
            raise RuntimeError('Enabling the reference column changed native sorting or failed to render.')

        for direction in ('ASC', 'DESC'):
            page = measure('reference-sort-mixed-' + direction,
                           lambda: admin.request(ticket_path('950001', direction)), rows)
            refs = [row['950001'] for row in page if row['950001'] != row['2']]
            if not refs or refs != sorted(refs, reverse=direction == 'DESC'):
                raise RuntimeError('Native custom reference sort returned the wrong order.')
        start = ((int(args.seed * .65) // PAGE_SIZE) - 1) * PAGE_SIZE
        deep = measure('reference-sort-deep-page',
                       lambda: admin.request(ticket_path('950001', 'ASC', start)), rows)
        if any(row['950001'] != row['2'] for row in deep):
            raise RuntimeError('Deep reference page did not preserve native numeric fallbacks.')
        mixed = measure('reference-sort-prefix-boundary', lambda: admin.request(
            ticket_path('950001', 'ASC', int(args.seed * .12) - 5)), rows)
        if {row['950001'].split('-')[2] for row in mixed} != {'incident', 'request'}:
            raise RuntimeError('Reference sort did not return both numbering series at their boundary.')
        exact = measure('native-id-fallback-filter', lambda: admin.request(
            ticket_path('950001', 'ASC', query=('2', 'equals', deep[0]['2']))), rows)
        if len(exact) != 1 or exact[0]['950001'] != deep[0]['2']:
            raise RuntimeError('Filter by native ID lost the numeric fallback.')
        filtered = measure('reference-filter-and-sort', lambda: admin.request(
            ticket_path('950001', 'ASC', query=('950001', 'contains', 'M6B-SEED-incident-'))), rows)
        if any('M6B-SEED-incident-' not in row['950001'] for row in filtered):
            raise RuntimeError('Native reference filter returned rows outside the criterion.')
    elif args.stage == 'reset-limit':
        admin = m4['login'](base, 'admin', password)
        valid = m4['reset_draft']('request', {'request': ('M6BR1-HTTP-REQ-', 7, 1)})
        page = m4['prepare'](admin, valid)
        known_intent = m4['Fields'](page[2]).inputs['intent']['value']
        for scopes in (
            {'incident': ('M6BR1-HTTP-INC-', 7, 1)},
            {kind: (f'M6BR1-HTTP-{kind}-', 7, 1) for kind in ('incident', 'request', 'change', 'problem')},
        ):
            proposed = m4['reset_draft']('incident', scopes) | {'limit': '1000000', 'affected_count': '1'}
            response = m4['prepare'](admin, proposed)
            assert_text('9,500-record limit', 'protects GLPI availability', 'maintenance window')(response)
            if 'intent' in m4['Fields'](response[2]).inputs:
                raise RuntimeError('An oversized review exposed a confirmation intent.')
            forged = admin.request(m4['series'], {
                'action': 'confirm', 'intent': known_intent, 'acknowledge': '1',
            }, referer=m4['series'])
            if forged[0] != 403:
                raise RuntimeError('Direct confirmation after rejection was accepted.')
            print(f'PASS: {proposed["scope"]} oversized direct submission and confirmation rejected.', flush=True)
    elif args.stage == 'cold':
        admin = m4['login'](base, 'admin', password)
        measure('reference-sort-after-db-restart', lambda: admin.request(ticket_path('950001', 'ASC')), rows)
    else:
        admin = m4['login'](base, 'admin', password)
        measure('operations-page', lambda: admin.request(CONFIG + '?tab=operations&type=incident'),
                assert_text('Operations', 'Historical Numbering'))
        measure('audit-page', lambda: admin.request(CONFIG + '?tab=audit'), assert_text('Audit Logs'))
        measure('audit-page-filtered', lambda: admin.request(
            CONFIG + '?tab=audit&record_type=incident&action=historical_batch'), assert_text('Audit Logs'))
        proposal = m4['reset_draft']('incident', {
            record_type: (f'M6B-HTTP-{record_type}-', 7, 1)
            for record_type in ('incident', 'request', 'change', 'problem')
        })
        review = measure('reset-mapping-http-first', lambda: m4['prepare'](admin, proposal),
                         assert_text('Review Reset Numbering', 'Next mappings'))
        links = m4['Fields'](review).links
        next_page = next(link for link in links if 'review=1' in link and 'page=2' in link)
        page = measure('reset-mapping-http-second', lambda: admin.request(next_page),
                       assert_text('Review Reset Numbering', 'Previous mappings'))
        intent = m4['Fields'](page).inputs['intent']['value']
        direct = admin.request(m4['series'], {'action': 'confirm', 'intent': intent}, referer=m4['series'])
        if direct[0] != 403:
            raise RuntimeError('A reset can be confirmed without acknowledgement.')
        focus = admin.request(m4['series'], {'action': 'confirm', 'intent': intent, 'acknowledge': '1'}, referer=m4['series'])
        if m4['location'](focus) != m4['prompt']:
            raise RuntimeError('The prepared reset did not require fresh native verification.')
        admin.request(m4['series'])
        print('PASS: Acknowledgement and fresh native password verification protect the reviewed reset.', flush=True)


if __name__ == '__main__':
    main()
