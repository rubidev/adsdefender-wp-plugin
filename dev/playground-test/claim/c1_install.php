<?php // Cài CanhClick 1.1.0 (gói đã phát hành), cấu hình bằng Secret Key như site thật
define('T_STEP', 'install'); require '/test/lib.php'; require '/test/claim/clib.php';
t_flag('https');
t_boot(true);
WP_Filesystem();
update_option('adsdefender_modules', ['security' => 1, 'marketing' => 1]);
$r = unzip_file('/test/build/canhclick-1.1.0.zip', WP_PLUGIN_DIR);
t_log('unzip', is_wp_error($r) ? $r->get_error_message() : 'ok');
$r = activate_plugin('canhclick/canhclick.php');
t_log('activate', is_wp_error($r) ? $r->get_error_message() : 'ok');
update_option('adsdefender_settings', array_merge(t_opts(), [
    'api_url' => 'https://track.saigon.pro/', 'secret' => T_SECRET, 'site_id' => 5, 'enabled' => 1, 'block_action' => '403',
    'admin_log_enabled' => 1, 'fw_enabled' => 1, 'ua_enabled' => 1,
]));
update_option('adsdefender_manual_ips', [['ip' => '192.0.2.10', 'note' => 'IP thủ công', 'added' => current_time('mysql'), 'source' => 'manual']], false);
update_option('adsdefender_tracking', ['tracksg_enabled' => 1, 'tracksg_id' => '', 'gtm_id' => 'GTM-TEST'], false);
adsdefender_settings(true);
t_log('sync', adsdefender_sync_now());
t_snapshot('before');
