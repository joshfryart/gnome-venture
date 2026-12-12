#!/usr/bin/env bash
# Keep the two long bot runs going: restart a run whose process is gone, commit the outputs now and then.
# Usage: bash tools/bots/watchdog.sh SECONDS   (watches for that long, checking every 60 s; prints one status line at the end)
cd "$(dirname "$0")/../.." || exit 1
END=$(( $(date +%s) + ${1:-540} ))
ROLES=generalist,gardener,cook,explorer,fighter,mender,trader,palkeeper,townsfolk,homebody
done_run() { php tools/bots/run.php status --run "$1" 2>/dev/null | grep -q ' 0 to go'; }
alive() { pgrep -f "run.php --run $1 " >/dev/null; }
start() {
  case $1 in
    deepB) nohup php tools/bots/run.php --run deepB --worlds 3 --bots-per-world 10 --days 1000 --checkpoint 10 --jobs 3 --seed-base 2000 --roles $ROLES >> tools/bots/out/deepB.run.log 2>&1 & ;;
    wideA) J=1; done_run deepB && J=4; nohup php tools/bots/run.php --run wideA --worlds 15 --bots-per-world 20 --days 150 --checkpoint 10 --jobs $J --seed-base 3000 >> tools/bots/out/wideA.run.log 2>&1 & ;;
  esac
  echo "$(date -u +%H:%M) restarted $1"
}
while [ "$(date +%s)" -lt "$END" ]; do
  for r in deepB wideA; do done_run $r || alive $r || start $r; done
  if done_run deepB && [ -f tools/bots/out/wideA/jobs ] && [ "$(cat tools/bots/out/wideA/jobs)" != 4 ]; then echo 4 > tools/bots/out/wideA/jobs; fi
  done_run deepB && done_run wideA && break
  sleep 60
done
if [ $(( $(date +%s) / 60 % 60 )) -lt 10 ]; then   # about once an hour: save outputs
  git add tools/bots/out >/dev/null 2>&1 && git commit -qm "Bot runs: progress [skip ci]

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_01PZZqg8DUaauw4qLLMKk8LB" >/dev/null 2>&1 && git push -q >/dev/null 2>&1 && echo "pushed"
fi
FREE=$(df -m /tmp | awk 'NR==2{print $4}')
A=$(php tools/bots/run.php status --run deepB | tail -1 | grep -oE '[0-9]+ bot-days done'); B=$(php tools/bots/run.php status --run wideA | tail -1 | grep -oE '[0-9]+ bot-days done')
echo "$(date -u +%m-%d\ %H:%M) deepB $A/30000 wideA $B/45000 free ${FREE}MB$(done_run deepB && done_run wideA && echo ' ALL DONE')"
