<?php // Menu 1.3.0: mỗi tab có form → ô trên form khớp đúng mục (section), lưu lại không làm
// đổi / mất cài đặt nào, ô dời chỗ vẫn lưu được, link cũ chuyển đúng chỗ, tab con hiển thị đúng.
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user(1);
set_current_screen('dashboard');
$R = [];
function m_p(string $s): void { file_put_contents('/out/progress.txt', $s . "\n", FILE_APPEND); }
m_p('start');

// Cài đặt khác mặc định cho các ô đã dời chỗ — lưu tab nào cũng không được làm đổi
$seed = ['enabled' => 1, 'log_enabled' => 1, 'cf_enabled' => 1, 'cf_mode' => 'flag', 'cf_clicks' => 4, 'cf_hours' => 12,
         'cf_bot' => 1, 'cf_ti' => 0, 'cf_gclid' => 1, 'cf_subnet' => 1, 'cf_subnet_n' => 7,
         'lockout_duration' => 600, 'ban_threshold' => 5, 'ban_period' => 14, 'ban_limit_htaccess' => 200,
         'behind_cloudflare' => 1, 'behind_proxy' => 1, 'trusted_proxies' => "203.0.113.10", 'web_server' => 'nginx',
         'abuseipdb_key' => 'abusekey123', 'geo_enabled' => 1, 'geo_provider' => 'ipapi', 'geo_key_i2l' => 'i2lkey123', 'geo_key' => 'ipapikey123',
         'block_action' => 'redirect', 'redirect_url' => 'https://example.org/', 'bp_title' => 'Tiêu đề thử', 'bp_promo' => 0,
         'lt_enabled' => 1, 'lt_skip_admins' => 0, 'lt_hours' => 48, 'lt_max_rows' => 20000,
         'api_url' => 'https://track.saigon.pro/', 'site_id' => 5, 'secret' => 'test-secret'];
$o = get_option('adsdefender_settings', []);
update_option('adsdefender_settings', array_merge(is_array($o) ? $o : [], $seed));
// lưu thẳng không qua sanitize để giá trị seed giữ nguyên
global $wpdb;
$wpdb->update($wpdb->options, ['option_value' => maybe_serialize(array_merge(is_array($o) ? $o : [], $seed))], ['option_name' => 'adsdefender_settings']);
wp_cache_delete('adsdefender_settings', 'options'); wp_cache_delete('alloptions', 'options');
adsdefender_settings(true);

$pages = [
  'adsdefender-live'      => ['adsdefender_page_live',      ['']],
  'adsdefender-fraud'     => ['adsdefender_page_fraud',     ['log','manual','whitelist','rules','groups','tools']],
  'adsdefender-security'  => ['adsdefender_page_security',  ['firewall','login','hardening','scanner','filemonitor','threat','events','adminlog']],
  'adsdefender-marketing' => ['adsdefender_page_marketing', ['contact','popup','leads','utm','scripts']],
  'adsdefender-settings'  => ['adsdefender_page_general',   ['connect','network','blockpage','notify','access','modules','update']],
];

function m_render(string $fn, string $slug, string $tab): string {
    $_GET = ['page' => $slug] + ($tab !== '' ? ['tab' => $tab] : []);
    $GLOBALS['plugin_page'] = $slug;
    ob_start();
    try { $fn(); } catch (\Throwable $e) { echo '<!--EXC ' . $e->getMessage() . '-->'; }
    return ob_get_clean();
}

/** Các form cài đặt trên trang → [section, giá trị trình duyệt gửi, các khoá có ô]. Đọc bằng regex:
 *  DOMDocument làm sập PHP 7.4 của Playground (WebAssembly) với HTML trang Live Traffic. */
