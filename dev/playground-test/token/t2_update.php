<?php // 1.0.0 tự cập nhật lên 1.1.0 qua cơ chế update của chính nó (như auto-update trong cron)
define('T_STEP', 'update'); require '/test/lib.php'; require '/test/token/tlib.php';
t_boot(false, true);
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
delete_transient(adsdefender_update_cache_key());
$t = get_site_transient('update_plugins');
if (!is_object($t)) $t = new stdClass();
$t->last_checked = time();
$t->checked = ['canhclick/canhclick.php' => '1.0.0'];
set_site_transient('update_plugins', $t);
$t = get_site_transient('update_plugins');
t_log('offer', $t->response['canhclick/canhclick.php']->new_version ?? null);
$skin = new Automatic_Upgrader_Skin();
$res  = (new Plugin_Upgrader($skin))->upgrade('canhclick/canhclick.php');
t_log('upgrade', is_wp_error($res) ? $res->get_error_message() : $res);
t_log('upgrade_msgs', array_values(array_filter(array_map('strip_tags', (array) $skin->get_upgrade_messages()))));
t_log('active_after_upgrade', get_option('active_plugins'));
