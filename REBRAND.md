# CanhClick 1.0 — đổi thương hiệu và chuyển thư mục

Nhánh `rebrand-canhclick`. Plugin đổi tên thành **CanhClick**, nằm ở thư mục mới `canhclick/`,
đánh số lại từ **1.0.0**. 19 site đang chạy AdsDefender (4 site bản 2.5.121, còn lại 2.5.135) tự
chuyển sang qua một **bản chuyển tiếp AdsDefender 2.6.0**, không ai phải đăng nhập từng site,
giữ nguyên cài đặt, dữ liệu và lịch đồng bộ Matomo.

## 0. Kiến trúc

Một mã nguồn, hai file chính, hai gói ZIP (`release.sh` đóng gói, mỗi gói bỏ file chính của gói kia):

| | Gói CanhClick | Gói bản chuyển tiếp |
|---|---|---|
| ZIP / thư mục | `canhclick-1.0.0.zip` → `canhclick/` | `adsdefender-2.6.0.zip` → `adsdefender/` |
| File chính | `canhclick.php` (Version 1.0.0) | `adsdefender.php` (Version 2.6.0) |
| Kênh cập nhật | `canhclick-update.json` (mới) | `adsdefender-update.json` (kênh 19 site đang đọc) |
| Tag GitHub | `canhclick-v1.0.0` | `v2.6.0` |
| `ADSDEFENDER_IS_BRIDGE` | false | true |

- File chính chỉ khai báo `ADSDEFENDER_MAIN_FILE`, `ADSDEFENDER_VERSION`, `ADSDEFENDER_IS_BRIDGE`,
  `ADSDEFENDER_UPDATE_URL` rồi nạp `includes/bootstrap.php` (hằng số, bộ nạp module, activation hooks
  — chuyển nguyên từ `adsdefender.php` cũ).
- Bên trong **vẫn dùng** bảng, option, transient, cron, REST, cookie, slug trang admin, hàm `adsdefender_*`.
  Nhờ vậy không phải chép dữ liệu. Đổi các tên này là việc riêng, sau này.
- Hai file chính cùng chặn chạy trùng: bản nạp sau thấy `ADSDEFENDER_DIR` đã có thì không nạp gì
  (CanhClick hiện thông báo "đang chờ"). Thiếu bước này, trùng tên hàm sẽ làm sập site.

### Thay đổi code bắt buộc để chạy được ở thư mục mới (không phải tính năng mới)

| Chỗ | Trước | Sau | Vì sao |
|---|---|---|---|
| `includes/core.php` mốc migration DB | so `adsdefender_db_version` với `ADSDEFENDER_VERSION` | so với `ADSDEFENDER_DB_SCHEMA` = `2.6.0` | Site cũ đã ghi `2.5.x`; so với `1.0.0` thì migration mới không bao giờ chạy |
| `includes/update.php` cache transient | `adsdefender_update_info` | `adsdefender_update_info_<md5 kênh>` | Không thì CanhClick 1.0 đọc nhầm "2.6.0" của bản chuyển tiếp, tưởng có bản mới và tự "cập nhật" ngược |
| `includes/update.php` slug, đổi tên thư mục khi giải nén, thư mục fallback | `'adsdefender'` viết cứng | `ADSDEFENDER_PLUGIN_DIRNAME` | Cập nhật sau này của CanhClick phải ghi vào `canhclick/` |
| `admin/common.php` link ở trang Plugins | `plugin_basename(… 'adsdefender.php')` | `ADSDEFENDER_PLUGIN_SLUG` | |
| `includes/bootstrap.php` kích hoạt | chỉ chạy trong hook kích hoạt | `adsdefender_activate_tasks()`; chạy lại một lần (admin/cron) khi đường dẫn file chính đổi | Bản chuyển tiếp bật CanhClick bằng cách sửa option, không qua hook kích hoạt |
| `release.sh` | một gói `adsdefender/` | hai gói, chế độ `--bridge`, `--build DIR` | |

## 0b. Luồng chuyển đổi (`includes/migrate.php`)

