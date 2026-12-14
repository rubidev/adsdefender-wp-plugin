<?php // Site không HTTPS / localhost: không gọi máy chủ, chỉ báo
define('T_STEP', 'env'); require '/test/lib.php'; require '/test/claim/clib.php';
t_flag('https', null);
t_boot(true);
$n = t_http_count();
t_log('manual', adsdefender_claim_token('manual'));
t_log('auto', adsdefender_auto_claim('cron'));
t_log('calls', count(t_http_since($n)));
t_log('claim', t_claim_view());
$h = adsdefender_claim_status_html();
t_log('status', ['has_msg' => strpos($h, 'không chạy HTTPS') !== false, 'has_button' => strpos($h, 'Lấy token tự động') !== false]);
$env = [];
foreach (['http://shop.khach.vn', 'https://localhost', 'https://192.168.1.10', 'https://shop.local', 'https://intranet', 'https://shop.khach.vn'] as $u) {
    $f = function () use ($u) { return $u . '/'; };
    add_filter('home_url', $f, 100); $env[$u] = adsdefender_claim_env_error(); remove_filter('home_url', $f, 100);
}
t_log('env_matrix', $env);
t_flag('https');
