<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
if (!defined('ABSPATH')) exit;

// ─── Settings cache ────────────────────────────────────────────────────────────

function adsdefender_settings(bool $refresh = false): array
{
    static $s = null;
    if ($s === null || $refresh) $s = get_option('adsdefender_settings', []);
    return $s;
}

add_action('update_option_adsdefender_settings', function () {
    adsdefender_settings(true);
}, 10, 0);

// ─── Đường dẫn của request ────────────────────────────────────────────────────

/**
 * Path của request hiện tại như web server hiểu: gộp "/" lặp ("/a//b" → "/a/b"), giải
 * "/./" và "/../", "%2e" → ".". parse_url('//xmlrpc.php') hiểu "xmlrpc.php" là TÊN MÁY
 * → path rỗng, trong khi web server vẫn chạy xmlrpc.php; "/./xmlrpc.php",
 * "/wp-content/../xmlrpc.php" cũng vậy. Mọi chỗ xét path phải đi qua hàm này.
 * Muốn biết FILE PHP nào đang chạy (chống cả "/xmlrpc.php/x" — PATH_INFO) thì dùng
 * adsdefender_request_script(), không suy từ path.
 */
function adsdefender_request_path(): string
{
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if (preg_match('#^[a-z][a-z0-9+.-]*://[^/?\#]*#i', $uri, $m)) $uri = substr($uri, strlen($m[0]));
    $path = (string) preg_replace('/[?#].*$/s', '', $uri);
    $path = (string) preg_replace(['/%2e/i', '#/{2,}#'], ['.', '/'], '/' . ltrim($path, '/'));
    $out  = [];
    foreach (explode('/', $path) as $seg) {
        if ($seg === '.') continue;
        if ($seg === '..') { if (count($out) > 1) array_pop($out); continue; }
        $out[] = $seg;
    }
    $res = implode('/', $out);
    if (preg_match('#/\.\.?$#', $path)) $res .= '/';
    return $res === '' ? '/' : $res;
}

/** Tên file PHP đang thực sự chạy (chữ thường), vd "xmlrpc.php", "wp-login.php", "index.php" */
// Ngan CSV/formula injection khi mo file bang Excel/Sheets (fields bat dau bang =,+,-,@,tab,CR)
function adsdefender_csv_safe($value): string
{
    $value = (string) $value;
    if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
        $value = "'" . $value;
    }
    return $value;
}

/**
 * Đường dẫn chỉ máy dò quét mới mở: shell / file PHP lạ, file cấu hình, backup, thư mục ẩn
 * (.env, .git…), file tĩnh trong wp-admin. Chỉ dùng khi trang trả 404 — người thật không bao giờ
 * mở các file này, còn trang có thật (200) thì không bao giờ bị coi là dò quét.
 */
function adsdefender_is_probe_path(string $path): bool
{
    $p = strtolower($path);
    if (preg_match('#/(index|wp-login|xmlrpc|wp-cron|wp-comments-post|wp-signup|wp-activate|wp-trackback)\.php$#', $p)) return false;
    return (bool) preg_match('#\.(php\d?|phtml|phar|asp|aspx|jsp|cgi|env|ini|sql|bak|old|orig|save|swp|log|ya?ml|tar|tgz|gz|rar|7z)/?$'
        . '|/\.(env|git|svn|hg|aws|ssh|vscode|idea|ds_store|htpasswd)'
        . '|/(wp-config|phpinfo|phpmyadmin|adminer)|/cgi-bin/|^/wp-admin/(css|js|images|includes)/#', $p);
}

function adsdefender_request_script(): string
{
    $f = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    if ($f === '') $f = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    return strtolower(basename(str_replace('\\', '/', $f)));
}

// ─── Xác thực với máy chủ Matomo ──────────────────────────────────────────────
//
// Token CanhClick (adsdefender_settings['site_token']) là token riêng của từng site,
// chỉ hợp lệ với đúng idSite của nó. Có token thì CHỈ gửi site_token, không gửi
// i_am_super_user. Chưa có token thì dùng Secret Key như trước (giai đoạn chuyển đổi).

const ADSDEFENDER_TOKEN_RE        = '/^cc_\d+_[0-9a-f]{40}$/';
const ADSDEFENDER_TOKEN_ERROR_MSG = 'Token CanhClick không hợp lệ';

function adsdefender_site_token(): string
{
    $t = (string) (adsdefender_settings()['site_token'] ?? '');
    return preg_match(ADSDEFENDER_TOKEN_RE, $t) ? $t : '';
}

/** Tham số xác thực cho mọi lời gọi Matomo; [] = chưa cấu hình. */
function adsdefender_matomo_auth(): array
{
    $token = adsdefender_site_token();
    if ($token !== '') return ['site_token' => $token];
    $secret = (string) (adsdefender_settings()['secret'] ?? '');
    return $secret !== '' ? ['i_am_super_user' => $secret] : [];
}

/** Bỏ token / secret khỏi chuỗi trước khi lưu vào option hay log. */
function adsdefender_redact_auth(string $s): string
{
    $o = adsdefender_settings();
    foreach ([$o['site_token'] ?? '', $o['secret'] ?? ''] as $v) {
        if (is_string($v) && strlen($v) >= 8) $s = str_replace($v, '***', $s);
    }
    return $s;
}

/** Máy chủ trả 403 cho token sai / token của site khác. */
function adsdefender_is_token_rejected(array $auth, $response): bool
{
    return isset($auth['site_token']) && !is_wp_error($response)
        && (int) wp_remote_retrieve_response_code($response) === 403;
}

/** Quản lý nhóm site (addSiteGroup / removeSiteGroup) chỉ chạy với Secret Key, không nhận token. */
function adsdefender_can_manage_site_groups(): bool
{
    return isset(adsdefender_matomo_auth()['i_am_super_user']);
}

// Đổi token / Site ID → bỏ lỗi token cũ; lần đồng bộ sau sẽ báo lại nếu vẫn sai
add_action('update_option_adsdefender_settings', function ($old, $new) {
    $k = function ($o) { return is_array($o) ? [($o['site_token'] ?? ''), (int) ($o['site_id'] ?? 0)] : ['', 0]; };
    if ($k($old) === $k($new)) return;
    foreach (['adsdefender_last_error', 'adsdefender_last_error_visitors'] as $opt) {
        if (get_option($opt, '') === ADSDEFENDER_TOKEN_ERROR_MSG) delete_option($opt);
    }
}, 10, 2);

add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    if (get_option('adsdefender_last_error', '') !== ADSDEFENDER_TOKEN_ERROR_MSG) return;
    $url = function_exists('adsdefender_admin_url')
        ? adsdefender_admin_url('adsdefender-settings', 'connect')
        : admin_url('admin.php?page=adsdefender-settings&tab=connect');
    echo '<div class="notice notice-error"><p>⛔ <strong>CanhClick:</strong> '
        . esc_html(ADSDEFENDER_TOKEN_ERROR_MSG)
        . ' — máy chủ từ chối đồng bộ. Danh sách IP đang chặn vẫn giữ nguyên. '
        . '<a href="' . esc_url($url) . '">Kiểm tra Token CanhClick và Site ID</a>.</p></div>';
});

// ─── Auto-upgrade khi update plugin (không cần deactivate/activate) ──────────

add_action('plugins_loaded', function () {
    $installed = get_option('adsdefender_db_version', '0');
    if (version_compare($installed, ADSDEFENDER_DB_SCHEMA, '>=')) return;

    // Chạy tất cả migration theo thứ tự version
    adsdefender_run_migrations($installed);

    update_option('adsdefender_db_version', ADSDEFENDER_DB_SCHEMA, false);
}, 5);

