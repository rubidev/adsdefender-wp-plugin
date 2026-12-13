<?php
/**
 * Plugin Name: Test HTTP mock
 * Giả lập GitHub (2 kênh cập nhật + ZIP) và Matomo. Mọi request ra ngoài khác bị chặn.
 */
add_filter('pre_http_request', function ($pre, $args, $url) {
    $B   = '/test/build/';
    $log = function ($m) { file_put_contents('/test/out/http.log', $m . "\n", FILE_APPEND); };
    $res = function ($body, $code = 200, $file = null) {
        return ['headers' => ['content-type' => 'application/json'], 'body' => $body,
                'response' => ['code' => $code, 'message' => 'OK'], 'cookies' => [], 'filename' => $file];
    };
    $gh = 'https://github.com/rubidev/adsdefender-wp-plugin/releases/download/';

    if (strpos($url, 'adsdefender-update.json') !== false) {
        $log("JSON adsdefender-update.json");
        return $res(json_encode(['version' => '2.6.0', 'download_url' => $gh . 'v2.6.0/adsdefender-2.6.0.zip',
            'details_url' => 'https://github.com/x', 'changelog' => 'test']));
    }
    if (strpos($url, 'canhclick-update.json') !== false) {
        $log("JSON canhclick-update.json");
        if (file_exists('/test/out/cc404')) return $res('404: Not Found', 404);
        return $res(json_encode(['version' => '1.0.0', 'download_url' => $gh . 'canhclick-v1.0.0/canhclick-1.0.0.zip',
            'details_url' => 'https://github.com/x', 'changelog' => 'test']));
    }
    if (preg_match('#^https://github\.com/.+/releases/download/[^/]+/([\w.-]+\.zip)$#', $url, $m)) {
        $log("ZIP {$m[1]}");
        if (!empty($args['stream']) && !empty($args['filename'])) {
            copy($B . $m[1], $args['filename']);
            return $res('', 200, $args['filename']);
        }
        return $res(file_get_contents($B . $m[1]));
    }
    if (strpos($url, 'track.saigon.pro') !== false) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $log('MATOMO module=' . ($q['module'] ?? '') . ' action=' . ($q['action'] ?? ''));
        switch ($q['action'] ?? '') {
            case 'getBlockedIPs':      return $res(json_encode(['success' => true, 'ips' => ['203.0.113.5', '198.51.100.7']]));
            case 'getBlockedVisitors': return $res(json_encode(['success' => true, 'visitors' => []]));
            default:                   return $res(json_encode(['success' => true, 'data' => [], 'sites' => []]));
        }
    }
    $log("BLOCKED $url");
    return new WP_Error('http_blocked', 'test: không gọi mạng thật');
}, 10, 3);
