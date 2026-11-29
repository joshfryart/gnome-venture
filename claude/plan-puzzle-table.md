# Puzzle table: the isometric / versus look for the v1 puzzle fight

Opt-in re-skin. Setting `pfight_table`: `0` off (default), `admin`, `1` everyone. Looks only; no rule changes; `pfboardv1.js` is untouched.

## Files
- `game/assets/pftable.css`, `game/assets/pftable.js`: the layer. Loaded by `pfight_game.php` only when `pfight_table_on($u)`, together with `fightengine.css`, `fightrigs.js`, `fightarch.js`, `fightengine.js` and a small `window.PFT_FE` config (`pfight_table_cfg`: the player's own gnome sheet from `gnome_rig_url`, the art base).
- `game/includes/pfight_game.php`: `pfight_table_on()`, `pfight_table_cfg()`, the conditional load.
- `game/includes/functions.php`: the `pfight_table` admin setting.
- `tools/build_pf_demo_v1.py`, `tools/pfdemo_v1/page.html`: the demo includes the layer (`PFDEMO_NOTABLE=1` leaves it out). Build: `PFDEMO_GAME_REF=HEAD python3 tools/build_pf_demo_v1.py OUT.html`.
- `puzzle_table_mockups.html`: the first hand-drawn mockup (design intent only).

## How it works
- A stage is built inside `.pfv-bwrap`: backdrop, the fight engine (`flat` mode) with the rigged gnome (left) and the creature (right), the status row as an overlay (health, creature card with Yield bar), the history chips as a "Played" list (hidden on small stages).
- The board plane is the v1 board tilted back 38 degrees (`rotateX`), scaled to the stage. Its cells stay for taps/drops/lit spots but are not drawn.
- Every piece is drawn again upright at hand size from the board's own data (`#pf-data`, `PFParts.piece`), with a drop-shadow stack for thickness (amber side = yours, violet = the creature's), a number badge in the bottom-left corner, and for the two newest plays a white outline and a 1/2 tag (not during the opening).
- Picking a piece (aria-pressed) flies a copy of it into the gnome's hand; Undo or deselecting returns it; a planned move keeps it held. New pieces on the board slam in from their owner's hand: wind-up pose, spin, afterimages, landing squash and hop, dust, shake. A creature turn that places nothing drops the piece it lifted and the creature is stunned (`hit` pose) with "Move lost".
- Resolving, leaving and struck pieces mirror the v1 cell classes (`pfb-scoring`, `pfb-leaving`/`pfb-gone`, `pfv-used`, `pfv-struck`): pop, rise-and-fade with dust, spin-and-shrink, hit shake. The number is drawn into the piece's own canvas, so it never leaves the piece. A held piece floats above the gnome's head so it never covers the board.
- Reduced motion: no flights; pieces just appear.
- Safety: `build()` is wrapped; any failure removes `pf-table` and leaves the plain v1 board. The fight-engine mount is optional (the old gnome picture stays if it fails). Observers detach when the fight page is replaced. The overlay is `aria-hidden`; the v1 cells keep their names, are undrawn (`opacity:0`) but keep a visible keyboard focus ring.

## Not done / known
- Portrait phones: the stage is short because the v1 layout reserves the piece-card dock; the Played list is hidden there.
- The creature's held piece before its throw is a plain card in the type colour (the real piece is not known client side).
- The opening turn's first pieces appear without a throw when the page is first drawn.
- Quick turns (`data.quick`) are untested.
- Fixed pixel/percent layout numbers and `setTimeout` waits; check on a slow device.
- Not tested in the real PHP game (only in the demo: desktop, both phone orientations, reduced motion, and the table-off demo build); run the repo suites.

## Test checklist (pfight_table = admin)
Fresh fight, all turns to a win and a defeat; pick / Undo / re-pick; plan a spot then End turn; creature move lost; Flip; piece card (tap a piece); zoom unaffected; desktop, portrait, landscape; reduced motion; setting `0` loads none of the new files.

## Draft changelog line
**Puzzle fights: an opt-in table look (admin setting `pfight_table`, off by default).** The gnome stands on the left and the creature on the right; pieces are thrown in and land on the board with their real faces, thickness and a number badge. Looks only.
