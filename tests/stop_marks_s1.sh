#!/usr/bin/env bash
# Lasting marks, plan s1 (number families and partials): the rounding carry, the act / heal / kind / tokind scopes, gathering on a walk,
# the A1 walk charge after free walks (tests/stop_marks_s1.php). Usage: stop_marks_s1.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_s1.php $GAME
