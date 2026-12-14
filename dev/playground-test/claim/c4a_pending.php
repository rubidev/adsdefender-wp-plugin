<?php // Giả một claim đang chờ (challenge trong transient) cho bước request từ ngoài
define('T_STEP', 'pending'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(false, true);
set_transient('adsdefender_token_challenge', 'abcDEF0123456789abcDEF0123456789abcDEF0123456789', 300);
t_log('set', true);
