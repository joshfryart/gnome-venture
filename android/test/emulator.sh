#!/bin/bash
# Installs the x86_64 test APK in a fresh emulator, plays through it (the first starts and the long play with the phone held sideways), restarts it,
# and collects measurements. Usage: emulator.sh <apk> <newer apk> <release apk> <out folder>
set -uo pipefail
APK=$1; NEWER=$2; RELEASE=$3; OUT=$4; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game.rework; mkdir -p "$OUT"
. "$HERE/phone.sh"
adb logcat -c
time adb install "$APK" || stop "the APK does not install"

part "first start, sideways"
turn 1; open_app; ( sleep 2; pic 00-unpacking ) &
see "Plant a new garden" 120; held 1; pic 01-first-start; tap "Plant a new garden"
export GNOME=Fern GARDEN="Fern Patch"; WIDE=1 play "$OUT/first" start; turn 0

part "backup"
menu; pic 06-menu; tap "Save a backup"; sleep 2; pic 07-save-picker; tap "SAVE"; see "Backup saved"; tap "OK"
Z=$(adb shell ls /sdcard/Download/ | grep -E 'Gnome (Venture|Mend) backup' | head -1 | tr -d '\r'); [ -n "$Z" ] || stop "no backup file in Downloads"; adb pull "/sdcard/Download/$Z" "$OUT/backup.zip" >/dev/null; unzip -l "$OUT/backup.zip" | tail -8

part "another new garden, played sideways, and the phone turned on the way"
adb shell pm clear $PKG; turn 1; open_app; see "Plant a new garden" 120; held 1; tap "Plant a new garden"
export GNOME=Bramble GARDEN="Test Patch"; WIDE=1 TURN=1 play "$OUT"; turn 0

part "a broken backup changes nothing"
head -c 300000 "$OUT/backup.zip" > "$OUT/broken.zip"; adb push "$OUT/broken.zip" /sdcard/Download/broken.zip >/dev/null; rm "$OUT/broken.zip"
menu; tap "Open a backup"; sleep 1; tap "broken.zip"; tap "Yes, go on"; see "Opening the backup did not work"; tap "OK"; sleep 3
play "$OUT/broken" again

part "open the backup over it"
menu; tap "Open a backup"; sleep 1; tap "$Z"; tap "Yes, go on"; see "Welcome back" 90; pic 08-restored; tap "OK"
GNOME=Fern play "$OUT/restored" again

part "back to the earlier save"
menu; tap "Earlier saves on this phone"; pic 09-earlier; tap "before opening a backup"; tap "Yes, go on"; see "Welcome back" 90; tap "OK"
play "$OUT/earlier" again

part "a change of save that is cut off is undone at the next start"
adb shell am force-stop $PKG; inside sh -c "'mv files/save files/save-old; mkdir -p files/save/data; echo half > files/save/data/game.sqlite'"
open_app; see "Your garden is as it was" 90; tap "OK"; play "$OUT/cutoff" again

adb shell dumpsys meminfo $PKG | grep -E 'TOTAL PSS|TOTAL RSS' ; adb shell ps -A -o PID,RSS,ARGS | grep -E 'libphp|gnomeventure'
inside du -sm files/app files/save files/backups cache
part "close and reopen"; adb shell am force-stop $PKG; sleep 1
adb shell ps -A | grep -c libphp | sed 's/^/PHP left running after close: /'
open_app; play "$OUT" again
part "airplane mode"; adb shell cmd connectivity airplane-mode enable; adb shell am force-stop $PKG; turn 1; open_app; held 1; WIDE=1 play "$OUT/airplane" again; turn 0
menu; tap "Check for an update"; see "Could not check"; tap "OK"; adb shell cmd connectivity airplane-mode disable; sleep 5

part "update from inside the app"
mkdir "$OUT/feed"; cp "$NEWER" "$OUT/feed/new.apk"; N=$(stat -c %s "$NEWER")
echo "[{\"tag_name\":\"v9.9\",\"assets\":[]},{\"tag_name\":\"app-9.9.9.2\",\"draft\":false,\"prerelease\":false,\"assets\":[{\"name\":\"new.apk\",\"size\":$N,\"browser_download_url\":\"http://10.0.2.2:8099/new.apk\"}]}]" > "$OUT/feed/releases.json"
python3 -m http.server 8099 --directory "$OUT/feed" >/dev/null 2>&1 & W=$!
adb shell appops set $PKG REQUEST_INSTALL_PACKAGES allow
menu; tap "Check for an update"; see "Version 9.9.9.2 is ready"; pic 10-update; tap "Update"; sleep 3; see "Do you want to update this app?" 90; pic 11-android-asks; tap "Update"
for _ in $(seq 60); do adb shell dumpsys package $PKG | grep -q 'versionCode=2 ' && break; sleep 1; done
adb shell dumpsys package $PKG | grep -q 'versionCode=2 ' && ok "version 2 is installed" || bad "not updated"
kill $W; rm -r "$OUT/feed"; sleep 2
open_app; play "$OUT/updated" again
inside ls files/backups; [ "$(inside ls files/backups | grep -c before)" -ge 2 ] && ok "a copy was kept before the update" || bad "no copy before the update"
open_app; play "$OUT/reinstalled" again
adb shell am start -n $PKG/ca.gnomeventure.game.MainActivity -a ca.gnomeventure.game.SPEED >/dev/null; sleep 2; adb exec-out screencap -p > "$OUT/90-speed-report.png"
part "the release build opens too, beside the test app"
adb install "$RELEASE"; adb shell am start -n ca.gnomeventure.game/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90; tap "Plant a new garden"; sleep 30; pic 91-release
part "and leaves the test app's garden alone"; adb shell pm list packages | grep gnomeventure; open_app; play "$OUT/beside" again
F=$(adb shell dumpsys package ca.gnomeventure.game | grep -m1 -i 'flags=\['); echo "$F"; [ -n "$F" ] && ! echo "$F" | grep -q DEBUGGABLE && ok "release is closed to debugging" || bad "release is debuggable"
part "logs"; adb logcat -d -s GnomeVenture AndroidRuntime | tail -30
for f in files/save/php-log.txt files/save/data/error-log.txt; do adb shell "run-as $PKG cat $f 2>/dev/null" | head -40 | sed "s#^#$f: #"; done | tee "$OUT/php-errors.txt"
D=$(grep -cE 'Deprecated' "$OUT/php-errors.txt"); [ "$D" = 0 ] || echo "::warning::$D lines about old PHP ways (Deprecated), nothing broken: see php-errors.txt"
grep -E 'php-log|error-log' "$OUT/php-errors.txt" | grep -vqE 'Deprecated' && bad "PHP errors: $(grep -v Deprecated "$OUT/php-errors.txt" | head -2 | cut -c1-300 | tr '\n' ' ')"
exit $fail
