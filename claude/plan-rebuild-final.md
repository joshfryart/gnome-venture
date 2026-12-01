# Build spec: rebuild a whole area (final)
Fable, 2026-12-01, code 2.9.89. Self-contained: build from this file alone. Owner: "Amend, build".
Checked by reading code and data files. Not run, not simulated. Live setting rows not read (no database): no rule below depends on them.
(est) = not simulated. Paths are under `game/` unless they start with `tests/` or `claude/`.

## 1. Ground facts (verified in code)
| Fact | Where |
|---|---|
| Lasting marks, town states, stop pictures, seals, journey v2, world v2: all default '1' | `includes/functions.php` 620, 807, 811 |
| Bars Repairs / Larder / Cheer, 0-99 then latch at 100. One place a bar rises: `mark_bar_add()`. Result lines: `mark_after()` | `includes/stop_marks.php` 168, 265 |
| Per gnome per stop store: table `stop_prog` (user_id, location_id, k VARCHAR(60), n INT, data TEXT). Already in reset and delete | `includes/stops.php` 62, 841, 847 |
| Stop act: `stop_do()` returns `[ok, msg]`. Closing check line 886, energy + time line 921 (`spend_energy($uid, $energy, 'stop')`) | `includes/stops.php` |
| `spend_energy($uid, $n, $timeKey, $units)`: busy check, tired surcharge, clock charge | `includes/garden_logic.php` 335 |
| `gclock_time_cost($key)`: setting `time_<key>`, else `GCLOCK_TIME_DEFAULTS[$key]`, else 0. Each default key gets an int setting by itself (line 809) | `includes/game_clock.php` 619-631 |
| Stops close 22:00. `gclock_closed_reason($u, $loc, $minutes)` refuses an act that would end later | `includes/game_clock.php` 693 |
| Town states use R (steps at 34 and 100 per village). `town_state()` stops counting at Thriving | `includes/town_states.php` 62, 97 |
| Effects that exist: bar gain `.sartc-gain` + `window.gvSartTake` (`assets/hubscene.js` 318, 327); clock ghost `timeFx`, energy ghost `energyFx` (`assets/dock.js` 948, 1002); slow flag `window.__pftSlow` / sessionStorage `pftslow` (`assets/pftable.js` 106); drawn act strips `img[data-anim]` | |
| Keyframes that exist: `gvPop gvshake gvWig gvFlip gvNo gvStamp gvRise gvPetal cs-spark lowpulse` (style.css), `dkrise dkglow` (dock.css). Note `gvshake` is lower case | |
| CSP `style-src 'self'`: no style attributes, no injected style tags | `includes/functions.php` 195 |
| Gather tools (Hatchet, Rock Pick, Foraging Knife, Tide Bucket): level 3, 45-70 Petals. Sturdy level 12, Fine level 28 | `includes/tools.php` 82-97 |
| Timber Plank from 2 logs of any kind (pine, birch, driftwood, palm): possible in all 14 regions | `includes/data/crafts.txt` 78-82 |
- Every new switch does nothing when `stop_marks_on()` is false.

## 2. Settings (all values integers; switches are select 0 / 1 as the other flags)
| Name | Type | Default | Range | Schema file | Meaning |
|---|---|---|---|---|---|
| `act_time_by_kind` | switch | 1 | 0-1 | game_clock.php | 0 = every stop act costs `time_stop`, town acts free, as today |
| `act_pct_buy` | int | 0 | 0-800 | game_clock.php | % of `time_stop`: buy, snack, swap, seedswap |
| `act_pct_quick` | int | 67 | 0-800 | game_clock.php | gossip, pick, power, collect |
| `act_pct_round` | int | 133 | 0-800 | game_clock.php | contest, thread |
| `act_pct_sit` | int | 200 | 0-800 | game_clock.php | lore, rest |
| `act_pct_work_e0` .. `_e3` | int | 100, 200, 300, 400 | 0-800 | game_clock.php | check, craft, tend by the act's own energy (3 or more = e3) |
| `time_town_lo`, `time_town_mid`, `time_town_hi`, `time_town_read` | int | 10, 20, 40, 10 | 0-1440 | via `GCLOCK_TIME_DEFAULTS` | town act 0 energy / 1-4 / 5-8 / library read and quiz |
| `time_journey_stage` | int | 30 | 0-1440 | via `GCLOCK_TIME_DEFAULTS` | journey stage hand-in |
| `inn_chore_minutes` | int | 180 (was 240) | 0-960 | game_clock.php 786 + fallbacks 331, 411, 1006 | a stored live row wins; label follows the setting |
| `act_fx_on` | switch | 1 | 0-1 | functions.php | 0 = no fx key, no script |
| `repair_items_on` | switch | 1 | 0-1 | functions.php | 0 = bars as today; any bank is paid in on next read |
| `repair_free_gates` | int | 4 | 0-20 | functions.php | first crates left by Wren (section 5.4) |
| `area_rebuild_on` | switch | 1 | 0-1 | functions.php | Rebuild % and milestones |
| `repair_leads_on` | switch | 1 | 0-1 | functions.php | lead lines and beats |
- Stop act minutes = `intdiv(time_stop * pct + 250, 500) * 5` (nearest 5). No float. A changed live `time_stop` scales every row.
Names carry no `key`, `token`, `pass`, `_at`, `_done`, `last_`, so they travel in export / import.

