<?php // Request từ ngoài: other_url_pending (IP 192.0.2.10, UA sqlmap/1.7)
define('T_STEP', 'other_url_pending'); require '/test/lib.php'; require '/test/claim/clib.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/?p=1';
$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
$_SERVER['HTTP_USER_AGENT'] = 'sqlmap/1.7';
$_GET = []; parse_str((string) parse_url('/?p=1', PHP_URL_QUERY), $_GET);
t_log('start', true);
require_once '/wordpress/wp-load.php';
t_log('not_blocked', true);
if (strpos('/?p=1', 'adsdefender/v1') !== false) {
    $r = rest_do_request(new WP_REST_Request('GET', '/adsdefender/v1/token-challenge'));
    t_log('route', ['status' => $r->get_status(), 'data' => $r->get_data()]);
}
