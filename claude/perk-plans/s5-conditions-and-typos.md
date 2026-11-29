# Perk plan s5: conditions missing from scope + data typos (2026-11-29)

Planner: Opus. Doer: Sonnet, exactly as written. Source: `claude/perk-audit.md` problems 8 and 9, rows F15/F16/F21/F22.
Everything was proved on a scratch install (`/tmp/s5/game`, walk.sh, port 9950): the code and data below were applied to that copy,
`stop_marks_hooks1` stayed all ok, `stop_marks_hooks2` had 1 expected failure (W5 fixes it), the lint printed only the 6 todo rows +
marigold, and the new suite was all ok (8 of its checks FAIL on today's data/code).

## 1. Scope

16 perk keys, 4 families + 1 charge:
- F15 stopcoin: drum_skins_pulled_tight, pandanus_rope_rails
- F16 check: one_very_small_brush, roof_cloth_stretched_tight
- F22 restenergy: dry_bedding_in_the_wet, mossy_pool_lip_scrubbed, steam_up_to_the_chin, capped_bore_no_leaks, rooftop_bed_under_the_stars,
  relined_rift_pool, stew_for_whoever_comes
- F21 torch: storm_lantern_rehung, bridge_walkers_lamp, wall_walkers_lamp (+ same-shape precision fix, no behaviour change:
  root_lantern_rehung, reblown_lamp_glass)
- A3: marigold_for_the_teapot (data owned by s4 `CHARGE_FIX`; s5 only lints it)
- New: a catalogue linter over all 540 rows (`tests/stop_perks_lint.php`).

Audit correction (verified): NWE has ONE delve (Sea-cave Smugglers' Run; every region has 1, NA has 2), so storm_lantern_rehung
`region=NWE` is not "all six NWE delves" today. It still gets the exact `delve=` so it stays right if delves are added.

## 2. Decisions

| # | Question | Choice | Why |
|---|---|---|---|
| D1 | What is a "festival day" at a stop? | A stop calendar day (`stop_calendar.txt` event, `cal` happening), the same test that doubles bar points in `stop_living_after`. New scope key `fest` (value `1`). | Exists, per-stop, deterministic; proposal already planned `fest`. |
| D2 | "Fishing and gathering acts" | New scope key `tag` (act tags). `fish` = the act can pay `fish=` or its name says fish/fishing; `gather` = `stop_act_tags` gather or it can pay `find=`/`crop=`. Row `from=here/tag=fish,gather`. Text kept. | Word tags alone miss "Cast a line" (tag lore); rewards are the honest signal. |
| D3 | "Craft and paint checks" | `at=here/kind=check/tag=craft` ("paint" is a craft word in STOP_TAG_WORDS). Text kept. | Reachable: dress_stone, r_ee_amber_polish are craft-tagged checks at the Painted Egg House. |
| D4 | "Haggle checks" | `at=here/kind=check/tag=trade`; REWORD to "Haggling and trading checks at the Spice Souk are 3% kinder". | Only one act is literally "haggle" and it is not offered every day; trade-tagged checks (haggle, cabbages, mind the stall...) are; text now says exactly that. |
| D5 | "any weather but clear sun" | `we=` every HOLLOW_WEATHER key but `sun` (8). | HOLLOW_WEATHER labels sun "Clear". Narrows (today it fits in sun too). |
| D6 | "cold or rainy" | `we=rain,storm,frost,snow`. | storm = thunder and heavy rain; frost/snow = cold. |
| D7 | "hot, sunny or cloudy" / "windy, hot or clear" | `we=heat,sun,cloud` / `we=heat,wind,sun`. | Adds the missing word only. |
| D8 | relined_rift_pool "after dawn" | REWORD to "at dawn", keep `dp=dawn`. | Ambiguous; dawn,day,dusk,night would triple it. Rewording never strengthens. |
| D9 | mossy_pool_lip_scrubbed "while the mist is in" | `se=autumn,winter` only; mist stays flavour. | Adding `we=fog` too would make it near-dead. |
| D10 | stew "by day" typo | Fix the exporter bug (regex strips the y of "day"), no override. | Root cause; only this row has "by day" (checked). |
| D11 | F21 delve names | Explicit `delve=<landmark slug, underscores>` for storm, bridge (`the_canopy_bridges`), wall (`the_long_wall_walk`), root, reblown. | `dv2_fuel` passes only delve + region; slugs come from the landmark name. |
| D12 | Which clock does a stop act read? | `mark_ctx_act` puts the stop's `stop_now()` we/dp/se in the ctx. | The act's own offer uses stop_now (honours `stop_daypart_force`); perk and offer now agree. Same as the fallback otherwise. |
| D13 | Data route | `COND_FIX = {key: (effect or None, scope or None)}` in `claude/tools_export_stop_perks.py`, regenerate with `--db`. | File says "do not edit by hand"; s1 SCOPE_FIX / s2 STALL_FIX / s4 CHARGE_FIX use the same pattern; no key overlap (checked). |
| D14 | marigold `(marigold)` | Owned by s4 W1 (`(cut-marigold)` via CHARGE_FIX). If s4 has not landed, add the same effect to COND_FIX; identical value, harmless. | One owner; the lint fails until it is fixed. |
| D15 | hook=todo rows in the lint | Fail on any todo row except a shrinking allow-list of today's 6; an allow-listed key that is no longer todo also fails ("stale"). | s4 builds them; the lint guards new ones now and tightens itself when s4 lands. |
| D16 | Runtime guard for an A3 bracket slug that resolves to nothing | None; the lint is the guard. | Keeps stop_mark_charges.php (s3/s4 territory) untouched. |

## 3. Work items

### W1 (small) Scope grammar: `tag`, `fest`
File `game/includes/stop_marks.php`:
- `MARK_SCOPE_KEYS`: append `'tag', 'fest'` at the end (keep order; other slices append `act`, `heal`, `tokind`, `rested`: merge, do not drop).
- Header doc, the `$ctx keys` paragraph: add "tag (act tags: STOP_TAG_WORDS keys + MARK_ACT_EXTRA_TAGS), fest (['1'] on a stop calendar
  day, [] otherwise; only stop acts pass it)".
- `mark_scope_fits` needs no change: `default => $ctx[$k] ?? null`; a missing key = no fit, `fest => []` = no fit (proved).
Edge: marks off -> no ctx is built (W2), helpers return 0 first. No existing row uses tag/fest (lint checks keys).

### W2 (small) Act context: `mark_ctx_act`, `mark_act_tags`, `stop_fest_today`
File `game/includes/stops.php`, insert directly above `function stop_now`:
```php
/** A calendar day (a festival) at this stop on the gnome's game day (the day that doubles bar gains). */
function stop_fest_today(array $loc, ?array $now = null): bool
{
    $now ??= stop_now($loc);
    return !empty(stop_happenings()[(string)($now['hp'] ?? '')]['cal']);
}
```
In `stop_do` replace the whole `$mkAct = mark_hooks_on() ? mark_ctx_loc(...) + [...] : [];` line (now ~887) with
`$mkAct = mark_ctx_act($loc, $a, $energy);   // lasting marks: this act (place, kind, type, tags, festival, the stop's clock)`.
File `game/includes/stop_living.php` `stop_living_after`: `$fest = stop_fest_today($loc);` (pure refactor, same value).
File `game/includes/stop_mark_hooks.php`, insert above the `// ---- one-line hooks` divider:
```php
const MARK_ACT_EXTRA_TAGS = ['fish', 'gather'];   // tag= values beyond STOP_TAG_WORDS (mark_act_tags)

/** An act's tags for tag= scopes: stop_act_tags, plus fish (it can pay fish, or its name says fishing) and gather (it can pay a find or a crop). */
function mark_act_tags(array $a): array
{
    $tags = stop_act_tags($a);
    $rw = (string)($a['win'] ?? '') . ',' . (string)($a['lose'] ?? '');
    if (preg_match('/(^|,)\s*fish=/', $rw) || preg_match('/\bfish(ing)?\b/', strtolower((string)($a['name'] ?? '')))) $tags[] = 'fish';
    if (preg_match('/(^|,)\s*(find|crop)=/', $rw)) $tags[] = 'gather';
    return array_values(array_unique($tags));
}

/** The context of a stop act (stop_do): place, kind, stop type, energy group, act tags, festival day, the stop's clock. [] while marks are off. */
function mark_ctx_act(array $loc, array $a, int $energy): array
{
    if (!mark_hooks_on()) return [];
    $now = stop_now($loc);
    return mark_ctx_loc((int)$loc['id']) + ['kind' => (string)($a['kind'] ?? ''), 'type' => stop_type_of($loc), 'group' => $energy > 0 ? ['energy'] : [],
        'tag' => mark_act_tags($a), 'fest' => stop_fest_today($loc, $now) ? ['1'] : [], 'we' => (string)$now['we'], 'dp' => (string)$now['dp'], 'se' => (string)$now['se']];
}
```
Edge cases: called once per stop_do (before the transaction), so the F15 hook in `stop_rewards` (stops.php ~731, reads `mark_act_ctx()`)
and F16/F22/F09 all see the same ctx; a collect that pays twice (set done) gets the 3% on each payout (per reward, as the text says);
`GV_TEST_NO_CALENDAR` -> never fest; game clock off -> stop_now falls back to the Hollow clock (same as before); a visitor/guest never
reaches stop_do with uid 0 (stop_marks_active false); acts that pay no coins get nothing from F15 (nothing to multiply).
Overlap: s1 W2/W3 also touch the F09 heal call (stops.php ~1031) and `mark_act_ctx`; this item changes only the `$mkAct` line.

### W3 (small) Data: exporter + regenerate
File `claude/tools_export_stop_perks.py`:
a) Bug fix in `scope_of`, the `found = sorted({...})` set: the element becomes
   `'day' if m == 'by day' else re.sub(r'(y|s)$', '', m).replace('hot', 'heat').replace('sunn', 'sun')` (drop the old `.replace('by day', 'day')`).
