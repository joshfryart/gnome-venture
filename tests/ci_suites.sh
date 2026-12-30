#!/bin/bash
# Runs the SQLite test suites the way CI does: every suite gets its own copy of game/ and its own port.
# Usage: tests/ci_suites.sh [suite.sh ...]     (no arguments = every suite in the list below)
# A name that ends in .php is a suite of the rework: php tests/NAME.php. It makes its own app save (tests/rw_app.php), so it gets no copy and no port. Retired suites: tests/RETIRED.md.
# A suite counts as failed when it prints a line starting with "FAIL" (optionally indented), "N FAILED", a PHP fatal, or exits non-zero.
# Suites that install themselves (they call walk.sh) get a copy with no data/; the others get a copy walk.sh has installed first (player "sprout", admin "admin").
HERE=$(cd "$(dirname "$0")" && pwd)
SELF_INSTALLING="${SELF_INSTALLING:-walk garden5_ui offpath5_ui tapbot5 pf_soft5 journey_v2 clock gourmand calling garden100 market100 mentors120 roads097 roadlife roadtext scenes social100 stops100 heredo treks trekshell villagers fix100 breeding110 security190 updrollback pfight pfight_sim pfight_js pfboard_sim pf_bots pfboard_combo_set trail_fam_collapse pfboard_fixes pfv1_charm pfv1_guide pf_endwait pf_tapskip pftable pffox pfboard_v1 pfboard_v1_page pfdeck_v1 pfdeck_reset pbox_v1 pfboard pfboard_js pf_stat_pieces pfmap pfstage pf_golive}"
LIST="${*:-$SUITES}"
[ -n "$LIST" ] || LIST="${DEFAULT_SUITES:-}"
[ -n "$LIST" ] || { echo "no suites given"; exit 2; }
# SHARD=i SHARDS=n: run only every n-th suite of the list, starting at the i-th (1-based), so CI can split the list over parallel jobs
if [ -n "${SHARDS:-}" ] && [ "$SHARDS" -gt 1 ]; then
  K=0; PICK=""; for s in $LIST; do K=$((K+1)); [ $(( (K-1) % SHARDS )) -eq $(( ${SHARD:-1} - 1 )) ] && PICK="$PICK $s"; done; LIST=$PICK
  echo "shard ${SHARD:-1} of $SHARDS"
