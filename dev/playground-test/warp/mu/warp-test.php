<?php
/** Giả lập kết nối: X-T-Remote → REMOTE_ADDR, X-T-Peer → PROXY_REMOTE_ADDR (LiteSpeed). Chỉ dùng để thử. */
if (!empty($_SERVER['HTTP_X_T_REMOTE'])) $_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_T_REMOTE'];
if (!empty($_SERVER['HTTP_X_T_PEER'])) $_SERVER['PROXY_REMOTE_ADDR'] = $_SERVER['HTTP_X_T_PEER'];
add_filter('pre_http_request', function () { return new WP_Error('test', 'offline'); });
add_filter('pre_option_adsdefender_settings', function () {
    return ['enabled' => 1, 'behind_cloudflare' => 1, 'hl_enabled' => 1, 'hl_slug' => 'rubi-admin', 'lg_vn_only' => 1,
            'geo_site_vn_only' => !empty($_SERVER['HTTP_X_T_GEOSITE']) ? 1 : 0];
});
add_filter('pre_option_adsdefender_login_geo', function () {
    $r = function ($a, $b) { return bin2hex(pack('NN', ip2long($a), ip2long($b))); };
    return ['v4h' => $r('113.22.0.0', '113.23.255.255'), 'v6' => ['2405:4802::/31'],
            'pv4h' => $r('162.158.0.0', '162.159.255.255'), 'pv6' => ['2a06:98c0::/29'],
            'gv4h' => $r('66.249.64.0', '66.249.95.255'), 'gv6' => [], 'updated' => time()];
});
