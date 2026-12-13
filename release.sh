#!/usr/bin/env bash
# Phát hành CanhClick.
#
#   ./release.sh               → phát hành CanhClick theo version trong canhclick.php
#   ./release.sh 1.0.1         → bump CanhClick lên version chỉ định rồi phát hành
#   ./release.sh --bridge      → phát hành bản chuyển tiếp AdsDefender (adsdefender.php, 2.6.0)
#   ./release.sh --build DIR   → chỉ đóng gói cả hai ZIP từ HEAD vào DIR, không commit /
#                                tag / push (dùng để thử trên staging)
#
# Hai gói từ cùng mã nguồn, khác file chính và thư mục:
#   canhclick-X.zip    → thư mục canhclick/,   file chính canhclick.php,   kênh canhclick-update.json
#   adsdefender-X.zip  → thư mục adsdefender/, file chính adsdefender.php, kênh adsdefender-update.json
# Mỗi gói bỏ file chính của gói kia (WordPress sẽ thấy hai plugin nếu có cả hai).
#
# THỨ TỰ (xem REBRAND.md): phát hành CanhClick trước → thử staging → mới phát hành
# --bridge. Push adsdefender-update.json lên main là 19 site cũ tự cập nhật ngay.

set -euo pipefail
export PYTHONUTF8=1   # Windows: tránh lỗi cp1252 khi Python in tiếng Việt / ký tự →
cd "$(dirname "$0")"

REPO="rubidev/adsdefender-wp-plugin"
BASE="https://github.com/${REPO}"

hdr_version()   { sed -nE 's/^ \* Version: +([0-9.]+).*/\1/p' "$1"; }
const_version() { sed -nE "s/^define\('ADSDEFENDER_VERSION', *'([0-9.]+)'\);.*/\1/p" "$1"; }

