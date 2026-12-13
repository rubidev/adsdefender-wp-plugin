<?php // Nhập token: sai định dạng bị từ chối; token đúng → chỉ gửi site_token
define('T_STEP', 'token'); require '/test/lib.php'; require '/test/token/tlib.php';
t_boot(true);
require_once ABSPATH . 'wp-admin/includes/admin.php';

t_save_connect(['site_token' => 'cc_5_KHONGPHAIHEX']);
t_log('bad_format_saved', (string) (get_option('adsdefender_settings')['site_token'] ?? ''));
t_log('bad_format_error', array_column(get_settings_errors('adsdefender_settings'), 'code'));

t_save_connect(['site_token' => T_TOKEN_OK]);
t_log('token_saved', (get_option('adsdefender_settings')['site_token'] ?? '') === T_TOKEN_OK);
t_log('secret_kept', (get_option('adsdefender_settings')['secret'] ?? '') === T_SECRET);

$n = t_http_count();
t_log('sync', adsdefender_sync_now());
t_log('http_sync', t_http_since($n));
t_log('last_error', get_option('adsdefender_last_error', ''));
t_log('blocked_ips', get_option('adsdefender_blocked_ips'));
t_log('visitors', array_keys((array) get_option('adsdefender_blocked_visitors', [])));

$n = t_http_count();
t_log('groups_preview', array_keys(adsdefender_fetch_site_group_preview()));
t_log('http_groups', t_http_since($n));

$n = t_http_count();
t_log('detect', t_ajax('adsdefender_detect_matomo', ['nonce' => wp_create_nonce('adsdefender_detect_matomo'),
    'api_url' => 'https://track.saigon.pro/', 'site_token' => T_TOKEN_OK, 'secret' => '']));
t_log('http_detect', t_http_since($n));

$n = t_http_count();
t_log('add_group', t_ajax('adsdefender_add_group_tag', ['nonce' => wp_create_nonce('adsdefender_groups'), 'tag' => 'moi']));
t_log('remove_group', t_ajax('adsdefender_remove_group_tag', ['nonce' => wp_create_nonce('adsdefender_groups'), 'tag' => 'dien-lanh']));
t_log('http_group_edit', t_http_since($n));

ob_start(); adsdefender_fraud_tab_groups(); $h = ob_get_clean();
t_log('groups_tab', ['note' => strpos($h, 'Quản lý nhóm site do saigon.pro thực hiện') !== false,
    'add_btn' => strpos($h, 'ads-add-tag') !== false, 'remove_btn' => strpos($h, 'ads-remove-tag') !== false,
    'shows_tag' => strpos($h, 'dien-lanh') !== false]);
ob_start(); adsdefender_fraud_tab_connect(); $h = ob_get_clean();
t_log('connect_tab', ['field' => (bool) preg_match('/<input type="password" name="adsdefender_settings\[site_token\]"/', $h)]);
t_log('leak', t_leak_scan());
