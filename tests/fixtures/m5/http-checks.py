#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""Historical Numbering checks against the guarded disposable copy of the browser fixture."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import runpy
import select
import subprocess
from time import monotonic, sleep

m4 = runpy.run_path(str(Path(__file__).resolve().parents[1] / 'm4' / 'http-checks.py'))
m3 = m4['m3']
check, Fields, config, series = (m4[key] for key in ('check', 'Fields', 'config', 'series'))
receipt, replay, location = (m4[key] for key in ('receipt', 'replay', 'location'))
kind = 'historical_numbering'
cmd = ['docker', 'exec', '-i', '-u', 'www-data', '-e', 'GLPI_CUSTOMNUMBERING_M5=ALLOW_COPY', 'cn-m3-app',
       'php', '-d', 'auto_prepend_file=/tmp/cn-m4-copy/prepend.php',
       '/tmp/cn-m4-copy/plugins/customnumbering/tests/fixtures/m5/state.php']


def state(*args, **options):
    return subprocess.run(cmd + list(map(str, args)), capture_output=True, text=True,
                          timeout=30, check=options.get('check', True))


def snapshot():
    return json.loads(state('snapshot').stdout)


def current(rows, record_type):
    return next(row for row in rows if row['record_type'] == record_type)


def job(data, record_type):
    return next(row for row in reversed(data['operations']) if row['record_type'] == record_type
                and json.loads(row['selection']).get('kind') == kind)


def candidates(data, operation):
    return [row for row in data['candidates'] if row['operation_id'] == operation['id']]


def preview(admin, record_type, upper=None):
    path = m4['edit'](kind, record_type)
    if upper is not None:
        path += '&upper=' + str(upper)
    status, _, page = admin.request(path)
    check(status == 200 and 'Proposed reservation' in page, f'{record_type} historical preview renders')
    return page


def preparation(admin, record_type, page):
    fields = Fields(page).inputs
    return admin.request(series, {
        'action': 'prepare', 'operation': kind, 'record_type': record_type,
        'upper': fields['upper']['value'], 'digest': fields['digest']['value'],
        'reason': 'Synthetic historical verification',
    }, referer=m4['edit'](kind, record_type))


def confirmation(admin, record_type, page=None):
    response = preparation(admin, record_type, preview(admin, record_type) if page is None else page)
    fields = Fields(response[2]).inputs
    check(response[0] == 200 and 'intent' in fields and 'user_input' not in fields, 'Sealed review contains no credential field')
    form = {'action': 'confirm', 'intent': fields['intent']['value'], 'acknowledge': 1}
    result = admin.request(series, form, referer=series)
    check(location(result) == '/ReAuth/Prompt', 'Native reauthentication required for historical reservation')
    return form


def control(admin, record_type, operation, command):
    return admin.request(series, {
        'action': 'job_control', 'record_type': record_type, 'job': operation['id'],
        'command': command, 'acknowledge': '1',
    }, referer=config)


def wait_for(action):
    deadline = monotonic() + 6
    while monotonic() < deadline:
        if int(state(action).stdout):
            return True
        sleep(0.07)
    return False


