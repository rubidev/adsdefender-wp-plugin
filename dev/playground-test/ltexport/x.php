<?php // Xuất CSV Live Traffic (1.3.1): mỗi bước runPHP chạy 1 kịch bản ($GLOBALS['SC']),
// vì handler kết thúc bằng exit → ghi kết quả qua ob callback. Kết quả: /out/<SC>.csv | .txt
require '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
$SC = $GLOBALS['SC'];
global $wpdb;
$t = $wpdb->prefix . ADSDEFENDER_TRAFFIC_TABLE;
add_filter('wp_die_handler', fn() => function ($m) use ($SC) { file_put_contents("/out/$SC.txt", 'DIE ' . (is_string($m) ? $m : 'x')); exit; });

if ($SC === 'prep') {
    adsdefender_lt_create_table();
    $wpdb->query("TRUNCATE `$t`");
    $now = current_time('timestamp');
    $ins = function (array $r) use ($wpdb, $t) { $wpdb->insert($t, $r + ['method' => 'GET', 'status' => 200, 'kind' => 'human', 'source' => 'direct']); };
    // 4500 request trong 24h (để thử đọc theo lô 2000) — bot 10.0.0.x
    for ($i = 0; $i < 4500; $i++) $ins(['created_at' => date('Y-m-d H:i:s', $now - 60 - (4499 - $i) * 15), 'ip' => '10.0.0.' . ($i % 200), 'kind' => 'bot', 'url' => "https://x.test/p$i"]);
    // khách thật từ Google Ads, có ô bắt đầu bằng "=" và tiếng Việt
    $ins(['created_at' => date('Y-m-d H:i:s', $now - 30), 'ip' => '1.2.3.4', 'source' => 'google_ads', 'campaign' => '=HYPERLINK("http://evil")',
          'keyword' => 'sửa điện nước', 'track' => json_encode(['mt' => 'e', 'dev' => 'm', 'clk' => 'gclidABC']), 'url' => 'https://x.test/?gclid=gclidABC',
          'user_agent' => '-cmd', 'fraud' => 'repeat']);
    $ins(['created_at' => date('Y-m-d H:i:s', $now - 20), 'ip' => '1.2.3.4', 'via' => 1, 'source' => 'internal', 'track' => json_encode(['from' => 'google_ads']), 'url' => 'https://x.test/lien-he']);
    $ins(['created_at' => date('Y-m-d H:i:s', $now - 10), 'ip' => '1.2.3.4', 'via' => 2, 'conv' => 'call', 'conv_label' => '0909', 'conv_value' => 150000, 'url' => 'https://x.test/lien-he']);
    // ngoài 24h → không được xuất
    $ins(['created_at' => date('Y-m-d H:i:s', $now - 25 * 3600), 'ip' => '9.9.9.9', 'url' => 'https://x.test/old']);
    file_put_contents('/out/prep.txt', 'rows ' . $wpdb->get_var("SELECT COUNT(*) FROM `$t`"));
    exit;
}
if ($SC === 'page') {
    wp_set_current_user(1); set_current_screen('dashboard');
    $_GET = ['page' => 'adsdefender-live'];
    ob_start(); adsdefender_page_live(); $h = ob_get_clean();
    preg_match('#location\.href = ("[^"]*")#', $h, $m);
    file_put_contents('/out/page.txt', json_encode(['button' => strpos($h, 'id="lt-export"') !== false, 'url' => isset($m[1]) ? json_decode($m[1]) : '']));
    exit;
}
$args = ['all' => [], 'ip' => ['ip' => '1.2.3.4'], 'bots' => ['scope' => 'bots'], 'people' => ['scope' => 'people', 'source' => 'google_ads'],
         'noauth' => [], 'badnonce' => []][$SC];
wp_set_current_user($SC === 'noauth' ? 0 : 1);
$_GET = $_REQUEST = $args + ['action' => 'adsdefender_lt_export', 'hours' => 24,
         '_wpnonce' => $SC === 'badnonce' ? 'bad' : wp_create_nonce('adsdefender_lt_export')];
ob_start(function ($buf) use ($SC) { if ($buf !== '') file_put_contents("/out/$SC.csv", $buf, FILE_APPEND); return ''; }, 65536);
do_action('admin_post_adsdefender_lt_export');
