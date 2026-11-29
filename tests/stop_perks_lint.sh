#!/usr/bin/env bash
# Catalogue linter: every row of includes/data/stop_perks.txt reachable and spelled in the game's own vocabulary (tests/stop_perks_lint.php).
# Usage: stop_perks_lint.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_perks_lint.php $GAME
