#!/usr/bin/env bash
# Lasting marks, every daily-charge row (class D, A1-A4): reachable, fires with the context its scope names exactly once a game day, pays what its
# text says, stays off with each scope key wrong and with lasting marks off (tests/stop_marks_charges_rows.php). Usage: stop_marks_charges_rows.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_charges_rows.php $GAME
