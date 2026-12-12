#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""Verify M4 against a temporary database copy within the isolated M3 fixture."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import runpy
import select
import subprocess
from time import monotonic, sleep
from urllib.parse import urlencode, urlsplit

m3 = runpy.run_path(str(Path(__file__).resolve().parents[1] / 'm3' / 'http-checks.py'))
check, Fields, login, config = (m3[name] for name in ('check', 'Fields', 'login', 'PAGE'))
series = '/plugins/customnumbering/front/series.php'
prompt, verify = '/ReAuth/Prompt', '/ReAuth/Verify'
reset, start = 'reset_numbering', 'start_new_series'
state_cmd = [
    'docker', 'exec', '-i', '-u', 'www-data', '-e', 'GLPI_CUSTOMNUMBERING_M4=ALLOW_COPY', 'cn-m3-app',
    'php', '-d', 'auto_prepend_file=/tmp/cn-m4-copy/prepend.php',
    '/tmp/cn-m4-copy/plugins/customnumbering/tests/fixtures/m4/state.php',
]


def state(*args, data=None):
    return subprocess.run(state_cmd + list(args), input=data, check=True, text=True, capture_output=True).stdout


def snapshot():
    return json.loads(state('snapshot'))


def location(response):
    return urlsplit(response[1].get('Location', '')).path


def edit(action, kind):
    return series + '?' + urlencode({'operation': action, 'type': kind})


def draft(action, kind, prefix, number, **changes):
    return {
        'action': 'prepare', 'operation': action, 'record_type': kind, 'prefix': prefix,
        'digits': '6', 'start_number': str(number), 'numbering_mode': 'new_only',
        'reason': 'Synthetic M4 verification',
    } | changes


def prepare(client, proposal):
    return client.request(series, proposal, referer=edit(proposal['operation'], proposal['record_type']))


def begin(client, proposal):
    response = prepare(client, proposal)
    fields = Fields(response[2]).inputs
    markers = ('Review Reset Numbering', 'Next available reference') if proposal['operation'] == reset else (
        'Current configuration', 'Proposed configuration', 'Next reference preview')
    check(response[0] == 200 and all(marker in response[2] for marker in markers)
          and 'intent' in fields and 'user_input' not in fields,
          'Review compares configurations and previews without password entry')
    confirm = {'action': 'confirm', 'intent': fields['intent']['value'], 'acknowledge': '1'}
    check(location(client.request(series, confirm, referer=series)) == prompt,
          'Acknowledged review requires fresh native password confirmation')
    response = client.request(prompt)
    challenge = Fields(response[2]).inputs.get('cn_series_challenge', {}).get('value')
    check(response[0] == 200 and challenge == confirm['intent'], 'Native password prompt carries the matching challenge')
    return confirm


def receipt(client, confirmation, password):
    response = client.request(verify, {
        'user_input': password, 'cn_series_challenge': confirmation['intent'],
    }, referer=prompt)
    fields = Fields(response[2]).inputs
    check(response[0] == 200 and 'redirect-form' in response[2] and 'user_input' not in fields
          and fields.get('intent', {}).get('value') == confirmation['intent'],
          'GLPI verifies the password and replays only operation metadata')
    return {key: item.get('value', '') for key, item in fields.items()}


def replay(client, data):
    return client.request(series, data, referer=verify)


def selected(rows, kind):
    return next(row for row in rows if row['record_type'] == kind)


