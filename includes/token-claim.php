<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
if (!defined('ABSPATH')) exit;

// ════════════════════════════════════════════════════════════════════════════
// Tự lấy Token CanhClick bằng xác minh tên miền (claimSiteToken)
//
//   1. Plugin tạo challenge, lưu transient 5 phút.
//   2. POST domain + idSite + challenge lên track.saigon.pro.
//   3. Máy chủ GET https://<domain>/?rest_route=/adsdefender/v1/token-challenge,
//      khớp challenge thì trả site_token + id_site + api_url.
//   4. Lưu token / Site ID / api_url, bỏ Secret Key (khóa chung cũ), đồng bộ ngay.
//
// Chạy tự động khi chưa có token (kích hoạt, lần đầu chạy bản này, cron đồng bộ) và khi
// máy chủ trả 403 cho token hiện tại (claim lại 1 lần). Có nút "Lấy token tự động".
// Lỗi thì chờ 15 phút → 1 giờ → 6 giờ → 24 giờ. KHÔNG bao giờ gửi / ghi token hay secret.
// ════════════════════════════════════════════════════════════════════════════

const ADSDEFENDER_CLAIM_URL       = 'https://track.saigon.pro/index.php?module=AdsDefender&action=claimSiteToken';
const ADSDEFENDER_CLAIM_API_HOST  = 'track.saigon.pro';
const ADSDEFENDER_CLAIM_VERIFIER  = '103.209.35.134';          // IP máy chủ xác minh
const ADSDEFENDER_CLAIM_ROUTE     = 'adsdefender/v1/token-challenge';
const ADSDEFENDER_CLAIM_TRANSIENT = 'adsdefender_token_challenge';
const ADSDEFENDER_CLAIM_LOCK      = 'adsdefender_token_claim_lock';
const ADSDEFENDER_CLAIM_OPTION    = 'adsdefender_token_claim';
const ADSDEFENDER_CLAIM_EVENT     = 'adsdefender_claim_token_event';

// ─── Trạng thái ───────────────────────────────────────────────────────────────

function adsdefender_claim_state(): array
{
    $s = get_option(ADSDEFENDER_CLAIM_OPTION, []);
    return (is_array($s) ? $s : []) + [
        'last_at' => 0, 'last_ok' => null, 'code' => '', 'http' => 0, 'detail' => '',
        'fails' => 0, 'next_at' => 0, 'claimed_at' => 0, 'id_site' => 0, 'token_hash' => '',
    ];
}

function adsdefender_claim_save(array $s): void
{
    update_option(ADSDEFENDER_CLAIM_OPTION, $s, false);
}

/** Nguồn của token đang dùng: 'auto' | 'manual' | '' (chưa có). Chỉ so dấu vân tay, không lưu token. */
function adsdefender_token_source(): string
{
    $t = adsdefender_site_token();
    if ($t === '') return '';
    $h = adsdefender_claim_state()['token_hash'];
    return ($h !== '' && hash_equals($h, hash('sha256', $t))) ? 'auto' : 'manual';
}

