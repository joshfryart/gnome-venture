# Plan s4: daily charges, the six todo perks, region-wide charges, partial charge rows

Planner: Opus, 2026-11-29, branch ccr-45ffe12f-9cokuo. Input: `claude/perk-audit.md` P6, P7 (charge half), the A1-A4 table rows. Every claim
re-checked in code and on a probe install (`/tmp/s4/game`, port 9940, walk.sh defaults: trail_on 1, gclock_on 1, hp_persist on).
Doer: Sonnet. Do not touch dock.js/css, dock.php, root `adventure.php`, style.css. Do not bump APP_VERSION. All new code is behind
`mark_hooks_on()` (every helper returns 0/''/[] before any query or random roll), so marks-off play and goldens stay identical.

## 1. Scope (24 perks, all class D)

| Group | Keys | Today |
|---|---|---|
| hook=todo (P6) | cedar_shaving_broom, fire_watch_basket, lamp_at_the_caravan_gate, supper_on_a_banana_leaf, trued_boomerang, bakers_peel | never fire |
| Region stop charges (P7) | says_it_back_twice, the_baboon_has_your_towel, bowl_under_the_bridge, ash_baked_eggs | own stop only (proven: other village of the region 0, own 1) |
| Region road charges (P7) | banana_leaf_thatch, caulked_delta_boat, saddle_on_the_rail, tent_ropes_against_the_wind | only walks touching the stop, land ignored (proven) |
| Walk ends | stile_over_the_hedge, flatbread_for_the_pocket, watchers_trail_mix, salt_crusted_catch, the_cold_plunge | either end fits; cold plunge ignores the rest |
| Act words | driftwood_fence_mended ("mend"), new_rope_on_the_well ("cook") | "mend"/"cook" not act kinds |
| Other partial/wrong | head_in_the_clouds (delve), pebble_in_the_boot (per find), marigold_for_the_teapot (slug) | see W-items |

NOT here: crates_on_the_quay, grilled_fish_night, noodles_sold_from_the_wok (owned by `s2-stalls.md` D5/D6); A1 walk order vs
staff/fireflies (s1 W7). lamp_in_the_window (scope `trig=` only, "starts or ends at Brinewick") must keep working: regression test only.

## 2. Decisions

