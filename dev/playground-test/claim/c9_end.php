<?php // Kiểm tra cuối: không lộ token / secret; tắt plugin dọn event claim
define('T_STEP', 'end'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(true);
t_log('leaks', t_leaks());
t_log('notice', t_notices());
t_snapshot('end');