/** Giải thích tiếng Việt cho từng mã lỗi. */
function adsdefender_claim_error_text(string $code, string $domain = ''): string
{
    $d = $domain !== '' ? $domain : (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    $map = [
        'invalid_domain'                 => 'Máy chủ không nhận tên miền của site. Kiểm tra "Địa chỉ trang web (URL)" trong Cài đặt → Tổng quan của WordPress.',
        'invalid_challenge'              => 'Mã xác minh plugin gửi lên không hợp lệ. Bấm "Lấy token tự động" để thử lại; lặp lại thì báo saigon.pro.',
        'domain_not_registered_for_site' => 'Tên miền ' . $d . ' chưa được gắn với Site ID đang nhập trên track.saigon.pro. Sửa Site ID (hoặc xoá trống để máy chủ tự dò) rồi thử lại, hoặc nhờ saigon.pro thêm tên miền vào site.',
        'challenge_failed'               => 'Máy chủ không đọc được mã xác minh tại https://' . $d . '/?rest_route=/' . ADSDEFENDER_CLAIM_ROUTE . '. Kiểm tra: site chạy HTTPS; Cloudflare / firewall hosting / plugin bảo mật khác không chặn IP ' . ADSDEFENDER_CLAIM_VERIFIER . ' hay REST API; plugin cache không lưu đường dẫn này; WordPress cài ở gốc tên miền.',
        'site_not_found'                 => 'Chưa có site nào trên track.saigon.pro cho tên miền ' . $d . '. Liên hệ saigon.pro để tạo site.',
        'ambiguous_site'                 => 'Tên miền ' . $d . ' khớp nhiều site trên track.saigon.pro. Nhập đúng Site ID rồi bấm "Lấy token tự động".',
        'rate_limited'                   => 'Thử quá nhiều lần (tối đa 5 lần / 10 phút cho mỗi tên miền). Chờ ít nhất 10 phút.',
        'env_no_https'                   => 'Site không chạy HTTPS — máy chủ chỉ xác minh qua HTTPS. Bật HTTPS, hoặc dán Token CanhClick bằng tay.',
        'env_local'                      => 'Site chạy trên localhost / địa chỉ IP / tên miền nội bộ — máy chủ không truy cập được. Dán Token CanhClick bằng tay.',
        'network'                        => 'Không kết nối được track.saigon.pro (mạng / DNS / SSL của hosting). Sẽ tự thử lại.',
        'bad_response'                   => 'Máy chủ trả dữ liệu không hợp lệ. Sẽ tự thử lại; lặp lại thì báo saigon.pro.',
        'busy'                           => 'Đang có một lần lấy token khác chạy. Đợi khoảng 1 phút rồi thử lại.',
    ];
    if (isset($map[$code])) return $map[$code];
    return 'Lỗi không xác định (' . $code . '). Sẽ tự thử lại; lặp lại thì báo saigon.pro.';
}

/** Chỉ xác minh được khi site là tên miền thật chạy HTTPS. Trả mã lỗi môi trường hoặc ''. */
function adsdefender_claim_env_error(): string
{
    $home = home_url('/');
    if (strtolower((string) wp_parse_url($home, PHP_URL_SCHEME)) !== 'https') return 'env_no_https';
    $host = strtolower((string) wp_parse_url($home, PHP_URL_HOST));
    if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) return 'env_local';
    if (strpos($host, '.') === false || $host === 'localhost'
        || preg_match('/\.(localhost|local|test|invalid|example|internal|lan|home\.arpa)$/', $host)) return 'env_local';
    return '';
}

function adsdefender_claim_domain(): string
{
    return strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
}

/** Thời gian chờ sau lần lỗi thứ $fails (≥1): 15 phút, 1 giờ, 6 giờ, rồi 24 giờ. */
function adsdefender_claim_backoff(int $fails): int
{
    $steps = [15 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS, DAY_IN_SECONDS];
    return $steps[max(0, min($fails, count($steps)) - 1)];
}

// ─── Claim ────────────────────────────────────────────────────────────────────

/**
 * Xin token từ máy chủ. $trigger: manual | cron | activate | first_run | rejected.
 * $sync = false khi nơi gọi tự đồng bộ lại (adsdefender_sync_now sau 403).
 * Trả ['ok' => bool, 'code' => string].
 */
