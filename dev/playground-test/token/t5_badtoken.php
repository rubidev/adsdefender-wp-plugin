<?php // Token sai (đúng định dạng, máy chủ trả 403): báo lỗi, giữ nguyên danh sách IP
define('T_STEP', 'badtoken'); require '/test/lib.php'; require '/test/token/tlib.php';
t_boot(true);
$ips_before = get_option('adsdefender_blocked_ips');
$vis_before = get_option('adsdefender_blocked_visitors');
t_save_connect(['site_token' => T_TOKEN_BAD]);
$n = t_http_count();
t_log('sync', adsdefender_sync_now());
t_log('http', t_http_since($n));
t_log('last_error', get_option('adsdefender_last_error', ''));
t_log('ips_kept', get_option('adsdefender_blocked_ips') === $ips_before && !empty($ips_before));
t_log('visitors_kept', get_option('adsdefender_blocked_visitors') === $vis_before);
t_log('notice', t_notices());
t_log('detect', t_ajax('adsdefender_detect_matomo', ['nonce' => wp_create_nonce('adsdefender_detect_matomo'),
    'api_url' => 'https://track.saigon.pro/', 'site_token' => T_TOKEN_BAD]));
t_log('detect_badformat', t_ajax('adsdefender_detect_matomo', ['nonce' => wp_create_nonce('adsdefender_detect_matomo'),
    'api_url' => 'https://track.saigon.pro/', 'site_token' => 'cc_x']));
// Cron cũng không xoá danh sách
do_action('adsdefender_sync_cron');
t_log('ips_kept_after_cron', get_option('adsdefender_blocked_ips') === $ips_before);
t_log('leak', t_leak_scan());