def worker(*args):
    process = subprocess.Popen(state_cmd + list(args), stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    try:
        if not select.select([process.stdout], [], [], 10)[0]:
            raise RuntimeError('Fixture worker did not reach the sequence lock.')
        ready = json.loads(process.stdout.readline())
        assert ready['ready']
        return process, ready['reference']
    except BaseException:
        process.communicate(timeout=10)
        raise


def release(process):
    process.communicate('commit\n', timeout=10)
    assert process.returncode == 0


def reset_draft(kind, setups):
    scope = 'selected' if len(setups) == 1 else 'all'
    fields = {
        f'proposed[{record_type}][{field}]': str(value)
        for record_type, setup in setups.items()
        for field, value in zip(('prefix', 'digits', 'start_number'), setup)
    }
    return {'action': 'prepare', 'operation': reset, 'record_type': kind,
            'scope': scope, 'reason': 'Synthetic M4-R1 verification'} | fields


def wait_for(action):
    deadline = monotonic() + 6
    while monotonic() < deadline:
        if state(action).strip() == '1':
            return True
        sleep(0.05)
    return False


def assert_rejected(admin, proposal, message, scenario):
    before = snapshot()
    response = prepare(admin, proposal)
    check(response[0] == 200 and message in response[2] and 'intent' not in Fields(response[2]).inputs
          and snapshot() == before, scenario)


def eligible(state_snapshot, kind):
    table = {'incident': 'glpi_tickets', 'request': 'glpi_tickets',
             'change': 'glpi_changes', 'problem': 'glpi_problems'}[kind]
    return [row['id'] for row in state_snapshot[table] if not row['is_deleted']
            and (table != 'glpi_tickets' or row['type'] == (1 if kind == 'incident' else 2))]


def references(state_snapshot, kind):
    return {row['items_id']: row for row in state_snapshot['references'] if row['record_type'] == kind}


def assert_ordered(before, after, setups):
    for kind, (prefix, width, initial) in setups.items():
        ids = eligible(before, kind)
        expected = {key: prefix + str(number).zfill(width) for number, key in enumerate(ids, initial)}
        observed = {key: item['reference'] for key, item in references(after, kind).items() if key in ids}
        check(observed == expected and selected(after['sequences'], kind)['next_number'] == initial + len(ids),
              f'{kind} has an independent counter and exactly the ordered proposed references')
        row = selected(after['configs'], kind)
        check(row['is_enabled'] == 1 and row['numbering_mode'] == 'include_existing',
              f'{kind} is enabled in Include existing mode')
        old = selected(before['configs'], kind)
        retired = next(s for s in after['series'] if s['id'] == old['active_series_id'])
        check(retired['retired_next_number'] == selected(before['sequences'], kind)['next_number'],
              f'{kind} retains the previous series and counter')


def verify_start(admin, password):
    before = snapshot()
    prefix = selected(before['configs'], 'problem')['prefix']
    assert_rejected(admin, draft(start, 'problem', prefix, 800), 'Choose a distinct prefix',
                    'Start New Series still requires a distinct prefix')
    proposal = draft(start, 'problem', 'M4R1-FY2030-PRB-', 70, digits='4')
    data = receipt(admin, begin(admin, proposal), password)
    check(location(replay(admin, data)) == config and replay(admin, data)[0] == 403,
          'Start New Series still confirms successfully and rejects replay')
    after = snapshot()
    old = selected(before['configs'], 'problem')
    retired = next(s for s in after['series'] if s['id'] == old['active_series_id'])
    check(after['references'] == before['references'] and after['reset_mappings'] == before['reset_mappings']
          and retired['retired_next_number'] == selected(before['sequences'], 'problem')['next_number']
          and selected(after['sequences'], 'problem')['next_number'] == 70,
          'Start New Series preserves issued references and the retired counter without rebuilding existing records')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--glpi-image', required=True)
    parser.add_argument('password_file')
    args = parser.parse_args()
    base = m3['fixture'](args.glpi_image) + ':8086'
    with open(args.password_file, encoding='utf-8') as source:
        passwords = json.load(source)
    password = passwords['admin']
    admin = login(base, 'admin', password)
    another = login(base, 'admin', password)
    regular = login(base, 'config', passwords['config'])
    check(regular.request(edit(reset, 'incident'))[0] == 403
          and 'Numbering series actions' not in regular.request(config)[2],
          'Configuration-only profile cannot reset references')

    initial = snapshot()
    prefix = selected(initial['configs'], 'incident')['prefix']
    count = len(eligible(initial, 'incident'))
    assert 1 < count < 99
    single = {'incident': (prefix, 6, 1)}
    proposal = reset_draft('incident', single)
    review = prepare(admin, proposal)
    check(review[0] == 200 and 'Reference mappings' in review[2] and 'Unnumbered' in review[2]
          and prefix + str(count + 1).zfill(6) in review[2] and 'External emails' in review[2]
          and snapshot() == initial, 'Preview shows numbered and unnumbered mappings, impact and next reference without writes')
    token = Fields(review[2]).inputs['intent']['value']
    check(replay(admin, {'action': 'confirm', 'intent': token})[0] == 403, 'Reset requires explicit acknowledgement')
    check(location(admin.request(series, {'action': 'cancel', 'intent': token}, referer=series)) == config,
          'Cancelling review returns to Configuration')
    confirmation = begin(admin, proposal)
    check(replay(another, confirmation)[0] == 403, 'Another session cannot use the intent')
    wrong = admin.request(verify, {'user_input': 'wrong-fixture-password',
                                  'cn_series_challenge': confirmation['intent']}, referer=prompt)
    check(wrong[0] == 200 and 'Authentication failure' in wrong[2]
          and replay(admin, confirmation)[0] == 403 and location(admin.request(series)) == config
          and snapshot() == initial, 'Wrong password and cancelling the native prompt leave protected data equal')

    confirmation = begin(admin, proposal)
    cookies = [cookie for handler in admin.opener.handlers if hasattr(handler, 'cookiejar') for cookie in handler.cookiejar]
    session = next(cookie.value for cookie in cookies if cookie.name.startswith('glpi_'))
    state('expire', data=session)
    check(replay(admin, confirmation)[0] == 403, 'An expired reset intent cannot write')

    data = receipt(admin, begin(admin, proposal), password)
    state('revoke')
    try:
        check(replay(admin, data)[0] == 403, 'Revoking the grant after native confirmation denies replay')
    finally:
        state('restore')
    check(replay(admin, data)[0] == 403 and snapshot() == initial,
          'Restoring the grant does not revive the rejected intent')

    assert_rejected(admin, reset_draft('incident', {'incident': (prefix, 1, 9)}), 'insufficient capacity',
                    'Capacity must fit all existing records and one next reference')
    active_request = selected(initial['configs'], 'request')
    overlapping = (active_request['prefix'], active_request['digits'], active_request['start_number'])
    assert_rejected(admin, reset_draft('incident', {'incident': overlapping}), 'outside the reset scope',
                    'Reference values held by unaffected records cannot be reassigned')
    all_setups = {'incident': ('M4R1-INC-', 5, 21), 'request': ('M4R1-REQ-', 4, 31),
                  'change': ('M4R1-CHG-', 3, 41), 'problem': ('M4R1-PRB-', 6, 51)}
    all_proposal = reset_draft('incident', all_setups)
    assert_rejected(admin, all_proposal, 'outstanding confirmed historical operation',
                    'An outstanding Request operation blocks an all-type reset')

    one = receipt(admin, begin(admin, proposal), password)
    two = receipt(another, begin(another, proposal), password)
    state('pause_mapping')
    gate, _ = worker('hold_gate')
    with ThreadPoolExecutor(max_workers=3) as pool:
        applying = pool.submit(replay, admin, one)
        try:
            check(wait_for('mapping_wait'), 'Reset is paused after vacating reviewed reference values')
            concurrent = pool.submit(replay, another, two)
            create = pool.submit(state, 'create_incident')
            check(wait_for('ticket_wait') and not create.done(), 'Native creation waits behind the affected primary-index range')
        finally:
            release(gate)
        check(location(applying.result()) == config, 'Same-prefix reset commits while native creation is queued')
        check(location(concurrent.result()) == series, 'A competing confirmation detects the changed reset cohort or revision')
        new_id = json.loads(create.result())['id']
    state('remove_failure')
    after_single = snapshot()
    check(references(after_single, 'incident')[new_id]['reference'] == prefix + str(count + 1).zfill(6)
          and selected(after_single['sequences'], 'incident')['next_number'] == count + 2,
          'The waiting new Incident receives the next reference after the rebuilt cohort')
    for number, record in enumerate(eligible(initial, 'incident'), 1):
        assert references(after_single, 'incident')[record]['reference'] == prefix + str(number).zfill(6)
    check(len(after_single['reset_mappings']) == count
          and {m['items_id']: m['old_reference'] for m in after_single['reset_mappings']}
          == {key: references(initial, 'incident').get(key, {}).get('reference') for key in eligible(initial, 'incident')},
          'The reset records old-to-new mappings for every eligible row')
    check(all(selected(after_single[key], kind) == selected(initial[key], kind)
              for key in ('configs', 'sequences') for kind in ('request', 'change', 'problem'))
          and all(references(after_single, kind) == references(initial, kind) for kind in ('request', 'change', 'problem')),
          'An Incident-only reset preserves Request, Change and Problem configurations, counters and references')
    check(replay(admin, one)[0] == 403 and 'Locked' in admin.request(config + '?type=incident')[2],
          'The used replacement locks immediately and rejects replay')
    toggle = {'cn_action': 'save', 'record_type': 'incident'}
    for enabled in (False, True):
        response = m3['submit'](admin, config + '?type=incident', toggle | ({'enabled': '1'} if enabled else {}), password)
        check(location(response) == config and selected(snapshot()['configs'], 'incident')['is_enabled'] == int(enabled),
              'Enablement remains editable after the rebuilt series locks')

    fresh = receipt(admin, begin(admin, proposal), password)
    deleted_id = json.loads(state('create_incident'))['id']
    check(location(replay(admin, fresh)) == series, 'A native record created after review invalidates the sealed cohort')
    state('mark_deleted', str(deleted_id))
    assert_rejected(admin, proposal, 'outside the reset scope', 'A deleted Incident retains its reference, blocking its reuse')
    state('close_fixture_job')
    request_reserved = reset_draft('request', {'request': ('V3R-', 6, 9)})
    assert_rejected(admin, request_reserved, 'protected series or reservation', 'A previously confirmed reservation stays protected')
    invalid = all_setups | {'problem': ('M4R1-PRB-', 1, 9)}
    assert_rejected(admin, reset_draft('problem', invalid), 'insufficient capacity',
                    'One invalid configuration rejects the entire all-type plan')
    duplicates = all_setups | {'problem': all_setups['incident']}
    assert_rejected(admin, reset_draft('incident', duplicates), 'distinct numbering prefixes',
                    'Proposed namespaces for multiple affected types are checked against each other')

    template_id = json.loads(state('create_template'))['id']
    before_all = snapshot()
    for failure in ('fail_sequence', 'fail_audit', 'fail_mapping'):
        data = receipt(admin, begin(admin, all_proposal), password)
        state(failure)
        try:
            check(location(replay(admin, data)) == series and snapshot() == before_all,
                  f'All-type reset rolls back every protected row on {failure}')
        finally:
            state('remove_failure')

    data = receipt(admin, begin(admin, all_proposal), password)
    state('pause_mapping')
    gate, _ = worker('hold_gate')
    with ThreadPoolExecutor() as pool:
        pending = pool.submit(replay, admin, data)
        try:
            check(wait_for('mapping_wait') and state('interrupt_mapping').strip() == '1',
                  'Database connection was interrupted while replacement and mapping writes were in flight')
        finally:
            release(gate)
        pending.result()
    state('remove_failure')
    check(snapshot() == before_all, 'Database interruption rolls back all types, counters, references and mappings')

    data = receipt(admin, begin(admin, all_proposal), password)
    check(location(replay(admin, data)) == config, 'Fresh review and password confirmation recover and complete the all-type reset')
    after_all = snapshot()
    assert_ordered(before_all, after_all, all_setups)
    check(any(row['id'] == template_id for row in after_all['glpi_tickettemplates'])
          and all(after_all[key] == before_all[key] for key in ('glpi_tickets', 'glpi_changes', 'glpi_problems',
                                                               'glpi_tickettemplates', 'operations', 'candidates'))
          and references(after_all, 'incident')[deleted_id] == references(before_all, 'incident')[deleted_id],
          'Bulk reassignment preserves native IDs, templates, the excluded deleted record and all reservations')
    audit = after_all['success'][-1]
    latest = [row for row in after_all['reset_mappings'] if row['audit_id'] == audit['id']]
    check(len(latest) == sum(len(eligible(before_all, kind)) for kind in all_setups)
          and len({row['reference'] for row in after_all['references']}) == len(after_all['references'])
          and audit['affected_count'] == len(latest) and audit['record_type'] is None,
          'One all-type audit event contains the complete mapping set and all active references remain unique')
    path = config + '?' + urlencode({'tab': 'audit', 'reset_audit': audit['id']})
    check('Reset Numbering reference mappings' in admin.request(path)[2]
          and 'M4R1-INC-00021' in admin.request(path)[2], 'Audit Logs renders the permanent old-to-new mapping')

    verify_start(admin, password)

    reclassified = reset_draft('request', {'request': ('M4R1-RECLASS-', 5, 1)})
    reviewed = prepare(admin, reclassified)
    stale = {'action': 'confirm', 'intent': Fields(reviewed[2]).inputs['intent']['value'], 'acknowledge': '1'}
    state('reclassify_incident', str(new_id))
    before_reclassified = snapshot()
    check(location(admin.request(series, stale, referer=series)) == prompt
          and admin.request(prompt)[0] == 200
          and location(replay(admin, receipt(admin, stale, password))) == series
          and snapshot() == before_reclassified,
          'Reclassification between preview and confirmation rejects replay without changing protected data')
    old_reclassified = references(before_reclassified, 'incident')[new_id]
    review = prepare(admin, reclassified)
    check('Excluded reclassified records' in review[2] and 'retains its original series' in review[2]
          and old_reclassified['reference'] not in review[2],
          'Selected reset preview explains the cross-type exclusion and omits its mapping')
    check(location(replay(admin, receipt(admin, begin(admin, reclassified), password))) == config,
          'The selected Request reset completes with a protected reclassified ticket')
    records = snapshot()
    audit = records['success'][-1]
    result = json.loads(audit['value_after'])['request']
    check(references(records, 'incident')[new_id] == old_reclassified
          and new_id not in references(records, 'request')
          and selected(records['sequences'], 'request')['next_number'] == len(eligible(before_reclassified, 'request'))
          and result['excluded_reclassified'] == 1 and 'retains its original series' in result['exclusion_reason']
          and not any(row['items_id'] == new_id and row['itemtype'] == 'Ticket'
                      for row in records['reset_mappings'] if row['audit_id'] == audit['id']),
          'Selected reset preserves cross-type attribution and counts only replacements in mappings and the counter')
    audit_page = admin.request(config + '?tab=audit&action=reset_numbering')[2]
    check('Excluded reclassified records' in audit_page and result['exclusion_reason'] in audit_page,
          'Audit Logs renders the exclusion count and reason')

    state('seed_mapping_pages')
    before_pages = snapshot()
    mapping_page = reset_draft('incident', {'incident': ('M4R1-PAGE-', 5, 1)})
    first = prepare(admin, mapping_page)
    data = Fields(first[2]).inputs
    check(first[0] == 200 and 'Next mappings' in first[2] and 'M4R1-PAGE-00100' in first[2]
          and data['intent']['value'] not in ''.join(Fields(first[2]).links),
          'A large preview provides a next page without placing the confirmation token in its links')
    next_url = next(link for link in Fields(first[2]).links if 'review=1' in link and 'page=2' in link)
    second = admin.request(next_url)
    check(second[0] == 200 and 'M4R1-PAGE-00101' in second[2] and snapshot() == before_pages,
          'The sealed second mapping page shows the next record without writes')

    multi_page = receipt(admin, begin(admin, mapping_page), password)
    check(location(replay(admin, multi_page)) == config
          and selected(snapshot()['sequences'], 'incident')['next_number'] == len(eligible(before_pages, 'incident')) + 1,
          'Confirmation rebuilds every reviewed page and sets the counter after the full cohort')


if __name__ == '__main__':
    main()