## 3. Time table (`time_stop` = 15)
| Act | Now | New | Time key |
|---|---|---|---|
| buy, snack, swap, seedswap | 15 | 0 | `act_buy` |
| gossip, pick, power, collect | 15 | 10 | `act_quick` |
| contest, thread | 15 | 20 | `act_round` |
| lore, rest | 15 | 30 | `act_sit` |
| check / craft / tend, 0 energy | 15 | 15 | `act_work_e0` |
| same, 1 energy | 15 | 30 | `act_work_e1` |
| same, 2 energy (incl. `mend_board`, `tidy_yard`, `fill_shelf`, `hang_lanterns`, chores, porter) | 15 | 45 | `act_work_e2` |
| same, 3+ energy | 15 | 60 | `act_work_e3` |
| Town act 0 / 1-4 / 5-8 energy | 0 | 10 / 20 / 40 | `town_lo` / `town_mid` / `town_hi` |
| Library read, quiz | 0 | 10 | `town_read` |
| Journey stage hand-in | 0 | 30 | `journey_stage` |
| Repair crate hand-in | - | 0 | none |
| Inn chores | 240 | 180 | setting |
| Stop tier hand-in, ruin repair 480, vigil, lair 120, landmark 20, wander 20, gather 10, craft 15, sight 10, travel 10, nap 120 | same | same | |
- Rules:
- Energy for the key = the act's own energy from its data row, read before `mark_act_charges()` makes a first act free.
- A 45 min act cannot start after 21:15, 60 min after 21:00. Greyed tile reason: "Too late today (needs 45 min before 22:00)."
- Town acts go through `spend_energy()` when the switch is on: busy check and tired surcharge are new for them. Closed check with the town row first.
- Journey stage: `gclock_charge($uid, 'journey_stage')` after a good hand-in. Never blocks.
- From mid game (about level 20, est) time, not energy, is the day's cap. Sim before raising e2 to 60 (pct 400).

## 4. Shared contract (parallel tasks code against this)
Loader in `includes/functions.php` (core): `rb_load(string $name): bool` = require_once `includes/<name>.php` when the file exists. Every cross-task call is `if (rb_load('x')) ...` or `function_exists(...)`. A missing file = feature off, no error.

| Function | File (owner) | Returns | Called from (owner of the call site) |
|---|---|---|---|
| `gclock_stop_key(array $a): string` | game_clock.php (times) | `'stop'` when switch off, else key of section 3 | stops.php 886, 921 (core); here_view.php tile reason (fx); local.php labels (times) |
| `act_fx_note(array $fx): void`, `act_fx_take(): ?array` | new act_fx.php (fx) | request-level collector; take empties it; null when `act_fx_on` 0 | stops.php end of `stop_do`, stop_marks.php `mark_after`, functions.php `flash` (core); includes/town.php (times); crate.php (gates); area_rebuild.php (area); here_view.php, spot_card.php (fx) |
| `repair_gates_on(): bool` | new repair_needs.php (gates) | marks on and `repair_items_on` 1 | all gate callers |
| `repair_gate_filter(int $uid, array $loc, int $cur, int $pts): int` | repair_needs.php | points that may be added now; banks the rest itself | stop_marks.php `mark_bar_add`, bar `repairs` only (core) |
| `repair_gate_lines(int $uid, array $loc): array` | repair_needs.php | held / free-crate lines for the result text | stop_marks.php `mark_after` (core) |
| `repair_gate_row_html(int $uid, array $loc): string` | repair_needs.php | crate row, '' when none | stop_marks.php `mark_bars_html` (core); stop_art.php card (gates) |
| `repair_gate_state(int $uid, array $loc): array` | repair_needs.php | `[paid, next, held 0/1, bank, needs[]]` | repair_leads.php (leads); here_view.php strip tile (fx) |
| `area_rb_after(array $u, array $loc): array` | new area_rebuild.php (area) | milestone lines; pays rewards; notes fx `ms` | stop_marks.php `mark_after` after a Repairs add (core); crate.php (gates) |
| `area_rb_row_html(int $uid, int $rid): string` | area_rebuild.php | one-line Rebuild row | stop_art.php card (gates) |
| `area_rb_tenths(int $uid, int $rid): int` | area_rebuild.php | best B in tenths, 0-1000 | area files; repair_leads.php |
| `lead_part_html(int $uid, int $rid, string $part): string` | new repair_leads.php (leads) | lead name, line, link | area_rebuild.php parts list (area) |
| `lead_stop_line(int $uid, array $loc, array $folk): string` | repair_leads.php | chat line by bar state, '' = no change | stop_folk.php `stop_chat_line` (leads) |
- fx payload: `{k: kind or act slug, r: win|near|miss|done, i: icon, latch: ''|repairs|larder|cheer, ms: 0|15|34|50|75|100, crate: 0|1}`.