def gate_open():
    worker = subprocess.Popen(cmd + ['hold_gate'], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    if not select.select([worker.stdout], [], [], 10)[0] or worker.stdout.readline().strip() != 'ready':
        worker.communicate(timeout=10)
        raise RuntimeError('Fixture worker did not acquire the gate.')
    return worker


def gate_close(worker):
    worker.communicate('release\n', timeout=10)
    assert worker.returncode == 0


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--glpi-image', required=True)
    parser.add_argument('password_file')
    args = parser.parse_args()
    base = m3['fixture'](args.glpi_image) + ':8086'
    with open(args.password_file, encoding='utf-8') as source:
        passwords = json.load(source)
    password = passwords['admin']
    admin = m3['login'](base, 'admin', password)
    another = m3['login'](base, 'admin', password)
    operator = m3['login'](base, 'operator', passwords['operator'])
    ids = json.loads(state('seed').stdout)
    start = snapshot()
    operations_path = config + '?tab=operations&type=incident'
    check(operator.request(m4['edit'](kind, 'incident'))[0] == 403
          and 'Preview Historical Numbering' not in operator.request(operations_path)[2],
          'Read-only Operations profile has no historical execution permission')
    start = snapshot()
    page = preview(admin, 'incident')
    check('M5I-000002' in page and 'Already numbered excluded' in page and 'Deleted excluded' in page
          and 'Next live reference after reservation' in page and snapshot() == start,
          'Preview reports reservation and exclusions without database writes')
    no_capacity = preview(admin, 'problem')
    check('no capacity for the next live reference' in no_capacity and 'digest' not in Fields(no_capacity).inputs,
          'Capacity validation keeps at least one next live number')

    form = confirmation(admin, 'incident', page)
    wrong = admin.request('/ReAuth/Verify', {'user_input': 'fixture-wrong', 'cn_series_challenge': form['intent']},
                          referer='/ReAuth/Prompt')
    check('Authentication failure' in wrong[2] and replay(admin, form)[0] == 403,
          'Incorrect password cannot produce a receipt')
    admin.request(series)

    form = confirmation(admin, 'incident')
    cookies = [cookie for handler in admin.opener.handlers if hasattr(handler, 'cookiejar') for cookie in handler.cookiejar]
    session = next(cookie.value for cookie in cookies if cookie.name.startswith('glpi_'))
    m4['state']('expire', data=session)
    check(replay(admin, form)[0] == 403, 'Expired historical confirmation cannot reserve a range')

    stale = receipt(admin, confirmation(admin, 'incident'), password)
    victim = ids['incident'][0]
    state('exclude', victim)
    check(location(replay(admin, stale)) == series and not any(
        row['active_record_type'] == 'incident' for row in snapshot()['operations']),
          'A changed candidate blocks stale confirmation without reserving')

    first = receipt(admin, confirmation(admin, 'incident'), password)
    second = receipt(another, confirmation(another, 'incident'), password)
    with ThreadPoolExecutor(max_workers=2) as pool:
        outcomes = [pool.submit(replay, client, data) for client, data in ((admin, first), (another, second))]
        check(sorted(location(outcome.result()) for outcome in outcomes) == sorted([config, series]),
              'Concurrent confirmations reserve the range at most once')
    check(replay(admin, first)[0] == 403 and replay(another, second)[0] == 403, 'Historical confirmation cannot replay')
    reserved = snapshot()
    incident = job(reserved, 'incident')
    cohort = candidates(reserved, incident)
    check(len(cohort) > 200 and [row['items_id'] for row in cohort] == sorted(row['items_id'] for row in cohort)
          and all(row['status'] == 'pending' for row in cohort),
          'The durable candidate set is deterministically ordered and spans multiple batches')
    first_number, range_count = incident['reserved_from'], incident['reserved_count']
    check(current(reserved['sequences'], 'incident')['next_number'] == first_number + range_count
          and reserved['references'] == start['references'], 'Reservation moves the live counter without assigning or modifying references')
    page = admin.request(config + '?type=incident')[2]
    check('Locked' in page and 'readonly' in page, 'A reservation locks protected configuration')
    for action in (m4['reset_draft']('incident', {'incident': ('M5RESET-', 6, 1)}),
                   m4['draft'](m4['start'], 'incident', 'M5START-', 1)):
        response = m4['prepare'](admin, action)
        check('outstanding' in response[2] and 'intent' not in Fields(response[2]).inputs,
              action['operation'] + ' is blocked while the job is outstanding')

    later = int(state('create', 'incident').stdout)
    state('pause_insert')
    gate = gate_open()
    with ThreadPoolExecutor() as pool:
        worker = pool.submit(state, 'batch', check=False)
        try:
            check(wait_for('batch_waiting'), 'Historical worker is interrupted during an in-flight batch')
            check(state('interrupt_batch').stdout.strip() == '1', 'Only the guarded historical connection was terminated')
        finally:
            gate_close(gate)
        worker.result()
    state('remove_trigger')
    interrupted = snapshot()
    check(interrupted['references'] == reserved['references'] and candidates(interrupted, incident) == cohort
          and job(interrupted, 'incident')['committed_ordinal'] == 0, 'Connection interruption leaves the candidate cursor and references intact')

    state('pause_insert')
    gate = gate_open()
    with ThreadPoolExecutor() as pool:
        worker = pool.submit(state, 'batch')
        try:
            check(wait_for('batch_waiting'), 'The retried batch is in flight while live allocation starts')
            live = pool.submit(state, 'live', later)
            check(wait_for('live_waiting'), 'Concurrent live allocation waits on the shared sequence lock')
        finally:
            gate_close(gate)
        check(worker.result().stdout.strip() == '100'
              and live.result().stdout.strip() == f'M5I-{first_number + range_count:06}',
              'Exactly 100 historical candidates commit and live allocation uses the first unreserved value')
    state('remove_trigger')
    state('exclude', cohort[101]['items_id'])
    before_skip = state('live', cohort[102]['items_id']).stdout.strip()

    check(location(control(admin, 'incident', incident, 'pause')) == config
          and job(snapshot(), 'incident')['status'] == 'paused', 'An authorised administrator can pause progress')
    check(state('batch').stdout.strip() == '0', 'A paused job does no work')
    check(location(control(admin, 'incident', incident, 'resume')) == config
          and job(snapshot(), 'incident')['status'] == 'pending', 'Resume keeps the original reservation')

    settings = {'cn_action': 'save', 'record_type': 'incident'}
    m3['submit'](admin, config + '?type=incident', settings, password)
    check(job(snapshot(), 'incident')['failure_code'] == 'numbering_disabled', 'Disabling live numbering pauses the job atomically')
    m3['submit'](admin, config + '?type=incident', settings | {'enabled': '1'}, password)
    check(job(snapshot(), 'incident')['status'] == 'paused', 'Re-enabling requires an explicit resume')
    control(admin, 'incident', incident, 'resume')
    state('revoke')
    try:
        check(state('batch').stdout.strip() == '0' and job(snapshot(), 'incident')['failure_code'] == 'approval_revoked',
              'The worker checks the approving profile on every batch')
    finally:
        state('restore')
    control(admin, 'incident', incident, 'resume')

    before_failure = snapshot()
    state('fail_candidate')
    try:
        check(state('batch', check=False).returncode != 0, 'An injected candidate write error fails the batch')
    finally:
        state('remove_trigger')
    failure = snapshot()
    check(failure['references'] == before_failure['references'] and failure['candidates'] == before_failure['candidates']
          and job(failure, 'incident')['status'] == 'failed', 'Failed writes roll back the batch and report a retryable safe reason')
    control(admin, 'incident', incident, 'resume')
    check(state('automatic_action').stdout.strip() == 'HistoricalNumbering'
          and job(snapshot(), 'incident')['committed_ordinal'] == 200, 'The native GLPI action processes one bounded second batch')
    check(state('batch').stdout.strip() == str(range_count - 200) and state('batch').stdout.strip() == '0',
          'Final batch completes and later invocations are idempotent')
    done = snapshot()
    final_job = job(done, 'incident')
    final_candidates = candidates(done, final_job)
    live_assigned = next(row['reference'] for row in done['references'] if row['items_id'] == cohort[102]['items_id']
                         and row['itemtype'] == 'Ticket')
    check(final_job['status'] == 'completed' and final_job['active_record_type'] is None
          and final_candidates[101]['outcome_code'] == 'deleted'
          and final_candidates[102]['outcome_code'] == 'already_numbered' and live_assigned == before_skip,
          'Eligibility changes become distinct audited gaps while existing assignments remain intact')
    check([row['reference'] for row in done['references'] if row['reference'] in
           {f'M5I-{first_number + 101:06}', f'M5I-{first_number + 102:06}'}] == [],
          'Skipped reserved values are not recycled')
    check('Completed' in admin.request(operations_path)[2]
          and any(row['action'] == 'historical_batch' and row['operation_id'] == final_job['id']
                  for row in done['audit']), 'Operations and Audit Logs report committed progress')

    data = receipt(admin, confirmation(admin, 'request'), password)
    check(location(replay(admin, data)) == config, 'Request gets its own reservation in the shared Ticket table')
    requesting = snapshot()
    request_job = job(requesting, 'request')
    control(admin, 'request', request_job, 'cancel')
    cancelled = snapshot()
    check(job(cancelled, 'request')['status'] == 'cancelled'
          and all(row['outcome_code'] == 'cancelled' for row in candidates(cancelled, request_job))
          and cancelled['sequences'] == requesting['sequences'] and cancelled['references'] == requesting['references'],
          'Cancellation keeps the entire unused reservation and does not touch numbering data')
    data = receipt(admin, confirmation(admin, 'request'), password)
    replay(admin, data)
    check(int(state('batch').stdout) > 0 and job(snapshot(), 'request')['reserved_from']
          > request_job['reserved_from'], 'A later Request job assigns references beyond the cancelled range')

    state('legacy_problem', ids['problem'][1])
    for record_type in ('change', 'problem'):
        data = receipt(admin, confirmation(admin, record_type), password)
        check(location(replay(admin, data)) == config and int(state('batch').stdout) > 0
              and job(snapshot(), record_type)['status'] == 'completed', f'{record_type} reserves and completes independently')
    final = snapshot()
    check('unused migrated beta allowance' in preview(admin, 'problem') and all(
        row['items_id'] >= ids['problem'][1] for row in candidates(final, job(final, 'problem'))),
        'Migrated beta historical numbering uses the inclusive threshold and consumes its allowance once')
    check(all(row in final['references'] for row in start['references'])
          and len({row['reference'] for row in final['references']}) == len(final['references'])
          and len({(row['itemtype'], row['items_id']) for row in final['references']}) == len(final['references'])
          and all(row in final['audit'] for row in start['audit']),
          'All previously issued references, native identities, unique assignments and existing audit events are preserved')


if __name__ == '__main__':
    main()
