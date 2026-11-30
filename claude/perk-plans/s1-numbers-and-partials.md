# Plan s1: number families and partials (lasting marks)

> 2.9.89: the rounding part (D1-D4, W1, the carry) is reverted: see claude/perk-rounding-decision.md.

Planner: Opus, 2026-11-29, branch ccr-45ffe12f-9cokuo (2.9.82). Input: `claude/perk-audit.md` P5, P10, the PARTIAL rows of F03/F09/F11/F14/F20,
the 38-of-540 coverage gap. Every claim below was re-checked in code and on a probe install (`/tmp/s1/game`, port 9910, default settings).
Doer: Sonnet. Do the work items in order. Do not touch dock.js/css, dock.php, style.css. Do not bump APP_VERSION (the orchestrator does).

## 1. Scope

| Group | Keys | Count |
|---|---|---|
| Rounding (P5) | every F row whose site uses `mark_more`/`mark_less` (F01-F09, F12, F15, F18, F19) | rule only |
| F03 PARTIAL | fiddle_in_the_corner, ridge_top_stories, fritters_while_you_wait, liana_rope_triple_plaited, it_says_it_back, after_the_downpour, clapsticks | 7 |
| F09 PARTIAL | windbreak_of_stacked_slate, quiet_as_low_tide | 2 |
| F09 wider-than-text (audit "Code problems", same sites) | relined_ash_pools, trimmed_wicks, rethatched_palm_roof, glazed_against_the_pampas_wind, roped_off_nests, re_caulked_wooden_tubs, tiled_pool_regrouted, roots_off_the_path, thorn_fence_boma, slate_lined_pool, tamarisk_windbreak, re_dug_volcano_pool, swag_rolled_tight | 13 |
| F11 PARTIAL | shrimp_paste_jar | 1 |
| F14 PARTIAL | dice_on_a_saddle_blanket | 1 |
| F20 PARTIAL | re_roped_crag_path, scarab_charm_over_the_door, singed_boot_rack, web_brushed_rafters, wolf_watch_rail | 5 |
| A1 walk order (P10) | every A1 with `trig=first_walk_from_to_the_stop` | site fix |
| Tests | all 311 F rows (generic), the rows above (site scenarios) | 311 |

29 perk rows change behaviour; no effect text changes (every fix makes the code match the text). Not in this slice (other slices own them,
the generic test lists them as known-open): P2 F05 tile walks, P3/P4 F01/F02 stalls (31 rows), P8 F15/F16/F22/F21 conditions, P9 F21 delve slugs.

## 2. Decisions