b) Add after HOOK_TODO / `hook_of` neighbours (next to the other slices' dicts):
```python
# Perk plan s5 (claude/perk-plans/s5-conditions-and-typos.md): conditions the text names. key -> (effect or None, scope or None).
COND_FIX = {
    'drum_skins_pulled_tight': (None, 'at=here/fest=1'),
    'pandanus_rope_rails': (None, 'from=here/tag=fish,gather'),
    'one_very_small_brush': (None, 'at=here/kind=check/tag=craft'),
    'roof_cloth_stretched_tight': ('Haggling and trading checks at the Spice Souk are 3% kinder', 'at=here/kind=check/tag=trade'),
    'dry_bedding_in_the_wet': (None, 'from=here/we=cloud,rain,storm,frost,heat,wind,fog,snow'),
    'mossy_pool_lip_scrubbed': (None, 'at=here/se=autumn,winter'),
    'steam_up_to_the_chin': (None, 'we=rain,storm,frost,snow/at=here'),
    'capped_bore_no_leaks': (None, 'from=here/we=heat,sun,cloud'),
    'rooftop_bed_under_the_stars': (None, 'we=heat,wind,sun/at=here'),
    'relined_rift_pool': ('Rest acts at Pinecombe give 1 more energy at dawn', None),
    'storm_lantern_rehung': (None, 'delve=sea_cave_smugglers_run'),
    'root_lantern_rehung': (None, 'delve=mangrove_root_maze'),
    'reblown_lamp_glass': (None, 'delve=anaconda_hollows'),
    'bridge_walkers_lamp': (None, 'delve=the_canopy_bridges'),
    'wall_walkers_lamp': (None, 'delve=the_long_wall_walk'),
}
```
   In `main()` (where the row is appended; compose with the other slices' overrides, COND_FIX applied after them, keys do not overlap):
   `fx, sc = COND_FIX.get(k, (None, None))`; effect cell `fx or p.effect.replace('|', '/').replace('`', '')`; scope cell `sc or scope_of(p)`.
   After the loop: `raise SystemExit(f'COND_FIX key {x} is not a perk')` for any COND_FIX key not in `keys`.
c) Header: after the 3rd `f.write` header line add two lines:
   `# scope keys (stop_marks.php MARK_SCOPE_KEYS): from to at region land type kind group items delve route we dp se tag fest (+ keys other slices add); here = the perk's own stop.`
   `# we: sun cloud rain storm frost heat wind fog snow; dp: dawn day dusk night; se: spring summer autumn winter; tag: STOP_TAG_WORDS + fish gather; fest=1: a stop calendar day; delve: landmark name, lower case, underscores.`
d) Mirror the two rewordings in the source md (so the audit tools agree): `claude/proposal-stop-perks-regions-B.md` line 234 effect
   cell -> D4 text; `claude/proposal-stop-perks-regions-C.md` line 86 effect cell "after dawn" -> "at dawn".