| # | Question | Choice | Why |
|---|---|---|---|
| D1 | Q5 region-wide charges: data or reword? | Data: give the rows `region=<code>` (code matches text). | `mark_charge_fits` already opens a stop trigger when the scope names a region; 1 small thing a day; impact column already assumed it. |
| D2 | Q6 todo perks: build or reword? | Build all six on real sites; reword where the text names a thing the game lacks. | Each has a site already (dv2_walk, cook_start, trail_roll_event, stop craft act). |
| D3 | cedar_shaving_broom "a craft act that fails gives its ingredients back" | Reword: the first craft act in the Dunewhisper gives ONE of its ingredients back. | Stop crafts and garden crafts cannot fail; all ingredients back of a sure craft = a free item (too strong). |
| D4 | supper_on_a_banana_leaf "cooked at a stop fire" | Reword: the first dish you cook while standing anywhere in the Monsoon Tangle gives one ingredient back; trig `first_dish_cooked`. | No stop fire exists; cooking is the garden kitchen or the camp pot (both via `cook_start`), place = where the gnome stands. Same power as caravan_kettle (tea). |
| D5 | bakers_peel "bread or bake with rye" | Reword: the first bread you cook (group `bread`) comes out with one extra; trig `first_dish_cooked`. | The only rye recipe is kvass (pantry drink): rye bread does not exist. `bread` = 6 recipes (windmill-loaf, flatbreads, buns...); `grain` would be 47 of 95 (too wide). |
| D6 | trued_boomerang "a walk finds nothing" | Build at trail_roll_event's 40% "nothing but the view" branch (tile walks); reword "turns up nothing between two stretches". | The only empty walk event in the game; timer walks always roll an event. |
| D7 | torch perks | Build in dv2_walk: the first step of the day in that delve costs 1 torch less. Scope `delve=<slug>` replaces `to=here`. | `to=here` can never fit a delve ctx. Only when torch > 0 (else nothing to save). |
| D8 | head_in_the_clouds "or delve" | Build: a failed Lore trap problem (solve_problem, exp kind `delve`) in SA is rolled again, same trig. | Anaconda Hollows is the SA delve; 14 problems have lore options. |
| D9 | driftwood "tend or mend act" | Code: words not in the act kinds (`MARK_SLUG_WORDS = ['mend']`) match a whole `_` token of the act slug; `$mkAct` carries `slug`. | Cheap; `mend_board` (check, any type, 2 energy) is offered at the haven. Kind words keep matching kinds only. |
| D10 | new_rope "cook or craft act" | Reword: "the first craft act ... that costs energy costs 1 less (cooking acts are craft acts)". | Every stop cooking act is kind craft, so the code already does it; drop the word "cook". |
| D11 | the_cold_plunge | Build: scope `after=rest_here`; fits any walk once a stop_log rest row at the Sauna exists for today's game day. | "your next walk" after the rest, not a walk from/to it. `after` is not a MARK_SCOPE_KEYS key, so mark_scope_fits ignores it. |
| D12 | stile/flatbread/watchers/salt "ends at"/"starts at" | Walk branch honours `from=here` = start, `to=here` = end, `at=here` or none = either end. watchers reworded (start only, the Crag road starts there). salt reworded: salt at the start. | Deferring salt to the first find touches give_find in 7 callers. |
| D13 | Road "on a <land> road of <region>" | A walk whose start is in the region and either end has that land (mark_ctx_walk as is). | Roads have no land of their own; ends' land is what F20/F05 already use. |
| D14 | bowl_under_the_bridge "common local crop to anyone" | Reword: "the first crop you give to a villager at any stop in Birchbramble Steppe". | "common/local" undefined; site is stop folk only. |
| D15 | pebble_in_the_boot per find | Code: roll once when a walk (exp kind `walk`) arrives; give_find no longer rolls. Text "when you arrive". | Matches "a road walk"; delve/explore finds stop paying it (they were not walks). A4 ceiling unchanged. |
| D16 | Charge used when the effect does not land | A3 gifts are kept when they would be lost (item at max_stack, health full or hp off, energy full); A1 already kept on a free act/walk. | "Charge consumed only when the effect lands". |
| D17 | Two perks fit one single-effect event | New `mark_charge_fire_one`: takes only the first ready charge at re-roll/replay/kept-gift/torch/look-again/ingredient-back sites. | Today each trig has one perk per region, but a second must not burn for nothing. |
| D18 | Data route | `CHARGE_FIX` dict in `claude/tools_export_stop_perks.py` (effect/scope overrides), `HOOK_TODO = set()`, regenerate with `--db`. | Same pattern as s1 `SCOPE_FIX`, s2 `STALL_FIX`; no key overlap with them (checked). |

## 3. Work items

