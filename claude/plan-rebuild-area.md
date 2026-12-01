# Plan: rebuild a whole area (act animations, repair items, act times, area project, NPC leads)

Fable, 2026-12-01, on 2.9.89. Proposal only. No code changed. Numbers marked (est) are not simulated.
Not checked: live setting values (no database in the checkout). Doer 0 must read them first (section G).

## A. What exists

| Thing | Where | Facts |
|---|---|---|
| Stop acts ("Do here") | `includes/stops.php` `stop_do()`, data `stop_acts.txt` 113 lines, `_regional` 514, `_waves` 269, `_living` 8 | 860 acts, 13 kinds: check 262, craft 107, tend 88, contest 84, pick 73, collect 67, lore 67, rest 46, power 45, buy 16, snack / swap / seedswap / gossip / thread 1 each. Each act once a game day per stop |
| Act result path | `here_view.php` `here_do_reply()` returns JSON (`html`, `toasts`, `sart`, `hdr`); `assets/hubscene.js:211` puts `.doresult` in the popover | Full-page path: `flash()` then redirect (`town.php:61`) |
| Town square acts | `includes/town.php` `town_act()`, `towns.txt` 30 `A` rows | Energy 0-8, Petals or item cost. No game time charged |
| Game clock | `includes/game_clock.php` | Day 06:00-22:00 = 960 min. `GCLOCK_TIME_DEFAULTS`, setting `time_<key>` overrides. `spend_energy($uid, $n, $timeKey)` charges both |
| Stop act time | `stops.php:921` `spend_energy(..., 'stop')` | Every act costs `time_stop` = 15 min, whatever its kind or energy |
| Bars | `stop_marks.php` (setting `stop_marks_open`, code default 0) | Repairs / Larder / Cheer, 0-100, per gnome per stop. Points by energy: 6 / 9 / 12 / 15. 2nd act on the same bar that day 50%, 3rd 1 pt. +2 first of a kind, +5 first full round, answer acts x1.5. 100 latches for good and gives the stop perk. No items asked |
| Act to bar map | `data/stop_act_bars.txt` | First-bar rows: cheer 685, larder 535, repairs 291 |
| Stop picture | `stop_art.php` (`stop_art_states_open`, default 1) | ruin, work (Repairs >= 34), fixed (latched). Wren letters arrive / mending / thriving. Whole map when all mended |
| Town state | `town_states.php` (`town_states_open`, default 0) | R = floor(100 x (2F + W) / 2N). Run low < 15, Mending >= 15, Thriving >= 50 or Seal held. Never goes back |
| Item repairs (other systems) | `rebuild.php` + `build_plans.txt` (haven / wonder / delve ruins, 4 stages); journey `stage` steps; stop tiers (`stop_tiers.txt`) | Already ask for Dressed Stone, Timber Plank, Rope, meals, fine finds, Petals |
| Area projects | `data/journey_chapters.txt` (`journey_v2_open`) | 28 chapters, each with a project name and often a giver NPC. Maplewold has 7 (M1-M7) |
| Seals | `seals.php` (`seals_open`, default 0) | `REGION_TIERS` 1-5. Standing 0-100, Seal at 78. Row "Wren's Repair" 15 pts = journey stages done |
| Regions | `regions.txt`, `zones.txt` | 14. Villages: NA 12; CA, NWE, CB, SE, EE, ESA, EA 10; SA, MENA, CSA, WCA, SEA, OC 11 |
| Items | `gatherables.txt` 73 finds: common (Worn tool), uncommon (Sturdy), rare (Fine). `region_locals.txt` two local materials per region. `crafts.txt` Building: stone, plank, rope |
| Stop villagers | `stop_folk.php` | 2-3 per stop, names made from the village name (same on every world). Chat, gifts, errands, friendship |
| Animations | `assets/style.css`, `dock.css` | Keyframes to reuse: `gvPop`, `gvShake`, `gvWig`, `gvPetal`, `gvFlip`, `cs-spark`, `dkglow`, `dkrise`. Energy ghost in `dock.js` `enGhost()` is the model (WAAPI, reduced-motion branch) |