1. Site cũ (2.5.121 / 2.5.135) tự cập nhật lên **AdsDefender 2.6.0** qua `adsdefender-update.json`, như mọi bản vá.
   Bản này chạy đầy đủ chức năng, chạy các migration 2.5.122 → 2.5.135 nếu còn thiếu.
2. Bản chuyển tiếp hẹn một cron (sau ~30 giây): đọc `canhclick-update.json`, chỉ nhận `download_url` dạng
   `https://github.com/…`, tải ZIP, giải nén vào `wp-content/upgrade/`, kiểm tra có `canhclick/canhclick.php`
   header `Plugin Name: CanhClick`, version ≥ 1.0.0, có `includes/bootstrap.php`, không lẫn `adsdefender.php`,
   rồi đặt vào `plugins/canhclick/`. Đã có sẵn bản hợp lệ thì bỏ qua bước tải.
3. Sửa thẳng option `active_plugins` (multisite bật toàn mạng: `active_sitewide_plugins`): bỏ
   `adsdefender/adsdefender.php`, thêm `canhclick/canhclick.php`. **Không** gọi `deactivate_plugins()`,
   vì hook tắt plugin xoá cron đồng bộ và gỡ rule `.htaccess`. Giữ lựa chọn "tự cập nhật" của WordPress.
4. Request kế tiếp chỉ nạp CanhClick. Ở request admin hoặc cron đầu tiên, CanhClick làm lại việc kích hoạt
   (tạo bảng nếu thiếu, cron, cấu hình cache, `.htaccess`, flush rewrite), xoá thư mục `adsdefender/`
   (chỉ khi nó không còn bật và header đúng là plugin này), xoá cron chuyển đổi, hiện thông báo
   "Đã chuyển sang CanhClick 1.0.0" một lần.
5. **Lỗi ở bất kỳ bước nào** (chưa có bản phát hành, mạng, sai host, ZIP hỏng, hosting cần FTP):
   site vẫn chạy bản chuyển tiếp, admin thấy thông báo lỗi và nút "Thử ngay", tự thử lại sau
   30 phút → 1 → 2 → 4 → 8 → 12 giờ.
6. Multisite bật plugin theo từng site: không tự chuyển (báo admin chuyển bằng tay), kiểm tra trước khi tải.

Trạng thái lưu ở option `adsdefender_cc_migration` (`state`: pending → swapped → done, `error`, `tries`, `next`).

## 1. Kết quả kiểm kê trước khi sửa

| Chuỗi tìm | Số dòng khớp | Ghi chú |
|---|---|---|
| `ads ?defender` (không phân biệt hoa thường) | 2258 | Gần hết là định danh `adsdefender_*`, `ADSDEFENDER_*`, slug `adsdefender-*` |
| `AdsDefender` viết hoa (ngoài CHANGELOG) | 115 | Phân loại chi tiết ở mục 2 và 3 |
| `Ads Defender` có dấu cách | 0 | |
| `TrackSG` | 55 | Phần lớn là biến/option `tracksg_id`, `tracksg_enabled` |
| `paypal` / `donate` (ngoài CHANGELOG) | 39 / 38 | 34 dòng comment đầu file, 1 header `Donate link`, hằng `ADSDEFENDER_DONATE_URL` + 2 chỗ hiển thị, 1 domain trong whitelist của bộ quét |
| Text domain (`__()`, `_e()`, `load_plugin_textdomain`) | 0 | Plugin không dùng i18n, không có text domain để giữ |

## 2. Đã đổi (hiển thị → CanhClick)

