#!/bin/bash
# Installs the x86_64 test APK in a fresh emulator, plays through it, restarts it, and collects measurements.
# Usage: emulator.sh <apk> <out folder>
set -uo pipefail
APK=$1; OUT=$2; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game.test; mkdir -p "$OUT"
export ANDROID_AVD_HOME=$HOME/avd; mkdir -p "$ANDROID_AVD_HOME"
IMG="system-images;android-34;google_apis;x86_64"
yes | sdkmanager --licenses >/dev/null 2>&1; sdkmanager --install "$IMG" emulator platform-tools >/dev/null || exit 1
echo no | avdmanager create avd -n t -k "$IMG" -d pixel_6 --force >/dev/null || exit 1
printf 'hw.ramSize=4096\nhw.cpu.ncore=4\ndisk.dataPartition.size=6G\n' >> "$ANDROID_AVD_HOME/t.avd/config.ini" || exit 1
"$ANDROID_HOME/emulator/emulator" -avd t -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect -accel on >"$OUT/emulator.txt" 2>&1 &
timeout 300 adb wait-for-device shell 'while [ "$(getprop sys.boot_completed)" != 1 ]; do sleep 1; done' || { tail "$OUT/emulator.txt"; exit 1; }
adb shell settings put global window_animation_scale 0
adb logcat -c
time adb install "$APK" || exit 1
fail=0
open_app() {
  adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity | grep -E 'TotalTime|Error'
  for _ in $(seq 1 240); do S=$(adb shell cat /proc/net/unix | grep -oE 'webview_devtools_remote_[0-9]+' | tail -1); [ -n "$S" ] && break; sleep 0.5; done
  adb forward --remove-all; adb forward tcp:9222 localabstract:$S >/dev/null
}
open_app
( sleep 2; adb exec-out screencap -p > "$OUT/00-unpacking.png" ) &
ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT" || fail=1
adb shell dumpsys meminfo $PKG | grep -E 'TOTAL PSS|TOTAL RSS' ; adb shell ps -A -o PID,RSS,ARGS | grep -E 'libphp|gnomeventure'
adb shell run-as $PKG du -sm files/app files/save cache
echo "== close and reopen"; adb shell am force-stop $PKG; sleep 1
adb shell ps -A | grep -c libphp | sed 's/^/PHP left running after close: /'
open_app; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT" again || fail=1
echo "== airplane mode"; adb shell cmd connectivity airplane-mode enable; adb shell am force-stop $PKG; open_app; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/airplane" again || fail=1
echo "== install over it: the save stays"; adb install -r "$APK"; open_app; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/reinstalled" again || fail=1
adb shell am start -n $PKG/ca.gnomeventure.game.MainActivity -a ca.gnomeventure.game.SPEED >/dev/null; sleep 2; adb exec-out screencap -p > "$OUT/90-speed-report.png"
echo "== logs"; adb logcat -d -s GnomeVenture AndroidRuntime | tail -30
for f in files/save/php-log.txt files/save/data/error-log.txt; do adb shell "run-as $PKG cat $f 2>/dev/null" | head -40 | sed "s#^#$f: #"; done | tee "$OUT/php-errors.txt"
[ -s "$OUT/php-errors.txt" ] && fail=1
adb logcat -d > "$OUT/logcat.txt"; adb emu kill >/dev/null 2>&1
exit $fail
