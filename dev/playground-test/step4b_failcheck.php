<?php // Sau khi cron lỗi: vẫn là bản chuyển tiếp, vẫn bảo vệ, có thông báo lỗi + giờ thử lại
define('T_STEP', 'failcheck'); require '/test/lib.php';
t_boot(true);
t_log('notice', t_notices());
t_log('next_cron_in_s', ($n = wp_next_scheduled('adsdefender_cc_migrate')) ? $n - time() : null);
delete_option('adsdefender_last_error');
t_log('sync', adsdefender_sync_now());
t_snapshot('failed');
