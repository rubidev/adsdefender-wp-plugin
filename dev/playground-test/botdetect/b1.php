<?php // 1.3.2: phân loại khách / bot — mẫu lấy từ log thật (dienlanhcholon.com, 15/12/2026).
// Kết quả: /out/bot.json [[tên, đạt?, chi tiết], …]
require '/wordpress/wp-load.php';
global $wpdb;
$R = [];
function ok(string $n, bool $c, $d = '') { $GLOBALS['R'][] = [$n, $c, is_string($d) ? $d : json_encode($d, JSON_UNESCAPED_UNICODE)]; }
$o = get_option('adsdefender_settings', []);
update_option('adsdefender_settings', array_merge(is_array($o) ? $o : [], ['lt_enabled' => 1, 'lt_skip_admins' => 0, 'detect_404' => 1, 'geo_enabled' => 1]));
adsdefender_settings(true);
wp_set_current_user(0);
$t = $wpdb->prefix . ADSDEFENDER_TRAFFIC_TABLE;
$g = $wpdb->prefix . ADSDEFENDER_GEO_TABLE;
adsdefender_lt_create_table(); adsdefender_geo_create_table();
$wpdb->query("TRUNCATE `$t`"); $wpdb->query("TRUNCATE `$g`");

$CH = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Mobile Safari/537.36';
$C131 = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
function hit(string $ip, string $ua, string $path, int $st = 200, string $ref = '', string $purpose = ''): array {
    global $wpdb, $t;
    $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_USER_AGENT'] = $ua; $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $path; unset($_SERVER['HTTP_SEC_PURPOSE'], $_SERVER['HTTP_PURPOSE']);
    if ($purpose !== '') $_SERVER['HTTP_SEC_PURPOSE'] = $purpose;
    adsdefender_lt_log_hit(home_url($path), $ref, 'GET', $st);
    return (array) $wpdb->get_row("SELECT * FROM `$t` ORDER BY id DESC LIMIT 1", ARRAY_A);
}
function kinds(string $ip): array { global $wpdb, $t; return $wpdb->get_col($wpdb->prepare("SELECT CONCAT(kind,'/',note) FROM `$t` WHERE ip=%s ORDER BY id", $ip)); }
function cnt(string $where): int { global $wpdb, $t; return (int) $wpdb->get_var("SELECT COUNT(*) FROM `$t` WHERE $where"); }
function view(string $ip, string $ua, string $page, string $ref) {
    $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_USER_AGENT'] = $ua; $_SERVER['REQUEST_URI'] = '/wp-admin/admin-ajax.php';
    unset($_SERVER['HTTP_SEC_PURPOSE']);
    $_POST = ['action' => 'adsdefender_lt_view', 'page' => $page, 'ref' => $ref];
    add_filter('wp_doing_ajax', '__return_true');
    add_filter('wp_die_ajax_handler', fn() => function () { throw new Exception('done'); });
    ob_start(); try { adsdefender_lt_view_ajax(); } catch (Exception $e) {} ob_end_clean();
    remove_all_filters('wp_doing_ajax'); remove_all_filters('wp_die_ajax_handler');
}

// 1. Tải trước qua proxy Google → loại riêng, không là khách, không tính Google tự nhiên
$r = hit('162.120.184.46', $CH, '/sua-tu-lanh/', 200, 'https://www.google.com/', 'prefetch;anonymous-client-ip');
ok('tải trước qua proxy → kind prefetch', $r['kind'] === 'prefetch' && $r['note'] === 'prefetch-proxy', $r['kind'] . '/' . $r['note']);
$r = hit('14.186.190.73', $CH, '/sua-may-giat/', 200, home_url('/ve-sinh/'), 'prefetch');
ok('tải trước trong site → kind prefetch', $r['kind'] === 'prefetch' && $r['note'] === 'prefetch', $r['kind'] . '/' . $r['note']);
$ppl = adsdefender_lt_query(['scope' => 'people']);
ok('tab Khách truy cập không có lượt tải trước', !array_filter($ppl, fn($x) => $x['kind'] === 'prefetch'), count($ppl));
$s = adsdefender_lt_stats();
ok('thống kê: Google tự nhiên = 0, lượt = 0 khi chỉ có tải trước', $s['g_org'] === 0 && $s['hits'] === 0, $s);

