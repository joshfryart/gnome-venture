# Puzzle table UI: hardening pass (2026-12-03, unreleased, branch `ccr-94b0a29b-q1zswb`)

The table look (`pfight_table`, `assets/pftable.js` + `assets/pftable.css`) checked against the CURRENT fight rules and made robust. No rule, no posted move and no table-off fight changed; `pfboardv1.js`, `pfv1.css`, `pfight_game.php` untouched. Rules read first: `claude/table-ui-rules.md`.

Pictures (real Chromium renders of the game, Frost Owl Regent, 5x5): `claude/mockups/table-layout/final-*.png`.

## Rules contradictions found
1. **Set-aside options no longer exist in a new fight** (`aside 0` since 2.6.95). The open item "the piece card covers the legend with 3+ options" is about a control only a fight saved under the 2.6.94 rules shows. `tests/pbox_v1_seed.php` seeds those OLD rules unless `PBOX_RULES=new`, so `tests/pftable.js` (and the older shots) still show options, a charm bar and two bars. `tests/pftable_layout.js` seeds the new rules. The options CSS stays for old saved fights.
2. **Bubble wording**: the table said "Move lost: stunned until next turn"; the game says the creature "loses its turn" and has no "stunned". Now "Loses its turn".

## What changed
- **Actors**: the gnome and the creature are fitted as they STAND (the rig's parts read in their idle pose, not the sprite sheet's frame), so both are one height with their feet on one ground line; a wide creature (boar, otter, bison) brings the gnome down to the same height instead of standing 64 px beside a 40 px creature. Stills no longer float 1 to 2 px or stand 10 px short on phones.
- **Desktop** (owner's three-up layout, `proposed-stage-three-up.png`): no right rail, stage full width, board centred; top row Played list (newest first, scrolls, fades where cut) | hint and piece card | environment, help, speed; health over the gnome and name / level / Yield bar over the creature with no box; the action chain (End turn in the middle) right above the board; hand in the front strip.
- **Phones keep their layouts.** Info over the actors was NOT applied to phones: at 390 px the side gutters are 77 to 85 px wide and the name + bar need at least 96 px; the board is already width-bound there (176 to 214 px wide where the seat's height would allow 283), so removing the cards frees no board room. At 320x568 the board is height-bound, but the gutters cap the gain at about 10 px. No measurable improvement, so no before/after picture exists.
- **Tablets and narrow desktop windows (700 to 999 px wide, one column)**: the fight is no longer held to the phone's 560 px column (now up to 820) and the board leaves the actors 96 px. 768x1024, boar, 5x5: board 344 -> 482 px wide, actors 49 -> 71 px.
- **Every window has a layout**: the one-column rules are now the exact complement of the rails and the desktop. Before, a window such as 800x700 or 999x620 matched none of the three and drew a 165 px gnome beside a 28 px creature.

## Edge cases found and fixed
| Case | Was | Now |
|---|---|---|
| Placing a piece, portrait phone | the plan line (2 lines) pushed the stage up: board and hand jumped up to 34 px | the hint keeps two lines' room and the plan takes its slot; nothing moves (tested) |
| Placing a piece, landscape phone | the hand rail went from 71 to 80 px when the hand dropped to 4 pieces: the stage and board moved | the rail is one width |
| After a replay (played out or skipped) | a fit made mid-replay left the board 2 to 5 px off until the next resize (found by `pf_tapskip`, introduced during this work) | the board is seated again when the replay ends; one steady actor ratio per sheet |
| Hand of 6, 7, 8 pieces, portrait | pieces cut at the right edge | pieces shrink, all whole |
| Hand of 1 or 2 pieces, landscape | rail pieces grew to 118 px, the held copy lay over the board | capped at 76 px |
| Empty hand, empty Played list, no environment | test crashed; layout untested | passes |
| Long creature name, long piece name, 9999 health, 99999 Yield, 999 guard, 40 history rows | untested | inside the stage, nothing over the board (tested at 5 sizes) |
| No rig and no still picture | untested | the fight draws and passes every other rule; an emoji or nothing stands in the creature's spot |
| Legend buttons (environment pieces, help, speed), card close button | under 44 px high | 44 px, hit-tested |
| Small text (turn banner's small line, legend labels) | under 11 px | 11 px |
| 320 px wide | End turn's word cut | fits |
| Desktop legend label | squeezed to 20 px | whole |
| Keyboard | Hint came before End turn in the Tab order | the chain is walked as seen: Box, Undo, End turn, Flip, Run, Hint |
| Rotate / resize mid-fight with a piece held | untested | every rule holds in each shape and back (6 steps, tested) |
| Layout test without a PNG reader | silently skipped every actor check | fails |

## Measured
See the run log at the end of this file (filled from the last full run).

## What remains (not fixed, or not verified)
- **Small phones, by design of the side-by-side stage**: the board is small. 5x5: about 104 to 110 px wide at 320x568, 146 to 150 at 360x600, 176 to 214 at 390x664. The lever is `--pft-floor` (64 px: what the board leaves the actors); zoom is off with the table. An owner decision, not a bug: smaller actors, or actors in front of the board on short phones.
- **First fight with a creature in a browser**: the board re-fits once about 350 ms after the page is drawn (the standing rig is measured then; a boar's gutter changes by up to 12 px). Later fights reuse the stored figure (`localStorage`, `pft-rat:<sheet>`).
- A landscape window under 560 px wide (512x384: no phone, a tiny desktop window) gets the one-column layout on a 130 px high stage; End turn is 42 px wide there.
- The aim chip (v1's `.tg.aim`, top row) is 20 to 26 px high: v1's, under 44 px.
- Tab order of the panels follows the markup (Played list, chips, board, bars, legend, actions, hand), not the visual order on desktop. Within the action chain it is right.
- The Yield bar is read out as "0/172" with no word; the piece-shaped buttons have their words as text.
- A rigged actor still breathes: 2 to 3 px of height at 150 px.
- `rehold` (the held piece re-seated after a resize) has no test that fails without it: v1 re-lifts the piece on a resize by itself.
- NOT emulated: safe-area insets (the CSS uses `env()` where v1 does), 200% text zoom, a slow real device. NOT run: Firefox, Safari, any real phone. Reduced motion, quick turns, win, defeat, result card and touch-only play are covered by `tests/pftable.sh`, not by new work here.
- 311 of 428 creatures have no rig and stand as stills (unchanged).

## How to test on a real phone
1. Admin > settings: `pfight_table` = `admin`; play as the admin account. `fight_scene` on.
2. Start a fight with a small creature (3x3) and a large one (5x5); try a wide one (Wild Boar, River Otter) and a tall one (Grey Heron).
3. Portrait: pick a piece (it lifts to the gnome), tap a lit spot: NOTHING on the screen may move except the piece; the hint becomes two lines of plan. Undo, Flip, End turn; watch the throw and the creature's turn; tap the stage to skip a replay.
4. Turn the phone mid-fight with a piece held; turn it back.
5. Check: gnome and creature the same height on the dashed ground line; nothing over the board; every hand piece whole; the legend buttons and the card's X easy to hit.
6. Safari: look at the bottom edge on a phone with a home bar (safe area) and at Settings > Display > larger text.

## Tests
- `tests/pftable_layout.sh` (new; `tests/pftable_layout.js`, `tests/pftable_edge_seed.php`): for each window size x creature x board size, idle / piece held / piece planned: board centre = stage centre (1 px); the DRAWN gnome and creature (pixels read from a keyed screenshot, middle of three readings) clear of the board and every piece, one ground line, one height; desktop info inside the stage and over its actor; hand pieces whole; taps 44 px (hit-tested); text 11 px; no console error or warning (CSP refusals included); nothing moves on pick or place. `LONG=1` adds the edge cases, `TURN=1` the rotations, `FULL=1` the whole checklist (11 sizes x 8 creatures x 3 board sizes; slow).
- Seen failing against the code before its fix: one height / ground line (bison, heron, boar), the landscape hand of 1 to 2 pieces, the layout shift on placing (portrait and landscape), a window between the layouts (800x700), `pf_tapskip` for the mis-seated board (5 runs of 5 failed before, 3 of 3 passed after). The other rows above were found by the test's first runs and fixed; they were not each re-run against the old code afterwards.