Tiers: 1 NA. 2 CA, NWE. 3 CB, SA, SE, EE. 4 MENA, CSA, WCA, ESA. 5 EA, SEA, OC.

## B. Animation set

Engine: one new file `assets/actfx.js` + a CSS block. `gvActFx(spec, anchorEl)`.
- Trigger: server adds `fx` to the reply: `{k: kind, r: win|near|miss, i: act icon, bars: {repairs: 11}, latch: 'repairs'|'', gate: 0|1, area: 0.4}`.
  JSON path: new key in `here_do_reply()`. Full-page path: `<script type="application/json" id="gvfx">` printed once by the layout from the session.
- Draw: 3-8 emoji `<span>` in one overlay, 160 x 96 CSS px, centred on the popover picture (else the tapped Do here tile). `pointer-events: none`.
- Never blocks: the result text is on screen at once. Any `pointerdown` removes the overlay (skip).
- Length: 0.5-1.2 s. Bar events queue after the act effect, 0.25 s overlap, total cap 2.0 s.
- Reduced motion: one still emoji, opacity fade 0.4 s, no movement (as `enGhost`).
- 915 x 412: overlay clamps inside the scene box above the dock. Emoji 20 px (16 px under 420 px height).
- Setting `act_fx_on` (default 1). Off = no `fx` key, no script.

New keyframes: `fxRise` (up 18 px, fade), `fxArc` (parabola), `fxBurst` (out from centre), `fxStamp` (scale 1.6 to 1, 4 deg tilt), `fxSwing` (rotate +-25 deg), `fxDrop` (fall 20 px, bounce), `fxSweep` (left to right).

### B1. By act kind (every stop act gets its kind's effect; the act's own icon is the main emoji)

| Kind | Result | Effect | s | Recipe |
|---|---|---|---|---|
| check | win | icon swings twice, 3 sparks | 0.9 | icon `fxSwing` x2, then ✨ x3 `fxBurst` |
| check | miss | icon shakes, one puff | 0.6 | icon `gvShake`, 💨 `fxRise` |
| craft | done | inputs fly in, output pops | 1.0 | 2 dots `fxArc` to centre, icon `gvPop`, ✨ x2 |
| tend | win | icon dips, 3 leaves rise | 0.9 | icon `fxDrop`, 🌱 x3 `fxRise` staggered 0.1 s |
| contest | win | ribbon stamps, confetti | 1.1 | 🎀 `fxStamp`, 🎊 x5 `fxBurst` |
| contest | miss | ribbon tilts and fades | 0.6 | 🎗️ `gvWig`, fade |
| pick | win | chosen thing flips, prize pops | 0.8 | spec `ico` `gvFlip`, 🌟 `gvPop` |
| pick | miss | flips to empty | 0.5 | `gvFlip`, 💨 |
| power | win | ring arcs onto the peg | 0.9 | ⭕ `fxArc`, 🎯 `gvPop` |
| power | near / miss | ring arcs, wobbles off | 0.7 | ⭕ `fxArc`, `gvWig`, fade |
| collect | spotted | magnifier sweeps, tick | 0.8 | 🔍 `fxSweep`, ✔ `gvPop` |
| lore | told | book opens, 3 words drift | 1.1 | 📖 `gvPop`, "…" x3 `fxRise` slow |
| rest | done | 3 Z rise, energy ghost follows | 1.0 | 💤 x3 `fxRise` staggered, then existing `enGhost` |
| buy / snack | bought | coin out, item in | 0.6 | 🪙 `fxRise` left, item icon `fxDrop` right |
| swap / seedswap | done | two icons cross | 0.7 | both `fxArc`, mirrored |
| gossip | heard | speech bubble pops twice | 0.7 | 💬 `gvPop` x2 offset |
| thread | beat | page turns | 0.8 | 📜 `gvFlip`, ✨ |

### B2. Own effect for named acts (override the kind)