**W1 (small) Data.** `claude/tools_export_stop_perks.py`: `HOOK_TODO = set()` (comment: "all six built 2026-11-29, s4"; keep `hook_of`).
Add `CHARGE_FIX = {key: (effect or None, scope or None)}`; in `main()` after any other slice's override: `e, s = CHARGE_FIX.get(k, (None, None))`,
use `e` for the effect cell and `s` for the scope cell when not None; `raise SystemExit` if a CHARGE_FIX key is not a perk. Entries (copy exactly):
- cedar_shaving_broom: `Once a day, the first craft act you do at Cragmead or anywhere else in the Dunewhisper gives one of its ingredients back` | `region=MENA/trig=craft_ingredients_back`
- fire_watch_basket: None | `delve=fynbos_fire_trails/trig=torch_step_in_a_named_delve`
- lamp_at_the_caravan_gate: None | `delve=snowleopard_ledges/trig=torch_step_in_a_named_delve`
- supper_on_a_banana_leaf: `Once a day, the first dish you cook while you are anywhere in the Monsoon Tangle gives one ingredient back (served on Canopyford's banana leaf)` | `region=SEA/trig=first_dish_cooked`
- trued_boomerang: `Once a day, when a walk in the Coralscatter turns up nothing between two stretches, your gnome looks once more (Oasiswick's boomerang comes back)` | `region=OC/trig=an_empty_walk_find`
- bakers_peel: `Once a day, the first bread you cook (a loaf, buns, flatbread and the like) comes out with one extra (Windburrow's peel)` | `group=bread/trig=first_dish_cooked`
- says_it_back_twice: None | `region=SE/trig=lost_contest_replay`; the_baboon_has_your_towel: None | `region=ESA/trig=lost_contest_replay`
- bowl_under_the_bridge: `Once a day, the first crop you give to a villager at any stop in Birchbramble Steppe is not used up (Mossknoll's bowl)` | `region=EE/trig=first_gift_to_the_stops_folk`
- ash_baked_eggs: None | `region=SE/trig=first_dish_eaten_cooked_at_the_stop`
- banana_leaf_thatch: None | `region=ESA/land=grassland/trig=first_walk_from_to_the_stop`; caulked_delta_boat: None | `region=CSA/land=wetland/trig=first_walk_from_to_the_stop`
- saddle_on_the_rail: None | `region=SA/land=grassland,desert/trig=first_walk_from_to_the_stop`; tent_ropes_against_the_wind: None | `region=MENA/land=desert/trig=first_walk_from_to_the_stop`
- the_cold_plunge: `Once a day, your first walk after a rest act at the Northern Lights Sauna costs 1 less energy` | `after=rest_here/trig=first_walk_from_to_the_stop`
- stile_over_the_hedge: None | `to=here/trig=first_walk_from_to_the_stop`; flatbread_for_the_pocket: None | `from=here/trig=first_walk_from_to_the_stop`
- watchers_trail_mix: `Once a day, the first walk that starts at Flintburrow (the road up to Condor's Crag too) costs 1 less energy` | `from=here/trig=first_walk_from_to_the_stop`
- salt_crusted_catch: `Once a day, the first walk that starts at Salthollow puts one pinch of sea salt (sea-salt) in your satchel` | None
- new_rope_on_the_well: `Once a day, the first craft act at Poppywell that costs energy costs 1 less (cooking acts are craft acts)` | None
- pebble_in_the_boot: `1 in 20 chance a walk between two places turns up a coin when you arrive` | None
- marigold_for_the_teapot: `First visit to the Floating Flower Market each day: one marigold (cut-marigold)` | None
Rule for any new effect text: no single-slug parenthesis except the gift item (mark_charge_gift reads `(slug)`), no "1 energy"/"heals N health" in A2/A3 rows
that do not give that. Regenerate: `python3 claude/tools_export_stop_perks.py --db <fresh walk.sh copy>/data/game.sqlite`. Expected diff: these
22 rows (hook col `todo`->`site` on 6), plus the 6 Cattailmere/Granitegate slug cells (harmless, as s1 notes). If another slice regenerated
first, rebase on it; never hand-edit stop_perks.txt. Overlap: s1 W8, s2 W1 (same file, same main() lines): serialise.

**W2 (medium) Charge engine.** `game/includes/stop_mark_charges.php`.
- Header comment: walk triggers now "a walk that starts (from=here), ends (to=here) or starts or ends (at=here / no place) at the perk's stop; with
  `region=` any walk of that region whose ends fit its land; with `after=rest_here` any walk once you rested at the stop this game day";
  "A3 gifts that would be lost (item at its stack limit, health full, energy full) are kept for later"; "hook=todo: none left".
