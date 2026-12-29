#!/bin/bash
# After a release: gets the published APK the way anybody does, checks its signature, then lets an older app on an emulated phone find and install it.
# Usage: released.sh <older app, same key, x86_64> <version> <certificate SHA-256> <out folder>
set -uo pipefail
OLD=$1; V=$2; CERT=$3; OUT=$4; HERE=$(cd "$(dirname "$0")" && pwd); PKG=ca.gnomeventure.game; mkdir -p "$OUT"
curl -sSfL -o "$OUT/public.apk" "https://github.com/joshfryart/gnome-venture/releases/download/app-$V/GnomeVenture-$V.apk" || exit 1
ls -l "$OUT/public.apk"; "$ANDROID_HOME"/build-tools/35.0.0/apksigner verify --print-certs "$OUT/public.apk" | tee "$OUT/cert.txt"
grep -q "certificate SHA-256 digest: $CERT" "$OUT/cert.txt" || { echo "FAIL other signature"; exit 1; }
. "$HERE/phone.sh"
adb shell settings put global window_animation_scale 0; adb shell getprop ro.product.cpu.abilist
adb install "$OLD" || exit 1
adb shell appops set $PKG REQUEST_INSTALL_PACKAGES allow
adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity >/dev/null; see "Plant a new garden" 90; tap "Plant a new garden"; sleep 40; pic 01-older-app
menu; tap "Check for an update"; see "Version $V is ready" 60; pic 02-update
tap "Update"; sleep 5; see "Do you want to update this app?" 180; pic 03-android-asks; tap "Update"
code() { adb shell dumpsys package $PKG | grep -oE 'versionCode=[0-9]+' | head -1; }
for _ in $(seq 60); do [ "$(code)" = "versionCode=${V##*.}" ] && break; sleep 1; done
[ "$(code)" = "versionCode=${V##*.}" ] && ok "the published version is installed" || bad "not updated: $(code)"
adb uninstall $PKG; adb install "$OUT/public.apk" && ok "the published app installs fresh" || bad "no fresh install"
adb shell am start -W -n $PKG/ca.gnomeventure.game.MainActivity | grep -E 'Status|Error'; sleep 60; pic 04-published-app; rm "$OUT/public.apk"
adb logcat -d -s GnomeVenture AndroidRuntime | tail -20; adb emu kill >/dev/null 2>&1
exit $fail
