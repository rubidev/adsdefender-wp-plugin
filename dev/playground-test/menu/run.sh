#!/usr/bin/env bash
# Thử menu 1.3.0 trên WordPress thật (Playground): mỗi tab có form → ô khớp mục, lưu lại không
# mất cài đặt, ô dời chỗ lưu được, link cũ, tab con. Kết quả: menu/out-php*/menu.json
#   dev/playground-test/menu/run.sh [8.3 7.4]
set -u
abs() { ( cd "$1" && { pwd -W 2>/dev/null || pwd; } ); }
DIR="$(abs "$(dirname "$0")")"
REPO="$(abs "$DIR/../../..")"
for PHPV in ${1:-8.3 7.4}; do
  OUT="$DIR/out-php$PHPV"; rm -rf "$OUT"; mkdir -p "$OUT"
  cat > "$OUT/bp.json" <<JSON
{"steps":[{"step":"activatePlugin","pluginPath":"canhclick/canhclick.php"},
 {"step":"runPHP","code":"<?php require '/test/m1.php';"}]}
JSON
  MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@latest run-blueprint --php="$PHPV" --wp=latest \
    --mount-dir "$REPO" /wordpress/wp-content/plugins/canhclick --mount-dir "$DIR" /test --mount-dir "$OUT" /out \
    --blueprint "$OUT/bp.json" 2>&1 | grep -vE "npm warn|lockWholeFile" | tail -3
done
python -X utf8 "$DIR/check.py"
