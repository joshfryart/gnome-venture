#!/bin/bash
# Moves the made-up garden into an empty app again and again: a move must never be cut off by itself.
# Usage: moves.sh <apk> <made-up website backup.sql> <times> <out folder>
set -uo pipefail
APK=$1; SQL=$2; TIMES=$3; OUT=$4; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game.test; mkdir -p "$OUT"
. "$HERE/phone.sh"
adb install "$APK" || exit 1
for n in $(seq "$TIMES"); do
  echo "== move $n"; adb shell pm clear $PKG; adb push "$SQL" /sdcard/Download/made-up.sql >/dev/null
  adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90
  tap "Bring my garden from gnomeventure.ca"; tap "Pick the file"; sleep 2; tap "made-up.sql"; see "Which gnome is yours?"; tap "sprout"
  T=$SECONDS; see "Your garden moved in" 60 && echo "took $((SECONDS - T)) s"; [ $fail = 0 ] || break
done
adb emu kill >/dev/null 2>&1; exit $fail
