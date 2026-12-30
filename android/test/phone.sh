# Starts a fresh emulated phone and gives the helpers to press and look. Sourced by emulator.sh, moves.sh and released.sh, which set PKG, OUT and HERE.
# A step that everything after it needs stops the whole run at once, and the end says in one line which step it was (also as an error on the run's page).
fail=0; STEP="starting the emulated phone"; FAILS=$(mktemp)
part() { STEP=$1; echo "== $1 ($((SECONDS / 60)) min $((SECONDS % 60)) s)"; }
stop() { bad "$1"; exit 1; }
at_end() {
  local code=$?; trap '' TERM; trap - EXIT
  kill -0 "${EMU:-0}" 2>/dev/null || { echo "NOTE the emulator program itself crashed"; touch "$OUT/emulator-died"; tail -30 "$OUT/emulator.txt"; }
  timeout 20 adb logcat -d > "$OUT/logcat.txt" 2>/dev/null; timeout 10 adb emu kill >/dev/null 2>&1
  [ -s "$FAILS" ] || [ $code = 0 ] || echo "at \"$STEP\": the script ended early, code $code" >> "$FAILS"
  echo; echo "== RESULT after $((SECONDS / 60)) min $((SECONDS % 60)) s: $([ -s "$FAILS" ] && echo "$(wc -l < "$FAILS") problem(s)" || echo "all good")"
  sed 's/^/::error::/' "$FAILS" | head -9; exit $([ -s "$FAILS" ] && echo 1 || echo $code)
}
trap at_end EXIT; trap 'trap "" TERM; echo "at \"$STEP\": out of time" >> "$FAILS"; exit 1' TERM   # the phone may be gone already, so ask it nothing
export ANDROID_AVD_HOME=$HOME/avd; mkdir -p "$ANDROID_AVD_HOME"
IMG="system-images;android-34;google_apis;x86_64"
yes | sdkmanager --licenses >/dev/null 2>&1; sdkmanager --install "$IMG" emulator platform-tools >/dev/null || exit 1
echo no | avdmanager create avd -n t -k "$IMG" -d pixel_6 --force >/dev/null || exit 1
printf 'hw.ramSize=4096\nhw.cpu.ncore=4\ndisk.dataPartition.size=6G\n' >> "$ANDROID_AVD_HOME/t.avd/config.ini" || exit 1
"$ANDROID_HOME/emulator/emulator" -avd t -no-window -no-audio -no-boot-anim -no-snapshot -gpu ${GV_GPU:-guest} -accel on >"$OUT/emulator.txt" 2>&1 & EMU=$!
timeout 300 adb wait-for-device shell 'while [ "$(getprop sys.boot_completed)" != 1 ]; do sleep 1; done' || { tail "$OUT/emulator.txt"; exit 1; }
# A fresh phone updates Google Play services within minutes, and Android then closes every app that has borrowed a font from it, web pages' process owners
# included (exit reason DEPENDENCY DIED, seen twice on 2026-12-29). moves.sh tests being closed halfway on purpose, so keep the accident out of every other step.
adb shell pm disable-user com.google.android.gms
# Android's own "Viewing full screen, Got it" note takes the keys and hides the app from uiautomator: say that it was read. Pop-up notes would lie over the pictures.
adb shell settings put secure immersive_mode_confirmations confirmed; adb shell settings put global heads_up_notifications_enabled 0
adb shell settings put global window_animation_scale 0
open_app() {
  adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity | grep -E 'TotalTime|Error'
  devtools
}
ok() { echo "ok   $1"; }
bad() { echo "FAIL $1"; echo "at \"$STEP\": $1" >> "$FAILS"; adb exec-out screencap -p > "$OUT/fail-$(date +%s).png"; [ $fail = 1 ] || why; fail=1; }
# turn 1 = held sideways, turn 0 = upright. The home screen never turns, so "held" looks once the app is in front, and turns again when Android missed it.
turn() { adb shell "settings put system accelerometer_rotation 0; settings put system user_rotation $1; cmd window user-rotation lock $1"; sleep 2; }
is_turned() { adb exec-out screencap -p | python3 -c 'import struct,sys; w, h = struct.unpack(">II", sys.stdin.buffer.read()[16:24]); sys.exit((w > h) != (sys.argv[1] == "1"))' "$1"; }
held() {
  for try in 1 2 3; do
    for _ in 1 2 3 4 5; do is_turned "$1" && { ok "the phone is held $([ "$1" = 1 ] && echo sideways || echo upright)"; return 0; }; sleep 1; done
    [ $try = 2 ] && { echo "NOTE Android did not turn the app by itself, forcing it"; adb shell cmd window fixed-to-user-rotation enabled; }
    turn $((1 - $1)); turn "$1"
  done
  stop "the phone does not turn"
}
# why the app went away: crashes, kills and "not responding" from the phone's own log, shown at the first failure
why() {
  adb logcat -d -b crash | tail -60
  adb logcat -d -b events -s am_crash am_anr am_kill am_proc_died am_low_memory wm_finish_activity wm_destroy_activity wm_set_resumed_activity am_proc_start | grep -iE 'gnome|webview|low_mem' | tail -40
  adb logcat -d -b main,system | grep -iE 'GnomeVenture|chromium|gnomeventure|lowmemorykiller|FATAL|phantom|RenderProcess' | grep -v nativeloader | tail -60
  adb shell dumpsys activity exit-info $PKG | head -40; adb shell cat /proc/meminfo | head -3
}
# look <text>: is it on the screen? Prints where. Android's full screen note is closed when it is in the way.
look() {
  adb exec-out uiautomator dump /dev/tty 2>/dev/null > "$OUT/ui.xml"; python3 "$HERE/ui.py" "$OUT/ui.xml" "$1" && return 0
  P=$(python3 "$HERE/ui.py" "$OUT/ui.xml" "Got it") && adb shell input tap $P; return 1
}
never() { stop "never saw \"$1\". On the screen: $(python3 "$HERE/ui.py" "$OUT/ui.xml" | cut -c1-300)"; }
# tap <text> [seconds]: waits for a button, row or file with that text and presses it. see <text> [seconds]: only waits. Both end the run when it never comes.
tap() { local t=$((SECONDS + ${2:-60})); while [ $SECONDS -lt $t ]; do P=$(look "$1") && { sleep 0.4; adb shell input tap $P; echo "pressed: $1"; sleep 1; return 0; }; sleep 1; done; never "$1"; }
see() { local t=$((SECONDS + ${2:-60})); while [ $SECONDS -lt $t ]; do look "$1" >/dev/null && { ok "shows: $1"; return 0; }; sleep 1; done; never "$1"; }
pic() { adb exec-out screencap -p > "$OUT/$1.png"; }
menu() { adb shell am start -n $PKG/ca.gnomeventure.game.MainActivity -a ca.gnomeventure.game.MENU >/dev/null; sleep 1; }
inside() { adb shell run-as $PKG "$@"; }
devtools() {
  S=; for _ in $(seq 60); do for P in $(adb shell pidof $PKG); do S=$(adb shell cat /proc/net/unix | grep -oE "webview_devtools_remote_$P\b" | tail -1); [ -n "$S" ] && break; done; [ -n "$S" ] && break; sleep 0.5; done   # by process: the test phone lets every app be looked into, the release build too
  [ -n "$S" ] || stop "the app shows no web page"
  adb forward --remove-all; adb forward tcp:9222 localabstract:$S >/dev/null
}
# play <folder> [again|start]: drive.mjs in the app. Its FAIL lines go into the result; when the game never opened the run ends.
play() {
  devtools; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$@" | tee "$OUT/play.txt"; local code=${PIPESTATUS[0]}
  [ "$code" = 0 ] || fail=1
  grep '^FAIL' "$OUT/play.txt" | sed "s#^FAIL #at \"$STEP\": #" | cut -c1-400 >> "$FAILS"
  [ "$code" -lt 2 ] || { [ "$code" = 3 ] || echo "at \"$STEP\": the page driver broke, see the log above" >> "$FAILS"; pic "fail-$SECONDS"; exit 1; }
}
