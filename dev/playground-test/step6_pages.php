<?php // Request admin thứ hai: thông báo hết, mở từng trang/tab admin
define('T_STEP', 'pages'); require '/test/lib.php';
t_boot(true);
t_log('notice', t_notices());
require_once ABSPATH . 'wp-admin/includes/admin.php';
$pages = [
  ['adsdefender', 'adsdefender_page_dashboard', ['']],
  ['adsdefender-live', 'adsdefender_page_live', ['']],
  ['adsdefender-fraud', 'adsdefender_page_fraud', ['log','manual','whitelist','rules','groups','tools']],
  ['adsdefender-security', 'adsdefender_page_security', ['firewall','login','hardening','scan','scanner','filemonitor','threat','logs','events','adminlog']],
  ['adsdefender-marketing', 'adsdefender_page_marketing', ['contact','popup','leads','utm','scripts']],
  ['adsdefender-settings', 'adsdefender_page_general', ['connect','network','blockpage','notify','access','modules','update']],
];
set_current_screen('dashboard');
foreach ($pages as [$slug, $fn, $tabs]) foreach ($tabs as $tab) {
    $id = $slug . ($tab ? "&tab=$tab" : '');
    $_GET = ['page' => $slug] + ($tab ? ['tab' => $tab] : []);
    $GLOBALS['plugin_page'] = $slug;
    t_log('open', $id);
    ob_start();
    try { $fn(); $err = ''; } catch (\Throwable $e) { $err = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(); }
    $html = ob_get_clean();
    preg_match_all('/.{0,40}AdsDefender.{0,40}/u', strip_tags($html), $m);
    t_log('page', ['id' => $id, 'bytes' => strlen($html), 'exception' => $err,
                   'AdsDefender' => array_values(array_unique($m[0])), 'has_CanhClick' => strpos($html, 'CanhClick') !== false]);
}
t_log('footer', apply_filters('admin_footer_text', ''));
