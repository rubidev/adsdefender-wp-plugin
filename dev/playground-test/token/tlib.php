<?php
// Tiện ích riêng cho bộ thử token (dùng kèm /test/lib.php)

/** Các request Matomo ghi từ dòng $from trở đi. */
function t_http_since(int $from): array
{
    $lines = @file('/test/out/http.log', FILE_IGNORE_NEW_LINES) ?: [];
    return array_map(function ($l) { return json_decode($l, true); }, array_slice($lines, $from));
}

function t_http_count(): int
{
    return count(@file('/test/out/http.log', FILE_IGNORE_NEW_LINES) ?: []);
}

/** Gọi một AJAX handler như admin-ajax.php; trả về JSON nó gửi ra. */
function t_ajax(string $action, array $post)
{
    $_POST = $post + ['action' => $action];
    $_REQUEST = $_POST;
    add_filter('wp_doing_ajax', '__return_true');
    add_filter('wp_die_ajax_handler', function () {
        return function () { throw new RuntimeException('t_ajax_die'); };
    });
    ob_start();
    try { do_action('wp_ajax_' . $action); } catch (RuntimeException $e) {}
    $out = ob_get_clean();
    return json_decode($out, true);
}

/** Lưu cài đặt như khi bấm Lưu ở tab Kết nối (đi qua sanitize theo mục). */
function t_save_connect(array $changes): void
{
    global $wp_settings_errors;
    $wp_settings_errors = [];
    if (!has_filter('sanitize_option_adsdefender_settings')) {   // như admin_init của plugin
        register_setting('adsdefender', 'adsdefender_settings', ['sanitize_callback' => 'adsdefender_sanitize_settings']);
    }
    $in = (array) get_option('adsdefender_settings', []);
    $in = array_merge($in, $changes, ['_section' => 'fraud_connect']);
    update_option('adsdefender_settings', $in);
    adsdefender_settings(true);
}

/** Toàn bộ text nhật ký quản trị + các option lỗi — để kiểm tra không lộ token / secret. */
function t_leak_scan(): array
{
    global $wpdb;
    $t = $wpdb->prefix . ADSDEFENDER_ADMIN_LOG_TABLE;
    $log = $wpdb->get_var("SHOW TABLES LIKE '{$t}'") === $t
        ? implode("\n", (array) $wpdb->get_col("SELECT detail FROM `{$t}`")) : '';
    $errs = (string) get_option('adsdefender_last_error', '') . "\n" . (string) get_option('adsdefender_last_error_visitors', '');
    $hay = $log . "\n" . $errs;
    return [
        'admin_log_rows_settings' => substr_count($log, 'CanhClick Settings'),
        'token_ok'  => strpos($hay, T_TOKEN_OK) !== false,
        'token_bad' => strpos($hay, T_TOKEN_BAD) !== false,
        'secret'    => strpos($hay, T_SECRET) !== false,
    ];
}
