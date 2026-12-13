<?php
/**
 * Plugin Name: Test HTTP mock (token)
 * Giả lập máy chủ Matomo theo đặc tả site_token, và kênh canhclick-update.json → 1.1.0.
 * Mỗi request Matomo ghi 1 dòng JSON vào /test/out/http.log. Mọi request ra ngoài khác bị chặn.
 */
const T_SECRET    = 'test-secret';
const T_TOKEN_OK  = 'cc_5_a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1a1';   // site 5
const T_TOKEN_BAD = 'cc_6_b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2b2';   // đúng định dạng, máy chủ không biết

add_filter('pre_http_request', function ($pre, $args, $url) {
    $B   = '/test/build/';
    $res = function ($body, $code = 200, $file = null) {
        return ['headers' => ['content-type' => 'application/json'], 'body' => $body,
                'response' => ['code' => $code, 'message' => $code === 200 ? 'OK' : 'Forbidden'], 'cookies' => [], 'filename' => $file];
    };
    $gh = 'https://github.com/rubidev/adsdefender-wp-plugin/releases/download/';

    if (strpos($url, 'canhclick-update.json') !== false) {
        return $res(json_encode(['version' => '1.1.0', 'download_url' => $gh . 'canhclick-v1.1.0/canhclick-1.1.0.zip',
            'details_url' => 'https://github.com/x', 'changelog' => 'test']));
    }
    if (preg_match('#^https://github\.com/.+/releases/download/[^/]+/([\w.-]+\.zip)$#', $url, $m)) {
        if (!empty($args['stream']) && !empty($args['filename'])) {
            copy($B . $m[1], $args['filename']);
            return $res('', 200, $args['filename']);
        }
        return $res(file_get_contents($B . $m[1]));
    }
    if (strpos($url, 'track.saigon.pro') !== false) {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $action = $q['action'] ?? '';
        $site   = (int) ($q['idSite'] ?? 0);
        $tok    = $q['site_token'] ?? null;
        $sup    = $q['i_am_super_user'] ?? null;

        // Đặc tả máy chủ: token cho 4 action, chỉ đúng idSite của nó; sai → 403
        $ok = false; $kind = 'none';
        if ($tok !== null) {
            $kind = 'token';
            $ok = preg_match('/^cc_\d+_[0-9a-f]{40}$/', $tok) && $tok === T_TOKEN_OK
               && in_array($action, ['getBlockedIPs', 'getBlockedVisitors', 'getSitesList', 'getSiteGroups'], true)
               && ($action === 'getSitesList' || $site === 5);
        } elseif ($sup !== null) {
            $kind = 'super';
            $ok = $sup === T_SECRET;
        }
        file_put_contents('/test/out/http.log', json_encode([
            'action' => $action, 'auth' => $kind, 'keys' => array_keys($q), 'idSite' => $site,
            'has_super' => array_key_exists('i_am_super_user', $q), 'code' => $ok ? 200 : 403,
        ]) . "\n", FILE_APPEND);
        if (!$ok) return $res(json_encode(['success' => false, 'message' => 'Unauthorized']), 403);

        switch ($action) {
            case 'getBlockedIPs':
                return $res(json_encode(['success' => true, 'ips' => $kind === 'token'
                    ? ['203.0.113.5', '198.51.100.7', '203.0.113.99'] : ['203.0.113.5', '198.51.100.7']]));
            case 'getBlockedVisitors':
                return $res(json_encode(['success' => true, 'visitors' => $kind === 'token' ? ['efb92be6b33b2ded'] : []]));
            case 'getSitesList':
                return $res(json_encode(['success' => true, 'sites' => $kind === 'token'
                    ? [['id' => 5, 'name' => 'Site Năm', 'url' => 'https://khach.example']]
                    : [['id' => 3, 'name' => 'A', 'url' => 'https://a.example'], ['id' => 5, 'name' => 'Site Năm', 'url' => 'https://khach.example']]]));
            case 'getSiteGroups':
                return $res(json_encode(['success' => true, 'groups' => ['dien-lanh' => [['id' => 9, 'name' => 'b.example']]]]));
            default:
                return $res(json_encode(['success' => true]));
        }
    }
    file_put_contents('/test/out/http.log', json_encode(['blocked' => $url]) . "\n", FILE_APPEND);
    return new WP_Error('http_blocked', 'test: không gọi mạng thật');
}, 10, 3);