function adsdefender_claim_token(string $trigger = 'manual', bool $sync = true): array
{
    $state = adsdefender_claim_state();
    $now   = time();

    $env = adsdefender_claim_env_error();
    if ($env !== '') {
        // Không gọi máy chủ. Không tính là lần lỗi (không backoff), chỉ ghi để hiện ở cài đặt.
        $state = array_merge($state, ['last_at' => $now, 'last_ok' => false, 'code' => $env, 'http' => 0, 'detail' => $trigger]);
        adsdefender_claim_save($state);
        return ['ok' => false, 'code' => $env];
    }

    if (get_transient(ADSDEFENDER_CLAIM_LOCK)) return ['ok' => false, 'code' => 'busy'];
    set_transient(ADSDEFENDER_CLAIM_LOCK, 1, MINUTE_IN_SECONDS);

    $challenge = wp_generate_password(48, false);
    set_transient(ADSDEFENDER_CLAIM_TRANSIENT, $challenge, 5 * MINUTE_IN_SECONDS);

    $domain = adsdefender_claim_domain();
    $body   = ['domain' => $domain, 'challenge' => $challenge];
    $sid    = (int) (adsdefender_settings()['site_id'] ?? 0);
    if ($sid > 0) $body['idSite'] = $sid;

    try {
        $resp = wp_remote_post(ADSDEFENDER_CLAIM_URL, [
            'timeout'    => 20,
            'body'       => $body,
            'sslverify'  => adsdefender_sslverify(),
            'user-agent' => 'CanhClick/' . ADSDEFENDER_VERSION,
        ]);
    } finally {
        delete_transient(ADSDEFENDER_CLAIM_TRANSIENT);
        delete_transient(ADSDEFENDER_CLAIM_LOCK);
    }

    $http = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
    $data = is_wp_error($resp) ? null : json_decode(wp_remote_retrieve_body($resp), true);
    $token = is_array($data) ? (string) ($data['site_token'] ?? '') : '';
    $id    = is_array($data) ? (int) ($data['id_site'] ?? 0) : 0;

    if ($http === 200 && !empty($data['success']) && $id > 0 && preg_match(ADSDEFENDER_TOKEN_RE, $token)) {
        adsdefender_claim_apply($token, $id, (string) ($data['api_url'] ?? ''));
        $state = array_merge($state, [
            'last_at' => $now, 'last_ok' => true, 'code' => '', 'http' => 200, 'detail' => $trigger,
            'fails' => 0, 'next_at' => 0, 'claimed_at' => $now, 'id_site' => $id,
            'token_hash' => hash('sha256', $token),
        ]);
        adsdefender_claim_save($state);
        if ($sync) adsdefender_sync_now();
        return ['ok' => true, 'code' => ''];
    }

    if (is_wp_error($resp)) {
        $code = 'network';
    } elseif (is_array($data) && is_string($data['error'] ?? null) && preg_match('/^[a-z_]{3,40}$/', $data['error'])) {
        $code = $data['error'];
    } elseif ($http === 429) {
        $code = 'rate_limited';
    } else {
        $code = $http === 200 ? 'bad_response' : 'http_' . $http;
    }
    $fails = (int) $state['fails'] + 1;
    $wait  = adsdefender_claim_backoff($fails);
    if ($code === 'rate_limited') $wait = max($wait, 10 * MINUTE_IN_SECONDS);
    $state = array_merge($state, [
        'last_at' => $now, 'last_ok' => false, 'code' => $code, 'http' => $http, 'detail' => $trigger,
        'fails' => $fails, 'next_at' => $now + $wait,
    ]);
    adsdefender_claim_save($state);
    return ['ok' => false, 'code' => $code];
}

/** Lưu kết quả claim vào cài đặt. Bỏ Secret Key (khóa chung cũ). */
function adsdefender_claim_apply(string $token, int $id_site, string $api_url): void
{
    $opts = (array) get_option('adsdefender_settings', []);
    // Chỉ nhận api_url HTTPS trên đúng máy chủ đã cấp token
    $u = wp_parse_url($api_url);
    $api_ok = is_array($u) && strtolower($u['scheme'] ?? '') === 'https' && strtolower($u['host'] ?? '') === ADSDEFENDER_CLAIM_API_HOST;
    $opts['api_url']    = $api_ok ? esc_url_raw($api_url) : 'https://' . ADSDEFENDER_CLAIM_API_HOST . '/';
    $opts['site_token'] = $token;
    $opts['site_id']    = $id_site;
    unset($opts['secret']);
    update_option('adsdefender_settings', $opts);
    adsdefender_settings(true);

    $tr = get_option('adsdefender_tracking', []);
    if (!is_array($tr)) $tr = [];
    if ((string) ($tr['tracksg_id'] ?? '') !== (string) $id_site) {
        $tr['tracksg_id'] = (string) $id_site;
        update_option('adsdefender_tracking', $tr, false);
    }
}

