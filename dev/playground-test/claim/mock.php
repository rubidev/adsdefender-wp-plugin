<?php
/**
 * Plugin Name: Test HTTP mock (claim)
 * Giả lập track.saigon.pro: claimSiteToken (đọc challenge qua REST route của chính site, như máy
 * chủ thật GET https://<domain>/?rest_route=...), API Matomo nhận site_token / i_am_super_user,
 * và kênh canhclick-update.json → 1.2.0. Trạng thái máy chủ: /test/out/server.json.
 * Cờ: /test/out/https (giả site chạy https://shop.khach.vn), /test/out/claim_mode (ok | <mã lỗi>).
 */
const T_SECRET = 'test-secret';
const T_HOST   = 'shop.khach.vn';

function t_server(): array
{
    $s = json_decode((string) @file_get_contents('/test/out/server.json'), true);
    return is_array($s) ? $s : ['token' => 'cc_5_' . str_repeat('a1', 20), 'claims' => 0];
}
function t_server_save(array $s): void { file_put_contents('/test/out/server.json', json_encode($s)); }
function t_http_log(array $row): void { file_put_contents('/test/out/http.log', json_encode($row) . "\n", FILE_APPEND); }

add_filter('home_url', function ($url) {
    return file_exists('/test/out/https') ? preg_replace('#^https?://[^/]+#', 'https://' . T_HOST, $url) : $url;
}, 99);

add_filter('pre_http_request', function ($pre, $args, $url) {
    $B   = '/test/build/';
    $res = function ($body, $code = 200, $file = null) {
        return ['headers' => ['content-type' => 'application/json'], 'body' => is_string($body) ? $body : json_encode($body),
                'response' => ['code' => $code, 'message' => ''], 'cookies' => [], 'filename' => $file];
    };
    $gh = 'https://github.com/rubidev/adsdefender-wp-plugin/releases/download/';

    if (strpos($url, 'canhclick-update.json') !== false) {
        // Bản mới = gói vừa build từ HEAD (1.2.0, 1.2.1…), không phải 1.1.0 tải từ GitHub
        $new = '';
        foreach (glob($B . 'canhclick-*.zip') as $z) {
            if (preg_match('#canhclick-([\d.]+)\.zip$#', $z, $mm) && $mm[1] !== '1.1.0') $new = $mm[1];
        }
        return $res(['version' => $new, 'download_url' => $gh . 'canhclick-v' . $new . '/canhclick-' . $new . '.zip',
            'details_url' => 'https://github.com/x', 'changelog' => 'test']);
    }
    if (preg_match('#^https://github\.com/.+/releases/download/[^/]+/([\w.-]+\.zip)$#', $url, $m)) {
        if (!empty($args['stream']) && !empty($args['filename'])) {
            copy($B . $m[1], $args['filename']);
            return $res('', 200, $args['filename']);
        }
        return $res(file_get_contents($B . $m[1]));
    }
    if (strpos($url, 'track.saigon.pro') === false) {
        t_http_log(['blocked' => $url]);
        return new WP_Error('http_blocked', 'test: không gọi mạng thật');
    }

    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $action = $q['action'] ?? '';
    $srv    = t_server();

    // ── claimSiteToken ──
    if ($action === 'claimSiteToken') {
        $body = is_array($args['body'] ?? null) ? $args['body'] : [];
        $ch   = (string) ($body['challenge'] ?? '');
        $mode = trim((string) @file_get_contents('/test/out/claim_mode')) ?: 'ok';
        $row  = ['claim' => true, 'method' => $args['method'] ?? '', 'keys' => array_keys($body), 'query_keys' => array_keys($q),
                 'domain' => $body['domain'] ?? null, 'idSite' => $body['idSite'] ?? null, 'challenge_len' => strlen($ch),
                 'ua' => $args['user-agent'] ?? ''];
        // Máy chủ đọc challenge từ site trong lúc claim đang chờ
        $r = rest_do_request(new WP_REST_Request('GET', '/adsdefender/v1/token-challenge'));
        $row['read_status'] = $r->get_status();
        $row['read_matches'] = ($r->get_data()['challenge'] ?? null) === $ch;
        $row['read_nocache'] = isset($r->get_headers()['Cache-Control']) && stripos($r->get_headers()['Cache-Control'], 'no-cache') !== false;

        if ($mode !== 'ok')                                  { $row['code'] = $mode; t_http_log($row); return $res(['success' => false, 'error' => $mode], ['rate_limited' => 429, 'site_not_found' => 404, 'ambiguous_site' => 409, 'challenge_failed' => 403][$mode] ?? 400); }
        if (!preg_match('/^[A-Za-z0-9_-]{32,128}$/', $ch))  { $row['code'] = 'invalid_challenge'; t_http_log($row); return $res(['success' => false, 'error' => 'invalid_challenge'], 400); }
        if (($body['domain'] ?? '') !== T_HOST)              { $row['code'] = 'site_not_found'; t_http_log($row); return $res(['success' => false, 'error' => 'site_not_found'], 404); }
        if (!$row['read_matches'])                           { $row['code'] = 'challenge_failed'; t_http_log($row); return $res(['success' => false, 'error' => 'challenge_failed'], 403); }
        $srv['claims']++;
        t_server_save($srv);
        $row['code'] = 'ok';
        t_http_log($row);
        return $res(['success' => true, 'id_site' => 5, 'site_token' => $srv['token'], 'api_url' => 'https://track.saigon.pro/']);
    }

    // ── API Matomo ──
    $tok = $q['site_token'] ?? null;
    $sup = $q['i_am_super_user'] ?? null;
    $kind = $tok !== null ? 'token' : ($sup !== null ? 'super' : 'none');
    $ok = $kind === 'token' ? ($tok === $srv['token'] && ($action === 'getSitesList' || (int) ($q['idSite'] ?? 0) === 5))
        : ($kind === 'super' && $sup === T_SECRET);
    t_http_log(['action' => $action, 'auth' => $kind, 'keys' => array_keys($q), 'has_super' => $sup !== null, 'code' => $ok ? 200 : 403]);
    if (!$ok) return $res(['success' => false, 'message' => 'Unauthorized'], 403);
    switch ($action) {
        case 'getBlockedIPs':      return $res(['success' => true, 'ips' => ['203.0.113.5', '198.51.100.7']]);
        case 'getBlockedVisitors': return $res(['success' => true, 'visitors' => []]);
        case 'getSitesList':       return $res(['success' => true, 'sites' => [['id' => 5, 'name' => 'Shop', 'url' => 'https://' . T_HOST]]]);
        case 'getSiteGroups':      return $res(['success' => true, 'groups' => []]);
        default:                   return $res(['success' => true]);
    }
}, 10, 3);
