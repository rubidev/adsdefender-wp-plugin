<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
/**
 * Plugin Name:  CanhClick
 * Plugin URI:   https://saigon.pro/canhclick/
 * Description:  Bản chuyển tiếp: tự chuyển sang plugin CanhClick 1.0 (thư mục canhclick/), giữ nguyên cài đặt và dữ liệu.
 * Version:      2.6.0
 * Author:       saigon.pro
 * Author URI:   https://saigon.pro
 * Copyright:    (c) 2026 saigon.pro
 * Update URI:   https://github.com/rubidev/adsdefender-wp-plugin
 * Requires PHP: 7.4
 *
 * ════════════════════════════════════════════════════════════════════════════════
 *  BẢN CHUYỂN TIẾP 2.6.0 — chỉ có trong gói adsdefender-2.6.0.zip
 * ════════════════════════════════════════════════════════════════════════════════
 *
 *  Các site cài plugin cũ (thư mục adsdefender/) tự cập nhật lên bản này qua
 *  adsdefender-update.json như mọi lần. Bản này chạy đầy đủ chức năng (cùng mã
 *  nguồn với CanhClick) và thêm includes/migrate.php: tải CanhClick từ
 *  canhclick-update.json, cài vào thư mục canhclick/, rồi chuyển plugin đang bật
 *  sang canhclick/canhclick.php. CanhClick dùng tiếp bảng và cài đặt cũ, sau đó
 *  xoá thư mục adsdefender/. Lỗi ở bước nào thì site vẫn chạy bản này, thử lại sau.
 *
 *  Gói canhclick-x.y.z.zip KHÔNG chứa file này (WordPress sẽ thấy hai plugin).
 */

if (!defined('ABSPATH')) exit;

// CanhClick đã nạp trước (cả hai cùng bật): nhường, tránh trùng tên hàm
if (defined('ADSDEFENDER_DIR')) return;

define('ADSDEFENDER_MAIN_FILE',  __FILE__);
define('ADSDEFENDER_VERSION',    '2.6.0');
define('ADSDEFENDER_IS_BRIDGE',  true);
define('ADSDEFENDER_UPDATE_URL', 'https://raw.githubusercontent.com/rubidev/adsdefender-wp-plugin/main/adsdefender-update.json');

require __DIR__ . '/includes/bootstrap.php';