function m_attr(string $tag, string $a): ?string {
    if (!preg_match('/\s' . $a . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m)) {
        return preg_match('/\s' . $a . '(\s|>|\/)/i', $tag) ? '' : null;
    }
    return html_entity_decode($m[2] !== '' ? $m[2] : ($m[3] ?? '') . ($m[4] ?? ''), ENT_QUOTES, 'UTF-8');
}
function m_forms(string $html): array {
    $out = [];
    preg_match_all('#<form\b[^>]*>(.*?)</form>#is', $html, $fm);
    foreach ($fm[1] as $body) {
        if (strpos($body, 'adsdefender_settings[_section]') === false) continue;
        $body = preg_replace('#<script\b.*?</script>#is', '', $body);
        $pairs = []; $keys = [];
        preg_match_all('#<(input)\b([^>]*)>|<(select)\b([^>]*)>(.*?)</select>|<(textarea)\b([^>]*)>(.*?)</textarea>#is', $body, $els, PREG_SET_ORDER);
        foreach ($els as $e) {
            $tag = strtolower($e[1] ?: ($e[3] ?? '') ?: ($e[6] ?? ''));
            $at  = ' ' . ($tag === 'input' ? $e[2] : ($tag === 'select' ? $e[4] : $e[7]));
            $name = (string) m_attr($at, 'name');
            if (strpos($name, 'adsdefender_settings[') !== 0 || m_attr($at, 'disabled') !== null) continue;
            if (preg_match('/^adsdefender_settings\[([a-z0-9_]+)\]/', $name, $mm) && $mm[1] !== '_section') $keys[$mm[1]] = 1;
            if ($tag === 'input') {
                $type = strtolower((string) m_attr($at, 'type'));
                if (in_array($type, ['submit', 'button'], true)) continue;
                if (in_array($type, ['checkbox', 'radio'], true)) {
                    if (m_attr($at, 'checked') === null) continue;
                    $v = m_attr($at, 'value'); $v = $v === null ? 'on' : $v;
                } else {
                    $v = (string) m_attr($at, 'value');
                }
            } elseif ($tag === 'select') {
                preg_match_all('#<option\b([^>]*)>#i', $e[5], $ops);
                $v = null;
                foreach ($ops[1] as $op) {
                    $ov = (string) m_attr(' ' . $op, 'value');
                    if ($v === null) $v = $ov;
                    if (m_attr(' ' . $op, 'selected') !== null) { $v = $ov; break; }
                }
                $v = (string) $v;
            } else {
                $v = html_entity_decode($e[8], ENT_QUOTES, 'UTF-8');
            }
            $pairs[] = rawurlencode($name) . '=' . rawurlencode($v);
        }
        parse_str(implode('&', $pairs), $p);
        $in = $p['adsdefender_settings'] ?? [];
        $out[] = ['section' => $in['_section'] ?? '', 'in' => $in, 'keys' => array_keys($keys)];
    }
    return $out;
}

$sections = adsdefender_settings_sections();
$seen = [];
foreach ($pages as $slug => [$fn, $tabs]) foreach ($tabs as $tab) {
    m_p("render $slug $tab");
    $html = m_render($fn, $slug, $tab);
    m_p('forms');
    $id = $slug . ($tab !== '' ? "&tab=$tab" : '');
    foreach (m_forms($html) as $f) {
        $sec  = $f['section'];
        $want = $sections[$sec] ?? null;
        $before = get_option('adsdefender_settings');
        m_p('sanitize ' . $f['section']);
        $after  = adsdefender_sanitize_settings($f['in']);
        $changed = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) {
            // Ô chưa từng lưu (null) được điền mặc định khi lưu — bình thường, không tính
            if (!array_key_exists($k, $before)) continue;
            if (($before[$k] ?? null) != ($after[$k] ?? null)) $changed[$k] = [$before[$k] ?? null, $after[$k] ?? null];
        }
        $seen[$sec][] = $id;
        $R['forms'][] = ['tab' => $id, 'section' => $sec,
            // wt_rss_version: khoá bỏ đi từ trước (không ô, không code dùng) — biết trước, bỏ qua
            'missing_on_form' => $want === null ? ['(mục lạ)'] : array_values(array_diff($want, $f['keys'], ['wt_rss_version'])),
            'not_in_section'  => $want === null ? [] : array_values(array_diff($f['keys'], $want)),
            'changed_on_resave' => $changed];
    }
    $R['tabs'][$id] = ['exception' => strpos($html, '<!--EXC') !== false, 'bytes' => strlen($html)];
}
$R['sections_without_tab'] = array_values(array_diff(array_keys($sections), array_keys($seen)));
$R['sections_on_two_tabs'] = array_keys(array_filter($seen, function ($t) { return count($t) > 1; }));

m_p('moved');
// Ô đã dời chỗ vẫn lưu được ở chỗ mới
$save = function (string $sec, array $in) {
    $new = adsdefender_sanitize_settings(['_section' => $sec] + $in);
    update_option('adsdefender_settings', $new); adsdefender_settings(true);
    return $new;
};
$cur = get_option('adsdefender_settings');
$net = $save('net_ip', ['behind_cloudflare' => 1, 'web_server' => 'apache', 'trusted_proxies' => '', 'abuseipdb_key' => 'k2',
                        'geo_enabled' => 0, 'geo_provider' => 'ipapi', 'geo_key_i2l' => '', 'geo_key' => '']);
