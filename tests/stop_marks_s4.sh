#!/usr/bin/env bash
# Lasting marks, plan s4 (includes/stop_mark_charges.php, crafting.php, delve_v2.php, trail_tiles.php, adventure.php): the six todo perks, region-wide
# charges, walk start / end, the cold plunge, mend acts, kept gifts, pebble on arrival (tests/stop_marks_s4.php). Usage: stop_marks_s4.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_s4.php $GAME
