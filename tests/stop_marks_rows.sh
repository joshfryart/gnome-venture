#!/usr/bin/env bash
# Lasting marks, every number perk row (F01-F23): its text number matches its size, it fires with a context built from its scope, each scope key
# can turn it off, and every scope key is one its game site really passes (tests/stop_marks_rows.php). Usage: stop_marks_rows.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_rows.php $GAME
