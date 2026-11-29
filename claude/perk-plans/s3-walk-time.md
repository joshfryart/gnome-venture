# Plan s3-walk-time: F05 walk time and the walk charges (lasting marks)

Planner: Opus, 2026-11-29, branch ccr-45ffe12f-9cokuo. Source: claude/perk-audit.md problem 2, problem 7 (walk half), F05 row, and the
walk-charge rows. Proved on a walk.sh install (/tmp/s3wt, port 9931, marks/clock/tiles on): Border Lamp, plain 3-section road:
`route_walk_minutes` 6 -> 5 but the clock moves 600 -> 630 either way (P2 holds); game time is charged in BOTH walk modes; the first road out
of the Maplewold Market is a TOLL road (time charged at the toll answer, `rk_toll_apply`); Tidecombe's only path goes to Poppywell,
Shellnook has 4 (one to Turtleburrow); every F05 row fits >= 1 walk; walk charges fit any walk touching their stop, ignoring from/to/land.

## 1. Scope (34 perk keys)
- F05 (23): the_straightened_signpost, watchers_flask, border_lamp, reset_temple_steps, polished_signal_mirror, righted_waymarker,
  waxed_runners, lighthouse_lamp_relit, retied_liana_bridge, tarred_seams, patched_sails, ford_stones_set_straight, net_floats_re_corked,
  sand_swept_stair, dugout_freshly_pitched, lookouts_tamarind_twist, leaning_into_it, fan_makers_breeze, tarred_flat_bottom,
  outrigger_lashed_tight, storm_lamp_trimmed, salt_proof_shutters, whitewashed_light.
- Walk charges (11): banana_leaf_thatch, caulked_delta_boat, saddle_on_the_rail, tent_ropes_against_the_wind, the_cold_plunge,
  stile_over_the_hedge, flatbread_for_the_pocket, watchers_trail_mix, salt_crusted_catch, lamp_in_the_window (already right; the new
  direction rule must keep "either end"), and A4 pebble_in_the_boot.
- Not here: rounding (P5) and the A1-after-free-walks fix (P10): both are s1 (s1 W1 `mark_more_kept`, s1 W7). This plan ASSUMES s1 is merged
  first and builds on it; trued_boomerang (todo); region-wide stop charges (P7 stop half).

