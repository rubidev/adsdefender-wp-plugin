<?php // Request admin đầu tiên với bản chuyển tiếp
define('T_STEP', 'bridge'); require '/test/lib.php';
t_boot(true);
t_log('cc_cron_scheduled', wp_next_scheduled('adsdefender_cc_migrate') ? 'yes' : 'no');
t_log('notice', t_notices());
t_snapshot('bridge');
// PHP 7.4: bản chuyển tiếp đã sửa match() → bật lại module Bảo mật cho các bước sau
if (PHP_VERSION_ID < 80000) { update_option('adsdefender_modules', ['security' => 1, 'marketing' => 1]); update_option('adsdefender_modules_pending', 1, false); t_log('php74_security_module', 'on'); }
