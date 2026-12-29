#!/bin/bash
# Moves the made-up garden into an empty app again and again. Each time the page's own process is killed halfway, as Android may do: the app and the move must live on.
# Usage: moves.sh <apk> <made-up website backup.sql> <times> <out folder>
set -uo pipefail
APK=$1; SQL=$2; TIMES=$3; OUT=$4; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game.test; mkdir -p "$OUT"
. "$HERE/phone.sh"
adb root; sleep 3; adb wait-for-device; adb install "$APK" || exit 1
kill_page() { P=$(adb shell ps -A -o PID,NAME | grep -E "webview.*sandboxed|sandboxed_process" | awk '{print $1}'); echo "page process: $P"; [ -n "$P" ] && adb shell kill -9 $P; }
for n in $(seq "$TIMES"); do
  echo "== move $n"; adb shell pm clear $PKG; adb push "$SQL" /sdcard/Download/made-up.sql >/dev/null
  adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90
  tap "Bring my garden from gnomeventure.ca"; tap "Pick the file"; sleep 2; tap "made-up.sql"; see "Which gnome is yours?"; tap "sprout"
  kill_page; T=$SECONDS; see "Your garden moved in" 60 && echo "took $((SECONDS - T)) s"
  tap "Keep it"; sleep 6; pic "$n-moved"; kill_page; sleep 8; pic "$n-again"; adb logcat -d | grep "page's process ended" | tail -2
  adb exec-out uiautomator dump /dev/tty 2>/dev/null | grep -q "Fernhollow Patch" && ok "the garden is back" || bad "no garden after the page's process ended"
  [ $fail = 0 ] || break
done
adb emu kill >/dev/null 2>&1; exit $fail