| Act | Effect | s | Recipe |
|---|---|---|---|
| `mend_board` | 3 hammer taps, board straightens | 1.0 | 🔨 `fxSwing` x3, 🪧 rotate -6 deg to 0 |
| `tidy_yard` | 3 planks drop in a row | 0.9 | 🪵 x3 `fxDrop` staggered |
| `fill_shelf` | 3 baskets slide onto a shelf line | 0.9 | 🧺 x3 `fxSweep` staggered |
| `hang_lanterns` | 4 lanterns light left to right | 1.1 | 🏮 x4 opacity 0.3 to 1, `dkglow` on last |
| `chores`, `porter` | sack hops across | 0.8 | 🎒 `fxArc` x2 |
| `grind`, `wind_sails` | wheel turns once | 0.9 | ⚙️ rotate 360 deg |
| fishing acts (`cast_a_line`, `night_fishing`, `ice_hole`) | line drops, fish jumps | 1.1 | 🎣 `fxDrop`, 🐟 `fxArc` |
| fire acts (`firewood`, `signal_fire`) | fire grows | 0.9 | 🔥 scale 0.4 to 1.2 to 1, ✨ x2 |
| `dawn_bell` | bell swings, 2 rings | 1.0 | 🔔 `fxSwing` x2, two ring outlines scale out |
| `room_rest`, `quiet_hour` | candle dims, Z | 1.0 | 🕯️ opacity 1 to 0.5, 💤 `fxRise` |

### B3. Town square acts (`town_act`)

| Kind | Effect | s | Recipe |
|---|---|---|---|
| effect, success | spot icon pops, reward rises | 0.8 | spot icon `gvPop`, 🪙 or item `fxRise` |
| effect, fail | spot icon shakes | 0.5 | `gvShake` |
| read (library) | page turns | 0.8 | 📖 `gvFlip` |
| quiz right / wrong | tick stamps / cross wiggles | 0.7 | ✔ `fxStamp` / ✖ `gvNo` |

### B4. Bar, repair and area events (queued after the act effect)

| Event | Effect | s | Recipe |
|---|---|---|---|
| Bar gains | "+11" ghost rises from that bar | 0.7 | `enGhost` reuse, bar fill transitions |
| Bar reaches a material gate | bar pulses, crate drops beside it | 0.9 | bar `lowpulse`, 📦 `fxDrop` |
| Hand-in at a gate | items fly into crate, lid stamps | 1.1 | 3 item icons `fxArc`, 📦 `fxStamp` |
| Stop picture ruin to work | scaffolding rises over picture | 1.2 | 🪜 x3 `fxRise` from bottom edge, dust 💨 |
| Bar latches (100) | stamp word lands (Mended / Stocked / Merry), star burst | 1.2 | text `fxStamp`, 🌟 x6 `fxBurst` |
| Area bar moves | "+0.4% Maplewold" ghost on the area chip | 0.7 | `enGhost` reuse |
| Area milestone | banner slides in under the header, 5 petals | 1.2 | banner `dkrise`, 🌸 x5 `gvPetal` |

Art not needed to ship. Art wanted later goes to `claude/act-fx-art-backlog.md` (same form as `perk-art-backlog.md`): 12 stage sprites 32 x 32 (hammer, crate, scaffold, lantern string, stamp x3, ribbon, ring, wheel, bell, cart).

## C. Repair item costs

Rule: acts still fill the Repairs bar. At set points the bar holds until a small crate of materials is handed to the stop's repair lead (section F).
- Held bar: stops at gate - 1. Points earned while held are banked (max 20) and paid in after the hand-in. No act is wasted.
- Hand-in: free of energy, 20 game min, +2 friendship with the lead, XP 10 x tier. Does not count as an act of the day.
- Gates by tier: tier 1 one gate (100). Tier 2 two gates (34, 100). Tiers 3-5 three gates (34, 67, 100).
- `{a}`, `{b}` = the region's two local materials (`region_locals.txt`). "built" = Dressed Stone, Timber Plank or Rope by stop type:
  stone: shrine, spring, tower, mill. plank: inn, market, orchard, workshop, herb, camp. rope: jetty, ferry.