## 2. Decisions (the owner did not answer; decided here)
| # | Question | Choice | Why |
|---|---|---|---|
| D1 | What does "walks take N% less time" mean in tile walks (Q3)? | N% fewer GAME minutes charged for the whole walk (travel minutes per section x sections, plus slow-road extra minutes, or the toll road's minutes), saved minutes = s1's `mark_more_kept` (exact on average), never under 1 game minute per section; the planner shows the rounded-down value, so a walk can cost 1 minute less than shown when a carried part completes | The game clock is the only time a tile walk costs; one site; small numbers (cap 10%) cannot unbalance |
| D2 | Timer walks (tiles off)? | Keep the real-time cut in `route_walk_minutes` (already built) and ALSO cut the game minutes with the same helper | Both walk modes charge game time; a perk must cut it in both |
| D3 | Tiles on and game clock off? | F05 does nothing (a tile walk costs no time then); no text change | No time exists to cut; no fail state |
| D4 | Road-list minutes vs what is charged | The route planner pill (`dest_panel` "⏱") shows the game minutes `start_expedition` will charge, after F05, when marks on + tiles on + clock on; otherwise unchanged | Makes the shown number true; marks-off HTML and goldens stay identical |
| D5 | Toll roads | The planner shows the old-road time; the mark cuts whichever answer is charged (paid 5/section or old road) | The answer is not known before the walk |
| D6 | Old Spring in Step perk | Unchanged rule "the larger of old and mark, never both" (`mark_vs_old`); the old perk still does not cut game time | Out of scope; no change to old perks |
| D7 | tarred_flat_bottom, outrigger_lashed_tight "between A and B, both ways" | Make code match: from and to must each be one of the two stops (slug values in scope) | Cheap; narrower than now for outrigger, wider (other direction) for tarred, both exactly the text |
| D8 | The four "first walk on a <land> road of <region>" charges (Q5) | Make code match: region + land, no need to touch the stop | Still 1 energy once a day; impact column (2.4-2.9 VP) already priced region-wide |
| D9 | What is "a <land> road"? | A walk with either end in that landscape (walk ctx `land` = both ends); region = the start's region (`mark_ctx_walk`) | Same rule the F05 region rows already use |
| D10 | the_cold_plunge "after a rest act at the Sauna, your next walk" | Make code match: new scope key `rested=here`: the first kind-walk expedition started after a rest act at the Sauna on the same game day, wherever it starts | Text is precise; one query, only for holders |
| D11 | stile_over_the_hedge "ends at", flatbread_for_the_pocket "starts at" | Honour direction (to= / from=) for walk charges | Text is precise; cheap |
| D12 | watchers_trail_mix "starts at Flintburrow or runs along the road to Condor's Crag" | REWORD to "starts at Flintburrow (the road up to Condor's Crag among them)"; scope from=here | The Crag->Flintburrow half needs an OR scope; rewording narrows, never strengthens |
| D13 | salt_crusted_catch "the first thing you find on a walk from Salthollow" | Make code match: new trigger `first_find_on_a_walk`, fired in `give_find` while a kind-walk expedition from Salthollow is active | One hook; salt now comes with the find, not at the start |
| D14 | pebble_in_the_boot "1 in 20 chance a road walk turns up a coin" | Roll once per FINISHED walk (in `arrive`, road or side path), seeded by the walk id; no longer per find (delves/wanders stop rolling) | Matches text; deterministic for tests; A4 ceiling unchanged |
| D15 | A1 walk charge on a free walk (P10) | Left to s1 W7 (same lines of start_expedition); this plan's edits there go around it | No double work |

## 3. Work items

### WI1 (medium) F05 cuts the game minutes of a walk
Files: game/includes/road_kinds.php, game/includes/adventure.php, game/includes/trail_tiles.php.
a) road_kinds.php, after `rk_charge_travel`, add (and `require_once __DIR__ . '/stop_mark_hooks.php';` at the top):
```php
/** F05 lasting marks: % less game time for this walk; 0 with marks off or when the old Spring in Step is larger (never both). */
function walk_mark_pct(array $u, int $fromId, int $toId, int $routeId): int {
    if ((int)($u['id'] ?? 0) < 1 || !mark_hooks_on()) return 0;
    [, $mk] = mark_vs_old((int)$u['id'], 'walk', mark_ctx_walk($fromId, $toId, $routeId), 'spring_step', 'perk_spring_step');
    return max(0, $mk);
}
/** A walk's game minutes after $pct % less, rounded down (what the planner shows), never under 1 minute a section. */
function walk_game_minutes(int $minutes, int $sections, int $pct): int { return mark_less(max(0, $minutes), $pct, max(1, $sections)); }
/** Charge $perSection game minutes for each of $sections, less this walk's F05 marks. $walk = ['from','to','route']. Returns minutes saved. */
function walk_charge_minutes(array $u, array $walk, int $sections, int $perSection): int {
    $uid = (int)$u['id'];
    $pct = walk_mark_pct($u, (int)($walk['from'] ?? 0), (int)($walk['to'] ?? 0), (int)($walk['route'] ?? 0));
    if ($pct <= 0) { rk_charge_travel($uid, $sections, $perSection); return 0; }   // exactly the old charge
    if (!gclock_on() || $perSection <= 0) return 0;
    $base = $perSection * max(1, $sections);
    $saved = function_exists('mark_more_kept') ? mark_more_kept($uid, 'walk', $base, $pct) : $base - mark_less($base, $pct);   // s1: exact on average
    $m = max(min($base, max(1, $sections)), $base - $saved);
    gclock_ledger_snap($uid); game_spend($uid, $m);
    return $base - $m;
}
```
b) `rk_toll_apply(array $u, bool $pay, int $sections, array $walk = [])`: replace both `rk_charge_travel($uid, $sections, X)` calls with
   `walk_charge_minutes($u, $walk, $sections, X)` (X = RK_TOLL_MIN paid, `gclock_time_cost_or('travel', 10)` old road).
