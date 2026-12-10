#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

import argparse
from html.parser import HTMLParser
from ipaddress import IPv4Address
import json
from pathlib import Path
import runpy
import subprocess
from urllib.parse import urlencode, urlsplit

Client = runpy.run_path(str(Path(__file__).resolve().parents[1] / 'm1' / 'http-checks.py'))['Client']
PAGE = '/plugins/customnumbering/front/config.php'


class Fields(HTMLParser):
    def __init__(self, page):
        super().__init__(convert_charrefs=True)
        self.inputs = {}
        self.links = []
        self.tabs = []
        self.feed(page)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'input' and 'name' in attrs:
            self.inputs[attrs['name']] = attrs
        if tag == 'a' and 'href' in attrs:
            self.links.append(attrs['href'])
        if 'data-glpi-ajax-content' in attrs:
            self.tabs.append(attrs['data-glpi-ajax-content'])


def check(result, description):
    if not result:
        raise RuntimeError(description)
    print('PASS: ' + description, flush=True)


def docker(*args):
    return subprocess.run(['docker', *args], check=True, text=True, capture_output=True).stdout.strip()


def fixture(image):
    for name, tag, volume in (
        ('cn-m3-app', image, 'cn-m3-app-data'), ('cn-m3-db', 'mariadb:11.8', 'cn-m3-db-data'),
    ):
        digest = docker('image', 'inspect', '--format', '{{.Id}}', tag)
        expected = f'customnumbering-m3 {digest} cn-m3-net volume:{volume}'
        actual = docker(
            'inspect', '--format',
            '{{index .Config.Labels "task"}} {{.Image}} '
            '{{range $name, $_ := .NetworkSettings.Networks}}{{$name}} {{end}}'
            '{{range .Mounts}}{{.Type}}:{{.Name}}{{end}}', name,
        )
        if actual != expected:
            raise RuntimeError('Unexpected M3 fixture ownership, image, network or mounts.')
    if docker('network', 'inspect', '--format', '{{.Internal}} {{len .Containers}}', 'cn-m3-net') != 'true 2':
        raise RuntimeError('Unexpected M3 fixture network peers.')
    return 'http://' + str(IPv4Address(docker(
        'inspect', '--format', '{{(index .NetworkSettings.Networks "cn-m3-net").IPAddress}}', 'cn-m3-app'
    )))


def state(action):
    return docker('exec', '-u', 'www-data', '-e', 'GLPI_CUSTOMNUMBERING_M3=ALLOW_FIXTURE',
                  'cn-m3-app', 'php', 'plugins/customnumbering/tests/fixtures/m3/state.php', action)


def url(**params):
    return PAGE + '?' + urlencode(params)


def login(base, role, password):
    client = Client(base)
    client.request('/?noAUTO=1')
    status, headers, _ = client.request('/front/login.php', {
        'noAUTO': '1', 'login_name': 'cnm3-' + role, 'login_password': password,
    })
    check(status in (302, 303) and urlsplit(headers.get('Location', '')).path == '/front/central.php',
          'Native login for ' + role)
    return client