// 2. Khách mở trang đã tải trước → lượt xem với IP thật
$page = home_url('/sua-tu-lanh/');
view('171.250.163.180', $CH, $page . '#lien-he', 'https://www.google.com/');
$r = (array) $wpdb->get_row("SELECT * FROM `$t` WHERE ip='171.250.163.180'", ARRAY_A);
ok('mở trang tải trước → ghi lượt người thật, nguồn Google, IP thật', ($r['kind'] ?? '') === 'human' && $r['note'] === 'opened' && $r['source'] === 'google_organic' && $r['url'] === $page, $r ? $r['kind'] . '/' . $r['note'] . '/' . $r['source'] . '/' . $r['url'] : 'none');
view('171.250.163.180', $CH, $page, 'https://www.google.com/');
ok('báo lặp → không ghi thêm', cnt("ip='171.250.163.180'") === 1, cnt("ip='171.250.163.180'"));
view('171.250.163.181', $CH, home_url('/chua-tai-truoc/'), 'https://www.google.com/');
view('171.250.163.182', $CH, 'https://evil.example/sua-tu-lanh/', '');
ok('URL chưa được tải trước / site khác → không ghi', cnt("ip IN ('171.250.163.181','171.250.163.182')") === 0);
$s = adsdefender_lt_stats();
ok('thống kê: Google tự nhiên = 1 (lượt mở thật)', $s['g_org'] === 1, $s['g_org']);

// 3. Crawler 35.208.86.109: 12 trang / phút cùng UA → bot "fast", kể cả các lượt trước
for ($i = 0; $i < 12; $i++) hit('35.208.86.109', $C131, "/bai-$i/");
$k = kinds('35.208.86.109');
ok('crawler 12 trang/phút → cả 12 lượt là bot/fast', count(array_filter($k, fn($x) => $x === 'bot/fast')) === 12, $k);

// 4. Nhiều người chung IP nhà mạng: 9 trang/phút + 4 trình duyệt → vẫn người thật
for ($i = 0; $i < 9; $i++) hit('171.255.143.206', $CH, "/trang-$i/");
foreach (['Chrome/150.0.0.0 Safari/537.36', 'Chrome/151.0.0.0 Safari/537.36', 'Chrome/152.0.0.0 Safari/537.36'] as $v)
    hit('171.255.143.206', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) ' . $v, '/khac/');
$k = kinds('171.255.143.206');
ok('IP nhà mạng 9 trang/phút + 4 trình duyệt → vẫn người thật', count(array_filter($k, fn($x) => $x === 'human/')) === 12, $k);

// 5. Đổi UA mỗi request (130.49.215.84) → bot multi-ua, kể cả lượt trước
$uas = ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_6_1) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/118.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/117.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15'];
foreach ($uas as $i => $u) hit('130.49.215.84', $u, "/p$i/");
$k = kinds('130.49.215.84');
ok('6 trình duyệt / IP → cả 6 lượt bot/multi-ua', count(array_filter($k, fn($x) => $x === 'bot/multi-ua')) === 6, $k);

// 6. Dò file (81.19.208.86)
hit('81.19.208.86', $C131, '/');
$r = hit('81.19.208.86', $C131, '/Respon.php', 404);
ok('404 /Respon.php → bot/probe', $r['kind'] . '/' . $r['note'] === 'bot/probe', $r['kind'] . '/' . $r['note']);
$r = hit('81.19.208.86', $C131, '/gioi-thieu/');
$k = kinds('81.19.208.86');
ok('lượt trước & sau của IP dò file → bot/probe-ip', $k === ['bot/probe-ip', 'bot/probe', 'bot/probe-ip'], $k);
foreach (['/.env', '/wp-config.php.bak', '/.git/config', '/wp-admin/css/colors/sunrise/%20', '/wordpress/wp-admin/install.php', '/xl9.php/'] as $p)
    ok("dò file: $p", adsdefender_is_probe_path($p));
foreach (['/', '/sua-tu-lanh/', '/wp-login.php', '/index.php', '/xmlrpc.php', '/lien-he/', '/blog/page/2/'] as $p)
    ok("không phải dò file: $p", !adsdefender_is_probe_path($p));