| Vị trí | Trước | Sau |
|---|---|---|
| `canhclick.php` header (file chính mới) | `Plugin Name: AdsDefender` | `Plugin Name: CanhClick` |
| `canhclick.php` header | `Plugin URI: https://saigon.pro` | `https://saigon.pro/canhclick/` |
| `canhclick.php` header | Description 2 dòng (WP chỉ đọc dòng đầu) | `Chặn click ảo, chặn bot, lọc spam, bảo vệ website và ngân sách Google Ads.` |
| `canhclick.php` header | `Donate link: …paypal…` | Xoá |
| `canhclick.php` / `adsdefender.php` | `Version` + `ADSDEFENDER_VERSION` = 2.5.135 | CanhClick **1.0.0**; bản chuyển tiếp 2.6.0 |
| `includes/bootstrap.php` | Admin notice "thiếu file" (2 chỗ) | CanhClick |
| 34 file PHP, dòng 3–4 | `AdsDefender — Copyright…` + `Ủng hộ tác giả (Donate): paypal…` | `CanhClick — Copyright (c) 2026 saigon.pro — https://saigon.pro` |
| `admin/common.php` | Hằng `ADSDEFENDER_DONATE_URL` | Xoá |
| `admin/common.php` | Link "❤ Ủng hộ (PayPal)" ở trang Plugins | Xoá |
| `admin/common.php` | Footer admin "AdsDefender x.y.z … ❤ Ủng hộ tác giả qua PayPal" | `CanhClick x.y.z — © năm saigon.pro` |
| `admin/common.php` | Thông báo lỗi quyền (2 chỗ) | "cài đặt CanhClick… CanhClick Manager" |
| `admin/menu.php` | `add_menu_page` page title + menu title | CanhClick (slug `adsdefender` giữ) |
| `admin/menu.php` | Tiêu đề 5 trang (Chống Click Fraud, Live Traffic, Bảo mật, Marketing, Cài đặt chung) | "CanhClick — …" |
| `admin/pages/dashboard.php` | `<h1>` và banner | CanhClick |
| `admin/pages/security.php` | Help text lockout | CanhClick |
| `admin/pages/settings.php` | Cảnh báo module, phân quyền "AdsDefender Manager" (8 chỗ), notice | CanhClick / CanhClick Manager |
| `admin/pages/settings.php` | Tin nhắn Telegram thử kết nối | `✅ <b>CanhClick</b> — Kết nối Telegram thành công!` |
| `includes/admin-log.php` | Nhãn option trong Admin Log | `CanhClick Settings` (dòng log cũ trong DB giữ nguyên) |
| `includes/live-traffic.php` | Lỗi AJAX "Chỉ … Manager" | CanhClick Manager |
| `includes/update.php` | Popup "Xem chi tiết" (`plugins_api`): `name`, `author` | `CanhClick`, `saigon.pro` |
| `includes/core.php` | `wp_redirect(…, 'AdsDefender')` → header `X-Redirect-By` gửi ra ngoài | `CanhClick` |
| `includes/core.php` | UA khi plugin tự tải trang chủ để dò GTM/Pixel (hiện trong Live Traffic của site) | `CanhClick-Scanner/1.0` |
| `includes/comment-security.php`, `includes/malware-scanner.php` | UA gọi danh sách spam / Sucuri SiteCheck | `CanhClick/<version>` |
| Docblock tiêu đề module trong `includes/*.php` | `AdsDefender — <module>` | `CanhClick — <module>` (chỉ comment) |
| `release.sh` | Comment, tag message, tiêu đề GitHub release | CanhClick; đóng được hai gói (xem mục 5) |
| `CHANGELOG.md` | Lịch sử AdsDefender | Bắt đầu lại từ **CanhClick 1.0.0**; lịch sử cũ chuyển sang `dev/CHANGELOG-adsdefender.md` (không vào ZIP) |

### Trang chặn 403 / 429

| Vị trí | Trước | Sau |
|---|---|---|
| `includes/block-page.php` | Dòng giới thiệu cuối trang (`bp_promo`): "Bạn đang chạy Google Ads? saigon.pro cung cấp dịch vụ…" | "Website được bảo vệ bởi **CanhClick** — chặn click ảo, chặn bot, bảo vệ ngân sách Google Ads." (link `https://saigon.pro/canhclick/`) |
| `admin/pages/settings.php` | Nhãn checkbox "dòng giới thiệu saigon.pro", mô tả "không hiển thị IP hay tên plugin" | Nhãn mới theo CanhClick; mô tả "không hiển thị IP của khách" |

- Dòng này **mặc định bật** (site chưa từng lưu `bp_promo` cũng hiện). Site nào admin đã tự tắt thì vẫn tắt.
- Trang **404 của Hide Login không có** dòng này, để không lộ trang đăng nhập đã ẩn.
- Không thêm cài đặt mới, không đổi cấu trúc trang.

