# Plan s6b-flags-routes-world-other: real effects for 37 A5 info flags (route menu, satchel, World map, other pages)

Planner: Opus. Doer: Sonnet, follow exactly. Base: branch ccr-45ffe12f-9cokuo. Read `claude/perk-audit.md` (problem 1, fix 9) and
`claude/perk-plans/s6a-flags-shops-stop-today.md` (W1 mechanism) first. **Hard dependency: s6a W1 (`game/includes/stop_mark_flags.php`,
`stop_mark_flag`, `mark_flag_fx`, `MARK_FLAG_FX`) must be merged before any item here.** Dock agent edits dock.js/css, dock.php,
game/adventure.php, style.css: this plan never touches them (no CSS: inline attributes / existing classes only). `here_view.php` is next to
the dock's strip: `git diff --stat` first and rebase on its edits.

## 1. Scope (37 perks, family A5, class F, hook=page; all TEXT ONLY today, only the header chip)
- route_menu (11): a_long_way_in_both_directions, canoes_counted_home, counts_the_shadows, five_roads_worth_of_gossip, harbour_masters_log,
  lizard_on_the_bollard, poled_every_channel, return_ticket, sized_up_the_condor, the_waterfall_carries_a_tune, three_roads_and_a_long_way.
- satchel / seed_packets (8): counted_goatbells, grafters_label, nose_for_masala, reads_the_weave, shell_weight_scales, steam_room_recipes,
  tinkers_squint, old_herbalists_almanac.
