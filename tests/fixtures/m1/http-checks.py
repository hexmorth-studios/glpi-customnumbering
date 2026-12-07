#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""HTTP assertions for the isolated M1 fixture, using only the Python standard library."""

import argparse
import base64
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from ipaddress import IPv4Address
import json
import subprocess
import time
from urllib.error import HTTPError
from urllib.parse import urlencode, urlsplit
from urllib.request import (
    HTTPRedirectHandler, HTTPCookieProcessor, ProxyHandler, Request, build_opener
)

PROOF = '/plugins/cnm1proof/front/proof.php'
CONFIRM = '/plugins/cnm1proof/front/confirm.php'
CONFIG = '/plugins/customnumbering/front/config.php'
PROMPT = '/ReAuth/Prompt'
VERIFY = '/ReAuth/Verify'
SUCCESS = 'Native verification matched this operation.'
AUDIT = 'Audit fixture contains no entries.'
CHALLENGE = 'cnm1proof_challenge'


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Markup(HTMLParser):
    def __init__(self, body):
        super().__init__(convert_charrefs=True)
        self.inputs = {}
        self.labels = set()
        self.selects = set()
        self.secondary_links = []
        self.feed(body)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'input' and 'name' in attrs:
            self.inputs[attrs['name']] = attrs
        if tag == 'label' and 'for' in attrs:
            self.labels.add(attrs['for'])
        if tag == 'select' and 'id' in attrs:
            self.selects.add(attrs['id'])
        if tag == 'a' and 'btn-outline-secondary' in attrs.get('class', '').split():
            self.secondary_links.append(urlsplit(attrs.get('href', '')))


class Client:
    def __init__(self, base, basic=None):
        self.base = base.rstrip('/')
        self.opener = build_opener(ProxyHandler({}), HTTPCookieProcessor(CookieJar()), NoRedirect())
        self.basic = basic

    def request(self, path, form=None, site='same-origin', referer=None):
        headers = {'Accept': 'text/html', 'Sec-Fetch-Site': site}
        if self.basic:
            headers['Authorization'] = 'Basic ' + self.basic
        if referer:
            headers['Referer'] = self.base + referer
        data = None
        if form is not None:
            data = urlencode(form).encode()
            headers['Origin'] = self.base
        request = Request(self.base + path, data=data, headers=headers)
        try:
            response = self.opener.open(request, timeout=12)
        except HTTPError as error:
            response = error
        with response:
            return response.status, response.headers, response.read().decode('utf-8', errors='replace')

    def local_login(self, role, password):
        self.request('/?noAUTO=1')
        return self.request('/front/login.php', {
            'noAUTO': '1', 'login_name': 'cnm1-' + role, 'login_password': password,
        })


def check(condition, scenario):
    if not condition:
        raise RuntimeError(scenario)
    print('PASS: ' + scenario, flush=True)


def denied(response):
    code, _, page = response
    return code == 403 and all(marker not in page for marker in (SUCCESS, AUDIT, CHALLENGE, 'Review confirmation'))


def location(response):
    return urlsplit(response[1].get('Location', '')).path


def prepare(client, operation, site='same-origin'):
    return client.request(CONFIRM, {
        'action': 'prepare', 'operation': operation, 'record_type': 'incident',
        'reason': 'Synthetic M1 confirmation', 'acknowledge': '1',
    }, site=site, referer=CONFIRM)


def replay(client, intent, site='same-origin'):
    return client.request(CONFIRM, {'action': 'continue', 'intent': intent}, site=site, referer=CONFIRM)


def intent_id(response):
    return Markup(response[2]).inputs.get('intent', {}).get('value')


def start(client, operation):
    response = prepare(client, operation)
    intent = intent_id(response)
    check(response[0] == 200 and bool(intent) and 'user_input' not in Markup(response[2]).inputs,
          'Allowed ' + operation + ' review contains operation metadata and no credential field')
    response = replay(client, intent)
    check(response[0] in (302, 303) and location(response) == PROMPT,
          operation + ' confirmation forces a fresh GLPI prompt')
    code, _, page = client.request(PROMPT)
    inputs = Markup(page).inputs
    check(code == 200 and inputs.get('user_input', {}).get('type') == 'password'
          and inputs.get(CHALLENGE, {}).get('value') == intent,
          'Native prompt carries the matching operation challenge')
    return intent


def state(command):
    result = subprocess.run([
        'docker', 'exec', '-u', 'www-data', '-e', 'GLPI_CUSTOMNUMBERING_M1=ALLOW_FIXTURE',
        'cn-m1-glpi', 'php', 'plugins/cnm1proof/fixture-state.php', command,
    ], check=True, capture_output=True, text=True)
    return result.stdout.strip()


def docker(*args):
    return subprocess.run(['docker', *args], check=True, capture_output=True, text=True).stdout.strip()


