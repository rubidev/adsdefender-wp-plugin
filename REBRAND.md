# Đổi thương hiệu AdsDefender → CanhClick (v2.6.0)

Nhánh `rebrand-canhclick`. Chỉ đổi chữ người dùng nhìn thấy. Mọi định danh nội bộ giữ nguyên
để 19 site đang chạy (bản 2.5.121 và 2.5.135) tự cập nhật lên 2.6.0 như một bản vá thường,
không mất cài đặt, không sinh plugin thứ hai.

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
| `adsdefender.php` header | `Plugin Name: AdsDefender` | `Plugin Name: CanhClick` |
| `adsdefender.php` header | `Plugin URI: https://saigon.pro` | `https://saigon.pro/canhclick/` |
| `adsdefender.php` header | Description 2 dòng (WP chỉ đọc dòng đầu) | `Chặn click ảo, chặn bot, lọc spam, bảo vệ website và ngân sách Google Ads.` |
| `adsdefender.php` header | `Donate link: …paypal…` | Xoá |
| `adsdefender.php` | `Version` + `ADSDEFENDER_VERSION` = 2.5.135 | 2.6.0 |
| `adsdefender.php` | Admin notice "thiếu file" (2 chỗ) | CanhClick |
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
| `release.sh` | Comment, tag message, tiêu đề GitHub release | CanhClick (tên ZIP `adsdefender-x.y.z.zip` và thư mục `adsdefender/` giữ) |
| `CHANGELOG.md` | Tiêu đề | `CanhClick — Changelog`, thêm mục 2.6.0 |

### TrackSG ở chỗ hiển thị → CanhClick

| Vị trí | Nội dung |
|---|---|
| `admin/pages/marketing.php` | Nhãn `TrackSG (Matomo)`, kết quả "Tự phát hiện", 2 tiêu đề xem trước, bảng thứ tự chèn script |
| `admin/pages/settings.php` | Cảnh báo khi tắt module Marketing (2 chỗ) |
| `includes/contact-bar.php` | Nhãn ô `TrackSG Event`; comment trong JS inline gửi tới khách |
| `includes/utm.php` | Comment trong JS inline gửi tới khách |
| `includes/scripts.php` | Comment HTML `<!-- TrackSG -->` / `<!-- End TrackSG -->` trong mã nguồn trang |
| `includes/core.php` | Thông báo AJAX dò tracking `TrackSG: <id>` |

Giữ nguyên: biến, option, key JSON, id HTML (`tracksg_id`, `tracksg_enabled`, `tracksg_enabled_cb`,
`adsdefender_render_tracksg_*`), comment PHP không gửi ra trình duyệt.

## 3. Cố ý giữ nguyên (định danh, đổi là hỏng site)

| Thứ | Vị trí | Lý do |
|---|---|---|
| Thư mục `adsdefender/`, file `adsdefender.php`, `ADSDEFENDER_PLUGIN_SLUG` | toàn plugin, `release.sh` | WordPress nhận diện plugin bằng `adsdefender/adsdefender.php` |
| Filter `upgrader_source_selection`, `slug => 'adsdefender'`, `id => 'adsdefender/adsdefender'` | `includes/update.php` | Cơ chế tự cập nhật |
| `ADSDEFENDER_UPDATE_URL`, `Update URI`, tên repo | `adsdefender.php` | Nguồn cập nhật của 19 site |
| Tiền tố hàm/hằng `adsdefender_*` / `ADSDEFENDER_*`, hook, action AJAX, nonce | toàn plugin | Nội bộ |
| Tên bảng DB `adsdefender_*` | toàn plugin | Dữ liệu cũ |
| Option / transient `adsdefender_*`, cron `adsdefender_sync_cron`, capability `adsdefender_manager`, `register_setting('adsdefender')` | toàn plugin | Cài đặt và phân quyền cũ |
| REST `adsdefender/v1` | `includes/core.php` | Client đang gọi |
| Cookie `adsdefender_nc`, `adutm`, `adutm_sid`; header `X-ADS-Token` | core, utm, popup | Rule cache server và JS khách |
| Slug trang admin `adsdefender`, `adsdefender-*` | `admin/` | Bookmark, link trong email lead, redirect URL cũ |
| Marker `.htaccess`: `AdsDefender-SystemTweaks`, `# END AdsDefender`; file `.htaccess.adsdefender.bak` | `includes/system-tweaks.php` | Đổi là site cũ còn sót rule cũ hoặc bị ghi hai lần |
| `'module' => 'AdsDefender'` (6 chỗ) + comment `AdsDefender getSitesList` | `includes/core.php` | Tên module phía Matomo |
| Kiểm tra chữ `'AdsDefender'` khi xoá `/adsdefender-blocked.html` cũ | `includes/core.php:139` (migration 2.5.122) | Chỉ xoá file do bản cũ tạo, nội dung file cũ chứa "AdsDefender" |
| `paypal.com`, `paypalobjects.com` | `includes/malware-scanner.php` | Whitelist domain tin cậy của bộ quét, không liên quan donate |
| `adsdefender-update.json` | gốc repo | Không có trường `name`; file do `release.sh` sinh lại lúc phát hành. Không sửa |

## 4. Mục trong yêu cầu không áp dụng được

