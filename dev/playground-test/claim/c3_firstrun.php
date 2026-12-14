<?php // Request cron đầu tiên của 1.2.0: hẹn claim, chạy claim → token + Site ID, bỏ secret, sync
define('T_STEP', 'firstrun'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(false, true);
t_log('version', ADSDEFENDER_VERSION);
t_log('event_scheduled', (bool) wp_next_scheduled('adsdefender_claim_token_event'));
t_log('verifier_never_block', adsdefender_never_block('103.209.35.134'));
$n = t_http_count();
do_action('adsdefender_claim_token_event');
t_log('http', t_http_since($n));
$o = t_opts();
t_log('saved', ['token_ok' => (bool) preg_match('/^cc_5_[0-9a-f]{40}$/', $o['site_token'] ?? ''), 'site_id' => $o['site_id'] ?? null,
    'api_url' => $o['api_url'] ?? null, 'secret_gone' => !array_key_exists('secret', $o) || $o['secret'] === '']);
t_log('tracksg_id', (get_option('adsdefender_tracking') ?: [])['tracksg_id'] ?? null);
t_log('gtm_kept', (get_option('adsdefender_tracking') ?: [])['gtm_id'] ?? null);
t_log('claim', t_claim_view());
t_log('last_error', get_option('adsdefender_last_error', ''));
t_log('blocked_ips', get_option('adsdefender_blocked_ips'));
t_snapshot('after_claim');
// Route khi KHÔNG có claim đang chờ → 404
$r = rest_do_request(new WP_REST_Request('GET', '/adsdefender/v1/token-challenge'));
t_log('route_idle', ['status' => $r->get_status(), 'data' => $r->get_data()]);
