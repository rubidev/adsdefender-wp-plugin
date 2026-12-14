<?php // Request từ ngoài vào route khi KHÔNG có claim chờ, IP bị chặn → bị chặn như mọi request
define('T_STEP', 'route_idle_blocked_ip'); require '/test/lib.php'; require '/test/claim/clib.php';
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/?rest_route=/adsdefender/v1/token-challenge'; $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0'; $_GET = ['rest_route' => '/adsdefender/v1/token-challenge'];
t_log('start', true);
require_once '/wordpress/wp-load.php';
t_log('not_blocked', true);
