# Plan s2-stalls: make the 34 stall perks reachable (audit P3, P4, plus noodles_sold_from_the_wok)

Planner: Opus. Doer: Sonnet, follow this exactly. Base: branch ccr-45ffe12f-9cokuo. Read `claude/perk-audit.md` P3/P4 first.
Do not touch dock files (dock.js/css, dock.php, adventure.php, style.css): another agent edits them. Nothing in this plan needs them.

## 1. Scope (34 perks)

Verified on a fresh install (`/tmp/s2stalls`, probe loop over every seed shop x items): all 33 below give 0% / never fire today.
Shops exist only at the 14 market towns (one `seeds` shop each, plus pet shops, EA florist) and the hub (Mossbottom, no region).
Market towns have `landscape=''` and `zone_id` NULL, and every region shop sells only seeds + 1 guide (EA also flowers).

- **P3, 22 region rows (F01 x12, F02 x10)**, scope `region=XX/land=...` never fits: thirteen_ears_to_the_dozen, repainted_stall_numbers (CA);
  patched_awnings, leek_by_the_yard (NWE); restitched_sailcloth_shade, reef_fish_on_the_coals (CB); salt_blocks_squared, caravan_sacks (SA);
  swept_colonnade, oil_jar_shelf (SE); sunflower_husk_sweep (EE); whitewashed_arcade, last_basket_of_the_day (MENA); laterite_kerb_stones (WCA);
  red_ochre_stall_posts (ESA); restrung_awnings, picketed_caravan_line (CSA); napa_by_the_cartload, sea_salt_pans (EA);
  patched_tarpaulins, crated_starfruit (SEA); seed_tin_with_a_tight_lid (OC).
- **P4, 9 village/haven stall number rows**: F01 smoked_over_alder, scoured_salt_scales, smoke_rack_of_marsh_fish, smoked_catfish_basket,
  tilapia_on_a_reed, bailed_out_flower_boat, bailed_and_balanced; F02 preserved_lemon_jar, press_stones_rolled_home.
  Extra defects found while verifying: scoured_salt_scales, smoke_rack_of_marsh_fish, tilapia_on_a_reed name items but have no `items=`;
  bailed_and_balanced says "dishes" but has no `group=dish`; the two F02 rows name bread/oil/salt/jars, which no shop in the game sells.
- **P4, 2 charges**: A3 crates_on_the_quay (scope has only `trig=`, so MARK_TRIG_STOP needs ctx at = Driftmead, no shop), A4 grilled_fish_night
  (own-stop A4 rule in `mark_coins_on`, needs at = Driftglen).
- **noodles_sold_from_the_wok (A4, WRONG)**: fires on the first sale of any item at the Monsoon Tangle Market; text says first dish.

## 2. Decisions (owner did not answer Q4; decided here)

