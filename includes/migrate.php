<?php
/*
 * CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro
 */
/**
 * Chuyển plugin từ thư mục adsdefender/ (AdsDefender, bản chuyển tiếp 2.6.0) sang
 * thư mục canhclick/ (CanhClick 1.x). Hai plugin cùng mã nguồn, dùng chung bảng và
 * option adsdefender_*, nên không phải chép dữ liệu.
 *
 * Bản chuyển tiếp (ADSDEFENDER_IS_BRIDGE):
 *   1. Cron chạy một lần (lỗi thì thử lại giãn dần 30 phút → 12 giờ): đọc
 *      canhclick-update.json, tải ZIP từ https://github.com, giải nén, kiểm tra
 *      header CanhClick, đặt vào plugins/canhclick/. Có sẵn bản hợp lệ thì bỏ qua tải.
 *   2. Đổi thẳng option active_plugins: bỏ adsdefender/adsdefender.php, thêm
 *      canhclick/canhclick.php. KHÔNG gọi deactivate_plugins(): hook tắt plugin xoá
 *      cron đồng bộ và gỡ rule .htaccess. Request kế tiếp chỉ nạp CanhClick, và
 *      CanhClick tự làm lại việc kích hoạt (xem bootstrap.php).
 *   Lỗi ở bất kỳ bước nào: site vẫn chạy bản chuyển tiếp đầy đủ chức năng.
 *
 * CanhClick:
 *   3. Thấy trạng thái "swapped" → xoá thư mục adsdefender/ (chỉ khi không còn bật
 *      và đúng là plugin này) → "done", hiện thông báo một lần.
 *
 * Trạng thái: option adsdefender_cc_migration
 *   state  pending | swapped | done     old    slug của bản cũ (adsdefender/adsdefender.php)
 *   tries  số lần lỗi liên tiếp          error  lỗi gần nhất
 *   next   lần thử kế tiếp (timestamp)   at     lúc chuyển xong
 */
if (!defined('ABSPATH')) exit;

define('ADSDEFENDER_CC_SLUG',   'canhclick/canhclick.php');
define('ADSDEFENDER_CC_OPTION', 'adsdefender_cc_migration');
define('ADSDEFENDER_CC_CRON',   'adsdefender_cc_migrate');

function adsdefender_cc_state(): array
{
    $s = get_option(ADSDEFENDER_CC_OPTION, []);
    return (is_array($s) ? $s : []) + ['state' => 'pending', 'tries' => 0, 'error' => '', 'next' => 0, 'at' => 0];
}

function adsdefender_cc_save(array $s): void
{
    update_option(ADSDEFENDER_CC_OPTION, $s, false);
}

/** Thư mục chứa đúng plugin CanhClick 1.x, và không lẫn file chính của bản chuyển tiếp */
function adsdefender_cc_valid_dir(string $dir): bool
{
    $main = $dir . '/canhclick.php';
    if (!is_readable($main) || !is_readable($dir . '/includes/bootstrap.php')) return false;
    if (file_exists($dir . '/adsdefender.php')) return false;   // WordPress sẽ thấy 2 plugin
    $h = get_file_data($main, ['name' => 'Plugin Name', 'version' => 'Version']);
    return $h['name'] === 'CanhClick' && $h['version'] !== '' && version_compare($h['version'], '1.0.0', '>=');
}

function adsdefender_cc_rmdir(string $dir): bool
{
    if (!is_dir($dir)) return true;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    return @rmdir($dir);
}