c) trail_tiles.php `trail_toll`: pass `['from' => (int)$exp['from_id'], 'to' => (int)$exp['to_id'], 'route' => (int)$exp['route_id']]` as 4th arg.
d) adventure.php `start_expedition`: after `$to` is known build `$mkWalkIds = ['from' => (int)$here['id'], 'to' => $to, 'route' => (int)$route['id']]`
   and `$mkPct = walk_mark_pct($u, (int)$here['id'], $to, (int)$route['id']);`. Replace the block at lines 262-265 with:
```php
$mkSaved = 0;
if (!$rkDefer) {
    if ($mkPct > 0) $mkSaved = walk_charge_minutes($u, $mkWalkIds, $rkSecs, gclock_time_cost('travel') + max(0, (int)$rkMin));
    else { gclock_charge((int)$u['id'], 'travel', $rkSecs); if ($rkMin > 0) rk_charge_travel((int)$u['id'], $rkSecs, $rkMin); }   // unchanged
}
```
   Line 292 (toll with no tile scene): `if ($rkDefer && !$rkScene) { if ($mkPct > 0) $mkSaved = walk_charge_minutes($u, $mkWalkIds, $rkSecs, gclock_time_cost('travel')); else gclock_charge(...as now...); }`.
   Message: when `$mkSaved > 0` add `' 🏅 ' . $mkSaved . ' game min quicker (a lasting mark).'` to `$mkNote`.
Edge cases: marks off -> pct 0 -> old calls verbatim; clock off -> no time either way; base 0 (`time_travel`=0) -> 0; tiny base
(`time_travel`=1 -> 3 min for 3 sections) -> floor keeps 3; overgrown/flooded/hazard extra is in the base so the % applies to it; ferry,
tunnel, pass: no extra; toll: cut at the answer; tired (past 22:00): the surcharge is on energy only, minutes unchanged by it; reverse
walk: ctx is the real direction; stacking: `mark_pct` caps at 6 world + 4 place = 10%; two perk stops on one walk: both fit, same caps;
double tab: unchanged (time was and is charged before the duplicate check; pre-existing); timer walk: arrive_at keeps its F05 cut.

### WI2 (small) Planner shows the charged game minutes
Files: game/includes/road_kinds.php, game/includes/destination.php.
a) road_kinds.php add:
```php
/** Game minutes the planner shows for one leg (what start_expedition charges, old-road time on a toll road): marks, tiles and clock on; else null. */
function walk_game_minutes_shown(array $u, array $route, int $fromId): ?int {
    if (!mark_hooks_on() || !gclock_on()) return null;
    require_once __DIR__ . '/trail_tiles.php';
    if (!trail_on()) return null;
    $to = (int)$route['a_id'] === $fromId ? (int)$route['b_id'] : (int)$route['a_id'];
    $secs = max(1, trail_sections($route));
    [$rkMin] = rk_start_costs($u, $route);
    return walk_game_minutes((gclock_time_cost('travel') + max(0, (int)$rkMin)) * $secs, $secs, walk_mark_pct($u, $fromId, $to, (int)$route['id']));
}
```
b) destination.php: `require_once __DIR__ . '/road_kinds.php';` at the top. In `dest_plan` add `'game_minutes' => walk_game_minutes_shown($u, $r, $at)`
   to each stop array (inside the literal, where `$at` is still the leg's start). Keep `'minutes'` as it is (roads097 reads it).
c) `dest_panel`: after the summing loop:
   `$gm = array_map(fn($s) => $s['game_minutes'] ?? null, $stops); if ($stops && !in_array(null, $gm, true)) $mins = array_sum($gm);`
