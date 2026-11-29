#!/usr/bin/env bash
# Lasting marks, stall perks (claude/perk-plans/s2-stalls.md): the F01/F02 region rows, the village stall rows moved to the region market,
# the A3/A4 stall charges, and the seed ladder special order. Usage: stop_marks_stalls.sh GAME PORT ROUTER (a walk.sh install, HOLLOW_OFF)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_stalls.php $GAME
