<?php // Request admin đầu tiên với CanhClick
define('T_STEP', 'canhclick'); require '/test/lib.php';
t_boot(true);
t_log('notice', t_notices());
t_snapshot('canhclick');
// Kênh cập nhật: CanhClick không được tưởng 2.6.0 là bản mới
$info = adsdefender_fetch_update_info();
t_log('update_channel_version', $info['version'] ?? null);
$t = new stdClass(); $t->last_checked = time(); $t->checked = ['canhclick/canhclick.php' => '1.0.0'];
set_site_transient('update_plugins', $t);
$t = get_site_transient('update_plugins');
t_log('update_offer_for_canhclick', isset($t->response['canhclick/canhclick.php']) ? $t->response['canhclick/canhclick.php']->new_version : 'none');
// Đồng bộ Matomo
delete_option('adsdefender_last_error');
t_log('sync', adsdefender_sync_now());
t_log('last_error', get_option('adsdefender_last_error'));
// Trang chặn
$h = adsdefender_render_block_page('fraud', 403, '203.0.113.5');
t_log('block_page', ['CanhClick' => substr_count($h, 'CanhClick'), 'AdsDefender' => substr_count($h, 'AdsDefender'),
                     'custom_title' => strpos($h, 'Tiêu đề trang chặn tự đặt') !== false]);
$h = adsdefender_render_block_page('not_found', 404, '203.0.113.5');
t_log('block_page_404_has_brand', strpos($h, 'CanhClick') !== false);