| # | Question | Choice | Why |
|---|---|---|---|
| D1 | Rounding of awards (XP, garden XP, dish energy, heal, sell coins, stop coins, spot chance) | Exact on average: a per-gnome, per-family carry of the part under one unit (hundredths), paid when it reaches 1. No minimum. Deterministic. | Text becomes true (1% of 2 XP x 50 awards = +1); never stronger than text (cumulative gain <= cumulative exact); no randomness for tests. |
| D2 | Rounding of shown numbers (buy price F02, walk minutes F05, pot seconds F06, boost minutes F08, water seconds F12, fast travel cost F18) | Round DOWN (`intdiv`), no minimum. | Shown before acting and recomputed per view, so a carry would make the shelf price differ from the charge; floor is never stronger than the text. A 1% discount on a 5-coin item saves 0, as 1% of 5 coins is 0.05. |
| D3 | Carry: per day or forever? | Forever (no day key). | It is always under 1 unit, so it never builds up; a daily reset would make every perk a little weaker than its text. |
| D4 | Carry storage | `stop_prog` row `location_id = 0`, `k = 'carry:F03'` etc., `n` = hundredths 0-99. | Table exists (location 0 is already "region-wide"); no schema change; every reader of stop_prog filters by `k`. |
| D5 | F03 "Acts at stops" | New scope key `act`; add_xp passes `act=stop` only while a stop act at the gnome's stop is running (`mark_act_ctx()`). Rows get `/act=stop`. | Cheap, exact; other XP while standing there no longer counts. |
| D6 | F09 rest vs trail rest vs eating | New scope key `heal` = `eat` (health.php), `trail` (rest_heal), `rest` (stop rest act). Rows say which. | Text names the kind of heal; AND-only scopes cannot say "rest act OR trail rest" with existing keys. |
| D7 | windbreak "mountain walks that start at Stoneden" | Keep text; scope `from=here/dp=night/land=mountain/heal=trail`. | Stoneden is a mountain village, the walk ctx land includes the start, so every walk from it is a mountain walk; data says so literally. |
| D8 | F14 dice "Chats" | Pass `kind=chat` at the two chat sites, `kind=gift` at the two gift sites; row gets `kind=chat`. | Two-word change per site; no other F14 row names `kind`. |
| D9 | F20 "the road to <lair>" | New scope key `tokind` (kind of the walk's end), rows `from=here/tokind=lair`. | Verified: each of the 5 stops has exactly one road to a lair (side routes 349, 377, 389, 402, 415 in a fresh world) and it is the named lair; location ids are not stable across installs, kinds are. |
| D10 | F11 shrimp "coast walks that end at" | Gathering on a walk passes the walk's `to`/`route`; row `to=here/land=coast`. | A walk scene's land is the end's landscape (exp_scene), Sandpiperglen is coast, so it fits every walk into it, as the text says. |
| D11 | A1 walk charge vs free walks | Apply A1 after Wayfinder, staff and fireflies; a walk already free keeps its charge (dropped, not spent). | Audit P10; marks-off path identical. Staff first: a staff roll is the existing behaviour, the charge then saves energy on a later walk. |
| D12 | How data rows change | Override dicts `SCOPE_FIX` in `claude/tools_export_stop_perks.py`, then regenerate. | The file header says "do not edit by hand"; one dict other slices can append to. |

## 3. Work items

**W1 (medium) Rounding rule.** File `game/includes/stop_mark_hooks.php`.
- Replace header line "Rounding: a mark that fires moves its number by at least 1 unit." with "Rounding: shown numbers round down (mark_more/mark_less); awards keep the part under one unit per gnome and family and pay it when whole (mark_more_kept), so over time a perk gives exactly its text."
- `mark_more`: `return $pct > 0 && $n > 0 ? intdiv($n * $pct, 100) : 0;` doc "rounded down".
- `mark_less`: `return $pct > 0 && $n > $floor ? max($floor, $n - intdiv($n * $pct, 100)) : $n;`
- New, after mark_less:
```php
/** An award moved by a "more" mark: exact on average. The part under one unit waits per gnome and family (stop_prog, location 0, k carry:<code>, n = hundredths). */
function mark_more_kept(int $uid, string $family, int $n, int $pct): int
{
    if ($pct <= 0 || $n <= 0 || $uid < 1 || !mark_hooks_on()) return 0;
    require_once __DIR__ . '/stops.php';
    $code = mark_family_code($family);
    if ($code === '') return 0;
    $exact = $n * $pct;   // hundredths of a unit
    $k = 'carry:' . $code;
    try {
        $row = q_one('SELECT n FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k = ?', [$uid, $k]);
        $raw = $row ? (int)$row['n'] : 0;
        $tot = max(0, min(99, $raw)) + $exact;
        $left = $tot % 100;
        if (!$row) db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => $k, 'n' => $left, 'data' => null, 'updated_at' => now()]);
        elseif ($left !== $raw && q('UPDATE stop_prog SET n = ?, updated_at = ? WHERE user_id = ? AND location_id = 0 AND k = ? AND n = ' . $raw, [$left, now(), $uid, $k])->rowCount() !== 1) return intdiv($exact, 100);
        return intdiv($tot, 100);
    } catch (PDOException $e) {
        return intdiv($exact, 100);   // another request wrote the carry first: this award without it (never more than the text)
    }
}
```
- `mark_heal`: `return $n + mark_more_kept($uid, 'heal', $n, mark_fx($uid, 'heal', $ctx));`
- Call sites switched to `mark_more_kept` (same line, nothing else changes):
  - `gnome.php` add_xp line ~331: `$n += mark_more_kept($uid, 'xp', $n, $mk);` (F03 ctx: see W2)
  - `gnome.php` add_garden_xp ~382: `$owner = mark_plot_owner($plotId); $n += mark_more_kept($owner, 'gxp', $n, mark_fx($owner, 'gxp', $markCtx));`
  - `gnome.php` eat ~652: `if ($item['category'] === 'food') $n += mark_more_kept($uid, 'meal', $n, $mk);`
  - `health.php` hp_heal_points ~132: `$n += mark_more_kept($uid, 'heal', $n, $mk);` (ctx: see W3)
  - `world.php` sell_to_shop ~599: `$total += min($room, mark_more_kept((int)$u['id'], 'sell', $total, $mk));`
  - `stops.php` stop_rewards ~731: `$n += mark_more_kept($uid, 'stopcoin', $n, mark_fx($uid, 'stopcoin', $act));`
  - `explore.php` ~223: `$discoverChance += mark_more_kept((int)$u['id'], 'spot', $discoverChance, mark_fx(...same ctx...));`
- Keep `mark_more` (floor) at buff_minutes (gnome.php ~464) and water_seconds (garden_logic.php ~873); `mark_less` at F02/F05/F06/F18 unchanged calls.
- Edge cases: marks off -> pct 0 and mark_hooks_on() false -> 0, no query (goldens identical); base 0 -> 0, no query; new gnome -> insert path;
  two perks of one family -> pct already summed and capped by mark_sums, one carry per family; old 7-day perk larger -> mk 0 -> no carry;
  two requests at once -> guarded UPDATE/INSERT fails -> floor only; plot owner 0 (no plot) -> 0; capped heal (hp full) consumes carry, still <= text;
  no game clock involvement (carry has no day), so gclock off or day rollover changes nothing.

**W2 (small) F03 stop acts only.** `stop_marks.php`: add `'act', 'heal', 'tokind'` to MARK_SCOPE_KEYS (keep order, append at end) and add to the
header doc: "act (stop = during a stop act at that stop), heal (eat / rest / trail), tokind (kind of a walk's end: village, lair, wonder...)".
`gnome.php` add_xp, replace `mark_ctx_here($uid)` in the mark_vs_old call by `$xpCtx` built just before it:
```php
$xpCtx = mark_ctx_here($uid);
if ($xpCtx && ($act = mark_act_ctx()) && (int)($act['at'] ?? 0) === (int)($xpCtx['at'] ?? -1)) $xpCtx['act'] = 'stop';   // F03: "acts at stops"
```
Data (W8): the 7 F03 P rows get `/act=stop` appended to their scope. Edge: mark_act_ctx is set in stop_do (stops.php:888) and cleared at :1111, so a
later add_xp in another request never counts; marks off -> `$xpCtx` empty; Up With the Lark / Tailwind (W rows, no `act`) still count every XP.

**W3 (small) F09 kinds of healing.** Context only (no new logic):
- `health.php:130` `mark_ctx_here($uid) + ['heal' => 'eat']`.
- `adventure.php:1303` rest_heal: `+ ['group' => 'trail', 'heal' => 'trail']`.
- `stops.php:1031` rest act: `mark_heal($uid, <pct>, $mkAct + ['heal' => 'rest'])` (do not change `$mkAct` itself; it feeds charges and F22).
Data (W8): windbreak_of_stacked_slate `from=here/dp=night/land=mountain/heal=trail`; quiet_as_low_tide `at=here/dp=dawn/heal=rest`; the 13 region
rest rows: append `/heal=rest,trail`. Unchanged and still right: dry_woodpile `group=trail`, patched_dugouts `to=here/we=rain,storm` (only a trail
rest has `to`), warm_to_the_bones (any heal). Edge: a trail rest leaving Turtleburrow carries `at`=Turtleburrow but `heal=trail` -> quiet does not fit;
a rest act at Stoneden carries no `heal=trail` -> windbreak does not fit; A3 "heals N" gifts go through hp_heal_points -> `heal=eat` (only
unconditioned heal perks apply, as before for them).

**W4 (small) F11 gathering on a walk knows where it ends.** `gathering.php`: new helper above gather_on_walk, used at :135:
```php
/** F11 lasting marks: the context of a gather (its land, where the gnome stands; on a walk also the walk's end and road). */
function mark_ctx_gather(int $uid, string $land): array
{
    $ctx = ['land' => $land] + mark_ctx_here($uid);
    if (mark_hooks_on() && function_exists('active_expedition') && ($ex = active_expedition($uid))) $ctx += ['to' => (int)$ex['to_id'], 'route' => (int)$ex['route_id']];
    return $ctx;
}
```
:135 becomes `if (mark_roll(mark_fx($uid, 'gather', mark_ctx_gather($uid, $land)))) $qty++;`. Data: shrimp_paste_jar `to=here/land=coast`.
Edge: gather.php at a place (no walk) has no `to` -> no fit; marks off -> mark_hooks_on() false -> no expedition query; Trail Sights already pass `to`.

**W5 (small) F14 chats vs gifts.** Add the kind to the ctx passed to mark_friend_extra only: `stop_folk.php:166` `+ ['kind' => 'chat']`,
`stop_folk.php:203` `+ ['kind' => 'gift']`, `friends.php:153` `+ ['kind' => 'chat']`, `friends.php:228` `+ ['kind' => 'gift']`. Data:
dice_on_a_saddle_blanket `from=here/dp=night/kind=chat`. The charge call on stop_folk.php:204 keeps its own ctx (unchanged).

**W6 (small) F20 the road to a lair.** `stop_mark_hooks.php` mark_ctx_walk, after the `to` line:
`if ($toId > 0 && mark_hooks_on() && ($t = mark_loc_row($toId))) $ctx['tokind'] = (string)$t['kind'];` Data: the 5 rows `from=here/tokind=lair`.
Edge: the walk back from the lair (from = lair) does not fit (text: "to"); marks off -> no query; F05/F19 ctx gain an unused key.

**W7 (small) A1 walk charge after free walks.** `adventure.php` start_expedition (lines ~243-251, 291-294). New order:
```php
$cost = $trail ? trail_base_cost($u, $route) : route_energy($u, $route);
$mkWalk = mark_charges_ready(...unchanged...);
$staffWear = null;
$roadFree = $cost === 0;
if ($cost > 0 && staff_free((int)$u['id'])) { ...unchanged body... }
$quick = ...unchanged...; if ($quick) $cost = 0;
$preMk = $cost;
$cost = mark_charge_energy($mkWalk, $cost);   // A1 after Wayfinder, staff and fireflies: a walk already free keeps its charge
```
Return message: `($cost ? '(−' . $cost . ' energy)' : ($roadFree ? '🧭 …' : ($preMk > 0 ? '' : '🦯 …')))` so a walk made free by the charge
says only the mark's "1 energy less" line. Marks off: `$mkWalk = []`, `$preMk === $cost`, same calls in the same order -> identical.
OVERLAP: adventure.php is being edited by the dock agent (sneak/hunt buttons); do W7 after it lands, re-read the lines first.

**W8 (small) Data.** `claude/tools_export_stop_perks.py`: add after HOOK_TODO:
```python
# Scope overrides applied last (perk plans 2026-11-29, claude/perk-plans/). key -> full scope string.
SCOPE_FIX = {
    'fiddle_in_the_corner': 'region=NWE/land=forest,coast/act=stop', ...7 F03 rows: current scope + '/act=stop'...,
    'windbreak_of_stacked_slate': 'from=here/dp=night/land=mountain/heal=trail',
    'quiet_as_low_tide': 'at=here/dp=dawn/heal=rest',
    ...13 F09 region rows: current scope + '/heal=rest,trail'...,
    'shrimp_paste_jar': 'to=here/land=coast',
    'dice_on_a_saddle_blanket': 'from=here/dp=night/kind=chat',
    're_roped_crag_path': 'from=here/tokind=lair', ...same for the other 4 F20 rows...,
}
```
In main(): `scope = SCOPE_FIX.get(k) or scope_of(p)` and use it in the row; `raise SystemExit` if a SCOPE_FIX key is not a perk. Copy each "current
scope" from today's stop_perks.txt column 12 exactly. Regenerate: `python3 claude/tools_export_stop_perks.py --db <fresh install>/data/game.sqlite`.
Expected diff: the 29 scope cells, plus the loc slug of Cattailmere (`v-na-5-1`) and Granitegate (`v-na-6-1`) rows filled (6 rows; they
already matched by name: harmless). Nothing else may change. OVERLAP: other slices add to the same dict and to MARK_SCOPE_KEYS (P8 adds `fest`).

**W9 (medium) Update existing tests** (they encode the old rounding and the wider scopes; all must pass after):
- `tests/stop_marks_hooks1.php` `$reset`: also `q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k LIKE 'carry:%'", [$uid]);`
- line 56-57: `mark_more(10, 1) === 0 && mark_more(250, 1) === 2 && mark_more(1000, 2) === 20 && mark_more(10, 0) === 0 && mark_less(10, 1) === 10 && mark_less(100, 1) === 99 && mark_less(1, 2, 1) === 1 && mark_less(500, 0) === 500 && mark_less(0, 2) === 0`, label "rounded down, no minimum".
- line 70: `min(intdiv($p1, 100), room)`; line 74 and 210: `$off - intdiv($off, 100)`; line 187: `$off + intdiv($off * 2, 100)`.
- F09 lines 122-128: `$heal` must give 10 -> 10 with the EE region rest perk (eating is not a rest); add `mark_heal($uid, 50, mark_ctx_loc((int)$ee['id']) + ['kind' => 'rest', 'heal' => 'rest'])` === 51 with it on and === 50 off.
- lines 130-133: `walk_rest_heal_percent` 50, expect 50 -> 51.
- lines 172-173 F19: `$sum = 0; for ($i = 0; $i < 100; $i++) $sum += mark_more_kept($uid, 'spot', 14, 1);` expect 14 (on), 0 (off).
- lines 214-219 F20: walk Flintburrow -> Condor's Crag (`SELECT id FROM locations WHERE kind = 'lair' AND name = "Condor's Crag"`) = 1; Flintburrow -> $naTown = 0; Crag -> Flintburrow = 0.
- `tests/stop_marks_hooks2.php` line 95 (place-stack ctx): add `'act' => 'stop', 'heal' => 'rest', 'kind' => 'chat', 'tokind' => 'lair'`.

**W10 (medium) New site tests** `tests/stop_marks_s1.php` + `tests/stop_marks_s1.sh` (copy hooks1's header, ok(), setg, $latch, $reset incl. carry,
`$GLOBALS['CURRENT_USER']` like hooks2; HOLLOW_OFF install, toggles stop_marks_open itself). Scenarios (expected numbers):
1. Rounding (fails today: 2 XP -> 3): latch up_with_the_lark; record the XP delta of each of 50 `add_xp($uid, 2, 'test')` calls with marks off
   (`$off[i]`) and on from carry 0 (`$on[i]`); expect `array_sum($on) - array_sum($off) === 1` and the one extra is on call 50 (other bonuses such
   as mentors are in both runs, so compare per call).
2. Carry is per family: latch up_with_the_lark + dry_woodpile; `mark_more_kept(uid,'xp',50,1)` = 0, `mark_more_kept(uid,'heal',50,2)` = 1, then xp again 50,1 -> 1.
3. Floor on shown numbers: porters_crate, `shop_price($u(), 5, 0)` = 5 on and off (fails today: 4).
4. F03 (fails today: 2 outside an act): latch fiddle_in_the_corner; user at a NWE forest/coast village; add_xp 100 with `mark_act_ctx(mark_ctx_loc(v) + ['kind' => 'check'])` = +2; after `mark_act_ctx(null, true)` = +0; act ctx at another stop = +0.
5. F09 windbreak (fails today: 3 at the stop act): night ctx `['dp' => 'night']`; trail rest from Stoneden `mark_fx(heal, mark_ctx_walk(Stoneden, x) + ['group' => 'trail', 'heal' => 'trail', 'dp' => 'night'])` = 3; same at dawn = 0; Stoneden rest act ctx `+ ['heal' => 'rest']` = 0.
6. F09 quiet (fails today: 3 on a trail rest): rest act at Turtleburrow at dawn = 3; trail rest from Turtleburrow at dawn = 0; eating there = 0.
7. F09 region rest row trimmed_wicks at a NWE forest village: rest act 2, trail rest from it 2, eat 0.
8. F11 shrimp (fails today: no `to` in the gather ctx -> 0): insert an `expeditions` row (user, from = a road neighbour of Sandpiperglen,
   to = Sandpiperglen, route id, status 'active', the NOT NULL columns as start_expedition writes them), gnome at the start;
   `mark_fx($uid, 'gather', mark_ctx_gather($uid, 'coast'))` = 3; after deleting the row = 0; with the expedition but to = another village = 0.
9. F14 dice (fails today: 3 on a gift): `['dp' => 'night', 'kind' => 'chat']` at Poppythorpe = 3, `kind => gift` = 0, chat by day = 0.
10. F20: wolf_watch_rail: Tussockgate -> Lair of the Grey Wolf King = 1, Tussockgate -> its road village = 0 (fails today: 1).
11. A1 (fails today): pick the first catalogue row with family A1, `trig` = first_walk_from_to_the_stop, no `region`/`land` in its scope and
   loc_id > 0; gnome at its stop, energy 50, no staff (delete the gnome's `user_items` rows whose item effects contain `"tool":"staff"`, then
   `tool_tier_cache()` reset as tools.php does), `gnav_enter_energy` 1, `ev_quickwalk = 1`; start_expedition on a `kind='road'` route from the stop
   -> energy 50, no `stop_mark_use` row for the key, message has no "energy less". Delete the expedition, `ev_quickwalk = 0`, walk again ->
   energy 50, the row is there, message has "1 energy less" and not "staff". Leave `trail_on()` as installed; if it is off, `route_energy` is used
   and the same numbers hold for a 1-energy road (pick a route with steps < 6).
12. Marks off: each of 1-11 with stop_marks_open 0 gives the off number and writes no `carry:` row.
Watch each "fails today" assertion fail on the unfixed tree first (test-standards rule), then pass.

**W11 (medium) Generic row test** `tests/stop_marks_rows.php` + `.sh` (any walk.sh install). For every catalogue row with family F01-F23:
1. Text number: unit `%` -> first `(\d+)\s*%` in effect; else `\+?(\d+)\s+(?:more\s+|extra\s+)?(max health|torch step|energy|more)`; must equal `abs(size)` (311/311 today).
2. Fires: latch only this row; ctx built from its scope (`here` -> loc_id; from=here -> also `at`; scalar region; every other key -> `[first value]`; we/dp/se -> first value) -> `mark_pct === abs(size)`; then for each scope key a ctx with that key set to `'__none__'` (ids: -1) -> 0.
3. Reachable: constant `MARK_SITE_KEYS` (family -> keys its sites pass, with file:line comments): F01/F02 at,region,land,items,group; F03 +act; F04/F10/F12/F13/F17 items,group; F05/F19/F20 from,at,to,region,land,route,tokind; F06/F07/F08 at,region,land,items,group; F09 walk keys + kind,type,group,heal; F11 at,region,land,from,to,route; F14 at,region,land,items,group,kind; F15/F22 at,region,land,kind,type,group; F16 those + from,to,route; F18/F23 at,region,land; F21 delve,region; always we,dp,se; `from` counts as passed wherever `at` is. Flag: a scope key not passed; region+land with no location of that land in the region; F01/F02 land with no shop of that land in the region; F01/F02 `at/from=here` stop without a shops row; `delve` value not the slug of a delve/lair/wonder name; loc_id 0; values of act (stop), heal (eat,rest,trail), kind for F14 (chat,gift), tokind (an existing locations.kind).
4. `KNOWN_OPEN` = the keys flagged on the tree when you finish (today 33: 22 F01/F02 land rows, 9 village-stall rows, bridge_walkers_lamp, wall_walkers_lamp; probe output in this plan's notes). Flagged and listed -> "open (other slice)" line, not a failure; flagged and not listed -> FAIL; listed and not flagged -> FAIL "remove from KNOWN_OPEN" (so the fixing slice cleans it). Any key outside those 33 being flagged is a bug: fix or report, never list.
Register `stop_marks_s1` and `stop_marks_rows` next to `stop_marks_hooks2` in `.github/workflows/ci.yml` line 77. CHANGELOG bullet under the next version.

## 4. Order, files, size

Order: W1 -> W2..W6 (any order) -> W8 -> W9 -> W10 -> W11; W7 last and only after the dock agent's adventure.php edits are committed.
| Item | Files | Size |
|---|---|---|
| W1 | stop_mark_hooks.php, gnome.php, health.php, world.php, stops.php, explore.php | medium |
| W2 | stop_marks.php, gnome.php | small |
| W3 | health.php, adventure.php (rest_heal), stops.php | small |
| W4 | gathering.php | small |
| W5 | stop_folk.php, friends.php | small |
| W6 | stop_mark_hooks.php | small |
| W7 | adventure.php (start_expedition) | small |
| W8 | claude/tools_export_stop_perks.py, game/includes/data/stop_perks.txt | small |
| W9 | tests/stop_marks_hooks1.php, tests/stop_marks_hooks2.php | medium |
| W10 | tests/stop_marks_s1.php/.sh | medium |
| W11 | tests/stop_marks_rows.php/.sh, .github/workflows/ci.yml, CHANGELOG.md | medium |
Overlaps: adventure.php (dock agent; P2 F05 slice at ~262), stops.php and MARK_SCOPE_KEYS (P8 slice: `fest`, kind scopes), stop_perks.txt and the
generator (every data slice), world.php (P3/P4 stall slice), ci.yml/CHANGELOG (everyone). Serialise W8 regenerations.

## 5. ART BACKLOG

None. No perk in this slice needs a picture, icon or drawn look.

## 6. Risks

- Hot-path writes: one stop_prog read + at most one write per award that has a fitting mark (XP, heals, explore steps). Gnomes without marks pay nothing.
- Players see 1-3% perks "do nothing" on single small awards (now paid later); on prices under 100/pct coins a discount rounds to 0. This is the text, but expect a question.
- hooks1/hooks2 asserts change in W9; a doer who skips W9 turns CI red.
- KNOWN_OPEN couples this test to other slices' progress: whoever fixes a row must remove it from the list in the same change.
- `act` relies on mark_act_ctx being cleared at stops.php:1111; if a later edit moves that clear, F03 region perks would leak to later XP in the request.
- Sights v2 ctx still has no `region` (audit), so region F11/F16 rows pay at gathering.php and stop checks but not on Trail Sights; left as is (not unreachable).

## Notes: KNOWN_OPEN today (probe of W11 step 3 on a fresh 2.9.82 install, `from` counted via `at`)

- F01/F02 land rows, no shop of that land (P3): thirteen_ears_to_the_dozen, repainted_stall_numbers, patched_awnings, leek_by_the_yard,
  restitched_sailcloth_shade, reef_fish_on_the_coals, salt_blocks_squared, caravan_sacks, swept_colonnade, oil_jar_shelf, sunflower_husk_sweep,
  whitewashed_arcade, last_basket_of_the_day, laterite_kerb_stones, red_ochre_stall_posts, restrung_awnings, picketed_caravan_line,
  napa_by_the_cartload, sea_salt_pans, patched_tarpaulins, crated_starfruit, seed_tin_with_a_tight_lid (22)
- village stall, no shops row (P4): smoked_over_alder, scoured_salt_scales, smoke_rack_of_marsh_fish, smoked_catfish_basket, tilapia_on_a_reed,
  bailed_out_flower_boat, bailed_and_balanced, press_stones_rolled_home, preserved_lemon_jar (9)
- F21 (P9): bridge_walkers_lamp (delve slug), wall_walkers_lamp (`to` never passed) (2)