- "fine" = any uncommon or rare find (as `rebuild_supply` 'fine'). "rare" = a rare find. "meal" = home-cooked meal or feast.

| Tier | Regions | Gate 34 "Clear and prop" | Gate 67 "Frame" | Gate 100 "Finish" | Goods value per stop (est, Petals) |
|---|---|---|---|---|---|
| 1 | Maplewold | none | none | 3 `{a}` (birch-log, common) | 24 |
| 2 | Maizehollow, Mistmoor | 3 `{a}` | none | 2 `{b}` + 1 built | 55 |
| 3 | Sunsprinkle, Rainroot, Olivewhistle, Birchbramble | 4 `{a}` | 2 built + 2 `{b}` | 2 built + 1 fine | 120 |
| 4 | Dunewhisper, Spicepeak, Greatcanopy, Thornacre | 5 `{a}` + 1 rope | 4 built + 3 `{b}` | 3 built + 2 fine + 1 meal | 235 |
| 5 | Blossomreach, Monsoon Tangle | 6 `{a}` + 2 rope | 6 built + 4 `{b}` + 1 fine | 4 built + 1 rare + 2 fine + 2 meals | 420 |
| 5+ | Coralscatter (final, hardest) | 8 `{a}` + 3 rope | 8 built + 5 `{b}` + 2 fine | 5 built + 2 rare + 3 fine + 3 meals | 630 |

Scaling: value per stop about x2.2 per tier. Coralscatter = tier 5 quantities x 1.25 to 1.5 (about x1.5 in value). Data file `data/repair_needs.txt`: `tier | gate | needs` in the `build_parse_needs()` form, plus one override row for OC. Admin can edit.

Maplewold easy ramp:
- First Repairs latch of a gnome: free. "Wren left a crate." Teaches the gate with no cost.
- Maplewold stops 2-4: 2 `{a}`. Stops 5-12: 3 `{a}`.
- `{b}` is never asked in tier 1 (Maplewold `{b}` is pine-resin, uncommon, needs a Sturdy tool).
- The home village keeps its floor (always at least "work").

Whole area cost (est): Maplewold 12 stops about 240 Petals of goods. Thriving needs about half the stops. Coralscatter 11 stops about 6,900.

Other places:
- Market town (a stop when marks are on): same gates, quantities x2.
- Havens: no change. They keep their own 4-stage plan (`build_plans.txt`).
- Journey stages and stop tiers: no change. They use the same stone, plank and rope, so the three sinks compete. Shown on the hand-in card: "You have 4. This crate takes 2. Bench and lantern post still needs 4."

Gifting and old bars:
- Gifts to villagers (`stop_gift`) unchanged. A gift to the repair lead of a material the next gate needs counts toward the gate too (one item, both effects).
- Grandfather: a bar already past a gate has that gate paid. Latched bars stay latched. Nothing is taken back.
- Larder and Cheer: no items in this plan (decision 3).

Setting `repair_items_on` (default 1). Off = bars as today.

## D. Time table

Today every stop act costs 15 min and town square acts cost none. Proposed: minutes by kind and energy. New settings `time_stop_<kind>` (and `_e1`, `_e2`), blank = fall back to `time_stop`. Switch `act_time_by_kind` (default 1).