# build_zip <kind: canhclick|adsdefender> <git ref> <thư mục ra>  → in đường dẫn ZIP
build_zip() {
  local kind="$1" ref="$2" out="$3" other ver tmp zip
  if [ "$kind" = canhclick ]; then other=adsdefender.php; else other=canhclick.php; fi
  tmp=$(mktemp -d)
  mkdir -p "$tmp/$kind"
  git archive "$ref" | tar -x -C "$tmp/$kind"
  ver=$(const_version "$tmp/$kind/$kind.php")
  # Loại file chỉ phục vụ phát triển, và file chính của gói kia
  rm -f "$tmp/$kind/.gitignore" "$tmp/$kind/release.sh" "$tmp/$kind/CHANGELOG.md" \
        "$tmp/$kind/REBRAND.md" "$tmp/$kind/adsdefender-update.json" \
        "$tmp/$kind/canhclick-update.json" "$tmp/$kind/$other"
  rm -rf "$tmp/$kind/dev"   # nguồn luật dạng text — chính là thứ scanner bắt
  zip="$out/$kind-$ver.zip"
  python - "$tmp" "$kind" "$zip" <<'PYEOF'
import os, sys, zipfile
root, kind, dst = sys.argv[1:4]
with zipfile.ZipFile(dst, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for d, _, files in os.walk(os.path.join(root, kind)):
        for f in sorted(files):
            p = os.path.join(d, f)
            z.write(p, os.path.relpath(p, root).replace(os.sep, '/'))
z = zipfile.ZipFile(dst); n = z.namelist()
other = 'canhclick.php' if kind == 'adsdefender' else 'adsdefender.php'
assert all('\\' not in x for x in n), 'ZIP có backslash'
assert f'{kind}/{kind}.php' in n, 'thiếu file chính'
assert f'{kind}/{other}' not in n, 'lọt file chính của gói kia'
assert f'{kind}/includes/bootstrap.php' in n and f'{kind}/includes/migrate.php' in n
assert f'{kind}/includes/firewall-rules.dat' in n, 'thiếu bộ luật Firewall'
assert not any(x.startswith(f'{kind}/dev/') for x in n), 'dev/ lọt vào ZIP'
assert z.testzip() is None, 'ZIP hỏng'
PYEOF
  rm -rf "$tmp"
  echo "$zip"
}

# write_json <file> <version> <tag> <zip name> <changelog>
write_json() {
  python - "$@" <<'PYEOF'
import io, json, sys
out, ver, tag, zipname, log = sys.argv[1:6]
base = "https://github.com/rubidev/adsdefender-wp-plugin"
data = {
  "version": ver,
  "download_url": "%s/releases/download/%s/%s" % (base, tag, zipname),
  "details_url":  "%s/releases/tag/%s" % (base, tag),
  "requires": "5.6", "tested": "6.8", "requires_php": "7.4",
  "changelog": log,
}
io.open(out, 'w', encoding='utf-8').write(json.dumps(data, ensure_ascii=False, indent=2) + '\n')
PYEOF
}

changelog_head() {   # 16 dòng đầu của khối ```text đầu tiên trong CHANGELOG.md
  python - <<'PYEOF'
import io, re
src = io.open('CHANGELOG.md', encoding='utf-8').read()
m = re.search(r'```text\n(.*?)\n```', src, re.S)
lines = [l.rstrip() for l in (m.group(1).split('\n') if m else []) if l.strip()][:16]
print('\n'.join(lines))
PYEOF
}

# ── Chỉ đóng gói ─────────────────────────────────────────────────────────────
if [ "${1:-}" = "--build" ]; then
  OUT="${2:?Thiếu thư mục ra: ./release.sh --build DIR}"
  mkdir -p "$OUT"
  python dev/build-rules.py
  git diff --quiet includes/firewall-rules.dat || { echo "firewall-rules.dat đổi sau khi build luật — commit trước"; exit 1; }
  build_zip canhclick   HEAD "$OUT"
  build_zip adsdefender HEAD "$OUT"
  exit 0
fi

# ── Chọn gói phát hành ───────────────────────────────────────────────────────
if [ "${1:-}" = "--bridge" ]; then
  KIND=adsdefender; MAIN=adsdefender.php; JSON=adsdefender-update.json; TAGPFX="v"
  echo "⚠️  Phát hành bản chuyển tiếp: 19 site cũ sẽ tự cập nhật rồi chuyển sang CanhClick."
  python - <<'PYEOF'
import json, sys, urllib.request
u = "https://raw.githubusercontent.com/rubidev/adsdefender-wp-plugin/main/canhclick-update.json"
try:
    d = json.load(urllib.request.urlopen(u, timeout=15))
    assert d.get("download_url")
    print("   canhclick-update.json đang trỏ tới CanhClick", d["version"])
except Exception as e:
    sys.exit("Chưa có CanhClick trên main (%s) — phát hành CanhClick trước" % e)
PYEOF
  read -r -p "   Đã thử trên staging và muốn phát hành? Gõ YES: " ans
  [ "$ans" = "YES" ] || { echo "Huỷ."; exit 1; }
else
  KIND=canhclick; MAIN=canhclick.php; JSON=canhclick-update.json; TAGPFX="canhclick-v"
  if [ $# -ge 1 ]; then
    NEW="$1"
    echo "$NEW" | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$' || { echo "Version không hợp lệ: $NEW"; exit 1; }
    sed -i -E "s/^( \* Version:      ).*/\1${NEW}/" "$MAIN"
    sed -i -E "s/(define\('ADSDEFENDER_VERSION', *')[0-9.]+('\);)/\1${NEW}\2/" "$MAIN"
    echo "Đã bump lên $NEW"
  fi
fi

VER=$(const_version "$MAIN")
[ -n "$VER" ] || { echo "Không đọc được version trong $MAIN"; exit 1; }
HDR=$(hdr_version "$MAIN")
[ "$HDR" = "$VER" ] || { echo "Lệch version $MAIN: header=$HDR hằng=$VER"; exit 1; }
TAG="${TAGPFX}${VER}"
ZIPNAME="${KIND}-${VER}.zip"
git rev-parse "$TAG" >/dev/null 2>&1 && { echo "Tag $TAG đã tồn tại"; exit 1; }
echo "→ Phát hành $TAG"

if [ "$KIND" = canhclick ]; then
  LOG=$(changelog_head)
else
  LOG=" ${VER}   BAN CHUYEN TIEP: TU CHUYEN SANG CANHCLICK 1.0
         - Doi thuong hieu thanh CanhClick; bo donate; khong thay doi du lieu hay cai dat
         - Tu tai va cai plugin CanhClick (thu muc canhclick/), chuyen plugin dang bat sang
           CanhClick roi xoa thu muc adsdefender/. Loi thi van chay ban nay, thu lai sau"
fi
write_json "$JSON" "$VER" "$TAG" "$ZIPNAME" "$LOG"

python dev/build-rules.py   # mã hoá bộ luật Firewall (dev/firewall-rules.json → includes/*.dat)

git add -A
git diff --cached --quiet || git commit -m "Phát hành CanhClick ${TAG}"
git tag -a "$TAG" -m "CanhClick ${TAG}"

BUILD=$(mktemp -d)
ZIP=$(build_zip "$KIND" "$TAG" "$BUILD")
echo "   ZIP OK: $ZIP"

git push origin main
git push origin "$TAG"
gh release create "$TAG" "$ZIP" --repo "$REPO" \
   --title "CanhClick ${TAG}" \
   --notes "Xem changelog trong ${JSON}."

rm -rf "$BUILD"
echo "✅ Xong $TAG — site đọc ${JSON} sẽ nhận bản mới trong ~1 giờ (cache transient)."
