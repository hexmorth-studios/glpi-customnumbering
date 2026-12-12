#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""Run the GLPI browser qualification against a disposable loopback fixture and WebDriver."""

import argparse
import json
import runpy
from pathlib import Path
from time import monotonic, sleep
from urllib.parse import urlencode
from urllib.request import Request, urlopen


ELEMENT = 'element-6066-11e4-a52e-4f735466cecf'
CONFIG = '/plugins/customnumbering/front/config.php'
SERIES = '/plugins/customnumbering/front/series.php'


class Browser:
    def __init__(self, port, engine, binary, profile):
        self.url = f'http://127.0.0.1:{port}'
        options = {'binary': str(binary)}
        if engine == 'chrome':
            options['args'] = ['--headless', '--disable-background-networking', '--lang=en-US', '--user-data-dir=' + str(profile)]
            caps = {'browserName': 'chrome', 'goog:chromeOptions': options,
                    'goog:loggingPrefs': {'browser': 'ALL'}}
        else:
            options['args'] = ['-headless']
            options['prefs'] = {'dom.ipc.processCount': 1, 'devtools.console.stdout.content': True,
                                'app.normandy.enabled': False, 'app.update.enabled': False}
            caps = {'browserName': 'firefox', 'moz:firefoxOptions': options}
        caps['pageLoadStrategy'] = 'eager'
        result = self.request('POST', '/session', {'capabilities': {'alwaysMatch': caps}})
        self.session = '/session/' + result['sessionId']
        print(engine, result['capabilities']['browserVersion'], flush=True)

    def request(self, method, path, payload=None):
        data = None if payload is None else json.dumps(payload).encode()
        req = Request(self.url + path, data=data, method=method, headers={'Content-Type': 'application/json'})
        with urlopen(req, timeout=40) as response:
            return json.load(response)['value']

    def command(self, path, payload=None):
        return self.request('GET' if payload is None else 'POST', self.session + path, payload)

    def js(self, source, *args):
        return self.command('/execute/sync', {'script': source, 'args': args})

    def wait(self, source, *args):
        deadline = monotonic() + 18
        while monotonic() < deadline:
            value = self.js(source, *args)
            if value:
                return value
            sleep(.15)
        raise RuntimeError('Browser expectation timed out at ' + self.js('return location.pathname;') + ': ' + source)

    def element(self, selector):
        return self.wait('return [...document.querySelectorAll(arguments[0])].find(el=>el.getClientRects().length);', selector)[ELEMENT]

    def click(self, selector):
        self.wait("""const el=[...document.querySelectorAll(arguments[0])].find(node=>node.getClientRects().length);
            if(!el) return false; el.click(); return true;""", selector)

    def keys(self, selector, text):
        self.command(f'/element/{self.element(selector)}/value', {'text': text})

    def open(self, url):
        self.command('/url', {'url': url})


def require_chromium_sandbox(browser):
    browser.open('chrome://sandbox/')
    browser.wait(r"""const text = document.body?.innerText ?? '';
        return /Seccomp-BPF sandbox\s+Yes/i.test(text) &&
            text.includes('You are adequately sandboxed.');""")
    print('PASS: Chrome reports an adequate sandbox with Seccomp-BPF enabled', flush=True)


def open_personal_preferences(browser):
    browser.click('button.show_displaypreference_modal')
    iframe = '.modal.show iframe'
    browser.wait("""const f=document.querySelector(arguments[0]); if (!f) return false;
        const url=new URL(f.src); url.searchParams.set('forcetab','DisplayPreference$2');
        url.searchParams.set('no_switch','1'); f.src=url.href; return true;""", iframe)
    browser.wait("""const f=document.querySelector(arguments[0]);
        const user=f?.contentDocument?.querySelector('.display_preference_config input[name="users_id"]');
        return Number(user?.value) > 0;""", iframe)
    return iframe