e) Regenerate: `python3 claude/tools_export_stop_perks.py --db <walk.sh install>/data/game.sqlite`. Expected diff vs today: exactly the
   16 rows below + the 6 Cattailmere/Granitegate loc-slug cells (already matched by name). Nothing else.
   Rows (key | effect if changed | scope): stew_for_whoever_comes `dp=day,dusk/at=here`; the 15 COND_FIX rows as above.
Edge: never regenerate without `--db` (every slug cell becomes `-`). Serialise with s1/s2/s3/s4 regenerations (one at a time, rebase, re-run).

### W4 (medium) Catalogue linter: `tests/stop_perks_lint.php` + `tests/stop_perks_lint.sh`
Shape like `tests/stop_marks_hooks1.php` (bootstrap the installed GAME dir given as argv[1]; require stops.php, delve_v2.php).
`.sh`: `php -d session.save_path=/tmp $HERE/stop_perks_lint.php $GAME` (ci form: `GAME PORT ROUTER`). Prints `BAD <key>: <why>` per
problem, then the summary `540 rows, N problems`; exit 1 if N > 0. Works with `stop_marks_open` 0 or 1 (it never needs marks on).
Vocab (read live, never hard-coded): we/dp/se = keys of HOLLOW_WEATHER / HOLLOW_DAYPARTS / HOLLOW_SEASONS; region = `regions.code`;
land = distinct non-empty `locations.landscape`; type = keys of `stop_types()`; kind = distinct `stop_acts.kind` + `chat`, `gift` (s1 F14);
tag = keys of STOP_TAG_WORDS + MARK_ACT_EXTRA_TAGS; fest = `1`; items = `items.slug` + `plants.slug`; delve = for each `landmarks`
row with kind `delve`: `str_replace('-', '_', dv2_slug($lm))` (also accept the dashed form); page = values of MARK_FLAG_PAGES.
Checks per catalogue row:
1. `loc_id` 0 -> "no place". 2. Each scope key other than trig/page must be in MARK_SCOPE_KEYS (runtime) -> "unknown key k".
3. Each value of a vocab key above (skip `here`) must be in its vocab -> "k=v not in vocab" (catches `dp=by da`, `delve=canopy_bridges`).
4. Unreachable class, F rows only: key must be in `FAMILY_KEYS[family]`, or be we/dp/se, or be `from` when the family passes `at`:
```php
$L = ['at', 'region', 'land']; $W = ['from', 'to', 'route']; $I = ['items', 'group']; $ACT = ['kind', 'type', 'group', 'tag', 'fest'];
// What each family's call sites pass (perk-audit.md site table). A slice that adds a key to a site adds it here.
// write as $FAMILY_KEYS = ['F01' => [...$L, ...$I], ...]:
// F01,F02 L+I; F03 L+['act']; F04 I; F05 L+W; F06,F07,F08 L+I; F09 L+W+ACT+['heal']; F10,F12,F13,F17 I; F11 L+W;
// F14 L+I+['kind']; F15 L+ACT; F16 L+W+ACT; F18,F23 L; F19 L+W; F20 L+W+['tokind']; F21 ['delve','region']; F22 L+ACT.
```
   -> "k= never passed to Fxx" (catches wall_walkers_lamp `to=`).
