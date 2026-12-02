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

## Portrait phone layout (built, unreleased; claude/proposal-table-layout.md section 1 + owner notes + "Action buttons as pieces" variant A)
Only under `.pf-table` and only for a phone held upright (`@media (orientation: portrait) and (max-width: 999px)`, the fitted one-column fight); landscape rails and desktop keep their old layout and the old fractions in `pftable.js`.
- **Hand up**: the hand (`.pf-tray`) moves (CSS `order`) right under the stage and overlaps its bottom strip (the apron, a dashed thread line on top), so the empty dock row and its gap are gone; the stage grows (390x664: 305 to 402 px). Side padding 14 px: the first and last piece's tabs stay on screen at 360 and 390. Hand pieces are a fixed size here (`--pft-hw`, at most 74 px), not the size pfboardv1.js grows them to.
- **Zones in CSS**, read by the script: `.pft-seat` (board seat: under the cards, inside `--pft-gutter`, above `--pft-apron`), `.pft-spot-me` / `.pft-spot-foe` (actors, `--pft-act: min(27cqh, 96px)`, feet on the hand strip). `fit()` scales the board to the seat (`k = min(seat w / board w, seat h / (board h cos 38))`) and centres it; the `.62 / .46 / .08` fractions are only used when the seat is not shown. The stage's inline height from `fitBoard` is overridden (`!important`).
- **Actors one size**: `mountEngine()` stands the rigs on the spots; `sizeActs()` scales each rig (CSS `scale` from its feet, `--pft-s-me/foe` on the engine host) to fit the spot box, so the gnome (about 96 px, was about 150) and the creature are the same height. The still creature picture (no rig) and the still gnome fill the same boxes.
- **Held piece at the hand**: `heldPt()` -> `heldAtHand()`: beside the gnome's rig box at `--pft-hold-scale` (.7), touching it, moved under the board's front edge if it would cover a cell; on a short stage (360x600) over the hat instead. No shadow blob.
- **Cards**: the creature's name and bars are one box (a grid on `.pfc-top`; the 42 px offset and 26 px padding hack are not used here).
- **Context row** (44 px): the legend; the piece card and the set-aside options lie over it in the same row when shown (`.pfv-pair`, `:has()`), so nothing jumps. Options are 32 px socket pieces with a 44 px hit area; the card's close button is 44 px.
- **Action buttons as puzzle pieces** (variant A, one chain: Box, Undo, End turn, Flip, Run, Hint): `border-image` 9-slices from `assets/img/pfight/btn/*.svg` (24 files, `tools/gen_pf_btn_pieces.py`), boxes stay 44 px rectangles. End turn moss with a gold stitch; Pass = felt; disabled = flat dark felt (the `disabled` attribute stays); pressed sinks 2 px; focus ring `#a9d6ea`; the last piece is flat on the right whichever buttons are present. Flip's arrow glyph is dropped on the phone (word only). Reduced motion: no press transition.
- `pfboardv1.js`, `pfv1.css`, `pfight_game.php`: unchanged.
- Measured (Chromium, DSF 1): 5x5 cell 38x25 -> 51x33 at 390x664, 27x18 -> 31x21 at 360x600; 3x3 cell 56x37 -> 69x45 at 390x664, 46x31 -> 47x31 at 360x600. Shots: `claude/mockups/table-layout/built-portrait-before-*.png`, `built-portrait-after-*.png`.
- Fixed after review: at 360 wide (Run shown) the labels are tighter (14 px, 18/16 px padding, icon pieces 60 px) so End turn keeps its word; with options the options take the context row (the card is its close button at the end) and the card's name and effect lie over the hint line under it; the card alone shows name and effect on two lines (`built-portrait-fix-*.png`). Known: the 360x600 board barely grows (height-bound; the slim fight bar is the next lever); 4 to 6 options still scroll sideways in the row (as before). Not seen on a real phone or Safari.

## Not done / known
- Portrait phones: the Played list is still hidden there (the piece card / options share the legend row). Landscape and desktop layout (proposal sections 2 and 3) not built yet.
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
