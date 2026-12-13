<?php // Bản cũ tự cập nhật lên 2.6.0 qua cơ chế update của chính nó (như auto-update trong cron)
define('T_STEP', 'update'); require '/test/lib.php';
t_boot(false, true);
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
delete_transient('adsdefender_update_info');
$t = get_site_transient('update_plugins');
if (!is_object($t)) $t = new stdClass();
$t->last_checked = time();
$t->checked = ['adsdefender/adsdefender.php' => T_OLD];
set_site_transient('update_plugins', $t);           // filter của update.php bản cũ chèn bản mới
$t = get_site_transient('update_plugins');
t_log('offer', $t->response['adsdefender/adsdefender.php']->new_version ?? null);
$skin = new Automatic_Upgrader_Skin();
$res  = (new Plugin_Upgrader($skin))->upgrade('adsdefender/adsdefender.php');
t_log('upgrade', is_wp_error($res) ? $res->get_error_message() : $res);
t_log('upgrade_msgs', array_values(array_filter(array_map('strip_tags', (array) $skin->get_upgrade_messages()))));
t_log('files', ['adsdefender.php' => file_exists(WP_PLUGIN_DIR . '/adsdefender/adsdefender.php'),
                'canhclick.php in adsdefender/' => file_exists(WP_PLUGIN_DIR . '/adsdefender/canhclick.php'),
                'bootstrap' => file_exists(WP_PLUGIN_DIR . '/adsdefender/includes/bootstrap.php')]);
t_log('active_after_upgrade', get_option('active_plugins'));