| # | Question | Choice | Why |
|---|---|---|---|
| D1 | P3: derive a market's land from its region's zones, or reword? | Reword to "Stalls at <the X Market> ..." and scope `region=XX` (drop `land=`) | A market is in no zone; deriving land = all region zones gives exactly the same behaviour while keeping text that implies a zone split that does not exist. Data only. |
| D2 | P4: add shops to villages, hook stop acts, or move to the region market? | Move to the region's market town shop (`region=XX`), reword naming the market and keeping the stop's flavour | Adding shops is large (stock, staff, hours, UI). Stop `buy`/`snack` acts are not "shops" and would also pull in every world F02 perk. |
| D3 | F02 rows whose goods no shop sells (bread/oil, salt/jars) | Retarget to two seeds the region market really stocks, named in the text | Never remove a perk; a seed discount is the only reachable F02 at that market. Same 3%, same tiny impact. |
| D4 | P4 item lists with no scope (salt/shells, perch/minnow, carp/trout, dishes) | Add `items=`/`group=dish` so they are not wider than text | Never stronger than the text. Note: `items=` also matches dishes cooked from the item (mark_ctx_item adds recipe ingredients), e.g. smoked-trout counts as trout; accepted. |
| D5 | crates_on_the_quay text already says "any stall in Olivewhistle Shore" | Make code match: scope `region=SE` | Cheap; `mark_charge_fits` already opens a region-named stop trigger. The region has one stall, so the power is what the text says. |
| D6 | grilled_fish_night / noodles | `region=WCA` / `region=SEA/group=dish`, text names the market | Same shape as D2; `mark_coins_on` treats a perk naming `region` as non-own. A non-dish sale must not use up the noodles charge (it does not: the scope check runs before `mark_daily_use`). |
| D7 | Pet shops | Not stalls: unchanged (they price in `catfish_pets.php`, never through `shop_price`/`sell_to_shop`) | Pricing room things through marks is a separate system; text says "stalls". |
| D8 | Hub (Mossbottom) shops | No change: no region, so none of the 34 fit there | Every new text names a region market. |
| D9 | Back room / bottom drawer / special order prices | F02 applies (they already go through `shop_price` with the same shop id) | They are that stall's goods. |
| D10 | Seed-ladder special order and the A3 "first seed you buy" | Fire `mark_buy_charges` in `seed_ladder_order` | It is a seed bought at the stall; today it silently skips the charge. Behind `mark_hooks_on()`; returns '' when off. |
| D11 | Market-day wanted-goods sale (`market_sell_wanted`, shopId 0) | Unchanged: not a stall, no region ctx | Passing a shop id would also switch on the Journey sell bonus (changes marks-off behaviour). |
| D12 | Data edit route | A `STALL_FIX` dict in `claude/tools_export_stop_perks.py`, then regenerate `stop_perks.txt` | The txt says "do not edit by hand"; a named per-slice dict avoids merge fights with other slices editing the proposal md files. |
| D13 | `impact` column | Leave as is | Not read by game code (grep `['impact']`: no hits). |
| D14 | Stacking at one market | Existing caps: place stack 4 (MARK_PLACE_STACK_DEFAULT), world cap 5 | e.g. Mistmoor fish: smoked_over_alder 3 + patched_awnings 2 = 4. No new cap. |

## 3. Work items

### W1 (small) Data: `claude/tools_export_stop_perks.py` + regenerate `game/includes/data/stop_perks.txt`
Add after HOOK_TODO:
```python
# s2-stalls (claude/perk-plans/s2-stalls.md): stall perks moved onto the region's market town shop, text says so. key -> (effect, scope)
STALL_FIX = { ...34 entries below... }
```
In `main()`, before `rows.append(...)`: `eff, scp = STALL_FIX.get(k, (p.effect.replace('|', '/').replace('`', ''), scope_of(p)))` and use
`eff`, `scp` in the row. After the loop: `missing = set(STALL_FIX) - keys; if missing: raise SystemExit(f'STALL_FIX keys not in catalogue: {missing}')`.
Entries (effect | scope), copy exactly:

Region rows, F01 effect `Stalls at <M> pay 2% more for what you sell`, F02 effect `Stalls at <M> charge 2% less`, scope `region=<code>`:

| key | fam | code | <M> |
|---|---|---|---|
| thirteen_ears_to_the_dozen | F01 | CA | Maizehollow Market |
| repainted_stall_numbers | F02 | CA | Maizehollow Market |
| patched_awnings | F01 | NWE | Mistmoor Market |
| leek_by_the_yard | F02 | NWE | Mistmoor Market |
| restitched_sailcloth_shade | F01 | CB | the Sunsprinkle Isles Market |
| reef_fish_on_the_coals | F02 | CB | the Sunsprinkle Isles Market |
| salt_blocks_squared | F01 | SA | the Rainroot Reaches Market |
| caravan_sacks | F02 | SA | the Rainroot Reaches Market |
| swept_colonnade | F02 | SE | Olivewhistle Shore Market |
| oil_jar_shelf | F01 | SE | Olivewhistle Shore Market |
| sunflower_husk_sweep | F01 | EE | Birchbramble Steppe Market |
| whitewashed_arcade | F01 | MENA | the Dunewhisper Market |
| last_basket_of_the_day | F02 | MENA | the Dunewhisper Market |
| laterite_kerb_stones | F01 | WCA | the Greatcanopy Market |
| red_ochre_stall_posts | F01 | ESA | Thornacre Savanna Market |
| restrung_awnings | F01 | CSA | Spicepeak Market |
| picketed_caravan_line | F02 | CSA | Spicepeak Market |
| napa_by_the_cartload | F01 | EA | Blossomreach Market |
| sea_salt_pans | F02 | EA | Blossomreach Market |
| patched_tarpaulins | F02 | SEA | the Monsoon Tangle Market |
| crated_starfruit | F01 | SEA | the Monsoon Tangle Market |
| seed_tin_with_a_tight_lid | F02 | OC | the Coralscatter Market |

