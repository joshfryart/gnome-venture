# Starts a fresh emulated phone and gives the helpers to press and look. Sourced by emulator.sh and released.sh, which set PKG, OUT and HERE.
export ANDROID_AVD_HOME=$HOME/avd; mkdir -p "$ANDROID_AVD_HOME"
IMG="system-images;android-34;google_apis;x86_64"
yes | sdkmanager --licenses >/dev/null 2>&1; sdkmanager --install "$IMG" emulator platform-tools >/dev/null || exit 1
echo no | avdmanager create avd -n t -k "$IMG" -d pixel_6 --force >/dev/null || exit 1
printf 'hw.ramSize=4096\nhw.cpu.ncore=4\ndisk.dataPartition.size=6G\n' >> "$ANDROID_AVD_HOME/t.avd/config.ini" || exit 1
"$ANDROID_HOME/emulator/emulator" -avd t -no-window -no-audio -no-boot-anim -no-snapshot -gpu swiftshader_indirect -accel on >"$OUT/emulator.txt" 2>&1 &
timeout 300 adb wait-for-device shell 'while [ "$(getprop sys.boot_completed)" != 1 ]; do sleep 1; done' || { tail "$OUT/emulator.txt"; exit 1; }
# A fresh phone updates Google Play services within minutes, and Android then closes every app that has borrowed a font from it, web pages' process owners
# included (exit reason DEPENDENCY DIED, seen twice on 2026-12-29). moves.sh tests being closed halfway on purpose, so keep the accident out of every other step.
adb shell pm disable-user com.google.android.gms
fail=0
open_app() {
  adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity | grep -E 'TotalTime|Error'
  for _ in $(seq 1 240); do S=$(adb shell cat /proc/net/unix | grep -oE 'webview_devtools_remote_[0-9]+' | tail -1); [ -n "$S" ] && break; sleep 0.5; done
  adb forward --remove-all; adb forward tcp:9222 localabstract:$S >/dev/null
}
ok() { echo "ok   $1"; }
bad() { echo "FAIL $1"; adb exec-out screencap -p > "$OUT/fail-$(date +%s).png"; [ $fail = 1 ] || why; fail=1; }
# why the app went away: crashes, kills and "not responding" from the phone's own log, shown at the first failure
why() {
  adb logcat -d -b crash | tail -60
  adb logcat -d -b events -s am_crash am_anr am_kill am_proc_died am_low_memory wm_finish_activity wm_destroy_activity wm_set_resumed_activity am_proc_start | grep -iE 'gnome|webview|low_mem' | tail -40
  adb logcat -d -b main,system | grep -iE 'GnomeVenture|chromium|gnomeventure|lowmemorykiller|FATAL|phantom|RenderProcess' | tail -60
  adb shell dumpsys activity exit-info $PKG | head -40; adb shell cat /proc/meminfo | head -3
}
# tap <text>: waits for a button, row or file with that text on the screen and presses it (ui.py finds it in the screen's own description)
tap() { for _ in $(seq ${2:-40}); do adb exec-out uiautomator dump /dev/tty 2>/dev/null > "$OUT/ui.xml"; P=$(python3 "$HERE/ui.py" "$OUT/ui.xml" "$1") && { sleep 0.4; adb shell input tap $P; echo "pressed: $1"; sleep 1; return 0; }; sleep 1; done; bad "never saw: $1"; python3 "$HERE/ui.py" "$OUT/ui.xml"; return 1; }
see() { for _ in $(seq ${2:-40}); do adb exec-out uiautomator dump /dev/tty 2>/dev/null > "$OUT/ui.xml"; python3 "$HERE/ui.py" "$OUT/ui.xml" "$1" >/dev/null && { ok "shows: $1"; return 0; }; sleep 1; done; bad "never saw: $1"; python3 "$HERE/ui.py" "$OUT/ui.xml"; return 1; }
pic() { adb exec-out screencap -p > "$OUT/$1.png"; }
menu() { adb shell am start -n $PKG/ca.gnomeventure.game.MainActivity -a ca.gnomeventure.game.MENU >/dev/null; sleep 1; }
inside() { adb shell run-as $PKG "$@"; }
devtools() { for _ in $(seq 60); do S=$(adb shell cat /proc/net/unix | grep -oE 'webview_devtools_remote_[0-9]+' | tail -1); [ -n "$S" ] && break; sleep 0.5; done; adb forward --remove-all; adb forward tcp:9222 localabstract:$S >/dev/null; }
