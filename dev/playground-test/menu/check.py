import glob, json, os
HERE = os.path.dirname(os.path.abspath(__file__))
fail_all = 0
for d in sorted(glob.glob(os.path.join(HERE, 'out-php*'))):
    p = os.path.join(d, 'menu.json')
    if not os.path.exists(p):
        print(f'── {os.path.basename(d)}: KHÔNG có menu.json'); fail_all += 1; continue
    R = json.load(open(p, encoding='utf-8'))
    forms = R.get('forms', [])
    bad_forms = [f for f in forms if f['missing_on_form'] or f['not_in_section'] or f['changed_on_resave']]
    ms = R['moved_save']; lg = R['legacy']; st = R['subtabs']; nc = R['fraud_not_connected']
    checks = [
        (f"{len(R['tabs'])} tab mở được, không exception", len(R['tabs']) == 27 and not any(t['exception'] for t in R['tabs'].values())),
        (f"{len(forms)} form: ô trên form khớp đúng mục, lưu lại không đổi giá trị nào", len(forms) >= 12 and not bad_forms),
        ('mọi mục cài đặt đều có đúng 1 tab', R['sections_without_tab'] == [] and R['sections_on_two_tabs'] == []),
        ('IP khách & Máy chủ lưu được (web_server, AbuseIPDB, bỏ chọn proxy / vị trí)', ms['net_ip'] == ['apache', 'k2', 0, 0]),
        ('Trang chặn lưu được Hành động khi chặn', ms['block_page'] == ['blank', 'T2']),
        ('Quy tắc tự động lưu được (tắt click ảo, bỏ chọn gclid / ghi log)', ms['fraud_rules'] == [0, 0, 0, 120]),
        ('lưu Live Traffic không đụng quy tắc click ảo', ms['live_keeps_cf'] == [0, 'lock', 1]),
        ('lưu IP khách không đụng kết nối', ms['connect_untouched_by_net'] == ['https://track.saigon.pro/', 5]),
        ('link cũ: fraud&connect → Cài đặt → Kết nối, fraud&live → Live Traffic', lg['fraud&connect'] == ['adsdefender-settings', 'connect']
            and lg['fraud&live'] == ['adsdefender-live', ''] and lg['system&connect'] == ['adsdefender-settings', 'connect'] and lg['fraud&log'] is None),
        ('tab con: ?tab=scan mở Quét mã độc; ?tab=events → "Nhật ký" + hàng tab con; tab lạ → mặc định',
            st['scan_opens_scanner'] and st['events_parent_active'] and st['events_subnav'] and st['unknown_tab_default'] and st['top_nav_count'] == 6),
        ('chưa kết nối: trang Chống click ảo nhắc sang Cài đặt → Kết nối, mở Nhật ký chặn', nc['notice'] and nc['default_log']),
    ]
    n_ok = sum(1 for _, ok in checks if ok)
    print(f'── {os.path.basename(d)[4:]}: {n_ok}/{len(checks)}')
    for name, ok in checks:
        print(('   ✅ ' if ok else '   ❌ ') + name)
    for f in bad_forms:
        print('      ✗', f['tab'], f['section'], {k: v for k, v in f.items() if k in ('missing_on_form', 'not_in_section', 'changed_on_resave') and v})
    fail_all += len(checks) - n_ok
raise SystemExit(1 if fail_all else 0)