## 5. Repair crates (gates on the Repairs bar)
### 5.1 Rule
- Only village stops. No gates at havens or the market town (`stop_is_place()` true = skip). Larder and Cheer: no items.
- Gate g unpaid: Repairs cannot pass g - 1 (33, 66, 99). Extra points go to a bank. No cap on the bank.
- The next unpaid gate can be paid at any time, before the bar reaches it. Gates are paid in order.
- Hand-in: 0 energy, 0 minutes, not an act of the day, +XP 10 x tier, +2 friendship with the mender if the stop has one active.
- Paying a gate: bank is paid in, at least 1 point (33 becomes 34 at once, so the picture changes on the hand-in).
### 5.2 Data
`stop_prog` rows on the stop: `gate:repairs` n = highest gate paid (0 / 34 / 67 / 100). `gatebank:repairs` n = banked points. On location 0: `gatefree` n = free crates used (if a foreign key refuses 0, use the home village row).
File `includes/data/repair_needs.txt`, own parser in repair_needs.php (do not widen `build_parse_needs`):
```
# T | tier | gate | needs        R | region code | gate | needs (overrides the tier row)
T|1|100|a:3
T|2|34|a:3
T|2|100|b:2,built:1
T|3|34|a:4
T|3|67|built:2,b:2
T|3|100|built:2,fine:1
T|4|34|a:5
T|4|67|built:5,b:3
T|4|100|built:3,fine:2,meal:1
T|5|34|a:6
T|5|67|built:8,b:4,fine:1
T|5|100|built:4,rare:1,fine:2,meal:2
R|OC|34|a:8
R|OC|67|built:11,b:5,fine:2
R|OC|100|built:5,rare:2,fine:3,meal:3
```
| Token | Takes |
|---|---|
| `a`, `b` | the region's two local finds (`region_locals.txt`) |
| `built` | any mix of Dressed Stone, Timber Plank, Rope. Order: the kind held most first, then slug |
| `fine` | uncommon or rare find, cheapest first, uncommon before rare |
| `rare` | rare find, cheapest first. Taken before `fine` |
| `meal` | home-cooked meal or feast (as `rebuild_supply` 'meal') |
- A tier's gates = the rows present (tier 1: 100 only; tier 2: 34, 100; tiers 3-5: 34, 67, 100).
Home village of a gnome, in any region: tier 1 row with that region's `{a}`.
Goods value per stop (est, Petals): T1 24, T2 57, T3 121, T4 225, T5 400, Coralscatter 605. Coralscatter is the hardest area.
### 5.3 Item gates verified per region (data files: zones x gatherables x crafts)
Rope is never asked by name (no local rope in CA, SA, MENA, EA). Stone is never asked by name (none local in CB, SEA). `built` is always possible with planks from local logs.

