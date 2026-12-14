<?php // Nút "Lấy token tự động": cần quyền + nonce; thành công → redirect cc_claim=ok
define('T_STEP', 'button'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(true);
require_once ABSPATH . 'wp-admin/includes/admin.php';
// Như admin_init của plugin: lưu cài đặt trong admin đi qua sanitize (đường thật của nút bấm)
register_setting('adsdefender', 'adsdefender_settings', ['sanitize_callback' => 'adsdefender_sanitize_settings']);
$n = t_http_count();
wp_set_current_user(0);
t_log('anon', t_admin_post('adsdefender_claim_token', ['_wpnonce' => 'x']));
wp_set_current_user(1);
t_log('bad_nonce', t_admin_post('adsdefender_claim_token', ['_wpnonce' => 'sai']));
t_log('calls_before_ok', count(t_http_since($n)));
t_log('ok', t_admin_post('adsdefender_claim_token', ['_wpnonce' => wp_create_nonce('adsdefender_claim_token')]));
t_log('claim', t_claim_view());
$o = t_opts();
t_log('saved', ['token_ok' => ($o['site_token'] ?? '') === t_server()['token'], 'site_id' => $o['site_id'] ?? null,
    'secret_gone' => !array_key_exists('secret', $o) || $o['secret'] === '']);
ob_start(); $_GET = ['cc_claim' => 'ok']; adsdefender_fraud_tab_connect(); $h = ob_get_clean();
t_log('connect_tab', ['notice_ok' => strpos($h, 'Đã lấy Token CanhClick') !== false, 'source_auto' => strpos($h, 'lấy tự động') !== false,
    'button' => strpos($h, 'action=adsdefender_claim_token') !== false]);
// Dán token tay (đúng định dạng, không phải token claim) → nguồn "dán tay"
$o['site_token'] = 'cc_5_' . str_repeat('c3', 20); update_option('adsdefender_settings', $o); adsdefender_settings(true);
t_log('source_manual', adsdefender_token_source());
$o['site_token'] = t_server()['token']; update_option('adsdefender_settings', $o); adsdefender_settings(true);
t_log('source_back_auto', adsdefender_token_source());
