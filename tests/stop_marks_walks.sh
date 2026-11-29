#!/usr/bin/env bash
# Lasting marks, plan s3 (F05 walk time in tile walks, both-ways scopes, salt with the first find, pebble per walk): tests/stop_marks_walks.php.
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/stop_marks_walks.php $GAME
