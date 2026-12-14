<?php
// Tiện ích cho bộ thử claim (dùng kèm /test/lib.php)
function t_http_count(): int { return count(@file('/test/out/http.log', FILE_IGNORE_NEW_LINES) ?: []); }
function t_http_since(int $from): array
{
    $lines = @file('/test/out/http.log', FILE_IGNORE_NEW_LINES) ?: [];
    return array_map(function ($l) { return json_decode($l, true); }, array_slice($lines, $from));
}
function t_flag(string $name, $value = ''): void
{
    if ($value === null) { @unlink("/test/out/$name"); return; }
    file_put_contents("/test/out/$name", (string) $value);
}
function t_opts(): array { return (array) get_option('adsdefender_settings', []); }
function t_claim_view(): array
{
    $s = adsdefender_claim_state();
    return ['last_ok' => $s['last_ok'], 'code' => $s['code'], 'http' => $s['http'], 'fails' => $s['fails'],
            'wait' => $s['next_at'] ? $s['next_at'] - time() : 0, 'detail' => $s['detail'], 'source' => adsdefender_token_source(),
            'pending_transient' => get_transient('adsdefender_token_challenge') !== false,
            'lock' => get_transient('adsdefender_token_claim_lock') !== false];
}
/** Option / log nào chứa token hay secret. */
function t_leaks(): array
{
    global $wpdb;
    $srv  = t_server();
    $vals = array_filter([$srv['token'], 'cc_5_' . str_repeat('a1', 20), 'cc_5_' . str_repeat('b2', 20), T_SECRET]);
    $hay  = [
        'claim_state' => json_encode(get_option('adsdefender_token_claim')),
        'last_error'  => (string) get_option('adsdefender_last_error', '') . (string) get_option('adsdefender_last_error_visitors', ''),
        'http_log'    => (string) @file_get_contents('/test/out/http.log'),
    ];
    $t = $wpdb->prefix . 'adsdefender_admin_log';
    if ($wpdb->get_var("SHOW TABLES LIKE '{$t}'") === $t) $hay['admin_log'] = implode("\n", (array) $wpdb->get_col("SELECT detail FROM `{$t}`"));
    $t = $wpdb->prefix . 'adsdefender_sec_log';
    if ($wpdb->get_var("SHOW TABLES LIKE '{$t}'") === $t) $hay['sec_log'] = json_encode($wpdb->get_results("SELECT * FROM `{$t}`"));
    $out = [];
    foreach ($hay as $k => $h) foreach ($vals as $v) if ($v !== '' && strpos($h, $v) !== false) $out[] = $k;
    return array_values(array_unique($out));
}
/** Chạy handler admin-post, chặn redirect / wp_die bằng exception. */
function t_admin_post(string $action, array $req): string
{
    $_GET = $_REQUEST = $req;
    add_filter('wp_redirect', function ($loc) { throw new RuntimeException('REDIRECT ' . $loc); }, 1);
    add_filter('wp_die_handler', function () { return function ($m) { throw new RuntimeException('DIE ' . (is_string($m) ? $m : '')); }; });
    try { do_action('admin_post_' . $action); return 'RETURNED'; }
    catch (RuntimeException $e) { return $e->getMessage(); }
}