Stall rows:
- smoked_over_alder: `Fish sell for 3% more at Mistmoor Market, where Spraywell smokes them` | `region=NWE/group=fish`
- scoured_salt_scales: `The Sunsprinkle Isles Market pays 3% more for sea salt and shells (sea-salt, spiral-shell), weighed on Saltgate's scales` | `region=CB/items=sea-salt,spiral-shell`
- smoke_rack_of_marsh_fish: `Birchbramble Steppe Market pays 3% more for perch and minnows (perch, minnow) off Reedby's smoke-rack` | `region=EE/items=perch,minnow`
- smoked_catfish_basket: `The Greatcanopy Market pays 3% more for smoked and dried goods, packed in Fenmead's baskets` | `region=WCA/group=dried`
- tilapia_on_a_reed: `Thornacre Savanna Market pays 3% more for golden carp and trout (golden-carp, trout), strung on Bogmead's reeds` | `region=ESA/items=golden-carp,trout`
- bailed_out_flower_boat: `Spicepeak Market pays 3% more for flowers you sell, brought by the Floating Flower Market's boats` | `region=CSA/group=flower`
- bailed_and_balanced: `The Monsoon Tangle Market pays 3% more for dishes you sell, brought by the Floating Market's boats` | `region=SEA/group=dish`
- press_stones_rolled_home: `Olive and grape seeds at Olivewhistle Shore Market cost 3% less (olive-seed, grape-seed)` | `region=SE/items=olive-seed,grape-seed`
- preserved_lemon_jar: `Cumin and sesame seeds at the Dunewhisper Market cost 3% less (cumin-seed, sesame-seed)` | `region=MENA/items=cumin-seed,sesame-seed`
- crates_on_the_quay: effect unchanged (`Once a day, the first seed you buy at any stall in Olivewhistle Shore comes with one extra (Driftmead's crates)`) | `region=SE/trig=first_buy_at_the_stops_stall`
- grilled_fish_night: `The first thing you sell each day at the Greatcanopy Market pays 2 coins more (Driftglen's grill)` | `region=WCA/trig=first_sale_at_the_stops_stall`
- noodles_sold_from_the_wok: `The first dish you sell each day at the Monsoon Tangle Market pays 2 coins more` | `region=SEA/group=dish/trig=first_sale_at_the_stops_stall`

Regenerate: install a copy (walk.sh) and run `python3 claude/tools_export_stop_perks.py --db <copy>/data/game.sqlite` (without `--db` every
slug column becomes `-`). Check `git diff --stat game/includes/data/stop_perks.txt` = exactly 34 changed lines, and before editing, that the
unchanged exporter reproduces the file byte for byte (verified by planner: it does). Name, icon, bar, size, class, hook stay the same.
Edge cases: marks off (catalogue read only behind hooks; no change); the effect text shows in the Perks popover / latch line automatically.

### W2 (small) `game/includes/seed_ladder.php` `seed_ladder_order()`
After `give_item($uid, (int)$s['item_id'], $n);` and before `db()->commit();` add
`$mkLine = mark_buy_charges($uid, (int)$s['sid'], (int)$s['item_id'], (string)$s['category'], (string)$s['name']);   // A3 lasting marks: one extra (s2-stalls)`
and append `($mkLine !== '' ? ' ' . $mkLine . '.' : '')` to the success message. `mark_buy_charges` is in stop_mark_charges.php, loaded by
stop_mark_hooks.php; add `require_once __DIR__ . '/stop_mark_hooks.php';` at the top of the function if `mark_buy_charges` is not defined
(check with `function_exists` in a probe). Edge: marks off -> '' (no query); non-seed charges filtered by `mark_charge_item_ok`; once a game
day via `mark_daily_use`; the order is already once a day.