Edge cases: marks off or tiles off or clock off -> null -> old pill; `place_ui.php` quick-walk chip untouched (a quick walk is a timer-walk
idea; noted in Risks).

### WI3 (small) "Both ways" F05 scopes: location slugs in from/to/at
Files: game/includes/stop_marks.php, claude/tools_export_stop_perks.py, game/includes/data/stop_perks.txt (regenerated).
a) stop_marks.php add `function mark_loc_id(string $slug): int` (static cache of `SELECT id, slug FROM locations WHERE kind IN ('village','market','haven')`; 0 if none).
b) In `mark_scope_fits`, the value map becomes:
   `$v === 'here' ? (string)$p['loc_id'] : (in_array($k, ['from', 'to', 'at'], true) && !ctype_digit($v) ? (string)mark_loc_id($v) : $v)`
   (unknown slug -> '0' never fits). Update the file header: "a value may also be a location slug".
c) Data (via SCOPE_OVERRIDE, WI8): tarred_flat_bottom `from=here,v-ea-1-3/to=here,v-ea-1-3`;
   outrigger_lashed_tight `from=here,v-oc-1-3/to=here,v-oc-1-3/we=storm,wind`.
Edge: `from` also matches ctx `at` (= the start for walks), harmless; non-walk sites never pass `to`, so these never fit there.

### WI4 (small) Walk charges honour direction, region and land
File: game/includes/stop_mark_charges.php.
a) Add `const MARK_TRIG_FIND = 'first_find_on_a_walk';` and `const MARK_TRIG_WALKS = [MARK_TRIG_WALK, MARK_TRIG_FIND];`.
b) In `mark_charge_fits` replace the MARK_TRIG_WALK line with:
```php
if (in_array($trig, MARK_TRIG_WALKS, true)) {
    if (isset($p['scope']['region']) || isset($p['scope']['rested'])) return true;   // a road of a region / the Sauna's next walk: the rest of the scope decided
    if ($p['loc_id'] < 1) return false;
    $from = (int)($ctx['from'] ?? 0); $to = (int)($ctx['to'] ?? 0);
    if (isset($here['from']) && !isset($here['to'])) return $from === $p['loc_id'];
    if (isset($here['to']) && !isset($here['from'])) return $to === $p['loc_id'];
    return in_array($p['loc_id'], [$from, $to], true);   // at=here or nothing: either end (lamp_in_the_window)
}
```
c) Update the header comment ("walk triggers: ...") to these rules.
d) Data (WI8): banana_leaf_thatch `region=ESA/land=grassland/trig=first_walk_from_to_the_stop`; caulked_delta_boat
   `region=CSA/land=wetland/trig=...`; saddle_on_the_rail `region=SA/land=grassland,desert/trig=...`; tent_ropes_against_the_wind
   `region=MENA/land=desert/trig=...`; stile_over_the_hedge `to=here/trig=...`; flatbread_for_the_pocket `from=here/trig=...`;
   watchers_trail_mix `from=here/trig=...` (and the reword, WI8).
Edge: once a game day (mark_daily_use, unchanged); a free walk drops the A1 unspent (unchanged); market ends have no land, the other end decides.