### TrackSG: giữ nguyên (chủ repo quyết định "giữ tạm")

Mọi chữ "TrackSG" giữ như bản 2.5.135, cả ở chỗ hiển thị lẫn định danh.

## 3. Giữ nguyên (định danh nội bộ)

| Thứ | Lý do |
|---|---|
| Tiền tố hàm/hằng `adsdefender_*` / `ADSDEFENDER_*`, hook, action AJAX, nonce, capability `adsdefender_manager` | Nội bộ; CanhClick dùng tiếp |
| Bảng DB, option, transient `adsdefender_*`, cron `adsdefender_sync_cron`, `register_setting('adsdefender')` | Dữ liệu và cài đặt cũ dùng tiếp, không chép |
| REST `adsdefender/v1`, cookie `adsdefender_nc` `adutm` `adutm_sid`, header `X-ADS-Token` | Client, rule cache, JS đang dùng |
| Slug trang admin `adsdefender`, `adsdefender-*` | Bookmark, link trong email lead, redirect URL cũ |
| Marker `.htaccess` `AdsDefender-SystemTweaks`, `# END AdsDefender`; file `.htaccess.adsdefender.bak` | Đổi là rule cũ bị sót hoặc ghi hai lần |
| `'module' => 'AdsDefender'` (6 chỗ) gửi Matomo | Tên module phía Matomo |
| Kiểm tra chữ `'AdsDefender'` ở migration 2.5.122 (`core.php`) | Chỉ xoá file chặn tĩnh do bản cũ tạo |
| `paypal.com`, `paypalobjects.com` trong `malware-scanner.php` | Whitelist domain của bộ quét, không phải donate |
| Tên repo `adsdefender-wp-plugin`, `Update URI` | 19 site đọc kênh qua repo này; đổi tên repo làm sau, khi các site đã sang `canhclick-update.json` |
| TrackSG | Chủ repo chọn giữ tạm |

## 4. Quyết định của chủ repo

1. Thêm CanhClick vào trang chặn: **có**, qua dòng giới thiệu `bp_promo` (mục 2).
2. Đánh số lại từ **CanhClick 1.0**, đổi luôn thư mục: **có**, qua bản chuyển tiếp (mục 0, 0b).
3. TrackSG: **giữ tạm**.
4. User-Agent: giữ `CanhClick/x` (danh sách spam trên GitHub raw và API Sucuri không lọc theo UA).

## 5. Phát hành — đúng thứ tự

> Không push `adsdefender-update.json` lên `main` trước khi thử xong staging: 19 site sẽ tự cập nhật ngay.

1. Merge PR (an toàn: `adsdefender-update.json` trên main vẫn là 2.5.135, chưa site nào đổi).
2. `./release.sh` → phát hành **CanhClick 1.0.0** (tag `canhclick-v1.0.0`, ghi `canhclick-update.json`).
   Chưa site cũ nào đọc kênh này, nên chưa ảnh hưởng gì. Bản chuyển tiếp cần file này để tải CanhClick.
3. Thử staging (mục 6) bằng gói `./release.sh --build DIR`.
4. `./release.sh --bridge` → phát hành **AdsDefender 2.6.0**. Script kiểm tra `canhclick-update.json`
   đã có trên main và hỏi xác nhận `YES`. Từ đây 19 site tự chuyển trong khoảng 1–2 giờ.
5. Theo dõi: site nào còn hiện "chưa chuyển được" thì xem lỗi trong thông báo (hosting cần FTP, multisite…)
   và cài tay `canhclick-1.0.0.zip`. Bản chuyển tiếp sẽ thấy CanhClick có sẵn và tự chuyển.

## 6. Checklist staging (bắt buộc trước bước 4)

Thử **cả hai** đường: 2.5.121 → 2.6.0 → CanhClick 1.0.0 (4 site) và 2.5.135 → 2.6.0 → CanhClick 1.0.0.
Có thể dựng bản cũ bằng `git archive --format=zip --prefix=adsdefender/ -o old.zip v2.5.121`.