### W3 (small) Update `tests/stop_marks_hooks1.php` A4 block (lines ~229-236), which encodes the old own-stop rule and will FAIL after W1
Replace the two `['at' => $drift]` calls and the other-stop line with shop contexts, other-region check FIRST so it is not masked by the daily use:
```php
$shopOf = fn(string $code) => (int)q_val("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND s.shop_type = 'seeds'", [$code]);
ok('a sale at another region\'s market: nothing', mark_coins_on($uid, 'first_sale_at_the_stops_stall', mark_ctx_shop($shopOf('NA'), $tomato)) === 0);
$c1 = mark_coins_on($uid, 'first_sale_at_the_stops_stall', mark_ctx_shop($shopOf('WCA'), $tomato));
$c2 = mark_coins_on($uid, 'first_sale_at_the_stops_stall', mark_ctx_shop($shopOf('WCA'), $tomato));
ok("first sale at the Greatcanopy Market: 2 coins, once a game day ($c1, $c2)", $c1 === 2 && $c2 === 0);
```
Keep `$drift` only if used later (it is not; delete it). The ceiling loop after it stays (2 + road coins <= 10).

### W4 (medium) New suite `tests/stop_marks_stalls.php` + `tests/stop_marks_stalls.sh`; add `stop_marks_stalls` to the suite list in `.github/workflows/ci.yml` line 77 after `stop_marks_hooks2`
`.sh`: copy `stop_marks_hooks1.sh` (walk.sh install, HOLLOW_OFF so `stop_marks_open=0`, player `sprout`). `.php`: copy the hooks1 header (bootstrap,
`ok()`, `setg()`, `$latch`, `$reset`, `$both`), require `stops.php`, `world.php`, `seed_ladder.php`. Helpers: `$shopOf` as W3; `$hub = shop id of
slug 'twigg-s-seed-emporium'`; `$it = fn($slug) => item_id_by_slug($slug)`; `$fx = fn($fam, $code, $slug) => mark_fx($uid, $fam, mark_ctx_shop($shopOf($code), $it($slug)))`.
First item id of `category='flower'` for flower checks. `setg('stop_marks_open','1')` for the "on" blocks, '0' at the end.
Checks (expected numbers; percent-level so they do not depend on s1's rounding):
1. **Lint (fails on current code: 33 rows)**: for every catalogue row with family F01/F02 and class P, latch only it, and look for any
   (seeds/florist shop with a region) x item that gives `mark_fx > 0` (F01: every item in the sellable categories of `sell_to_shop`;
   F02: the items in that shop's `shop_stock`). Then the same for every D row whose `trig` is `first_sale_at_the_stops_stall` /
   `first_buy_at_the_stops_stall`: A4 via `mark_coins_on(..)>0`, A3 via `mark_charges_ready(..) !== []` (filter with `mark_charge_item_ok`), with
   `stop_mark_use` cleared before each try. Print one `FAIL <key>` per row with no hit; ok line `all 38 stall rows reachable` (31 F + 4 charges incl. thumb_of_ginger + the 3 fixed; the doer prints the real count and asserts it is >= 34). Cache item ctx; keep under ~10 s.
2. Region rows: thirteen_ears_to_the_dozen held: `$fx('sell','CA','tomato') === 2`, `$fx('sell','NA','tomato') === 0`, hub 0. repainted_stall_numbers:
   `mark_buy_price($u, 100, $shopOf('CA'), $it('maize-seed' or any stocked CA seed)) === 98`; at NA shop 100; marks off 100 (use `$both`).
3. Stacking: patched_awnings + smoked_over_alder: Mistmoor trout 4 (2+3 capped by place stack 4), tomato 2, CA trout 0.
   swept_colonnade + press_stones_rolled_home: `$fx('buy','SE','olive-seed') === 4`, `fig-seed` 2, `grape-seed` 4.
4. One check per stall row (held alone): scoured_salt_scales CB sea-salt 3, CB trout 0; smoke_rack_of_marsh_fish EE perch 3, EE trout 0;
   tilapia_on_a_reed ESA trout 3, ESA perch 0; smoked_catfish_basket WCA dried-figs 3, WCA tomato 0; bailed_out_flower_boat CSA <flower> 3,
   CSA tomato 0; bailed_and_balanced SEA smoked-trout 3, SEA tomato 0; preserved_lemon_jar MENA cumin-seed 3, MENA date-seed 0; each also 0 at NA.
5. F01 through the real site: thirteen_ears held, hooks1's `$sale` pattern with `sell_to_shop($u(), $tomato, 1, $shopOf('CA'))`; off: got === price;
   on: `got - price` in `[intdiv(price*2,100) .. max(1, ceil(price*2/100))]` and never past the buy-back floor room. At the hub shop on: got === price.
6. A3 crates_on_the_quay: with SE shop ctx, `mark_buy_charges($uid, $shopOf('SE'), $it('guide-se'), 'guide', 'x') === ''` (not burned), then
   olive-seed: line contains `+1 ×` and the gnome has +1 olive seed; again: ''. At NA shop with a fresh day: ''. Day rollover: `DELETE FROM
   stop_mark_use WHERE user_id = ?` -> fires again. Marks off: '' and no item given.
7. A4 grilled_fish_night: NA ctx 0 first, WCA ctx 2, WCA again 0. noodles_sold_from_the_wok: SEA + tomato 0 (and still unused:
   `mark_daily_available` true), SEA + smoked-trout 2, again 0, hub + smoked-trout 0 after a reset.
8. Seed ladder (W2): `setg('seed_ladder_open','1')`, put sprout in the SE market town (`users.location_id`), pick an SE seed stock row that
   `seed_ladder_row_open` says is locked; call `seed_ladder_order`. If it returns false for a reason other than marks (closed hours, no staff),
   print `ok   seed ladder order skipped: <msg>`; if true, assert the message has `+1 ×` with crates held and the seeds are 3 + 1.
9. Marks off: every check of 2-4 gives 0 / 100 unchanged, `mark_coins_on` 0, `mark_buy_charges` ''.
Guests: no guest path reaches a shop sale without a user id; `mark_fx` returns 0 for uid < 1: assert `mark_fx(0,'sell',ctxCA) === 0`.

## 4. Order, files, size

Order: W1 -> W3 (hooks1 fails between them, so commit together) -> W2 -> W4. One doer, serial.
Files: `claude/tools_export_stop_perks.py`, `game/includes/data/stop_perks.txt`, `game/includes/seed_ladder.php`, `tests/stop_marks_hooks1.php`,
`tests/stop_marks_stalls.php` (new), `tests/stop_marks_stalls.sh` (new), `.github/workflows/ci.yml`.
Overlaps: dock agent none. Other perk slices: the exporter + stop_perks.txt (every data-fix slice: put their rows in their own dict, regenerate
once at the end, resolve by re-running the exporter, never by hand-merging the txt); the P7 region-charges slice must NOT touch
crates_on_the_quay / grilled_fish_night / noodles_sold_from_the_wok (owned here); `tests/stop_marks_hooks1.php` (s1 rounding edits
lines ~55-75; W3 edits ~229-236, disjoint); `ci.yml` line 77 (one-word append, trivial merge).
Size: W1 small, W2 small, W3 small, W4 medium. No large items.

Needs from s1 (rounding rule): keep `mark_more`/`mark_less` signatures; when `n*pct/100` is a whole number the result must be exact and
deterministic (100 @3% -> 97, 100 @2% -> 98); any chance rounding must be seedable in tests. My assertions use base 100 or the percent
(`mark_fx`), plus a [floor..ceil, min 1] range for the real sale, so they hold under either rule.

## 5. ART BACKLOG
None (no perk in this slice needs a picture; the A5 flag "stallholders_wink"/"known_at_the_stalls" are other slices).

## 6. Risks
- Retargeted perks now fire on every matching sale at the region market (impact rises above the stop-sized 0.06-0.36 figures); bounded by
  3%, place stack 4, world cap 5 and the buy-back floor in `sell_to_shop`.
- Two F02 perks change their goods (bread/oil, salt/jars -> two named seeds): a player who latched them sees new text; key and size unchanged.
- `items=` also matches dishes made from the item (smoked-trout counts for "trout"); accepted, noted in D4.
- If another slice also regenerates `stop_perks.txt` without the `--db` flag, every slug column becomes `-` (still matched by name, but a huge diff).
- `mark_ctx_shop` caches the shop location in a static; tests that switch hooks off/on in one process are fine (it is only skipped while off).