if (ADSDEFENDER_IS_BRIDGE) {

    define('ADSDEFENDER_CC_UPDATE_URL', 'https://raw.githubusercontent.com/rubidev/adsdefender-wp-plugin/main/canhclick-update.json');

    // Đang chạy bản chuyển tiếp nghĩa là CanhClick chưa nhận việc: luôn hẹn lịch chuyển
    add_action('init', function () {
        if (wp_next_scheduled(ADSDEFENDER_CC_CRON)) return;
        $s = adsdefender_cc_state();
        wp_schedule_single_event(max(time() + 30, (int) $s['next']), ADSDEFENDER_CC_CRON);
    });
    add_action(ADSDEFENDER_CC_CRON, 'adsdefender_cc_migrate');

    /** Tải + cài CanhClick vào plugins/canhclick/. Trả '' nếu xong, ngược lại là lỗi. */
    function adsdefender_cc_install(): string
    {
        $target = WP_PLUGIN_DIR . '/canhclick';
        if (adsdefender_cc_valid_dir($target)) return '';      // cài tay hoặc lần trước đã đặt xong

        $resp = wp_remote_get(ADSDEFENDER_CC_UPDATE_URL, ['timeout' => 15, 'sslverify' => adsdefender_sslverify()]);
        if (is_wp_error($resp)) return 'Không đọc được canhclick-update.json: ' . $resp->get_error_message();
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        $url  = is_array($data) ? (string) ($data['download_url'] ?? '') : '';
        if ((int) wp_remote_retrieve_response_code($resp) !== 200 || $url === '') {
            return 'CanhClick chưa có bản phát hành (canhclick-update.json)';
        }
        if (stripos($url, 'https://') !== 0 || strtolower((string) wp_parse_url($url, PHP_URL_HOST)) !== 'github.com') {
            return 'download_url của CanhClick không phải https://github.com';
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        $tmp = download_url($url, 120);
        if (is_wp_error($tmp)) return 'Tải CanhClick lỗi: ' . $tmp->get_error_message();

        if (!WP_Filesystem()) {
            @unlink($tmp);
            return 'Hosting không cho ghi file trực tiếp (cần FTP): hãy cài CanhClick bằng tay';
        }
        global $wp_filesystem;
        $work = trailingslashit(WP_CONTENT_DIR) . 'upgrade/canhclick-' . wp_generate_password(8, false, false);
        $res  = unzip_file($tmp, $work);
        @unlink($tmp);
        if (is_wp_error($res)) {
            $wp_filesystem->delete($work, true);
            return 'Giải nén CanhClick lỗi: ' . $res->get_error_message();
        }
        $src = $work . '/canhclick';
        if (!adsdefender_cc_valid_dir($src)) {
            $wp_filesystem->delete($work, true);
            return 'Gói CanhClick không đúng cấu trúc canhclick/canhclick.php';
        }

        if ($wp_filesystem->exists($target)) $wp_filesystem->delete($target, true);   // bản dở dang / hỏng
        $ok = $wp_filesystem->move($src, $target);
        if (!$ok) {
            $wp_filesystem->mkdir($target);
            $ok = !is_wp_error(copy_dir($src, $target));
        }
        $wp_filesystem->delete($work, true);
        if (!$ok || !adsdefender_cc_valid_dir($target)) return 'Không ghi được thư mục plugins/canhclick';
        return '';
    }

    /** Chuyển plugin đang bật sang CanhClick mà không chạy hook tắt / bật plugin */
    function adsdefender_cc_swap(): string
    {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $old = ADSDEFENDER_PLUGIN_SLUG;
        $new = ADSDEFENDER_CC_SLUG;

        if (is_multisite()) {
            $net = (array) get_site_option('active_sitewide_plugins', []);
            $net[$new] = $net[$old] ?? time();
            unset($net[$old]);
            update_site_option('active_sitewide_plugins', $net);
        } else {
            $list = array_values(array_diff((array) get_option('active_plugins', []), [$old]));
            if (!in_array($new, $list, true)) $list[] = $new;
            sort($list);
            update_option('active_plugins', $list);
        }

        // Giữ lựa chọn tự cập nhật của WordPress cho plugin mới
        $auto = (array) get_site_option('auto_update_plugins', []);
        if (in_array($old, $auto, true) && !in_array($new, $auto, true)) {
            $auto[] = $new;
            update_site_option('auto_update_plugins', $auto);
        }
        wp_clean_plugins_cache();
        return '';
    }

    function adsdefender_cc_migrate(): bool
    {
        if (get_transient('adsdefender_cc_lock')) return false;
        set_transient('adsdefender_cc_lock', 1, 10 * MINUTE_IN_SECONDS);

        try {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            // Kiểm tra trước khi tải để không để lại thư mục canhclick/ thừa.
            // Plugin mạng nạp trước plugin từng site: bật lẫn hai kiểu là trùng tên hàm.
            if (is_multisite() && !is_plugin_active_for_network(ADSDEFENDER_PLUGIN_SLUG)) {
                $err = 'Multisite bật plugin theo từng site: hãy chuyển sang CanhClick bằng tay';
            } else {
                $err = adsdefender_cc_install();
            }
            if ($err === '') $err = adsdefender_cc_swap();
        } catch (\Throwable $e) {
            $err = 'Lỗi: ' . $e->getMessage();
        }
        delete_transient('adsdefender_cc_lock');

        if ($err === '') {
            adsdefender_cc_save([
                'state' => 'swapped', 'tries' => 0, 'error' => '', 'next' => 0,
                'at' => time(), 'old' => ADSDEFENDER_PLUGIN_SLUG, 'from' => ADSDEFENDER_VERSION,
            ]);
            return true;
        }

        $s = adsdefender_cc_state();
        $s['state'] = 'pending';
        $s['tries'] = (int) $s['tries'] + 1;
        $s['error'] = $err;
        $s['next']  = time() + min(12 * HOUR_IN_SECONDS, 15 * MINUTE_IN_SECONDS * (2 ** min($s['tries'], 6)));
        adsdefender_cc_save($s);
        wp_clear_scheduled_hook(ADSDEFENDER_CC_CRON);   // init hẹn lại đúng giờ 'next'
        return false;
    }

    add_action('admin_post_adsdefender_cc_migrate_now', function () {
        if (!current_user_can('activate_plugins')) wp_die('Không có quyền.');
        check_admin_referer('adsdefender_cc_migrate_now');
        adsdefender_cc_migrate();
        wp_safe_redirect(admin_url('plugins.php'));
        exit;
    });

    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) return;
        $page = (string) ($GLOBALS['plugin_page'] ?? '');
        if (($GLOBALS['pagenow'] ?? '') !== 'plugins.php' &&!str_starts_with($page, 'adsdefender')) return;

        $s   = adsdefender_cc_state();
        $btn = '<a class="button button-small" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=adsdefender_cc_migrate_now'), 'adsdefender_cc_migrate_now')) . '">';
        if ($s['error'] === '') {
            echo '<div class="notice notice-info"><p><strong>CanhClick</strong> sẽ tự chuyển sang bản 1.0 (thư mục mới <code>canhclick/</code>) trong vài phút. '
                . 'Cài đặt và dữ liệu giữ nguyên. ' . $btn . 'Chuyển ngay</a></p></div>';
        } else {
            echo '<div class="notice notice-warning"><p><strong>CanhClick</strong> chưa chuyển được sang bản 1.0: ' . esc_html($s['error'])
                . '. Plugin vẫn bảo vệ site bình thường, sẽ thử lại lúc ' . esc_html(wp_date('H:i d/m', (int) $s['next'])) . '. '
                . $btn . 'Thử ngay</a></p></div>';
        }
    });

} else {

    // CanhClick đã nhận việc: dọn thư mục bản cũ. Chỉ trong admin / cron.
    add_action('init', function () {
        if (!is_admin() && !wp_doing_cron()) return;
        $s = adsdefender_cc_state();
        if ($s['state'] !== 'swapped') return;

        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $old = (string) ($s['old'] ?? 'adsdefender/adsdefender.php');
        if (is_plugin_active($old) || is_plugin_active_for_network($old)) return;

        wp_clear_scheduled_hook(ADSDEFENDER_CC_CRON);   // không để lại cron mồ côi
        $s['error'] = '';
        $rel = dirname($old);
        $dir = WP_PLUGIN_DIR . '/' . $rel;
        if ($rel !== '.' && $rel !== '' && is_dir($dir) && realpath($dir) !== realpath(ADSDEFENDER_DIR)) {
            $h = get_file_data(WP_PLUGIN_DIR . '/' . $old, ['name' => 'Plugin Name']);
            if (in_array($h['name'], ['AdsDefender', 'CanhClick'], true) && !adsdefender_cc_rmdir($dir)) {
                $s['error'] = 'Không xoá được thư mục plugins/' . $rel . '/ của bản cũ, hãy xoá bằng tay';
            }
        }
        $s['state']   = 'done';
        $s['done_at'] = time();
        $s['notice']  = 1;
        adsdefender_cc_save($s);
        wp_clean_plugins_cache();
    }, 20);

    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) return;
        $s = adsdefender_cc_state();
        if ($s['state'] !== 'done' || empty($s['notice'])) return;
        echo '<div class="notice notice-success is-dismissible"><p>✅ Đã chuyển sang <strong>CanhClick ' . esc_html(ADSDEFENDER_VERSION) . '</strong>. '
            . 'Cài đặt, dữ liệu và lịch đồng bộ giữ nguyên.'
            . ($s['error'] !== '' ? ' ⚠️ ' . esc_html($s['error']) . '.' : '') . '</p></div>';
        unset($s['notice']);
        adsdefender_cc_save($s);
    });
}