| Act | Now (min) | Proposed | Why |
|---|---|---|---|
| buy, snack, swap, seedswap | 15 | 0 | A purchase. Clock rule: under 10 min is free |
| gossip | 15 | 10 | A chat |
| pick (shell game, cards) | 15 | 10 | One quick go |
| power (ring toss) | 15 | 10 | One throw |
| collect (spot a local thing) | 15 | 10 | A look around |
| contest | 15 | 20 | A round with others |
| thread beat | 15 | 20 | A short scene |
| check, 0 energy (haggle, riddle) | 15 | 15 | Keep |
| check, 1 energy | 15 | 30 | Real work. Text often says "an hour" |
| check, 2 energy (chores, porter, the four answer acts) | 15 | 60 | "A good morning's work". Mending should feel like time given |
| check, 3 energy | 15 | 90 | Heaviest job |
| craft, 0 energy | 15 | 15 | Keep |
| craft, 1 / 2 energy | 15 | 30 / 45 | Two or three craft units (craft = 15 a unit) |
| tend, 0 / 1 / 2 energy | 15 | 15 / 30 / 60 | Same ladder as check |
| lore (a tale) | 15 | 30 | Sit and listen |
| rest (bench, bath, quiet hour) | 15 | 30 | Rest gives energy; 15 min is too cheap next to a 120 min nap |
| Town square act, 0 energy | 0 | 10 | Stops being free time |
| Town square act, 2-4 energy | 0 | 20 | |
| Town square act, 5-8 energy | 0 | 40 | "Help boil the sap" is work |
| Library read, quiz | 0 | 10 | |
| Repair hand-in (new, section C) | - | 20 | Carry the crate, talk to the lead |
| Journey `stage` hand-in | 0 | 30 | You help build the part |
| Stop tier hand-in (`stop_contribute`) | 0 | 0 | Keep. Many small gifts |
| Inn chores for a bed | 240 | 180 | 4 h of 16 is a quarter of the day for a free bed |
| Ruin repair, day of clearing (`repair`) | 480 | 480 | Keep. Carries past 22:00 |
| Vigil | 60 per hour | same | Keep |
| Lair | 120 | 120 | Keep |
| Delve / wonder step (`landmark`) | 20 | 20 | Keep |
| Wander 20, gather 10, craft 15 a unit, sight 10, travel 10 a section, nap 120 | same | same | Keep |

Effect (catalogue average, est): mean stop act 15 to 22.6 min. A 960 min day holds about 42 acts instead of 64. Energy still runs out first for most gnomes. A full mend round at one stop (3 answer acts) goes from 45 min to 3 h, so a day is 2-3 stops worked well, not 8.
Cost labels already read the settings (`gclock_cost_tag`); it must take the act so the tile shows the right minutes.

## E. Area rebuild project

Name on screen: "The Rebuild of <area>". One per area per gnome. Setting `area_rebuild_on` (default 1; needs `stop_marks_open`).

### E1. Area progress bar

Today R jumps only at 34 and 100 per village. Proposed Rebuild % moves with every Repairs point.

`B = floor(100 x sum(w) / N)`, N = villages of the area, per village:
- latched: w = 1
- bar 34-99: w = 0.5 + 0.4 x (bar - 34) / 65
- bar 0-33: w = 0.5 x bar / 34
- home village: at least 0.5 (as today)

B >= R always, and B = R when every bar sits at 0, 34 or 100. Town states read B in place of R (same 15 and 50 lines; states come a little sooner, never later, never go back).
One Repairs act of 11 points in Maplewold moves B about 0.4-0.7.

Shown: Here stop card (`stop_art_card_html`), dock plate chip, town banner, region map header, Wren's area page, Warden gate text. After each Repairs act: "+0.4% Maplewold" ghost.

### E2. Stages and milestone moments

| B | Stage | Moment | Reward (T = tier) | Seen in the world |
|---|---|---|---|---|
| 0 | Run low | Wren's arrival letter (exists) | - | Stops drawn ruined, town drawn low |
| 15 | Mending | "A cart got through" letter (exists). Area lead speaks first | 50 x T Petals | Town picture state 2 (exists). 🛒 mark on the town node of the map |
| 34 | Scaffolds up | New. Lead: next part named | 3 of the next gate's `{a}` | Scaffold strip on the town banner |
| 50 | Thriving | Letter (exists). Back room stock (exists) | 100 x T Petals, XP 40 x T | Town picture state 3 (exists) |
| 75 | Market day back | New. All leads at the town square for one game day | Crate: 3 `{a}` of the next area on the road | Bunting strip on town banner and stop cards |
| 100 | Rebuilt | Wren's last page, the whole map (exists) | Title "Rebuilder of <area>", plaque line, yard keepsake (art backlog) | Every stop fixed; plaque on the town page names the gnome and the day |

Strips are CSS and emoji until art exists (art backlog: banner scaffold, bunting, cart mark, 14 keepsakes).

