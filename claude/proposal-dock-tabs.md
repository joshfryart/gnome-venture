# Proposal: the dock popover tabs, second pass

Status: design only. No game code changed. Mockups (static, mocked data) in
`/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/`:
`tab-now.png`, `tab-pots.png`, `tab-more.png`, `tab-creature.png` (915x412), `tab-now-portrait.png` (412x800), each with its `.html`; generator `tabs/gen.js`.

Code today: `popHTML()` in `game/assets/dock.js` (line 573), data from `dock_status()`, `dock_rail()`, `dock_more()`, `dock_foe()` in `game/includes/dock.php`, styles `.dk-pop` in `game/assets/dock.css` (lines 113 to 123, 164 to 170).

## 1. What changes for every tab

- **The popover leaves the scaled dock.** Today it is drawn inside the dock stage, so at the 75% phone scale its 11 px text renders at 8 px and its 30 px tabs at 22 px. Build it like the bell's `.dk-msgpop`: `position: fixed`, real CSS px, `bottom: calc(var(--dock-h) + 6px)`, `max-height: calc(100dvh - var(--dock-h) - 12px)`, tab row fixed, body `overflow-y: auto; overscroll-behavior: contain`.
- Width `min(640px, 100vw - 16px)`. At 915x412 that leaves 320 px of height: tabs 46, body 267.
- Three columns from 600 px wide; one column below that (portrait, narrow windows).
- Tab row: Creature (fight only, first), Now, Pots, boosts, tasks, More, and a close X at the right. Tabs are 40 px high with a 6 px gap (44 px hit area); X is 40x40.
- The Pots tab carries a gold count: ready pots + ready jars + tasks ready to hand in. No count when 0.
- Rows are of two kinds: a **card** (read only) and a **row** (tappable, 44 px, chevron). A row that wants a tap now has a gold left edge. Nothing else is highlighted.
- A row with nothing to show is not drawn. No "none", no "0", no hint to go and do something.

## 2. Now tab

Three columns. Each is a fixed order; rows drop out when they have nothing.

**You**
1. Energy: n / max, bar, one line under it:
   - clock on, below the trickle cap: "Sleep refills it · +1 in 2:10"
   - clock on, at or over the cap: "Sleep refills it"
   - clock on and tired (22:00 on): "Tired. Time for bed" and the card becomes a row to the Hovel
   - clock off: "+1 every 3 min · full in 5 h 40 m"; full: no line
2. Health: n / max, bar. Hidden when `hp_on()` is off. Line only when below max ("A meal or a rest heals").
3. Level: bar, percent, "180,400 XP to Level 41".
4. Stat points: row, only when > 0, gold edge, to `gnome.php?tab=stats`.

