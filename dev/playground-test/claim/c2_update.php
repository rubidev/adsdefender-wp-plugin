<?php // 1.1.0 tự cập nhật lên 1.2.0 qua cơ chế update (như auto-update trong cron)
define('T_STEP', 'update'); require '/test/lib.php'; require '/test/claim/clib.php';
t_boot(false, true);
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
delete_transient(adsdefender_update_cache_key());
$t = get_site_transient('update_plugins');
if (!is_object($t)) $t = new stdClass();
$t->last_checked = time();
$t->checked = ['canhclick/canhclick.php' => '1.1.0'];
set_site_transient('update_plugins', $t);
$t = get_site_transient('update_plugins');
t_log('offer', $t->response['canhclick/canhclick.php']->new_version ?? null);
$res = (new Plugin_Upgrader(new Automatic_Upgrader_Skin()))->upgrade('canhclick/canhclick.php');
t_log('upgrade', is_wp_error($res) ? $res->get_error_message() : $res);
t_log('active_after_upgrade', get_option('active_plugins'));