function adsdefender_run_migrations(string $from): void
{
    // Migration 2.5.135 — block log gộp theo IP + lý do: cột hits (số lần) + first_at (lần đầu).
    // CREATE dùng "IF NOT EXISTS" nên dbDelta không ALTER → thêm cột thủ công.
    if (version_compare($from, '2.5.135', '<')) {
        global $wpdb;
        $bl = $wpdb->prefix . ADSDEFENDER_LOG_TABLE;
        $suppress = $wpdb->suppress_errors(true);
        $cols = (array) $wpdb->get_col("SHOW COLUMNS FROM `{$bl}`");
        if ($cols && !in_array('hits', $cols, true))     $wpdb->query("ALTER TABLE `{$bl}` ADD COLUMN hits INT UNSIGNED NOT NULL DEFAULT 1");
        if ($cols && !in_array('first_at', $cols, true)) $wpdb->query("ALTER TABLE `{$bl}` ADD COLUMN first_at DATETIME NULL");
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.134 — dò IP của chính server ngay (không đợi cron ngày), gỡ khoá nhầm
    // cho IP server và mạng riêng của Google (Google-Adwords-Instant bị khoá "click lặp lại")
    if (version_compare($from, '2.5.134', '<')) {
        wp_schedule_single_event(time() + 15, ADSDEFENDER_SELFIP_CRON);
        if (function_exists('adsdefender_release_never_block')) adsdefender_release_never_block();
    }

    // Migration 2.5.131 — ghi chú cũ "tool:chrome" của Chrome Privacy Preserving Prefetch Proxy
    if (version_compare($from, '2.5.131', '<')) {
        global $wpdb;
        $suppress = $wpdb->suppress_errors(true);
        $wpdb->query("UPDATE `{$wpdb->prefix}adsdefender_traffic` SET note = 'chrome-prefetch-proxy' WHERE user_agent LIKE '%Prefetch Proxy%'");
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.130 — dòng Live Traffic cũ ghi "Người thật" nhưng là bot: UA không phải trình
    // duyệt (WhatsApp/2, facebookexternalhit…) hoặc yêu cầu file chỉ bot đọc (robots.txt, sitemap…)
    if (version_compare($from, '2.5.130', '<') && function_exists('adsdefender_ua_bot_reason')) {
        global $wpdb;
        $lt = $wpdb->prefix . 'adsdefender_traffic';
        $suppress = $wpdb->suppress_errors(true);
        foreach ((array) $wpdb->get_col("SELECT DISTINCT user_agent FROM `{$lt}` WHERE kind = 'human' AND via < 2") as $ua) {
            $why = $ua === '' ? 'no-ua' : adsdefender_ua_bot_reason((string) $ua);
            if ($why !== '') $wpdb->query($wpdb->prepare(
                "UPDATE `{$lt}` SET kind = 'bot', note = %s WHERE kind = 'human' AND via < 2 AND user_agent = %s", substr($why, 0, 40), $ua));
        }
        $wpdb->query("UPDATE `{$lt}` SET kind = 'bot', note = 'robots.txt' WHERE kind = 'human' AND via < 2
            AND (url LIKE '%/robots.txt' OR url LIKE '%/ads.txt' OR url LIKE '%/app-ads.txt' OR url LIKE '%sitemap%.xml' OR url LIKE '%/.well-known/%')");
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.127 — dòng Live Traffic cũ của bot dò mật khẩu bị ghi là "Người thật":
    // POST wp-login.php từ IP chưa từng mở trang đăng nhập, và mọi POST xmlrpc.php
    if (version_compare($from, '2.5.127', '<')) {
        global $wpdb;
        $lt = $wpdb->prefix . 'adsdefender_traffic';
        $suppress = $wpdb->suppress_errors(true);
        $wpdb->query("UPDATE `{$lt}` t
            LEFT JOIN (SELECT ip FROM (SELECT DISTINCT ip FROM `{$lt}` WHERE method = 'GET' AND url LIKE '%/wp-login.php%') g0) g ON g.ip = t.ip
            SET t.kind = 'bot', t.note = 'login-bot'
            WHERE t.kind = 'human' AND t.method = 'POST'
              AND ((t.url LIKE '%/wp-login.php%' AND g.ip IS NULL) OR t.url LIKE '%/xmlrpc.php%')");
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.126 — cột reason cho block log (trước đây log chặn không ghi lý do).
    // dbDelta không ALTER được vì câu CREATE dùng "IF NOT EXISTS" → thêm cột thủ công.
    // Điền lý do cho log cũ từ security log (cùng IP, lệch ≤ 2 giây) khi tìm được.
    if (version_compare($from, '2.5.126', '<')) {
        if (function_exists('adsdefender_geo_create_table')) adsdefender_geo_create_table();   // cache vị trí IP
        global $wpdb;
        $bl = $wpdb->prefix . ADSDEFENDER_LOG_TABLE;
        $sl = $wpdb->prefix . 'adsdefender_security_log';
        $suppress = $wpdb->suppress_errors(true);
        if ($wpdb->get_var("SHOW TABLES LIKE '{$bl}'") === $bl
            && !$wpdb->get_var("SHOW COLUMNS FROM `{$bl}` LIKE 'reason'")) {
            $wpdb->query("ALTER TABLE `{$bl}` ADD COLUMN reason VARCHAR(80) NOT NULL DEFAULT '' AFTER user_agent");
        }
        if ($wpdb->get_var("SHOW TABLES LIKE '{$sl}'") === $sl) {
            $wpdb->query("UPDATE `{$bl}` b JOIN `{$sl}` s
                ON s.ip = b.ip AND s.created_at BETWEEN b.blocked_at - INTERVAL 2 SECOND AND b.blocked_at + INTERVAL 2 SECOND
                SET b.reason = LEFT(IF(s.event_type = 'firewall', SUBSTRING_INDEX(s.detail, ' | ', 1), s.event_type), 80)
                WHERE b.reason = '' AND s.event_type IN ('firewall', 'rate_limit', 'flood_404')");
        }
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.126 — chiến dịch ghi bằng ID số trần (utm_campaign={campaignid}) đổi
    // về "#id" để gom chung với click chỉ có gad_campaignid
    if (version_compare($from, '2.5.126', '<')) {
        global $wpdb;
        $lt = $wpdb->prefix . 'adsdefender_traffic';
        $suppress = $wpdb->suppress_errors(true);
        $wpdb->query("UPDATE `{$lt}` SET campaign = CONCAT('#', campaign) WHERE campaign REGEXP '^[0-9]+$'");
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.125 — bỏ cờ "gclid sai định dạng" gắn nhầm cho gbraid / wbraid hợp lệ
    // bắt đầu 0AAAAB…, 0AAAAC… (bản cũ chỉ chấp nhận 0AAAAA…)
    if (version_compare($from, '2.5.125', '<')) {
        global $wpdb;
        $lt = $wpdb->prefix . 'adsdefender_traffic';
        $suppress = $wpdb->suppress_errors(true);   // bảng có thể chưa tạo (Live Traffic tắt)
        $wpdb->query("UPDATE `{$lt}` SET click_flag = '' WHERE click_flag = 'format'
                      AND url NOT LIKE '%gclid=%' AND (url REGEXP '[?&](gbraid|wbraid)=0AAAA[A-Za-z0-9_-]{15}')");
        $wpdb->suppress_errors($suppress);
    }

    // Migration 2.5.122 — trang chặn render tại chỗ, bỏ file tĩnh trong thư mục gốc;
    // bảng Live Traffic
    if (version_compare($from, '2.5.122', '<')) {
        if (function_exists('adsdefender_lt_create_table')) adsdefender_lt_create_table();
        $static = ABSPATH . 'adsdefender-blocked.html';
        if (is_file($static) && strpos((string) @file_get_contents($static, false, null, 0, 20000), 'AdsDefender') !== false) {
            @unlink($static);
        }
    }

    // Migration 2.5.79 — tạo bảng scan_results
    if (version_compare($from, '2.5.79', '<')) {
        if (function_exists('adsdefender_scan_create_table')) adsdefender_scan_create_table();
    }

    // Migration 2.5.78 — tạo bảng file_monitor
    if (version_compare($from, '2.5.78', '<')) {
        if (function_exists('adsdefender_fm_create_table')) adsdefender_fm_create_table();
    }

    // Migration 2.5.59 — tạo bảng admin_log
    if (version_compare($from, '2.5.59', '<')) {
        if (function_exists('adsdefender_create_admin_log_table')) adsdefender_create_admin_log_table();
    }

    // Migration 2.5.58 — tạo bảng security_log tập trung
    if (version_compare($from, '2.5.58', '<')) {
        adsdefender_create_sec_log_table();
    }

    // Migration 2.5.39 — tạo bảng brute_events cho security modules
    if (version_compare($from, '2.5.39', '<')) {
        if (function_exists('adsdefender_create_bf_table')) adsdefender_create_bf_table();
    }

    // Migration 2.5.37 — tạo bảng lockouts + dọn dẹp dữ liệu cũ + xóa IP khỏi .htaccess
    if (version_compare($from, '2.5.37', '<')) {
        // 1. Tạo / cập nhật tất cả DB tables
        adsdefender_create_lockouts_table();
        adsdefender_create_log_table();
        if (function_exists('adsdefender_create_utm_table'))  adsdefender_create_utm_table();
        if (function_exists('adsdefender_create_lead_table')) adsdefender_create_lead_table();

        // 2. Xóa block log cũ vượt 10k dòng
        global $wpdb;
        $log_table = $wpdb->prefix . ADSDEFENDER_LOG_TABLE;
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$log_table}`");
        if ($count > 10000) {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM `{$log_table}` ORDER BY id ASC LIMIT %d",
                $count - 10000
            ));
        }

        // 4. Xóa temp whitelist cũ (nếu có từ version lỗi)
        delete_option('adsdefender_temp_whitelist');

        // 5. Cấu hình lại cache plugins
        adsdefender_configure_cache_plugins();
    }
}

// ─── REST Token ───────────────────────────────────────────────────────────────

function adsdefender_sslverify(): bool
{
    return (bool) apply_filters('adsdefender_sslverify', true);
}

function adsdefender_rest_token(): string
{
    $t = get_option('adsdefender_rest_token', '');
    if (!$t) {
        try {
            $t = bin2hex(random_bytes(24));
        } catch (Exception $e) {
            $t = wp_generate_password(48, false, false);
        }
        update_option('adsdefender_rest_token', $t, false);
    }
    return $t;
}

/**
 * Token BÍ MẬT cho /sync (lệnh đồng bộ từ máy chủ). Tách khỏi adsdefender_rest_token() vì token kia
 * được in ra mọi trang (window.adUTM.token) cho popup / conversion → ai xem mã nguồn cũng có.
 */
function adsdefender_sync_token(): string
{
    $t = get_option('adsdefender_sync_token', '');
    if (!$t) {
        $t = bin2hex(random_bytes(24));
        update_option('adsdefender_sync_token', $t, false);
    }
    return $t;
}

function adsdefender_verify_sync_token(WP_REST_Request $req)
{
    $token = (string) ($req->get_header('X-ADS-Token') ?: $req->get_param('_ads_token'));
    if (!hash_equals(adsdefender_sync_token(), $token)) {
        return new WP_Error('adsdefender_forbidden', 'Invalid token', ['status' => 403]);
    }
    return true;
}

/** Token CÔNG KHAI (in trong trang) — chỉ chống gửi form tự động đơn giản, không phải bí mật. */
function adsdefender_verify_rest_token(WP_REST_Request $req) {
    $token = $req->get_header('X-ADS-Token') ?: $req->get_param('_ads_token');
    if (!hash_equals(adsdefender_rest_token(), (string)$token)) {
        return new WP_Error('adsdefender_forbidden', 'Invalid token', ['status' => 403]);
    }
    return true;
}

// ─── Cron ─────────────────────────────────────────────────────────────────────

add_filter('cron_schedules', function ($schedules) {
    $schedules['adsdefender_30min'] = ['interval' => 1800, 'display' => 'Every 30 minutes'];
    return $schedules;
});
add_action(ADSDEFENDER_CRON_HOOK, 'adsdefender_sync_now');

// ─── DB Tables ────────────────────────────────────────────────────────────────

// ─── Lockout Table ────────────────────────────────────────────────────────────

function adsdefender_create_lockouts_table()
{
    global $wpdb;
    $table   = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE IF NOT EXISTS {$table} (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        ip            VARCHAR(45)  NOT NULL,
        source        VARCHAR(20)  NOT NULL DEFAULT 'matomo',
        lockout_count INT UNSIGNED NOT NULL DEFAULT 1,
        first_seen    DATETIME     NOT NULL,
        last_seen     DATETIME     NOT NULL,
        expires_at    DATETIME     NOT NULL,
        is_active     TINYINT(1)   NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        UNIQUE KEY uq_ip (ip),
        KEY idx_active_expires (is_active, expires_at)
    ) {$charset};");
}

function adsdefender_create_log_table()
{
    global $wpdb;
    $table   = $wpdb->prefix . ADSDEFENDER_LOG_TABLE;
    $charset = $wpdb->get_charset_collate();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta("CREATE TABLE IF NOT EXISTS {$table} (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        ip          VARCHAR(45)  NOT NULL,
        url         VARCHAR(500) NOT NULL DEFAULT '',
        user_agent  VARCHAR(300) NOT NULL DEFAULT '',
        reason      VARCHAR(80)  NOT NULL DEFAULT '',
        blocked_at  DATETIME     NOT NULL,
        first_at    DATETIME     NULL,
        hits        INT UNSIGNED NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        KEY idx_ip (ip),
        KEY idx_blocked_at (blocked_at)
    ) {$charset};");
}

// ─── Helpers ─────────────────────────────────────────────────────────────────

// Luôn trả về array — tránh crash khi DB corrupt (serialize encoding lỗi)
function adsdefender_get_manual_ips(): array
{
    $raw = get_option(ADSDEFENDER_OPTION_MANUAL, []);
    return is_array($raw) ? $raw : [];
}

function adsdefender_parse_whitelist(string $raw): array
{
    $lines = explode("\n", $raw);
    $ips   = [];
    foreach ($lines as $line) {
        // Strip inline comments (# ...)
        $line = trim(preg_replace('/#.*$/', '', $line));
        if ($line !== '') $ips[] = $line;
    }
    return $ips;
}

// ─── Lockout Core Logic ───────────────────────────────────────────────────────

/**
 * Upsert lockout cho 1 IP — atomic ON DUPLICATE KEY, không race condition.
 * Nếu lockout_count >= ban_threshold → tự động ban vĩnh viễn.
 */
function adsdefender_upsert_lockout(string $ip, string $source = 'matomo'): void
{
    // IP trong permanent ban → không cần track thêm
    $manual = adsdefender_get_manual_ips();
    if (!empty($manual) && adsdefender_ip_matches($ip, array_column($manual, 'ip'))) return;

    // IP trong whitelist → không lockout
    $opts      = adsdefender_settings();
    $whitelist = adsdefender_parse_whitelist($opts['whitelist'] ?? '');
    if (!empty($whitelist) && adsdefender_ip_matches($ip, $whitelist)) return;
    if (adsdefender_is_temp_whitelisted($ip)) return;
    if (adsdefender_never_block($ip)) return;

    // Chốt chặn cuối: không bao giờ khoá bot hợp pháp đã xác minh, bất kể
    // module nào gọi tới. Chỉ áp dụng khi khoá chính IP đang request.
    if ($ip === adsdefender_get_real_ip() && adsdefender_is_verified_bot($ip)) return;

    global $wpdb;
    $table    = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
    $duration = max(1, (int)($opts['lockout_duration'] ?? 1440)); // phút

    // Mọi mốc thời gian của bảng lockout đều do MySQL tính (NOW()) — trước đây expires_at tính bằng
    // gmdate (UTC) rồi so với NOW() (giờ MySQL, thường là +07 ở hosting VN) → lockout < 7 giờ hết hạn
    // ngay khi vừa tạo, lockout 24h thực tế chỉ còn 17h.
    $wpdb->query($wpdb->prepare(
        "INSERT INTO `{$table}` (ip, source, lockout_count, first_seen, last_seen, expires_at, is_active)
         VALUES (%s, %s, 1, NOW(), NOW(), NOW() + INTERVAL %d MINUTE, 1)
         ON DUPLICATE KEY UPDATE
             lockout_count = lockout_count + 1,
             last_seen     = NOW(),
             expires_at    = NOW() + INTERVAL %d MINUTE,
             is_active     = 1",
        $ip, $source, $duration, $duration
    ));

    adsdefender_maybe_permanent_ban($ip);
}

/**
 * Kiểm tra xem IP có đang trong lockout tạm thời không.
 */
function adsdefender_check_lockout(string $ip, ?string &$source = null): bool
{
    global $wpdb;
    $table = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
    $src = $wpdb->get_var($wpdb->prepare(
        "SELECT source FROM `{$table}` WHERE ip = %s AND is_active = 1 AND expires_at > NOW() LIMIT 1",
        $ip
    ));
    $source = (string) $src;
    return $src !== null;
}

/**
 * Nếu IP tái phạm đủ lần trong ban_period ngày → ban vĩnh viễn + ghi .htaccess.
 */
function adsdefender_maybe_permanent_ban(string $ip): void
{
    $opts      = adsdefender_settings();
    $threshold = max(1, (int)($opts['ban_threshold'] ?? 3));
    $period    = max(1, (int)($opts['ban_period']    ?? 7));

    global $wpdb;
    $table = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
    $row   = $wpdb->get_row($wpdb->prepare(
        "SELECT lockout_count, TIMESTAMPDIFF(SECOND, first_seen, NOW()) AS age FROM `{$table}` WHERE ip = %s",
        $ip
    ));
    if (!$row) return;

    $days_since = max(0, (int) $row->age) / DAY_IN_SECONDS;   // tính trong MySQL — tránh lệch múi giờ PHP / MySQL
    if ((int)$row->lockout_count < $threshold || $days_since > $period) return;

    // Ban vĩnh viễn
    $manual = adsdefender_get_manual_ips();
    $exists = !empty(array_filter($manual, fn($m) => ($m['ip'] ?? '') === $ip));
    if (!$exists) {
        $manual[] = [
            'ip'      => $ip,
            'note'    => "Auto-ban after {$row->lockout_count} lockouts",
            'added'   => current_time('mysql'),
            'source'  => 'lockout',
        ];
        update_option(ADSDEFENDER_OPTION_MANUAL, $manual, false);

    }

    // Mark lockout as escalated
    $wpdb->update($table, ['is_active' => 0], ['ip' => $ip], ['%d'], ['%s']);
}

/**
 * Cleanup lockout records hết hạn — chạy đầu mỗi cron.
 */
function adsdefender_cleanup_lockouts(): void
{
    global $wpdb;
    $table = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
    $wpdb->query("UPDATE `{$table}` SET is_active = 0 WHERE expires_at < NOW() AND is_active = 1");
}

// ─── Verified Bot (Google / Bing / Yandex …) ─────────────────────────────────
//
// Bot hợp pháp KHÔNG được rate-limit, 404-flood hay honeypot khoá IP.
// Đặc biệt quan trọng với AdsBot-Google: nó crawl landing page rất nhanh để
// chấm điểm chất lượng — bị 429 một lần là quảng cáo có thể bị từ chối.
//
// Không tin UA suông (UA giả mạo rất dễ). Xác minh theo cách Google khuyến nghị:
// rDNS về đúng domain của hãng, rồi forward-confirm hostname đó trở lại IP.
// Kết quả cache 24h vì DNS lookup tốn thời gian.

function adsdefender_bot_ua_map(): array
{
    return [
        // UA fragment (lowercase) => các hậu tố hostname hợp lệ
        'adsbot-google'        => ['.googlebot.com', '.google.com'],
        'mediapartners-google' => ['.googlebot.com', '.google.com'],
        'google-adwords'       => ['.googlebot.com', '.google.com'],   // Google-Adwords-Instant (kiểm tra trang đích)
        'google-ads-'          => ['.googlebot.com', '.google.com'],   // Google-Ads-Creatives-Assistant, Google-Ads-Qualify…
        'google-display-ads'   => ['.googlebot.com', '.google.com'],
        'googlebot'            => ['.googlebot.com', '.google.com'],
        'google-inspectiontool' => ['.googlebot.com', '.google.com'],
        'storebot-google'      => ['.googlebot.com', '.google.com'],
        'google-safety'        => ['.googlebot.com', '.google.com'],
        'apis-google'          => ['.googlebot.com', '.google.com'],
        'feedfetcher-google'   => ['.googlebot.com', '.google.com'],
        'bingbot'              => ['.search.msn.com'],
        'adidxbot'             => ['.search.msn.com'],
        'msnbot'               => ['.search.msn.com'],
        'yandexbot'            => ['.yandex.ru', '.yandex.net', '.yandex.com'],
        'yandexads'            => ['.yandex.ru', '.yandex.net', '.yandex.com'],
        'baiduspider'          => ['.baidu.com', '.baidu.jp'],
        'duckduckbot'          => ['.duckduckgo.com'],
        'applebot'             => ['.applebot.apple.com', '.apple.com'],
    ];
}

/**
 * IP hiện tại có phải bot hợp pháp đã xác minh không?
 * Trả false nếu UA không khai là bot, hoặc rDNS/forward-confirm thất bại.
 */
function adsdefender_is_verified_bot(string $ip = ''): bool
{
    static $memo = null;
    if ($memo !== null) return $memo;   // 1 request chỉ tính 1 lần

    // Chính server tự gọi vào site (cron, cache tải trước, Site Health) → mọi module bỏ qua
    if (adsdefender_is_self_ip($ip !== '' ? $ip : adsdefender_get_real_ip())) return $memo = true;

    $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '') return $memo = false;

    $suffixes = [];
    foreach (adsdefender_bot_ua_map() as $frag => $hosts) {
        if (str_contains($ua, $frag)) { $suffixes = $hosts; break; }
    }
    if (!$suffixes) return $memo = false;   // UA không khai là bot → khỏi lookup

    $ip = $ip !== '' ? $ip : adsdefender_get_real_ip();
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) return $memo = false;

    $key    = 'adsdefender_vbot_' . md5($ip);
    $cached = get_transient($key);
    if ($cached !== false) return $memo = ($cached === '1');

    $ok = adsdefender_bot_rdns_confirm($ip, $suffixes);
    // Cache kết quả tốt lâu hơn kết quả xấu (tránh khoá nhầm vì DNS chập chờn)
    set_transient($key, $ok ? '1' : '0', $ok ? DAY_IN_SECONDS : HOUR_IN_SECONDS);
    return $memo = $ok;
}

/** rDNS + forward-confirm. */
function adsdefender_bot_rdns_confirm(string $ip, array $suffixes): bool
{
    $host = @gethostbyaddr($ip);
    if (!$host || $host === $ip) return false;

    $host = strtolower(rtrim($host, '.'));
    $match = false;
    foreach ($suffixes as $suffix) {
        if (str_ends_with($host, $suffix)) { $match = true; break; }
    }
    if (!$match) return false;

    // Forward-confirm: hostname phải resolve ngược lại chính IP đó
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $recs = @dns_get_record($host, DNS_AAAA);
        foreach ($recs ?: [] as $r) {
            if (!empty($r['ipv6']) && inet_pton($r['ipv6']) === inet_pton($ip)) return true;
        }
        return false;
    }

    $ips = @gethostbynamel($host);
    return is_array($ips) && in_array($ip, $ips, true);
}

// ─── IP quản trị (whitelist tự động) ─────────────────────────────────────────
//
// IP của quản trị viên (manage_options) KHÔNG BAO GIỜ bị chặn: mọi điểm chặn (firewall,
// rate limit, quét 404, honeypot, brute force, Threat Intel, click ảo, danh sách chặn,
// chỉ-đăng-nhập-từ-VN) đều gọi adsdefender_is_temp_whitelisted().
//  • Ghi khi admin dùng site (init) VÀ ngay lúc đăng nhập thành công (wp_login)
//  • Nhớ 30 ngày kể từ lần cuối dùng — admin quay lại sau vài ngày, trước khi đăng nhập
//    (lúc dễ bị chặn nhất: trang đăng nhập) vẫn được bảo vệ. Bản cũ chỉ nhớ 24 giờ.
//  • Ghi IP mới → gỡ luôn lockout / chặn thủ công đang có của IP đó (bị chặn nhầm trước đó)

define('ADSDEFENDER_ADMIN_IP_DAYS', 30);

function adsdefender_is_temp_whitelisted(string $ip): bool
{
    $whitelist = get_option('adsdefender_temp_whitelist', []);
    return is_array($whitelist) && isset($whitelist[$ip]) && $whitelist[$ip] > time();
}

/** Danh sách IP quản trị còn hiệu lực [ip => hết hạn] */
function adsdefender_admin_ips(): array
{
    $w = get_option('adsdefender_temp_whitelist', []);
    return is_array($w) ? array_filter($w, fn($e) => $e > time()) : [];
}

function adsdefender_remember_admin_ip(string $ip, bool $force = false): void
{
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) return;
    $whitelist = adsdefender_admin_ips();
    $expiry    = time() + ADSDEFENDER_ADMIN_IP_DAYS * DAY_IN_SECONDS;
    // Gia hạn tối đa 1 lần / giờ (tránh ghi option mỗi request)
    if (!$force && isset($whitelist[$ip]) && $whitelist[$ip] > $expiry - HOUR_IN_SECONDS) return;
    $is_new = !isset($whitelist[$ip]);
    $whitelist[$ip] = $expiry;
    update_option('adsdefender_temp_whitelist', $whitelist, false);
    if ($is_new) adsdefender_unblock_ip($ip);
}

/** Gỡ mọi chặn đang có của 1 IP: lockout + danh sách chặn thủ công */
function adsdefender_unblock_ip(string $ip): void
{
    global $wpdb;
    $suppress = $wpdb->suppress_errors(true);
    $wpdb->query($wpdb->prepare("UPDATE `{$wpdb->prefix}" . ADSDEFENDER_LOCKOUT_TABLE . "` SET is_active = 0 WHERE ip = %s", $ip));
    $wpdb->suppress_errors($suppress);
    $manual = adsdefender_get_manual_ips();
    $keep   = array_values(array_filter($manual, fn($m) => ($m['ip'] ?? '') !== $ip));
    if (count($keep) !== count($manual)) update_option(ADSDEFENDER_OPTION_MANUAL, $keep, false);
}

// ─── IP của chính server (không bao giờ khoá) ────────────────────────────────
//
// WordPress tự gọi vào site (cron, Site Health, plugin cache tải trước trang…) với UA
// "WordPress/x.y; https://site". Trên hosting có NAT / sau Cloudflare, IP mà request đó mang
// tới KHÁC SERVER_ADDR (IP nội bộ) → trước đây có thể bị tính là bot / click ảo rồi bị khoá,
// làm hỏng cron, cache, webhook. Cách biết chắc IP ra ngoài của server: server tự gửi 1 request
// có mã bí mật vào chính site và ghi lại IP mà site nhìn thấy (không dùng dịch vụ ngoài).

define('ADSDEFENDER_SELFIP_OPTION', 'adsdefender_self_ips');
define('ADSDEFENDER_SELFIP_CRON',   'adsdefender_selfip_detect');

/** Các IP của chính server: SERVER_ADDR / LOCAL_ADDR, loopback, IP đã dò được */
function adsdefender_self_ips(): array
{
    static $ips = null;
    if ($ips !== null) return $ips;
    $ips = ['127.0.0.1', '::1'];
    foreach (['SERVER_ADDR', 'LOCAL_ADDR'] as $k) {
        $v = trim((string) ($_SERVER[$k] ?? ''));
        if ($v !== '' && filter_var($v, FILTER_VALIDATE_IP)) $ips[] = $v;
    }
    $saved = get_option(ADSDEFENDER_SELFIP_OPTION, []);
    foreach ((array) ($saved['ips'] ?? []) as $v) if (filter_var($v, FILTER_VALIDATE_IP)) $ips[] = $v;
    return $ips = array_values(array_unique($ips));
}

function adsdefender_is_self_ip(string $ip): bool
{
    return $ip !== '' && in_array($ip, adsdefender_self_ips(), true);
}

/**
 * IP không bao giờ được khoá vì click ảo / lockout / danh sách Matomo:
 *   - IP của chính server
 *   - mạng RIÊNG của Google (không gồm Google Cloud cho thuê): AdsBot, Google-Adwords-Instant,
 *     Googlebot, Google kiểm tra trang đích quảng cáo, proxy tải trước của Chrome. Khoá các IP này
 *     → Google không vào được trang đích → quảng cáo bị từ chối "Trang đích không hoạt động".
 *     Google không tính tiền click của bot nó, nên cũng không có gì để chặn.
 */
function adsdefender_never_block(string $ip): bool
{
    if (adsdefender_is_self_ip($ip)) return true;
    // Máy chủ xác minh Token CanhClick (track.saigon.pro) — khoá nó thì không lấy được token
    if (defined('ADSDEFENDER_CLAIM_VERIFIER') && $ip === ADSDEFENDER_CLAIM_VERIFIER) return true;
    return function_exists('adsdefender_lg_is_google_ip') && adsdefender_lg_is_google_ip($ip);
}

/** Server tự gọi vào site để biết IP ra ngoài của mình. Chạy nền (cron) mỗi ngày. */
function adsdefender_selfip_detect(): void
{
    $tok = wp_generate_password(24, false);
    set_transient('adsdefender_selfip_tok', $tok, 5 * MINUTE_IN_SECONDS);
    wp_remote_get(add_query_arg('adsdefender_selfip', $tok, home_url('/')), [
        'timeout' => 15, 'redirection' => 2, 'sslverify' => false, 'blocking' => true,
        'headers' => ['Cache-Control' => 'no-cache'],
    ]);
    delete_transient('adsdefender_selfip_tok');
}
add_action(ADSDEFENDER_SELFIP_CRON, 'adsdefender_selfip_detect');

// Đầu bên nhận — trước mọi lệnh chặn (check_ip chạy ở init priority 1)
add_action('plugins_loaded', function () {
    if (!isset($_GET['adsdefender_selfip']) || !is_string($_GET['adsdefender_selfip'])) return;
    $tok = get_transient('adsdefender_selfip_tok');
    if (!is_string($tok) || $tok === '' || !hash_equals($tok, (string) $_GET['adsdefender_selfip'])) return;
    delete_transient('adsdefender_selfip_tok');   // mã chỉ dùng 1 lần

    $seen = [];
    foreach ([adsdefender_get_real_ip(), trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''))] as $v) {
        if ($v !== '' && filter_var($v, FILTER_VALIDATE_IP)
            && !(function_exists('adsdefender_is_cloudflare_ip') && adsdefender_is_cloudflare_ip($v))) $seen[] = $v;
    }
    $old = get_option(ADSDEFENDER_SELFIP_OPTION, []);
    // Giữ cả IP cũ trong 30 ngày (server có thể ra ngoài bằng vài IP luân phiên)
    $map = array_filter((array) ($old['seen'] ?? []), fn($t) => $t > time() - 30 * DAY_IN_SECONDS);
    foreach ($seen as $v) $map[$v] = time();
    update_option(ADSDEFENDER_SELFIP_OPTION, ['ips' => array_keys($map), 'seen' => $map, 'updated' => time()], false);
    foreach ($seen as $v) adsdefender_unblock_ip($v);

    nocache_headers();
    header('Content-Type: text/plain; charset=utf-8');
    exit('ok');
}, 0);

add_action('init', function () {
    if (!wp_next_scheduled(ADSDEFENDER_SELFIP_CRON)) wp_schedule_event(time() + 60, 'daily', ADSDEFENDER_SELFIP_CRON);
});

/**
 * Gỡ khoá / gỡ dấu click ảo đã gán nhầm cho IP của server và mạng riêng của Google
 * (bản ≤ 2.5.133 khoá Google-Adwords-Instant vì "click lặp lại"). Gọi sau khi tải danh sách
 * IP Google và khi nâng cấp.
 */
function adsdefender_release_never_block(): int
{
    global $wpdb;
    $lt = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
    $tt = $wpdb->prefix . 'adsdefender_traffic';
    $suppress = $wpdb->suppress_errors(true);
    $ips = (array) $wpdb->get_col("SELECT DISTINCT ip FROM `{$lt}` WHERE is_active = 1");
    $ips = array_merge($ips, array_column(adsdefender_get_manual_ips(), 'ip'),
        (array) $wpdb->get_col("SELECT DISTINCT ip FROM `{$tt}` WHERE fraud <> ''"));
    $n = 0;
    foreach (array_unique(array_map('strval', $ips)) as $ip) {
        if ($ip === '' || !adsdefender_never_block($ip)) continue;
        adsdefender_unblock_ip($ip);
        $wpdb->query($wpdb->prepare("UPDATE `{$tt}` SET fraud = '' WHERE ip = %s", $ip));
        $n++;
    }
    $wpdb->suppress_errors($suppress);
    return $n;
}

// Priority 0 — trước check_ip (priority 1)
add_action('init', function () {
    if (!is_user_logged_in() || !current_user_can('manage_options')) return;
    adsdefender_remember_admin_ip(adsdefender_get_real_ip());
}, 0);

// Ngay lúc đăng nhập thành công (request đăng nhập chưa có phiên → init ở trên chưa bắt được)
add_action('wp_login', function ($login, $user) {
    if ($user instanceof WP_User && user_can($user, 'manage_options')) {
        adsdefender_remember_admin_ip(adsdefender_get_real_ip(), true);
    }
}, 5, 2);

// ─── Telegram ─────────────────────────────────────────────────────────────────

function adsdefender_telegram_cfg(): array
{
    return get_option('adsdefender_telegram', [
        'enabled'   => 0,
        'bot_token' => '',
        'chat_id'   => '',
        'on_lead'   => 1,
        'on_block'  => 1,
    ]);
}

function adsdefender_telegram_send(string $text): bool
{
    $cfg = adsdefender_telegram_cfg();
    if (empty($cfg['enabled']) || empty($cfg['bot_token']) || empty($cfg['chat_id'])) return false;

    $resp = wp_remote_post(
        'https://api.telegram.org/bot' . $cfg['bot_token'] . '/sendMessage',
        [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode([
                'chat_id'    => $cfg['chat_id'],
                'text'       => $text,
                'parse_mode' => 'HTML',
            ]),
            'timeout' => 8,
        ]
    );
    return !is_wp_error($resp) && wp_remote_retrieve_response_code($resp) === 200;
}

// ─── Sync IPs từ Matomo ───────────────────────────────────────────────────────

function adsdefender_sync_now(): bool
{
    $opts    = adsdefender_settings();
    $api_url = $opts['api_url'] ?? '';
    $auth    = adsdefender_matomo_auth();
    $site_id = (int) ($opts['site_id'] ?? 0);
    if (!$api_url || !$auth || !$site_id) return false;

    $url = trailingslashit($api_url) . 'index.php?' . http_build_query($auth + [
        'module'          => 'AdsDefender',
        'action'          => 'getBlockedIPs',
        'idSite'          => $site_id,
    ]);
    $response = wp_remote_get($url, ['timeout' => 60, 'sslverify' => adsdefender_sslverify()]);
    if (is_wp_error($response)) {
        update_option('adsdefender_last_error', adsdefender_redact_auth($response->get_error_message()));
        return false;
    }
    // Token sai / của site khác → báo lỗi, GIỮ NGUYÊN danh sách IP đang chặn
    if (adsdefender_is_token_rejected($auth, $response)) {
        // Token có thể đã bị đổi phía máy chủ → lấy lại tự động 1 lần (theo backoff) rồi đồng bộ lại
        static $reclaimed = false;
        if (!$reclaimed && function_exists('adsdefender_auto_claim')) {
            $reclaimed = true;
            $r = adsdefender_auto_claim('rejected', false);
            if (!empty($r['ok'])) return adsdefender_sync_now();
        }
        update_option('adsdefender_last_error', ADSDEFENDER_TOKEN_ERROR_MSG);
        return false;
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($data['success']) || !isset($data['ips'])) {
        update_option('adsdefender_last_error', 'Invalid response: ' . adsdefender_redact_auth(substr(wp_remote_retrieve_body($response), 0, 200)));
        return false;
    }
    $old_ips  = get_option(ADSDEFENDER_OPTION_IPS, []);
    $new_ips  = array_values(array_diff($data['ips'], $old_ips));

    // Cleanup lockout hết hạn trước khi upsert
    adsdefender_cleanup_lockouts();

    // IP mới từ Matomo → lockout tạm thời (có thể leo thang lên ban vĩnh viễn)
    foreach ($new_ips as $ip) {
        // Chỉ upsert IP đơn hợp lệ — bỏ subnet/CIDR
        if (filter_var($ip, FILTER_VALIDATE_IP) && strpos($ip, '/') === false) {
            adsdefender_upsert_lockout($ip, 'matomo');
        }
    }

    update_option(ADSDEFENDER_OPTION_IPS,      $data['ips'],          false);
    update_option(ADSDEFENDER_OPTION_UPDATED,  current_time('mysql'), false);
    delete_option('adsdefender_last_error');

    // Sync visitor blacklist cùng lúc
    adsdefender_sync_visitors(); // lỗi ghi vào adsdefender_last_error_visitors, không block IP sync

    // Telegram alert khi có IP mới bị block
    if (!empty($new_ips)) {
        $tg_cfg = get_option('adsdefender_telegram', []);
        if (!empty($tg_cfg['enabled']) && !empty($tg_cfg['on_block'])) {
            $site    = get_bloginfo('name');
            $count   = count($new_ips);
            $preview = implode(', ', array_slice($new_ips, 0, 5));
            $more    = $count > 5 ? " (+".($count-5)." nữa)" : '';
            $msg     = "🚫 <b>IP mới bị block</b> — {$site}\n"
                     . "Phát hiện <b>{$count}</b> IP từ Matomo:\n"
                     . "<code>{$preview}</code>{$more}";
            adsdefender_telegram_send($msg);
        }
    }

    return true;
}

// ─── Init: IP check + UTM capture ─────────────────────────────────────────────

add_action('init', function () {
    adsdefender_check_ip();
    if (function_exists('adsdefender_capture_utm')) adsdefender_capture_utm();   // module Marketing
}, 1);

// ─── IP Protection ────────────────────────────────────────────────────────────

function adsdefender_check_ip()
{
    $opts = adsdefender_settings();
    if (empty($opts['enabled'])) return;

    // Máy chủ đọc challenge khi đang lấy Token CanhClick → không chặn
    if (function_exists('adsdefender_is_token_challenge_request') && adsdefender_is_token_challenge_request()) return;

    // Skip các request hệ thống — không block
    if (defined('WP_CLI')         && WP_CLI)         return;
    if (defined('DOING_CRON')     && DOING_CRON)     return;
    if (defined('REST_REQUEST')   && REST_REQUEST)   return;
    if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) return;
    if (is_admin()) return;

    // Heartbeat AJAX → skip
    if (wp_doing_ajax() && ($_POST['action'] ?? '') === 'heartbeat') return;

    // (Bỏ ngoại lệ "/adsdefender-blocked" trong URL: từ 2.5.122 trang chặn hiện tại chỗ,
    // không chuyển hướng — ngoại lệ cũ chỉ còn tác dụng cho IP bị chặn lách bằng
    // "?x=/adsdefender-blocked".)

    $ip = adsdefender_get_real_ip();
    if (!$ip) return;

    // IP của chính server, mạng riêng của Google (AdsBot / kiểm tra trang đích quảng cáo) → không chặn
    if (adsdefender_never_block($ip)) return;

    // Temp whitelist — admin IP 24h
    if (adsdefender_is_temp_whitelisted($ip)) return;

    // Permanent whitelist
    $whitelist = adsdefender_parse_whitelist($opts['whitelist'] ?? '');
    if (!empty($whitelist) && adsdefender_ip_matches($ip, $whitelist)) return;

    // Kiểm tra visitor ID từ cookie Matomo — block dù IP mới (P2: IP rotation fraud)
    $visitor_id = adsdefender_get_matomo_visitor_id();
    if ($visitor_id && adsdefender_is_visitor_blocked($visitor_id)) {
        adsdefender_log_block($ip, 'visitor');
        adsdefender_block_visitor($opts['block_action'] ?? 'redirect', $opts);
        return;
    }

    $manual = adsdefender_get_manual_ips();
    if (!empty($manual) && adsdefender_ip_matches($ip, array_column($manual, 'ip'))) {
        adsdefender_log_block($ip, 'manual');
        adsdefender_block_visitor($opts['block_action'] ?? 'redirect', $opts);
        return;
    }

    // Lockout tạm thời (PHP-level, có expire)
    if (adsdefender_check_lockout($ip, $lock_src)) {
        adsdefender_log_block($ip, 'lockout:' . $lock_src);
        adsdefender_block_visitor($opts['block_action'] ?? 'redirect', $opts);
        return;
    }

    $blocked = get_option(ADSDEFENDER_OPTION_IPS, []);
    if (empty($blocked)) return;

    if (adsdefender_ip_matches($ip, $blocked)) {
        adsdefender_log_block($ip, 'blocklist');
        adsdefender_block_visitor($opts['block_action'] ?? 'redirect', $opts);
    }
}

function adsdefender_get_real_ip(): string
{
    $opts = adsdefender_settings();

    if (!empty($opts['behind_cloudflare'])) {
        $remote = trim($_SERVER['REMOTE_ADDR'] ?? '');
        if (adsdefender_is_cloudflare_ip($remote)) {
            $cf = trim($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
            if ($cf && filter_var($cf, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $cf;
            }
        }
        // REMOTE_ADDR không thuộc Cloudflare → không tin CF header, dùng REMOTE_ADDR trực tiếp
        if ($remote && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $remote;
        }
    } elseif (!empty($opts['behind_proxy'])) {
        // Chỉ tin X-Real-IP khi kết nối THỰC SỰ đến từ proxy (REMOTE_ADDR là proxy đáng tin).
        // Trước đây tin header từ bất kỳ ai → kẻ tấn công gọi thẳng vào IP gốc của server với
        // X-Real-IP tuỳ ý: né mọi lệnh chặn / brute force / rate limit (đổi IP mỗi request),
        // mạo danh IP trong whitelist để né firewall, hoặc gán click ảo cho IP người khác để họ bị khoá.
        $remote = trim($_SERVER['REMOTE_ADDR'] ?? '');
        if (adsdefender_is_trusted_proxy($remote)) {
            $ip = trim($_SERVER['HTTP_X_REAL_IP'] ?? '');
            if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $ip;
        }
        if ($remote && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $remote;
    } else {
        $ip = trim($_SERVER['REMOTE_ADDR'] ?? '');
        if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return $ip;
    }
    // Fallback không filter private (local/staging)
    $ip = trim($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

/**
 * Proxy đáng tin: loopback / mạng nội bộ (proxy chạy cùng máy hoặc cùng LAN — nginx trước PHP-FPM,
 * load balancer nội bộ) hoặc IP / CIDR admin khai báo ở "Proxy tin cậy" (CDN khác Cloudflare).
 */
function adsdefender_is_trusted_proxy(string $remote): bool
{
    if ($remote === '' || !filter_var($remote, FILTER_VALIDATE_IP)) return false;
    if (!filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return true;
    $list = adsdefender_parse_whitelist(adsdefender_settings()['trusted_proxies'] ?? '');
    return $list && adsdefender_ip_matches($remote, $list);
}

function adsdefender_is_cloudflare_ip(string $ip): bool
{
    // Cloudflare published IP ranges — cập nhật lần cuối 2025-01
    // https://www.cloudflare.com/ips/
    static $cf_ranges = [
        '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '104.16.0.0/13',   '104.24.0.0/14',   '108.162.192.0/18',
        '131.0.72.0/22',   '141.101.64.0/18',  '162.158.0.0/15',
        '172.64.0.0/13',   '173.245.48.0/20',  '188.114.96.0/20',
        '190.93.240.0/20', '197.234.240.0/22', '198.41.128.0/17',
        // IPv6
        '2400:cb00::/32',  '2606:4700::/32',   '2803:f800::/32',
        '2405:b500::/32',  '2405:8100::/32',   '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];
    return adsdefender_ip_matches($ip, $cf_ranges);
}

function adsdefender_ip_matches(string $ip, array $list): bool
{
    $isIPv6 = strpos($ip, ':') !== false;
    if ($isIPv6) {
        $ipBin = inet_pton($ip);
        if ($ipBin === false) return false;
        foreach ($list as $entry) {
            $entry = trim($entry);
            if ($entry === '') continue;
            if (strpos($entry, '/') !== false) {
                [$subnet, $bits] = explode('/', $entry, 2);
                $bits    = (int) $bits;
                if ($bits < 0 || $bits > 128) continue;
                $netBin  = inet_pton($subnet);
                if ($netBin === false) continue;
                $bytes   = (int) ceil($bits / 8);
                $ipPart  = substr($ipBin,  0, $bytes);
                $netPart = substr($netBin, 0, $bytes);
                if ($bits % 8 !== 0) {
                    $mask    = 0xFF << (8 - ($bits % 8)) & 0xFF;
                    $ipPart  = substr($ipPart,  0, -1) . chr(ord(substr($ipPart,  -1)) & $mask);
                    $netPart = substr($netPart, 0, -1) . chr(ord(substr($netPart, -1)) & $mask);
                }
                if ($ipPart === $netPart) return true;
            } else {
                // So sánh binary để normalize ::1 vs 0:0:0:0:0:0:0:1
                $entryBin = inet_pton(trim($entry));
                if ($entryBin !== false && $entryBin === $ipBin) return true;
            }
        }
        return false;
    }
    $ipLong = ip2long($ip);
    if ($ipLong === false) return false;
    foreach ($list as $entry) {
        $entry = trim($entry);
        if ($entry === '') continue;
        if (strpos($entry, '/') !== false) {
            [$subnet, $bits] = explode('/', $entry, 2);
            $bits    = (int) $bits;
            if ($bits < 0 || $bits > 32) continue;
            $mask    = $bits === 0 ? 0 : (int)((-1 << (32 - $bits)) & 0xFFFFFFFF);
            $netLong = ip2long($subnet);
            if ($netLong !== false && ($ipLong & $mask) === ($netLong & $mask)) return true;
        } elseif ($entry === $ip) {
            return true;
        }
    }
    return false;
}

/**
 * Mã lý do chặn → nhãn tiếng Việt cho trang log. Mã có thể kèm chi tiết sau dấu ':'
 * (bad_ua:bytespider, lockout:firewall).
 */
function adsdefender_block_reason_label(string $reason): string
{
    if ($reason === '') return '';
    [$code, $detail] = array_pad(explode(':', $reason, 2), 2, '');
    $map = [
        'visitor'     => 'Visitor Matomo đã bị chặn (đổi IP vẫn nhận ra)',
        'manual'      => 'IP trong danh sách chặn thủ công',
        'blocklist'   => 'IP trong danh sách chặn click ảo',
        'sqli'        => 'Firewall: SQL injection',
        'xss'         => 'Firewall: chèn script (XSS)',
        'traversal'   => 'Firewall: dò file hệ thống / LFI',
        'shellcode'   => 'Firewall: chèn mã thực thi (RCE)',
        'bad_ua'      => 'User-Agent bị chặn',
        'empty_ua'    => 'Không có User-Agent, vào trang nhạy cảm',
        'rate_limit'  => 'Quá nhiều request',
        'flood_404'   => 'Dò quét liên tục (nhiều lỗi 404)',
        '404_flood'   => 'Dò quét liên tục (nhiều lỗi 404)',
        'honeypot'    => 'Điền vào ô bẫy bot (honeypot)',
        'brute_force' => 'Đăng nhập sai nhiều lần',
        'login_bot'   => 'Bot dò mật khẩu (POST thẳng vào wp-login.php)',
        'login_geo'   => 'Vào trang đăng nhập từ ngoài Việt Nam',
        'geo_foreign' => 'IP ngoài Việt Nam (chỉ phục vụ khách VN)',
        'firewall'    => 'Firewall',
        'matomo'      => 'Click ảo (Matomo)',
        'clickfraud'  => 'Click ảo (Live Traffic)',
    ];
    if ($code === 'lockout') {
        return 'Đang bị khoá tạm' . ($detail !== '' ? ' — ' . ($map[$detail] ?? $detail) : '');
    }
    $label = $map[$code] ?? $code;
    return $detail !== '' ? $label . ': ' . $detail : $label;
}

/**
 * Ghi 1 lần chặn vào block log. $reason: mã lý do (xem adsdefender_block_reason_label()).
 */
function adsdefender_log_block(string $ip, string $reason = ''): void
{
    if (empty(adsdefender_settings()['log_enabled'])) return;
    global $wpdb;
    $table = $wpdb->prefix . ADSDEFENDER_LOG_TABLE;
    $url   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
           . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '');
    $row = [
        'ip'         => $ip,
        'url'        => substr($url, 0, 500),
        'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 300),
        'reason'     => substr($reason, 0, 80),
        'blocked_at' => current_time('mysql'),
    ];
    $suppress = $wpdb->suppress_errors(true);
    // Gộp: cùng IP + cùng lý do trong 1 giờ → 1 dòng, tăng số lần (hits). Bot quét 1000 request
    // chỉ thành 1 dòng "×1000" thay vì 1000 dòng đẩy hết log khác ra khỏi giới hạn 10.000.
    // blocked_at = lần gần nhất, first_at = lần đầu; url / UA = lần gần nhất.
    $id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM `{$table}` WHERE ip = %s AND reason = %s AND blocked_at >= %s ORDER BY id DESC LIMIT 1",
        $ip, $row['reason'], date('Y-m-d H:i:s', current_time('timestamp') - HOUR_IN_SECONDS)));
    if ($id && $wpdb->query($wpdb->prepare(
            "UPDATE `{$table}` SET hits = hits + 1, blocked_at = %s, url = %s, user_agent = %s WHERE id = %d",
            $row['blocked_at'], $row['url'], $row['user_agent'], $id))) {
        $wpdb->suppress_errors($suppress);
        return;
    }
    $row['first_at'] = $row['blocked_at'];
    // Bảng cũ chưa có cột mới (migration chưa chạy) → vẫn ghi được phần còn lại
    if ($wpdb->insert($table, $row) === false) {
        unset($row['first_at']);
        if ($wpdb->insert($table, $row) !== false) { $wpdb->suppress_errors($suppress); return; }
        unset($row['reason']);
        $wpdb->insert($table, $row);
    }
    $wpdb->suppress_errors($suppress);
    if (mt_rand(1, 100) === 1) {
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
        if ($count > 10000) {
            $wpdb->query($wpdb->prepare("DELETE FROM `{$table}` ORDER BY id ASC LIMIT %d", $count - 10000));
        }
    }
}

function adsdefender_block_visitor(string $action, array $opts): void
{
    $GLOBALS['adsdefender_block_reason'] = 'fraud';
    switch ($action) {
        case 'redirect':
            // Chỉ chuyển sang website KHÁC. URL trống hoặc trỏ về chính site này
            // (vd. trang chủ) sẽ bị chặn lại ngay → vòng lặp redirect vô hạn,
            // hoặc wp_redirect('') không làm gì → khách thấy trang trắng.
            $url  = trim((string) ($opts['redirect_url'] ?? ''));
            $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
            $self = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
            if ($host !== '' && $host !== $self && preg_match('#^https?://#i', $url)) {
                if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
                nocache_headers();
                header('X-Robots-Tag: noindex, nofollow', true);
                wp_redirect($url, 302, 'CanhClick');
                exit;
            }
            adsdefender_block_response('fraud', 403);
            break;
        case 'blank':
            if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
            nocache_headers();
            status_header(403);
            header('X-Robots-Tag: noindex, nofollow', true);
            echo '<!DOCTYPE html><html><head><meta name="robots" content="noindex,nofollow"></head><body></body></html>';
            exit;
        default:   // '403' — trang chặn (includes/block-page.php)
            adsdefender_block_response('fraud', 403);
    }
}

// ─── Visitor Blacklist ────────────────────────────────────────────────────────

/**
 * Sync danh sách visitor IDs bị block từ Matomo về WP option.
 * Gọi cùng lúc với adsdefender_sync_now() trong cron.
 */
function adsdefender_sync_visitors(): bool
{
    $opts    = adsdefender_settings();
    $api_url = $opts['api_url'] ?? '';
    $auth    = adsdefender_matomo_auth();
    $site_id = (int) ($opts['site_id'] ?? 0);
    if (!$api_url || !$auth || !$site_id) return false;

    $url = trailingslashit($api_url) . 'index.php?' . http_build_query($auth + [
        'module'          => 'AdsDefender',
        'action'          => 'getBlockedVisitors',
        'idSite'          => $site_id,
    ]);
    $response = wp_remote_get($url, ['timeout' => 60, 'sslverify' => adsdefender_sslverify()]);
    if (is_wp_error($response)) {
        update_option('adsdefender_last_error_visitors', adsdefender_redact_auth($response->get_error_message()));
        return false;
    }
    // Token sai → giữ nguyên danh sách visitor đang chặn
    if (adsdefender_is_token_rejected($auth, $response)) {
        update_option('adsdefender_last_error_visitors', ADSDEFENDER_TOKEN_ERROR_MSG);
        return false;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($data['success']) || !isset($data['visitors'])) {
        update_option('adsdefender_last_error_visitors', 'Invalid response: ' . adsdefender_redact_auth(substr(wp_remote_retrieve_body($response), 0, 200)));
        return false;
    }

    $map = array_fill_keys(array_map('strtolower', $data['visitors']), true);
    update_option(ADSDEFENDER_OPTION_VISITORS, $map, false);
    delete_option('adsdefender_last_error_visitors');
    return true;
}

/**
 * Parse Matomo visitor ID từ cookie _pk_id.N.domain
 * Cookie format: visitorId.firstVisitTime.visitCount.lastVisitTime.lastEcomOrderTime
 * visitorId = 16 ký tự hex (8 bytes).
 */
function adsdefender_get_matomo_visitor_id(): string
{
    $opts    = adsdefender_settings();
    $site_id = (int) ($opts['site_id'] ?? 0);
    if (!$site_id) return '';

    // Matomo set cookie với 2 format tùy server config:
    // Format chuẩn:     _pk_id.12.xxxx  (dùng dấu chấm)
    // Format underscore: _pk_id_12_xxxx  (PHP tự đổi . → _ trong cookie name)
    // PHP tự động convert dấu chấm trong cookie name thành underscore
    // nên "_pk_id.12.7275" khi đọc qua $_COOKIE thành "_pk_id_12_7275"
    $prefixes = [
        '_pk_id.' . $site_id . '.',   // format gốc (nếu server giữ nguyên)
        '_pk_id_' . $site_id . '_',   // PHP auto-convert . → _
    ];

    foreach ($_COOKIE as $name => $value) {
        foreach ($prefixes as $prefix) {
            if (strpos($name, $prefix) === 0) {
                $parts = explode('.', $value);
                $vid   = strtolower(trim($parts[0] ?? ''));
                if (strlen($vid) === 16 && ctype_xdigit($vid)) {
                    return $vid;
                }
            }
        }
    }
    return '';
}

/**
 * Kiểm tra visitor ID có trong blacklist không.
 * Blacklist lưu dưới dạng 16-char hex (8 bytes → HEX = 16 chars).
 * Matomo block_ads_history lưu id_visitor BINARY(8), HEX() = 16 chars.
 */
function adsdefender_is_visitor_blocked(string $visitor_id): bool
{
    if (empty($visitor_id)) return false;
    $map = get_option(ADSDEFENDER_OPTION_VISITORS, []);
    if (empty($map)) return false;
    return isset($map[strtolower($visitor_id)]);
}

// ─── REST: sync trigger ────────────────────────────────────────────────────────

add_action('rest_api_init', function () {
    register_rest_route('adsdefender/v1', '/sync', [
        'methods'             => 'POST',
        'callback'            => function () {
            // Tối đa 1 lần / phút — mỗi lần sync là 1 request ra máy chủ Matomo kèm secret
            if (get_transient('adsdefender_sync_rl')) {
                return new WP_Error('adsdefender_rate_limited', 'Too many requests', ['status' => 429]);
            }
            set_transient('adsdefender_sync_rl', 1, MINUTE_IN_SECONDS);
            $ok = adsdefender_sync_now();
            if (!$ok) {
                return new WP_Error('adsdefender_sync_failed',
                    get_option('adsdefender_last_error', 'Sync failed'),
                    ['status' => 502]
                );
            }
            return [
                'synced'   => true,
                'ips'      => count(get_option(ADSDEFENDER_OPTION_IPS, [])),
                'visitors' => count(get_option(ADSDEFENDER_OPTION_VISITORS, [])),
            ];
        },
        'permission_callback' => 'adsdefender_verify_sync_token',
    ]);
});

// ─── Site Groups: cross-site block sharing ────────────────────────────────────

function adsdefender_get_site_groups(): array
{
    return get_option('adsdefender_site_groups', []);
    // Cấu trúc: [['tag' => 'dien-lanh', 'site_id' => 5, 'label' => 'abc.vn'], ...]
}

function adsdefender_save_site_groups(array $groups): void
{
    update_option('adsdefender_site_groups', $groups, false);
}

/**
 * Gọi Matomo để lấy danh sách sites cùng tag của site hiện tại.
 * Returns: ['dien-lanh' => [['id' => 5, 'name' => 'abc.vn'], ...], ...]
 */
function adsdefender_fetch_site_group_preview(): array
{
    $opts    = adsdefender_settings();
    $api_url = rtrim($opts['api_url'] ?? '', '/');
    $auth    = adsdefender_matomo_auth();
    $site_id = (int) ($opts['site_id'] ?? 0);
    if (!$api_url || !$auth || !$site_id) return [];

    $url = $api_url . '/index.php?' . http_build_query([
        'module'          => 'AdsDefender',
        'action'          => 'getSiteGroups',
        'idSite'          => $site_id,
    ] + $auth + [
        'format'          => 'json',
    ]);

    $resp = wp_remote_get($url, ['timeout' => 15, 'sslverify' => adsdefender_sslverify()]);
    if (is_wp_error($resp)) return [];
    $data = json_decode(wp_remote_retrieve_body($resp), true);
    return $data['groups'] ?? [];
}

// ─── Cache Plugin Compatibility ──────────────────────────────────────────────
//
// Chiến lược theo loại server (cấu hình tại Settings → Web Server):
//
//  OLS / Nginx  → cookie "adsdefender_nc=1" + header no-cache
//                 OLS cần rule "Do Not Cache" khi cookie này tồn tại:
//                 OLS Admin → VHost → Cache → Do Not Cache →
//                 Type: Cookie Name | Value: adsdefender_nc
//
//  LiteSpeed Enterprise / Apache → ghi Deny vào .htaccess (đọc ở tầng server)
//
//  auto → đọc SERVER_SOFTWARE để tự chọn
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Tự động cấu hình các cache plugin phổ biến:
 * thêm _pk_id + adsdefender_nc vào danh sách cookie bypass cache.
 * Idempotent — chỉ ghi khi chưa có, không ghi đè toàn bộ config.
 */
function adsdefender_configure_cache_plugins(): array
{
    $cookies = ['_pk_id', 'adsdefender_nc'];
    $results = [];

    // ── LiteSpeed Cache ───────────────────────────────────────────────────────
    if (defined('LSCWP_V') || class_exists('LiteSpeed\Core')) {
        $key     = 'litespeed.conf.cache-exc_cookies';
        $current = get_option($key, '');
        $changed = false;
        foreach ($cookies as $c) {
            if (!preg_match('/(?:^|[\r\n])' . preg_quote($c, '/') . '(?:$|[\r\n])/', $current)) {
                $current = trim($current . "\n" . $c);
                $changed = true;
            }
        }
        if ($changed) {
            update_option($key, $current);
            do_action('litespeed_purge_all');
            $results[] = 'LiteSpeed Cache';
        }
    }

    // ── WP Rocket ────────────────────────────────────────────────────────────
    if (defined('WP_ROCKET_VERSION')) {
        $settings = get_option('wp_rocket_settings', []);
        $current  = (array) ($settings['cache_reject_cookies'] ?? []);
        $changed  = false;
        foreach ($cookies as $c) {
            if (!in_array($c, $current, true)) {
                $current[] = $c;
                $changed   = true;
            }
        }
        if ($changed) {
            $settings['cache_reject_cookies'] = $current;
            update_option('wp_rocket_settings', $settings);
            if (function_exists('rocket_clean_domain')) rocket_clean_domain();
            $results[] = 'WP Rocket';
        }
    }

    // ── W3 Total Cache ────────────────────────────────────────────────────────
    if (defined('W3TC')) {
        $settings = get_option('w3tc_pgcache', []);
        $current  = (array) ($settings['reject.cookie'] ?? []);
        $changed  = false;
        foreach ($cookies as $c) {
            if (!in_array($c, $current, true)) {
                $current[] = $c;
                $changed   = true;
            }
        }
        if ($changed) {
            $settings['reject.cookie'] = $current;
            update_option('w3tc_pgcache', $settings);
            $results[] = 'W3 Total Cache';
        }
    }

    // ── WP Super Cache ────────────────────────────────────────────────────────
    if (defined('WPCACHEHOME')) {
        $config_file = WPCACHEHOME . 'wp-cache-config.php';
        if (is_writable($config_file)) {
            $content = file_get_contents($config_file);
            $changed = false;
            foreach ($cookies as $c) {
                // wpsc_rejected_cookies = array('cookie1', 'cookie2')
                if (strpos($content, "'$c'") === false && strpos($content, "\"$c\"") === false) {
                    $content = preg_replace(
                        '/(\$wpsc_rejected_cookies\s*=\s*array\s*\()/',
                        "$1 '$c',",
                        $content
                    );
                    $changed = true;
                }
            }
            if ($changed) {
                file_put_contents($config_file, $content, LOCK_EX);
                $results[] = 'WP Super Cache';
            }
        }
    }

    // ── Cache Enabler ─────────────────────────────────────────────────────────
    if (defined('CACHE_ENABLER_VERSION')) {
        $settings = get_option('cache_enabler', []);
        $current  = array_filter(array_map('trim', explode("\n", $settings['excluded_cookies'] ?? '')));
        $changed  = false;
        foreach ($cookies as $c) {
            if (!in_array($c, $current, true)) {
                $current[] = $c;
                $changed   = true;
            }
        }
        if ($changed) {
            $settings['excluded_cookies'] = implode("\n", $current);
            update_option('cache_enabler', $settings);
            $results[] = 'Cache Enabler';
        }
    }

    // ── Breeze (Cloudways) ───────────────────────────────────────────────────
    if (defined('BREEZE_VERSION')) {
        $settings = get_option('breeze-advanced-settings', []);
        $current  = array_filter(array_map('trim', explode(',', $settings['breeze-disable-cookies'] ?? '')));
        $changed  = false;
        foreach ($cookies as $c) {
            if (!in_array($c, $current, true)) {
                $current[] = $c;
                $changed   = true;
            }
        }
        if ($changed) {
            $settings['breeze-disable-cookies'] = implode(',', $current);
            update_option('breeze-advanced-settings', $settings);
            $results[] = 'Breeze';
        }
    }

    return $results;
}

// Alias để activation hook gọi
function adsdefender_configure_litespeed_cache(): bool
{
    return count(adsdefender_configure_cache_plugins()) > 0;
}

// Tự động chạy khi plugin load — idempotent, chỉ ghi khi chưa có
add_action('plugins_loaded', function () {
    static $done = false;
    if (!$done) {
        $done = true;
        adsdefender_configure_cache_plugins();
    }
}, 20);

function adsdefender_detect_server(): string
{
    $sw = strtolower($_SERVER['SERVER_SOFTWARE'] ?? '');
    if (strpos($sw, 'openlitespeed') !== false) return 'openlitespeed';
    if (strpos($sw, 'litespeed')     !== false) return 'litespeed';
    if (strpos($sw, 'nginx')         !== false) return 'nginx';
    if (strpos($sw, 'apache')        !== false) return 'apache';
    return 'apache'; // fallback an toàn
}

function adsdefender_detect_server_type(): string
{
    $setting = adsdefender_settings()['web_server'] ?? 'auto';
    return $setting === 'auto' ? adsdefender_detect_server() : $setting;
}

function adsdefender_effective_server(): string
{
    $setting = adsdefender_settings()['web_server'] ?? 'auto';
    return $setting === 'auto' ? adsdefender_detect_server() : $setting;
}

// Chạy ở priority 0 — trước adsdefender_check_ip (priority 1)
add_action('init', function () {
    $opts = adsdefender_settings();
    if (empty($opts['enabled'])) return;
    if (is_admin() || (defined('DOING_CRON') && DOING_CRON)) return;


    $ip = adsdefender_get_real_ip();
    if (!$ip) return;

    $whitelist = adsdefender_parse_whitelist($opts['whitelist'] ?? '');
    if (!empty($whitelist) && adsdefender_ip_matches($ip, $whitelist)) {
        // IP whitelist: dọn cookie blocked nếu sót
        if (!empty($_COOKIE['adsdefender_nc'])) {
            setcookie('adsdefender_nc', '', time() - 3600, '/', '', is_ssl(), true);
        }
        return;
    }

    $blocked     = get_option(ADSDEFENDER_OPTION_IPS, []);
    $manual      = adsdefender_get_manual_ips();
    if (!is_array($manual)) $manual = [];
    $all_blocked = array_merge((array)$blocked, array_column($manual, 'ip'));

    $visitor_id = adsdefender_get_matomo_visitor_id();
    $is_blocked = ($visitor_id && adsdefender_is_visitor_blocked($visitor_id))
               || (!empty($all_blocked) && adsdefender_ip_matches($ip, $all_blocked));

    $server = adsdefender_effective_server();

    if ($is_blocked) {
        if (in_array($server, ['openlitespeed', 'nginx'])) {
            // Cookie approach: OLS/Nginx không đọc .htaccess
            if (empty($_COOKIE['adsdefender_nc'])) {
                setcookie('adsdefender_nc', '1', [
                    'expires'  => time() + 3600,
                    'path'     => '/',
                    'secure'   => is_ssl(),
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            header('X-LiteSpeed-Cache-Control: no-cache');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            // LSCWP plugin API nếu có
            if (defined('LSCWP_V') || class_exists('LiteSpeed\Core')) {
                do_action('litespeed_control_set_nocache', 'adsdefender_blocked');
            }
        }
        // LiteSpeed Enterprise / Apache: .htaccess đã block ở tầng server
        // (cập nhật qua adsdefender_update_htaccess() khi sync)
    } else {
        // IP sạch: dọn cookie cũ nếu sót
        if (!empty($_COOKIE['adsdefender_nc'])) {
            setcookie('adsdefender_nc', '', time() - 3600, '/', '', is_ssl(), true);
        }
    }
}, 0);

// IP block qua .htaccess đã bị tắt — block IP chỉ thực hiện qua PHP
function adsdefender_update_htaccess(array $ips): void {} // no-op

function adsdefender_remove_htaccess_block(): void {} // no-op

// AJAX: add tag
add_action('wp_ajax_adsdefender_add_group_tag', function () {
    check_ajax_referer('adsdefender_groups', 'nonce');
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

    $tag = sanitize_text_field($_POST['tag'] ?? '');
    $tag = preg_replace('/[^a-z0-9\-]/', '', strtolower($tag));
    if (empty($tag)) wp_send_json_error('Tag không hợp lệ');

    // addSiteGroup không nhận token — site dùng Token CanhClick thì saigon.pro quản lý nhóm
    if (adsdefender_site_token() !== '') wp_send_json_error('Quản lý nhóm site do saigon.pro thực hiện');

    $opts    = adsdefender_settings();
    $api_url = rtrim($opts['api_url'] ?? '', '/');
    $auth    = adsdefender_matomo_auth();
    $site_id = (int) ($opts['site_id'] ?? 0);

    if (!$api_url || !$auth || !$site_id) {
        wp_send_json_error('Chưa cấu hình Matomo URL/Secret/Site ID');
    }

    $url  = $api_url . '/index.php?' . http_build_query([
        'module'          => 'AdsDefender',
        'action'          => 'addSiteGroup',
        'idSite'          => $site_id,
        'tag'             => $tag,
    ] + $auth + [
        'format'          => 'json',
    ]);
    $resp = wp_remote_post($url, ['timeout' => 15, 'sslverify' => adsdefender_sslverify()]);
    if (is_wp_error($resp)) wp_send_json_error($resp->get_error_message());

    $data = json_decode(wp_remote_retrieve_body($resp), true);
    if (!empty($data['success'])) {
        $preview = adsdefender_fetch_site_group_preview();
        wp_send_json_success(['tag' => $tag, 'groups' => $preview]);
    }
    wp_send_json_error($data['message'] ?? 'Lỗi không xác định');
});

// AJAX: remove tag
add_action('wp_ajax_adsdefender_remove_group_tag', function () {
    check_ajax_referer('adsdefender_groups', 'nonce');
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

    $tag = sanitize_text_field($_POST['tag'] ?? '');
    if (empty($tag)) wp_send_json_error('Tag không hợp lệ');

    // removeSiteGroup không nhận token — site dùng Token CanhClick thì saigon.pro quản lý nhóm
    if (adsdefender_site_token() !== '') wp_send_json_error('Quản lý nhóm site do saigon.pro thực hiện');

    $opts    = adsdefender_settings();
    $api_url = rtrim($opts['api_url'] ?? '', '/');
    $auth    = adsdefender_matomo_auth();
    $site_id = (int) ($opts['site_id'] ?? 0);

    $url  = $api_url . '/index.php?' . http_build_query([
        'module'          => 'AdsDefender',
        'action'          => 'removeSiteGroup',
        'idSite'          => $site_id,
        'tag'             => $tag,
    ] + $auth + [
        'format'          => 'json',
    ]);
    $resp = wp_remote_post($url, ['timeout' => 15, 'sslverify' => adsdefender_sslverify()]);
    if (is_wp_error($resp)) wp_send_json_error($resp->get_error_message());

    $data = json_decode(wp_remote_retrieve_body($resp), true);
    if (!empty($data['success'])) {
        $preview = adsdefender_fetch_site_group_preview();
        wp_send_json_success(['tag' => $tag, 'groups' => $preview]);
    }
    wp_send_json_error($data['message'] ?? 'Lỗi không xác định');
});

// AJAX: auto-detect Matomo Site ID từ URL + Secret Key
add_action('wp_ajax_adsdefender_detect_matomo', function () {
    check_ajax_referer('adsdefender_detect_matomo', 'nonce');
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

    $api_url = esc_url_raw(trim($_POST['api_url'] ?? ''));
    $secret  = sanitize_text_field($_POST['secret'] ?? '');
    $token   = trim(sanitize_text_field($_POST['site_token'] ?? ''));

    if ($token !== '' && !preg_match(ADSDEFENDER_TOKEN_RE, $token)) {
        wp_send_json_error('Token CanhClick không đúng định dạng (cc_<SiteID>_<40 ký tự hex>).');
    }
    // Dùng giá trị đang nhập trên form (chưa lưu): có token thì chỉ gửi token
    $auth = $token !== '' ? ['site_token' => $token] : ($secret !== '' ? ['i_am_super_user' => $secret] : []);

    if (empty($api_url) || !$auth) {
        wp_send_json_error('Cần nhập Matomo URL và Token CanhClick (hoặc Secret Key) trước.');
    }

    $api_url = rtrim($api_url, '/');

    // Call AdsDefender getSitesList endpoint (site_token hoặc i_am_super_user, bypasses Matomo login)
    $url = $api_url . '/index.php?' . http_build_query($auth + [
        'module'          => 'AdsDefender',
        'action'          => 'getSitesList',
    ]);

    $resp = wp_remote_get($url, ['timeout' => 15, 'sslverify' => adsdefender_sslverify()]);
    if (is_wp_error($resp)) {
        wp_send_json_error('Không kết nối được Matomo: ' . $resp->get_error_message());
    }

    if (adsdefender_is_token_rejected($auth, $resp)) {
        wp_send_json_error(ADSDEFENDER_TOKEN_ERROR_MSG . ' — máy chủ từ chối token này.');
    }

    $code = wp_remote_retrieve_response_code($resp);
    $body = wp_remote_retrieve_body($resp);
    $data = json_decode($body, true);

    if ($code !== 200 || empty($data['success']) || !isset($data['sites'])) {
        $msg = $data['message'] ?? ('HTTP ' . $code . ' — ' . substr($body, 0, 100));
        wp_send_json_error('Lỗi: ' . $msg);
    }

    // Có token: máy chủ chỉ trả đúng 1 site — chính là site của token → điền luôn Site ID
    if (isset($auth['site_token'])) {
        $site = count($data['sites']) === 1 ? reset($data['sites']) : null;
        $sid  = (int) ($site['id'] ?? 0);
        if (!$sid) wp_send_json_error('Lỗi: máy chủ không trả về site của token.');
        $sname = (string) ($site['name'] ?? '');
        $surl  = (string) ($site['url'] ?? '');
        wp_send_json_success([
            'site_id'   => $sid,
            'site_name' => $sname,
            'site_url'  => $surl,
            'all_sites' => [['id' => $sid, 'name' => $sname, 'url' => $surl]],
            'message'   => "✅ Site của token: [{$sid}] {$sname} ({$surl})",
        ]);
    }

    // Match WP home_url() against site URLs in Matomo
    $home      = trailingslashit(strtolower(home_url()));
    $home_host = parse_url($home, PHP_URL_HOST);

    $matched   = null;
    $all_sites = [];

    foreach ($data['sites'] as $site) {
        $sid   = (int)($site['id'] ?? 0);
        $sname = $site['name'] ?? '';
        $surl  = trailingslashit(strtolower($site['url'] ?? ''));
        $shost = parse_url($surl, PHP_URL_HOST);

        $all_sites[] = ['id' => $sid, 'name' => $sname, 'url' => $site['url']];

        // Exact match first, then host match
        if ($surl === $home || $shost === $home_host) {
            $matched      = $sid;
            $matched_name = $sname;
            $matched_url  = $site['url'];
        }
    }

    if ($matched) {
        wp_send_json_success([
            'site_id'      => $matched,
            'site_name'    => $matched_name,
            'site_url'     => $matched_url,
            'all_sites'    => $all_sites,
            'message'      => "✅ Tìm thấy: [{$matched}] {$matched_name} ({$matched_url})",
        ]);
    }

    // Not matched — return list so user can pick
    wp_send_json_success([
        'site_id'   => null,
        'all_sites' => $all_sites,
        'message'   => '⚠️ Không tự nhận diện được — chọn thủ công bên dưới.',
    ]);
});

// ─── AJAX: Auto-detect GTM / Meta Pixel from homepage HTML ───────────────────

add_action('wp_ajax_adsdefender_detect_tracking', function () {
    check_ajax_referer('adsdefender_detect_tracking', 'nonce');
    if (!current_user_can('manage_options')) wp_die('Unauthorized');

    $home_url = home_url('/');
    $resp = wp_remote_get($home_url, [
        'timeout'    => 15,
        'user-agent' => 'Mozilla/5.0 (compatible; CanhClick-Scanner/1.0)',
        'sslverify'  => adsdefender_sslverify(),
    ]);

    if (is_wp_error($resp)) {
        wp_send_json_error('Không fetch được trang: ' . $resp->get_error_message());
    }

    $html = wp_remote_retrieve_body($resp);

    // ── Detect GTM ID ─────────────────────────────────────────────────────────
    $gtm_id = '';
    // Pattern 1: GTM snippet standard  id='+i  hoặc  ?id=GTM-XXXXX
    if (preg_match('/[\'"]GTM-([A-Z0-9]{4,12})[\'"&]/', $html, $m)) {
        $gtm_id = 'GTM-' . $m[1];
    }
    // Pattern 2: googletagmanager.com/gtm.js?id=GTM-XXXXX
    if (!$gtm_id && preg_match('/googletagmanager\.com\/gtm\.js\?id=(GTM-[A-Z0-9]{4,12})/i', $html, $m)) {
        $gtm_id = $m[1];
    }
    // Pattern 3: GTM-XXXXX bare
    if (!$gtm_id && preg_match('/\b(GTM-[A-Z0-9]{4,12})\b/', $html, $m)) {
        $gtm_id = $m[1];
    }

    // ── Detect Meta Pixel ID ──────────────────────────────────────────────────
    $pixel_id = '';
    // Pattern: fbq('init', '123456789')
    if (preg_match("/fbq\s*\(\s*['\"]init['\"]\s*,\s*['\"](\d{10,20})['\"]/", $html, $m)) {
        $pixel_id = $m[1];
    }
    // Pattern: facebook.com/tr?id=123456789
    if (!$pixel_id && preg_match('/facebook\.com\/tr\?id=(\d{10,20})/', $html, $m)) {
        $pixel_id = $m[1];
    }

    // ── TrackSG: use current site_id setting ──────────────────────────────────
    $opts = adsdefender_settings();
    $tracksg_id = (string)($opts['site_id'] ?? '');

    // Also try detect from HTML (Matomo snippet: setSiteId)
    if (!$tracksg_id && preg_match("/setSiteId['\"\s,]+['\"]?(\d+)/", $html, $m)) {
        $tracksg_id = $m[1];
    }

    $found = array_filter([
        'gtm'     => $gtm_id,
        'pixel'   => $pixel_id,
        'tracksg' => $tracksg_id,
    ]);

    $msgs = [];
    if ($gtm_id)     $msgs[] = "GTM: {$gtm_id}";
    if ($pixel_id)   $msgs[] = "Pixel: {$pixel_id}";
    if ($tracksg_id) $msgs[] = "TrackSG: {$tracksg_id}";

    if (empty($found)) {
        wp_send_json_success([
            'gtm_id'     => '',
            'pixel_id'   => '',
            'tracksg_id' => '',
            'message'    => '⚠️ Không tìm thấy GTM/Pixel trên trang chủ.',
        ]);
    }

    wp_send_json_success([
        'gtm_id'     => $gtm_id,
        'pixel_id'   => $pixel_id,
        'tracksg_id' => $tracksg_id,
        'message'    => '✅ Phát hiện: ' . implode(', ', $msgs),
    ]);
});
