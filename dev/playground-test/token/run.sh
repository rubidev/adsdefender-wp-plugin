#!/usr/bin/env bash
# Thử CanhClick 1.1.0 (token riêng của site) trên WordPress thật (Playground, SQLite).
# Máy chủ Matomo được giả lập theo đặc tả site_token trong token/mock.php — không gọi máy chủ thật.
#
#   dev/playground-test/token/run.sh          → PHP 8.3 và 7.4
#   dev/playground-test/token/run.sh 8.3      → một bản PHP
# Cần Node ≥ 24 và gh (tải gói canhclick-1.0.0.zip đã phát hành). Kết quả: token/out-php*/results.jsonl
set -u
abs() { ( cd "$1" && { pwd -W 2>/dev/null || pwd; } ); }   # Git Bash cần đường dẫn Windows cho npx
TOK="$(abs "$(dirname "$0")")"
HERE="$(abs "$TOK/..")"
REPO="$(cd "$HERE/../.." && pwd)"
BUILD="$TOK/build"

rm -rf "$BUILD"; mkdir -p "$BUILD"
( cd "$REPO" && ./release.sh --build "$BUILD" >/dev/null ) || { echo "build lỗi (commit thay đổi trước)"; exit 1; }
gh release download canhclick-v1.0.0 -R rubidev/adsdefender-wp-plugin -p canhclick-1.0.0.zip -D "$BUILD" || exit 1

STEPS="token/t1_install token/t2_update token/t3_notoken token/t4_token token/t5_badtoken step6_pages token/t7_back"
for PHPV in ${1:-8.3 7.4}; do
  rm -rf "$HERE/out"; mkdir -p "$HERE/out"
  steps='{"step":"runPHP","code":"<?php @mkdir(\"/wordpress/wp-content/mu-plugins\"); copy(\"/test/token/mock.php\",\"/wordpress/wp-content/mu-plugins/mock.php\");"}'
  for s in $STEPS; do steps="$steps,{\"step\":\"runPHP\",\"code\":\"<?php define(\\\"T_OLD\\\",\\\"1.0.0\\\"); require \\\"/test/$s.php\\\";\"}"; done
  echo "{\"steps\":[$steps]}" > "$HERE/out/bp.json"
  MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@latest run-blueprint --php="$PHPV" --wp=latest \
    --mount-dir "$HERE" /test --mount-dir "$BUILD" /test/build --blueprint "$HERE/out/bp.json" 2>&1 \
    | grep -vE "npm warn|lockWholeFile" | tail -5
  rm -rf "$TOK/out-php$PHPV"; mv "$HERE/out" "$TOK/out-php$PHPV"
done
python -X utf8 "$TOK/check.py"
