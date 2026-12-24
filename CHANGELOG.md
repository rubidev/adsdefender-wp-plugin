# CanhClick — Changelog

```text
 1.3.6   DANG NHAP DUOC KHI BAT CLOUDFLARE WARP (1.1.1.1) O VIET NAM
         - Sua "Chi dang nhap tu Viet Nam" va "Chan IP nuoc ngoai" chan nham nguoi o Viet Nam
           dang bat WARP (trang dang nhap an bao 404). IP WARP nay xet theo quoc gia Cloudflare
           bao: VN thi cho qua, nuoc khac van chan
         - Chi tin quoc gia khi ket noi that su den tu Cloudflare
 1.3.5   TU KHOA & CHUYEN DOI LIVE TRAFFIC CHINH XAC HON
         - Sua "Tu khoa" hien URL trang dich khi khach bam ket qua trong ung dung Google
           (link google.com/url?q=...). Xoa cac tu khoa dang URL da ghi
         - Bam goi / Zalo / Messenger... cung kenh, cung so trong 30 phut tinh 1 chuyen doi
           (truoc 60 giay). Goi va Zalo van la 2 chuyen doi rieng; form / don hang giu 60 giay
         - Khong anh huong chan click ao
 1.3.4   NHAN BOT THEO VI TRI IP: DATACENTER, NGOAI VUNG KHACH HANG, PROXY
         - Cai dat moi Live Traffic → "Khach hang o": chon Viet Nam thi IP nuoc khac va IP
           proxy / VPN duoc gan Bot (bot proxy nha dan nuoc ngoai). Chi la nhan, khong chan IP,
           khong tinh click ao. Mac dinh: moi quoc gia
         - Sua nhan ca cac luot cu: khi cap nhat quet lai toan bo log; cron xet lai 24 gio
           (truoc chi 35 phut); doi quoc gia khach hang thi xet lai ngay
         - Bang Live Traffic doi nhan thanh Bot ngay khi tra ra datacenter / ngoai vung /
           proxy, khong can tai lai trang
 1.3.3   BAT CRAWLER QUAY LAI THEO DOT NHO
         - Nho bot 24 gio: cung IP + trinh duyet da bi gan bot theo hanh vi (quet nhanh, do
           file, 404, RSS) thi cac luot quay lai trong 24 gio van la bot
         - Bo sung ASN datacenter: Google Cloud AS43515, AWS, DigitalOcean, Scaleway, LeaseWeb,
           IBM, GoDaddy, Hostinger, IONOS...; nhan them theo ten nha mang (hosting, server, VPS...)
         - Ap dung cho ca IP da tra vi tri truoc day (cache 30 ngay); cron gan lai luot cu
 1.3.2   LIVE TRAFFIC PHAN BIET BOT / KHACH CHINH XAC HON
         - Tai truoc (Chrome qua proxy Google, WordPress speculative loading) thanh loai
           "Tai truoc": khong tinh la khach, luot vao, nguon Google, chien dich. Khi khach
           that mo trang, trinh duyet bao ve → ghi luot xem voi IP that
         - Xet hanh vi theo IP (10 phut), gan lai ca cac luot truoc: >= 10 trang/phut cung
           trinh duyet; >= 5 trinh duyet / IP; >= 5 loi 404; do file (.php la, .env, .git,
           backup...); doc RSS / feed
         - Trinh duyet qua cu (Chrome < 90, Firefox < 80) → bot
         - IP trung tam du lieu / cloud (AWS, Google Cloud, Azure...) → bot, theo du lieu vi
           tri IP; cron tra dan IP moi (toi da 15 / 30 phut). Bo qua Cloudflare WARP, iCloud
           Private Relay
         - Do file 3 lan / 10 phut → khoa IP (khi bat phat hien quet 404), khong cho du 20 lan
         - Mot IP nhieu trinh duyet chi gan nhan, khong tinh click ao (IP nha mang dung chung)
 1.3.1   XUAT CSV LIVE TRAFFIC
         - Nut "Xuat CSV 24h" tren thanh loc Live Traffic: tai moi request 24 gio qua (tung
           dong, khong gop), theo dung bo loc dang chon (tab, loai khach, nguon, IP, tu khoa...)
         - Cot: thoi gian, IP, loai khach, nguon, chien dich, tu khoa, kieu khop, URL, ma,
           referer, User-Agent, Matomo visitor ID, click ao, gclid dang ngo, chuyen doi, tham so QC
         - Mo dung tieng Viet trong Excel (BOM UTF-8), chong chen cong thuc; doc theo lo
 1.3.0   SAP XEP LAI MENU QUAN TRI
         - Chong Click Fraud → "Chong click ao": Nhat ky chan · Chan thu cong · Whitelist ·
           Quy tac tu dong · Nhom site · Kiem tra. Mac dinh mo Nhat ky chan
         - Tab moi "Quy tac tu dong": bat chan IP, tu phat hien click ao (truoc nam o Live
           Traffic), lockout & ban tu dong (truoc nam o Ket noi)
         - Cai dat chung → "Cai dat": Ket noi CanhClick (truoc o Chong Click Fraud) · IP khach &
           May chu (Cloudflare / proxy, web server, AbuseIPDB, vi tri IP) · Trang chan (them
           Hanh dong khi chan) · Telegram · Phan quyen · Module · Cap nhat
         - Bao mat: gop Quet ma doc + Theo doi file → "Quet & Giam sat"; gop Security Events +
           Admin Log → "Nhat ky" (tab con). Nhan tieng Viet: May chu & WordPress, Danh sach IP xau
         - Marketing: Thanh lien he, Popup & Form, Nguon khach (UTM), Script & Tracking
         - Link cu (bookmark, Telegram, thong bao) van mo dung cho moi; cai dat giu nguyen
 1.2.1   VA 3 LO HONG BI LACH
         - "Disable /xmlrpc.php" bi lach: //xmlrpc.php, /./xmlrpc.php, /wp-content/../xmlrpc.php,
           /xmlrpc.php/x van tra XML va vao duoc XML-RPC. Nay xet file PHP dang chay
           (XMLRPC_REQUEST, SCRIPT_FILENAME), khong suy tu URL
         - IP bi chan van vao duoc site neu URL chua "/adsdefender-blocked" o bat ky dau
           (vd /?x=/adsdefender-blocked). Bo ngoai le cu nay (trang chan da hien tai cho
           tu 2.5.122, khong con chuyen huong)
         - Rate limit coi "/wp-login.php?x=a.png", "/xmlrpc.php/a.png" la file tinh → khong dem.
           Nay chi xet duong dan (khong xet query) va chi khi WordPress chay qua index.php
         - Ham chung adsdefender_request_path(): gop "/" lap, giai /./ va /../ — dung cho
           nhan dien bot dang nhap, mien tru geo, Live Traffic, URL an dang nhap, Contact bar
 1.2.0   TU LAY TOKEN CANHCLICK, KHONG CAN DAN TAY
         - Plugin tu xac minh ten mien voi track.saigon.pro va lay Token CanhClick + Site ID:
           luc kich hoat, lan dau chay ban nay, va trong cron dong bo khi chua co token
         - May chu doi token (tra 403) → tu lay lai 1 lan roi dong bo lai
         - Lay duoc token thi bo Secret Key (khoa chung cu); TrackSG ID dong bo theo Site ID
         - Nut "Lay token tu dong" o Chong Click Fraud → Ket noi; hien trang thai token (tu
           dong / dan tay), lan lay gan nhat, loi gan nhat kem giai thich
         - Loi thi cho 15 phut → 1 gio → 6 gio → 24 gio. Site localhost / IP / khong HTTPS
           khong goi may chu, chi bao huong dan dan token tay
         - Firewall / rate limit / chan IP cua plugin khong chan may chu xac minh
           (IP 103.209.35.134) khi dang lay token
         - Lay token that bai ma con Secret Key thi van dong bo bang Secret Key nhu 1.1.0
 1.1.0   TOKEN CANHCLICK RIENG CHO TUNG SITE
         - Them o "Token CanhClick" (Chong Click Fraud → Ket noi): token rieng cua site do
           saigon.pro cap. Co token thi plugin chi gui token khi dong bo, khong gui Secret Key
         - Chua co token thi van chay bang Secret Key nhu 1.0.0
         - "Tu dong phat hien" Site ID dung token: dien luon site cua token
         - Token sai / cua site khac: bao "Token CanhClick khong hop le" o dau trang quan
           tri, GIU NGUYEN danh sach IP dang chan
         - Dung token thi them / xoa nhom site (Cross-site) do saigon.pro thuc hien
         - Nhat ky quan tri khong con ghi Token / Secret Key khi doi cai dat
 1.0.0   CANHCLICK 1.0 — PHIEN BAN DAU TIEN
         - Doi ten tu AdsDefender thanh CanhClick, plugin nam o thu muc moi canhclick/
         - Bo donate
         - Site dang dung AdsDefender tu cap nhat len ban chuyen tiep 2.6.0, ban nay tu cai
           CanhClick roi chuyen sang: giu nguyen cai dat, du lieu, lich dong bo Matomo
         - Trang chan ghi "Website duoc bao ve boi CanhClick" (tat duoc o Cai dat chung →
           Trang chan). Trang 404 cua An trang dang nhap khong ghi ten
         - Tinh nang ke thua AdsDefender 2.5.135 (lich su: dev/CHANGELOG-adsdefender.md)
```
