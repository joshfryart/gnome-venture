# Plan: stop jobs v2 (3.0.05)

Decided by Josh 2026-12-16: "Do here" at a village or haven was too long. It is now **exactly three jobs, one per bar** (Repairs, Larder, Cheer), plus a nap and, at an inn, a bed. No switch: this is the game. Builds on `claude/plan-stop-jobs.md` (the repair job, job places, the 166 stops).

## What Do here shows (a job place: village or haven with rows in `stop_menu.txt` and `stop_jobs.txt`)
1. **Repair job** (Repairs): as before (3 stages: bring materials, then work days). A ruined haven's rebuild is still its repair job.
2. **Stock the larder** (Larder): 3 stages. Each: bring 1-3 local goods (item + qty), then work (once a game day: energy, game minutes, stat check; sessions per stage by tier, `STOP_JOB_TIERS`). Stage 3 latches the Larder bar.
3. **Help a local** (Cheer): one villager of the stop. Stage 1 FIND: hand over a thing found (or "Search" nearby: once a game day, 1 energy, 30 min, stat check, after one miss the next search always finds it). Stage 2 HAND: work days. Stage 3 DELIVER: carry it to a named neighbouring job place, where a card in its Do here hands it over. Stage 3 latches the Cheer bar.
4. **Rest** (a nap): once per game day per stop; it is a normal nap (`game_nap`), so it counts toward `nap_max_per_day` (3.0.04) and gives what the next nap gives.
5. **Sleep at the inn**: only where the stop type is `inn` (Wayfarers' inn). Costs `stop_inn_petals` (default 30), then `game_sleep`. (Elsewhere the existing hovel / inn / bench options of the Rest page are unchanged.)
6. The stop's **special** when its time is on (unchanged), and any act a village-quest or Journey step asks for by name.
Gone from Do here: the signature act, services (rest, buy, snack, swap, seedswap), adopter tier acts. The signature act's name and blurb are the story of the template Cheer job; its approaches are the template help stage. Nothing in the game needed a stop service (checked: Journey and village quest act steps use regional acts; the seed ladder, bots and tests use shops and markets); buying and swapping live at shops and markets.

## State (`stop_prog`, per gnome and stop)
Repairs `job:*` as before. Larder `jl:stage|brought|units|v`, Cheer `jc:stage|brought|units|v|to|miss` (`to` = location id the thing is carried to; `miss` = 1 after a search that found nothing). `stop_log` kind `job`, acts `jobl_bring jobl_work jobc_bring jobc_search jobc_work jobc_deliver stop_rest stop_inn`. Bars written like Repairs (stage base 0/34/67 + share of units, meter flag `job` so it does not decay); latch through `mark_bar_add`.
**Old worlds**: nothing to run at boot. On the first read of a job for a gnome and stop, the stage comes from the bar (under 34 / 67 / more) and the units from the remainder, as the repair job does (`stop_job2_convert`). Larder and Cheer points from old acts stay. A bar that an act or Sight fills to 100 latches and the job reads as done.

## Data: `game/includes/data/stop_jobs2.txt`
Header of the file is the format doc. Two row types, `|` separated:
- `larder | loc slug | stage 1 | stage 2 | stage 3 | done line`, stage = `item:qty , item:qty ~ work title ~ stat:label ; stat:label`
- `cheer | loc slug | villager (1-3 or name) | story | find = item:qty ~ line ~ approaches | hand = line ~ approaches | deliver = target slug ~ line | done line`
A stop with no row uses a template built from its region (edible crops, common forage and fish), its first villager, its signature act and the next job place on its road. Two stops are written out in full (`v-na-1-3`, `v-ca-1-1`).

## Code
`includes/stop_jobs2.php` (new: data, state, bring / search / work / deliver, rest, inn); `stop_jobs.php` (pool: special + quest/Journey acts only; `stop_job_session` shared by all work sessions); `local.php` (`local_jobs`, `local_jobs_html`, `local_svc_block`, `local_job_block` generalised); `here_view.php` (`here_do_offer`, the in-place reply); `assets/dock.js`, `style.css`. Bots: `tools/bots/lib/acts.php`, `COVERAGE.md`.
Tests: `tests/stop_jobs_v2.sh` / `.php`.
