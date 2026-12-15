<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
if (!defined('ABSPATH')) exit;

// ════════════════════════════════════════════════════════════════════════════
// Menu quản trị CanhClick (1.3.0: gom theo việc cần làm)
//
//   📊 Tổng quan        adsdefender            admin/pages/dashboard.php
//   📡 Live Traffic     adsdefender-live       admin/pages/fraud.php      (adsdefender_fraud_tab_live)
//   🎯 Chống click ảo   adsdefender-fraud      admin/pages/fraud.php
//   🛡 Bảo mật          adsdefender-security   admin/pages/security.php   (module security)
//   🚀 Marketing        adsdefender-marketing  admin/pages/marketing.php  (module marketing)
//   ⚙️ Cài đặt          adsdefender-settings   admin/pages/settings.php
//
// Nguyên tắc:
//  • Trang chức năng: xem kết quả trước, cấu hình của tính năng đặt cùng trang.
//  • ⚙️ Cài đặt: thứ cài một lần, dùng chung cho mọi tính năng (kết nối, IP khách,
//    trang chặn, Telegram, phân quyền, module, cập nhật).
//  • Mỗi tab là một form riêng (xem adsdefender_settings_sections()).
//  • Slug tab không đổi khi dời / gộp — link cũ, bookmark, Telegram vẫn mở đúng chỗ
//    (tab gộp hiển thị dạng tab con, xem adsdefender_render_tabbed_page()).
// ════════════════════════════════════════════════════════════════════════════

require_once ADSDEFENDER_DIR . 'admin/common.php';
require_once ADSDEFENDER_DIR . 'admin/pages/dashboard.php';
require_once ADSDEFENDER_DIR . 'admin/pages/fraud.php';
require_once ADSDEFENDER_DIR . 'admin/pages/settings.php';
if (adsdefender_module_enabled('security'))  require_once ADSDEFENDER_DIR . 'admin/pages/security.php';
if (adsdefender_module_enabled('marketing')) require_once ADSDEFENDER_DIR . 'admin/pages/marketing.php';

/** Đã nhập đủ thông tin kết nối máy chủ CanhClick chưa */
function adsdefender_is_connected(): bool
{
    $o = adsdefender_settings();
    return !empty($o['api_url']) && !empty($o['site_id']);
}

add_action('admin_menu', function () {
    $log_badge = adsdefender_menu_badge(adsdefender_unread_log_count());

    $remote    = adsdefender_fetch_update_info();
    $has_upd   = $remote && version_compare($remote['version'] ?? '0', ADSDEFENDER_VERSION, '>');
    $upd_badge = $has_upd ? adsdefender_menu_badge(1) : '';

    // Menu cha: chỉ báo cập nhật. Badge log block thuộc về "Chống click ảo".
    add_menu_page('CanhClick', 'CanhClick' . $upd_badge,
        'manage_options', 'adsdefender', 'adsdefender_page_dashboard', 'dashicons-shield', 80);

    add_submenu_page('adsdefender', 'Tổng quan',      '📊 Tổng quan',                    'manage_options', 'adsdefender',           'adsdefender_page_dashboard');
    add_submenu_page('adsdefender', 'Live Traffic',   '📡 Live Traffic',                 'manage_options', 'adsdefender-live',      'adsdefender_page_live');
    add_submenu_page('adsdefender', 'Chống click ảo', '🎯 Chống click ảo' . $log_badge,  'manage_options', 'adsdefender-fraud',     'adsdefender_page_fraud');
    if (adsdefender_module_enabled('security')) {
        add_submenu_page('adsdefender', 'Bảo mật',    '🛡 Bảo mật',                      'manage_options', 'adsdefender-security',  'adsdefender_page_security');
    }
    if (adsdefender_module_enabled('marketing')) {
        add_submenu_page('adsdefender', 'Marketing',  '🚀 Marketing',                    'manage_options', 'adsdefender-marketing', 'adsdefender_page_marketing');
    }
    add_submenu_page('adsdefender', 'Cài đặt',        '⚙️ Cài đặt' . $upd_badge,         'manage_options', 'adsdefender-settings',  'adsdefender_page_general');
});

// ─── 🎯 Chống click ảo ────────────────────────────────────────────────────────

