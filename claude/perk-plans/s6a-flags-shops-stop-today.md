# Plan s6a-flags-shops-stop-today: real effects for 22 A5 info flags (shops, stop page, Today page)

Planner: Opus. Doer: Sonnet, follow this exactly. Base: branch ccr-45ffe12f-9cokuo. Read `claude/perk-audit.md` (top problem 1, fix plan 9) first.
Model for "flag perk becomes an on-page element": commit 1fafc9852 (`game/includes/items_ever.php` `known_stalls_on/_leaf`, `shop.php:187/234`).
Dock agent is editing dock.js/css, dock.php, adventure.php, **style.css**: this plan touches style.css only in W9 (append-only block, do it LAST,
after the dock work lands). `here_view.php` is next to the dock's "Do here" strip: run `git diff --stat` first and rebase onto its edits if any.

## 1. Scope (22 perks, family A5, class F, hook=page; all TEXT ONLY today: only the header chip `mark_flags_html`)

- shops (4): knows_every_alley, no_bargain_without_tea, stallholders_wink, steel_pans_on_the_quay (known_at_the_stalls: DONE, registered as `own`).
- stop_page (9): a_story_from_the_spider, measured_twice, news_from_three_roads, reads_the_leaves, rehung_echo_bell, seen_through_clear_glass,
  sees_itself_in_obsidian, the_hollow_tells_you_twice, the_parrot_repeats_it.
- today_page (9): an_opinion_on_every_fish, brass_on_the_bandstand, conch_telegraph, lantern_set_on_the_river, reads_the_tide_table,
  smells_rain_coming, smudge_pot, town_criers_second_wind, wave_watchers_almanac.

Verified in code / on a test install (`/tmp/s6a`, port 9960): stop checks ALREADY show every gnome the % odds and the stat name
(`local.php:75-76`, `local_act_meta` 195-205); the Today header ALREADY shows tomorrow's weather to everyone (`today_view.php:76`);
weather is one roll per game day (`hollow_weather($region,$date)`), so "hours until it changes" has no data; there is no per-day arrival log
(only `stop_log` = acts done, `stop_stamps` = ever); there is no shop purchase log (`buy_from_shop` writes none); shop rows have
`price_min/price_max/current_price` + `shops.markup_percent` (restock rolls between them, `world.php:119-121`); moon/tide is
`moon.php` (`moon_phase`, `moon_tide`, clock `npc_cw_clock()`), shown only on the Rest page (`hovel.php:82`), not on Today;
CA = Maizehollow (12 stop places with marks on), NWE = Mistmoor (13), MENA = The Dunewhisper, EE = Birchbramble Steppe, CB = the Isles.

## 2. Decisions