def endpoints(glpi_image):
    for name, tag, volume in (
        ('cn-m1-glpi', glpi_image, 'cn-m1-glpi-data'),
        ('cn-m1-db', 'mariadb:11.8', 'cn-m1-db-data'),
    ):
        expected_image = docker('image', 'inspect', '--format', '{{.Id}}', tag)
        metadata = docker('inspect', '--format',
                          '{{index .Config.Labels "task"}} {{.Image}} '
                          '{{range $name, $_ := .NetworkSettings.Networks}}{{$name}} {{end}}'
                          '{{range .Mounts}}{{.Type}}:{{.Name}} {{end}}', name)
        if metadata != f'customnumbering-m1 {expected_image} cn-m1-net volume:{volume}':
            raise RuntimeError('Unexpected fixture isolation metadata.')
    internal = docker('network', 'inspect', '--format', '{{.Internal}} {{len .Containers}}', 'cn-m1-net')
    if internal != 'true 2':
        raise RuntimeError('Expected an internal fixture network.')
    ip = IPv4Address(docker('inspect', '--format',
                           '{{(index .NetworkSettings.Networks "cn-m1-net").IPAddress}}', 'cn-m1-glpi'))
    return f'http://{ip}', f'http://{ip}:8080'


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--glpi-image', required=True, help='Approved local GLPI fixture image')
    parser.add_argument('fixture_password_file')
    args = parser.parse_args()
    local_url, external_url = endpoints(args.glpi_image)
    with open(args.fixture_password_file, encoding='utf-8') as source:
        passwords = json.load(source)

    clients = {}
    for role in ('admin', 'denied', 'audit', 'scoped'):
        client = Client(local_url)
        response = client.local_login(role, passwords[role])
        check(response[0] in (302, 303) and location(response) == '/front/central.php',
              'Native local login succeeds for ' + role + ' profile')
        clients[role] = client

    admin, restricted, audit, scoped = (clients[name] for name in ('admin', 'denied', 'audit', 'scoped'))
    initial = state('snapshot')
    check(len(initial) == 64, 'Fixture snapshot covers configuration, counters, references and labels')

    unauthenticated = Client(local_url).request(PROOF + '?view=audit')
    check(unauthenticated[0] in (302, 303, 401, 403) and AUDIT not in unauthenticated[2],
          'Anonymous audit request returns no protected content')
    code, _, page = admin.request(PROOF)
    check(code == 200 and 'role=\'tablist\'' in page and 'Select a tab' in page
          and all(title in page for title in ('Configuration', 'Operations', 'Audit Logs')),
          'GLPI shell renders all three native tabs and the compact tab selector')
    check(admin.request(CONFIG)[0] == 200 and denied(restricted.request(CONFIG)),
          'Actual beta configuration GET enforces native Config UPDATE')
    check(denied(restricted.request(CONFIG, {'cn_action': 'save'})),
          'Actual beta configuration POST enforces native Config UPDATE')
    check(denied(admin.request(CONFIG, {'cn_action': 'save'}, site='cross-site')),
          'GLPI rejects cross-site POST on the actual configuration route')
    check(AUDIT in audit.request(PROOF + '?view=audit')[2] and denied(restricted.request(PROOF + '?view=audit')),
          'Dedicated audit right allows audit viewing and denies direct unauthorized access')
    check(denied(audit.request(PROOF + '?view=operations')) and denied(audit.request(CONFIG)),
          'Audit-only profile cannot view operations or configuration')
    for operation in ('historical', 'rotation'):
        check(denied(restricted.request(CONFIRM + '?operation=' + operation))
              and denied(prepare(restricted, operation)),
              'Direct unauthorized ' + operation + ' GET and POST are denied')
        check(denied(scoped.request(CONFIRM + '?operation=' + operation)),
              'Nonrecursive root grant cannot reach instance-wide ' + operation)
    code, _, page = admin.request(CONFIRM + '?operation=historical')
    selector = Markup(page)
    check(code == 200 and 'dropdown_record_type1' in selector.selects & selector.labels
          and all(name in page for name in ('Incident', 'Request', 'Change', 'Problem'))
          and 'user_input' not in selector.inputs,
          'Native record selector has four choices and an associated label on the full-page form')
    check(denied(prepare(admin, 'historical', site='cross-site')), 'Cross-site confirmation preparation is denied')
    check(denied(replay(admin, 'missing')), 'Direct continuation without an intent is denied')
    check(state('snapshot') == initial, 'Denied requests and proof reads change no numbering data')

    intent = start(admin, 'historical')
    check(denied(replay(admin, intent)), 'Pending intent cannot complete before verification')
    check(denied(replay(audit, intent)), 'Another actor and session cannot use a pending intent')
    check(denied(admin.request(VERIFY, {CHALLENGE: intent, 'user_input': passwords['admin']}, site='cross-site')),
          'GLPI rejects cross-site native verification')
    response = admin.request(VERIFY, {'user_input': passwords['admin']})
    check(response[0] == 200 and 'Authentication failure' in response[2] and denied(replay(admin, intent)),
          'Native password from an unbound prompt cannot complete the operation')
    response = admin.request(VERIFY, {CHALLENGE: intent, 'user_input': 'not-the-fixture-password'})
    check(response[0] == 200 and 'Authentication failure' in response[2] and denied(replay(admin, intent)),
          'Wrong native password yields no usable receipt')
    response = admin.request(VERIFY, {CHALLENGE: intent, 'user_input': passwords['admin']})
    check(response[0] == 200 and intent_id(response) == intent
          and 'user_input' not in Markup(response[2]).inputs, 'GLPI replays only operation data after native verification')
    check(denied(replay(admin, intent, site='cross-site')), 'Cross-site replay is denied even with a valid receipt')
    check(SUCCESS in replay(admin, intent)[2], 'Matching actor, session and historical operation consume native proof')
    check(denied(replay(admin, intent)), 'Completed proof cannot be replayed')

    rotation = start(admin, 'rotation')
    response = admin.request(VERIFY, {CHALLENGE: intent, 'user_input': passwords['admin']})
    check('Authentication failure' in response[2] and denied(replay(admin, rotation)),
          'Old history challenge cannot satisfy a separate rotation')
    response = admin.request(VERIFY, {CHALLENGE: rotation, 'user_input': passwords['admin']})
    check(intent_id(response) == rotation, 'GLPI verifies the fresh rotation challenge')
    state('revoke')
    try:
        check(denied(replay(admin, rotation)), 'Rotation privilege revoked after native verification blocks replay')
    finally:
        # GLPI tracks active profile refresh timestamps with one-second precision.
        time.sleep(1.1)
        state('restore')
    check('Start new series proof' in admin.request(PROOF + '?view=operations')[2],
          'GLPI refreshes the active profile after the native right is restored')
    check(denied(replay(admin, rotation)), 'Restored rights cannot revive the rejected receipt')
    check(state('snapshot') == initial, 'Native proof and denied rotation change no numbering data')

    # A new GET of the review route invalidates the pending proof, including the native Cancel return.
    admin.request(CONFIRM + '?operation=rotation')
    cancel = start(admin, 'rotation')
    cancel_page = Markup(admin.request(PROMPT)[2])
    cancel_links = [
        link for link in cancel_page.secondary_links
        if link.path == CONFIRM and link.netloc in ('', urlsplit(admin.base).netloc)
    ]
    check(len(cancel_links) == 1, 'Native Cancel links to the same-site proof return route')
    admin.request(cancel_links[0].path)
    check(denied(replay(admin, cancel)), 'Cancelling the native prompt invalidates the pending intent')
    final_rotation = start(admin, 'rotation')
    response = admin.request(VERIFY, {CHALLENGE: final_rotation, 'user_input': passwords['admin']})
    check(intent_id(response) == final_rotation, 'Fresh allowed rotation verifies its own proof')
    with ThreadPoolExecutor(max_workers=2) as pool:
        first = pool.submit(replay, admin, final_rotation)
        second = pool.submit(replay, admin, final_rotation)
        replies = [first.result(), second.result()]
    check(sum(SUCCESS in reply[2] for reply in replies) == 1 and sum(denied(reply) for reply in replies) == 1,
          'Concurrent requests consume the verified rotation intent exactly once')

    external_basic = base64.b64encode(('cnm1-external:' + passwords['external']).encode()).decode()
    external = Client(external_url, basic=external_basic)
    first = external.request('/')
    if location(first) == '/front/login.php':
        first = external.request('/front/login.php')
    check(first[0] in (302, 303) and location(first) == '/front/central.php',
          'Apache-authenticated REMOTE_USER opens a native GLPI external session')
    code, _, page = external.request(CONFIRM + '?operation=historical')
    check(code == 200 and 'unavailable for this sign-in method' in page and 'Review confirmation' not in page,
          'Unsupported external method shows a gated page without a confirmation control')
    fallback = external.request(CONFIG, {'cn_action': 'm1_probe_only'}, referer=CONFIG)
    check(location(fallback) == PROMPT, 'External session reaches GLPI native confirmation for ordinary beta settings')
    code, _, page = external.request(PROMPT)
    check(code == 200 and 'user_input' not in Markup(page).inputs and CHALLENGE not in page,
          'Native fallback is confirmation-only for this external account')
    code, _, page = external.request(VERIFY, {})
    check(code == 200 and 'redirect-form' in page, 'Native fallback can open a generic GLPI reauthentication window')
    check(denied(prepare(external, 'historical')) and denied(prepare(external, 'rotation')),
          'External and confirmation-only session cannot prepare a sensitive proof')
    check(state('snapshot') == initial, 'External and fallback paths change no numbering data')


if __name__ == '__main__':
    main()