| Region | Tier | `{a}` (zones, tool) | `{b}` (zones, tool) | Plank logs | Note |
|---|---|---|---|---|---|
| NA Maplewold | 1 | birch-log (1, 2, 4; axe) | pine-resin, not asked | birch | Axe is level 3: see 5.4 |
| CA Maizehollow | 2 | red-ochre (3, 4; pick) | laterite-clay (2; pick) | birch z1 | |
| NWE Mistmoor | 2 | sphagnum (4; knife) | cottongrass (4; knife) | birch, pine | Both only in zone 4 (hard). Sim must check |
| CB Sunsprinkle | 3 | driftwood (1, 2; axe) | coir-fibre (1; knife) | driftwood, palm | |
| SA Rainroot | 3 | palm-trunk (3; axe) | fiddleheads (3; knife) | birch z1, pine z2 | Both only in zone 3 (hard) |
| SE Olivewhistle | 3 | flint (2, 4; pick) | sea-salt (1, 3; bucket) | driftwood | |
| EE Birchbramble | 3 | birch-log (1, 2; axe) | river-clay (1, 3; pick) | birch | |
| MENA Dunewhisper | 4 | red-ochre (3, 4; pick) | desert-sage (4; knife) | driftwood z1 | |
| CSA Spicepeak | 4 | slate-shard (4; pick) | pine-resin (3, 4; Sturdy knife) | pine | `{b}` uncommon, fine at tier 4 |
| WCA Greatcanopy | 4 | laterite-clay (3; pick) | palm-trunk (3; axe) | birch z1, driftwood z4 | |
| ESA Thornacre | 4 | flint (1, 2, 4; pick) | red-ochre (2, 4; pick) | birch z1 | |
| EA Blossomreach | 5 | pine-log (2; axe) | river-clay (1; pick). Was slate-shard, which does not grow there | pine | Edit `region_locals.txt` line `EA|pine-log|river-clay`. Stop tier themes in EA change with it |
| SEA Monsoon Tangle | 5 | coir-fibre (3; knife) | palm-trunk (3, 4; axe) | driftwood, palm | |
| OC Coralscatter | 5 | coir-fibre (1; knife) | spiral-shell (1, 2; bucket) | driftwood, pine | |
- Fine finds need a Sturdy tool (level 12; first asked at tier 3, level 25+). Rare finds need a Fine tool (level 28; asked at tier 5, level 45+).
### 5.4 Free crates and old saves (exact)
| Case | Rule |
|---|---|
| Free crates | While `gatefree.n < repair_free_gates` and the gate uses the tier 1 row: the gate is paid by Wren when the bar first reaches g - 1. No hold, no tap. Line: "Wren left a crate here. Next stop, bring your own: 3 Birch Log." `gatefree` rises with `n = n + 1` |
| Start of `gatefree` | First read for a gnome: n = number of Repairs latches the gnome already holds. Veterans with 4 or more get none |
| No gate row yet (lazy, first read, insert only if absent; no boot step) | latched = 100. Else bar >= 90 = 100 and one notice "Wren left the last crate at <stop>." Else highest gate of the tier <= bar. Else 0 |
| Veteran lesson | First time any gate holds for a gnome with 1+ old latches: one notice "Repairs now need a crate of materials at set points. Your finished stops are untouched." |
| Nothing taken back | Latched stays latched. A paid gate stays paid, also when `mark_decay` lowers the bar under it |
| Switch off with a bank | Next read pays the whole bank in, no gate |
### 5.5 Edge cases (exact)
| Case | Rule |
|---|---|
| Hand-in place | Crate row on the stop card, always there while a gate is unpaid. Form posts to new `game/crate.php` (POST, CSRF, then flash and redirect back). Needs: gnome stands at that village, no active expedition. Never needs a villager |
| Mender away or off | No effect on the hand-in. Only the lead's line is skipped. Mender = first active villager in slot order |
| After 21:40, after 22:00, busy with a long job | Hand-in allowed: 0 minutes, no `gclock_closed_reason`, no `spend_energy` |
| Confirm | `<details>` in the crate row: exact items it will take ("3 Birch Log, 1 Timber Plank, 1 Oak Gall"), then button "Give these". Form carries `gate` and `pick` = hash of the item id:qty list |
| Satchel changed since the card was drawn | `pick` differs: nothing taken. "Your satchel changed. Check the list again." |
| Partial crate | All or nothing. Each item `UPDATE user_items SET qty = qty - ? WHERE ... AND qty >= ?`; any 0 rows = roll back, "Crate is short: 1 Birch Log." No partial store |
| Double submit, two tabs | One transaction: `UPDATE users SET id = id WHERE id = ?` (lock), then `UPDATE stop_prog SET n = <gate> WHERE ... k = 'gate:repairs' AND n = <previous gate>`. 0 rows = roll back, "Already handed in." Nothing taken twice |
| Bank race (acts run outside the user lock) | Bank only moves by SQL `n = n + ?`. Pay-in: `UPDATE ... SET n = 0 WHERE n = <read value>`, then `mark_bar_add(max(1, bank))`. The filter caps every add at g - 1, so no request can pass an unpaid gate |
| Bank left with its gate paid | Every `repair_gate_filter` and every crate row render pays it in first |
| Gift to the mender | Never counts toward a gate. `stop_gift()` unchanged. This closes the gift-back loop of mark `first_gift_to_the_stops_folk` |
| Missing tool | Crate row adds: "Birch Log needs a Hatchet (Tool shop, level 3)." when `tool_power()` of the item's tool is 0 |
| Shared sinks | Crate row fold lists the gnome's other open asks for the same item from stop tiers and journey stages only |
### 5.6 Why-stuck text
| Where | Text |
|---|---|
| Act result, some points added | "Repairs +4 (33). Held: hand in the crate (3 Birch Log). 7 banked." |
| Act result, none added | "Repairs held at 33. Hand in the crate (3 Birch Log). 11 banked." |
| Stop card next line | "Held at 33. The crate: 3 Birch Log. You have 1." |
| Bar | `aria-valuetext="33 of 100, held until the crate is handed in"` |
| Fold "What is this?" (same pattern as `stb-more`) | "At set points the menders need materials. Hand in the crate and the work goes on. Points you earn meanwhile are kept." |
- No tour step added.

