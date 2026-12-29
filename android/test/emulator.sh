#!/bin/bash
# Installs the x86_64 test APK in a fresh emulator, plays through it, restarts it, and collects measurements.
# Usage: emulator.sh <apk> <newer apk> <release apk> <made-up website backup.sql> <out folder>
set -uo pipefail
APK=$1; NEWER=$2; RELEASE=$3; SQL=$4; OUT=$5; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game.test; mkdir -p "$OUT"
. "$HERE/phone.sh"
adb shell settings put global window_animation_scale 0
adb logcat -c
time adb install "$APK" || exit 1

echo "== first start: bring a garden over from the website's backup"
adb push "$SQL" /sdcard/Download/made-up.sql >/dev/null
open_app; ( sleep 2; pic 00-unpacking ) &
see "Plant a new garden" 90; pic 01-first-start
tap "Bring my garden from gnomeventure.ca"; pic 02-steps; tap "Pick the file"; sleep 2; pic 03-picker; tap "made-up.sql"
see "Which gnome is yours?"; pic 04-accounts; tap "sprout"
see "Your garden moved in" 120; pic 05-moved; tap "Delete the file"
sleep 1; adb shell ls /sdcard/Download/ | grep -q made-up.sql && bad "the download is still there" || ok "the download is deleted"
inside ls files cache | grep -qE 'live.sql|save-old|save-gone' && bad "leftovers" || ok "no leftovers"
devtools; GARDEN="Fernhollow Patch" ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/moved" again || fail=1

echo "== backup"
menu; pic 06-menu; tap "Save a backup"; sleep 2; pic 07-save-picker; tap "SAVE"; see "Backup saved"; tap "OK"
Z=$(adb shell ls /sdcard/Download/ | grep 'Gnome Venture backup' | tr -d '\r'); adb pull "/sdcard/Download/$Z" "$OUT/backup.zip" >/dev/null; unzip -l "$OUT/backup.zip" | tail -8

echo "== a new garden, played"
adb shell pm clear $PKG; open_app; tap "Plant a new garden" 90
devtools; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT" || fail=1

echo "== a broken backup changes nothing"
head -c 300000 "$OUT/backup.zip" > "$OUT/broken.zip"; adb push "$OUT/broken.zip" /sdcard/Download/broken.zip >/dev/null; rm "$OUT/broken.zip"
menu; tap "Open a backup"; sleep 1; tap "broken.zip"; tap "Yes, go on"; see "Opening the backup did not work"; tap "OK"; sleep 3
devtools; GARDEN="Test Patch" ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/broken" again || fail=1

echo "== open the backup over it"
menu; tap "Open a backup"; sleep 1; tap "$Z"; tap "Yes, go on"; see "Welcome back" 90; pic 08-restored; tap "OK"
devtools; GARDEN="Fernhollow Patch" ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/restored" again || fail=1

echo "== back to the earlier save"
menu; tap "Earlier saves on this phone"; pic 09-earlier; tap "before opening a backup"; tap "Yes, go on"; see "Welcome back" 90; tap "OK"
devtools; GARDEN="Test Patch" ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/earlier" again || fail=1

echo "== a change of save that is cut off is undone at the next start"
adb shell am force-stop $PKG; inside sh -c "'mv files/save files/save-old; mkdir -p files/save/data; echo half > files/save/data/game.sqlite'"
open_app; see "Your garden is as it was" 90; tap "OK"; GARDEN="Test Patch" ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/cutoff" again || fail=1

adb shell dumpsys meminfo $PKG | grep -E 'TOTAL PSS|TOTAL RSS' ; adb shell ps -A -o PID,RSS,ARGS | grep -E 'libphp|gnomeventure'
inside du -sm files/app files/save files/backups cache
echo "== close and reopen"; adb shell am force-stop $PKG; sleep 1
adb shell ps -A | grep -c libphp | sed 's/^/PHP left running after close: /'
open_app; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT" again || fail=1
echo "== airplane mode"; adb shell cmd connectivity airplane-mode enable; adb shell am force-stop $PKG; open_app; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/airplane" again || fail=1
menu; tap "Check for an update"; see "Could not check"; tap "OK"; adb shell cmd connectivity airplane-mode disable; sleep 5

echo "== update from inside the app"
mkdir "$OUT/feed"; cp "$NEWER" "$OUT/feed/new.apk"; N=$(stat -c %s "$NEWER")
echo "[{\"tag_name\":\"v9.9\",\"assets\":[]},{\"tag_name\":\"app-9.9.9.2\",\"draft\":false,\"prerelease\":false,\"assets\":[{\"name\":\"new.apk\",\"size\":$N,\"browser_download_url\":\"http://10.0.2.2:8099/new.apk\"}]}]" > "$OUT/feed/releases.json"
python3 -m http.server 8099 --directory "$OUT/feed" >/dev/null 2>&1 & W=$!
adb shell appops set $PKG REQUEST_INSTALL_PACKAGES allow
menu; tap "Check for an update"; see "Version 9.9.9.2 is ready"; pic 10-update; tap "Update"; sleep 3; see "Do you want to update this app?" 90; pic 11-android-asks; tap "Update"
for _ in $(seq 60); do adb shell dumpsys package $PKG | grep -q 'versionCode=2 ' && break; sleep 1; done
adb shell dumpsys package $PKG | grep -q 'versionCode=2 ' && ok "version 2 is installed" || bad "not updated"
kill $W; rm -r "$OUT/feed"; sleep 2
open_app; GARDEN="Test Patch" ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/updated" again || fail=1
inside ls files/backups; [ "$(inside ls files/backups | grep -c before)" -ge 2 ] && ok "a copy was kept before the update" || bad "no copy before the update"
open_app; ADB_SHOTS=1 node "$HERE/drive.mjs" 9222 "$OUT/reinstalled" again || fail=1
adb shell am start -n $PKG/ca.gnomeventure.game.MainActivity -a ca.gnomeventure.game.SPEED >/dev/null; sleep 2; adb exec-out screencap -p > "$OUT/90-speed-report.png"
echo "== the release build opens too, beside the test app"
adb install "$RELEASE"; adb shell am start -n ca.gnomeventure.game/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90; tap "Plant a new garden"; sleep 40; pic 91-release
F=$(adb shell dumpsys package ca.gnomeventure.game | grep -m1 -i 'flags=\['); echo "$F"; [ -n "$F" ] && ! echo "$F" | grep -q DEBUGGABLE && ok "release is closed to debugging" || bad "release is debuggable"
echo "== logs"; adb logcat -d -s GnomeVenture AndroidRuntime | tail -30
for f in files/save/php-log.txt files/save/data/error-log.txt; do adb shell "run-as $PKG cat $f 2>/dev/null" | head -40 | sed "s#^#$f: #"; done | tee "$OUT/php-errors.txt"
[ -s "$OUT/php-errors.txt" ] && fail=1
adb logcat -d > "$OUT/logcat.txt"; adb emu kill >/dev/null 2>&1
exit $fail