5. D rows: every `trig=` value appears quoted (`'value'`) in some `game/*.php` or `game/includes/*.php` source -> "trig=t no call site".
6. F rows (flags): every `page=` value is in MARK_FLAG_PAGES values.
7. Every `(slug)` in the effect (regex `/\(([a-z0-9]+(?:-[a-z0-9]+)*)\)/`; "(looks only)" never matches) is an `items.slug` -> "bracket (s) no item".
8. `hook=todo`: fail unless the key is in `$TODO_PENDING = ['bakers_peel', 'cedar_shaving_broom', 'fire_watch_basket', 'lamp_at_the_caravan_gate',
   'supper_on_a_banana_leaf', 'trued_boomerang']` (comment: "s4 builds these; this list may only shrink"); a listed key whose row is not
   todo -> "stale TODO_PENDING entry" (if s4 already landed, write the list empty).
9. Keys/value pairs duplicated within a row are impossible (parse map) - no check.
Expected: on today's data: 4 problems besides todo-allowed ones (bridge delve, stew dp, marigold bracket, wall to=); after W3 + s4's
marigold: 0. Prototype proved exactly these (`/tmp/s5/lint.php`). Fails-on-current test: run it before W3 and see the 4 BAD lines.

### W5 (small) Fix `tests/stop_marks_hooks2.php` line ~88 (it picks the first F15 `at=` row, now drum_skins with `fest=1`)
After `$p = $cat[$atKey];` add `$own = array_intersect_key($p['scope'], array_flip(['fest', 'tag']));` and add `+ $own` to the first
`mark_pct(...)` ctx (`mark_ctx_loc($p['loc_id']) + ['group' => ['energy'], 'kind' => 'check'] + $own`). Without it: FAIL (proved).