- `MARK_TRIG_WORDS['first_act_of_a_kind_at_the_stop']`: append `'mend'`. New `const MARK_SLUG_WORDS = ['mend'];` (words that name acts by slug, not kind).
- `mark_charge_fits`: words line becomes
  `if ($words && !in_array((string)($ctx['kind'] ?? ''), $words, true) && !array_intersect(array_intersect($words, MARK_SLUG_WORDS), explode('_', (string)($ctx['slug'] ?? '')))) return false;`
  Walk line becomes:
```php
if ($trig === MARK_TRIG_WALK) {
    if (isset($p['scope']['region']) || isset($p['scope']['after'])) return true;   // a road of the region (region/land checked above) / after a rest there
    $id = (int)$p['loc_id'];
    if ($id < 1) return false;
    [$from, $to] = [(int)($ctx['from'] ?? 0), (int)($ctx['to'] ?? 0)];
    if (isset($here['from']) || isset($here['to'])) return (isset($here['from']) && $from === $id) || (isset($here['to']) && $to === $id);
    return $from === $id || $to === $id;   // at=here or no place: either end
}
```
- `mark_charges_ready`: after the trig check, before fits: `if (in_array('rest_here', $p['scope']['after'] ?? [], true) && !q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND day = ? AND kind = 'rest'", [$uid, (int)$p['loc_id'], gclock_my_date()])) continue;`
- New `mark_charge_lands(int $uid, array $p): bool` (A3 only): bracket slug resolves -> `max_stack <= 0 || qty < max_stack`; else `heals N health` ->
  `hp_on()` and `hp_get(user) [0] < [1]`; else `\b1 (more )?energy\b` -> `energy < max_energy(user)`; else true (the site pays "one extra").
  `mark_charges_take`: first line in the loop `if ($p['family'] === 'A3' && !mark_charge_lands($uid, $p)) continue;`.
- New `mark_charge_fire_one(int $uid, string $trig, array $ctx, ?callable $ok = null): ?array` = first of `mark_charges_ready` (filtered by $ok) taken
  via mark_charges_take, or null.
- New `mark_craft_back(int $uid, array $mkAct, array $ins): string`: `''` unless $mkAct, $ins, `item_id_by_slug($ins[0][0])` and
  `mark_charge_fire_one($uid, 'craft_ingredients_back', $mkAct)`; then `give_item(+1)`, return `'🏅 +1 × <name> back (a lasting mark)'`.
- New `mark_walk_coin(int $uid, array $exp): string`: `''` unless `($exp['kind'] ?? 'walk') === 'walk'` and mark_hooks_on(); else
  `mark_coins_line(mark_coins_on($uid, 'coin_on_a_road_walk', mark_ctx_loc((int)($exp['to_id'] ?? 0))))`.
Edge: a fitting walk perk with loc_id 0 never fits (as today). Hook called twice: mark_daily_use's unique row, unchanged.

**W3 (small) Stop sites.** `game/includes/stops.php`: `$mkAct` (line ~887) add `'slug' => $slug` (only built when marks on; `slug` is not a scope
key, F15/F16 unaffected). Craft case after the ingredients loop: `if (($mkB = mark_craft_back($uid, $mkAct, $ins)) !== '') $lines[] = $mkB;`.
Contest replay (line ~1120): `mark_charges_fire(...)` -> `mark_charge_fire_one(...)`; stop check re-roll (~914) likewise.
`game/includes/stop_folk.php:204`: `$kept = (bool)mark_charge_fire_one($uid, 'first_gift_to_the_stops_folk', mark_ctx_loc((int)$loc['id']), fn($p) => mark_charge_item_ok($p, (string)$item['category']));`
`game/includes/landmarks.php:241`: `mark_charges_fire` -> `mark_charge_fire_one`. Overlap: stops.php `$mkAct` line also gets `fest` (P8 slice) and
s1 W1/W3 edit stops.php: re-read before editing.

