#!/bin/bash
# The rework's fight rules, played by the bots on the real engine: the bosses change as announced (r5check), and in 1000 fights no hand is dead and no fight gets stuck (r5soft).
# No game copy and no server. Usage: tests/pf_soft5.sh
HERE=$(cd "$(dirname "$0")" && pwd); BAD=0
for a in r5check "r5soft ${SOFT_FIGHTS:-1000}"; do echo "== $a"; O=$(php "$HERE/pf_bots.php" $a 2>&1) || BAD=1; echo "$O"; grep -q '^ok' <<<"$O" || BAD=1; done
[ $BAD = 0 ] && echo "all ok" || { echo "FAIL pf_soft5: 1 FAILED"; exit 1; }
