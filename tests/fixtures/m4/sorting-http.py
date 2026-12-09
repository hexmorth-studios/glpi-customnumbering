#!/usr/bin/env python3
# SPDX-License-Identifier: GPL-3.0-or-later

"""Check GLPI's native reference sort and filters on the guarded test copy."""

import argparse
from html.parser import HTMLParser
import json
from pathlib import Path
import runpy
from urllib.parse import urlencode, urlsplit

m3 = runpy.run_path(str(Path(__file__).resolve().parents[1] / 'm3' / 'http-checks.py'))
PAGE_SIZE = 10


class Results(HTMLParser):
    def __init__(self, html):
        super().__init__(convert_charrefs=True)
        self.rows = []
        self.depth = 0
        self.row = None
        self.cell = None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'table':
            if self.depth or 'search-results' in attrs.get('class', '').split():
                self.depth += 1
        elif self.depth == 1:
            if tag == 'tr':
                self.row = {}
            elif tag == 'td' and self.row is not None:
                self.cell = attrs.get('data-searchopt-content-id')
                if self.cell:
                    self.row[self.cell] = ''
            elif tag == 'a' and self.cell == '1' and attrs.get('href'):
                self.row['link'] = attrs['href']

    def handle_data(self, value):
        if self.depth == 1 and self.cell:
            self.row[self.cell] += value

    def handle_endtag(self, tag):
        if tag == 'table' and self.depth:
            self.depth -= 1
        elif self.depth == 1:
            if tag == 'td':
                self.cell = None
            elif tag == 'tr' and self.row is not None:
                if '2' in self.row:
                    self.rows.append({name: value.strip() for name, value in self.row.items()})
                self.row = None


def request(client, kind, marker, by, order, start=0, extra=None):
    params = {
        'criteria[0][field]': '1', 'criteria[0][searchtype]': 'contains',
        'criteria[0][value]': marker, 'reset': 'reset', 'sort[]': by, 'order[]': order,
        'glpilist_limit': PAGE_SIZE, 'start': start,
    }
    if extra:
        (field, comparison, value) = extra
        params.update({
            'criteria[1][field]': field, 'criteria[1][searchtype]': comparison,
            'criteria[1][value]': value, 'criteria[1][link]': 'AND',
        })
    code, _, page = client.request('/front/' + kind.lower() + '.php?' + urlencode(params))
    if code != 200 or 'An error occurred during the search' in page:
        raise RuntimeError(f'Native {kind} search failed.')
    return Results(page).rows


def expected(records, descending):
    numbered = sorted((row for row in records if row['reference']),
                      key=lambda row: row['reference'], reverse=descending)
    unnumbered = sorted((row for row in records if row['reference'] is None), key=lambda row: row['id'])
    return numbered + unnumbered


def verify_rows(actual, wanted, kind):
    ids = [int(row['2']) for row in actual]
    labels = [row['950001'] for row in actual]
    expected_labels = [row['reference'] or str(row['id']) for row in wanted]
    route = '/front/' + kind.lower() + '.form.php'
    actual_links = [urlsplit(row['link']) for row in actual]
    return ids == [row['id'] for row in wanted] and labels == expected_labels and all(
        link.path == route and link.query == f'id={row["id"]}' for link, row in zip(actual_links, wanted))


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--glpi-image', required=True)
    parser.add_argument('password_file')
    parser.add_argument('sorting_fixture_manifest')
    args = parser.parse_args()
    base = m3['fixture'](args.glpi_image) + ':8086'
    with open(args.password_file, encoding='utf-8') as source:
        admin = m3['login'](base, 'admin', json.load(source)['admin'])
    with open(args.sorting_fixture_manifest, encoding='utf-8') as source:
        fixture = json.load(source)
    check = m3['check']
    for kind, records in fixture['rows'].items():
        for direction in ('ASC', 'DESC'):
            ordered = expected(records, direction == 'DESC')
            for start in range(0, len(ordered), PAGE_SIZE):
                rows = request(admin, kind, fixture['marker'], '950001', direction, start)
                check(verify_rows(rows, ordered[start:start + PAGE_SIZE], kind),
                      f'{kind} native reference sort {direction} matches page {start // PAGE_SIZE + 1}')

        filtered = [row for row in records if row['reference'] and '-A-' in row['reference']]
        results = request(admin, kind, fixture['marker'], '950001', 'DESC', extra=('950001', 'contains', '-A-'))
        check(verify_rows(results, expected(filtered, True), kind), f'{kind} reference Contains filter keeps reference ordering')
        item = records[2]
        results = request(admin, kind, fixture['marker'], '950001', 'ASC', extra=('2', 'equals', str(item['id'])))
        check(verify_rows(results, [item], kind), f'{kind} still searches by native ID and returns the correct numeric fallback and link')
        for direction in ('ASC', 'DESC'):
            first = sorted(records, key=lambda row: row['id'], reverse=(direction == 'DESC'))[:PAGE_SIZE]
            results = request(admin, kind, fixture['marker'], '2', direction)
            check(verify_rows(results, first, kind), f'{kind} native ID search option preserves numeric {direction} sorting')


if __name__ == '__main__':
    main()