**W4 (medium) Cooking.** `game/includes/crafting.php`, new function after cook_start:
```php
/** Lasting marks at a cook (A3: one extra of a dish its scope names; A2: one ingredient back): [extra dishes, lines]. Takes the charges. */
function cook_mark_charges(int $uid, array $r, array $stock): array
{
    if (!mark_hooks_on()) return [0, []];
    $ready = mark_charges_ready($uid, 'first_dish_cooked', mark_ctx_here($uid) + mark_ctx_item((int)$r['output_item_id']));
    $back = 0; foreach ($stock as $s) if ((int)$s['id'] > 0) { $back = (int)$s['id']; break; }
    $pick = [];
    foreach (['A3', 'A2'] as $f) foreach ($ready as $p) if ($p['family'] === $f && ($f === 'A3' || $back)) { $pick[] = $p; break; }
    [$extra, $lines] = [0, []];
    foreach (mark_charges_take($uid, $pick) as $p) {
        if ($p['family'] === 'A3') { $extra = 1; $lines[] = '🏅 One extra (a lasting mark).'; }
        else { give_item($uid, $back, 1); $lines[] = '🏅 +1 × ' . q_val('SELECT name FROM items WHERE id = ?', [$back]) . ' back (a lasting mark).'; }
    }
    return [$extra, $lines];
}
```
In `cook_start` after the ingredient-taking foreach (inside the transaction): `[$mkExtra, $mkLines] = cook_mark_charges($uid, $r, $stock);`; in the pot
loop `$dishes += $mkExtra; $mkExtra = 0;` (first pot only, after mastery/luck); `$info` gets `'mk' => $mkLines`; `$msg .= $mkLines ? ' ' . implode(' ', $mkLines) : '';`.
`craft()` pots-off branch: append `implode(' ', $info['mk'] ?? [])` to the returned message. `game/includes/game_clock.php` gclock_camp_cook:
append the same to its '🍲 ...' line. Edge: rollback undoes the stop_mark_use row (same transaction); qty>1 = +1 once; marks off = no query.

**W5 (small) Torch.** `game/includes/delve_v2.php`, new:
```php
/** A2 lasting marks: 1 when this walk's first step in the delve is free (a charge for it, taken now); 0 when the torch is out or none fits. */
function dv2_mark_free_step(int $uid, array $lm, int $torch): int
{
    if ($torch < 1 || !$lm || !mark_hooks_on()) return 0;
    $s = dv2_slug($lm);
    return mark_charge_fire_one($uid, 'torch_step_in_a_named_delve', ['delve' => [$s, str_replace('-', '_', $s)], 'region' => mark_region_code((int)($lm['region_id'] ?? 0))]) ? 1 : 0;
}
```
dv2_walk: after `$n = count($path);` -> `$free = $n > 0 ? dv2_mark_free_step($uid, (array)$sc['lm'], $torch) : 0;`; loop line ->
`$torch = max(0, $torch - max(0, dv_step_cost($pt) - ($i === 0 ? $free : 0)));`; after `$msg = [];` -> `if ($free) $msg[] = '🏅 A lasting mark: your first step did not burn the torch.';`.
Edge: tapping your own tile (no path) never takes it; a refused walk returns before; a hazard W step saves 1 of its 2.

**W6 (small) Look again.** `game/includes/trail_tiles.php` (require `stop_mark_hooks.php`), new `trail_mark_look_again(array $u, array &$exp): void`:
marks on, `$scene = exp_scene($exp)`, `mark_charge_fire_one((int)$u['id'], 'an_empty_walk_find', ['region' => scene_region_code($scene), 'land' => (string)$scene['land']])`
-> `exp_log($exp, find_popup('🪃 You look once more (a lasting mark): ' . give_find($u, $scene)));`. Call it in trail_roll_event's 40% branch
before `return;`. Edge: a revisited/calm stretch does not roll an event, so nothing fires (correct: nothing was "found").

