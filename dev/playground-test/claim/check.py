import glob, json, os, sys

HERE = os.path.dirname(os.path.abspath(__file__))
total_fail = 0
# Bản mới = gói vừa build (build/canhclick-X.zip khác 1.1.0)
NEW = next((os.path.basename(z)[10:-4] for z in glob.glob(os.path.join(HERE, 'build', 'canhclick-*.zip'))
            if not z.endswith('-1.1.0.zip')), '?')
for d in sorted(glob.glob(os.path.join(HERE, 'out-php*'))):
    run = os.path.basename(d)[4:]
    rows = [json.loads(l) for l in open(os.path.join(d, 'results.jsonl'), encoding='utf-8')]
    get = lambda step, k: next((r['v'] for r in rows if r['step'] == step and r['k'] == k), None)
    has = lambda step, k: any(r['step'] == step and r['k'] == k for r in rows)
    snap = lambda lbl: next((r['v'] for r in rows if r['k'] == f'snapshot:{lbl}'), {}) or {}
    ends = {r['step'] for r in rows if r['k'] == 'end'}
    pages = [r['v'] for r in rows if r['k'] == 'page']
    before, after = snap('before'), snap('after_claim')
    fr_http = get('firstrun', 'http') or []
    claims = [r for r in fr_http if r.get('claim')]
    syncs = [r for r in fr_http if not r.get('claim')]
    c = claims[0] if claims else {}
    passed = lambda step: has(step, 'not_blocked')
    stopped = lambda step: has(step, 'start') and not has(step, 'not_blocked')
    checks = [
        ('mọi bước chạy hết', ends >= {'install', 'update', 'firstrun', 'pending', 'clear', 'rotate', 'fail', 'env', 'button', 'pages', 'end'}),
        ('không FATAL', not any(r['k'] == 'FATAL' for r in rows)),
        ('không lỗi/cảnh báo PHP từ plugin', not any(r['k'] == 'php_error' for r in rows)),
        # ── Nâng cấp
        ('1.1.0 cài, đồng bộ bằng Secret Key', get('install', 'activate') == 'ok' and get('install', 'sync') is True),
        (f'1.1.0 được mời lên {NEW}, cập nhật OK, vẫn active', get('update', 'offer') == NEW and get('update', 'upgrade') is True
            and get('update', 'active_after_upgrade') == ['canhclick/canhclick.php']),
        (f'{NEW} nạp, chỉ 1 plugin CanhClick {NEW}', get('firstrun', 'version') == NEW
            and [v for f, v in after.get('plugins', {}).items() if 'akismet' not in f and 'hello' not in f] == [f'CanhClick {NEW}']),
        # ── Claim lần đầu (cron)
        (f'lần đầu chạy {NEW}: hẹn claim ngay', get('firstrun', 'event_scheduled') is True),
        ('claim POST đúng: domain, idSite=5, challenge 48 ký tự, không gửi token/secret',
            len(claims) == 1 and c.get('method') == 'POST' and sorted(c.get('keys', [])) == ['challenge', 'domain', 'idSite']
            and c.get('domain') == 'shop.khach.vn' and str(c.get('idSite')) == '5' and c.get('challenge_len') == 48),
        ('máy chủ đọc được challenge qua REST route (200, khớp, no-cache)', c.get('read_status') == 200 and c.get('read_matches') is True and c.get('read_nocache') is True),
        ('lưu token + Site ID + api_url, bỏ Secret Key', get('firstrun', 'saved') == {'token_ok': True, 'site_id': 5, 'api_url': 'https://track.saigon.pro/', 'secret_gone': True}),
        ('TrackSG ID = Site ID, GTM giữ nguyên', get('firstrun', 'tracksg_id') == '5' and get('firstrun', 'gtm_kept') == 'GTM-TEST'),
        ('đồng bộ ngay bằng token, không i_am_super_user', [r['action'] for r in syncs] == ['getBlockedIPs', 'getBlockedVisitors']
            and all(r['auth'] == 'token' and not r['has_super'] and r['code'] == 200 for r in syncs) and not get('firstrun', 'last_error')),
        ('trạng thái: thành công, nguồn tự động, đã xoá challenge + khoá', (get('firstrun', 'claim') or {}).get('last_ok') is True
            and get('firstrun', 'claim')['source'] == 'auto' and not get('firstrun', 'claim')['pending_transient'] and not get('firstrun', 'claim')['lock']),
        ('route khi không chờ claim → 404, không lộ gì', get('firstrun', 'route_idle') == {'status': 404, 'data': {'code': 'not_found'}}),
        ('IP máy chủ xác minh không bao giờ bị khoá', get('firstrun', 'verifier_never_block') is True and get('clear', 'lockouts_verifier') is False),
        # ── Firewall / chặn IP khi đang chờ claim
        ('đang chờ claim: IP bị chặn + UA sqlmap vẫn đọc được challenge (?rest_route=)', passed('route_pending')
            and get('route_pending', 'route') == {'status': 200, 'data': {'challenge': 'abcDEF0123456789abcDEF0123456789abcDEF0123456789'}}),
        ('đang chờ claim: /wp-json/… cũng không bị chặn', passed('pretty_route_pending')),
        ('đang chờ claim: URL khác của cùng IP vẫn bị chặn', stopped('other_url_pending')),
        ('không chờ claim: IP bị chặn vào route → bị chặn', stopped('route_idle_blocked_ip')),
        ('IP máy chủ xác minh (UA CanhClick-TokenVerifier) không bị chặn', passed('verifier_ip_other_url')),
        # ── Đổi token phía máy chủ
        ('máy chủ đổi token: 403 → claim lại → sync lại OK', get('rotate', 'http') == ['getBlockedIPs:403', 'claim:ok', 'getBlockedIPs:200', 'getBlockedVisitors:200']
            and get('rotate', 'new_token_saved') is True and not get('rotate', 'last_error')),
        # ── Lỗi + backoff + đường lui Secret Key
        ('claim lỗi: vẫn đồng bộ bằng Secret Key như 1.1.0', get('fail', 'cron1') == ['claim:site_not_found', 'getBlockedIPs:super:200', 'getBlockedVisitors:super:200']
            and not get('fail', 'last_error')),
        ('lỗi lần 1 → chờ 15 phút, cron kế không gọi lại', (get('fail', 'claim1') or {}).get('code') == 'site_not_found'
            and get('fail', 'claim1')['fails'] == 1 and 880 <= get('fail', 'claim1')['wait'] <= 900 and get('fail', 'cron2_claims') == 0),
        ('429 → rate_limited, chờ ≥ 10 phút (lần 2 = 1 giờ)', get('fail', 'manual_429') == {'ok': False, 'code': 'rate_limited'}
            and get('fail', 'claim2')['http'] == 429 and 3580 <= get('fail', 'claim2')['wait'] <= 3600),
        ('backoff 15 phút → 1 giờ → 6 giờ → 24 giờ', get('fail', 'backoff_steps') == [900, 3600, 21600, 86400, 86400, 86400]),
        ('lỗi hiện giải thích tiếng Việt ở trang cài đặt', get('fail', 'status_html_has_text') is True),
        # ── Môi trường không xác minh được
        ('không HTTPS: không gọi máy chủ, báo hướng dẫn, ẩn nút', get('env', 'manual') == {'ok': False, 'code': 'env_no_https'} and get('env', 'calls') == 0
            and get('env', 'status') == {'has_msg': True, 'has_button': False}),
        ('localhost / IP / tên miền nội bộ bị nhận diện', get('env', 'env_matrix') == {'http://shop.khach.vn': 'env_no_https', 'https://localhost': 'env_local',
            'https://192.168.1.10': 'env_local', 'https://shop.local': 'env_local', 'https://intranet': 'env_local', 'https://shop.khach.vn': ''}),
        # ── Nút bấm
        ('nút: không quyền / sai nonce → dừng, không gọi máy chủ', str(get('button', 'anon')).startswith('DIE') and str(get('button', 'bad_nonce')).startswith('DIE')
            and get('button', 'calls_before_ok') == 0),
        ('nút: thành công → redirect cc_claim=ok, lưu qua sanitize', 'cc_claim=ok' in str(get('button', 'ok'))
            and get('button', 'saved') == {'token_ok': True, 'site_id': 5, 'secret_gone': True}),
        ('tab Kết nối: thông báo, nguồn "tự động", có nút', get('button', 'connect_tab') == {'notice_ok': True, 'source_auto': True, 'button': True}),
        ('token dán tay → nguồn "dán tay"', get('button', 'source_manual') == 'manual' and get('button', 'source_back_auto') == 'auto'),
        (f'{len(pages)} trang/tab admin: không exception', len(pages) == 30 and all(not p['exception'] for p in pages)),
        # ── Không lộ
        ('token / secret không nằm trong log, last_error, trạng thái claim, request claim', get('end', 'leaks') == []),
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
