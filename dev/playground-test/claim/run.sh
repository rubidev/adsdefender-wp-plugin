#!/usr/bin/env bash
# Thử CanhClick ≥ 1.2.0 (tự lấy Token CanhClick) trên WordPress thật (Playground, SQLite).
# track.saigon.pro được giả lập trong claim/mock.php (claimSiteToken đọc challenge qua REST route
# của chính site) — không gọi máy chủ thật.
#   dev/playground-test/claim/run.sh        → PHP 8.3 và 7.4
#   dev/playground-test/claim/run.sh 8.3    → một bản PHP
# Cần Node ≥ 24 và gh. Kết quả: claim/out-php*/results.jsonl
set -u
abs() { ( cd "$1" && { pwd -W 2>/dev/null || pwd; } ); }
DIR="$(abs "$(dirname "$0")")"
HERE="$(abs "$DIR/..")"
REPO="$(cd "$HERE/../.." && pwd)"
BUILD="$DIR/build"

rm -rf "$BUILD"; mkdir -p "$BUILD"
( cd "$REPO" && ./release.sh --build "$BUILD" >/dev/null ) || { echo "build lỗi (commit thay đổi trước)"; exit 1; }
gh release download canhclick-v1.1.0 -R rubidev/adsdefender-wp-plugin -p canhclick-1.1.0.zip -D "$BUILD" || exit 1

STEPS="claim/c1_install claim/c2_update claim/c3_firstrun claim/c4a_pending claim/c4b_route_pending claim/c4c_other_url_pending
       claim/c4e_pretty_route_pending claim/c4f_verifier_ip_other_url claim/c4d_clear claim/c4g_route_idle claim/c5_rotate
       claim/c6_fail claim/c7_env claim/c8_button step6_pages claim/c9_end"
for PHPV in ${1:-8.3 7.4}; do
  rm -rf "$HERE/out"; mkdir -p "$HERE/out"
  steps='{"step":"runPHP","code":"<?php @mkdir(\"/wordpress/wp-content/mu-plugins\"); copy(\"/test/claim/mock.php\",\"/wordpress/wp-content/mu-plugins/mock.php\");"}'
  for s in $STEPS; do steps="$steps,{\"step\":\"runPHP\",\"code\":\"<?php define(\\\"T_OLD\\\",\\\"1.1.0\\\"); require \\\"/test/$s.php\\\";\"}"; done
  echo "{\"steps\":[$steps]}" > "$HERE/out/bp.json"
  MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@latest run-blueprint --php="$PHPV" --wp=latest \
    --mount-dir "$HERE" /test --mount-dir "$BUILD" /test/build --blueprint "$HERE/out/bp.json" 2>&1 \
    | grep -vE "npm warn|lockWholeFile" | tail -5
  rm -rf "$DIR/out-php$PHPV"; mv "$HERE/out" "$DIR/out-php$PHPV"
done
python -X utf8 "$DIR/check.py"
