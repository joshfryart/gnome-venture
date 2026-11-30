# Puzzle table: the isometric / versus look for the v1 puzzle fight

Opt-in re-skin. Setting `pfight_table`: `0` off (default), `admin`, `1` everyone. Looks only; no rule changes; `pfboardv1.js` is untouched by the table look (2.9.89: the tap-to-skip change in `pfboardv1.js` is its own owner-approved task; it fires a `pfv-skip` event the table listens to).

## Files
- `game/assets/pftable.css`, `game/assets/pftable.js`: the layer. Loaded by `pfight_game.php` only when `pfight_table_on($u)`, together with `fightengine.css`, `fightrigs.js`, `fightarch.js`, `fightengine.js` and a small `window.PFT_FE` config (`pfight_table_cfg`: the player's own gnome sheet from `gnome_rig_url`, the art base).
- `game/includes/pfight_game.php`: `pfight_table_on()`, `pfight_table_cfg()`, the conditional load.
- `game/includes/functions.php`: the `pfight_table` admin setting.
- `tools/build_pf_demo_v1.py`, `tools/pfdemo_v1/page.html`: the demo includes the layer (`PFDEMO_NOTABLE=1` leaves it out). Build: `PFDEMO_GAME_REF=HEAD python3 tools/build_pf_demo_v1.py OUT.html`.
- `puzzle_table_mockups.html`: the first hand-drawn mockup (design intent only).

## How it works
- A stage is built inside `.pfv-bwrap`: backdrop, the fight engine (`flat` mode) with the rigged gnome (left) and the creature (right), the status row as an overlay (health, creature card with Yield bar), the history chips as a "Played" list (hidden on small stages).
- The board plane is the v1 board tilted back 38 degrees (`rotateX`), scaled to the stage. Its cells stay for taps/drops/lit spots but are not drawn.
- Every piece is drawn again upright at hand size from the board's own data (`#pf-data`, `PFParts.piece`), with its thickness drawn into its canvas (amber side = yours, violet = the creature's), its number shown once (the piece art's own, top left: a second badge at the bottom left was removed in 2.9.85, it was often covered by the piece in front), and for the two newest plays a white outline and a 1/2 tag (not during the opening).
- Picking a piece (aria-pressed) flies a copy of it into the gnome's hand; Undo or deselecting returns it; a planned move keeps it held. New pieces on the board slam in from their owner's hand: wind-up pose, spin, afterimages, landing squash and hop, dust, shake. A creature turn that places nothing drops the piece it lifted and the creature is stunned (`hit` pose) with "Move lost".
- Resolving, leaving and struck pieces mirror the v1 cell classes (`pfb-scoring`, `pfb-leaving`/`pfb-gone`, `pfv-used`, `pfv-struck`): pop, rise-and-fade with dust, spin-and-shrink, hit shake. The number is part of the piece's own canvas, so it never leaves the piece. A held piece floats above the gnome's head (left of the board on a small stage) so it never covers the board.
- Reduced motion: no flights; pieces just appear.
- 2.9.89 skip: on `pfv-skip` (the player skipped the replay) every throw under way or waiting is dropped, the pieces stand in their cells, the creature's lifted piece / stun / dust go, and the pieces the skip reveals appear without a throw.
- 2.9.89 zoom: OFF on purpose with the table. The v1 fight never shows its zoom buttons (`pfv1.css`), but its wheel and pinch zoom still worked under the table and scaled the hidden plane: the lit spots and the felt slid away from the upright pieces. pftable.js now keeps the wheel and a two-finger pinch over the board from reaching the v1 zoom (the wheel scrolls the page). Making zoom work with the table would mean zooming the whole stage (pieces, actors) and clipping it; not worth it while the stage already fits the board.
- Safety: `build()` is wrapped; any failure removes `pf-table` and leaves the plain v1 board. The fight-engine mount is optional (the old gnome picture stays if it fails). Observers detach when the fight page is replaced. The overlay is `aria-hidden`; the v1 cells keep their names, are undrawn (`opacity:0`) but keep a visible keyboard focus ring.

## Not done / known
- Portrait phones: the stage is short because the v1 layout reserves the piece-card dock; the Played list is hidden there.
- The creature's held piece before its throw is a plain card in the type colour (the real piece is not known client side).
- The opening turn's first pieces appear without a throw when the page is first drawn.
- Fixed pixel/percent layout numbers and `setTimeout` waits; check on a slow device.
- Follow-up (owner: yes, later): rigs for the creatures that have none. 311 of 428 creatures have no fight-engine rig and keep their still picture on the stage; the gnome is always rigged.
- Tested in the real game in 2.9.85 (tests/pftable.sh: desktop, landscape and portrait phones, reduced motion, quick turns).
- 2.9.89 verified in Chromium: a whole real fight to a DEFEAT with the table on (from the pre-fight screen, real turns; card after the replay, its button, the next fight starts clean) and a whole fight to a win; the checklist by touch only (emulated phones 844x390 and 390x664, touch pointers only, no mouse); zoom. Slow devices: `tests/pftable_perf.js` (CPU throttled 4x and 6x, iPhone 13 and Galaxy A55 profiles, portrait and landscape): see the numbers in the 2.9.89 report. Still needs a real phone: the feel of the throws on a real GPU and touch screen, Safari/WebKit (only Chromium was run), real finger taps vs emulated ones, a real pinch.

## Test checklist (pfight_table = admin)
Fresh fight, all turns to a win and a defeat; pick / Undo / re-pick; plan a spot then End turn; creature move lost; Flip; piece card (tap a piece); zoom unaffected; desktop, portrait, landscape; reduced motion; setting `0` loads none of the new files.

## Draft changelog line
**Puzzle fights: an opt-in table look (admin setting `pfight_table`, off by default).** The gnome stands on the left and the creature on the right; pieces are thrown in and land on the board with their real faces, thickness and a number badge. Looks only.