## 6. Area rebuild
### 6.1 Rebuild % (integers; tenths of a percent)
Per village, w in thousandths: latched 1000. Bar 34-99: `500 + intdiv(400 * (bar - 34), 65)`. Bar 0-33: `intdiv(500 * bar, 34)`. Home village: at least 500.
`B = intdiv(sum(w), N)`, N = `count(town_region_villages($rid))` whatever it is (Maplewold 12 with world v2, 10 without). B is 0-1000, shown "46.3%".
Best value kept in `stop_prog` on the town row, `rb:best` (`n = GREATEST(n, ?)`). Screen shows the best, never lower.
Town states stay on R in this build. Seed ladder gates and Standing do not change. A held gate at 33 gives w 485: Rebuild % waits for the crate.
Computed in area_rebuild.php from `town_region_parts()`, never from `town_state()`.
### 6.2 Milestones (on B; names differ from the town state names on purpose)
| B | Name | Moment | Reward (T = tier) | Seen |
|---|---|---|---|---|
| 15 | First cart | result line + letter | 50 x T Petals | cart mark line on the town banner |
| 34 | Scaffolds up | letter, lead beat 3 | 3 of the area's `{a}` | scaffold strip on the banner (CSS + emoji) |
| 50 | Half mended | letter | 100 x T Petals, 40 x T XP | |
| 75 | Market day back | letter + banner line. No NPC moves | 3 of this area's `{b}` | bunting strip on the banner |
| 100 | Rebuilt | letter | title "Rebuilder of <area>", plaque line on the town page with gnome name and game day | every stop fixed |
- Store: `stop_prog` on the town row, `rb:<n>`, insert once; the reward is paid only by the request whose insert worked. `n` 1 = paid, 0 = silent.
Old saves: first read for a gnome and area (no `rb:init` row) writes `rb:init` and a silent `rb:<n>` for every milestone at or under B now. No reward, no letter. Only later crossings pay.
Letters use the same send call as `stop_art_wren_check()`. Existing Wren letters (arrive, mending, thriving) unchanged.
### 6.3 Parts list (the story; does not change B)
Parts = the area's journey chapters except slugs `the-crossing` and `the-last-page`, plus "Town square" (the town's own Repairs bar), plus each ruined haven of the area. Each row: project name, tick, lead (section 9). Shown on Wren's area page under the Rebuild bar.
### 6.4 Seals
No new gate. Seal stays at Standing 78. Rebuild % does not feed Standing. Warden's three lines unchanged; the fold gets one row: "Rebuilt 46.3% (does not open doors)". A gnome can hold the Seal at Rebuild 0%.

## 7. Display
### 7.1 Where things show
| Thing | Place | File, function |
|---|---|---|
| Crate row | stop card, under the Repairs bar | stop_art.php `stop_art_card_html`; stop_marks.php `mark_bars_html` (Do tab) |
| 📦 tile | first in the Do here strip, only while a gate holds; links to the card `#crate` | here_view.php `here_extra_list` |
| Rebuild % | 1 stop card row. 2 town banner. 3 Wren's area page (`town_state_count_html`) | stop_art.php, town_states.php |
| Rebuild %, one figure | region map notes strip; status popover Now tab; Warden fold | map_notes.php, dock.php, seals.php `seal_warden_parts` |
| Not shown | dock plate (no room), Warden's three lines | |
### 7.2 Per viewport
| Viewport | Stop card | Crate row | Rebuild % | fx overlay |
|---|---|---|---|---|
| 915 x 412 landscape, dock | card in the popover, bars in one column | one line: 📦 + need + "you have n" + Hand in. Items wrap to a second line. Button 44 px high | one line under the bars: "🧱 Maplewold 46.3%" + thin bar | 160 x 96, clamped inside the scene box above the dock; emoji 16 px (height under 420) |
| Desktop (width 1024+) | card in the side column | one line; fold opens in place | row on the card, bar on the town banner, full list on Wren's page | 160 x 96, emoji 20 px |
| Portrait (width under 480) | card full width, stacked | two lines; `<details>` opens under it, button full width 44 px | row on the card; banner bar full width | 160 x 96 centred on the anchor, emoji 20 px |
- No horizontal scroll in any of the three. Text never under 12 px.
### 7.3 CSP-safe styling
- Server HTML: classes only. Bar widths use the existing `sartw5` step classes (5% steps). Rebuild bar: class `rbw0` .. `rbw100` in steps of 5, from `intdiv(B, 50) * 5`.
- New CSS in new files, one per task: `assets/actfx.css`, `assets/crate.css`, `assets/rebuild.css`. Linked by layout.php when the file exists.
- JS positions with CSSOM (`el.style.setProperty`) and `el.animate()` only. Never `setAttribute('style')`, never a `<style>` node.

## 8. Animation engine
Files: new `assets/actfx.js` (`window.gvActFx(fx, anchorEl)`), `assets/actfx.css`, `includes/act_fx.php`.

| Rule | Spec |
|---|---|
| Trigger, JSON path | `fx` key in `here_do_reply()` and `spot_card_reply()`. Called in hubscene.js (Do here handler after `box.innerHTML`, rest stop handler) and dock.js (strip reply, beside `gvSartTake`) |
| Trigger, full-page path | `flash()` attaches the pending note to the flash entry it makes (same life as the message). Layout prints it as `data-fx` JSON on the flash element. actfx.js plays it once on load; not on `pageshow` with `persisted` |
| Count | One effect per act, cap 0.8 s. A second (cap 1.2 s, starts 0.25 s before the first ends) only for `latch` or `ms`. Total cap 2.0 s |
| Not added | Bar gain stays `.sartc-gain`. Clock stays `timeFx`. Energy stays `energyFx`. No area "+0.4%" ghost |
| Anchor | `.doresult`, else the popover picture, else the tapped tile |
| Skip | Act effect skipped when the picture has `data-animating` (a drawn strip plays). Latch and milestone still play |
| Overlay | one `div.afx` `aria-hidden="true"`, `pointer-events: none`, 3-8 emoji `span.afx-i`. Stagger by classes `afx-n1` .. `afx-n8`. Any `pointerdown` removes it. Result text is on screen first, never waits |
| Reduced motion | one still icon, opacity fade 0.4 s. Also no bar-fill transition and no banner slide in the new CSS |
| Slow device | `window.__pftSlow` or sessionStorage `pftslow` = '1', or own check (10 frames, mean over 50 ms): still icon for the rest of the tab |
| New keyframes (only these) | `fxArc`, `fxBurst`, `fxSwing`, `fxDrop`, `fxSweep` |

