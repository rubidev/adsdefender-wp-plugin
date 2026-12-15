import csv, glob, io, json, os, sys
D = os.path.dirname(os.path.abspath(__file__)); bad = 0
def ok(c, msg):
    global bad
    print(('  OK  ' if c else '  FAIL') + ' ' + msg); bad += (not c)
def rows(out, sc):
    p = os.path.join(out, sc + '.csv')
    if not os.path.exists(p): return None, b''
    raw = open(p, 'rb').read()
    return list(csv.reader(io.StringIO(raw.decode('utf-8-sig')))), raw
for out in sorted(glob.glob(os.path.join(D, 'out-php*'))):
    print(os.path.basename(out))
    rd = lambda f: open(os.path.join(out, f), encoding='utf-8').read() if os.path.exists(os.path.join(out, f)) else ''
    ok(rd('prep.txt') == 'rows 4504', 'chuẩn bị 4504 dòng: ' + rd('prep.txt'))
    pg = json.loads(rd('page.txt') or '{}')
    ok(pg.get('button') and '&amp;' not in pg.get('url', '') and 'action=adsdefender_lt_export' in pg.get('url', '') and '_wpnonce=' in pg.get('url', ''),
       'nút xuất có trên trang, URL đúng: ' + pg.get('url', ''))
    a, raw = rows(out, 'all')
    ok(a is not None and raw.startswith(b'\xef\xbb\xbf'), 'có file, có BOM UTF-8')
    if a:
        h, d = a[0], a[1:]
        ok(len(d) == 4503, f'xuất đủ 4503 dòng trong 24h qua nhiều lô (được {len(d)})')
        ok(not any(r[1] == '9.9.9.9' for r in d), 'không có dòng quá 24h')
        ok([r[0] for r in d] == sorted([r[0] for r in d], reverse=True), 'mới nhất trước')
        ok(all(len(r) == len(h) for r in d), f'mọi dòng đủ {len(h)} cột')
        g = next((r for r in d if r[1] == '1.2.3.4' and r[5] == 'Lượt vào'), None)
        ok(g is not None, 'có lượt vào Google Ads')
        if g:
            c = dict(zip(h, g))
            ok(c['Chiến dịch'].startswith("'="), 'ô "=" bị vô hiệu: ' + c['Chiến dịch'])
            ok(c['User-Agent'] == "'-cmd", 'ô "-" bị vô hiệu: ' + c['User-Agent'])
            ok(c['Từ khoá'] == 'sửa điện nước' and c['Nguồn'] == 'Google Ads' and c['Kiểu khớp'] == 'Chính xác', 'tiếng Việt, nguồn, kiểu khớp')
            ok('Click ID: gclidABC' in c['Tham số quảng cáo'] and 'Thiết bị: Di động' in c['Tham số quảng cáo'], 'tham số QC: ' + c['Tham số quảng cáo'])
            ok(c['Click ảo'] != '', 'cột click ảo: ' + c['Click ảo'])
        cv = next((dict(zip(h, r)) for r in d if r[5] == 'Chuyển đổi'), None)
        ok(cv and cv['Giá trị'].startswith('150000') and cv['Nhãn chuyển đổi'] == '0909', 'chuyển đổi có giá trị, nhãn')
        xt = next((dict(zip(h, r)) for r in d if r[5] == 'Xem tiếp'), None)
        ok(xt and xt['Nguồn gốc (xem tiếp)'] == 'Google Ads', 'xem tiếp ghi nguồn gốc')
        ok(not any(k in raw.decode('utf-8', 'ignore').lower() for k in ['test-secret', 'site_token']), 'không có token/secret')
    for sc, n in [('ip', 3), ('bots', 4500), ('people', 2)]:
        r, _ = rows(out, sc)
        ok(r is not None and len(r) - 1 == n, f'lọc {sc}: {n} dòng (được {len(r) - 1 if r else None})')
    for sc in ['noauth', 'badnonce']:
        ok(rd(sc + '.txt').startswith('DIE') and not os.path.exists(os.path.join(out, sc + '.csv')), f'{sc}: bị từ chối, không có file')
print('FAIL', bad) if bad else print('ALL OK'); sys.exit(1 if bad else 0)