**W7 (small) includes/adventure.php** (s1 W7 edits start_expedition in the same file: do this after it; the dock agent edits the ROOT adventure.php only).
- solve_problem: after `$total = ...;` insert
  `if ($total < (int)$o['dc'] && ($exp['kind'] ?? 'walk') === 'delve' && mark_hooks_on() && mark_charge_fire_one((int)$u['id'], 'failed_check_at_a_wonder', ['kind' => $stat, 'region' => scene_region_code(exp_scene($exp))])) { $total = d(20) + eff_mod($u, $stat) + calling_perk($u, 'wonder_bonus'); exp_log($exp, '🏅 A lasting mark: rolled again, ' . $total . '.'); }`
  (marks off: short-circuit before d(20), RNG order unchanged).
- give_find: replace the `$hint = (...mark_coins_on(... 'coin_on_a_road_walk' ...))` line with `$hint = '';`.
- arrive(): after the "You arrive" exp_log: `if (($mc = mark_walk_coin((int)$u['id'], $exp)) !== '') exp_log($exp, $mc);`.

**W8 (medium) Tests.** Update `tests/stop_marks_hooks2.php`: line 41 -> `ok('no todo perks left', $todo === [])`; replace the "hook=todo never fires"
block (189-193) with: bakers_peel ready for `['group' => ['bread', 'dish']]`, not for `['group' => ['dish'], 'items' => ['rye']]`.
New `tests/stop_marks_s4.php` + `.sh` (copy hooks2's header, ok/setg/$latch/$reset/$sleep, `$GLOBALS['CURRENT_USER']`; set `stop_marks_open` itself;
any walk.sh install). `$vil(code, notId)` = first village of a region other than an id; `$road(code, land, avoidId)` = a routes row whose `a` is in
the region, one end has the land, neither end is avoidId. Scenarios (F = fails on today's tree; watch each F fail first, then pass):
1. F Catalogue: no hook `todo`; the 22 scope/effect cells of W1 equal the strings above.
2. F says_it_back_twice: ctx `mark_ctx_loc($vil('SE', own)) + ['kind' => 'contest']` ready 1; NA village 0. the_baboon: other ESA village 1.
3. F bowl: `stop_gift($u(), $loc, $folkId, $itemId)` (stop_folk.php:182; folk from `stop_folk` at that stop) of a produce item to folk at another EE stop -> qty unchanged and
   use row; a second gift today to another folk -> qty -1; a non-crop gift first on a new day ($sleep) -> used up, charge still available.
4. F ash_baked_eggs: hp set below max at another SE village, `mark_charges_fire(... mark_ctx_loc(v))` gives a '+2 ❤️' line; after $sleep with hp
   at max -> [] and `mark_daily_available` true (kept); setg hp_persist 0 -> [] and kept.
5. F walks: banana `$road('ESA','grassland',Meadowbottom)` ready 1, a NA grassland road 0, an ESA road with no grassland end 0 (skip if none);
   tent MENA desert, caulked CSA wetland, saddle SA grassland: 1 each. stile: Hazelmere -> other 0, other -> Hazelmere 1. flatbread: to Barleyglen 0,
   from 1 (+1 mesquite-flatbread on take). watchers: ending at Flintburrow 0, from 1. salt: from 1, to 0. lamp_in_the_window: either end 1, neither 0.
6. F cold plunge: walk between two NA places 0; insert stop_log (user, Sauna loc_id, visit_key 's4', day = gclock_my_date(), act 'soak', kind
   'rest', note '', at now()) -> 1; take it; $sleep() -> 0 (yesterday's rest).
7. F driftwood: `mark_act_charges($uid, mark_ctx_loc(TNB) + ['kind' => 'check', 'slug' => 'mend_board'], 2)[0] === 1`; slug `other_thing` -> 2;
   rain_gutter_reeds held, ctx kind check slug `tend_x` -> 2 (slug words only for MARK_SLUG_WORDS).
8. F cook: `cook_mark_charges` with recipe `windmill-loaf` -> [1, 1 line], again [0, []]; a non-bread recipe on a new day -> [0, []] and bakers_peel
   still available. supper: gnome at a SEA village, recipe with stock -> +1 of the first ingredient, 1 line; gnome in NA -> nothing.
   Integration: known recipe (insert user_recipes), give ingredients, `cook_start($u(), $r, 1, 1, true)` on a new day -> cook_pots.dishes = output_qty + 1.
9. F torch: `dv2_mark_free_step($uid, Fynbos landmarks row, 10)` = 1 then 0; Snowleopard row with only fire_watch held 0; torch 0 -> 0 and still available.
10. F look again: insert an active expedition (kind walk, from an OC village to a road neighbour, NOT NULL columns as start_expedition writes them);
   `trail_mark_look_again` adds 1 log line + use row; again: no new line; NA walk: nothing.
11. F head_in_the_clouds: delve expedition (from_id = Anaconda Hollows' landmarks.location_id, kind 'delve'), encounter `{type: problem, id: <a problem
   with a lore option>, dc_bonus: 100}`, `solve_problem` with the lore option -> use row + 'rolled again' in the log; grit option on a new day -> no row;
   same with a NA delve -> no row.
12. F cedar: `mark_craft_back($uid, mark_ctx_loc($vil('MENA',0)) + ['kind' => 'craft'], [['chickpea', 3]])` -> line and +1 chickpea; again ''; NA ctx ''.
13. F pebble: latched, 200 `give_find` calls -> no `a4` stop_mark_use row; `mark_walk_coin` 400 times on a walk exp -> 1..10 coins total (ceiling); delve exp 0.
14. F marigold: first visit (`stop_stamp` as hooks2 does) at the Floating Flower Market -> cut-marigold +1.
15. F land guard: drink_first_question_second with energy = max_energy -> not used; energy - 5 -> +1 and used.
16. Marks off: 2-15 with stop_marks_open 0 give the unchanged numbers and write no stop_mark_use row.
Register `stop_marks_s4` next to `stop_marks_hooks2` in `.github/workflows/ci.yml` line 77; CHANGELOG.md bullet under the top version.

## 4. Order, files, size

Order: W1 -> W2 -> W3, W4, W5, W6 (any order) -> W7 (after s1 W7 lands) -> W8. Large items: none.
| Item | Files | Size |
|---|---|---|
| W1 | claude/tools_export_stop_perks.py, game/includes/data/stop_perks.txt | small |
| W2 | game/includes/stop_mark_charges.php | medium |
| W3 | game/includes/stops.php, game/includes/stop_folk.php, game/includes/landmarks.php | small |
| W4 | game/includes/crafting.php, game/includes/game_clock.php | medium |
| W5 | game/includes/delve_v2.php | small |
| W6 | game/includes/trail_tiles.php | small |
| W7 | game/includes/adventure.php | small |
| W8 | tests/stop_marks_hooks2.php, tests/stop_marks_s4.php, tests/stop_marks_s4.sh, .github/workflows/ci.yml, CHANGELOG.md | medium |
Overlaps: dock agent none (root adventure.php, dock.*, style.css untouched). s1: exporter/stop_perks.txt (W8 there), stops.php, includes/adventure.php
(start_expedition), hooks2/ci.yml/CHANGELOG. s2: exporter/stop_perks.txt, world.php (not touched here). P8 slice: stops.php `$mkAct`.

## 5. ART BACKLOG

None. Every change is a rule or a text line; no perk here needs a picture, icon or drawn look.

## 6. Risks

- Region-wide charges reach more players than one-stop charges: says_it_back_twice/baboon (impact 57/98 in the CSV) now fire at 10 villages.
  Still once a game day; flag for the balance pass.
- stile/flatbread/watchers/salt get narrower (one end only): a player who used them the other way will see them stop.
- pebble no longer pays on delve/explore finds; fewer coins than today (text was "road walk").
- Three slices regenerate stop_perks.txt from one exporter: a doer who regenerates from a stale exporter drops another slice's rows. Serialise.
- `mark_charge_lands` changes all A3 sites: an item gift at its stack limit is now kept, not lost (intended).
- cook_start runs the charge inside its transaction; on PostgreSQL a duplicate stop_mark_use insert aborts the transaction (same pattern as stop acts today).