/** Claim tự động: tôn trọng backoff. Dùng cho cron / kích hoạt / lần đầu / 403. */
function adsdefender_auto_claim(string $trigger, bool $sync = true): array
{
    $s = adsdefender_claim_state();
    if ((int) $s['next_at'] > time()) return ['ok' => false, 'code' => 'backoff'];
    // Lỗi môi trường đã ghi nhận và môi trường chưa đổi → không ghi lại option mỗi 30 phút
    $env = adsdefender_claim_env_error();
    if ($env !== '' && $s['code'] === $env) return ['ok' => false, 'code' => $env];
    return adsdefender_claim_token($trigger, $sync);
}

// Cron đồng bộ (30 phút): chưa có token thì xin trước, rồi adsdefender_sync_now (priority 10) dùng luôn
add_action(ADSDEFENDER_CRON_HOOK, function () {
    if (adsdefender_site_token() === '') adsdefender_auto_claim('cron', false);
}, 5);

add_action(ADSDEFENDER_CLAIM_EVENT, function () {
    if (adsdefender_site_token() === '') adsdefender_auto_claim('scheduled');
});

// Lần đầu chạy bản có tính năng này (nâng cấp, hoặc kích hoạt) → hẹn claim ngay trong cron,
// không bắt trang admin chờ. Gỡ khoá nhầm cho IP máy chủ xác minh (nếu đã từng bị khoá).
add_action('init', function () {
    if (!is_admin() && !wp_doing_cron()) return;
    if (get_option(ADSDEFENDER_CLAIM_OPTION, null) !== null) return;
    adsdefender_claim_save(adsdefender_claim_state());
    if (function_exists('adsdefender_release_never_block')) adsdefender_release_never_block();
    adsdefender_schedule_claim();
}, 98);

function adsdefender_schedule_claim(): void
{
    if (adsdefender_site_token() !== '') return;
    if (!wp_next_scheduled(ADSDEFENDER_CLAIM_EVENT)) wp_schedule_single_event(time(), ADSDEFENDER_CLAIM_EVENT);
}

// ─── REST: máy chủ đọc challenge ─────────────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('adsdefender/v1', '/token-challenge', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => function () {
            if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
            do_action('litespeed_control_set_nocache', 'canhclick token challenge');
            $c = get_transient(ADSDEFENDER_CLAIM_TRANSIENT);
            $r = is_string($c) && $c !== ''
                ? new WP_REST_Response(['challenge' => $c], 200)
                : new WP_REST_Response(['code' => 'not_found'], 404);
            foreach (wp_get_nocache_headers() as $k => $v) {
                if ($v !== false) $r->header($k, $v);
            }
            return $r;
        },
    ]);
});

/**
 * Request này là máy chủ đọc challenge trong lúc đang claim → firewall / rate limit / chặn IP
 * của plugin không được chặn. Chỉ đúng khi: đang có challenge chờ, là index.php (không phải
 * wp-login / xmlrpc / admin), GET, đúng route.
 */
function adsdefender_is_token_challenge_request(): bool
{
    static $memo = null;
    if ($memo !== null) return $memo;
    $memo = false;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return false;
    if (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) !== 'index.php' || is_admin()) return false;

    $route = isset($_GET['rest_route']) ? trim((string) wp_unslash($_GET['rest_route']), '/') : '';
    if ($route === '') {
        $path   = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $prefix = '/' . trim(function_exists('rest_get_url_prefix') ? rest_get_url_prefix() : 'wp-json', '/') . '/';
        $pos    = strpos($path, $prefix);
        if ($pos !== false) $route = trim(substr($path, $pos + strlen($prefix)), '/');
    }
    if ($route !== ADSDEFENDER_CLAIM_ROUTE) return false;

    $c = get_transient(ADSDEFENDER_CLAIM_TRANSIENT);
    return $memo = (is_string($c) && $c !== '');
}

