# CanhClick — Changelog

```text
 1.2.1   SUA LO HONG "//xmlrpc.php"
         - "Disable /xmlrpc.php" bi lach bang 2 dau gach: //xmlrpc.php?rsd van tra XML,
           POST //xmlrpc.php van vao duoc XML-RPC (PHP hieu "//xmlrpc.php" la ten may,
           duong dan rong). Moi cho xet duong dan nay di qua 1 ham chung, gop "/" lap
         - Cung loi do: nhan dien bot POST //wp-login.php / //xmlrpc.php, mien tru geo,
           bo qua file tinh trong Live Traffic, URL an dang nhap dang //slug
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