- **Trang chặn 403 / `adsdefender-blocked.html`**: từ 2.5.122 plugin không còn tạo file tĩnh này.
  Trang chặn render tại chỗ (`includes/block-page.php`) và **cố ý không nhắc tên plugin**: chỉ có
  tiêu đề, lời nhắn admin tự đặt và mã tham chiếu. Vì vậy trang chặn sẽ **không** hiện chữ
  CanhClick. Mình không thêm tên vào để tránh thêm tính năng trong nhánh này (xem câu hỏi 1).
- **Email, CSV, Security Log, Block Log, Live Traffic**: không chứa tên thương hiệu, không có gì để đổi.
- **README**: repo không có README.

## 5. Câu hỏi cho chủ repo

1. Trang chặn 403 hiện tại không ghi tên plugin (theo thiết kế, giấu công cụ bảo vệ với bot).
   Có muốn thêm chữ "CanhClick" vào trang chặn không? Nếu có thì làm ở nhánh riêng.
2. Lịch sử trong `CHANGELOG.md` (các bản ≤ 2.5.135) còn chữ AdsDefender và một dòng nhắc
   "Ung ho (PayPal)" ở mục 2.5.x. Mình để nguyên vì là ghi chép lịch sử và file này không nằm trong
   ZIP. Chỉ 16 dòng đầu vào JSON update, tức chỉ mục 2.6.0. Có cần viết lại lịch sử không?
3. Đổi "TrackSG" thành "CanhClick" làm nhãn mã tracking Matomo thành "CanhClick (Matomo)".
   Nếu TrackSG là tên dịch vụ tracking riêng (track.saigon.pro) muốn giữ, cần hoàn lại 6 file ở mục TrackSG.
4. User-Agent gửi tới Sucuri và nguồn danh sách spam đổi từ `AdsDefender/x` sang `CanhClick/x`.
   Nếu có bên nào whitelist theo UA cũ thì cần báo họ.

## 6. Kiểm tra

| # | Kiểm tra | Kết quả |
|---|---|---|
| 1 | `php -l` 34 file, PHP 8.4.24 | ✅ không lỗi |
| 1 | `php -l` PHP 7.4 và 8.3 | ⏳ chưa chạy (máy dev không có, Docker chưa bật). Thay đổi chỉ là chuỗi/comment, không thêm cú pháp mới |
| 2 | `grep -rniE "ads ?defender"`, bỏ định danh | ✅ chỉ còn các mục ở bảng 3 (ngoài lịch sử CHANGELOG và file này) |
| 2 | `paypal` / `donate` | ✅ chỉ còn whitelist domain của bộ quét (ngoài lịch sử CHANGELOG và file này) |
| 2 | So sánh version | ✅ mọi chỗ dùng `version_compare`; nâng từ 2.5.121 lên 2.6.0 vẫn chạy migration 2.5.122 → 2.5.135 |
| 3 | Thử cập nhật trên staging từ 2.5.121 và 2.5.135 | ⏳ cần chủ repo làm (xem checklist dưới) |
| 4 | Mở từng trang admin, xem console JS | ⏳ cần làm trên staging |

### Checklist staging (bắt buộc trước khi phát hành)

Thử **cả hai** đường: 2.5.121 → 2.6.0 (4 site đang ở bản này) và 2.5.135 → 2.6.0.

- [ ] Build ZIP thử đúng cấu trúc `adsdefender/` (như bước 4 của `release.sh`), đưa lên chỗ tạm
- [ ] Trên staging, trỏ nguồn update sang JSON tạm (sửa tạm `ADSDEFENDER_UPDATE_URL` trên staging,
      hoặc filter `pre_http_request`), xoá transient `adsdefender_update_info`
- [ ] Cho tự cập nhật (Dashboard → Cập nhật, hoặc `wp plugin update adsdefender`)
- [ ] `wp plugin list`: chỉ **1** plugin `adsdefender`, title CanhClick, `active`, version 2.6.0
- [ ] `wp option get adsdefender_settings` giống trước khi cập nhật (API URL, site ID, secret, module)
- [ ] `wp option get adsdefender_manual_ips`, `adsdefender_modules`, `adsdefender_telegram` còn nguyên
- [ ] `wp db query "SHOW TABLES LIKE '%adsdefender%'"` đủ bảng, số dòng không đổi
- [ ] Bấm "Sync ngay" → `wp option get adsdefender_last_error` rỗng, `adsdefender_last_sync` mới
- [ ] Trang chặn 403 hoạt động (thêm IP test vào chặn thủ công); `.htaccess` không có khối `AdsDefender-SystemTweaks` bị nhân đôi
- [ ] `wp cron event list | grep adsdefender`: đủ cron, không có cron mồ côi
- [ ] Mở mọi trang admin của plugin: không lỗi PHP (`debug.log`), không lỗi console, không còn chữ AdsDefender
- [ ] Gửi Telegram thử: tin nhắn ghi CanhClick

## 7. Ngoài phạm vi (chỉ ghi chú)

- Cách xác thực với Matomo (tham số `i_am_super_user`) sẽ chuyển sang token riêng cho từng site khi
  phía Matomo có định dạng mới. Đây là nhiệm vụ riêng, không sửa ở nhánh này.
- `REBRAND.md` đã được thêm vào danh sách loại khỏi ZIP trong `release.sh` (tài liệu nội bộ, không phải file plugin).
- Đổi định danh nội bộ (slug, bảng, option, REST, thư mục) sang `canhclick` cần kế hoạch migration riêng.