| # | Question | Choice | Why |
|---|---|---|---|
| D1 | measured_twice text already true for all | Reword: "Stop checks also show the number you need to roll on the die" | Odds % already shown; the roll target is new, real (dc - stat mod) |
| D2 | rehung_echo_bell text already true for all | Reword: "Stop checks show your bonus in the stat they test" | Stat name already shown; the bonus (`eff_mod`) is new and real |
| D3 | an_opinion_on_every_fish: tomorrow already shown | Reword: "The Today page also shows the weather the day after tomorrow" | `hollow_forecast(...,3)[2]` exists; cheap, same spirit |
| D4 | smells_rain_coming "hours" | Reword: "...how many game days are left until the weather changes" | Weather is per game day; no hourly data |
| D5 | conch_telegraph "from the wind" | Reword "...from the game day's weather there"; storm=rough, wind or rain=choppy, else calm | Only weather keys exist; mapping is deterministic |
| D6 | town_criers "not visited" | Reword: "...the Mistmoor stops where you have not done anything yet this game day" | No arrival log; `stop_log.day` is real. A new arrival log = schema + walk hooks (adventure.php is the dock's) |
| D7 | stallholders_wink "goods native" | Reword: "...a small olive on seeds, crops and flowers native to the region you are standing in" | Nativeness data = `plant_regions` (same as `item_origin`); nothing else has a region |
| D8 | Pictures (olive, web, dot) | Build now with an existing emoji glyph / CSS dot; pixel icons to ART BACKLOG | Owner: no new art now; behaviour must still be real |
| D9 | no_bargain_without_tea needs a buy log | New table `mark_last_buy`, written only while `mark_hooks_on()`, by every gnome (not only holders) | Marks-off DB and pages identical; earning the perk later still has history since marks went on |
| D10 | "usual price" (steel pans) | usual = round((price_min+price_max)/2 x (100+markup)/100); shelf = round(current_price x market_buy_mult); |diff| < 3% = "usual price" | Restock rolls uniformly in that range; personal discounts excluded (they are not the stall's price) |
| D11 | "heard" lore act | A lore act slug the gnome never did anywhere (`stop_log` kind lore) | stop_log keeps no tale index (`note` stays ''); per-act is real data |
| D12 | "never done" act (clear glass) | Slug never in the gnome's `stop_log` anywhere | Text says "acts you have never done", not "here" |
| D13 | Points preview (obsidian, leaves) | `mark_points()` before the act (read-only; it already ignores the act's own slug) assuming success; checks say "if it goes well" | Same formula as the real award; latched bars skipped |
| D14 | Pests "likelier than usual" | Warn when an active pest kind with season weight > 0 has a weather weight > 1.0 today; name those kinds | Weight 1.0 is the plain-weather default in `pest_chances` |
| D15 | Generic API | `stop_mark_flag($uid,$key)` (exact key only, never a family) + registry `MARK_FLAG_FX` in a new file | Audit fix 9: a family gate would unlock all 60; keep `mark_flag()` unchanged (tests use it) |
| D16 | Data edit route | `FLAG_TEXT_FIX` dict in `claude/tools_export_stop_perks.py`, regenerate `stop_perks.txt`; also edit the same effect text in `claude/proposal-perk-impact.csv` | txt says "do not edit by hand"; s2 adds `STALL_FIX` in the same spot (serialise) |
| D17 | Guests / visitors / peek | Flags render only for the logged-in gnome's own pages; `here.php?hub=1` peek: no stop_page lines | Flags are personal |
| D18 | Market towns at hub (no region) | Olives and Isles price chips need a region; Mossbottom has none: nothing shown | Text names "region you are standing in" / "the Isles" |

## 3. Work items

### W1 (medium) Mechanism: new `game/includes/stop_mark_flags.php`
```php
require_once __DIR__ . '/stop_mark_charges.php';
/** key => [slot, renderer]. slot: shop_item | stop_check | stop_act | stop_page | stop_board | today | own (built elsewhere) */
const MARK_FLAG_FX = [ 'known_at_the_stalls' => ['own', ''], 'knows_every_alley' => ['shop_item', 'mkf_carry_count'], ... one row per key in W2-W5 ];
function stop_mark_flag(int $uid, string $key): bool   // $uid<1 || !mark_hooks_on() -> false; require stops.php; exact key, class F, in mark_held($uid)
function mark_flag_fx(int $uid, string $slot, array $ctx): array
// -> ['tag' => [html...], 'line' => [html...], 'text' => [plain...]]; [] keys empty when none.
// 1) $uid<1 || !mark_hooks_on() -> empty result, NO query. 2) held = mark_held($uid) filtered class F && MARK_FLAG_FX[key][0] === $slot (catalogue order).
// 3) none -> empty. 4) each: $r = $fn($uid, $p, $ctx) (array with optional tag/line/text strings); a non-'' tag/line is wrapped:
//    '<span class="mkf" data-mkf="KEY" title="' . e($p['name']) . '">' . $tag . '</span>' and '<p class="help mkf" data-mkf="KEY">' . $line . '</p>'.
// 5) a renderer that throws: error_log + skip (a flag never breaks a page). Same key twice in mark_held (two latches): dedupe by key.
```
Renderers are plain functions in this file, prefixed `mkf_`, each reads its data with a `static` per-request cache (one query per page,
not per tile). Every renderer returns `[]` when its base data is missing (no stock range, no folk, pest_chance 0, no region).
Change `mark_flags_html` nothing. Add to `stop_marks.php` doc block one line for `stop_mark_flag`.

### W2 (medium) Shops: slot `shop_item`, ctx `['u','shop'=>shops row,'stock'=>shop_stock row|null,'item_id','owned'=>int,'region'=>code of where the gnome stands]`
- `mkf_carry_count` (knows_every_alley): owned >= 1 -> tag `👜 N` + line "You carry N."; owned 0 -> tag `👜 0`. (Never stronger: info only.)
- `mkf_last_paid` (no_bargain_without_tea): row from `mark_last_buy` -> tag `🫖 last N each`, line "Last time you paid T for Q (N each), game day D."; none -> nothing.
  New table (lazy, items_ever pattern): `mark_last_buy (user_id, item_id, total INT, qty INT, day VARCHAR(10), PRIMARY KEY(user_id,item_id))`;
  add the CREATE to `stops100_schema()` (`stops.php:28`) and `mark_last_buy_table()` try-SELECT-else-CREATE once per request.
  `mark_last_buy_note(int $uid,int $itemId,int $total,int $qty): void` = `if (!mark_hooks_on() || $qty<1) return;` `REPLACE INTO mark_last_buy ...` in try/catch.
  Call it in `world.php` `buy_from_shop` after `db()->commit()` with `$cost,$qty`, and in `trade.php` `buy_listing` after its commit (total paid, qty).
  N each = intdiv(total + intdiv(qty,2), qty).
- `mkf_native_here` (stallholders_wink): region = `player_node($u)['region_id']`; set = seed_item_id, produce_item_id of
  `plant_regions pr JOIN plants p WHERE pr.region_id=?` (all tiers). Item in set -> tag `🫒` (aria-label "Native here") + line "Native to <region gnomish_name>."
- `mkf_usual_price` (steel_pans_on_the_quay): only when the SHOP's location region code is 'CB' and ctx stock has price_max>0.
  Pure helper `mkf_usual_pct(int $shelf,int $min,int $max,int $markup): ?int` (usual<1 -> null; pct = (int)round(($shelf-$usual)*100/$usual)).
  shelf = round(current_price * market_buy_mult(item)); tag `🥁 +P% over usual` / `🥁 −P% under usual` / `🥁 usual price` (|P|<3). Back-room-only rows: skip.
- Call sites: `shop.php` buy loop (after `$tags` built, ~line 210): `$fx = mark_flag_fx($uid,'shop_item',[...])`; `$tags = array_merge($tags,$fx['tag'])`;
  `$info .= implode('',$fx['line'])`. Compute `region` once before the loop. `market.php` listing loop (~line 80): same with `stock=>null`,
  `owned` from one `SELECT item_id, qty FROM user_items WHERE user_id=?` map built before the loop (market has no such map today); pass the tags
  via shop_tile `tags` and `info` (check market.php's current shop_tile args; add, do not replace).
- Edge: sell tab unchanged (already shows % of base to everyone); marks off -> mark_flag_fx returns before any query; guest pages none.

### W3 (medium) Stop checks and acts: slots `stop_check`, `stop_act`
- `local.php` `local_act_buttons` case check: per way with dc>0: `$fx = mark_flag_fx((int)$u['id'],'stop_check',['u'=>$u,'stat'=>$stat,'dc'=>$dc,'mod'=>eff_mod($u,$stat)])`;
  sub text += ' · ' . implode(' · ', $fx['text']) when non-empty (choice_row escapes: renderers return plain text here).
  - `mkf_roll_needed` (measured_twice): need = dc - mod; need<=1 -> "any roll does it"; need>20 -> "needs more than 20: out of reach";
    else "needs N+ on the die". (dc 0 rows: never called.)
  - `mkf_stat_bonus` (rehung_echo_bell): "your <Stat word GNOME_STATS[$stat][0]> +M" (M may be 0 or negative: "−1").
- `local_act_card` (not done, not locked branch): `$fx = mark_flag_fx($uid,'stop_act',['u'=>$u,'loc'=>$loc,'a'=>$a])`; `$meta = array_merge($meta,$fx['tag'])`;
  sheet: insert `implode('',$fx['line'])` right before `<div class="doacts">`. `here_view.php` `here_do_block`: same lines before doacts when !$isDone.
  - `mkf_never_done` (seen_through_clear_glass): `SELECT DISTINCT act FROM stop_log WHERE user_id=?` cached; slug absent -> tag
    `<i class="mkf-dot" aria-hidden="true"></i><span class="vh">Never done</span>`.
  - `mkf_lore_unheard` (a_story_from_the_spider): kind lore and slug not in the same set -> tag `🕸️ not heard yet`.
  - `mkf_bar_points` (sees_itself_in_obsidian): only if `stop_marks_active`; `$pts = mark_points($uid,$loc,$a,'',$fest)` with
    `$fest = !empty(stop_happenings()[stop_now($loc)['hp'] ?? '']['cal'])`; drop bars in `mark_latched($uid,locId)`; tag
    "+6 🎈 Cheer · +3 🔨 Repairs" (STOP_METERS icon+name); kind check/contest/pick/power: line adds "if it goes well". All bars latched: nothing.
  - `mkf_best_for_lowest` (reads_the_leaves): lowest bar = min `mark_bar_get` over non-latched bars (tie: MARK_BARS order). Candidates = ctx offer
    or `stop_pool($loc,null,$uid)['offer']` (static per loc), minus `stop_done_today`, minus buy/snack. Best = max `mark_points(...)[lowest] ?? 0`;
    tie = first in offer order; best 0 or no unfilled bar -> nothing. Matching act gets tag `🍃 best for <Bar>`. Cache per uid|loc|game day.
  - `mkf_rest_gives` (the_hollow_tells_you_twice, kind rest only): energy = sum of `en=N` tokens in `$a['win']` at 100% + `mark_fx($uid,'restenergy',ctx)`
    with ctx = `mark_ctx_loc(locId)+['kind'=>'rest','type'=>stop_type_of($loc),'group'=>energy>0?['energy']:[]]` (same as stops.php:886); chance tokens
    `en=N@C` -> "maybe +N". Health: base pct = `$p['heal']` param or (slug matches /soak|room_rest|spring/ ? 100 : hp_pct('hp_rest_percent',50)), then
    `mark_heal`; new pure `hp_heal_preview(array $u,int $pct): int` in `health.php` (= the math of `hp_heal_pct` without storing: hp_on off or full -> 0).
    Tag "+5 ⚡ +12 ❤️"; full on both -> "you're already full". A1/A3/A4 charges not counted (daily surprises; say nothing).
- Edge: hook called twice in one request (card + sheet) = cached; act done today -> no fx; tier-locked acts -> no fx; marks off -> nothing.

### W4 (small) Stop page lines: slots `stop_page`, `stop_board`
- `mkf_folk_unchatted` (the_parrot_repeats_it): folk = `stop_folk_of($loc,true)` (away folk excluded); not chatted = `stop_friend.last_talk` <> `gclock_my_date()`
  (one query IN folk ids). Line "💬 Not chatted with today: A, B" or "💬 You have chatted with everyone here today"; no folk -> nothing.
  Call in `local_panel` Do tab right before `$head` and in `here.php` after the `hereinfo` line when `!$peek && stop_is_place($node)`.
- `mkf_three_roads` (news_from_three_roads): only when `(int)$loc['id'] === (int)$p['loc_id']` (Heronby; read from the catalogue row, never hard-code).
  Line: "📜 News from three roads: The Dunewhisper <emoji label> · Birchbramble Steppe <emoji label>" via `hollow_weather_info(gclock_my_weather('MENA'),'day')`
  and 'EE'. Call in `stop_living.php` `stop_board_html` after the board heading. Other stops: nothing.

### W5 (medium) Today page: slot `today`, in `today_view.php` `today_head_html`
After the first `todayfx tline` paragraph add `$fx = mark_flag_fx((int)$u['id'],'today',['u'=>$u,'fc'=>$fc])`; if tags, append
`'<p class="todayfx tline mkf-today">' . implode(' ', $fx['tag']) . '</p>'`. Renderers (tag text):
- an_opinion_on_every_fish: `$fc[2]` -> "🎣 <weekday label>: <emoji wlabel>" (fc has <3 rows: nothing).
- brass_on_the_bandstand: CA rows of `locations` with `stop_is_place`; `stop_cal_event($loc, gclock_my_date())` (skip when `GV_TEST_NO_CALENDAR` defined,
  like stop_happening) -> "🎺 Festival at Larkbrook (🧺 Saturday market)"; none -> "🎺 No Maizehollow festival today".
- conch_telegraph: w = `gclock_my_weather('CB')` -> "🐚 Isles sea: rough|choppy|calm" (D5).
- lantern_set_on_the_river: left = `hollow_season_days_total() - hollow_season_day()`; 0 -> "🪔 Last day of <season>"; else "🪔 N game days left of <season>".
- reads_the_tide_table: `[,$h,$di] = npc_cw_clock()`; lows of `moon_tide($h,$di)['lows']` > $h first, else `moon_tide(0,$di+1)['lows'][0]` "tomorrow";
  "🌊 Next low tide HH:MM" (minutes = round(frac*60), 60 -> next hour). npc_cw_clock throws -> nothing.
- smells_rain_coming: fc = `hollow_forecast(region,14)`; n = first i>=1 with weather != fc[0]; "🌧️ Weather changes in N game day(s), to <label>"; none -> "🌧️ Same weather for 13+ game days".
- smudge_pot: `pest_chance` <= 0 -> nothing; weather = garden plot of the gnome (`garden_weather_on(plotId)` via `q_val('SELECT id FROM plots WHERE user_id=?')`)
  else `gclock_my_weather(hollow_user_region($u))`; season index as `pest_chances`; kinds with sw>0 && ww[w]>1.0 -> "🦟 Pests likelier today: Slugs & snails, Gnats"; none -> nothing.
- town_criers_second_wind: NWE stop places minus `SELECT DISTINCT location_id FROM stop_log WHERE user_id=? AND day=?` -> "📯 Not yet today: A, B, …" (all, comma list);
  empty -> "📯 Busy at every Mistmoor stop today".
- wave_watchers_almanac: `moon_phase($di)` -> "🌙 <icon> <name>".
Edge: game clock off = Hollow date (the helpers already fall back); day rollover = date read per request; weather_force affects today only (as elsewhere).

### W6 (small) Text: `claude/tools_export_stop_perks.py` `FLAG_TEXT_FIX = {key: effect}` applied where s2's STALL_FIX applies (eff only, scope unchanged);
regenerate `game/includes/data/stop_perks.txt`; same strings in `claude/proposal-perk-impact.csv`. The 7 rewords, verbatim:
measured_twice "Stop checks also show the number you need to roll on the die"; rehung_echo_bell "Stop checks show your bonus in the stat they test";
an_opinion_on_every_fish "The Today page also shows the weather the day after tomorrow"; smells_rain_coming "The Today page shows how many game days are
left until the weather changes"; conch_telegraph "The Today page shows the sea on the Isles as calm, choppy or rough, from the game day's weather there";
town_criers_second_wind "The Today page lists the Mistmoor stops where you have not done anything yet this game day"; stallholders_wink "Shop shelves in
every town put a small olive on seeds, crops and flowers native to the region you are standing in". Guard: raise if a key is missing.

### W7 (medium) Tests: new `tests/stop_mark_flags.php` + `.sh` (pattern of stop_marks_hooks2.sh; walk.sh install, player sprout); add `stop_mark_flags`
to the suite list in `.github/workflows/ci.yml` line 77. Use hooks1's `$latch/$reset/setg`; every block arrange/act/assert; clean up rows and settings at the end.
1. `registry_covers_every_slice_key`: each of the 23 keys has a MARK_FLAG_FX row; every renderer `function_exists`.
2. `marks_off_renders_nothing`: latch all 22, `stop_marks_open=0`: every slot returns all-empty; `shop.php`/`town.php`/index main HTML has no `data-mkf`.
3. **fails on current code**: `shop_page_with_knows_every_alley_shows_carry_count`: give sprout 3 of a shelf item at shop 15, latch, render shop.php
   (as known_at_the_stalls.php does) -> contains `data-mkf="knows_every_alley"` and `👜 3`.
4. `usual_pct_numbers`: mkf_usual_pct(132,100,140,0)=10; (114,100,140,0)=-5; (121,100,140,0)=1 -> "usual price"; (5,0,0,0)=null; markup 10: (132,100,140,10)=0.
5. `steel_pans_only_on_the_isles`: CB shop 3 renders a `steel_pans` tag; a NA region shop does not.
6. `last_paid_round_trip`: marks on, `mark_last_buy_note(uid,item,36,3)` -> tag "last 12 each"; second note (50,5) replaces -> "10 each"; marks off note writes no row.
7. `native_olive`: sprout at a CA village: a CA staple seed has `stallholders_wink`, a NA-only seed does not; at Mossbottom: none.
8. `check_roll_and_bonus`: stat mod m=eff_mod; dc 12 -> "needs (12-m)+"; dc 30 -> "out of reach"; dc 0 way -> no text; text contains the bonus with sign.
9. `never_done_and_lore`: delete sprout's stop_log; a lore act -> dot + web; insert a stop_log row for it -> neither.
10. `points_preview_equals_award`: preview of an act (energy 1, no prior acts, no fest: define GV_TEST_NO_CALENDAR) = `['<bar>' => mark_pts_1 + mark_variety]`
    (9 + variety on default settings), then `stop_do` it and assert the bar rose by exactly that; leaves marks the act with max points for the lowest bar.
11. `rest_preview_equals_rest`: sprout at a stop with `quiet_hour` (en=3): energy set 10 below max, hp at half -> preview "+3"; `hp_heal_preview` == `hp_heal_pct` result.
12. `parrot_and_three_roads`: chat one folk -> line lists only the others; Heronby board has the line, a CA stop's board has not.
13. Today: `weather_force=storm` -> "rough"; `wind` -> "choppy"; `sun` -> "calm"; force today to a weather != tomorrow's natural -> "in 1 game day";
    `$GLOBALS['gv_cw_time']=[1,11.0]` (day index 20000) -> "Next low tide 13:48" and "🌓 First quarter"; `rain` -> smudge lists "Slugs & snails"; `frost` -> no smudge tag;
    lantern N == hollow_now()['season_days_left']; town crier lists 13 NWE names with an empty stop_log, 12 after one stop_log row at Windbottom.
Update `tests/stop_marks_hooks2.php` 193-210 only if the strip asserts break (they should not: the chip stays).

### W8 (small) Help text: in `mark_stop_perks_html`/Perks popover nothing changes (text comes from the catalogue). CHANGELOG line.

### W9 (small, LAST) CSS append to `game/assets/style.css` after the dock agent is done:
`.mkf-dot{display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--itm-ok,#3a7);vertical-align:middle}` and
`.mkf-today{gap:4px 10px}` `.mkf{white-space:nowrap}`. Without it the pages still work (a `vh` text says "Never done").

## 4. Order, files, size
W1 -> (W2, W3, W4, W5 in any order, each needs W1) -> W6 -> W7 -> W8 -> W9.
Files: NEW game/includes/stop_mark_flags.php; game/includes/stop_marks.php (doc line); game/includes/stops.php (schema line); game/includes/world.php
(buy_from_shop note); game/includes/trade.php (buy_listing note); game/includes/health.php (hp_heal_preview); game/shop.php; game/market.php;
game/includes/local.php; game/includes/here_view.php (overlap risk: dock); game/here.php; game/includes/stop_living.php; game/includes/today_view.php;
claude/tools_export_stop_perks.py + game/includes/data/stop_perks.txt + claude/proposal-perk-impact.csv (overlap: s2 and every text slice);
tests/stop_mark_flags.php, tests/stop_mark_flags.sh, .github/workflows/ci.yml (overlap), CHANGELOG.md, game/assets/style.css (overlap: dock).
Sizes: W1 M, W2 M, W3 M, W4 S, W5 M, W6 S, W7 M, W8 S, W9 S. No large item. Slice s6b (other A5 pages) should reuse W1, so run W1 first.

## 5. ART BACKLOG (4)
- A1 olive badge, 16x16 + 32x32 (2x), style of ico-new-leaf; shop tiles (item square left edge, below the leaf) and sheet line; key stallholders_wink; replaces the 🫒 glyph.
- A2 small spider web, 16x16 + 2x; stop act card meta and sheet; key a_story_from_the_spider; replaces 🕸️.
- A3 "never done" dot as a 10x10 pixel sparkle (optional; CSS dot works); key seen_through_clear_glass.
- A4 tea-cup price tag 16x16 + 2x for the last-paid chip; key no_bargain_without_tea; replaces 🫖.

## 6. Risks
- `local.php:75` clamps shown odds to 5% while a need > 20 really cannot succeed (luck re-rolls cannot either): pre-existing; measured_twice now says "out of reach" honestly.
- `mark_points` preview reads stop_log per act (~10 queries per stop page with obsidian/leaves held): acceptable; cached per request.
- Shop pages with many tiles: renderers must use their static caches (one query per page each) or the shelf N+1 (audit) gets worse.
- Text regen file is shared with s2 and other slices: merge conflicts in tools_export_stop_perks.py; serialise.
- here_view.php / style.css overlap with the dock agent.
- `mark_last_buy` starts empty: no_bargain shows nothing until the next buy (stated in decision D9).