def remove_preference(browser, option):
    iframe = open_personal_preferences(browser)
    row = f'li[data-opt-id="{option}"]'
    browser.wait("""const f=document.querySelector(arguments[0]);
        const button=f?.contentDocument?.querySelector(arguments[1] + ' button[name="remove_opt"]');
        if (!button) return false; button.click(); return true;""", iframe, row)
    browser.wait("""const f=document.querySelector(arguments[0]);
        return f?.contentWindow.jQuery?.active === 0
            && !f.contentDocument.querySelector(arguments[1]);""", iframe, row)
    browser.click('.modal.show button[data-bs-dismiss="modal"]')


def console_check(browser, base):
    errors = browser.command('/log', {'type': 'browser'})
    severe = [event for event in errors if event['level'] == 'SEVERE' and base in event['message']]
    preference = [event for event in severe if '/front/displaypreference.form.php' in event['message']
                  and 'sortable is not defined' in event['message']]
    print(f'Chromium console: {len(severe)} local severe events, '
          f'{len(preference)} native display-preference errors', flush=True)
    if len(severe) != len(preference):
        raise RuntimeError('Unexpected severe browser console error on a fixture page.')


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('engine', choices=('chrome', 'firefox'))
    parser.add_argument('--driver-port', type=int, required=True)
    parser.add_argument('--port', type=int, required=True)
    parser.add_argument('--binary', type=Path, required=True)
    parser.add_argument('--passwords', type=Path, required=True)
    parser.add_argument('--profile-root', type=Path, required=True)
    parser.add_argument('--section', choices=('all', 'sorting', 'series', 'native-preferences'), default='all')
    parser.add_argument('--theme', choices=('light', 'dark'), required=True)
    args = parser.parse_args()
    password = json.loads(args.passwords.read_text())['admin']
    base = f'http://127.0.0.1:{args.port}'
    browser = Browser(args.driver_port, args.engine, args.binary, args.profile_root)
    try:
        if args.engine == 'chrome':
            require_chromium_sandbox(browser)
        browser.command('/window/rect', {'width': 1440, 'height': 900})
        assert browser.js('return innerWidth >= 1200;'), 'Desktop viewport was not established.'
        browser.open(base + '/?noAUTO=1')
        fixtures = Path(__file__).resolve().parents[1]
        login = runpy.run_path(str(fixtures / 'm3' / 'http-checks.py'))['login']
        client = login(base, 'admin', password)
        for handler in client.opener.handlers:
            if hasattr(handler, 'cookiejar'):
                for cookie in handler.cookiejar:
                    browser.command('/cookie', {'cookie': {'name': cookie.name, 'value': cookie.value,
                                                           'path': cookie.path, 'secure': cookie.secure}})

        if args.section == 'native-preferences':
            browser.open(base + '/front/ticket.php?reset=reset')
            browser.wait('return !!document.querySelector("button.show_displaypreference_modal");')
            assert browser.js('return !document.querySelector(arguments[0]);', 'th[data-searchopt-id="950001"]')
            remove_preference(browser, 12)
            browser.open(base + '/front/ticket.php?reset=reset')
            iframe = open_personal_preferences(browser)
            browser.wait("""const f=document.querySelector(arguments[0]);
                const rows=f?.contentDocument?.querySelector('.display_preference_config');
                return rows?.querySelector('li[data-opt-id="15"]')
                    && !rows.querySelector('li[data-opt-id="12"]');""", iframe)
            print('PASS: Native personal-column removal persisted with the plugin disabled', flush=True)
            return

        for name, tab in [('Configuration', 'configuration'), ('Operations', 'operations'), ('Audit Logs', 'audit')]:
            browser.open(base + CONFIG + '?tab=' + tab)
            browser.wait('return document.querySelector("#cn-admin")?.textContent.includes(arguments[0]);', name)
        assert bool(browser.js('return !!document.querySelector(\'[data-glpi-theme-dark="1"],[data-bs-theme="dark"]\');')) == (args.theme == 'dark')
        print(f'PASS: Configuration, Operations and Audit Logs in {args.theme} theme', flush=True)
        if args.section in ('all', 'sorting'):
            params = {'criteria[0][field]': 1, 'criteria[0][searchtype]': 'contains',
                      'criteria[0][value]': 'CN-M4-001 Sort fixture', 'reset': 'reset',
                      'sort[]': 2, 'order[]': 'ASC', 'glpilist_limit': 10}
            browser.open(base + '/front/ticket.php?' + urlencode(params))
            id_header = 'table.search-results th[data-searchopt-id="2"]'
            ref_header = 'table.search-results th[data-searchopt-id="950001"]'
            browser.wait('return document.querySelector(arguments[0])?.hidden;', id_header)
            for order in ('ASC', 'DESC'):
                browser.click(ref_header)
                browser.wait(r'''const [ref, direction] = arguments;
                    const cells = [...document.querySelectorAll('td[data-searchopt-content-id="950001"]')];
                    const values = cells.map(td => td.textContent.trim()).filter(text => !/^\d+$/.test(text));
                    const ordered = [...values].sort();
                    if (direction === 'DESC') ordered.reverse();
                    return document.querySelector(ref)?.dataset.sortOrder === direction &&
                        values.length >= 2 && values.every((value, index) => value === ordered[index]);''',
                    ref_header, order)
            previous_id = browser.js('return document.querySelector("table.search-results tbody tr").textContent;')
            browser.wait("""const a=[...document.querySelectorAll('.pagination a.page-link[data-start="10"]')]
                .find(el=>el.getClientRects().length); if (!a) return false; a.click(); return true;""")
            browser.wait("""const tr=document.querySelector("table.search-results tbody tr");
                return tr && tr.textContent !== arguments[0];""", previous_id)
            print('PASS: native reference sorting in both directions and pagination', flush=True)
            remove_preference(browser, 950001)
            browser.wait('return document.querySelector(arguments[0])?.hidden === false && !document.querySelector(arguments[1])?.getClientRects().length;',
                         id_header, ref_header)
            print('PASS: ID restoration after removing the native reference column', flush=True)
        if args.section == 'sorting':
            if args.engine == 'chrome':
                console_check(browser, base)
            return

        browser.open(base + SERIES + '?operation=historical_numbering&type=problem')
        browser.wait('return document.body.textContent.includes("Proposed reservation");')
        if args.engine == 'chrome':
            browser.command('/goog/cdp/execute', {'cmd': 'Emulation.setDeviceMetricsOverride',
                            'params': {'width': 390, 'height': 844, 'deviceScaleFactor': 1, 'mobile': False}})
        else:
            browser.command('/window/rect', {'width': 390, 'height': 844})
        browser.open(base + SERIES + '?operation=reset_numbering&type=problem')
        browser.js("""const i=document.querySelector('#cn-reset-problem-prefix'); i.value=arguments[0];""",
                   f'M6C-{args.engine}-{args.theme}-')
        assert browser.js('return innerWidth <= 430 && document.querySelector("#cn-reset-reason").labels.length > 0;'), (
            'Expected narrow viewport and a label for the reset reason.')
        browser.keys('#cn-reset-reason', 'Disposable browser compatibility fixture')
        browser.js('document.querySelector("#cn-reset-reason").form.requestSubmit();')
        browser.wait('return document.body.textContent.includes("Review Reset Numbering");')
        assert browser.js('const el=document.querySelector("#cn-admin"); return el.scrollWidth <= el.clientWidth + 2;')
        assert browser.js('return document.querySelector("[name=acknowledge]").labels.length > 0;')
        browser.keys('[name=acknowledge]', '\ue00d\ue004')
        assert browser.js('return document.activeElement.value === "confirm" && document.querySelector("[name=acknowledge]").checked;')
        browser.keys('button[value=confirm]', '\ue007')
        browser.wait("return location.pathname === '/ReAuth/Prompt';")
        browser.js("""const input=document.querySelector('[name=user_input]');
            input.value=arguments[0]; input.form.requestSubmit();""", password)
        browser.wait('return location.pathname === arguments[0] && document.body.textContent.includes("Reset Numbering completed.");',
                     CONFIG)
        if args.engine == 'chrome':
            console_check(browser, base)
        print(f'PASS: administration, {args.theme} theme, preview, responsive keyboard and native password replay', flush=True)
    finally:
        browser.request('DELETE', browser.session)


if __name__ == '__main__':
    main()
