<?php // Xoá token → quay về Secret Key; lỗi token tự gỡ
define('T_STEP', 'back'); require '/test/lib.php'; require '/test/token/tlib.php';
t_boot(true);
t_save_connect(['site_token' => '']);
t_log('error_cleared', get_option('adsdefender_last_error', '') === '');
$n = t_http_count();
t_log('sync', adsdefender_sync_now());
t_log('http', t_http_since($n));
t_log('notice', t_notices());
t_log('leak', t_leak_scan());
t_snapshot('end');
