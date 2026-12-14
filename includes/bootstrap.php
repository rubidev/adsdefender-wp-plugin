<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
/**
 * Phần khởi động dùng chung cho hai file chính:
 *   canhclick.php    — plugin CanhClick (thư mục canhclick/, version 1.x)
 *   adsdefender.php  — bản chuyển tiếp 2.6.0 (thư mục adsdefender/), chỉ có trong gói
 *                      adsdefender-2.6.0.zip, tự chuyển site sang canhclick/
 * File chính khai báo trước khi nạp file này: ADSDEFENDER_MAIN_FILE, ADSDEFENDER_VERSION,
 * ADSDEFENDER_IS_BRIDGE, ADSDEFENDER_UPDATE_URL.
 */
if (!defined('ABSPATH')) exit;

define('ADSDEFENDER_DIR',            plugin_dir_path(ADSDEFENDER_MAIN_FILE));
define('ADSDEFENDER_PLUGIN_SLUG',    plugin_basename(ADSDEFENDER_MAIN_FILE));
define('ADSDEFENDER_PLUGIN_DIRNAME', dirname(ADSDEFENDER_PLUGIN_SLUG));   // canhclick | adsdefender

// Mốc schema DB, tách khỏi số version hiển thị: CanhClick bắt đầu lại từ 1.0.0 trong khi
// adsdefender_db_version trên site cũ đã là 2.5.x. So bằng ADSDEFENDER_VERSION thì mọi
// migration mới sẽ không bao giờ chạy. Thêm migration → tăng mốc này và thêm khối
// version_compare($from, '<mốc mới>', '<') trong adsdefender_run_migrations().
define('ADSDEFENDER_DB_SCHEMA',      '2.6.0');

define('ADSDEFENDER_OPTION_IPS',     'adsdefender_blocked_ips');
define('ADSDEFENDER_OPTION_UPDATED', 'adsdefender_last_sync');
define('ADSDEFENDER_OPTION_MANUAL',  'adsdefender_manual_ips');
define('ADSDEFENDER_OPTION_SCRIPTS', 'adsdefender_scripts');
define('ADSDEFENDER_OPTION_CONTACT', 'adsdefender_contact_bar');
define('ADSDEFENDER_OPTION_POPUP',   'adsdefender_popups');
define('ADSDEFENDER_UTM_TABLE',      'adsdefender_utm_log');
define('ADSDEFENDER_LEAD_TABLE',     'adsdefender_leads');
define('ADSDEFENDER_CRON_HOOK',      'adsdefender_sync_cron');
define('ADSDEFENDER_LOG_TABLE',      'adsdefender_block_log');
define('ADSDEFENDER_OPTION_VISITORS','adsdefender_blocked_visitors');
define('ADSDEFENDER_LOCKOUT_TABLE',  'adsdefender_lockouts');

define('ADSDEFENDER_OPTION_MODULES', 'adsdefender_modules');

// ─── Module ───────────────────────────────────────────────────────────────────
//
// Chống click fraud là lõi, luôn chạy. Bảo mật và Marketing là module bật/tắt
// được ở Cài đặt chung → Module. Module tắt thì file của nó KHÔNG được nạp:
// site nhẹ hơn và không có hook nào của module đó chạy.
//
// scripts.php luôn nạp dù nằm ở menu Marketing: nó chèn mã TrackSG (Matomo) —
// nguồn dữ liệu để phát hiện click fraud. Tắt Marketing không được làm mất nó.

function adsdefender_modules_registry(): array
{
    return [
        'security' => [
            'label' => '🛡 Bảo mật',
            'desc'  => 'Firewall, chống brute force, rate limit, CAPTCHA, ẩn trang đăng nhập, hardening .htaccess, security headers, quét mã độc, theo dõi thay đổi file, Admin Log.',
        ],
        'marketing' => [
            'label' => '🚀 Marketing',
            'desc'  => 'Contact Bar, Popup & thu thập Lead, UTM & Attribution, REST API /conversion và /lead.',
        ],
    ];
}

function adsdefender_module_enabled(string $module): bool
{
    $mods = get_option(ADSDEFENDER_OPTION_MODULES, []);
    // Chưa từng cấu hình → bật hết, để site đang chạy giữ nguyên hành vi khi cập nhật
    return !is_array($mods) || !array_key_exists($module, $mods) || !empty($mods[$module]);
}

// Thứ tự nạp giữ nguyên như trước khi có module (thứ tự đăng ký hook không đổi)
foreach ([
    ['core.php',             null],
    ['token-claim.php',      null],        // tự lấy Token CanhClick (xác minh tên miền)
    ['block-page.php',       null],        // trang chặn dùng chung cho mọi module
    ['live-traffic.php',     null],        // ghi truy cập — tự tắt khi lt_enabled = 0
    ['security-log.php',     null],        // dashboard đọc thống kê kể cả khi tắt Bảo mật
    ['geo.php',              null],        // vị trí IP (ip-api.com) cho các trang danh sách IP
    ['admin-log.php',        'security'],
    ['brute-force.php',      'security'],
    ['firewall.php',         'security'],
    ['hide-login.php',       'security'],
    ['login-geo.php',        'security'],      // chỉ cho đăng nhập từ VN (dùng hàm của threat-intel.php)
    ['rate-limit.php',       'security'],
    ['honeypot.php',         'security'],
    ['404-detector.php',     'security'],
    ['system-tweaks.php',    'security'],
    ['wp-tweaks.php',        'security'],
    ['recaptcha.php',        'security'],
    ['scripts.php',          null],
    ['file-monitor.php',     'security'],
    ['malware-scanner.php',  'security'],
    ['config-audit.php',     'security'],
    ['comment-security.php', 'security'],
    ['threat-intel.php',     'security'],
    ['update.php',           null],
    ['migrate.php',          null],        // chuyển từ thư mục adsdefender/ sang canhclick/
    ['utm.php',              'marketing'],
    ['contact-bar.php',      'marketing'],
    ['popup.php',            'marketing'],
] as [$adsdefender_file, $adsdefender_module]) {
    if ($adsdefender_module === null || adsdefender_module_enabled($adsdefender_module)) {
        // Scanner malware trên hosting (cPGuard, ImunifyAV…) có thể cách ly nhầm
        // một file → require_once sẽ fatal làm sập CẢ site. Bỏ qua file thiếu,
        // tính năng đó tạm tắt, và báo cho admin.
        if (is_readable(ADSDEFENDER_DIR . 'includes/' . $adsdefender_file)) {
            require_once ADSDEFENDER_DIR . 'includes/' . $adsdefender_file;
        } else {
            $GLOBALS['adsdefender_missing_files'][] = 'includes/' . $adsdefender_file;
        }
    }
}
unset($adsdefender_file, $adsdefender_module);