**Today**
1. Clock and Day pill, under it the part of day and "tired at 22:00". Hidden with the clock off.
2. Season row: "Spring 9 of 28", under it today's weather and tomorrow's icon. Taps to the seasons page (today's link).
3. Petals: the number.

**Here and next** (at most 5 rows, in this order; a 6th scrolls)
1. Place: name, under it the state pill and bars. Town: Run low / Mending / Thriving. Village or haven: Ruined / Being worked on / Fixed, plus "Repairs 46" until latched. Plus "Sights 15/82" when the area has Sights. Taps to Here (Trail while walking). No pill at the hub or where states are off.
2. Trip: destination, "3 stops left"; while walking also "step 4 of 9". Only with a destination set.
3. Ready to collect: one row, "1 pot · 2 jars · 6 crops", only the non-zero parts. Taps to the first non-zero one (pots, then jars, then garden). Gold edge.
4. Next task: the task closest to done; a finished one says "hand in" and gets the gold edge. Taps to Tasks.
5. Wren: the one next Journey step, one line, clipped. Taps to its link. First Week card instead while that runs.

**Cut from the first mockup**: petals gained today (no ledger exists), satchel x/60 (the satchel has no capacity), the Satchel / Tasks / Almanac chips (the menus already hold them), boosts on Now (they have their own tab; the tab count does not cover them, see question 3), mail (the bell at the far right already shows it; `D.unread` stays for the bell).

## 3. Pots, boosts, tasks tab

Three columns. A column with nothing is left out and the others widen. All three empty: one muted line, "Nothing cooking, no boosts, no tasks.", with Kitchen and Tasks links.

- **Pots and jars**: ready first (gold edge, "Ready · collect", taps to the kitchen or pantry), then cooking (name, bar, time left), then pal-tended ("Pip is tending"). Jars are new here. Header link: Kitchen.
- **Boosts**: icon, name, what it does (the third field of `active_effects()`, dropped today), time left. Under 10 minutes the time turns amber. Tea shows "until you sleep" and no time. Read only.
- **Tasks**: ready to hand in first (gold edge, reward shown), then by share done. Title, bar, n/m, an icon for daily / weekly / monthly. Each taps to Tasks. Header link: All tasks.
- Short screen: 4 rows per column fit at 412 px; more scrolls the whole body.

## 4. More tab

- **The game**: Send feedback, Rules, Privacy, published pages (as today).
- **Staff**: Moderation, Admin panel. Column absent for players.
- **This device**: theme toggle (today's form), Classic layout (the existing `?dock=off` switch, question 4), then a gap, then Log out with a red border. Log out sits alone at the bottom so a slip does not hit it.
- All buttons 44 px. One column in portrait.

## 5. Creature tab (in a fight)

Picture left (`creature_image()`), middle: name, creature health bar with "Level 41 · Large", your health bar and energy. Right: the description and a row to its Almanac page (question 5). Opens on this tab from the Creature piece, as today. No attack or defence numbers.

## 6. Data: what exists, what is new

| Piece | Source | Status |
|---|---|---|
| Energy, max | `current_energy()` layout.php | in `plate` |
| Next tick | `energy_next_secs()`, `energy_trickle()` | exists; send seconds and cap, not the sentence |
| Full in | seconds to next + (max - e - 1) x period, clock off only | new arithmetic, no query |
| Tired | `gclock_state()['tired']`, `GAME_TIRED_MINUTE` | exists |
| Health | `hp_on()`, `hp_display()` health.php | in `plate.hp` |
| XP to next | `xp_for_level()` gnome.php | exists; send `hi - xp` |
| Stat points | `users.stat_points` | in `links` |
| Clock, day | `gclock_state()`, show `gclock_day_no()` | in `plate` |
| Part of day, season, days in season, weather | `hollow_now()` hollow_clock.php | already called; more of its fields |
| Tomorrow's weather | `hollow_forecast($region, 2)` | exists, no query |
| Place | `player_node()` adventure.php | 1 query |
| Town state | `town_state_at()` town_states.php | 1 to 3 queries, cached per request |
| Stop state, Repairs | `stop_art_state_here()` stop_art.php, `mark_bar_get($uid, $lid, 'repairs')` stop_marks.php | 2 to 4 queries |
| Sights seen / total | `sights_v2_area_count()` trail_sights_v2.php | 1 query plus a backfill check |
| Trip, stops left | `dest_status()`, `dest_name()` destination.php | in `links` |
| Walk step | `active_expedition()`: `step`, `steps_total` | row already loaded by `dock_menus()` |
| Pots ready, jars ready | `cook_ready_count()`, `pantry_ready_count()` | in `links` |
| Garden ready | `dock_garden_ready()` | computed for the menu badge; add to the payload |
| Pots list | `cook_pots_list()` crafting.php | in `rail`; add seconds left and total for the bar |
| Jars list | `pantry_jars_list()` pantry.php | exists; new in `rail` |
| Boost effect text, seconds | `active_effects()` fields 2 and 3 | exists; send them |
| Tasks: period, reward | `user_jobs.period`, `reward_coins` | add two columns to the existing query |
| Wren's next step | `journey_current()`, `journey_status()`, `journey_next_hint()` journey.php | exists, not cheap (a chapter's tasks are evaluated) |
| First Week card | `first_week_today_card()` first_week.php | exists, about 5 queries |
| Creature picture, slug | `creature_image()` items.php; `dock_foe()` has the row | add `img` |
| Your health in a fight | `expeditions.hp`, `max_hp` | row already loaded in `dock_foe()` |
| Petals gained today | none | not built; cut |
| Satchel capacity | none | does not exist; cut |
| Unread mail | `msg_unread()` | in `unread`; stays on the bell |

Cost plan: the cheap pieces ride in the dock JSON on every page (about 6 to 10 extra small queries, most cached per request). Wren's step and the First Week card load only when the popover opens: `dockstate.php?pop=1` returns them, the row appears when it arrives. `dockstate.php` also returns the new `now` and `rail` blocks so the popover is fresh after a background action.

New payload shape: `D.now = {you: {...}, today: {...}, here: [...rows]}`, each `here` row `{k, icon, title, sub, href, hot, pill?}`. `D.rows` and `D.links` stay until slice 6 so an old cached `dock.js` keeps working.

## 7. Build slices

1. **Shell.** Move the popover to a fixed, unscaled box with a scrolling body, tab row, close X, Escape and outside tap. Same content as today. Test: fits above the dock at 915x412, 667x375, 1280x800; tabs 44 px.
2. **Now: You and Today.** `dock_now()` in dock.php builds `you` and `today`; cards in JS. Test: PHP unit on `dock_now()` for clock on/off, hp off, tired, full energy, level cap.
3. **Now: Here and next.** Place and state, trip, ready, next task. Test: PHP unit per row present/absent; a new gnome gets only the place row.
4. **Pots tab.** Jars, bars, boost text, amber under 10 minutes, task order, tab count, empty columns dropped. Test: PHP unit on `dock_rail()`; screenshot with 0, 1 and 8 rows.
5. **More and Creature.** Regroup More; Creature picture and both health bars. Test: staff column only for staff; foe tab with and without a picture.
6. **Wren row, lazy.** `dockstate.php?pop=1`. Remove `rows` / `links` from the payload. Test: endpoint returns the row; a failure leaves the tab unchanged.

Each slice ships alone. Version bump, changelog and the walk suite per slice.

## 8. Tests to add

- `tests/dock_now.php` + `.sh` (same shape as `tests/dock_tod.php`): `dock_now()` and `dock_rail()` on the installed "sprout" gnome, with rows forced on and off by setting columns and settings.
- Playwright (same harness as the dock screenshots): for each tab at 915x412, 844x390, 667x375, 412x800, 1280x800 assert the popover's bottom is above the dock's top, its top is at or below 0, `body.scrollHeight <= clientHeight` for the standard fixture, every `a, button` inside is at least 44 px tall, and no computed font size is under 11 px.
- A fixture gnome with long names and big numbers (below) for a no-overflow check: no element wider than its column.

## 9. Edge cases

- **New gnome**: no trip, no tasks, no pots, no stat points, no Wren chapter. Now shows You, Today and one place row. Pots tab shows the single muted line. Nothing looks broken or empty.
- **No boosts**: the column is gone; pots and tasks share the width.
- **Health off**: no health card on Now, no "You" health on Creature; the plate already hides it.
- **Clock off**: no clock card; energy line shows the regeneration rate and "full in".
- **Play mode rail** (mini-games, puzzle fight): the popover opens only from the full dock, as today. In a puzzle fight the Creature tab still opens from its piece.
- **Select mode** (garden): the plate still opens the popover; opening it does not clear the selection (it changes no page state).
- **On the road**: the place row is the trail ("Walking to X · step 4 of 9") and taps to Trail; no state pill.
- **Long names**: titles are one line with an ellipsis ("Thistledown Hollow-by-th…"); the full name is in `title` and `aria-label`. Sub lines also clip. Pills never wrap.
- **3-digit and larger numbers**: "205 / 205", "1,250 / 1,250" and "9,999,999" petals should fit the You and Today columns at 640 px (not rendered yet: the fixture test in section 8 proves it); XP uses `number_format`. Task counts like "112/250" take the value slot, the title clips first.
- **Many rows**: 8 pots or 8 tasks scroll inside the body; the tab row stays put.
- **Old cached script**: slices 2 to 5 add keys only.
- **Any lookup throws**: that row is skipped and logged, as `dock_status()` does today.

## 10. Accessibility

- Popover in real CSS px: titles 13 px bold, sub lines and headings 11 px, nothing smaller.
- Tap targets 44 px high: tabs (40 + gap), rows, More buttons, X.
- `role="dialog"`, `aria-label="Status"`; tabs keep `role="tab"` / `aria-selected`, add `role="tabpanel"` and arrow-key movement; focus goes to the selected tab on open and back to the plate on close; Escape closes.
- Bars are `<progress>` with a text value beside them; state is never colour alone (the pill has its word, "hand in" is written out, amber time keeps its number).
- Contrast: cream `#f2e4c0` on `#3a281a` is about 11:1; muted `#c9a96a` on `#3a281a` about 6:1.
- `prefers-reduced-motion`: no rise animation (rule exists).

## 11. Questions for the owner

1. Portrait: the dock is landscape only today, so this popover never shows in portrait. Is the portrait render for a later portrait dock, or should the old status strip open this same sheet now?
2. Width: 640 px (shown) or hold at 560? At 560 the Here column clips more names.
3. Boosts on Now: left off. Want one row "2 boosts · Rainbow ends in 8m" when one is under 10 minutes?
4. "Classic layout" in More: expose the `?dock=off` switch to everyone, or keep it a hidden address?
5. Creature: is there an Almanac page per creature to link to, and may the tab show what it drops once beaten?
6. Tab name: keep "Pots, boosts, tasks" or shorten ("Busy", "On the go")?
7. Wren's row: every day for every gnome, or only until the First Week ends?
