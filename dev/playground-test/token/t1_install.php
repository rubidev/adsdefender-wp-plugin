<?php // Cài CanhClick 1.0.0 (gói phát hành thật), cấu hình bằng Secret Key, đồng bộ
define('T_STEP', 'install'); require '/test/lib.php'; require '/test/token/tlib.php';
t_boot(true);
WP_Filesystem();
update_option('adsdefender_modules', ['security' => 1, 'marketing' => 1]);
$r = unzip_file('/test/build/canhclick-1.0.0.zip', WP_PLUGIN_DIR);
t_log('unzip', is_wp_error($r) ? $r->get_error_message() : 'ok');
$r = activate_plugin('canhclick/canhclick.php');
t_log('activate', is_wp_error($r) ? $r->get_error_message() : 'ok');
update_option('adsdefender_settings', array_merge((array) get_option('adsdefender_settings', []), [
    'api_url' => 'https://track.saigon.pro/', 'secret' => T_SECRET, 'site_id' => 5,
    'enabled' => 1, 'block_action' => '403', 'bp_title' => 'Tiêu đề trang chặn tự đặt', 'admin_log_enabled' => 1,
]));
update_option('adsdefender_manual_ips', [['ip' => '192.0.2.10', 'note' => 'IP thủ công', 'added' => current_time('mysql'), 'source' => 'manual']], false);
update_option('adsdefender_telegram', ['enabled' => 0, 'bot_token' => 'x', 'chat_id' => '1']);
adsdefender_settings(true);
$n = t_http_count();
t_log('sync', adsdefender_sync_now());
t_log('http', t_http_since($n));
t_snapshot('before');
