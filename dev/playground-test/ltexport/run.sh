#!/usr/bin/env bash
# Thử xuất CSV Live Traffic trên WordPress thật (Playground). Kết quả: ltexport/out-php*/
#   dev/playground-test/ltexport/run.sh [8.3 7.4]
set -u
abs() { ( cd "$1" && { pwd -W 2>/dev/null || pwd; } ); }
DIR="$(abs "$(dirname "$0")")"
REPO="$(abs "$DIR/../../..")"
for PHPV in ${1:-8.3 7.4}; do
  OUT="$DIR/out-php$PHPV"; rm -rf "$OUT"; mkdir -p "$OUT"
  STEPS='{"step":"activatePlugin","pluginPath":"canhclick/canhclick.php"}'
  for SC in prep page all ip bots people noauth badnonce; do
    STEPS="$STEPS,{\"step\":\"runPHP\",\"code\":\"<?php \$GLOBALS['SC']='$SC'; require '/test/x.php';\"}"
  done
  echo "{\"steps\":[$STEPS]}" > "$OUT/bp.json"
  MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@latest run-blueprint --php="$PHPV" --wp=latest \
    --mount-dir "$REPO" /wordpress/wp-content/plugins/canhclick --mount-dir "$DIR" /test --mount-dir "$OUT" /out \
    --blueprint "$OUT/bp.json" 2>&1 | grep -vE "npm warn|lockWholeFile" | tail -3
done
python -X utf8 "$DIR/check.py"