### WI5 (small) the_cold_plunge: the next walk after a Sauna rest
Files: game/includes/stop_marks.php, game/includes/stop_mark_charges.php, game/includes/adventure.php.
a) stop_marks.php: add `'rested'` to MARK_SCOPE_KEYS (header comment too).
b) stop_mark_charges.php add:
```php
/** ['rested' => [stop ids]]: stops where the gnome did a rest act this game day after its last walk started ([] if none, marks off, or no held perk asks). */
function mark_ctx_rested(int $uid): array {
    if ($uid < 1 || !mark_hooks_on()) return [];
    require_once __DIR__ . '/stops.php';
    if (!array_filter(mark_held($uid), fn($p) => isset($p['scope']['rested']))) return [];
    $since = (string)(q_val("SELECT MAX(started_at) FROM expeditions WHERE user_id = ? AND kind = 'walk'", [$uid]) ?: '');
    $ids = q("SELECT DISTINCT location_id FROM stop_log WHERE user_id = ? AND day = ? AND kind = 'rest'" . ($since !== '' ? ' AND at > ?' : ''),
        array_merge([$uid, gclock_my_date()], $since !== '' ? [$since] : []))->fetchAll(PDO::FETCH_COLUMN);
    return $ids ? ['rested' => array_map('intval', $ids)] : [];
}
```
c) adventure.php `start_expedition`: `$mkCtx = mark_ctx_walk((int)$here['id'], $to, (int)$route['id']);` then
   `mark_charges_ready((int)$u['id'], 'first_walk_from_to_the_stop', $mkCtx + mark_ctx_rested((int)$u['id']))`; reuse `$mkCtx` for the F20 line.
d) Data (WI8): the_cold_plunge `rested=here/trig=first_walk_from_to_the_stop`.
Edge: it runs before this walk's row exists, so MAX(started_at) is the previous walk; delves/wanders/lairs do not use up "next walk";
yesterday's rest does not count (day); rest twice -> still once a day; marks off -> no query.

### WI6 (small) salt_crusted_catch with the first find
Files: game/includes/stop_mark_charges.php, game/includes/adventure.php.
a) stop_mark_charges.php add:
```php
/** A3 "the first thing you find on a walk from X": fire on a find during an active walk; returns '🏅 lines. ' or ''. */
function mark_walk_find_gift(int $uid): string {
    if ($uid < 1 || !mark_hooks_on()) return '';
    require_once __DIR__ . '/stops.php';
    if (!array_filter(mark_held($uid), fn($p) => in_array(MARK_TRIG_FIND, $p['scope']['trig'] ?? [], true))) return '';
    $e = q_one("SELECT from_id, to_id, route_id FROM expeditions WHERE user_id = ? AND status = 'active' AND kind = 'walk' ORDER BY id DESC LIMIT 1", [$uid]);
    if (!$e) return '';
    $lines = mark_charge_lines(mark_charges_fire($uid, MARK_TRIG_FIND, mark_ctx_walk((int)$e['from_id'], (int)$e['to_id'], (int)$e['route_id'])));
    return $lines ? '🏅 ' . implode(', ', $lines) . '. ' : '';
}
```
b) adventure.php `give_find`: replace the `$hint = ... mark_coins_on(... 'coin_on_a_road_walk' ...)` line with `$hint = mark_walk_find_gift($uid);`
   (marks off: '' as before).
c) Data (WI8): salt_crusted_catch `from=here/trig=first_find_on_a_walk`.
Edge: delve/wander/lair finds never fire it (kind walk only); walks TO Salthollow do not; second find same day: nothing.

### WI7 (small) pebble_in_the_boot once per finished walk
Files: game/includes/stop_mark_hooks.php, game/includes/adventure.php.
a) `mark_coins_on`: `$wid = (int)($ctx['walk_id'] ?? 0);` and for 'coin_on_a_road_walk':
   `$fires = $wid > 0 ? hollow_unit('roadcoin|' . $uid . '|' . $wid . '|' . $p['key']) < 0.05 : random_int(1, 20) === 1;` (no walk id: old roll, keeps hooks1).
b) Add `function mark_walk_coin(int $uid, array $exp): string` -> '' unless marks on and `(int)$exp['id'] > 0`; else
   `mark_coins_line(mark_coins_on($uid, 'coin_on_a_road_walk', mark_ctx_walk((int)$exp['from_id'], (int)$exp['to_id'], (int)($exp['route_id'] ?? 0)) + ['walk_id' => (int)$exp['id']]))`.
