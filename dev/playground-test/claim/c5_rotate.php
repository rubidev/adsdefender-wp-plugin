<?php // Máy chủ đổi token → cron sync nhận 403 → tự claim lại → sync lại OK
define('T_STEP', 'rotate'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(false, true);
$srv = t_server(); $srv['token'] = 'cc_5_' . str_repeat('b2', 20); t_server_save($srv);
$n = t_http_count();
do_action('adsdefender_sync_cron');
$h = t_http_since($n);
t_log('http', array_map(function ($r) { return isset($r['claim']) ? 'claim:' . $r['code'] : $r['action'] . ':' . $r['code']; }, $h));
t_log('new_token_saved', (t_opts()['site_token'] ?? '') === $srv['token']);
t_log('last_error', get_option('adsdefender_last_error', ''));
t_log('claim', t_claim_view());
