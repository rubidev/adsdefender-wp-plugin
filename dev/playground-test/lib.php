<?php
// Dùng chung cho các bước. Mỗi bước = một request WordPress riêng.
function t_log($k, $v = null)
{
    file_put_contents('/test/out/results.jsonl',
        json_encode(['step' => T_STEP, 'k' => $k, 'v' => $v], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
}
set_error_handler(function ($no, $str, $file, $line) {
    if (preg_match('#/plugins/(adsdefender|canhclick)/#', $file)) {
        $kind = in_array($no, [E_DEPRECATED, E_USER_DEPRECATED], true) ? 'deprecated' : 'php_error';
        t_log($kind, "$str @ " . preg_replace('#.*/plugins/#', '', $file) . ":$line");
    }
    return false;
});
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        t_log('FATAL', $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    }
    t_log('end');
});

function t_boot($admin = false, $cron = false)
{
    if ($admin) define('WP_ADMIN', true);
    if ($cron)  define('DOING_CRON', true);
    require_once '/wordpress/wp-load.php';
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    wp_set_current_user(1);
    t_log('loaded', [
        'version' => defined('ADSDEFENDER_VERSION') ? ADSDEFENDER_VERSION : null,
        'bridge'  => defined('ADSDEFENDER_IS_BRIDGE') ? ADSDEFENDER_IS_BRIDGE : null,
        'slug'    => defined('ADSDEFENDER_PLUGIN_SLUG') ? ADSDEFENDER_PLUGIN_SLUG : null,
    ]);
}

function t_snapshot($label)
{
    global $wpdb;
    $tables = [];
    foreach ((array) $wpdb->get_col("SHOW TABLES LIKE '%adsdefender%'") as $t) {
        $tables[$t] = (int) $wpdb->get_var("SELECT COUNT(*) FROM `$t`");
    }
    ksort($tables);
    $crons = [];
    foreach ((array) _get_cron_array() as $ts => $hooks) foreach ($hooks as $h => $_) {
        if (strpos($h, 'adsdefender') !== false) $crons[] = $h;
    }
    sort($crons);
    wp_cache_delete('plugins', 'plugins');
    $plugins = [];
    foreach (get_plugins() as $f => $d) $plugins[$f] = $d['Name'] . ' ' . $d['Version'];
    $ht = (string) @file_get_contents(ABSPATH . '.htaccess');
    $s = get_option('adsdefender_settings', []);
    t_log("snapshot:$label", [
        'active'      => get_option('active_plugins'),
        'plugins'     => $plugins,
        'dirs'        => ['adsdefender' => is_dir(WP_PLUGIN_DIR . '/adsdefender'), 'canhclick' => is_dir(WP_PLUGIN_DIR . '/canhclick')],
        'settings'    => ['api_url' => $s['api_url'] ?? null, 'site_id' => $s['site_id'] ?? null, 'secret' => $s['secret'] ?? null,
                          'enabled' => $s['enabled'] ?? null, 'bp_title' => $s['bp_title'] ?? null],
        'manual_ips'  => get_option('adsdefender_manual_ips'),
        'modules'     => get_option('adsdefender_modules'),
        'telegram'    => get_option('adsdefender_telegram'),
        'blocked_ips' => get_option('adsdefender_blocked_ips'),
        'db_version'  => get_option('adsdefender_db_version'),
        'active_main' => get_option('adsdefender_active_main'),
        'cc_state'    => get_option('adsdefender_cc_migration'),
        'last_error'  => get_option('adsdefender_last_error'),
        'tables'      => $tables,
        'crons'       => $crons,
        'htaccess'    => ['begin_st' => substr_count($ht, '# BEGIN AdsDefender-SystemTweaks'),
                          'end_st'   => substr_count($ht, '# END AdsDefender-SystemTweaks')],
    ]);
}

function t_notices()
{
    $GLOBALS['pagenow'] = 'plugins.php';
    ob_start();
    do_action('admin_notices');
    return trim(preg_replace('/\s+/', ' ', strip_tags(ob_get_clean())));
}
