"""Thử "Chỉ đăng nhập từ Việt Nam" với Cloudflare WARP trên WordPress Playground, qua HTTP thật.
   python -X utf8 dev/playground-test/warp/run.py [8.3 7.4]   (PLUGIN_DIR=<thư mục> để thử bản khác)"""
import os, pathlib, subprocess, sys, time, urllib.error, urllib.request
H = pathlib.Path(__file__).resolve().parent
PLUGIN = os.environ.get("PLUGIN_DIR", str(H.parents[2]))
CF, W4, W6 = "162.158.10.1", "104.28.210.153", "2a09:bac5:d42f:25af::3c1:1c"
def cf(ip, cc, peer=CF): return {"X-T-Remote": peer, "CF-Connecting-IP": ip, "CF-IPCountry": cc}
CASES = [  # tên, header, đường dẫn, mã mong đợi
 ("WARP IPv4 ở VN", cf(W4, "VN"), "/rubi-admin", 200),
 ("WARP IPv6 ở VN", cf(W6, "VN"), "/rubi-admin", 200),
 ("WARP ở VN, LiteSpeed đổi REMOTE_ADDR", {**cf(W4, "VN", W4), "X-T-Peer": CF}, "/rubi-admin", 200),
 ("WARP ở Mỹ", cf(W4, "US"), "/rubi-admin", 404),
 ("WARP không có quốc gia", {"X-T-Remote": CF, "CF-Connecting-IP": W4}, "/rubi-admin", 404),
 ("Giả header: WARP gọi thẳng IP gốc", cf(W4, "VN", W4), "/rubi-admin", 404),
 ("Giả header: Proxy-Remote-Addr của khách", {**cf(W4, "VN", W4), "Proxy-Remote-Addr": CF}, "/rubi-admin", 404),
 ("Giả header: IP Mỹ gọi thẳng", cf(W4, "VN", "45.33.32.156"), "/rubi-admin", 404),
 ("IP Mỹ qua Cloudflare", cf("45.33.32.157", "US"), "/rubi-admin", 404),
 ("IP nhà mạng VN", cf("113.23.30.175", "VN"), "/rubi-admin", 200),
 ("WARP VN vào wp-login.php vẫn ẩn", cf(W4, "VN"), "/wp-login.php", 404),
 ("Chặn cả site: WARP VN", {**cf(W4, "VN"), "X-T-Geosite": "1"}, "/", 200),
 ("Chặn cả site: WARP Mỹ", {**cf(W4, "US"), "X-T-Geosite": "1"}, "/", 403),
]
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None
op = urllib.request.build_opener(NoRedir)
def get(base, path, hd):
    q = urllib.request.Request(base + path, headers={"User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/143.0.0.0 Safari/537.36", "Accept": "text/html", "Accept-Language": "vi", **hd})
    try: r = op.open(q, timeout=90)
    except urllib.error.HTTPError as e: r = e
    return r.status, r.read().decode("utf-8", "replace")
bad = 0
for n, php in enumerate(sys.argv[1:] or ["8.3", "7.4"]):
    port = int(os.environ.get("PORT", 9471)) + n; base = f"http://127.0.0.1:{port}"
    bp = H / f"bp-{port}.json"; bp.write_text('{"steps":[{"step":"activatePlugin","pluginPath":"canhclick/canhclick.php"}]}')
    log = open(H / f"server-{port}.log", "w", encoding="utf-8")
    p = subprocess.Popen(["npx.cmd" if os.name == "nt" else "npx", "-y", "@wp-playground/cli@latest", "server", f"--php={php}", "--wp=latest", f"--port={port}",
        "--mount-dir", PLUGIN, "/wordpress/wp-content/plugins/canhclick", "--mount-dir", str(H / "mu"), "/wordpress/wp-content/mu-plugins", "--blueprint", str(bp)], stdout=log, stderr=log)
    try:
        for _ in range(100):   # đang khởi động thì server trả 502
            try:
                if get(base, "/", {})[0] == 200: break
            except OSError: pass
            time.sleep(1)
        else: sys.exit(f"PHP {php}: server không khởi động được, xem server-{port}.log")
        for name, hd, path, want in CASES:
            code, body = get(base, path, hd)
            ok = code == want and (path != "/rubi-admin" or ('id="loginform"' in body) == (want == 200))
            bad += not ok
            print(f"PHP {php} {'ĐẠT ' if ok else 'HỎNG'} {code} (cần {want})  {name}")
    finally:
        if os.name == "nt": subprocess.run(["taskkill", "/T", "/F", "/PID", str(p.pid)], capture_output=True)
        else: p.terminate()
        log.close(); bp.unlink()
print("KẾT QUẢ:", "đạt hết" if not bad else f"{bad} ca hỏng"); sys.exit(bool(bad))
