#!/usr/bin/env bash
# Lasting marks, conditions the perk text names (festival days, act tags, weather / season / day part, named delves): tests/stop_marks_conditions.php
# Usage: stop_marks_conditions.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_conditions.php $GAME