c) adventure.php `arrive()`, before the calling_event line: `if (($exp['kind'] ?? 'walk') === 'walk' && ($mc = mark_walk_coin((int)$u['id'], $exp)) !== '') exp_log($exp, '🪨 ' . $mc);`
Edge: abandoned/fled walks never arrive -> no roll; a reload cannot re-arrive (status done); ceiling 10 coins/day unchanged; marks off: ''.

### WI8 (small) Data and text
Files: claude/tools_export_stop_perks.py, claude/proposal-stop-perks-regions-A.md, game/includes/data/stop_perks.txt.
a) Add the 11 scopes of WI3/WI4/WI5/WI6 to s1's `SCOPE_FIX = {key: scope}` dict in tools_export_stop_perks.py (create it with s1's
   `scope = SCOPE_FIX.get(k) or scope_of(p)` line in `main()` if s1 has not landed). Document `rested` and slug values in the docstring.
b) proposal-stop-perks-regions-A.md line 272, effect cell becomes:
   `Once a day, the first walk that starts at Flintburrow (the road up to Condor's Crag among them) costs 1 less energy`.
c) Regenerate: `python3 claude/tools_export_stop_perks.py --db <a walk.sh install>/data/game.sqlite` (the --db fills the
   loc slug column; without it every slug becomes '-'). `git diff game/includes/data/stop_perks.txt` must show exactly these 11 rows
   changed (scope column; plus the effect of watchers_trail_mix) on top of what is already merged. Anything else: revert and fix.