if (!empty($GLOBALS['adsdefender_missing_files'])) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) return;
        echo '<div class="notice notice-error"><p><strong>CanhClick:</strong> thiếu file '
            . esc_html(implode(', ', $GLOBALS['adsdefender_missing_files']))
            . ' — có thể bị scanner bảo mật của hosting cách ly nhầm. Tính năng liên quan đang tạm tắt. '
            . 'Hãy cập nhật / cài lại CanhClick bản mới nhất và báo "false positive" cho hosting.</p></div>';
    });
}

require_once ADSDEFENDER_DIR . 'admin/menu.php';

/**
 * Tạo mọi bảng DB của các module đang nạp. Các hàm đều dùng
 * CREATE TABLE IF NOT EXISTS nên gọi lại bao nhiêu lần cũng an toàn.
 */
function adsdefender_install_tables(): void
{
    foreach ([
        'adsdefender_create_log_table', 'adsdefender_create_lockouts_table', 'adsdefender_create_sec_log_table',
        'adsdefender_create_utm_table', 'adsdefender_create_lead_table',
        'adsdefender_create_bf_table', 'adsdefender_create_admin_log_table',
        'adsdefender_fm_create_table', 'adsdefender_scan_create_table', 'adsdefender_lt_create_table',
        'adsdefender_geo_create_table',
    ] as $fn) {
        if (function_exists($fn)) $fn();
    }
}

// Sau khi đổi module: request kế tiếp (lúc file module mới bật đã được nạp) tạo
// bảng còn thiếu, dựng lại .htaccess hardening và flush rewrite của Hide Login.
add_action('init', function () {
    if (!get_option('adsdefender_modules_pending')) return;
    delete_option('adsdefender_modules_pending');
    adsdefender_install_tables();
    if (function_exists('adsdefender_st_update_htaccess')) adsdefender_st_update_htaccess();
    flush_rewrite_rules(false);
}, 99);

// ─── Activation / Deactivation ────────────────────────────────────────────────

/**
 * Việc của bước kích hoạt. Mọi bước đều chạy lại an toàn (CREATE TABLE IF NOT EXISTS,
 * chỉ lên lịch cron khi chưa có, .htaccess gỡ khối cũ rồi ghi lại).
 */
function adsdefender_activate_tasks(bool $sync = true): void
{
    adsdefender_install_tables();
    if (!wp_next_scheduled(ADSDEFENDER_CRON_HOOK)) {
        wp_schedule_event(time(), 'adsdefender_30min', ADSDEFENDER_CRON_HOOK);
    }
    adsdefender_configure_litespeed_cache();
    // Hide Login và System Tweaks thuộc module Bảo mật — có thể đang tắt
    if (function_exists('adsdefender_hl_flush_rules'))     adsdefender_hl_flush_rules();
    if (function_exists('adsdefender_st_update_htaccess')) adsdefender_st_update_htaccess();
    update_option('adsdefender_active_main', ADSDEFENDER_PLUGIN_SLUG, true);
    // Chưa có Token CanhClick → hẹn lấy tự động ngay trong cron (không bắt request này chờ)
    if (function_exists('adsdefender_schedule_claim')) adsdefender_schedule_claim();
    if ($sync) adsdefender_sync_now();
}

register_activation_hook(ADSDEFENDER_MAIN_FILE, function () {
    adsdefender_activate_tasks(true);
});

register_deactivation_hook(ADSDEFENDER_MAIN_FILE, function () {
    wp_clear_scheduled_hook(ADSDEFENDER_CRON_HOOK);
    if (defined('ADSDEFENDER_CLAIM_EVENT')) wp_clear_scheduled_hook(ADSDEFENDER_CLAIM_EVENT);
    if (function_exists('adsdefender_st_remove_htaccess')) adsdefender_st_remove_htaccess();
});

// Plugin có thể được bật mà không qua hook kích hoạt: bản chuyển tiếp 2.6.0 đổi thẳng
// danh sách plugin từ adsdefender/ sang canhclick/ (để không chạy hook tắt plugin, vốn
// xoá cron và gỡ rule .htaccess). Lần đầu chạy ở đường dẫn mới thì làm lại việc kích hoạt.
// Chỉ chạy trong admin / cron để khách truy cập không phải chờ.
add_action('init', function () {
    if (!is_admin() && !wp_doing_cron()) return;
    if (get_option('adsdefender_active_main') === ADSDEFENDER_PLUGIN_SLUG) return;
    adsdefender_activate_tasks(false);
}, 99);