function adsdefender_page_fraud(): void
{
    if (!adsdefender_is_connected()) {
        echo '<div class="notice notice-warning"><p>⚠️ Chưa kết nối máy chủ CanhClick — plugin chưa nhận được danh sách IP click ảo. '
            . '<a href="' . esc_url(adsdefender_admin_url('adsdefender-settings', 'connect')) . '">Mở Cài đặt → Kết nối CanhClick</a></p></div>';
    }
    adsdefender_render_tabbed_page('adsdefender-fraud', '🎯 CanhClick — Chống click ảo', [
        'log'       => ['🚫 Nhật ký chặn' . adsdefender_menu_badge(adsdefender_unread_log_count()), 'adsdefender_page_log'],
        'manual'    => ['✋ Chặn thủ công',     'adsdefender_page_manual'],
        'whitelist' => ['✅ Whitelist',         'adsdefender_page_whitelist'],
        'rules'     => ['⚙️ Quy tắc tự động',   'adsdefender_fraud_tab_rules'],
        'groups'    => ['🌐 Nhóm site',         'adsdefender_fraud_tab_groups'],
        'tools'     => ['🧪 Kiểm tra',          'adsdefender_fraud_tab_tools'],
    ], 'log');
}

// ─── 📡 Live Traffic ──────────────────────────────────────────────────────────

function adsdefender_page_live(): void
{
    echo '<div class="wrap"><h1>📡 CanhClick — Live Traffic</h1>';
    settings_errors();
    adsdefender_fraud_tab_live();
    echo '</div>';
}

// ─── 🛡 Bảo mật ───────────────────────────────────────────────────────────────

function adsdefender_page_security(): void
{
    adsdefender_render_tabbed_page('adsdefender-security', '🛡 CanhClick — Bảo mật', [
        'firewall'  => ['🛡️ Firewall',            'adsdefender_security_tab_firewall'],
        'login'     => ['🔐 Đăng nhập & Form',    'adsdefender_security_tab_login'],
        'hardening' => ['🔧 Máy chủ & WordPress', 'adsdefender_security_tab_hardening'],
        'scan'      => ['🦠 Quét & Giám sát', [
            'scanner'     => ['Quét mã độc',     'adsdefender_security_tab_scanner'],
            'filemonitor' => ['Thay đổi file',   'adsdefender_security_tab_filemonitor'],
        ]],
        'threat'    => ['🌐 Danh sách IP xấu',    'adsdefender_security_tab_threat'],
        'logs'      => ['📋 Nhật ký', [
            'events'   => ['Sự kiện bảo mật',    'adsdefender_page_seclog'],
            'adminlog' => ['Thao tác quản trị',  'adsdefender_security_tab_adminlog'],
        ]],
    ], 'firewall');
}

// ─── 🚀 Marketing ─────────────────────────────────────────────────────────────

function adsdefender_page_marketing(): void
{
    adsdefender_render_tabbed_page('adsdefender-marketing', '🚀 CanhClick — Marketing', [
        'contact' => ['📞 Thanh liên hệ',        'adsdefender_page_contact'],
        'popup'   => ['💬 Popup & Form',         'adsdefender_page_popup_form'],
        'leads'   => ['📥 Leads',                'adsdefender_page_leads'],
        'utm'     => ['📊 Nguồn khách (UTM)',    'adsdefender_page_utm'],
        'scripts' => ['📝 Script & Tracking',    'adsdefender_page_scripts'],
    ], 'contact');
}

// ─── ⚙️ Cài đặt ───────────────────────────────────────────────────────────────

function adsdefender_page_general(): void
{
    $remote  = adsdefender_fetch_update_info();
    $has_upd = $remote && version_compare($remote['version'] ?? '0', ADSDEFENDER_VERSION, '>');

    adsdefender_render_tabbed_page('adsdefender-settings', '⚙️ CanhClick — Cài đặt', [
        'connect'   => ['🔗 Kết nối CanhClick',  'adsdefender_fraud_tab_connect'],
        'network'   => ['🌐 IP khách & Máy chủ', 'adsdefender_settings_tab_network'],
        'blockpage' => ['🚫 Trang chặn',         'adsdefender_settings_tab_blockpage'],
        'notify'    => ['📲 Telegram',           'adsdefender_settings_tab_notify'],
        'access'    => ['🔑 Phân quyền',         'adsdefender_page_access'],
        'modules'   => ['🧩 Module',             'adsdefender_settings_tab_modules'],
        'update'    => ['⬆️ Cập nhật' . ($has_upd ? adsdefender_menu_badge(1) : ''), 'adsdefender_page_update'],
    ], 'connect');
}
