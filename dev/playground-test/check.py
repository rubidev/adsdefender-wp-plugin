import glob, json, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
total_fail = 0
for d in sorted(glob.glob(os.path.join(HERE, 'out-php*'))):
    run = os.path.basename(d)[4:]
    rows = [json.loads(l) for l in open(os.path.join(d, 'results.jsonl'), encoding='utf-8')]
    get = lambda step, k: next((r['v'] for r in rows if r['step'] == step and r['k'] == k), None)
    snap = lambda lbl: next((r['v'] for r in rows if r['k'] == f'snapshot:{lbl}'), {}) or {}
    before, after = snap('before'), snap('canhclick')
    ends = {r['step'] for r in rows if r['k'] == 'end'}
    pages = [r['v'] for r in rows if r['k'] == 'page']
    same = lambda k: before.get(k) == after.get(k)
    checks = [
        ('6 bước đều chạy hết', ends >= {'install', 'update', 'bridge', 'cron', 'canhclick', 'pages'}),
        ('không FATAL', not any(r['k'] == 'FATAL' for r in rows)),
        ('không lỗi/cảnh báo PHP từ plugin', not any(r['k'] == 'php_error' for r in rows)),
        ('bản cũ cài + kích hoạt', get('install', 'activate') == 'ok'),
        ('bản cũ được mời lên 2.6.0', get('update', 'offer') == '2.6.0'),
        ('cập nhật thành công, vẫn active', get('update', 'upgrade') is True and get('update', 'active_after_upgrade') == ['adsdefender/adsdefender.php']),
        ('gói 2.6.0 không lẫn canhclick.php', (get('update', 'files') or {}).get('canhclick.php in adsdefender/') is False),
        ('bản chuyển tiếp nạp, hẹn cron', (get('bridge', 'loaded') or {}).get('bridge') is True and get('bridge', 'cc_cron_scheduled') == 'yes'),
        ('db_version lên mốc 2.6.0', snap('bridge').get('db_version') == '2.6.0'),
        ('sau cron: active = canhclick', snap('after_cron').get('active') == ['canhclick/canhclick.php']),
        ('CanhClick 1.0.0 nạp', (get('canhclick', 'loaded') or {}).get('version') == '1.0.0'),
        ('chỉ còn 1 plugin của mình, tên CanhClick', [v for f, v in after.get('plugins', {}).items() if 'akismet' not in f and 'hello' not in f] == ['CanhClick 1.0.0']),
        ('thư mục adsdefender/ đã xoá', after.get('dirs') == {'adsdefender': False, 'canhclick': True}),
        ('state done, không lỗi', (after.get('cc_state') or {}).get('state') == 'done' and (after.get('cc_state') or {}).get('error') == ''),
        ('cài đặt giữ nguyên', same('settings')),
        ('IP thủ công / module / Telegram giữ nguyên', same('manual_ips') and (same('modules') or run.startswith('php7.4')) and same('telegram')),
        ('bảng DB đủ, số dòng không giảm', set(before.get('tables', {})) <= set(after.get('tables', {})) and all(after['tables'][t] >= n for t, n in before.get('tables', {}).items())),
        ('cron đồng bộ còn, không còn cron chuyển đổi', 'adsdefender_sync_cron' in after.get('crons', []) and 'adsdefender_cc_migrate' not in after.get('crons', [])),
        ('.htaccess không nhân đôi khối', after.get('htaccess', {}).get('begin_st', 0) <= 1),
        ('thông báo "Đã chuyển" hiện rồi tắt', 'Đã chuyển sang CanhClick 1.0.0' in (get('canhclick', 'notice') or '') and get('pages', 'notice') == ''),
        ('kênh cập nhật CanhClick = 1.0.0, không mời cập nhật ngược', get('canhclick', 'update_channel_version') == '1.0.0' and get('canhclick', 'update_offer_for_canhclick') == 'none'),
        ('đồng bộ Matomo OK, không last_error', get('canhclick', 'sync') is True and not get('canhclick', 'last_error')),
        ('trang chặn 403 có CanhClick, giữ tiêu đề tự đặt', (get('canhclick', 'block_page') or {}) == {'CanhClick': 1, 'AdsDefender': 0, 'custom_title': True}),
        ('trang 404 Hide Login không có tên', get('canhclick', 'block_page_404_has_brand') is False),
        (f'{len(pages)} trang/tab admin: không exception, không chữ AdsDefender', len(pages) == 26 and all(not p['exception'] and not p['AdsDefender'] for p in pages)),
        ('footer admin CanhClick, không PayPal', (get('pages', 'footer') or '').startswith('CanhClick 1.0.0') and 'PayPal' not in (get('pages', 'footer') or '')),
    ]
    fails = [n for n, ok in checks if not ok]
    total_fail += len(fails)
    print(f"\n{run}: {len(checks) - len(fails)}/{len(checks)} đạt")
    for n, ok in checks:
        if not ok: print('   ❌', n)
    dep = sorted({r['v'] for r in rows if r['k'] == 'deprecated'})
    if dep: print('   (deprecated, không chặn):', dep[:5])
sys.exit(1 if total_fail else 0)