$r = hit('42.113.248.241', $CH, '/trang-cu-da-xoa/', 404);
ok('404 trang thường của khách → vẫn người thật', $r['kind'] === 'human', $r['kind'] . '/' . $r['note']);

// 7. RSS
$r = hit('102.129.223.92', $C131, '/feed/');
$r2 = hit('102.129.223.93', $C131, '/feed/atom/');
ok('/feed/, /feed/atom/ → bot/feed', $r['note'] === 'feed' && $r2['note'] === 'feed' && $r['kind'] === 'bot', [$r['note'], $r2['note']]);

// 7b. Đọc feed rồi lướt trang (102.129.223.92) → feed-ip, kể cả lượt trước cùng trình duyệt
$SF = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Safari/605.1.15';
hit('102.129.223.94', $SF, '/'); hit('102.129.223.94', $SF, '/feed/'); hit('102.129.223.94', $SF, '/thay-ron-tu-lanh/');
ok('đọc feed rồi lướt trang → cả 3 lượt là bot', kinds('102.129.223.94') === ['bot/feed-ip', 'bot/feed', 'bot/feed-ip'], kinds('102.129.223.94'));

// 7c. Dò thư mục chậm (125.131.2.28): 5 lỗi 404 / 10 phút → scan-404; khách thật 4 lỗi 404 → vẫn người thật
$C96 = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/96.0.4664.45 Safari/537.36';
hit('125.131.2.28', $C96, '/');
foreach (['/wordpress', '/wp', '/old', '/oldsite', '/new'] as $p) hit('125.131.2.28', $C96, $p, 404);
$k = kinds('125.131.2.28');
ok('dò thư mục 5 lỗi 404 → cả 6 lượt bot/scan-404', count(array_filter($k, fn($x) => $x === 'bot/scan-404')) === 6, $k);
foreach (['/x-1/', '/x-2/', '/x-3/', '/x-4/'] as $p) hit('42.114.201.174', $CH, $p, 404);
ok('khách 4 lỗi 404 → vẫn người thật', count(array_filter(kinds('42.114.201.174'), fn($x) => $x === 'human/')) === 4, kinds('42.114.201.174'));

// 8. Trình duyệt quá cũ
$cases = ['Mozilla/5.0 (Windows NT 10.0; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/48.0.2564.116 Safari/537.36' => 'bot/old-ua',
          'Mozilla/5.0 (Windows NT 10.0; WOW64; rv:48.0) Gecko/20100101 Firefox/48.0' => 'bot/old-ua',
          'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/536.5 (KHTML, like Gecko) Chrome/19.0.1084.9 Safari/536.5' => 'bot/old-ua',
          'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36' => 'human/',
          'Mozilla/5.0 (Linux; Android 6.0; SM-J700H) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/106.0.5249.126 Mobile Safari/537.36' => 'human/',
          'Mozilla/5.0 (iPhone; CPU iPhone OS 12_5_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/12.1.2 Mobile/15E148 Safari/604.1' => 'human/',
          'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:128.0) Gecko/20100101 Firefox/128.0' => 'human/'];
$n = 0;
foreach ($cases as $ua => $want) { $r = hit('113.185.72.' . (++$n), $ua, '/'); ok('UA ' . substr($ua, 13, 60) . ' → ' . $want, $r['kind'] . '/' . $r['note'] === $want, $r['kind'] . '/' . $r['note']); }

