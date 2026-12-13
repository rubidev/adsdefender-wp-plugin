#!/usr/bin/env bash
# Thử trọn đường nâng cấp trên WordPress thật (WordPress Playground, SQLite, mọi request ra
# ngoài bị giả lập bởi mock.php — không gọi GitHub / Matomo thật).
#
#   dev/playground-test/run.sh            → 4 tổ hợp PHP 8.3 / 7.4 × từ 2.5.135 / 2.5.121 + đường lỗi
#   dev/playground-test/run.sh 8.3 2.5.135 → một tổ hợp
# Cần Node ≥ 24. Kết quả: dev/playground-test/out-*/results.jsonl, tổng hợp bằng check.py.
# Lưu ý: 2.5.121 không chạy được trên PHP 7.4 (match() trong admin/menu.php) — tổ hợp đó sẽ FATAL ở bước cài.
set -u
abs() { ( cd "$1" && { pwd -W 2>/dev/null || pwd; } ); }   # Git Bash cần đường dẫn Windows cho npx
HERE="$(abs "$(dirname "$0")")"
REPO="$(cd "$HERE/../.." && pwd)"
BUILD="$HERE/build"


prepare() {
  rm -rf "$BUILD"; mkdir -p "$BUILD"
  ( cd "$REPO" && ./release.sh --build "$BUILD" >/dev/null ) || { echo "build lỗi (commit thay đổi trước)"; exit 1; }
  for v in 2.5.121 2.5.135; do ( cd "$REPO" && git archive --format=zip --prefix=adsdefender/ -o "$BUILD/old-$v.zip" "v$v" ); done
}

one() {   # one <php> <old> <tên> <các bước...>
  local PHPV="$1" OLD="$2" NAME="$3"; shift 3
  rm -rf "$HERE/out"; mkdir -p "$HERE/out"
  [ "$NAME" = fail ] && touch "$HERE/out/cc404"
  local steps='{"step":"runPHP","code":"<?php @mkdir(\"/wordpress/wp-content/mu-plugins\"); copy(\"/test/mock.php\",\"/wordpress/wp-content/mu-plugins/mock.php\");"}'
  for s in "$@"; do steps="$steps,{\"step\":\"runPHP\",\"code\":\"<?php define(\\\"T_OLD\\\",\\\"$OLD\\\"); require \\\"/test/$s.php\\\";\"}"; done
  echo "{\"steps\":[$steps]}" > "$HERE/out/bp.json"
  MSYS_NO_PATHCONV=1 npx -y @wp-playground/cli@latest run-blueprint --php="$PHPV" --wp=latest \
    --mount-dir "$HERE" /test --mount-dir "$BUILD" /test/build --blueprint "$HERE/out/bp.json" 2>&1 \
    | grep -vE "npm warn|lockWholeFile" | tail -5
  rm -rf "$HERE/out-$NAME"; mv "$HERE/out" "$HERE/out-$NAME"
}

ALL="step1_install step2_update step3_bridge step4_cron step5_canhclick step6_pages"
prepare
if [ $# -eq 2 ]; then
  one "$1" "$2" "php$1-from$2" $ALL
else
  for c in "8.3 2.5.135" "8.3 2.5.121" "7.4 2.5.135"; do set -- $c; one "$1" "$2" "php$1-from$2" $ALL; done
  one 8.3 2.5.135 fail step1_install step2_update step3_bridge step4_cron step4b_failcheck
fi
python -X utf8 "$HERE/check.py"