- [ ] Ghi lại trước: `wp option get adsdefender_settings`, `adsdefender_manual_ips`, `adsdefender_modules`,
      `adsdefender_telegram`, số dòng các bảng `%adsdefender%`, `wp cron event list`, nội dung `.htaccess`
- [ ] Trỏ kênh sang JSON thử: trên staging thêm mu-plugin lọc `pre_http_request` cho hai URL
      `adsdefender-update.json` và `canhclick-update.json`, trả JSON có `download_url` là release thử trên
      github.com (bản chuyển tiếp chỉ nhận host github.com); xoá transient `adsdefender_update_info*`
- [ ] Cập nhật bản cũ (Dashboard → Cập nhật, hoặc `wp plugin update adsdefender`) → `wp plugin list`:
      1 plugin `adsdefender` 2.6.0, active
- [ ] Mở trang Plugins, thấy thông báo "sẽ tự chuyển…", bấm **Chuyển ngay** (hoặc `wp cron event run adsdefender_cc_migrate`)
- [ ] Tải lại trang: `wp plugin list` chỉ còn **1** plugin `canhclick` 1.0.0, active; thư mục `adsdefender/` đã xoá;
      thông báo "Đã chuyển sang CanhClick 1.0.0" hiện một lần
- [ ] Cài đặt, IP thủ công, module, Telegram, số dòng bảng giống lúc đầu
- [ ] Bấm "Sync ngay" → `wp option get adsdefender_last_error` rỗng, `adsdefender_last_sync` mới
- [ ] `wp cron event list`: có `adsdefender_sync_cron` và các cron cũ; không còn `adsdefender_cc_migrate`
- [ ] `.htaccess` không có khối `AdsDefender-SystemTweaks` nhân đôi; trang chặn 403 có dòng "được bảo vệ bởi CanhClick"
- [ ] Trang Cài đặt chung → Cập nhật: báo đang ở bản mới nhất 1.0.0 (không đòi "cập nhật" lên 2.6.0)
- [ ] Mở mọi trang admin: không lỗi PHP (`debug.log`), không lỗi console, không còn chữ AdsDefender
- [ ] Thử lỗi: cho JSON CanhClick trả 404 → vẫn chạy 2.6.0, thông báo lỗi + giờ thử lại
- [ ] Chạy trên PHP 7.4 và 8.3

## 7. Kiểm tra đã chạy

| Kiểm tra | Kết quả |
|---|---|
| `php -l` 37 file, PHP 8.4.24 | ✅ |
| Header WordPress đọc được (`get_file_data`) | ✅ canhclick.php: CanhClick 1.0.0; adsdefender.php: CanhClick 2.6.0 |
| `./release.sh --build`: cấu trúc hai ZIP | ✅ đúng thư mục, không lẫn file chính gói kia, có bootstrap/migrate/firewall-rules, không có dev/ |
| Mô phỏng `migrate.php` lấy từ chính hai ZIP đã build, hàm WordPress giả lập, mỗi bước một tiến trình PHP | ✅ 10 kịch bản: chuyển trọn vẹn (tải, đặt thư mục, đổi active_plugins, giữ auto-update, dọn thư mục tạm, xoá thư mục cũ, xoá cron, thông báo 1 lần), JSON 404, lỗi mạng, sai host, ZIP sai cấu trúc, hosting cần FTP (đều giữ nguyên bản chuyển tiếp, hẹn lại 30 phút, nhả khoá), multisite theo site (không tải), CanhClick có sẵn (không gọi mạng), đang khoá |
| Grep `ads ?defender` / `paypal` / `donate` | ✅ chỉ còn mục 3 và `dev/CHANGELOG-adsdefender.md` (lưu trữ) |
| `php -l` bằng PHP **7.4.33** (Playground) | ✅ sau khi sửa 1 chỗ `match()` có sẵn từ trước (xem dưới) |
| **WordPress thật** (Playground, WP mới nhất + SQLite), trọn đường: cài bản cũ thật từ tag + cấu hình như site thật → `Plugin_Upgrader` tự cập nhật lên 2.6.0 qua kênh cũ → request admin → cron chuyển đổi → request CanhClick → mở 26 trang/tab admin | ✅ **PHP 8.3 từ 2.5.135: 26/26**, **PHP 8.3 từ 2.5.121: 26/26**, **PHP 7.4 từ 2.5.135: 26/26** |
| Đường lỗi trên WordPress thật (`canhclick-update.json` trả 404) | ✅ vẫn chạy 2.6.0, đồng bộ Matomo vẫn chạy, thông báo lỗi + hẹn thử lại 30 phút |

