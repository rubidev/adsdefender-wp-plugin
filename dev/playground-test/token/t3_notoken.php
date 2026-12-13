<?php // 1.1.0 chưa có token: chạy như 1.0.0 (Secret Key)
define('T_STEP', 'notoken'); require '/test/lib.php'; require '/test/token/tlib.php';
t_boot(true);
t_snapshot('after_update');
$n = t_http_count();
t_log('sync', adsdefender_sync_now());
t_log('http', t_http_since($n));
t_log('last_error', get_option('adsdefender_last_error', ''));
t_log('blocked_ips', get_option('adsdefender_blocked_ips'));
t_log('can_manage_groups', adsdefender_can_manage_site_groups());