// 9. Datacenter (theo cache vị trí IP)
$wpdb->insert($g, ['ip' => '35.223.110.56', 'data' => json_encode(['cc' => 'US', 'as' => 'AS396982 Google LLC', 'hosting' => 1]), 'fetched_at' => current_time('mysql')]);
$wpdb->insert($g, ['ip' => '104.28.237.111', 'data' => json_encode(['cc' => 'VN', 'as' => 'AS13335 Cloudflare', 'hosting' => 1]), 'fetched_at' => current_time('mysql')]);
$wpdb->insert($g, ['ip' => '14.161.22.33', 'data' => json_encode(['cc' => 'VN', 'as' => 'AS45899 VNPT']), 'fetched_at' => current_time('mysql')]);
$r = hit('35.223.110.56', $C131, '/');
ok('IP Google Cloud → bot/dc:AS396982', $r['kind'] . '/' . $r['note'] === 'bot/dc:AS396982', $r['kind'] . '/' . $r['note']);
$r = hit('104.28.237.111', $CH, '/');
ok('Cloudflare WARP (VPN người thật) → vẫn người thật', $r['kind'] === 'human', $r['kind'] . '/' . $r['note']);
$r = hit('14.161.22.33', $CH, '/');
ok('IP VNPT → người thật', $r['kind'] === 'human', $r['kind'] . '/' . $r['note']);
hit('20.204.152.247', $C131, '/a/'); hit('20.204.152.247', $C131, '/b/');
$pend = adsdefender_lt_dc_pending_ips(50);
ok('cron: IP mới chưa tra vị trí được đưa vào hàng chờ, IP đã tra thì không', in_array('20.204.152.247', $pend, true) && !in_array('14.161.22.33', $pend, true), $pend);
adsdefender_lt_geo_relabel('20.204.152.247', ['as' => 'AS8075 Microsoft', 'hosting' => 1]);
ok('tra xong IP Azure → các lượt trước thành bot/dc:AS8075', kinds('20.204.152.247') === ['bot/dc:AS8075', 'bot/dc:AS8075'], kinds('20.204.152.247'));
adsdefender_lt_geo_relabel('14.161.22.34', ['as' => 'AS45899 VNPT']);

// 9b. 1.3.3 — AS43515 (Google Cloud us-central1, IP2Location không có cờ hosting), tên nhà mạng
$wpdb->insert($g, ['ip' => '35.209.216.167', 'data' => json_encode(['cc' => 'US', 'city' => 'Council Bluffs', 'as' => 'AS43515 Google Ireland Limited']), 'fetched_at' => current_time('mysql')]);
$wpdb->insert($g, ['ip' => '45.32.10.20', 'data' => json_encode(['cc' => 'SG', 'as' => 'AS99999 Example Cloud Hosting Ltd']), 'fetched_at' => current_time('mysql')]);
$wpdb->insert($g, ['ip' => '27.72.1.2', 'data' => json_encode(['cc' => 'VN', 'as' => 'AS7552 Viettel Group']), 'fetched_at' => current_time('mysql')]);
$wpdb->insert($g, ['ip' => '136.52.1.2', 'data' => json_encode(['cc' => 'US', 'as' => 'AS16591 Google Fiber Inc.']), 'fetched_at' => current_time('mysql')]);
$r = hit('35.209.216.167', $C131, '/cach-xu-ly-loi-a6/');
ok('crawler 35.209.216.167 (AS43515, cache không có cờ hosting) → bot/dc:AS43515', $r['kind'] . '/' . $r['note'] === 'bot/dc:AS43515', $r['kind'] . '/' . $r['note']);
$r = hit('45.32.10.20', $C131, '/');
ok('tên nhà mạng "…Hosting…" → bot/dc', $r['kind'] . '/' . $r['note'] === 'bot/dc:AS99999', $r['kind'] . '/' . $r['note']);
$r = hit('27.72.1.2', $CH, '/'); $r2 = hit('136.52.1.2', $CH, '/');
ok('Viettel, Google Fiber (mạng nhà dân) → người thật', $r['kind'] === 'human' && $r2['kind'] === 'human', [$r['note'], $r2['note']]);
$gd = adsdefender_geo_get(['35.209.216.167']);
ok('cờ datacenter hiển thị cho IP trong cache cũ', !empty($gd['35.209.216.167']['hosting']), $gd);
// cron xét lại: dòng người thật cũ của IP datacenter (ghi trước khi có danh sách mới)
$wpdb->insert($t, ['created_at' => current_time('mysql'), 'ip' => '35.209.216.167', 'kind' => 'human', 'note' => '', 'url' => home_url('/cu/'), 'user_agent' => $C131]);
do_action(ADSDEFENDER_CRON_HOOK);
ok('cron gắn lại dòng cũ của IP datacenter trong cache', cnt("ip='35.209.216.167' AND kind='human'") === 0, kinds('35.209.216.167'));