### W6 (medium) New suite `tests/stop_marks_conditions.php` + `.sh` (hooks1 harness: ok()/setg()/latch by catalogue, `exit($fails ? 1 : 0)`)
Set `stop_marks_open=1` at start, restore 0 and `weather_force=''`, `season_force=''`, `stop_daypart_force=''` at the end; delete the
gnome's stop_marks rows. `$at($k)` = `mark_ctx_loc($cat[$k]['loc_id'])`. Latch only the keys named per block. Expected (all proved):
1. drum_skins_pulled_tight: ctx `+kind=check,fest=[]` -> 0; `fest=['1']` -> 3; no fest key -> 0. (today 3/3/3: FAILS on current code)
2. pandanus_rope_rails: `tag=['fish']` 3, `['gather']` 3, `['play']` 0.
3. one_very_small_brush: `kind=check,tag=[craft]` 3; `kind=craft,tag=[craft]` 0; `kind=check,tag=[fix]` 0. Same pattern roof_cloth with trade: 3/0/0.
4. F22 weather table, ctx `$at + type=<row type>` + explicit `we`: steam snow 1, frost 1, storm 1, rain 1, sun 0; capped cloud 1;
   rooftop sun 1; dry_bedding sun 0, cloud 1, heat 1; mossy `se=autumn` 1, `se=spring` 0; stew `dp=day` 1, `dp=dawn` 0; relined `dp=dawn` 1, `dp=day` 0.
5. Stacking: latch steam_up_to_the_chin + scrubbed_pools (W, type=spring): Cragholt `type=spring, we=snow` -> 2 (world 1 + place 1, F22 cap 2);
   `we=sun` -> 1. Latch steam + capped_bore (two P rows) at Cragholt snow -> 1 (capped is at=Miragewell; place stack F22 = 1).
6. mark_ctx_act integration: Cragholt loc row, act `stop_acts()['soak']`, latch steam: `setg('weather_force','snow')` -> ctx `we`='snow'
   and mark_fx 1; `weather_force=sun` -> 0. `stop_daypart_force=dawn` -> ctx dp 'dawn'. Marks off -> `mark_ctx_act(...) === []`.
