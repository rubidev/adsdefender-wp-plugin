<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
/**
 * Plugin Name:  CanhClick
 * Plugin URI:   https://saigon.pro/canhclick/
 * Description:  Chặn click ảo, chặn bot, lọc spam, bảo vệ website và ngân sách Google Ads.
 * Version:      1.3.2
 * Author:       saigon.pro
 * Author URI:   https://saigon.pro
 * Copyright:    (c) 2026 saigon.pro
 * Update URI:   https://github.com/rubidev/adsdefender-wp-plugin
 * Requires PHP: 7.4
 *
 * ════════════════════════════════════════════════════════════════════════════════
 *  TÍNH NĂNG CHÍNH
 * ════════════════════════════════════════════════════════════════════════════════
 *
 *  🛡  CHẶN CLICK FRAUD
 *      • Sync danh sách IP fraud từ Matomo mỗi 30 phút (WP-Cron)
 *      • Block ở 3 lớp: .htaccess (server-level), PHP (init hook), visitor cookie
 *      • Hỗ trợ IPv4, IPv6, CIDR (vd: 1.2.3.0/24, 2405::/32)
 *      • 3 hành động khi block: 403 Forbidden, Redirect, Trang trắng
 *      • Trang 403 tĩnh /adsdefender-blocked.html — không qua PHP, không redirect loop
 *      • Block thủ công: thêm IP/CIDR với ghi chú, không bị sync ghi đè
 *      • Visitor Blacklist: block theo Matomo visitor cookie dù đổi IP
 *      • Whitelist: IP/CIDR whitelist bảo vệ admin, văn phòng khỏi bị block nhầm
 *
 *  🌐  TƯƠNG THÍCH WEB SERVER
 *      • LiteSpeed Enterprise / Apache: ghi Deny vào .htaccess — block trước PHP
 *      • OpenLiteSpeed / Nginx: cookie bypass cache (adsdefender_nc=1)
 *      • Auto-detect SERVER_SOFTWARE hoặc chọn thủ công trong Settings
 *
 *  ☁️  CLOUDFLARE SUPPORT
 *      • Khi bật "Behind Cloudflare": lấy IP thật từ CF-Connecting-IP
 *      • Tự xác minh REMOTE_ADDR thuộc dải Cloudflare (bundle 23 CIDR ranges)
 *        trước khi tin header → chống spoofing header
 *
 *  🔗  CROSS-SITE BLOCK SHARING
 *      • Gán tag cho site (vd: "dien-lanh") — sites cùng tag chia sẻ block list
 *      • IP fraud site A → tự block trên tất cả sites cùng tag
 *
 *  🚀  MARKETING
 *      • Contact Bar: thanh liên hệ cố định (call/Zalo/Messenger) cấu hình trong admin
 *      • Popup & Lead: popup tùy chỉnh, thu thập lead vào DB
 *      • Leads Manager: xem, filter, export leads
 *      • UTM Attribution: ghi lại UTM source/medium/campaign mỗi session
 *
 *  📊  TRACKING TÍCH HỢP (1-click bật tắt)
 *      • Google Tag Manager (GTM)
 *      • Matomo / TrackSG
 *      • Meta Pixel (Facebook)
 *
 *  📝  CUSTOM SCRIPTS
 *      • Inject script vào: <head>, sau <body>, body bottom, trước </body>
 *      • Dùng cho chat widget, schema JSON-LD, phone tracking...
 *
 *  📲  THÔNG BÁO TELEGRAM
 *      • Alert khi có IP mới bị block (mỗi lần cron)
 *      • Alert khi có lead mới
 *
 *  🔄  TỰ ĐỘNG CẬP NHẬT
 *      • Hiển thị badge update trong WordPress admin khi có phiên bản mới
 *      • Cập nhật 1-click từ GitHub release — không cần vào WP.org
 *
 * ════════════════════════════════════════════════════════════════════════════════
 *  CÀI ĐẶT
 * ════════════════════════════════════════════════════════════════════════════════
 *
 *  1. Upload thư mục canhclick/ vào /wp-content/plugins/
 *  2. Kích hoạt plugin trong WordPress → Plugins
 *  3. Vào CanhClick → Hệ thống → Cài đặt:
 *       • Matomo URL: https://track.saigon.pro/
 *       • Secret Key: lấy tại Matomo → Personal Settings → Security → Auth token
 *       • Site ID: bấm "Tự động phát hiện" hoặc nhập tay
 *       • Web Server: chọn đúng loại server (hoặc để Auto)
 *       • Bật chặn IP: tick checkbox
 *  4. Bấm "Sync ngay" để lấy danh sách IP đầu tiên
 *
 * ════════════════════════════════════════════════════════════════════════════════
 *  CẤU TRÚC FILE
 * ════════════════════════════════════════════════════════════════════════════════
 *
 *  canhclick.php            — Plugin entry: version, kênh cập nhật
 *  adsdefender.php          — Bản chuyển tiếp 2.6.0 (chỉ có trong gói adsdefender-2.6.0.zip)
 *  includes/                  [lõi] luôn nạp · [BM] module Bảo mật · [MK] module Marketing
 *    bootstrap.php          — [lõi] Hằng số, bộ nạp module, activation hooks
 *    migrate.php            — [lõi] Chuyển thư mục adsdefender/ → canhclick/
 *    core.php               — [lõi] IP check, sync Matomo, .htaccess, REST API, site groups
 *    security-log.php       — [lõi] Nhật ký sự kiện bảo mật tập trung
 *    block-page.php         — [lõi] Trang chặn dùng chung + mã tham chiếu
 *    live-traffic.php       — [lõi] Ghi & xem truy cập thời gian thực (mặc định tắt)
 *    threat-intel.php       — [BM] Đồng bộ Spamhaus DROP / FireHOL / Tor, chặn theo nguồn
 *    scripts.php            — [lõi] GTM, TrackSG, Meta Pixel, custom scripts
 *    update.php             — [lõi] Tự cập nhật từ GitHub release
 *    firewall.php           — [BM] Request firewall: SQLi, XSS, path traversal, bad UA
 *    brute-force.php, rate-limit.php, honeypot.php, 404-detector.php, recaptcha.php,
 *    hide-login.php, comment-security.php, system-tweaks.php, wp-tweaks.php,
 *    file-monitor.php, malware-scanner.php, config-audit.php, admin-log.php — [BM]
 *    contact-bar.php, popup.php, utm.php — [MK]
 *  admin/
 *    menu.php               — Đăng ký menu + các trang có tab
 *    common.php             — Quyền Manager, lưu cài đặt theo mục, chuyển hướng URL cũ
 *    pages/dashboard.php    — 📊 Tổng quan
 *    pages/fraud.php        — 🎯 Chống click ảo (+ Live Traffic, tab Kết nối hiện ở Cài đặt)
 *    pages/security.php     — 🛡 Bảo mật
 *    pages/marketing.php    — 🚀 Marketing (Scripts & Tracking)
 *    pages/settings.php     — ⚙️ Cài đặt (Kết nối, IP khách, Trang chặn, Telegram, Phân quyền, Module, Cập nhật)
 *
 * ════════════════════════════════════════════════════════════════════════════════
 *  CHANGELOG: xem CHANGELOG.md trong repo (để ngoài file PHP cho scanner
 *  malware trên hosting không báo nhầm vì các từ khoá kỹ thuật bảo mật).
 * ════════════════════════════════════════════════════════════════════════════════
 */

if (!defined('ABSPATH')) exit;

// Bản cũ (thư mục adsdefender/) đang chạy và đã nạp trước: không nạp gì cả, vì hai bản
// trùng tên hàm sẽ làm sập site. Bản chuyển tiếp 2.6.0 sẽ tự chuyển giao sang đây.
if (defined('ADSDEFENDER_DIR')) {
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) return;
        echo '<div class="notice notice-warning"><p><strong>CanhClick</strong> đang chờ: bản cũ AdsDefender vẫn đang chạy. '
            . 'Cập nhật AdsDefender lên bản mới nhất, plugin sẽ tự chuyển sang CanhClick và giữ nguyên cài đặt.</p></div>';
    });
    return;
}

define('ADSDEFENDER_MAIN_FILE',  __FILE__);
define('ADSDEFENDER_VERSION',    '1.3.2');
define('ADSDEFENDER_IS_BRIDGE',  false);
define('ADSDEFENDER_UPDATE_URL', 'https://raw.githubusercontent.com/rubidev/adsdefender-wp-plugin/main/canhclick-update.json');

require __DIR__ . '/includes/bootstrap.php';
