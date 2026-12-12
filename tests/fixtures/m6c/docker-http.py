#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""Exercise the candidate over native HTTP in the dedicated Docker fixture."""

import argparse
import json
from pathlib import Path
import runpy


FIXTURES = Path(__file__).resolve().parents[1]
m4 = runpy.run_path(str(FIXTURES / 'm4' / 'http-checks.py'))
m5 = runpy.run_path(str(FIXTURES / 'm5' / 'http-checks.py'))
sorting = runpy.run_path(str(FIXTURES / 'm4' / 'sorting-http.py'))
check, fields, config, series = (m4[key] for key in ('check', 'Fields', 'config', 'series'))


def confirm(admin, challenge, password):
    response = m4['replay'](admin, m4['receipt'](admin, challenge, password))
    check(response[0] in (302, 303) and m4['location'](response) == config,
          'Verified operation returned to plugin administration')
    check(m4['replay'](admin, challenge)[0] == 403, 'A used intent could not be replayed')


def display(admin):
    for kind, record_type in [('Ticket', 'incident'), ('Ticket', 'request'), ('Change', 'change'), ('Problem', 'problem')]:
        rows = sorting['request'](admin, kind, 'CN-M4-001 Sort fixture ' + record_type, '950001', 'ASC')
        check(bool(rows) and all(row.get('950001', '').startswith(f'R4-{record_type}-')
                                 and row['link'].endswith('id=' + row['2']) for row in rows),
              f'{record_type} references appear in native GLPI search with native ID links')


def operations(base, admin, passwords):
    observer = m4['login'](base, 'observer', passwords['observer'])
    draft = m4['reset_draft']('problem', {'problem': ('R4-reset-problem-', 6, 1)})
    check(observer.request(series, draft, referer=series)[0] == 403, 'Observer cannot submit a reset')
    check(admin.request(series, draft, referer=series, site='cross-site')[0] == 403,
          'Cross-site reset rejected before preview')
    confirm(admin, m4['begin'](admin, draft), passwords['admin'])
    draft = m4['draft'](m4['start'], 'request', 'R4-next-request-', 1)
    confirm(admin, m4['begin'](admin, draft), passwords['admin'])

    page = m5['preview'](admin, 'change')
    confirm(admin, m5['confirmation'](admin, 'change', page), passwords['admin'])
    for tab, marker in [('audit', 'Reset Numbering'), ('operations', 'Historical Numbering')]:
        response = admin.request(config + '?tab=' + tab)
        check(response[0] == 200 and marker in response[2], 'Native ' + tab + ' view rendered')


def boundary(admin):
    for types in (('incident',), ('incident', 'request', 'change', 'problem')):
        good = m4['reset_draft']('request', {'request': ('R4-rejection-proof-', 6, 1)})
        intent = fields(m4['prepare'](admin, good)[2]).inputs['intent']['value']
        draft = m4['reset_draft']('incident', {kind: (f'R4-limit-{kind}-', 6, 1) for kind in types})
        response = m4['prepare'](admin, draft | {'limit': '1000000', 'affected_count': '1'})
        check(response[0] == 200 and '9,500-record limit' in response[2] and 'intent' not in fields(response[2]).inputs,
              f'Oversized {draft["scope"]} preview rejected without a confirmation token')
        check(admin.request(series, {'action': 'confirm', 'intent': intent, 'acknowledge': '1'}, referer=series)[0] == 403,
              'Direct confirmation after oversized preview rejected')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('stage', choices=('display', 'operations', 'boundary'))
    parser.add_argument('--port', type=int, required=True)
    parser.add_argument('--passwords', type=Path, required=True)
    args = parser.parse_args()
    passwords = json.loads(args.passwords.read_text())
    base = f'http://127.0.0.1:{args.port}'
    admin = m4['login'](base, 'admin', passwords['admin'])
    if args.stage == 'display':
        display(admin)
    elif args.stage == 'operations':
        operations(base, admin, passwords)
    else:
        boundary(admin)


if __name__ == '__main__':
    main()