// 9c. 1.3.3 — nhớ bot 24 giờ: crawler quay lại sau 14 phút với 3 trang → vẫn bot; trình duyệt khác cùng IP → người thật
$wpdb->insert($t, ['created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 14 * 60), 'ip' => '34.1.2.3', 'kind' => 'bot', 'note' => 'fast', 'url' => home_url('/x/'), 'user_agent' => $C131]);
$wpdb->insert($t, ['created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 3 * 3600), 'ip' => '34.1.2.4', 'kind' => 'bot', 'note' => 'probe', 'url' => home_url('/a.php'), 'user_agent' => $C131]);
$wpdb->insert($t, ['created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 25 * 3600), 'ip' => '34.1.2.5', 'kind' => 'bot', 'note' => 'fast', 'url' => home_url('/x/'), 'user_agent' => $C131]);
$wpdb->insert($t, ['created_at' => date('Y-m-d H:i:s', current_time('timestamp') - 3600), 'ip' => '34.1.2.6', 'kind' => 'bot', 'note' => 'multi-ua', 'url' => home_url('/x/'), 'user_agent' => $C131]);
$a = []; foreach (['/b1/', '/b2/', '/b3/'] as $p) $a[] = hit('34.1.2.3', $C131, $p)['note'];
ok('quay lại sau 14 phút, 3 trang → bot/fast', $a === ['fast', 'fast', 'fast'], $a);
ok('cùng IP, trình duyệt khác → người thật', hit('34.1.2.3', $CH, '/c/')['kind'] === 'human');
ok('IP dò file 3 giờ trước → bot/probe-ip', hit('34.1.2.4', $C131, '/')['note'] === 'probe-ip');
ok('bot hơn 24 giờ trước → người thật', hit('34.1.2.5', $C131, '/')['kind'] === 'human');
ok('multi-ua không được nhớ → người thật', hit('34.1.2.6', $C131, '/')['kind'] === 'human');

// 9d. 1.3.4 — dòng cũ (ghi trước khi cập nhật) của IP đã tra vị trí; cron xét 24 giờ; nâng cấp DB 8
$geoi = function ($ip, $d) use ($wpdb, $g) { $wpdb->replace($g, ['ip' => $ip, 'data' => json_encode($d), 'fetched_at' => current_time('mysql')]); };
$old = function ($ip, $h, $ua = null) use ($wpdb, $t, $C131) { $wpdb->insert($t, ['created_at' => date('Y-m-d H:i:s', current_time('timestamp') - (int) ($h * 3600)), 'ip' => $ip, 'kind' => 'human', 'note' => '', 'url' => home_url('/'), 'user_agent' => $ua ?? $C131]); };
$geoi('172.184.122.193', ['cc' => 'DK', 'city' => 'Copenhagen', 'as' => 'AS8075 Microsoft Corporation', 'hosting' => 1]);
$geoi('43.130.72.177', ['cc' => 'US', 'city' => 'Ashburn', 'as' => 'AS132203 Tencent Building, Kejizhongyi Avenue']);
$old('172.184.122.193', 1.0); $old('43.130.72.177', 5);
do_action(ADSDEFENDER_CRON_HOOK);
ok('cron: dòng 1 giờ / 5 giờ trước của IP Azure, Tencent (đã tra vị trí) → bot', kinds('172.184.122.193') === ['bot/dc:AS8075'] && kinds('43.130.72.177') === ['bot/dc:AS132203'], [kinds('172.184.122.193'), kinds('43.130.72.177')]);
$geoi('119.28.103.26', ['cc' => 'SG', 'as' => 'AS132203 Tencent']); $old('119.28.103.26', 30);
update_option('adsdefender_lt_db', 7); adsdefender_lt_create_table();
ok('nâng cấp DB: dòng 30 giờ trước của IP Tencent → bot', kinds('119.28.103.26') === ['bot/dc:AS132203'] && (int) get_option('adsdefender_lt_db') === ADSDEFENDER_LT_DB_VER, kinds('119.28.103.26'));

// 9e. 1.3.4 — quốc gia khách hàng
$geoi('177.130.57.54', ['cc' => 'BR', 'city' => 'Santarem', 'as' => 'AS28126 BRISANET']);
$geoi('187.175.46.38', ['cc' => 'MX', 'city' => 'Cancun', 'as' => 'AS8151 UNINET']);
$geoi('14.169.1.2', ['cc' => 'VN', 'city' => 'Ho Chi Minh City', 'as' => 'AS45899 VNPT']);
$geoi('14.169.1.3', ['cc' => 'VN', 'as' => 'AS45899 VNPT', 'proxy' => 1]);
$geoi('104.28.205.111', ['cc' => 'VN', 'as' => 'AS13335 Cloudflare', 'hosting' => 1, 'proxy' => 1]);
foreach (['177.130.57.54', '187.175.46.38', '14.169.1.2', '14.169.1.3', '104.28.205.111'] as $ip) $old($ip, 2, $CH);
do_action(ADSDEFENDER_CRON_HOOK);
ok('chưa chọn quốc gia: Brazil, Mexico, proxy VN → vẫn người thật', cnt("ip IN ('177.130.57.54','187.175.46.38','14.169.1.3') AND kind='human'") === 3);
$o = get_option('adsdefender_settings'); $o['lt_country'] = 'VN'; update_option('adsdefender_settings', $o); adsdefender_settings(true);
ok('chọn Việt Nam: dòng cũ Brazil, Mexico → bot/nn:BR, nn:MX', kinds('177.130.57.54') === ['bot/nn:BR'] && kinds('187.175.46.38') === ['bot/nn:MX'], [kinds('177.130.57.54'), kinds('187.175.46.38')]);
ok('chọn Việt Nam: IP VNPT → người thật; VNPT có cờ proxy → bot/proxy; Cloudflare WARP ở VN → người thật',
   kinds('14.169.1.2') === ['human/'] && kinds('14.169.1.3') === ['bot/proxy'] && kinds('104.28.205.111') === ['human/'], [kinds('14.169.1.2'), kinds('14.169.1.3'), kinds('104.28.205.111')]);
$r = hit('177.130.57.54', $CH, '/chuyen-muc/may-lanh/');
ok('lượt mới từ IP Brazil đã tra → bot/nn:BR', $r['kind'] . '/' . $r['note'] === 'bot/nn:BR', $r['kind'] . '/' . $r['note']);
$r = hit('187.175.46.38', $CH, '/?gclid=Cj0KCQiA' . str_repeat('z', 60), 200, 'https://www.google.com/');
ok('click QC từ IP ngoài vùng → nhãn bot, không khoá', $r['note'] === 'nn:MX' && $r['fraud'] === '', $r['kind'] . '/' . $r['note'] . ' fraud=' . $r['fraud']);
$wl = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
ok('IP ngoài vùng không bị khoá', !(int) $wpdb->get_var("SELECT COUNT(*) FROM `$wl` WHERE ip='187.175.46.38'"));

// Trang quản trị tra vị trí (AJAX) → trả nhãn để bảng đổi ngay + sửa log
$geoi('150.109.10.41', ['cc' => 'SG', 'city' => 'Singapore', 'as' => 'AS132203 Tencent', 'hosting' => 1]);
$old('150.109.10.41', 0.1);
wp_set_current_user(1);
$_POST = $_REQUEST = ['action' => 'adsdefender_geo', 'nonce' => wp_create_nonce('adsdefender_geo'), 'ips' => ['150.109.10.41', '14.169.1.2', '182.10.68.39']];
add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', fn() => function () { throw new Exception('done'); });
ob_start(); try { do_action('wp_ajax_adsdefender_geo'); } catch (Exception $e) {} $js = json_decode(ob_get_clean(), true);
remove_all_filters('wp_doing_ajax'); remove_all_filters('wp_die_ajax_handler'); wp_set_current_user(0);
ok('AJAX vị trí IP: trả nhãn dc cho IP Tencent, không nhãn cho IP VN', ($js['data']['geo']['150.109.10.41']['lt'] ?? '') === 'dc:AS132203' && !isset($js['data']['geo']['14.169.1.2']['lt']), $js['data']['geo'] ?? $js);
ok('AJAX vị trí IP: dòng của IP Tencent trong log thành bot', kinds('150.109.10.41') === ['bot/dc:AS132203'], kinds('150.109.10.41'));

$o['lt_country'] = ''; update_option('adsdefender_settings', $o); adsdefender_settings(true);
ok('bỏ chọn quốc gia → nhãn ngoài vùng / proxy trở lại người thật, nhãn datacenter giữ nguyên',
   kinds('177.130.57.54')[0] === 'human/' && kinds('14.169.1.3') === ['human/'] && kinds('172.184.122.193') === ['bot/dc:AS8075'], [kinds('177.130.57.54'), kinds('14.169.1.3')]);

// 9f. 1.3.5 — từ khoá từ referer; gộp chuyển đổi trùng
$kw = fn($ref) => adsdefender_lt_tracking(home_url('/ve-sinh-may-lanh-dieu-hoa/'), $ref)['keyword'];
ok('referer google.com/url?q=<URL trang đích> → không có từ khoá', $kw('https://www.google.com/url?q=' . rawurlencode(home_url('/ve-sinh-may-lanh-dieu-hoa/')) . '&sa=t&source=web') === '');
ok('referer q=//… và q=www.… → không có từ khoá', $kw('https://www.google.com/url?q=//x.vn/a') === '' && $kw('https://www.google.com/url?q=www.x.vn') === '');
ok('referer google.com/search?q=sửa máy lạnh → có từ khoá', $kw('https://www.google.com/search?q=s%E1%BB%ADa+m%C3%A1y+l%E1%BA%A1nh') === 'sửa máy lạnh', $kw('https://www.google.com/search?q=s%E1%BB%ADa+m%C3%A1y+l%E1%BA%A1nh'));
ok('referer Cốc Cốc query=… → có từ khoá', $kw('https://coccoc.com/search?query=ve+sinh+may+lanh') === 've sinh may lanh');
$wpdb->insert($t, ['created_at' => current_time('mysql'), 'ip' => '27.74.138.8', 'kind' => 'human', 'source' => 'google_organic', 'url' => home_url('/a/'),
                   'keyword' => 'https://dienlanhcholon.com/ve-sinh-may-lanh-dieu-hoa/', 'track' => '{"kws":"search"}']);
$wpdb->insert($t, ['created_at' => current_time('mysql'), 'ip' => '27.74.138.8', 'kind' => 'human', 'source' => 'internal', 'via' => 1, 'url' => home_url('/b/'),
                   'keyword' => 'https://dienlanhcholon.com/ve-sinh-may-lanh-dieu-hoa/', 'track' => '{"from":"google_organic","kws":"search"}']);
$wpdb->insert($t, ['created_at' => current_time('mysql'), 'ip' => '27.74.138.9', 'kind' => 'human', 'source' => 'google_organic', 'url' => home_url('/c/'),
                   'keyword' => 'sửa máy lạnh', 'track' => '{"kws":"search"}']);
update_option('adsdefender_lt_db', 8); adsdefender_lt_create_table();
$kr = $wpdb->get_results("SELECT ip, keyword, track FROM `$t` WHERE ip IN ('27.74.138.8','27.74.138.9') ORDER BY id", ARRAY_A);
ok('nâng cấp DB 9: từ khoá dạng URL cũ bị xoá (cả "lấy từ referer"), từ khoá thật giữ nguyên',
   $kr[0]['keyword'] === '' && $kr[0]['track'] === '' && $kr[1]['keyword'] === '' && $kr[1]['track'] === '{"from":"google_organic"}'
   && $kr[2]['keyword'] === 'sửa máy lạnh' && $kr[2]['track'] === '{"kws":"search"}' && (int) get_option('adsdefender_lt_db') === ADSDEFENDER_LT_DB_VER, $kr);

$IPH = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_6_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) GSA/451.3.1037362368 Mobile/15E148 Safari/604.1';
hit('27.74.138.7', $IPH, '/ve-sinh-may-lanh-quan-12/', 200, 'https://www.google.com/');
$cv = function ($type, $label, $js = true) { $_SERVER['REMOTE_ADDR'] = '27.74.138.7'; return adsdefender_lt_conversion($type, $label, 0, home_url('/ve-sinh-may-lanh-quan-12/'), $js); };
$a = [$cv('zalo', 'https://zalo.me/0776666047'), $cv('zalo', 'https://zalo.me/0776666047'), $cv('phone', '0818004657')];
ok('khách bấm Zalo 2 lần + gọi điện → 2 chuyển đổi (Zalo, gọi)', $a === [true, false, true] && cnt("ip='27.74.138.7' AND via=2") === 2, $a);
$wpdb->query("UPDATE `$t` SET created_at = DATE_SUB(created_at, INTERVAL 31 MINUTE) WHERE ip='27.74.138.7' AND via=2 AND conv='zalo'");
ok('bấm Zalo lại sau 31 phút → chuyển đổi mới', $cv('zalo', 'https://zalo.me/0776666047') === true && cnt("ip='27.74.138.7' AND via=2 AND conv='zalo'") === 2);
ok('Zalo số khác trong 30 phút → chuyển đổi riêng', $cv('zalo', 'https://zalo.me/0900000000') === true);
$f1 = $cv('form', 'Đặt lịch', false);
$wpdb->query("UPDATE `$t` SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE) WHERE ip='27.74.138.7' AND via=2 AND conv='form'");
ok('form (máy chủ ghi) gửi lại sau 2 phút → vẫn tính (chỉ gộp trong 60 giây)', $f1 && $cv('form', 'Đặt lịch', false) === true && cnt("ip='27.74.138.7' AND conv='form'") === 2);

// 10. Click ảo: bot UA cũ click quảng cáo → khoá; multi-ua → chỉ ghi nhãn, không khoá
$gclid = 'Cj0KCQiA' . str_repeat('x', 60);
$r = hit('116.103.133.9', 'Mozilla/5.0 (Windows NT 10.0; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/48.0.2564.116 Safari/537.36', '/?gclid=' . $gclid . '1', 200, 'https://www.google.com/');
ok('click QC từ UA cũ → phát hiện click ảo (bot)', $r['fraud'] !== '', $r['kind'] . '/' . $r['note'] . ' fraud=' . $r['fraud']);
$r = hit('130.49.215.84', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36', '/?gclid=' . $gclid . '2', 200, 'https://www.google.com/');
ok('click QC từ IP multi-ua → nhãn bot nhưng không khoá', $r['note'] === 'multi-ua' && $r['fraud'] === '', $r['kind'] . '/' . $r['note'] . ' fraud=' . $r['fraud']);

// 11. Bộ phát hiện 404: dò file 3 lần / 10 phút → khoá (dưới ngưỡng 20 lần 404 chung)
global $wp_query;
$lk = $wpdb->prefix . ADSDEFENDER_LOCKOUT_TABLE;
$locked = fn($ip) => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$lk` WHERE ip = %s", $ip));
$_SERVER['REMOTE_ADDR'] = '193.34.212.54';
$seq = [];
foreach (['/x1.php', '/.env', '/x2.php'] as $p) {
    $_SERVER['REQUEST_URI'] = $p; $wp_query->set_404();
    try { do_action('wp', $GLOBALS['wp']); } catch (\Throwable $e) {}
    $seq[] = $locked('193.34.212.54');
}
ok('dò file: lần 1–2 chưa khoá, lần 3 khoá', $seq[0] === 0 && $seq[1] === 0 && $seq[2] > 0, $seq);
$_SERVER['REMOTE_ADDR'] = '42.113.248.100';
foreach (['/a-1/', '/a-2/', '/a-3/', '/a-4/'] as $p) { $_SERVER['REQUEST_URI'] = $p; $wp_query->set_404(); try { do_action('wp', $GLOBALS['wp']); } catch (\Throwable $e) {} }
ok('4 lần 404 trang thường → không khoá', $locked('42.113.248.100') === 0);

// 12. Nâng cấp: dòng tải trước cũ (human + prefetch-proxy) → prefetch
$wpdb->insert($t, ['created_at' => current_time('mysql'), 'ip' => '193.186.4.135', 'kind' => 'human', 'note' => 'prefetch-proxy', 'url' => home_url('/x/'), 'source' => 'google_organic']);
update_option('adsdefender_lt_db', 6);
adsdefender_lt_create_table();
ok('nâng cấp DB: dòng tải trước cũ → kind prefetch', kinds('193.186.4.135') === ['prefetch/prefetch-proxy'] && (int) get_option('adsdefender_lt_db') === ADSDEFENDER_LT_DB_VER, kinds('193.186.4.135'));

// 13. Script cuối trang có báo "đã mở trang tải trước"
ob_start(); do_action('wp_footer'); $f = ob_get_clean();
ok('script cuối trang có adsdefender_lt_view + prerenderingchange', str_contains($f, 'adsdefender_lt_view') && str_contains($f, 'prerenderingchange'));

file_put_contents('/out/bot.json', json_encode($R, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
