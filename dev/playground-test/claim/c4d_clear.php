<?php // Hết claim đang chờ
define('T_STEP', 'clear'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(false, true);
delete_transient('adsdefender_token_challenge');
t_log('lockouts_verifier', adsdefender_check_lockout('103.209.35.134'));
