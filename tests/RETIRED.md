# Tests taken off the list

The rule: a test goes only when the thing it checked is gone. A failing test of something that still exists is a bug report. The CI list is DEFAULT_SUITES in `.github/workflows/ci.yml`; names ending in `.php` are the rework's own suites (they make an app save, see `tests/rw_app.php`).

## Whole suites

| Suite | Why | What checks it now |
|---|---|---|
| pfengine_js | It compared `tools/pfengine.js`, a copy of the fight rules from before the rework. No page of the game loads that file. Run it by hand when the old rules change. | pf_soft5 (the bots on the real engine), fights5.php, bosses5.php |

## Parts of suites

"Closed region" = one of the nine regions that are not in the game any more (SE, EE, MENA, WCA, ESA, CSA, EA, SEA, OC). Their stops, roads and perks went with them.

| Suite | Part taken out | Why |
|---|---|---|
| stop_marks, stop_marks_rows, _hooks1, _hooks2, _conditions, _s1, _s4, _stalls, _charges_rows | the checks of single perks that no stop gives any more | 342 of 540 perks belonged to closed regions; 198 are left, and each kept kind of perk is still checked |
| stop_mark_flags | the flags nobody can earn; the sum is now 12 kept flags | closed regions |
| stop_mark_flags_b | sections 10 to 14, and all but 9 flags | closed regions |
| stop_mark_looks | the looks in the hovel room and on a stop's picture; 52 of 78 looks | no kept perk draws there. The suite now checks that the room stays empty |
| art_wiring | the room, Today and stop-page looks, the cart rails on a delve floor, the seasonal egg | closed regions (no delve with rails is left). The rail tiles are still checked one by one |
| seed_ladder_finish | the walk over 14 seeds, the five-shelf numbers, edges 3 to 7 and 15 | the shelf sells the five regions' seeds; see shop5.php, crops5.php, world5.php |
| gourmand | a dish served for a calling's chapter | the calling chapters have no serve task now; the suite checks that |
| repair_leads | the exact words of a lead's beat | rewritten story; seams5.php checks that the first chapter's lead has a first word |
| art_2701 | 54 of the 128 pal pictures (6 for each of nine regions) looked up by name | those pals left puzzle_pals.txt; the suite checks that exactly those are gone |
| map_notes | three notes, and the Last visit column that came with one of them | flags of closed regions |
| map_gates | the Seals and Wardens of the 14-region world (12 closed crossings, the Granitegate, Owl and Ferry Landing doors, `seals_open` 1) | the app has the Seals off. The suite now lights the regions one by one and compares the red gates with what a walk refuses |
| region_trails_gates | `tools/map_layout.lua` matches the game's layouts | the old region map pictures were drawn from it; the app draws Map v2 |
| sinks097 | three of eight new feasts need a treasure crop | those crops grew only in closed regions, so these feasts ask for none now (the owner of the recipes knows) |
| roadlife, roadkinds, trade_3004, tailor, stopkinds, maplewold_side_quests | the counts and lines of closed regions | closed regions; the same checks run on the five |
| closed_roads | the stop Fenmead by name | closed region. The same check runs at the first stop without places off the road |