### E3. The project and its parts

Under the bar: a list of named parts, each with its lead, a tick, and "talk to <lead>". Parts are things that already exist:
- the area's journey chapter projects (Maplewold: Sugar Shack, Mill Sluice, Lost Lantern, Sluice Gate, Camp Lamps, The Cairns);
- the town square (the town's own Repairs bar);
- each ruined haven of the area (its 4-stage plan).
Parts do not change B. They are the story of the rebuild; B is the count of mended villages.

### E4. Seals, Warden, the Hollow story

- Seal stays at Standing 78. No new hard gate. "Wren's Repair" (15 Standing points) already pays for the parts.
- Warden Hobb at a closed gate adds one line: "Maplewold is 46% rebuilt. Standing 61%. I need 78."
- A held Seal still means Thriving. B keeps counting to 100 after the Seal, so going back is never pointless.
- Seal letter gains one sentence from B: under 50 "half the roofs still sag"; 50-99 "most lamps are lit"; 100 "every roof is whole".
- The 75% crate gives the next area's material, so the player leaves with a start on the next rebuild.
- Story fit: the Long Quiet was "nobody's job". Each part has a named somebody again. No villain added.

## F. NPC leads

Setting `repair_leads_on` (default 1). Two levels.

### F1. Stop leads (every stop, by rule)

| Bar | Lead | Rule |
|---|---|---|
| Repairs | "the mender" | first villager of the stop (`stop_folk_of($loc)[0]`) |
| Larder | "the keeper of the shelf" | second villager |
| Cheer | "the host" | third villager, else the second |

The gate hand-in is done by talking to the mender (folk overlay, new "Hand over the crate" button). Their chat line follows the bar. `{folk}`, `{place}`, `{item}` as in `stop_chat.txt`. New file `data/repair_lines.txt`: `state | personality or any | line`.

| State | Line (any personality) |
|---|---|
| bar 0-33 | "Roof's been like that since my gran. Nobody's job, see." |
| held at a gate | "We can go on once there's {item}. I'd fetch it, but I'd have to stop holding this up." |
| gate paid | "That'll do it. Stand back. No, further." |
| 34-99 | "Scaffold's up. First time {place} has had a ladder in years." |
| latched | "Mended. I keep looking up at it. Habit." |
| Grumpy, held | "{item}. Not much to ask. I asked anyway." |
| Proud, latched | "Best roof on the road. Tell them at the next stop." |

### F2. Area leads (named, existing)

Givers are the chapter `giver npc` slugs in `journey_chapters.txt`. Cast are the ten of master doc section 5. Trade and lines below are new text.

Maplewold, "The Rebuild of the Maplewold":

| Part | Zone | Lead | Says at start | Says when done |
|---|---|---|---|---|
| Sugar Shack roof | 1 Prairie | Clover Puddlejump (M1 giver) | "The roof went in the winter. The sap doesn't know that. It's running anyway." | "First jar's yours. Second is Wren's. Don't mix them up." |
| Mill Sluice | 2 Maplewood | Bodkin and Thrum, tinkers | "Four planks." "Five." "It leaks, is the point." | "It holds." "It mostly holds." |
| Lost Lantern | 3 Shallows | Fenna Reedwhistle, ferrywoman | "I name every boat. I'd like to see them." | "There's the Patient Heron. Hello, you." |
| Sluice Gate | 5 Fens | Marsh-reeve Tully Sedgewick, Heron Stilt Village | "Beavers owe six logs. We owe the beavers nine. Write that down." | "Ledger's square. First time since the Quiet." |
| Camp Lamps | 4 North | Ottilie Kettlewick, cook (M5 giver) | "Three chairs short. I counted twice." | "Sit. That one's yours now." |
| The Cairns | 6 Ridge | Old Garrow Stonecount, with Warden Hobb Stiles | "One stone a year. My knees want company." | Hobb: "Walkers counted this year: one. That is up from 0%." |
| Town square | town | Fusby Crumb, Road Office clerk | "No carts, no stamps. I have ink going dry." | "Stamped. And again. Lovely." |
| The Lighting (Seal) | all | Warden Hobb Stiles | "Rebuilt 46%. Standing 61%. Come back at 78." | fires the Cairnback beacon (exists) |

Other areas: one named lead for the flagship part; the town square part goes to the town's stop mender; cast help as listed.

| Tier | Area | Project part (exists) | Lead (giver slug) | Cast helper | Start line |
|---|---|---|---|---|---|
| 2 | Maizehollow | Granary, Trader's Stall, Cistern, Beacon Brazier | Hazel Dewberry (c1) | Pell Quickthistle (c2) | "Granary door's off. The maize does not mind. The mice are thrilled." |
| 2 | Mistmoor | Footbridge, Ley Stones, Honest Stall, Twin Beacon | Willow Rootstock (n1) | Fenna Reedwhistle (n3) | "It's a bridge on one side. We need the other side." |
| 3 | Sunsprinkle Isles | Lighthouse | Nettle Thornwhistle | Fenna | "A lamp nobody keeps is still a lamp. Bring oil." |
| 3 | Olivewhistle Shore | Hill Windmill | Dew Dewberry | Bodkin and Thrum | "The sails are fine. It is the hill that moved." |
| 3 | Rainroot Reaches | Canoe Jetty | Rowan Burrowman | Fenna | "Jetty goes halfway. So do the canoes." |
| 3 | Birchbramble Steppe | Drying Barn | Ginger Thornwhistle | Ottilie | "Hay's wet. Barn's wetter. Start with the roof." |
| 4 | Dunewhisper | Oasis Waterwheel | Holly Barkley | Professor Morelby | "It turns if you push. I've been pushing since spring." |
| 4 | Spicepeak | Tea Terraces | Sage Dewberry | Ottilie | "Twelve walls down. Tea grows on the thirteenth." |
| 4 | Greatcanopy | Storyteller's Platform | Lark Fernsway | Linnet Hayloft | "No platform, no stories. I've been telling them to a stump." |
| 4 | Thornacre Savanna | Waterhole Pump | Poppy Puddlejump | Hobb | "Handle's there. Pump's there. They've not met in years." |
| 5 | Blossomreach | Red Bridge | Fennick Barkley | Sorrel Inkpot | "It was red. It was also a bridge." |
| 5 | Monsoon Tangle | Stilt Boathouse | Moss Petalwing | Fenna | "Four stilts left of twelve. The boats are being brave." |
| 5 | Coralscatter | Reef Garden | Quill Rootstock | Sorrel, the Stranger | "Furthest garden there is. Somebody lit a lamp here last year. Not us." |

Dialogue beats for every lead (5, shown once each, kept in `stop_prog` on the town as `lead:<part>:<beat>`):
1. Arrive (B < 15): what broke, in one line. No ask.
2. Ask: the part's next stage or gate, with the item names and how many the gnome holds.
3. Half (part half done, or B >= 34): a small thanks and what they will do "while you fetch".
4. Done: the done line above, +3 friendship.
5. After the Seal: one line about Wren arriving, and a nod to the next area's lead by name.

## G. Build plan

Doer 0 first (10 min, no code): read live values of `stop_marks_open`, `town_states_open`, `stop_art_states_open`, `seals_open`, `journey_v2_open`, `world_v2_open`. Report. If `stop_marks_open` is 0 on live, tasks 2, 4 and 5 ship dark until the owner turns it on (decision 1).

| # | Task | Files | Tests | Needs | Conflicts |
|---|---|---|---|---|---|
| 1 | Act animations | new `assets/actfx.js`, CSS block in `assets/style.css`; `stops.php` (record fx at end of `stop_do`, new getter `stop_fx_last()`); `here_view.php` `here_do_reply` (+`fx`); `town.php` + layout (session fx script); `assets/hubscene.js` (call after `box.innerHTML`); `functions.php` (`act_fx_on`); new `claude/act-fx-art-backlog.md` | `tests/actfx.php` (fx payload per kind, off switch), `tests/actfx.js` screenshot at 915 x 412 and reduced motion | none | `stops.php` end of `stop_do` (task 3 edits line 921 only); `hubscene.js` |
| 2 | Repair item gates | new `includes/repair_needs.php`, `data/repair_needs.txt`; `stop_marks.php` `mark_bar_add` (hold, bank), `mark_bars_html` (gate tick, crate row); `stop_folk.php` (hand-in action, gift counts); `functions.php` (`repair_items_on`); boot step to grandfather | `tests/repair_needs.php`: tiers 1-5 and OC totals, hold at 33 / 66 / 99, bank cap 20, first latch free, grandfather, off switch | none | `stop_marks.php` with task 4 (4 touches `town_states.php` only; keep it so) |
| 3 | Act times by kind | `game_clock.php` (`gclock_stop_minutes($a)`, settings rows, `gclock_cost_tag` takes minutes); `stops.php:886` and `:921`; `town.php` `town_act`; `journey_v2.php` stage hand-in; `local.php` button labels | `tests/act_times.php`: table D row by row, fallback to `time_stop`, closing-time check uses the act's minutes | none | `stops.php` (two lines; merge after task 1) |
| 4 | Area Rebuild % and milestones | `town_states.php` (`town_region_parts` adds `b`; states read it when on); new `includes/area_rebuild.php` (bar html, milestones, rewards, parts list); `stop_art.php` card and Wren letters (34, 75); `dock.php` plate chip; `seals.php` Warden line; `functions.php` (`area_rebuild_on`) | `tests/area_rebuild.php`: B >= R on random bars, B = R at 0 / 34 / 100, milestones once each, state never drops | best after 2 | `stop_art.php`, `dock.php` |
| 5 | NPC leads | new `data/repair_lines.txt`, `data/area_leads.txt`; `stop_folk.php` chat hook; `area_rebuild.php` parts list (lead, beat); `journey_view.php` link to the lead; `functions.php` (`repair_leads_on`) | `tests/repair_leads.php`: every area has a lead that exists in `npcs`, beats once, lines have no missing `{item}` | 2 and 4 | `stop_folk.php` with task 2 (do 2 first) |
| 6 | Review and balance sim | `claude/` sim script only: game days to Mending / Thriving / Rebuilt per tier with C and D on; Petals of goods per area | sim output in `claude/` | 2, 3, 4 | none |

Order: 0, then 1 and 3 in parallel, then 2, then 4, then 5, then 6. Each task one version bump and one changelog line.

## H. Open decisions for the owner

| # | Decision | Recommendation |
|---|---|---|
| 1 | The whole plan sits on lasting marks (`stop_marks_open`) and town states (`town_states_open`), both code default 0. Turn them on with this work? | Yes, both on when task 4 ships. Without them there is no bar to rebuild with |
| 2 | Repair items: a gate (bar holds until the crate is given) or a boost (items only add points)? | Gate, with banked points and the free first latch. A boost gets skipped and the rebuild feels the same as today |
| 3 | Items for Larder and Cheer too? | Not now. Later: Larder asks local crops at 100 only. Cheer never asks |
| 4 | Which area is "final and hardest"? Costs make Coralscatter the top (about x1.5 tier 5 in value). The story ends by the Blossomreach road | Coralscatter hardest. Blossomreach stays plain tier 5 |
| 5 | Act times: 2-energy mending acts go 15 to 60 min. Fewer acts fit in a day (about 42 from 64, est) | Accept. Run the task 6 sim before live; fallback is 45 min |
| 6 | Town states read the new Rebuild % (smooth) in place of R (steps). States arrive a little sooner | Yes. One number on screen, and every Repairs act moves it |
| 7 | Hard rule "rebuild before you move on"? | No new gate. Seal 78 stays the only door. Use the Warden line, the 75% crate and the leads to pull, not block |
| 8 | Stone, plank and rope are now wanted by four sinks (ruins, journey stages, stop tiers, repair gates) | Keep shared. Show all open needs on the hand-in card. If the sim shows a squeeze, raise Building craft yields, not lower the gates |