- world_map (6): answered_beacon, cartographers_corrections, counted_from_the_top, star_counters_chart, steppe_beacon_chain, thar_she_blows.
- other (12): songline_hummed_back (delve); a_vow_against_repeating_yourself, one_question_each (friends); guinea_fowl_alarm, night_scented_bed,
  sundial_on_the_quay (garden); first_flush, mill_clock_regular, rice_paper_labels, the_best_view_in_the_hollow (kitchen/tea);
  drinks_through_its_feet, guest_book_in_the_bark (passport). (60 A5 rows = these 37 + s6a's 22 + known_at_the_stalls.)

Verified in code (file:line on branch): route menus = `here_route_info` (here_view.php:111, used by exits and the Routes card) and
`go_panel_html` rcards (place_ui.php:40, World "Go" tab); fast travel list = world.php:228-249, cost logic inline in `travel_to`
(includes/world.php:268). Route chip already shows danger "Lv a-b" (gnome-relative), not `location_min_level(to)`. A walk's land is ONE value
(`exp_scene`: to.landscape ?: from.landscape ?: grassland, adventure.php:349); no per-stretch land. Route energy and danger are symmetric,
but `road_closed($u,$r,$fromId)` is direction-dependent (Seal/World v2 doors). `expeditions` rows persist (kind walk, status done) but
'done' also means turned back (trail_tiles.php:517/764) and there is no game date: no "last walked" data. `lair_boss($lm)['level']`,
`landmark_done_today($uid,$lmId,'wonder')` (real Hollow day, `landmark_day()`), `stop_now($loc)['hp']` exist. Satchel panel ALREADY shows to
everyone: origin regions (`item_origin`, items.php:107), gatherable lands (items.php:129-132), grow time, tool wear; the craft "Ready" shelf
already lists dishes you can cook; the cooking card already shows pot time (shelves.php:197); Tea Journal already shows "N of M found / N
still to find" (tea_view.php:157,167) and today's cup "until you sleep"; passport already shows per-region n/total (stop_pass.php:236);
garden tile already says "water lasts X" (garden.php:703; with the game clock it is the 86400 placeholder). Seeds have no age (only
`user_items.got_at`). No log of chat lines heard (friends.php:160 random line), pest history (pest/pest_at cleared on removal), stop last-visit
day (stop_stamps: first_at real time, visits). Delve v2 route is reseeded per gnome+delve+day and runs are once a day (`dv2_seed`,
`delve_start`), so node ids never repeat across runs. Region maps already draw "walked" roads (both ends seen) solid and others dashed
(maps.php:621, map_v2.php:630, maps_myc.php:892). `passport.php` and `kitchen.php` only redirect, so the chip for passport/kitchen pages never
shows; `world.php` has no route_menu chip.

## 2. Decisions
| # | Question | Choice | Why |
|---|---|---|---|
| D1 | Renderer home | New file `game/includes/stop_mark_flags_b.php` (renderers + `const MARK_FLAG_FX_B`), required at the end of s6a's file; `mark_flag_fx` reads `MARK_FLAG_FX + MARK_FLAG_FX_B` | Keeps s6a/s6b merges apart |
| D2 | "level needed" | Show `location_min_level(to)` as "recommended"; reword | No hard level gate exists on walks |
| D3 | Land "each stretch" | Show the one land the walk uses (exp_scene rule, from this end); reword | Game has one land per walk |
| D4 | Walk history | New table `mark_road_log` written in `arrive()` for every gnome while `mark_hooks_on()`; "never walked" also reads old `expeditions` (kind walk, status done) | Same pattern as s6a D9; old history still counts |
| D5 | Wonder "this game day" | Use `landmark_done_today` (real Hollow day); reword to "today" | That is the day the wonder itself uses |
| D6 | return_ticket | Back cost = same function as the out chip; plus "back: Closed (why)" when `road_closed($u,$r,$toId)` | Only real asymmetry in the data |
| D7 | lizard energy | Extract pure `travel_quote($u,$rid)` from `travel_to` (no behaviour change) and show energy after arrival | Numbers can never drift from the real charge |
| D8 | Already-true satchel facts | Move them onto the shelf TILE (small line) and reword "on its tile" | Panel already shows them; tile is new and real |
| D9 | Seed "age" | "how long ago you last got each seed" from `got_at`; reword | Seeds do not age |
| D10 | nose_for_masala | Satchel line + ladle on ingredients of known cooking recipes you hold everything for; read-only copy of `craft_recipes`' have/can logic (it INSERTS user_recipes: never call it from a renderer) | Ready shelf already exists; avoid side effects |
| D11 | "shop you are in" | Only when `player_node` is a market/hub; price = new pure `sell_quote_each($u,$item,$shopId)` (first-chunk price sell_to_shop pays) | Satchel is not inside a shop |
| D12 | Herbalist growing time | Speed factor of a garden in the standing region: native (+native_bonus_percent + journey native_plus) x climate (`climate_tile`); reword "seeds" | Same factors as garden_logic.php:854/860 |
| D13 | World map per-stop info | One "Map notes" box under the maps on world.php?tab=map for the region shown (`$mapRegion`); reword "lists" | Drawing into 3 SVG renderers per perk is large; lists are real |
| D14 | Walked roads darker | Only cartographers_corrections draws: segments of NWE roads whose route is in the walked set get `stroke="#3a2614"` (maps.php, map_v2.php) / extra class+inline style (myc) | Existing "walked" is a seen-ends guess; this is real walks |
| D15 | Wind direction | No data: reword thar_she_blows to "regions where the wind is up" (weather wind or storm) | No invented data |
| D16 | Stop last/first visit | New table `mark_stop_days` written in `stop_stamp()` while hooks on; old stamps have no game day: show nothing for them | Honest; no fake dates |
| D17 | Chat "grey" | Log heard line index in `mark_heard`; append " (heard before)" to the chat reply; reword | Reply is a flash string, can't be part-greyed; no RNG change |
| D18 | Pest history | `mark_pest_log` written when a pest lands (garden_fx.php:393 path); show beds with a row for the plot's date or the day before; reword | No history today |
| D19 | Weeds forecast | Read-only `garden_weeds_after($t,24)` copying the weed lines of the upkeep loop (garden_logic.php:181-188); mark when it reaches 40 (bed_problems) | Same formula as the real tick |
| D20 | Watering "hours" | Clock off: ceil(wet_left/3600) h; clock on: "until you sleep"; reword | Clock-on watering lasts the game day |
| D21 | Already-true kitchen/tea/passport texts | first_flush = boost diff vs today's cup; mill_clock = time to next busy pot done; best_view = unfound teas you hold every part for; drinks = left + region set reward on the region row | Smallest new real info, no new data |
| D22 | Songlines forks | Rebuild past routes with `dv_route(run.route, slug, run.stages)`, map picks to kinds; dot choices whose kind you walked before there; reword | Node ids never repeat |
| D23 | Chips for redirect pages | `MARK_FLAG_PAGES`: town.php += passport; world.php += route_menu; inventory.php, workshop.php, gnome.php += kitchen_recipes_tea | Chip unreachable today |
| D24 | Glyphs | Emoji/text now (🌾 reed, 🔧 spanner, 🥄 ladle, • dot); pixel icons to ART BACKLOG | Owner: no new art now |
| D25 | Text route | Same as s6a W6: `FLAG_TEXT_FIX` in `claude/tools_export_stop_perks.py` (create if s6a has not), regenerate txt, mirror in `claude/proposal-perk-impact.csv` | txt is generated |

## 3. Work items
All renderers: `function mkf_<name>(int $uid, array $p, array $ctx): array` returning optional `tag`/`line`/`text` strings (s6a W1 wraps
them with `data-mkf`). Every renderer: returns `[]` when its data is missing; uses `static` caches (one query set per page); never writes.
Shared helpers in stop_mark_flags_b.php: `mkf_day_text(string $ymd): string` = gclock_on() ? 'Day ' . gclock_day_no(['day' =>
max(0, hollow_day_number($ymd) - hollow_day_number(hollow_season_epoch()))]) : gmdate('j M', hollow_day_number($ymd) * 86400);
`mkf_days_ago(string $ymd): int` = max(0, hollow_day_number(gclock_my_date()) - hollow_day_number($ymd)); `mkf_walked_routes(int $uid): array`
(route_id => last day or '') = `SELECT DISTINCT route_id FROM expeditions WHERE user_id=? AND kind='walk' AND status='done' AND route_id>0`
(day '') overlaid by `SELECT route_id, day FROM mark_road_log WHERE user_id=?` (static per uid).

### W1 (small) Mechanism and logs
- `stop_mark_flags.php`: last line `require_once __DIR__ . '/stop_mark_flags_b.php';`; in `mark_flag_fx` use `MARK_FLAG_FX + MARK_FLAG_FX_B`.
- `stop_mark_charges.php` MARK_FLAG_PAGES (D23): `'town.php' => ['stop_page','route_menu','passport']`, `'world.php' => ['world_map','route_menu']`,
  `'inventory.php' => ['satchel','seed_packets','kitchen_recipes_tea']`, `'workshop.php' => ['kitchen_recipes_tea']`, `'gnome.php' => [..., 'kitchen_recipes_tea']`.
- Four tables (lazy try-SELECT-else-CREATE once per request, like s6a `mark_last_buy_table`; also add the CREATEs to `stops100_schema()`):
  `mark_road_log(user_id, route_id, day VARCHAR(10), walks INT DEFAULT 1, PK(user_id,route_id))`;
  `mark_stop_days(user_id, location_id, first_day VARCHAR(10) NULL, last_day VARCHAR(10) NOT NULL, PK(user_id,location_id))`;
  `mark_heard(user_id, pers VARCHAR(40), line INT, PK(user_id,pers,line))`; `mark_pest_log(tile_id, plot_id, day VARCHAR(10), PK(tile_id,day))`.
- Writers, each `if (!mark_hooks_on()) return;` + try/catch + error_log, for every gnome (not only holders):
  `mark_road_note($uid,$routeId)`: UPSERT day=gclock_my_date(), walks+1. Call in includes/adventure.php `arrive()` after `status='done'` when
  `($exp['kind'] ?? 'walk') === 'walk' && (int)$exp['route_id'] > 0` (turn-back never calls arrive: not logged).
  `mark_stop_day_note($uid,$locId,bool $new)`: new stamp -> INSERT first_day=last_day=today; else UPDATE last_day (INSERT with first_day NULL
  if no row); skip the write when last_day already = today (one SELECT). Call at the end of `stop_stamp()` (stop_pass.php:119) after the
  `stop_is_place` guard. `mark_heard_note`/`mark_heard_has` (see W5). `mark_pest_note($tileId,$plotId,$day)`: INSERT OR IGNORE.

### W2 (medium) Route menu: slot `route`, ctx `['u','r'=>visible_routes row,'from'=>int,'surface'=>'here'|'world','cost'=>int]`
Call sites: `here_route_info` (after `$body` is built, before return): `$fx = mark_flag_fx($uid,'route',[...,'surface'=>'here','cost'=>$cost])`;
if tags: `$body .= '<p class="muted mkf-route">' . implode(' · ', $fx['tag']) . '</p>'`. `go_panel_html`: inside `rcard__meta` before
`go_level_chip`, each tag as `<span class="pchip">TAG</span>`; cost = the ⚡ value that card prints. Never on hub peek (`here_hub_view`).
- a_long_way: `'📍 Place Lv ' . location_min_level(to)` + (" · a bit high"/" · too high" by the go_level_chip rule against u.level).
- canoes_counted_home: land = to.landscape ?: (from loc).landscape ?: 'grassland'; `LANDSCAPES[$land][0] . ' ' . LANDSCAPES[$land][1]`.
- counts_the_shadows: travel = gclock_on() ? gclock_time_cost('travel') * trail_sections($r) : (int)$r['walk_min'];
  start = gclock_me()['minute'] ?? (hollow_hour()*60 + (int)hollow_date('i')); dp = hollow_daypart(intdiv(start+travel,60) % 24);
  tag `HOLLOW_DAYPARTS[dp][0] . ' arrive at ' . strtolower(HOLLOW_DAYPARTS[dp][1])`.
- five_roads_worth_of_gossip: only when `from === $p['loc_id']` (Meadowmere, from the catalogue row); w = gclock_my_weather(to region code
  via `mark_region_code(to.region_id)`); tag `info.emoji . ' ' . info.label . ' there'` (hollow_weather_info(w, hollow_daypart())).
- harbour_masters_log: day = mkf_walked_routes[rid]; '' or missing -> nothing for '' rows with no log day ("walked, before your log" is NOT shown);
  day -> `'⚓ last walked ' . mkf_day_text(day)`.
- poled_every_channel: rid not in mkf_walked_routes -> tag `🌾 never walked` (ART A1).
- return_ticket: `↩️ back ⚡N` (N = ctx cost); if `road_closed($u,$r,(int)to.id)` -> `↩️ back: Closed (short)`.
- sized_up_the_condor: to.kind lair && ($lm = landmark_at(to.id)) && ($b = lair_boss($lm)) -> `🐉 boss Lv b.level`; name only if
  place_known(uid,to) (else "a boss").
- the_waterfall_carries_a_tune: to.kind wonder, region code 'CB', not ruined (`landmark_in_ruins`), and !landmark_done_today -> `✨ new today`.
- three_roads_and_a_long_way: stop_is_place(to) && ($h = stop_now(to)['hp']) !== '' -> `stop_happenings()[$h]` icon+name+" on today".
- lizard_on_the_bollard (world.php fast-travel rows): extract `travel_quote(array $u,int $rid): array ['free','cost','energy','mkFrom','mkFt']`
  from travel_to lines "$home = ..." to "$energy = mark_charge_energy(...)" (travel_to then uses it; identical behaviour). In the row with the
  Travel button: `mark_flag_fx($uid,'fasttravel',['u'=>$u,'rid'=>$rid])` -> tag `🦎 ⚡ left E` with E = max(0, u.energy - quote.energy)
  (refresh_energy already ran on world.php? if not, call it once before the list). Rows Here/closed/locked: nothing.
Edge: side paths to unknown places show only land/time/cost tags (no place names); closed roads still show tags; marks off -> no tags.

### W3 (medium) Satchel: slot `satchel_item` in `sh_bag_entries` (shelves.php), ctx `['u','item'=>$i,'IL'=>$IL,'node'=>player_node($u)]`
After `$tags` is built: `$fx = mark_flag_fx($uid,'satchel_item',[...])`; `$tags .= ' ' . implode(' ', $fx['tag'])`; `$small` += ' · '.implode(' · ', $fx['text'])
(plain text, escaped by `e($small)`); `$b = implode('', $fx['line']) . $b`. Compute node once before the loop.
- counted_goatbells: `$IL['gather'][$id]` -> text = land emoji list (LANDSCAPES[k][0] joined, "any" -> 🌍); line "Found here" when node.landscape in lands or 'any'.
- grafters_label: category seed && got_at -> text `got ' . nice_time(time()-ts(got_at)) . ' ago'`.
- reads_the_weave: categories seed/produce/flower -> text = first staple/uncommon region name from item_origin data (`$IL['regtier']`) + " +N" if more.
- shell_weight_scales: node.kind in market/hub; shopId = `q_val('SELECT id FROM shops WHERE location_id=? ORDER BY id LIMIT 1')`; category in the
  sell_to_shop list -> text `sells ' . money_txt(sell_quote_each($u,$i,$shopId))`. New pure in includes/world.php:
  `sell_quote_each(array $u,array $item,int $shopId): int` = $each = sell_price_with_bonus($item,$u,shop_sell_bonus(uid,shopId));
  $mk = mark_fx(uid,'sell',mark_ctx_shop(shopId,itemId)); room = (cap = shop_buy_floor) === null ? each : max(0,cap-each); return each + min(room, mark_more(each,$mk)).
- steam_room_recipes: count of KNOWN recipes (user_recipes) whose ingredients JSON has the item slug, or a family key `part_key(slug)` whose
  family = `part_family(item.slug,item.category)` -> text `in N recipes` (N=0: nothing).
- tinkers_squint: tool with `tool_wear_info($i,$wear,$uid)`, limit>0, left*100/limit < 25 -> text `🔧 worn` (ART A2).
- old_herbalists_almanac: category seed, plant p = `$IL['seed'][$id]`; region = node.region_id (none -> nothing); f = (native ? 1+(native_bonus_percent
  + journey native_plus)/100 : 1) * (climate_on ? max(0.1, 1+climate_tile(region,p)['grow']/100) : 1); pct = round((1/f-1)*100);
  line "🌿 Planted in <region>: grows in <nice_minutes(round(grow_minutes/f))> (<±pct>%)"; pct 0 -> "no change here".
- nose_for_masala (slot `satchel_top`, call in satchel_view.php above the shelves): read-only `mkf_cookable($uid)` = known cooking recipes
  with every ingredient held (family sums exactly as craft_recipes 115-160, incl. craft_mastery_qty; NO insert). Line "🥄 You have everything
  for: A, B, C (+N)" + link to Crafting; and in satchel_item a text `🥄` on items whose slug/family is used by one of them (ART A3).
Edge: tools/broken skip price; quick bar unchanged; satchel of another gnome does not exist; marks off -> no query.

### W4 (medium) World map notes: slot `world_map`, ctx `['u','rid'=>$mapRegion]`, rendered in world.php tab=map just before
`<?php if (!$gn): ?><div class="mapfolds">` as `<section class="box mkf-notes"><h3>📜 Map notes</h3>` + lines `</section>` (only if any line).
- answered_beacon: stop places of rid (`locations` with stop_is_place, sort_order) -> one line per stop "Name 🔨n 🥫n 🎈n" (STOP_METERS icons,
  `mark_bar_get`; latched = "✔"). Region with no stop: nothing.
- counted_from_the_top: only rid's code 'NA'; per zone (`zones` order): count of `locations` with zone_id and kind <> market where
  !place_known(uid,loc) -> "Zone name: N not found" (0 -> "all found").
- star_counters_chart: for rid's stop places: mark_stop_days.last_day -> "Name: today | N game days ago"; no row -> "not since your log".
- steppe_beacon_chain: region codes of mark_held (class any, region != '') -> "⛅ " + region gnomish_name + emoji label of gclock_my_weather(code).
- thar_she_blows: every region whose gclock_my_weather(code) in wind/storm -> "💨 Wind up today: A, B"; none -> "💨 Still air everywhere today".
- cartographers_corrections (no note line): in `region_map_svg` (maps.php ~622), `map_v2` (~632) and `maps_myc.php` (~895), when
  `stop_mark_flag(uid,'cartographers_corrections')` and the region code is 'NWE': for a segment a-b with a route id (one cached query
  `SELECT id,a_id,b_id FROM routes`) in mkf_walked_routes -> maps/map_v2: replace its stroke colour with "#3a2614"; myc: add class
  `mkf-walked` and `style="stroke:#3a2614"`. Add `data-mkf="cartographers_corrections"` on those paths.

### W5 (medium) Friends, passport, delve
- one_question_each: `villager_panel` after the chat form: line "🗓️ Last chat: <mkf_day_text(f.last_talk)>" or "never"; grid
  (`villagers_grid`): small text per met villager (one query `SELECT npc_id,last_talk FROM npc_friends WHERE user_id=?`).
- a_vow_against_repeating_yourself: friends.php `npc_talk`: `$idx = random_int(0, count($lines)-1); $line = $lines[$idx];` (same RNG call);
  `$heard = mark_heard_has($uid,$pers,$idx)`; `mark_heard_note(...)` after; if `$heard && stop_mark_flag($uid,'a_vow_against_repeating_yourself')`
  append ' (you have heard this one before)' after the closing quote. Note written for all gnomes while hooks on.
- drinks_through_its_feet: stop_pass.php region summary row: text "· N to go" (count-left) and when a stop_sets row scope 'region' target =
  region code exists and is not claimed: " · page pays <reward via stop_grant words>" (read-only: format the reward string, do not grant).
- guest_book_in_the_bark: `stop_stamp_tile` gets an optional `$firstDay` arg; stamped tile with first_day -> `<small>first: Day N</small>`.
- songline_hummed_back: delve_v2.php `dv2_menu_html`, only when `dv2_slug($sc['lm']) === 'the-red-rock-songlines'`: kinds = for each
  `landmark_runs` row of this gnome+landmark with route != '' : `dv_route(route, slug, stages)` nodes whose id in json picks -> kind set;
  choice buttons whose node kind is in the set get `<span class="dv2tick" aria-hidden="true">•</span>` + vh "walked before".
  Delve v1 (dv_on() off) has no forks: nothing (stated in text: "route menu").

### W6 (medium) Garden and kitchen/tea
- Garden (garden.php tile loop, owner's own garden only: plot user_id === current uid; visitors and community gardens: nothing):
  slot `garden_tile` ctx `['u','t'=>$t,'p'=>$p,'info'=>tile_info]`, tags appended to the tile's existing badge/title text.
  guinea_fowl_alarm: tile id in mark_pest_log for gclock_plot_date(plot) or the day before -> `🐦 pest lately`. Writer: garden_fx.php where
  a pest is set (line ~393 `$t['pest'] = $slug`) -> after the UPDATE (402) call `mark_pest_note(tile,plot,gclock_plot_date(plot))`.
  night_scented_bed: `garden_weeds_after($t,24) >= 40 && weeds < 40` -> `🌙 weeds soon`; already >=40 -> nothing (already flagged by bed_problems).
  sundial_on_the_quay: growing, not ready, wet_left>0 -> clock off `💧 Nh` (ceil) / clock on `💧 till you sleep`; thirsty -> nothing.
- Recipes (`sh_craft_entries`, tab cooking, known): rice_paper_labels: `user_recipes.made` 0 -> head tag `🏷️ never cooked`;
  mill_clock_regular (slot `craft_top`, call in craft_shelves.php under the strip when tab cooking): busy pots (`cook_pots` collected_at NULL
  and not ready) -> "⏲️ Next pot done in X" (clock on: game minutes from ready_tick vs day*1440+minute via gclock_span_text; else ready_at-now
  via nice_time); none busy -> "⏲️ All pots free".
- Tea (`tea_drawer_html` known rows with can and `tea_today($u)`): first_flush text "vs your cup: Grit +1" per stat diff of
  `tea_cup(parts,tier)['buff']` minus today's buff (0 diff -> "same as your cup"). best_view: in `tea_journal_html` unknown rows whose
  `tea_lacks($t, array_keys($have))` is empty -> `🍵 you hold every part` and header suffix "· N ready to try".

### W7 (small) Texts (D25), verbatim effects in FLAG_TEXT_FIX:
a_long_way_in_both_directions "The route menu shows the recommended level of the place at the far end"; canoes_counted_home "The route menu
shows the kind of land a walk crosses, which decides its creatures and finds"; harbour_masters_log "The route menu shows, for each road, the game
day you last walked it to the end"; the_waterfall_carries_a_tune "The route menu marks a way to an Isles wonder you have not tried yet today";
counted_goatbells "Your satchel shows on each gatherable's tile the landscapes it is found in"; grafters_label "Your satchel shows how long ago
you last got each seed"; nose_for_masala "Your satchel names the dishes you hold every ingredient for and puts a small ladle on those
ingredients"; reads_the_weave "Your satchel shows on each crop's tile the region it is native to"; shell_weight_scales "In a town, your
satchel shows what each thing would sell for at that town's shop"; old_herbalists_almanac "Seeds in your satchel show how a garden in the
region you are standing in would change their growing time"; answered_beacon "The World map lists your three bars at every stop of the region
you are looking at"; star_counters_chart "The World map lists how many game days it is since you last stopped at each stop of the region you
are looking at"; thar_she_blows "The world map shows the regions where the wind is up today"; songline_hummed_back "On the Red Rock Songlines,
the route menu marks with a dot the kinds of room you walked into there on earlier runs"; a_vow_against_repeating_yourself "Villager chats tell
you when a line is one you have heard before"; guinea_fowl_alarm "Your garden marks every bed that had a pest today or the game day before";
night_scented_bed "Your garden marks the beds whose weeds will need pulling within the next 24 garden hours"; sundial_on_the_quay "Your garden
shows on each bed how long its watering lasts: in hours, or until you sleep with the game clock on"; first_flush "The tea menu shows, beside
each tea you can brew, how its boost differs from the cup you are on"; mill_clock_regular "Your recipe book shows how long until your next busy
cooking pot is done"; the_best_view_in_the_hollow "Your Tea Journal marks the named teas still to find that you already hold every part for";
drinks_through_its_feet "Your passport shows on each region's page how many stamps are left and what filling the page pays".
Unchanged (code matches): counts_the_shadows, five_roads, lizard, poled, return_ticket, sized_up, three_roads, steam_room, tinkers,
cartographers, counted_from_the_top, steppe_beacon, one_question_each, rice_paper_labels, guest_book (old stamps show nothing: D16).

### W8 (medium) Tests: new `tests/stop_mark_flags_b.php` + `.sh` (stop_marks_hooks2.sh pattern; walk.sh install; player sprout; hooks1's
`$latch/$reset/setg`; clean up rows/settings); add `stop_mark_flags_b` after `stop_mark_flags` in `.github/workflows/ci.yml` line 77.
1. **Fails on current code**: latch poled_every_channel, sprout at a village with a never-walked road: GET here.php?o=routes HTML contains
   `data-mkf="poled_every_channel"` and "never walked"; after inserting an expeditions row (kind walk, status done, that route) it does not.
2. registry: every one of the 37 keys is in MARK_FLAG_FX_B, renderer exists. 3. marks off (`stop_marks_open=0`): every slot empty, no
   `data-mkf` on here.php, world.php?tab=map, inventory.php, villagers.php, garden.php; writers insert no rows.
4. travel_quote == travel_to charge (energy before/after for a non-home region); lizard tag "left E" = energy - quote.energy.
5. sell_quote_each == coins gained by sell_to_shop(qty 1) at the same shop (marks on, F01 held and not held).
6. arrive() writes mark_road_log day = gclock_my_date(); harbour tag shows mkf_day_text; turn-back (trail_back) writes nothing.
7. counts_the_shadows: game_minute 1000, travel 3x20 -> 17:40 -> 'day'/'dusk' per hollow_daypart_hours (assert computed dp).
8. return_ticket: a Seal-closed reverse direction (seals_open=1 test fixture of closed_roads.php test) -> "back: Closed".
9. herbalist: native seed in its staple region: pct = -round(100*nb/(100+nb)) with climate_on=0 (nb=native_bonus_percent).
10. mkf_cookable makes no user_recipes row (count before == after) and lists a dish whose ingredients were given.
11. stop_stamp twice same day: one mark_stop_days row, first_day == last_day; star line "today"; set the row 3 days back -> "3 game days ago".
12. npc_talk with mark_heard rows for every line index of the personality -> msg contains "heard this one before"; with none -> not.
13. pest note on a seeded pest -> tile tag; garden_weeds_after(weeds 39, bare, notill_weed_hours_bare=1) -> >=40 -> tag.
14. songlines: fake landmark_runs row with route seed + picks; menu marks exactly the choices of those kinds.
15. MARK_FLAG_PAGES: town.php?view=passport shows the guest_book chip when latched.

## 4. Order, files, size
W1 (after s6a W1) -> W2..W6 any order -> W7 -> W8. Sizes: W1 S, W2 M, W3 M, W4 M, W5 M, W6 M, W7 S, W8 M; no large item.
Files: NEW game/includes/stop_mark_flags_b.php; game/includes/stop_mark_flags.php (1 require + table merge: s6a overlap); stop_mark_charges.php;
stops.php (schema lines: s6a overlap); includes/adventure.php (arrive); includes/world.php (travel_quote, sell_quote_each: s6a W2 overlap
buy_from_shop); stop_pass.php; here_view.php (dock overlap risk); place_ui.php; world.php; shelves.php; satchel_view.php; craft_shelves.php;
tea_view.php; friends.php; villagers.php (includes); garden.php; garden_fx.php; garden_logic.php (garden_weeds_after); delve_v2.php; maps.php;
map_v2.php; maps_myc.php; claude/tools_export_stop_perks.py + game/includes/data/stop_perks.txt + claude/proposal-perk-impact.csv (every
text slice); tests/stop_mark_flags_b.php/.sh; .github/workflows/ci.yml (overlap s6a); CHANGELOG.md.

## 5. ART BACKLOG (6)
- A1 reed sprig 16x16 + 32x32, route rows/rcards chip; key poled_every_channel (replaces 🌾).
- A2 small spanner badge 12x12 + 2x, satchel tile corner; key tinkers_squint (replaces 🔧).
- A3 small ladle badge 12x12 + 2x, satchel tile corner + satchel line; key nose_for_masala (replaces 🥄).
- A4 guinea-fowl alarm badge 12x12 + 2x, garden bed corner; key guinea_fowl_alarm (replaces 🐦).
- A5 songline dot (ochre dot-painting style) 8x8 + 2x on delve route buttons; key songline_hummed_back (replaces •).
- A6 sundial / night-flower bed badges 12x12 + 2x; keys sundial_on_the_quay, night_scented_bed (replace 💧 / 🌙).

## 6. Risks
- Depends on s6a W1 API; if s6a changes names, adapt here (one require + one table merge).
- here_view.php/place_ui.php route chips beside dock work; world.php fast-travel rows; garden.php is large: keep edits to the tile loop.
- New logs start empty: harbour/star/guest_book/pest show little until play continues (stated in D4/D16/D18); `made`=0 for dishes cooked
  before mastery counts existed (rice_paper_labels may say "never cooked" for old dishes).
- answered_beacon reads ~3 bars x ~14 stops (`mark_bar_get` may migrate an old meter on read, as mark_card_html already does).
- travel_quote refactor must keep travel_to byte-identical in effect (test 4); sell_quote_each mirrors sell_to_shop first chunk only.
- Text regen file shared with all text slices: serialise W7.
