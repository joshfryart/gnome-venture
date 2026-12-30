#!/bin/bash
# Map fixes (2.8.53): hat follows the drawn road, card compass = region map, stops spread along the road; on a fresh app save (tests/map_fixes.php). Usage: tests/map_fixes.sh
php "$(cd "$(dirname "$0")" && pwd)/map_fixes.php"
