#!/bin/bash
# Moves the made-up garden into an empty app again and again. Android may close things at any time, so each time the whole app is
# killed halfway first (the half garden must be gone at the next start), then the page's own process is killed during the second try (the move must go on).
# Needs an APK built with -PwebsiteMove=true.
# Usage: moves.sh <apk> <made-up website backup.sql> <times> <out folder>
set -uo pipefail
APK=$1; SQL=$2; TIMES=$3; OUT=$4; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game.rework; mkdir -p "$OUT"
. "$HERE/phone.sh"
adb root; sleep 3; adb wait-for-device; adb install "$APK" || exit 1
kill_page() { P=$(adb shell ps -A -o PID,NAME | grep -E "webview.*sandboxed|sandboxed_process" | awk '{print $1}'); echo "page process: $P"; [ -n "$P" ] && adb shell kill -9 $P; }
move() { tap "Bring my garden from gnomeventure.ca"; tap "Pick the file"; sleep 2; tap "made-up.sql"; see "Which gnome is yours?"; tap "sprout"; }
for n in $(seq "$TIMES"); do
  echo "== move $n"; adb shell pm clear $PKG; adb push "$SQL" /sdcard/Download/made-up.sql >/dev/null
  adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90
  move; for _ in $(seq 200); do adb shell ls /data/data/$PKG/files/save/config.php >/dev/null 2>&1 && break; done
  adb shell am force-stop $PKG; adb shell ls -a /data/data/$PKG/files /data/data/$PKG/files/save | tr '\n' ' '; echo
  adb shell ls /data/data/$PKG/files/save-unfinished >/dev/null 2>&1 && ok "killed halfway" || echo "too late to kill, the move was over"
  if adb shell ls /data/data/$PKG/files/save-unfinished >/dev/null 2>&1; then
    adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity >/dev/null; see "Nothing is lost, please try again" 90; pic "$n-cut"
    adb shell ls /data/data/$PKG/files/save/config.php >/dev/null 2>&1 && bad "half a garden was left"
  else adb shell pm clear $PKG; adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90; fi
  move; kill_page; T=$SECONDS; see "Your garden moved in" 60 && echo "took $((SECONDS - T)) s"
  tap "Keep it"; sleep 6; pic "$n-moved"; kill_page; sleep 8; pic "$n-again"; adb logcat -d | grep "page's process ended" | tail -2
  adb exec-out uiautomator dump /dev/tty 2>/dev/null | grep -q "Bramble" && ok "the garden is back" || bad "no garden after the page's process ended"
  [ $fail = 0 ] || break
done
adb emu kill >/dev/null 2>&1; exit $fail