def submit(admin, path, form, password):
    status, headers, page = admin.request(path, form, referer=path)
    if urlsplit(headers.get('Location', '')).path == '/ReAuth/Prompt':
        admin.request('/ReAuth/Prompt')
        status, _, replay = admin.request('/ReAuth/Verify', {'user_input': password})
        check(status == 200 and 'redirect-form' in replay, 'GLPI native password verification and replay')
        fields = {key: value.get('value', '') for key, value in Fields(replay).inputs.items()}
        status, headers, page = admin.request(path, fields, referer='/ReAuth/Verify')
    return status, headers, page


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--glpi-image', required=True)
    parser.add_argument('password_file')
    parser.add_argument('--after-records', action='store_true', help='Resume checks on a fixture with records already seeded')
    parser.add_argument('--owner-retest', action='store_true', help='Exercise existing data without changing numbering settings or seeding records')
    args = parser.parse_args()
    base = fixture(args.glpi_image)
    with open(args.password_file, encoding='utf-8') as source:
        passwords = json.load(source)
    clients = {role: login(base, role, password) for role, password in passwords.items()}
    admin, audit, operator = (clients[role] for role in ('admin', 'audit', 'operator'))

    if not args.after_records and not args.owner_retest:
        code, _, page = admin.request(url(tab='audit'))
        check(code == 200 and 'No audit entries have been recorded.' in page, 'Audit empty state')
        code, _, page = admin.request(PAGE)
        check(code == 200 and all(label in page for label in ('Configuration', 'Operations', 'Audit Logs', 'Draft reference preview',
                                                             'Next reference (preview)', 'Series status', 'Reference columns')),
              'Native shell renders all authorized tabs and configuration panels')
        stylesheet = admin.request('/plugins/customnumbering/css/admin.css')
        check(stylesheet[0] == 200 and 'data-glpi-theme-dark' in stylesheet[2], 'Scoped native-theme stylesheet is served')
        check(admin.request('/plugins/customnumbering/js/config-preview.js')[0] == 200, 'Draft preview asset is served')

        deny = clients['restricted']
        check(deny.request(PAGE)[0] == 403 and deny.request(url(tab='audit'))[0] == 403, 'Restricted direct routes are denied')
        check(audit.request(url(tab='audit'))[0] == 200 and audit.request(url(tab='configuration'))[0] == 403
              and audit.request(url(tab='operations'))[0] == 403, 'Native audit right grants only audit access')
        check(operator.request(url(tab='operations'))[0] == 200 and operator.request(url(tab='audit'))[0] == 403,
              'Native operations right grants only operations access')
        check(clients['scoped'].request(url(tab='audit'))[0] == 403, 'Nonrecursive root assignment cannot view instance-wide audit')
        check(clients['config'].request(PAGE)[0] == 200 and clients['config'].request(url(tab='audit'))[0] == 403,
              'Native Config UPDATE grants configuration without granting audit')
        check(audit.request(url(tab='audit'), {'cn_action': 'save'})[0] == 403
              and operator.request(url(tab='operations'), {'cn_action': 'save'})[0] == 403, 'Read-only tabs reject POST')
        code, _, page = operator.request(url(tab='operations'))
        check(code == 200 and 'No historical operations are recorded' in page and 'type="submit"' not in page.split('id="cn-admin"')[1],
              'Empty operations carries no execution controls')

        before = state('snapshot')
        form = {
            'cn_action': 'save', 'record_type': 'incident', 'numbering_mode': 'advanced',
            'prefix': 'ADV-', 'digits': '6', 'start_number': '15', 'min_glpi_id': '48', 'enabled': '1',
        }
        check(admin.request(PAGE, form, site='cross-site')[0] == 403, 'GLPI rejects a cross-site configuration POST')
        invalid = form | {'prefix': 'Bad"<&', 'digits': '99'}
        code, _, page = submit(admin, PAGE, invalid, passwords['admin'])
        values = Fields(page).inputs
        check(code == 200 and values['prefix']['value'] == 'Bad"<&' and values['digits']['value'] == '99'
              and 'Invalid number of digits.' in page and 'Invalid draft' in page and 'Bad&quot;&lt;&amp;' in page,
              'Invalid save retains escaped draft and reports validation')
        check(state('snapshot') == before, 'Denied and rejected submissions leave protected database state unchanged')

        for mode in ('advanced', 'include_existing', 'new_only'):
            fields = form | {'numbering_mode': mode}
            if mode != 'advanced':
                del fields['min_glpi_id']
            code, _, _ = submit(admin, PAGE, fields, passwords['admin'])
            check(code in (302, 303), 'Save mode ' + mode)
            _, _, page = admin.request(url(type='incident'))
            check(f'value="{mode}"' in page and 'ADV-000015' in page
                  and ('readonly' in Fields(page).inputs['min_glpi_id']) == (mode != 'advanced'),
                  'Mode, visible minimum and precise saved preview ' + mode)

        before = state('snapshot')
        labels = {'cn_action': 'save_label', 'ticket_column_label': 'Service Desk &', 'change_column_label': 'Change reference',
                  'problem_column_label': 'Problem reference'}
        labels_path = url(panel='reference-columns')
        code, _, page = submit(admin, labels_path, labels | {'change_column_label': 'Bad<&'}, passwords['admin'])
        check(code == 200 and 'Bad&lt;&amp;' in page and 'Reference column label must contain' in page,
              'Invalid label draft is escaped and retained')
        check(submit(admin, labels_path, labels, passwords['admin'])[0] in (302, 303), 'Save corrected labels')
        check('Service Desk &amp;' in admin.request(labels_path)[2] and state('snapshot') == before,
              'Label changes persist without changing numbering state')

    records = state('manifest' if args.after_records or args.owner_retest else 'records')
    before = state('snapshot')
    labels_path = url(panel='reference-columns')
    code, _, page = admin.request(labels_path)
    label_keys = ('ticket_column_label', 'change_column_label', 'problem_column_label')
    check(code == 200 and 'Custom Reference Column Display' in page and 'Draft reference preview' not in page
          and all(key in Fields(page).inputs for key in label_keys)
          and all(key not in Fields(admin.request(PAGE)[2]).inputs for key in label_keys),
          'Reference columns opens a dedicated Configuration panel')
    check(clients['config'].request(labels_path)[0] == 200 and clients['restricted'].request(labels_path)[0] == 403
          and audit.request(labels_path)[0] == 403 and operator.request(labels_path)[0] == 403,
          'Dedicated column panel retains native Config UPDATE permission')
    if args.owner_retest:
        saved_labels = {key: Fields(page).inputs[key]['value'] for key in label_keys}
        label_form = {'cn_action': 'save_label'} | saved_labels
        code, _, page = submit(admin, labels_path, label_form | {'change_column_label': 'Bad<&'}, passwords['admin'])
        check(code == 200 and Fields(page).inputs['change_column_label']['value'] == 'Bad<&'
              and 'Bad&lt;&amp;' in page and 'Custom Reference Column Display' in page and 'cn-settings' not in page,
              'Rejected label save stays in its panel and safely retains inputs')
        code, headers, _ = submit(admin, labels_path, label_form, passwords['admin'])
        check(code in (302, 303) and 'panel=reference-columns' in headers.get('Location', '')
              and {key: Fields(admin.request(labels_path)[2]).inputs[key]['value'] for key in label_keys} == saved_labels,
              'Successful label save returns to the panel with saved labels')
    detail_paths = {'incident': 'ticket', 'request': 'ticket', 'change': 'change', 'problem': 'problem'}
    for line in records.splitlines():
        kind, assigned, unassigned, reference = line.split()
        code, _, page = admin.request(url(type=kind))
        check(code == 200 and 'Locked' in page and ' readonly' in page and 'ti-lock cn-lock' in page
              and f'for="cn-{kind}-prefix"' in page,
              'Selected type shows locked database values ' + kind)
        detail = f'/front/{detail_paths[kind]}.form.php'
        for native_id, numbered in ((assigned, True), (unassigned, False)):
            code, _, page = admin.request(f'{detail}?id={native_id}')
            target = next((tab for tab in Fields(page).tabs if '%24main' in tab), None)
            check(code == 200 and target is not None, 'Native detail route remains accessible ' + kind + ' ' + native_id)
            code, _, content = admin.request(target, referer=f'{detail}?id={native_id}')
            found = f'data-cn-reference="{reference}"' in content if numbered else 'data-cn-reference=' not in content
            check(code == 200 and found, 'Native detail tab returns the expected reference marker ' + kind + ' ' + native_id)
        for field, search, value, native_id in ((950001, 'contains', reference, assigned), (2, 'equals', unassigned, unassigned)):
            criteria = urlencode({
                'criteria[0][field]': field, 'criteria[0][searchtype]': search,
                'criteria[0][value]': value, 'criteria[0][link]': 'AND', 'reset': 'reset',
            })
            code, _, results = admin.request(f'/front/{detail_paths[kind]}.php?{criteria}')
            check(code == 200 and detail + '?id=' + native_id in results and 'No results found' not in results
                  and (field != 950001 or 'data-searchopt-content-id="950001"' in results),
                  'Native reference or ID search returns the correct record ' + kind + ' ' + search)
    check(state('snapshot') == before, 'Browsing types, previews and native details changes no numbering rows')

    _, _, page = admin.request(url(type='problem'))
    check('Exhausted' in page and 'V3P-10' not in page and 'V3P-9' not in page
          and 'cn-draft-preview' not in page, 'Exhausted preview suppresses the sentinel and draft')
    if not args.owner_retest:
        protected_before = state('protected')
        data = {'cn_action': 'save', 'record_type': 'problem'}
        check(submit(admin, PAGE, data, passwords['admin'])[0] in (302, 303), 'Disable exhausted series')
        _, _, page = admin.request(url(type='problem'))
        check('Disabled' in page and 'Exhausted' in page, 'Disabled, locked and exhausted statuses coexist')
        check(submit(admin, PAGE, data | {'enabled': '1'}, passwords['admin'])[0] in (302, 303)
              and 'Exhausted' in admin.request(url(type='problem'))[2], 'Re-enable exhausted series')
        check(state('protected') == protected_before, 'Exhausted toggle preserves counters and references')
    code, _, profile = admin.request('/front/profile.form.php?id=4')
    target = next((tab for tab in Fields(profile).tabs if 'ProfileAccessTab' in tab), None)
    check(code == 200 and target is not None, 'Custom Numbering appears in the native profile tabs')
    code, _, matrix = admin.request(target, referer='/front/profile.form.php?id=4')
    check(code == 200 and 'plugin_customnumbering_operations' in matrix and 'plugin_customnumbering_audit' in matrix,
          'Native profile matrix exposes the two dedicated read grants')

    before = state('snapshot')
    code, _, page = submit(admin, PAGE, {'cn_action': 'start_new_series', 'record_type': 'incident'}, passwords['admin'])
    check(code == 200 and 'Missing or invalid configuration field.' in page and state('snapshot') == before,
          'Unsupported operation POST cannot change protected state')


    _, _, page = operator.request(url(tab='operations', type='request'))
    check('8100' in page and 'Running' in page and 'Committed through' in page, 'Authorized operations view shows persisted job progress')
    check(all(text in page for text in ('Active series status', 'Reserved', 'Recorded skips', 'Unclassified consumption')),
          'Operations retains additional active-series statistics alongside per-job progress')
    check('Use Configuration for numbering series changes' in page and 'Historical Numbering assigns references' in page
          and 'type="submit"' not in page.split('id="cn-admin"')[1],
          'Operations explains its read-only purpose and series and historical guidance without action controls')
    _, _, page = admin.request(url(type='request'))
    check(all(text in page for text in ('References issued', 'Next sequence number', 'Total capacity', 'Remaining', 'V3R-000011'))
          and all(text not in page for text in ('Recorded skips', 'Unclassified consumption', '<dt>Reserved</dt>')),
          'Configuration shows four active-series statistics and the saved next reference')
    if not args.owner_retest:
        before = state('snapshot')
        state('unavailable')
        try:
            _, _, page = admin.request(url(type='change'))
            check('Series data is unavailable.' in page and 'Save settings' not in page, 'Unavailable series gates numbering settings')
        finally:
            state('restore')
        check(state('snapshot') == before, 'Availability test restored the synthetic fixture exactly')

    code, _, page = audit.request(url(tab='audit', action='update_column_labels'))
    check(code == 200 and 'Column labels changed' in page and 'Previous values' in page and 'New values' in page,
          'Audit contains transactional label changes')
    code, _, page = audit.request(url(tab='audit', action='change_mode'))
    check(code == 200 and 'Numbering mode changed' in page and 'include_existing' in page,
          'Audit contains committed mode changes')
    check('No audit entries match these filters.' in audit.request(url(tab='audit', actor_id='9999999'))[2],
          'Audit distinguishes empty search results')
    check('Enter a valid audit filter value.' in audit.request(url(tab='audit', actor_id='invalid'))[2],
          'Audit validates filters safely')
    check('The start date must be on or before the end date.' in audit.request(
        url(tab='audit', **{'from': '2026-12-08', 'through': '2026-12-07'}))[2],
          'Audit rejects inverted local date ranges')
    check(state('audit-timezones') == 'Both DST transition dates preserve exact UTC instants.',
          'Inclusive date filters handle short and long DST days with exact UTC timestamps')
    if not args.owner_retest:
        state('audit')
    code, _, page = audit.request(url(tab='audit', record_type='change', outcome='success'))
    links = [link for link in Fields(page).links if 'before=' in link]
    check(code == 200 and len(links) == 1 and page.count('<summary>Event #') == 50
          and 'M3 synthetic pagination &amp; &lt;example&gt;' in page, 'Audit first page has 50 escaped filtered entries')
    code, _, page = audit.request(links[0])
    check(code == 200 and page.count('<summary>Event #') == 3 and 'Newest results' in page,
          'Audit cursor preserves filters and returns the three older rows')


if __name__ == '__main__':
    main()