26 điều kiện tự kiểm mỗi lần chạy (`dev/playground-test/check.py`): không FATAL, không lỗi/cảnh báo PHP từ plugin;
cập nhật lên 2.6.0 vẫn active; gói 2.6.0 không lẫn `canhclick.php`; db_version lên mốc 2.6.0; sau cron chỉ còn
`canhclick/canhclick.php` active, đúng 1 plugin tên CanhClick 1.0.0, thư mục cũ đã xoá; cài đặt, IP thủ công, module,
Telegram, bảng DB và số dòng giữ nguyên; cron đồng bộ còn, cron chuyển đổi đã dọn; `.htaccess` không nhân đôi;
thông báo "Đã chuyển" hiện một lần; kênh cập nhật 1.0.0, không mời cập nhật ngược lên 2.6.0; đồng bộ Matomo OK;
trang chặn 403 có CanhClick + giữ tiêu đề tự đặt, trang 404 không có tên; 26 trang/tab admin không exception,
không còn chữ AdsDefender; footer CanhClick, không PayPal.

Chạy lại: `dev/playground-test/run.sh` (cần Node ≥ 24; mọi request ra ngoài bị giả lập, không gọi GitHub / Matomo thật).

Chưa kiểm được trong Playground: lỗi JavaScript trên trình duyệt (bộ thử dựng trang bằng PHP), MySQL thật
(Playground dùng SQLite), ghi `.htaccess` của System Tweaks (Playground không phải Apache/LiteSpeed).

### PHP 7.4: lỗi có sẵn từ trước, đã sửa

- `includes/malware-scanner.php` dùng `match()` (chỉ có từ PHP 8.0) dù header khai `Requires PHP: 7.4`.
  Đã đổi sang mảng tra cứu, kết quả như cũ. Đây là chỗ duy nhất trong repo không qua được trình phân tích PHP 7.4.
- Hệ quả với site thật: bản **2.5.135** sập trên PHP 7.4 nếu bật module Bảo mật; bản **2.5.121** sập trên PHP 7.4
  trong mọi trường hợp (`match()` trong `admin/menu.php`, file luôn nạp). Vậy 19 site đang chạy đều ở PHP ≥ 8.0,
  hoặc đang tắt module Bảo mật (chỉ với 2.5.135).

## 8. Rủi ro và giới hạn đã biết

- Site đã **tắt tự cập nhật** trong cài đặt plugin sẽ không tự nhận bản chuyển tiếp; admin bấm cập nhật thì
  việc chuyển chạy tự động.
- Module **File Monitor** sẽ báo thay đổi file (thư mục `canhclick/` mới, `adsdefender/` bị xoá) một lần.
- Hosting không cho PHP ghi file (cần FTP): không tự chuyển được, phải cài tay `canhclick-1.0.0.zip`.
- Multisite bật plugin theo từng site: chuyển tay.
- Người dùng tự tải CanhClick lên khi bản cũ 2.5.x còn bật: CanhClick đứng chờ, không chạy (không sập site);
  cập nhật AdsDefender lên 2.6.0 là xong.
- Sau khi mọi site đã sang CanhClick, xoá `adsdefender.php`, phần bridge trong `migrate.php` và chế độ `--bridge`.

## 9. Ngoài phạm vi

- Cách xác thực với Matomo (tham số `i_am_super_user`) sẽ chuyển sang token riêng từng site khi phía Matomo có
  định dạng mới. Nhiệm vụ riêng.
- Đổi định danh nội bộ (bảng, option, REST, slug admin, hàm) sang `canhclick`.
- Đổi tên repo GitHub.