// ─── Nút "Lấy token tự động" ──────────────────────────────────────────────────

add_action('admin_post_adsdefender_claim_token', function () {
    if (!current_user_can('manage_options')) wp_die('Không có quyền.');
    check_admin_referer('adsdefender_claim_token');
    $r = adsdefender_claim_token('manual');
    $back = function_exists('adsdefender_admin_url')
        ? adsdefender_admin_url('adsdefender-fraud', 'connect')
        : admin_url('admin.php?page=adsdefender-fraud');
    // URL do chính plugin dựng (trang admin) — wp_safe_redirect sẽ đổi sang Bảng tin khi
    // siteurl khác tên miền home_url
    wp_redirect(add_query_arg('cc_claim', $r['ok'] ? 'ok' : 'err', $back));
    exit;
});

/** Khối trạng thái token ở tab Kết nối. */
function adsdefender_claim_status_html(): string
{
    $s      = adsdefender_claim_state();
    $src    = adsdefender_token_source();
    $fmt    = function ($ts) { return $ts ? wp_date('d/m/Y H:i', (int) $ts) : '—'; };
    $btn    = wp_nonce_url(admin_url('admin-post.php?action=adsdefender_claim_token'), 'adsdefender_claim_token');
    $env    = adsdefender_claim_env_error();

    $h  = '<div id="ads-token-status" style="margin-top:8px;padding:8px 12px;background:#f6f7f7;border-left:4px solid '
        . ($src !== '' ? '#00a32a' : '#dba617') . ';max-width:640px;font-size:13px">';
    $h .= '<div><strong>Trạng thái:</strong> ' . ($src === 'auto' ? '✅ Có token — lấy tự động'
        : ($src === 'manual' ? '✅ Có token — dán tay' : '⚠️ Chưa có token' . (!empty(adsdefender_settings()['secret']) ? ' (đang dùng Secret Key cũ)' : ''))) . '</div>';
    if ($s['claimed_at']) $h .= '<div>Lấy tự động thành công gần nhất: ' . esc_html($fmt($s['claimed_at'])) . ' (Site ID ' . (int) $s['id_site'] . ')</div>';
    if ($s['last_at'])    $h .= '<div>Lần lấy token gần nhất: ' . esc_html($fmt($s['last_at'])) . ($s['last_ok'] ? ' — thành công' : ' — lỗi') . '</div>';
    if ($s['last_ok'] === false && $s['code'] !== '') {
        $h .= '<div style="color:#b32d2e;margin-top:4px"><strong>Lỗi gần nhất:</strong> <code>' . esc_html($s['code']) . '</code>'
            . ($s['http'] ? ' (HTTP ' . (int) $s['http'] . ')' : '') . ' — ' . esc_html(adsdefender_claim_error_text($s['code'])) . '</div>';
        if ((int) $s['next_at'] > time() && $src === '') $h .= '<div>Tự thử lại sau: ' . esc_html($fmt($s['next_at'])) . '</div>';
    }
    if ($env !== '') {
        $h .= '<div style="margin-top:6px">ℹ️ ' . esc_html(adsdefender_claim_error_text($env)) . '</div>';
    } else {
        $h .= '<p style="margin:8px 0 0"><a class="button" href="' . esc_url($btn) . '">🔑 Lấy token tự động</a> '
            . '<span class="description">Xác minh tên miền ' . esc_html(adsdefender_claim_domain()) . ' với track.saigon.pro, lưu token + Site ID.</span></p>';
    }
    return $h . '</div>';
}
