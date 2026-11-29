#!/bin/bash
# 2.9.82: the "New to you" leaf badge (stop perk Known at the Stalls). Writes game/assets/img/ico/ico-new-leaf.png (16x16) and
# ico-new-leaf-2x.png (32x32, nearest) from aseprite-source/v3/items/final/ico/ico-new-leaf.aseprite, with the Aseprite AppImage
# in aseprite-source/ (headless, extracted once to a temp dir, so no FUSE is needed).
#   tools/export_leaf.sh            export the PNGs from the .aseprite
#   tools/export_leaf.sh --redraw   redraw the .aseprite from ico-new-leaf.lua first (the pixel map lives in the Lua)
set -eu
ROOT=$(cd "$(dirname "$0")/.." && pwd)
SRC=$ROOT/aseprite-source/v3/items/final/ico
OUT=$ROOT/game/assets/img/ico
APP=${ASEPRITE:-}
if [ -z "$APP" ]; then
  X=${TMPDIR:-/tmp}/gv-aseprite
  if [ ! -x "$X/squashfs-root/AppRun" ]; then
    mkdir -p "$X"; cp "$ROOT/aseprite-source/Aseprite_1.3.18.6-x64.AppImage" "$X/a.AppImage"; chmod +x "$X/a.AppImage"
    (cd "$X" && ./a.AppImage --appimage-extract >/dev/null)
  fi
  APP=$X/squashfs-root/AppRun
fi
if [ "${1:-}" = "--redraw" ]; then
  "$APP" --batch --script-param out="$OUT" --script "$SRC/ico-new-leaf.lua"
else
  "$APP" --batch "$SRC/ico-new-leaf.aseprite" --save-as "$OUT/ico-new-leaf.png"
  "$APP" --batch "$SRC/ico-new-leaf.aseprite" --scale 2 --save-as "$OUT/ico-new-leaf-2x.png"
fi
python3 -c "
import sys
from PIL import Image
for f, n in ((sys.argv[1] + '/ico-new-leaf.png', 16), (sys.argv[1] + '/ico-new-leaf-2x.png', 32)):
    im = Image.open(f).convert('RGBA'); a = {p[3] for p in im.getdata()}
    assert im.size == (n, n) and a <= {0, 255}, (f, im.size, a)
    print(f, im.size, 'hard pixels ok')
" "$OUT" 2>/dev/null || ls -l "$OUT"/ico-new-leaf*.png