| fx | Recipe (main emoji = the act's icon) | s |
|---|---|---|
| check win / miss | icon `fxSwing` x2 + ✨ x3 `fxBurst` / icon `gvshake` + 💨 `gvRise` | 0.8 / 0.6 |
| craft | 2 dots `fxArc` to centre, icon `gvPop` | 0.8 |
| tend | icon `fxDrop`, 🌱 x3 `gvRise` | 0.8 |
| contest win / miss | 🎀 `gvStamp` + 🎊 x5 `fxBurst` / 🎗️ `gvWig` | 0.8 / 0.6 |
| pick win / miss | icon `gvFlip` + 🌟 `gvPop` / `gvFlip` + 💨 | 0.8 / 0.5 |
| power win / near, miss | ⭕ `fxArc` + 🎯 `gvPop` / ⭕ `fxArc` + `gvWig` | 0.8 / 0.7 |
| collect | 🔍 `fxSweep`, ✔ `gvPop` | 0.8 |
| lore | 📖 `gvPop`, "…" x3 `gvRise` | 0.8 |
| rest | 💤 x3 `gvRise` | 0.8 |
| buy, snack / swap, seedswap | 🪙 `gvRise` + icon `fxDrop` / two icons `fxArc` mirrored | 0.6 / 0.7 |
| gossip / thread | 💬 `gvPop` x2 / 📜 `gvFlip` | 0.7 / 0.8 |
| `mend_board` / `tidy_yard` / `fill_shelf` / `hang_lanterns` | 🔨 `fxSwing` x3 / 🪵 x3 `fxDrop` / 🧺 x3 `fxSweep` / 🏮 x4 fade in, `dkglow` on last | 0.8 |
| town act ok / fail / read / quiz right, wrong | icon `gvPop` + 🪙 `gvRise` / `gvshake` / 📖 `gvFlip` / ✔ `gvStamp`, ✖ `gvNo` | 0.5-0.8 |
| crate hand-in (`crate: 1`) | 3 item icons `fxArc`, 📦 `gvStamp` | 0.8 |
| latch (second) | stamp word Mended / Stocked / Merry `gvStamp`, 🌟 x6 `fxBurst` | 1.2 |
| milestone (second) | banner `dkrise` under the header, 🌸 x5 `gvPetal` | 1.2 |
- Art not needed. Wanted later: list in new `claude/act-fx-art-backlog.md` (12 sprites 32 x 32: hammer, crate, scaffold, lantern string, stamp x3, ribbon, ring, wheel, bell, cart; 14 keepsakes; banner scaffold, bunting, cart mark).

## 9. NPC leads (real rows only)
A lead is always a database row. Named story cast (Bodkin and Thrum, Fenna, Tully, Garrow, Hobb, Fusby, Ottilie, Linnet, Sorrel, Morelby, Pell, the Stranger) are not rows: they are never a lead, never linked, never placed. They may only be quoted inside a line of text; in tiers 3-5 only Pell, Morelby, Linnet, the Stranger.

| Lead | Row | Rule |
|---|---|---|
| Stop mender | `stop_folk` | first active villager of the stop in slot order. None active = no line |
| Area lead | `npcs` | giver slug of the area's first chapter that has one, if it resolves in `npcs`. Else the mender of the area's lowest-id village |
| Part lead | `npcs` or `stop_folk` | chapter `npc_slug` if it resolves. Else the mender of the lowest-id village in the chapter's zone. Zone 0, Town square, havens: the area lead |
- Area lead slugs (in `journey_chapters.txt`, market staff rows): NA clover-puddlejump, CA hazel-dewberry, NWE willow-rootstock, CB nettle-thornwhistle, SE dew-dewberry, SA rowan-burrowman, EE ginger-thornwhistle, MENA holly-barkley, CSA sage-dewberry, WCA lark-fernsway, ESA poppy-puddlejump, EA fennick-barkley, SEA moss-petalwing, OC quill-rootstock. `ottilie-kettlewick` (M5) does not resolve: falls to the zone mender. Link to the NPC only when the slug resolves.
- Data, no identities in the files (they cannot go stale):
- `includes/data/repair_lines.txt`: `state | personality or any | line`. States: `low` (bar 0-33), `held`, `paid`, `work` (34-99), `done`. Tags `{folk} {place} {item}`; `{item}` only in `held`.
- `includes/data/area_leads.txt`: `area code | part (chapter slug, town, or *) | beat 1-5 | line`.
- Stop lines (any personality unless said): low "Roof's been like that since my gran. Nobody's job, see." held "We can go on once there's {item}. I'd fetch it, but I'd have to stop holding this up." paid "That'll do it. Stand back. No, further." work "Scaffold's up. First time {place} has had a ladder in years." done "Mended. I keep looking up at it. Habit." Grumpy held "{item}. Not much to ask. I asked anyway." Proud done "Best roof on the road. Tell them at the next stop."
- Beats, once each, stored `lead:<part>:<beat>` on the town row (longest key 44 chars):

| Beat | When | Content |
|---|---|---|
| 1 | first talk, B under 15 | what broke. No ask |
| 2 | part open | next stage or gate, item names, how many the gnome holds |
| 3 | part half done, or B 34+ | short thanks |
| 4 | part done | done line. +3 friendship when the lead is a `stop_folk` row |
| 5 | Seal held | one line about Wren arriving. Names no next lead and no next area |
- Beat 1 lines (`*` part): NA "The roof went in the winter. The sap doesn't know that. It's running anyway." CA "Granary door's off. The maize does not mind. The mice are thrilled." NWE "It's a bridge on one side. We need the other side." CB "A lamp nobody keeps is still a lamp. Bring oil." SE "The sails are fine. It is the hill that moved." SA "Jetty goes halfway. So do the canoes." EE "Hay's wet. Barn's wetter. Start with the roof." MENA "It turns if you push. I've been pushing since spring." CSA "Twelve walls down. Tea grows on the thirteenth." WCA "No platform, no stories. I've been telling them to a stump." ESA "Handle's there. Pump's there. They've not met in years." EA "It was red. It was also a bridge." SEA "Four stilts left of twelve. The boats are being brave." OC "Furthest garden there is. Somebody lit a lamp here last year. Not us."
- Maplewold part lines (beat 1 / beat 4):

| Part (chapter) | Beat 1 | Beat 4 |
|---|---|---|
| m1 Sugar Shack | as NA above | "First jar's yours. Second is Wren's. Don't mix them up." |
| m2 Mill Sluice | "The tinkers were by. 'Four planks.' 'Five.' It leaks, is the point." | "It holds. It mostly holds." |
| m3 Lost Lantern | "The ferrywoman names every boat. She'd like to see them." | "There's the Patient Heron, she says. Hello, you." |
| m4 Sluice Gate | "Beavers owe six logs. We owe the beavers nine. Write that down." | "Ledger's square. First time since the Quiet." |
| m5 Camp Lamps | "Three chairs short. I counted twice." | "Sit. That one's yours now." |
| m6 The Cairns | "One stone a year. My knees want company." | "Walkers counted this year: one. That is up from none." |
| town | "No carts, no stamps. The clerk's ink is going dry." | "Stamped. And again. Lovely." |
- Other beats and other areas' parts: the doer writes them in the same dry voice, max 140 characters, no em dash.

## 10. Tests
New suites (each `tests/<name>.php` + `.sh` like the others; `.js` ones as `tests/dock_do_here.js`):

| Suite | Task | Must assert |
|---|---|---|
| `rebuild_hooks.php` | core | hooks do nothing with the new files absent, with each switch 0, and with `stop_marks_open` 0; `flash` carries fx once |
| `act_times.php` | times | section 3 row by row; `time_stop` 30 doubles all; switch 0 = 15 for all and town acts free; energy from the act row when a mark makes it free; 21:16 refuses a 45 min act; town act busy check |
| `actfx.php` | fx | payload per kind and result; `act_fx_on` 0 = no key; take empties |
| `actfx.js` | fx | 915 x 412, 1280 x 800, 390 x 844: overlay inside the view, no style attribute in DOM, reduced motion = one still icon, `pftslow` = still icon, pointerdown removes, overlay gone by 2.1 s |
| `repair_needs.php` | gates | parser; hold at 33 / 66 / 99; bank no cap (52 point act); pay-in at least 1; lazy grandfather incl. 90+ free; free crates count and veteran start; home village tier 1; no gate at haven or market town; double submit; two-request race (second CAS fails, items once); partial crate rolls back; `pick` mismatch; hand-in at 21:50 and while busy; gift does not move the gate; decay under a paid gate; switch off pays the bank; every `{a}` `{b}` of section 5.3 grows in a zone of its region |
| `area_rebuild.php` | area | B formula at 0 / 33 / 34 / 99 / latched; home floor; best never drops; first read silent; each milestone pays once under two requests; states and seed ladder unchanged; fold text |
| `repair_leads.php` | leads | every lead id is a real `npcs` or `stop_folk` row; no cast name resolves as a lead; fallback when a slug is missing; 14 areas have a beat 1 line; `{item}` only in `held`; beats once; away mender = no line, hand-in still works |
- Existing suites to update (15):

| Suite | Task | Change |
|---|---|---|
| `tests/settings_transfer.php` | core | add the new switches (check first whether it counts schema keys) |
| `tests/stop_mark_flags.php`, `tests/maplewold_side_quests.php` | core | read `stop_do` lines: pin `repair_items_on` 0 |
| `tests/stop_art_states.php` | core pins; gates then edits | lines 258, 261 cross gates by `mark_after`; card text gains the crate row |
| `tests/stop_marks.php` | core pins; gates then edits | line 120 decay to 35; latch section |
| `tests/stop_card_bar.js` | gates | new card rows |
| `tests/game_clock.php` | times | `inn_chore_minutes` 180, "game hours of chores" text, new time keys |
| `tests/stops100.php` | times | act loops in one game day now run out of time: reset the minute as line 346 does |
| `tests/dock_do_here.js` | fx | reply has `fx`; 📦 tile |
| `tests/town_states.php` | core pins; area then edits | line 192 latch; count html gains the Rebuild line |
| `tests/town_state_banner.php` | area | banner gains the Rebuild bar; old text stays |
| `tests/stop_states_finish.php` | core pins; area then edits | letter order with 34 / 75 letters |
| `tests/seals_standing.php`, `tests/closed_roads.php`, `tests/map_gates.php` | area | Warden fold row |
| `tests/seed_ladder.php` | area | no edit expected; run to prove states did not move |
- "core pins" = one line setting `repair_items_on` 0 so the old suite keeps testing the old thing. Core merges first, so no two parallel tasks edit one file.

## 11. Build tasks (6, parallel after core)
Rules for every doer: own worktree, own branch. Touch only the files listed. No version bump, no CHANGELOG edit (the changelog line goes in the commit message; the integrator bumps once). Calls into another task's file only through section 4, always guarded.

| # | Branch | Owns (exact files) | Depends on | Merge | Suites |
|---|---|---|---|---|---|
| 1 | `wk-rb-core` | `includes/functions.php` (4 switches, `repair_free_gates`, `rb_load`, `flash` fx), `includes/stops.php` (lines 886, 921 use `gclock_stop_key`; fx note at end of `stop_do`), `includes/stop_marks.php` (`mark_bar_add` filter, `mark_after` gate lines + `area_rb_after` + latch note, `mark_bars_html` crate row), `includes/layout.php` (3 CSS links, actfx.js tag, `data-fx` on flash); pins in the old suites | none | 1st | new `rebuild_hooks`; `settings_transfer`, `stop_mark_flags`, `maplewold_side_quests` |
| 2 | `wk-rb-times` | `includes/game_clock.php`, `includes/town.php`, `includes/local.php` (labels 64, 71, 196), `includes/journey_v2.php` (stage charge) | 1 | 2nd | new `act_times`; `game_clock`, `stops100` |
| 3 | `wk-rb-fx` | new `assets/actfx.js`, `assets/actfx.css`, `includes/act_fx.php`, `claude/act-fx-art-backlog.md`; `includes/here_view.php` (`fx` key, too-late tile reason, 📦 tile), `includes/spot_card.php`, `assets/hubscene.js`, `assets/dock.js` | 1 | 3rd | new `actfx.php`, `actfx.js`; `dock_do_here.js` |
| 4 | `wk-rb-gates` | new `includes/repair_needs.php`, `includes/data/repair_needs.txt`, `game/crate.php`, `assets/crate.css`, `claude/rebuild-sim.php` (+ its output `claude/rebuild-sim.txt`); `includes/stop_art.php` (card rows, `stop_art_next_line`), `includes/data/region_locals.txt` (EA) | 1 | 4th | new `repair_needs`; `stop_art_states`, `stop_marks`, `stop_card_bar.js` |
| 5 | `wk-rb-area` | new `includes/area_rebuild.php`, `assets/rebuild.css`; `includes/town_states.php` (banner, `town_state_count_html`), `includes/seals.php` (fold row), `includes/map_notes.php`, `includes/dock.php` (Now tab line) | 1 | 5th | new `area_rebuild`; `town_states`, `town_state_banner`, `stop_states_finish`, `seals_standing`, `closed_roads`, `map_gates`, `seed_ladder` |
| 6 | `wk-rb-leads` | new `includes/repair_leads.php`, `includes/data/repair_lines.txt`, `includes/data/area_leads.txt`; `includes/stop_folk.php` (`stop_chat_line` hook), `includes/journey_view.php` (lead link) | 1; final test run after 4 and 5 are merged | 6th | new `repair_leads` |
- Flow: 1 alone. Then 2, 3, 4, 5, 6 at the same time, each branched from the tip with 1 merged. Merge in the order above; no file is owned twice among 2-6. After all six: integrator runs every suite of section 10, bumps the version once, one changelog entry.
- Sim (in task 4, `claude/rebuild-sim.php`, no game code): game days to Rebuild 15 / 50 / 100 per tier with crates and the new times; Petals of goods per area; rare and meal supply for Coralscatter; whether Mistmoor and Rainroot `{a}` is reachable at the area's entry level. The owner reads `claude/rebuild-sim.txt` before the release goes live.

## 12. Decisions taken (all closed)
| Topic | Taken |
|---|---|
| Crates | Gate the bar (not a boost). Bank, no cap. Gate 34 kept in tiers 2-5, `{a}` only. None at the market town or havens. None for Larder or Cheer |
| Old saves | Bars at 90-99: last gate free, one notice. Milestones already passed: silent, no reward |
| Numbers | Rebuild % does not feed Standing. Town states stay on R. 2-energy acts 45 min now, 60 after the sim |
| World | Coralscatter hardest. No "rebuild before moving on" rule: Seal 78 is the only door. Stone, plank, rope stay shared. EA `{b}` = river-clay. Cast quoted in text only |
