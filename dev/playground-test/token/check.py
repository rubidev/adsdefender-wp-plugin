import glob, json, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
total_fail = 0
for d in sorted(glob.glob(os.path.join(HERE, 'out-php*'))):
    run = os.path.basename(d)[4:]
    rows = [json.loads(l) for l in open(os.path.join(d, 'results.jsonl'), encoding='utf-8')]
    get = lambda step, k: next((r['v'] for r in rows if r['step'] == step and r['k'] == k), None)
    snap = lambda lbl: next((r['v'] for r in rows if r['k'] == f'snapshot:{lbl}'), {}) or {}
    before, upd = snap('before'), snap('after_update')
    ends = {r['step'] for r in rows if r['k'] == 'end'}
    pages = [r['v'] for r in rows if r['k'] == 'page']
    http = lambda step, k='http': get(step, k) or []
    acts = lambda reqs: sorted(r.get('action') for r in reqs)
    all_super = lambda reqs: bool(reqs) and all(r['auth'] == 'super' and 'site_token' not in r['keys'] for r in reqs)
    all_token = lambda reqs: bool(reqs) and all(r['auth'] == 'token' and not r['has_super'] for r in reqs)
    ok_resp = lambda v: isinstance(v, dict) and v.get('success') is True
    err_resp = lambda v, s: isinstance(v, dict) and v.get('success') is False and s in str(v.get('data'))
    leaks = [get(s, 'leak') or {} for s in ('token', 'badtoken', 'back')]
    same = lambda k: before.get(k) == upd.get(k)
    TOKEN_IPS = ['203.0.113.5', '198.51.100.7', '203.0.113.99']
    checks = [
        ('7 bước đều chạy hết', ends >= {'install', 'update', 'notoken', 'token', 'badtoken', 'pages', 'back'}),
        ('không FATAL', not any(r['k'] == 'FATAL' for r in rows)),
        ('không lỗi/cảnh báo PHP từ plugin', not any(r['k'] == 'php_error' for r in rows)),
        # ── Nâng cấp 1.0.0 → 1.1.0
        ('1.0.0 cài + kích hoạt, đồng bộ bằng Secret Key', get('install', 'activate') == 'ok' and get('install', 'sync') is True and all_super(http('install'))),
        ('1.0.0 được mời lên 1.1.0', get('update', 'offer') == '1.1.0'),
        ('cập nhật thành công, vẫn active', get('update', 'upgrade') is True and get('update', 'active_after_upgrade') == ['canhclick/canhclick.php']),
        ('1.1.0 nạp, chỉ 1 plugin CanhClick 1.1.0', (get('notoken', 'loaded') or {}).get('version') == '1.1.0'
            and [v for f, v in upd.get('plugins', {}).items() if 'akismet' not in f and 'hello' not in f] == ['CanhClick 1.1.0']
            and upd.get('dirs') == {'adsdefender': False, 'canhclick': True}),
        # Cron: snapshot cài đặt chụp trước migration lần đầu của 1.0.0 (cùng request kích hoạt),
        # request sau 1.0.0 tự thêm selfip_detect / ti_sync → chỉ đòi cron cũ còn đủ
        ('cài đặt / IP thủ công / module / Telegram / bảng / cron giữ nguyên',
            all(same(k) for k in ('settings', 'manual_ips', 'modules', 'telegram', 'blocked_ips', 'tables'))
            and set(before.get('crons', [])) <= set(upd.get('crons', []))),
        # ── Không token
        ('không token: đồng bộ OK, chỉ gửi i_am_super_user', get('notoken', 'sync') is True and all_super(http('notoken'))
            and acts(http('notoken')) == ['getBlockedIPs', 'getBlockedVisitors'] and not get('notoken', 'last_error')),
        ('không token: vẫn quản lý được nhóm site', get('notoken', 'can_manage_groups') is True),
        # ── Token đúng
        ('token sai định dạng: không lưu, báo lỗi', get('token', 'bad_format_saved') == '' and 'bad_site_token' in (get('token', 'bad_format_error') or [])),
        ('token đúng: lưu được, Secret Key giữ nguyên', get('token', 'token_saved') is True and get('token', 'secret_kept') is True),
        ('token: đồng bộ IP + visitor OK, không gửi i_am_super_user', get('token', 'sync') is True and all_token(http('token', 'http_sync'))
            and acts(http('token', 'http_sync')) == ['getBlockedIPs', 'getBlockedVisitors'] and not get('token', 'last_error')),
        ('token: nhận đúng danh sách IP / visitor của máy chủ', get('token', 'blocked_ips') == TOKEN_IPS and get('token', 'visitors') == ['efb92be6b33b2ded']),
        ('token: getSiteGroups dùng token', get('token', 'groups_preview') == ['dien-lanh'] and all_token(http('token', 'http_groups'))),
        ('token: Tự động phát hiện điền Site ID 5', ok_resp(get('token', 'detect')) and get('token', 'detect')['data'].get('site_id') == 5
            and all_token(http('token', 'http_detect')) and acts(http('token', 'http_detect')) == ['getSitesList']),
        ('token: thêm / xoá nhóm bị chặn, không gọi máy chủ', err_resp(get('token', 'add_group'), 'Quản lý nhóm site do saigon.pro thực hiện')
            and err_resp(get('token', 'remove_group'), 'Quản lý nhóm site do saigon.pro thực hiện') and http('token', 'http_group_edit') == []),
        ('token: tab Cross-site có ghi chú, ẩn nút thêm / xoá', get('token', 'groups_tab') == {'note': True, 'add_btn': False, 'remove_btn': False, 'shows_tag': True}),
        ('ô Token CanhClick dạng mật khẩu', (get('token', 'connect_tab') or {}).get('field') is True),
        # ── Token sai (403)
        ('token sai: đồng bộ thất bại, last_error đúng', get('badtoken', 'sync') is False and get('badtoken', 'last_error') == 'Token CanhClick không hợp lệ'
            and all(r['code'] == 403 for r in http('badtoken')) and all_token(http('badtoken'))),
        ('token sai: GIỮ NGUYÊN danh sách IP / visitor (cả sau cron)', get('badtoken', 'ips_kept') is True and get('badtoken', 'visitors_kept') is True
            and get('badtoken', 'ips_kept_after_cron') is True),
        ('token sai: admin notice hiện', 'Token CanhClick không hợp lệ' in (get('badtoken', 'notice') or '')),
        ('token sai: Tự động phát hiện báo lỗi', err_resp(get('badtoken', 'detect'), 'Token CanhClick không hợp lệ')
            and err_resp(get('badtoken', 'detect_badformat'), 'không đúng định dạng')),
        (f'{len(pages)} trang/tab admin (đang có token sai): không exception', len(pages) == 26 and all(not p['exception'] for p in pages)),
        # ── Gỡ token
        ('gỡ token: lỗi tự xoá, quay về Secret Key', get('back', 'error_cleared') is True and get('back', 'sync') is True
            and all_super(http('back')) and get('back', 'notice') == ''),
        # ── Không lộ
        ('nhật ký quản trị / last_error không chứa token hay secret', all(l and not (l['token_ok'] or l['token_bad'] or l['secret']) for l in leaks)
            and leaks[-1].get('admin_log_rows_settings', 0) >= 3),
    ]
    fails = [n for n, ok in checks if not ok]
    total_fail += len(fails)
    print(f'── {run}: {len(checks) - len(fails)}/{len(checks)}')
    for n, ok in checks:
        print(('   ✅ ' if ok else '   ❌ ') + n)
    for r in rows:
        if r['k'] in ('FATAL', 'php_error', 'deprecated'):
            print('      ', r['step'], r['k'], r['v'])
sys.exit(1 if total_fail else 0)