7. Tags: `mark_act_tags(stop_acts()['w3_landing_net'])` has fish; `r_oc_reef_flat` has gather; `cast_a_line` has fish; `ringtoss` has neither.
8. Festival ctx is date-proof: `(mark_ctx_act($drum, kettle, 0)['fest'] === ['1']) === (stop_cal_event($drum, gclock_my_date()) !== null)`;
   and `stop_fest_today($drum)` equals the same bool. (Never assert a fixed festival date: today's date decides.)
9. F21 torch: latch wall, bridge, storm; for The Long Wall Walk, The Canopy Bridges, Sea-cave Smugglers' Run: `dv2_fuel(uid,'small',$lm)`
   on minus off = 1; Hollow Peak = 0 (today wall and bridge are 0: FAILS on current code). Root/reblown: their delve on = +1.
10. Source guard: `str_contains(file_get_contents(APP_ROOT.'/includes/stops.php'), 'mark_ctx_act($loc, $a, $energy)')`.
11. Day rollover / hook twice: F15/F16/F22 are not charges (no daily use); calling mark_fx twice gives the same number (assert drum 3 twice).
Print `all ok` / `N FAILED`.

### W7 (small) Wiring + notes
`.github/workflows/ci.yml` line ~77 suite list: add `stop_perks_lint stop_marks_conditions` after `stop_marks_hooks2`.
`CHANGELOG.md` (unreleased section): one line "Lasting marks: 15 perks now check the condition their text names (festival days, act
kinds, weather, season, day part, named delves); catalogue linter `stop_perks_lint`." `claude/IMPLEMENTATION-STATUS.md` perk hooks row:
add "conditions fixed (s5)".

## 4. Order, files, size

Order: W1 -> W2 -> W3 -> W5 -> W4 -> W6 -> W7 (W4 can be written any time, it only passes after W3 + s4 marigold or the D14 fallback).
Run before handing back: hooks1, hooks2, stop_marks_conditions, stop_perks_lint on one walk.sh install (`stop_marks_open` 0 install, the
suites switch it on), plus `bash tests/ci_suites.sh stop_marks_hooks1 stop_marks_hooks2 stop_perks_lint stop_marks_conditions`; goldens unchanged
(marks-off path: `$mkAct` is [] as before, no new query).

| Item | Files | Size |
|---|---|---|
| W1 | game/includes/stop_marks.php | small |
| W2 | game/includes/stops.php, game/includes/stop_living.php, game/includes/stop_mark_hooks.php | small |
| W3 | claude/tools_export_stop_perks.py, claude/proposal-stop-perks-regions-B.md, claude/proposal-stop-perks-regions-C.md, game/includes/data/stop_perks.txt | small |
| W4 | tests/stop_perks_lint.php, tests/stop_perks_lint.sh (new) | medium |
| W5 | tests/stop_marks_hooks2.php | small |
| W6 | tests/stop_marks_conditions.php, tests/stop_marks_conditions.sh (new) | medium |
| W7 | .github/workflows/ci.yml, CHANGELOG.md, claude/IMPLEMENTATION-STATUS.md | small |

Overlaps: dock agent (dock.js/css, dock.php, adventure.php, style.css): NONE of these files. Other perk slices: stop_marks.php
MARK_SCOPE_KEYS (s1 act/heal/tokind, s3 rested), stop_mark_hooks.php (s1/s3), stops.php (s1 heal ctx ~1031), the exporter +
stop_perks.txt (s1 SCOPE_FIX, s2 STALL_FIX, s3, s4 CHARGE_FIX: serialise regenerations), stop_marks_hooks2.php (s1/s3/s4 edit it too),
ci.yml/CHANGELOG (everyone). The lint's FAMILY_KEYS already lists the keys s1 adds; TODO_PENDING ties to s4.

## 5. ART BACKLOG

none (no perk in this slice draws anything).

## 6. Risks

- Regenerating without `--db`, or two slices regenerating in parallel, rewrites every loc-slug cell or loses a dict: one regeneration at a time.
- `tag` words are heuristics (STOP_TAG_WORDS substrings): a new act may gain/lose craft/trade/gather. The perks stay "at most the text";
  the suite pins named acts so drift shows.
- Festival days depend on the real calendar date; any test asserting a fixed fest result would flake (W6.8 is date-proof by design).
- Narrowing: dry_bedding, mossy, drum, pandanus, brush, roof cloth now fire less than today (text was always narrower); players holding
  them see a smaller effect. No currency, no fail state, impact column unchanged.
- `stop_now()` per stop act adds a happening roll only when marks are on (cached data files; no new table query beyond what the stop page does).
- If s4 lands after s5 and does not empty TODO_PENDING, the lint goes red with "stale" lines: that is intended (tell s4's doer).
