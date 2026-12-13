<?php // Cài bản cũ, cấu hình như site thật, đồng bộ Matomo
define('T_STEP', 'install'); require '/test/lib.php';
t_boot(true);
WP_Filesystem();
// PHP 7.4: bản cũ dùng match() trong module Bảo mật → chỉ chạy được khi module này tắt
if (PHP_VERSION_ID < 80000) update_option('adsdefender_modules', ['security' => 0, 'marketing' => 1]);
$r = unzip_file('/test/build/old-' . T_OLD . '.zip', WP_PLUGIN_DIR);
t_log('unzip', is_wp_error($r) ? $r->get_error_message() : 'ok');
$r = activate_plugin('adsdefender/adsdefender.php');
t_log('activate', is_wp_error($r) ? $r->get_error_message() : 'ok');
update_option('adsdefender_settings', array_merge((array) get_option('adsdefender_settings', []), [
    'api_url' => 'https://track.saigon.pro/', 'secret' => 'test-secret', 'site_id' => 7,
    'enabled' => 1, 'block_action' => '403', 'bp_title' => 'Tiêu đề trang chặn tự đặt',
]));
update_option('adsdefender_manual_ips', [['ip' => '192.0.2.10', 'note' => 'IP thủ công', 'added' => current_time('mysql'), 'source' => 'manual']], false);
update_option('adsdefender_telegram', ['enabled' => 0, 'bot_token' => 'x', 'chat_id' => '1']);
if (PHP_VERSION_ID >= 80000) update_option('adsdefender_modules', ['security' => 1, 'marketing' => 1]);
if (function_exists('adsdefender_settings')) adsdefender_settings(true);
t_log('sync_old', adsdefender_sync_now());
t_snapshot('before');