$blk = $save('block_page', ['block_action' => 'blank', 'redirect_url' => '', 'bp_title' => 'T2', 'bp_message' => '', 'bp_contact' => '', 'bp_promo' => 1]);
$rul = $save('fraud_rules', ['enabled' => 1, 'cf_enabled' => 0, 'cf_mode' => 'lock', 'cf_clicks' => 3, 'cf_hours' => 24, 'cf_subnet_n' => 5,
                             'lockout_duration' => 120, 'ban_threshold' => 2, 'ban_period' => 3, 'ban_limit_htaccess' => 50]);
$lt  = $save('live_traffic', ['lt_enabled' => 1, 'lt_skip_admins' => 1, 'lt_hours' => 24, 'lt_max_rows' => 10000]);
$R['moved_save'] = [
  'net_ip'       => [$net['web_server'] ?? null, $net['abuseipdb_key'] ?? null, (int) ($net['behind_proxy'] ?? -1), (int) ($net['geo_enabled'] ?? -1)],
  'block_page'   => [$blk['block_action'] ?? null, $blk['bp_title'] ?? null],
  'fraud_rules'  => [(int) ($rul['cf_enabled'] ?? -1), (int) ($rul['cf_gclid'] ?? -1), (int) ($rul['log_enabled'] ?? -1), (int) ($rul['lockout_duration'] ?? -1)],
  'live_keeps_cf'=> [(int) ($lt['cf_enabled'] ?? -1), $lt['cf_mode'] ?? null, (int) ($lt['lt_skip_admins'] ?? -1)],
  'connect_untouched_by_net' => [$net['api_url'] ?? null, (int) ($net['site_id'] ?? 0)],
];

m_p('legacy');
// Link cũ
$R['legacy'] = [
  'fraud&connect' => adsdefender_legacy_page_target('adsdefender-fraud', 'connect', ''),
  'fraud&live'    => adsdefender_legacy_page_target('adsdefender-fraud', 'live', ''),
  'system&connect'=> adsdefender_legacy_page_target('adsdefender-system', 'settings', 'connect'),
  'fraud&log'     => adsdefender_legacy_page_target('adsdefender-fraud', 'log', ''),
];

// Tab con: ?tab=scan → Quét mã độc; ?tab=events → cha "Nhật ký" active + hàng tab con
$h = m_render('adsdefender_page_security', 'adsdefender-security', 'scan');
$h2 = m_render('adsdefender_page_security', 'adsdefender-security', 'events');
$h3 = m_render('adsdefender_page_security', 'adsdefender-security', 'xyz');
$R['subtabs'] = [
  'scan_opens_scanner'  => strpos($h, 'sec_scanner') !== false,
  'scan_parent_active'  => (bool) preg_match('/nav-tab nav-tab-active"[^>]*>🦠 Quét &amp; Giám sát|class="nav-tab nav-tab-active">🦠 Quét & Giám sát/u', $h),
  'events_parent_active'=> strpos($h2, 'nav-tab nav-tab-active">📋 Nhật ký') !== false,
  'events_subnav'       => strpos($h2, '<strong style="padding:0 4px">Sự kiện bảo mật</strong>') !== false && strpos($h2, 'tab=adminlog') !== false,
  'top_nav_count'       => substr_count($h2, 'class="nav-tab '),
  'unknown_tab_default' => strpos($h3, 'nav-tab nav-tab-active">🛡️ Firewall') !== false,
];
// Trang chống click ảo khi chưa kết nối → nhắc sang Cài đặt → Kết nối
$o = get_option('adsdefender_settings'); unset($o['site_id']);
$wpdb->update($wpdb->options, ['option_value' => maybe_serialize($o)], ['option_name' => 'adsdefender_settings']);
wp_cache_delete('alloptions', 'options'); wp_cache_delete('adsdefender_settings', 'options'); adsdefender_settings(true);
$h = m_render('adsdefender_page_fraud', 'adsdefender-fraud', '');
$R['fraud_not_connected'] = ['notice' => strpos($h, 'tab=connect') !== false && strpos($h, 'Chưa kết nối') !== false,
                             'default_log' => strpos($h, 'nav-tab nav-tab-active">🚫 Nhật ký chặn') !== false];
file_put_contents('/out/menu.json', json_encode($R, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo 'done';