### WI9 (medium) Tests: tests/stop_marks_walks.php + tests/stop_marks_walks.sh
Copy the harness of tests/stop_marks_hooks2.php (ok/setg/$latch/$reset/$sleep, CURRENT_USER). .sh like stop_marks_hooks2.sh. Add
`stop_marks_walks` after `stop_marks_hooks2` in .github/workflows/ci.yml DEFAULT_SUITES. It runs on the HOLLOW_OFF install, so set at the
start: `stop_marks_open=1, game_clock_on=1, gnav_on=1, gnav_tiles=1, time_travel=100`; find places by slug/catalogue and routes by query;
print "(... not in this world: skipped)" instead of failing when a place or route is missing. `$walk($from, $route)`: delete the gnome's
expeditions, set location_id/energy 50/game_minute 600/carry 0, `unset($GLOBALS['gclock_ledger'])`, start_expedition, return minutes spent.
Pick a plain route: a `road` from the Maplewold Market with `rk_of()` null where start_expedition succeeds.
1. Off: border_lamp held, marks 0 -> plain 3-section road costs 300. On -> 297 (FAILS on current code: 300).
   (Clear s1's carry row `stop_prog` location 0, k 'carry:F05' in $reset, so every number here starts from no carried part.)
2. Cap: all 23 F05 latched -> pct = walk_mark_pct(...) <= 10 and spent === 300 - intdiv(300 * pct, 100) (whole hundredths: no carry).
3. Floor/no-op: time_travel=1 -> 3 (border_lamp held); time_travel=0 -> 0; game_clock_on=0 -> 0 spent (restore 100 / 1).
4. Slow road: first route with rk kind overgrown/flooded/hazard that start_expedition accepts: base = (100 + rk_start_costs()[0]) * secs;
   spent === base - intdiv(base * pct, 100) or one less (carry), and never under secs.
5. Toll: `rk_toll_apply($u, false, 3, $ids)` -> 297; paid (coins 1000): spent 15 the first time (0.15 carried), and over 7 paid tolls in a
   row the total is 105 - 1 = 104 (the carry pays once it reaches a whole minute); marks off -> 300 / 15.
6. Display: dest_plan(plain leg) game_minutes === 297 and the next walk spends 297; dest_panel contains nice_time(297*60); marks off -> no key, pill unchanged.
7. Late: game_minute 1310 -> still 297 spent.
8. Both ways: tarred_flat_bottom: mark_pct walk Poppywell->Tidecombe 3 (FAILS current: 0), Tidecombe->Poppywell 3, Poppywell->another neighbour 0;
   outrigger + ['we'=>'wind']: Turtleburrow->Shellnook 3, Shellnook->Monsoon Tangle Market 0 (FAILS current: 3); +['we'=>'sun'] 0.
9. Road charges: for each of banana/caulked/saddle/tent find a walk in its region with its land that touches neither its stop -> ready 1
   (FAILS current); a walk in the region without the land -> 0; a walk with the land in another region -> 0.
10. Direction: stile naTown->Hazelmere 1, Hazelmere->Windburrow 0 (FAILS current); flatbread Barleyglen->Windwell 1, reverse 0; watchers
    Flintburrow->Condor's Crag 1, reverse 0; lamp_in_the_window either end 1.
11. Cold plunge (ctx + mark_ctx_rested): no rest -> 0 on a Sauna walk (FAILS current: 1); stop_log rest at the Sauna today (at 1 h ago) ->
    a walk not touching the Sauna 1; then insert a done kind-walk expedition started now -> 0; rest with day '2000-01-01' -> 0.
12. Salt: active kind-walk expedition from Salthollow -> give_find(..exp_scene) adds 1 sea-salt and a line; again -> no more; after $sleep a
    walk TO Salthollow -> none; mark_charges_ready(first_walk...) from Salthollow -> [] (no salt at the start).
13. Pebble: 200 give_find calls during a walk -> no 'a4' stop_mark_use row (FAILS current); mark_walk_coin with the first exp id whose seed
    hits -> +1 coin and a line, a miss id -> ''; arrive() on an inserted expedition whose id hits -> coins +1.
14. Lint: every F05 row and every slice walk charge fits >= 1 walk of the world (either direction, we/dp from its own scope).
Keep green: stop_marks_hooks1/2, roads097, road_kinds, closed_roads, game_clock.

## 4. Order, files, size
Depends on s1 (W1 rounding, W7 A1 order, SCOPE_FIX): run after s1 is merged. Then one doer, serial: WI3+WI5a (stop_marks.php) ->
WI4+WI5b+WI6a (stop_mark_charges.php) -> WI7a-b (stop_mark_hooks.php) -> WI1+WI2 -> WI5c, WI6b, WI7c -> WI8 -> WI9. Sizes: WI1, WI9 medium; rest small.
Overlaps: game/includes/adventure.php (start_expedition, give_find, arrive): the dock agent edits game/adventure.php (the page), not this file,
but check before starting; game/includes/trail_tiles.php `trail_toll` sits next to `trail_stance` (sneak/hunt): coordinate with the dock agent;
stop_marks.php MARK_SCOPE_KEYS / mark_scope_fits, stop_mark_charges.php mark_charge_fits, stop_mark_hooks.php mark_coins_on,
tools_export_stop_perks.py and stop_perks.txt are also touched by other perk slices (data fixes, P7 stop half, A4, rounding):
serialise them and regenerate stop_perks.txt once per merge. ci.yml: one word added.

## 5. ART BACKLOG: none (numbers, text and emoji lines only).

## 6. Risks
- With marks on (the default) every player sees the planner "⏱" switch from real minutes to game minutes in tile walks (D4); intended.
- Rounding: with s1's round-down, a 1% perk on a normal 30-minute walk saves 0.3 min; the carry (`mark_more_kept`) pays 1 minute every
  ~3 walks, while the planner shows 30 (D1). If s1 is NOT merged, `walk_charge_minutes` falls back to `mark_less` (1 min, i.e. 3%).
- The HOLLOW_OFF test world may lack some places (Tidecombe, the Sauna): those checks skip with a line instead of failing.
- Pre-existing, left alone: quick-walk chip and climate % ignore tile walks; Spring in Step does not cut game time; a two-tab duplicate walk
  keeps its game time. Another slice touching mark_charge_fits' walk branch or the give_find hint line: merge by hand.
