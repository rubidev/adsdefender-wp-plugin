<?php // Cron chuyển đổi chạy
define('T_STEP', 'cron'); require '/test/lib.php';
t_boot(false, true);
do_action('adsdefender_cc_migrate');
t_snapshot('after_cron');