fi
# RETRY_SUITES: browser suites (a real Chromium on a shared runner) get one more go when they fail; a retried pass is reported as "ok (retry)" and does not fail the run
RETRY_SUITES="${RETRY_SUITES:-}"
# 2.8.101: the Hollow features are on by default. The suites that walk.sh installs for them (not the self-installing ones, which play with the defaults)
# get these settings stored as 0 before the first page loads, so their "off = exactly as before" checks see the world as before (World v2's boot step
# changes the world once). Each Hollow suite switches its own features on. HOLLOW_ON_SUITES: suites installed with the defaults instead.
# 2.9.89: the three features left out are on by default too (foggy weather fogs the Trail, the old 7-day perks retired, the delve redo); stored 0 here the same way.
HOLLOW_OFF="${HOLLOW_OFF:-stop_marks_open=0 seals_open=0 world_v2_open=0 journey_v2_open=0 town_states_open=0 map_v2_open=0 trail_fog_weather=0 perk_old_retired=0 delve_v2=0}"
HOLLOW_ON_SUITES="${HOLLOW_ON_SUITES:-stop_jobs stop_jobs_v2 stop_card_bar}"   # stop_card_bar: its villages must be job places. stop_jobs: all 166 job places exist only in the world as installed by default (World v2 villages and havens)
PORT=${PORT_BASE:-8810}; BAD=0; N=0
run_one() {
  local s=$1 T rc RC run
  PORT=$((PORT+10))   # 10 ports a suite: some suites open a second server on PORT+1 (catfish), which must never be the next suite's port
  T=$(mktemp -d); mkdir -p "$T/game/data"
  if [[ $s == *.php ]]; then run=(php "$HERE/$s")
  else cp -r "$HERE/../game/." "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; fi
  if [[ $s != *.php ]] && ! echo " $SELF_INSTALLING " | grep -q " $s "; then
    local ws="$HOLLOW_OFF"; echo " $HOLLOW_ON_SUITES " | grep -q " $s " && ws=""
    WALK_SETTINGS="$ws" TMPDIR="$T" bash "$HERE/walk.sh" "$T/game" "$PORT" "$HERE/router.php" >"$T/walk.out" 2>&1
    grep -q "^installed" "$T/walk.out" || { echo "FAIL $s: walk.sh could not install"; rm -rf "$T"; return 1; }
    PORT=$((PORT+1))
  fi
  [[ $s == *.php ]] || run=(bash "$HERE/$s.sh" "$T/game" "$PORT" "$HERE/router.php")
  RC=0
  # 3.0.10: 1200 s a suite (was 600): pbox_v1 takes 9.5 to 10 minutes on a CI runner and was cut off with every check ok
  : >"$T/.start"   # walk.sh and images.sh write their scratch files under TMPDIR (= $T), so parallel runs do not share them
  TMPDIR="$T" timeout "${SUITE_TIMEOUT:-1200}" "${run[@]}" >"$T/out" 2>&1; rc=$?   # TMPDIR: the suite's own mktemp logs land inside $T
  # A crash inside the game's code goes to its own error log and ends with exit code 0 (bootstrap.php's handler), so a suite that died half way looked green.
  if [[ $s == *.php ]]; then grep -qE '^all (passed|ok)|FAILED' "$T/out" || echo "FAIL $s did not reach its end" >>"$T/out"
  elif grep -qE '^([A-Za-z_]+\\)*(PDO|[A-Z][A-Za-z]*)?(Error|Exception): ' "$T/game/data/error-log.txt" 2>/dev/null; then echo "FAIL $s: an error in game/data/error-log.txt" >>"$T/out"; fi
  if [ $rc -ne 0 ] || grep -qE '^\s*FAIL|[0-9]+ FAILED|PHP Fatal|Fatal error' "$T/out"; then
    echo "FAIL $s (exit $rc)"; grep -E '^\s*FAIL|[0-9]+ FAILED|Fatal' "$T/out" | head -8 | sed 's/^/     /'; RC=1
    echo "   --- last 25 lines of $s output"; { grep -a "diag" "$T/out"; tail -25 "$T/out"; } | cut -c1-300 | sed 's/^/   | /'
    echo "   --- PHP Warning/Notice/Deprecated/Fatal lines in logs (suite output, php server logs, game data/)"
    { grep -hE 'PHP (Warning|Notice|Deprecated|Fatal|Parse)|^(Warning|Notice|Deprecated|Fatal error|Parse error):|Uncaught' "$T/out"
      for f in $(find "$T" /tmp -maxdepth 4 \( -name '*.log' -o -name 'error-log.txt*' -o -name 'tmp.*' \) -type f -newer "$T/.start" -not -path '/tmp/claude*' 2>/dev/null); do
        [ "$f" = "$T/out" ] && continue
        grep -hE 'PHP (Warning|Notice|Deprecated|Fatal|Parse)|Warning:|Notice:|Deprecated:|Fatal error|Parse error|Uncaught|^[A-Za-z]+(Error|Exception):' "$f" 2>/dev/null | sed "s|^|[${f##*/}] |"
      done; } | sort -u | head -40 | cut -c1-300 | sed 's/^/   ! /'
    if [ -s "$T/game/data/error-log.txt" ]; then echo "   --- game/data/error-log.txt (first 25 lines)"; head -25 "$T/game/data/error-log.txt" | cut -c1-300 | sed 's/^/   | /'; fi
  else echo "ok   $s"; RC=0; fi
  pkill -f "$T/game" 2>/dev/null   # a server (or its workers) a suite left behind must not outlive it
  rm -rf "$T"
  return $RC
}
for s in $LIST; do
  s=${s%.sh}; N=$((N+1))
  if run_one "$s"; then continue; fi
  if echo " $RETRY_SUITES " | grep -q " $s "; then
    echo "RETRY $s (failed once; running it again)"
    if run_one "$s"; then echo "ok   $s (passed on retry: flaky)"; continue; fi
  fi
  BAD=$((BAD+1))
done
echo "$N suites, $BAD failed"
[ $BAD -eq 0 ]
