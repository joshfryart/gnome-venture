# Proposal: puzzle table layout (portrait, landscape, desktop)

Status: proposal only. No game code was changed. Mode: Operate (game UI). Stitched Toy identity kept: same felt, thread borders, hard corners, same sprites.
Feature: `pfight_table` (claude/plan-puzzle-table.md). Behaviour kept: pick a piece, it flies to the gnome's hand, End turn throws it onto the board. Gnome left, creature right, plane tilted `rotateX(38deg)`.

## How this was measured
- Throwaway SQLite install (README "Run locally", `tests/walk.sh`), `pfight_table=admin`, test gnome made admin, fights seeded with `tests/pbox_v1_seed.php` (`fight` + `midfight 7 3 soft`): Garden Snail (3x3 board) and Frost Owl Regent (boss, 5x5 board).
- Playwright Chromium, deviceScaleFactor 1, emulated touch on the phones: 390x664, 844x390, 1280x800, plus 360x600 as the small extreme. States: idle, piece held, piece placed.
- Same fights with `pfight_table=0` for a v1 baseline.
- `impeccable detect --json --scope layout game/assets/pftable.css` returned `[]` (no findings). A clean scan says nothing about hierarchy; the findings below come from the screenshots and from measured boxes.
- Not tested: a real phone, Safari, real fingers. All "proposed" numbers are computed from the measured boxes, not built.

Screenshots: `claude/mockups/table-layout/` (`now-*` = table today, `v1-*` = table off, `proposed-*` = zone wireframes at true pixel size).

## Findings that hold at every size

| # | Finding | Evidence |
|---|---|---|
| 1 | The board is the task, but it is the smallest it has ever been. `fit()` caps it at 62% of stage width and 46% of stage height (`pftable.js` line 128). | 5x5 cell, table vs v1: portrait 38x25 vs 45x38; landscape 38x25 vs 64x54; desktop 74x50 vs 125x105. At 360x600: 27x18. Cells are the tap targets. |
| 2 | Upright pieces (50 px on phones) are wider than the cells they stand on, so neighbours overlap. | `now-portrait-5x5-held.png`, pieces at 50x50 over 38x25 cells. |
| 3 | The top 100 px of the stage is sky holding two cards. The creature card is two boxes glued with a magic offset (`top: calc(2cqh + 42px)`, `padding-bottom: 26px`). | Portrait: cards end at y 175, board starts at 177. |
| 4 | One picked piece is drawn four times: floating above the hat, in the card under the stage, as a ghost on the board, and as a dashed gap in the hand. The copy by the gnome does not touch his hand (gap plus a shadow blob), so it reads as floating, not held. | `now-portrait-3x3-held.png`, `now-desktop-5x5-held.png`. |
| 5 | The Played list on the stage is clipped when shown and removed when you most need it. | Desktop: 162x117, third row cut (`now-desktop-3x3-idle.png`); `visibility: hidden` while holding; `display: none` on both phones. v1 already shows the list elsewhere: 198x463 on desktop, 143x172 in landscape. |
| 6 | Layout numbers live in JS as fractions (`w*.62`, `h*.46`, `h*.08`, `w*.13`, `h*.97`, `h*.3`). CSS cannot tune them per size. | `pftable.js` lines 94 to 100, 126 to 132, `heldPt`. |

Squint test today (all three): the eye lands on the gnome first, then the creature, then the board. It should be board first.

---

## 1. Portrait phone (390x664)

### Diagnosis
- Vertical budget (5x5 fight): site bar 46, chips 22, **stage 305**, legend 26, **dock 46**, hint 16, buttons 44, hand 72, site nav 56.
- The dock is an empty box when idle (`now-portrait-5x5-idle.png`). `pftable.css` hides `.pfv-dockidle` "to give its room to the table", but the 46 px row stays reserved by `pfboardv1.js` `fitBoard` (`--pfv-dock`). So the room is lost twice: no list, no stage.
- Played is not visible anywhere on a phone.
- Option buttons (`.pf-opts .btn`, for example "+ Soothe") are 104x22 px. Under the 44 px tap floor in PRODUCT.md.
- Held piece and its card are 200 px apart (piece at y 137, card at y 412): same object, weak grouping.
- At 360x600 the held piece covers the health card (`now-360x600-5x5-held.png`).
- The gnome's box is 135x169 and starts at x = -11: clipped by the stage edge.

### Spatial thesis
Read top to bottom: threat (chips, creature card), board, what I am holding, my hand, End turn under the thumb. The board leads. The held piece and its text sit together at the gnome's hand. Nothing in the column changes height during a turn.

### Proposed layout (`proposed-portrait.png`)
1. **Stage absorbs the dock row.** Stage goes 305 to about 357 px high. The dock stops being a row under the stage and becomes the stage's front "apron".
2. **Stage zones** (CSS grid on `.pft-stage`, rows `auto 1fr auto`):
   - Top band: `--pft-top: clamp(56px, 20cqh, 72px)`. Health card top left (as now). Creature card top right as ONE flex column box (name, bars), about 172x60.
   - Board seat: the `1fr` row, `width: min(75cqw, 100cqw - 2 * var(--pft-gutter))`, `--pft-gutter: 48px`. `fit()` scales the board to fill the seat. Result about 282x189: 5x5 cell 52x35 (now 38x25, +37% wide), 3x3 cell about 87x58.
   - Apron: `--pft-apron: clamp(56px, 17cqh, 72px)`. Gnome bottom left, creature bottom right, both `height: min(27cqh, 96px)` and standing at the table's front corners. They are smaller than today (gnome about 150 to 96). This is the trade for the bigger board; Joshua should eye it.
3. **Held piece**: anchored to the gnome's hand (the rig's own box, `actRect(S, 'me')`), scale `--pft-hold-scale: .7` (about 49x44), touching the hand, no separate shadow blob. It stays in the apron, so it can never cover a card or a cell.
4. **Piece card**: in the apron, right of the held piece (about 184x56): name and effect, close button. Held piece and its text are now neighbours. Drop the thumbnail in the card on this layout (the held piece is the thumbnail).
5. **Played list**: the same apron slot when nothing is held: last 2 plays (this is v1's `.pfv-dockidle`, un-hidden and moved with the dock).
6. **Context row** under the stage, fixed 44 px: legend chips plus the hint line when idle; the option buttons at full 44 px height when the held piece has options. Same grid row, so no jump.
7. Hand: side padding (see owner notes) so edge pieces are not clipped. Buttons (44), site bars: unchanged.

**Owner notes (Josh, annotated `now-portrait-5x5-idle.png`):**
- Yellow bracket under the board = dead green strip in the stage. The apron (item 2) takes it: gnome, creature, held piece and piece card live there.
- Gnome and creature are the SAME size, a bit smaller than the gnome now (about 150 px): set both to one `height: min(27cqh, 96px)` box; scale each sprite to fit the box so a tall creature cannot outgrow the gnome.
- Yellow bracket on the hand = first and last hand pieces touch or clip the screen edge (left piece's tab and right piece's right side are cut). Item 7 is changed: the hand strip gets side padding of at least one piece tab (about 12 px) and `scroll-padding`, so no piece is cut at rest. Check at 360 wide too.

Small extreme (360x600): same zones; gutter drops to 40 px, actors to 80 px. Cell about 46x31 (now 27x18).

Optional later (not part of this proposal's core): portrait fights could use the slim "Fight" bar that landscape already uses instead of site bar plus nav. That is about 68 px more stage, but it changes navigation for every fight, so it needs its own decision.

### Files and selectors
- `game/assets/pftable.css`
  - `.pf-table .pfv-bwrap.pft-stage`: add the grid rows and the custom properties (`--pft-top`, `--pft-apron`, `--pft-gutter`, `--pft-hold-scale`).
  - `.pf-table .pfc-top .pfc-foe .pfc-fname` and `.pf-table .pfc-top .pf-bars`: one box, remove `top: calc(2cqh + 42px)` and the 26 px padding hack. Same in the `@container (max-width: 620px)` block.
  - `.pf-table .pfc-top .pfc-foe .pfc-av`, `.pft-gnome`: bottom corners sized from `--pft-apron`.
  - New `.pft-seat`, `.pft-apron`, `.pft-spot-me`, `.pft-spot-foe` (empty marker boxes).
  - `.pf-table .pfv-dockidle { display: none; }`: remove for small stages.
  - `.pft-fl.pft-held::after` (shadow blob): remove.
  - `.pf-table .pf-opts .btn` on small stages: `min-height: 44px`.
- `game/assets/pftable.js`
  - `build()`: also move `.pfv-dock` into the stage as the apron (it already moves `.pfc-top` and `.pfc-histrow` the same way).
  - `fit()`: read the `.pft-seat` box; `k = min(seat.w / bw, seat.h / (bh * cos 38deg))`. Delete the `.62`, `.46`, `.08` fractions.
  - `mountEngine()`: place actors from `.pft-spot-me` / `.pft-spot-foe` boxes instead of `w*.13`, `h*.97`.
  - `heldPt()`: anchor on `actRect(S, 'me')`; delete the "move left of the board" fallback.
- `game/assets/pfv1.css` / `pfboardv1.js`: no edits. If moving `.pfv-dock` upsets `fitBoard` (it reads `dockEl.clientHeight`), override `--pfv-dock: 0px` on the emptied `.pfv-pair` from `pftable.css` instead.

---

## 2. Landscape phone (844x390)

### Diagnosis
- Stage is 356x305, only 42% of the width, and nearly square, so it has the portrait squeeze without needing to. Board 206x139; 5x5 cell 38x25 against v1's 64x54.
- 55 px of empty margin left of the hand rail and 50 px right of the buttons (confirm whether these are meant as notch insets; in emulation they are plain numbers).
- Right column is 297 px wide with a hole between the legend (ends y 177) and the buttons (y 263) when idle. The "Your turn" toast lands on the legend chips (`now-landscape-5x5-idle.png`).
- Played hidden (`.pfc-histrow` was moved into the stage, then `display: none`). v1 shows it in that right column.
- Option buttons 147x22 px.

### Spatial thesis
Landscape has width, not height. Three columns: hand rail, stage, one tool rail. The stage takes all spare width. Everything that is a list or text goes to the tool rail, never onto the stage.

### Proposed layout (`proposed-landscape.png`)
- Columns: hand rail 76 px, stage `1fr` (about 504 px), tool rail `clamp(220px, 28vw, 260px)`. Outer margins `max(8px, env(safe-area-inset-left/right))`.
- Stage zones: top band about 64 px (health card left, one-box creature card right); board seat about 294x197 (5x5 cell 54x36, +42% wide); gutters about 100 px each side. Gnome (about 96x150) and creature (about 92) stand full size in the gutters beside the board. No apron needed here: `--pft-apron: 16px`.
- Held piece: on the gnome's raised hand in the left gutter, 56x50 as now, touching the hand.
- Tool rail, top to bottom: status chips (wrap to two lines), legend chips, **Played list** (v1's own column, scrolls, fills the hole), buttons. The piece card replaces the Played list while a piece is held (v1 behaviour). Option buttons 44 px high.
- "Your turn" toast: centre it on the stage, not on the page.

### Files and selectors
- `pftable.js` `build()`: do not move `.pfc-histrow` into the stage. Leave it where v1 puts it (`pfv1.css` lines 1177 to 1188). Delete `--pft-histw` and `pft-nohist` from `fit()`.
- `pftable.css`: delete the `.pf-table .pfv-bwrap > .pfc-histrow` block, the `.pft-holding > .pfc-histrow` rule and both `display: none` lines in the container queries. Add, scoped `.pf-table` inside the same media query v1 uses (`(orientation: landscape) and (max-height: 599px) and (min-width: 560px)`), the column template above.
- `pfv1.css`: no edit; the table overrides `grid-template-columns` on `#pfight.pf-v1.pf-table`. The v1 rule `> .pfv-pair:not(:has(#pf-inspect:not([hidden]))) { display: none; }` already frees the room for the list.
- Toast: find its selector in `pfv1.css` (not traced in this pass).

---

## 3. Desktop (1280x800)

### Diagnosis
- Stage 766x591, board 398x270: 24% of the stage. 207 px of sky above the board. 5x5 cell 74x50 against v1's 125x105.
- Played list on the stage is clipped at the third row and vanishes while holding.
- Right column has about 400 px of nothing between the legend and the card when idle (`now-desktop-5x5-idle.png`).
- Held piece (117x104) floats 20 px above the hat; reads as a second card, not a held object.

### Spatial thesis
Same design with more room (PRODUCT.md principle 2). Same three ideas as the phones: board leads, held piece is in the hand, lists live in the side column.

### Proposed layout (`proposed-desktop.png`)
- Stage zones: top band about 90 px; board seat `width: min(65cqw, 100cqw - 2 * var(--pft-gutter))` with `--pft-gutter: 133px`, about 500x335 (5x5 cell 93x62, +25%); gnome (about 130x200) and creature (176) at the front corners.
- Held piece: on the hand, scale .72 (about 84x75).
- Played list: back in v1's right column (about 213x356, every play, never hidden). Legend chips beside it. Piece card and options below, as now. Hand and buttons unchanged.

### Files and selectors
Same edits as landscape; only the custom property values differ (`@container (min-width: 621px)` on `.pft-stage`). Media query for the column work: `(min-width: 1000px) and (min-height: 600px)`.

---

## Shared code notes (the two remaining known problems)

**Timers.** `pftable.js` has 9 `setTimeout` calls. Proposed replacements:
- line 126 (120 ms before re-mounting the actors on resize): a `ResizeObserver` on the stage, coalesced with `requestAnimationFrame`.
- line 169 (520 ms after Flip): redraw when the `pfv-flipping` class leaves the tile (the observer already there).
- line 304 (170 ms wind-up before a throw): WAAPI `delay` on the throw, or the pose animation's `finished` promise.
- line 344 (80 ms quiet after skip): clear on the second animation frame after the board redraw.
- lines 365, 379 (2200 / 2600 ms stun): end on `animationend` of `pft-wob` and on `pf-playing` leaving the root.
- lines 27, 38 (script load timeout, wait for markup): keep; these are real timeouts.

**Opening pieces without a throw.** `sweep(S, first)` skips throws on the first draw. Proposal: when `data-turn` is 1 and the root has `pf-opening`, throw the opening pieces with a short stagger (WAAPI `delay`, about 120 ms apart). Remember the fight in `sessionStorage` so a reload does not replay it. Reduced motion: unchanged (pieces appear).

## Risks
- `pfboardv1.js` sizes rows from the dock height; moving `.pfv-dock` into the stage may leave a gap or change `pfv-docks`. Mitigation above; needs a real run.
- Smaller actors in portrait (gnome about 96 px). The rig scale has a floor of .5 in `mountEngine`; check the rig still reads well.
- A bigger board means bigger upright pieces if they follow cell size; check `pftable_perf.js` frame rates again at 4x and 6x.
- Actors at the front corners can touch the bottom corner cells on wide boards. The gutter variables guard this; test with 5x5.
- Reading actor boxes for the held point costs a layout read per pick. Do it once per pick, not per frame.
- Long creature names and three bars in the one-box card: card must grow down, not sideways; cap name to one line with ellipsis.
- Safari, real touch and a real GPU are still untested (same gap as the plan file).

## Test plan
1. `tests/pftable.sh` and `tests/pftable_perf.js` still pass unchanged (same moves posted, nothing stuck in flight).
2. New box checks in `tests/pftable.js`, at 360x600, 390x664, 844x390, 1280x800, for 3x3, 4x4 and 5x5 boards:
   - cell width at least 44 px on phones for 5x5 (height is limited by the tilt; record it);
   - held piece box does not intersect `.pfc-me`, `.pfc-fname`, `.pf-bars` or `#pfb-board`, and does touch the gnome's box;
   - Played list visible and unclipped when idle at every size; still visible while holding on landscape and desktop;
   - `.pf-opts .btn` and the card's close button at least 44 px high on touch sizes;
   - stage height is the same idle, holding and placed (no jump);
   - no horizontal scroll; gnome box inside the stage.
3. By hand, `pfight_table=admin`: the plan file's checklist (fresh fight to a win and a defeat, pick / Undo / re-pick, Flip, piece card, creature move lost, quick turns, reduced motion), plus opening throws and a reload mid-opening.
4. `pfight_table=0`: none of the table files load; v1 unchanged (compare with the `v1-*` shots).
5. Joshua on a real phone, portrait first, before the setting moves past `admin`.

## Suggested order of work
1. Portrait: stage zones, seat-driven `fit()`, apron with dock, held piece on the hand, 44 px options.
2. Landscape: Played back in the v1 rail, column template, toast.
3. Desktop: property values only.
4. Timers, then opening throws.

---

## Action buttons as pieces

Mockup only, no game code changed: `claude/mockups/table-layout/action-pieces.html` + `action-pieces.css`, art in `action-pieces/` (generator `gen_pieces.py`). Shots: `action-pieces-portrait.png` (B, 390x664, piece held), `action-pieces-portrait-alt.png` (A), `action-pieces-landscape.png` (B, 844x390), `action-pieces-states.png` (360 px rows, every state, option pieces). The context around the row is the current build's screenshot.

### Diagnosis
- Portrait (`pfv1.css` 322 to 326, 443, 583): plain rectangles; emoji for Box, Hint, Flip, Run (`pfight_game.php` line 954: 🧩 💡 ⇅ 🏃).
- Landscape and desktop already chain the buttons as pieces (`pfv1.css` 1199 to 1222, inside the `@media` block at 1168), but that version breaks the identity: rounded corners and round SVG arcs, five unrelated hues (gold, green, blue, purple, pink), a near-black pocket `#1d120a`, labels on dark plates. Each hue says nothing, and End turn is not the loudest piece.
- Portrait and landscape use two unrelated button languages.

### Recommendation: variant B, "tools chain + lone End turn"
- **Box, Undo, Flip, Hint (and Run)** lock into one chain: knob into blank, one shared 2 px seam. They are *felt* pieces (`#4a3426`) with cream piping (`#c9a96e`, the hand pieces' rim colour) and cream labels: ghost weight, as DESIGN.md asks for non-primary buttons.
- **End turn** stands 6 px past the chain's last knob, takes the rest of the row (100 px at 360, 144 at 390), moss `#3f7a37` with the umber outline and a gold running stitch (`#e8a317`). The stitch is the one signature move. Its blank faces the chain's last knob: the last piece to place.
- Why B over A (one chain, End turn in the middle, `action-pieces-portrait-alt.png`): in A, Undo and End turn touch with no gap, and the seated knob zone hands taps to the next piece. A slip ends the turn, and that cannot be undone. B keeps a gap around the one move you can't take back, and puts it at the thumb's end of the row.
- Every piece has the same shape: the chain pieces have a blank on the left and a tab on the right, Box has a flat left, End turn a flat right. So the shape does not depend on which buttons are present (Flip, Hint and Run come and go). No `:first-child` logic and no JS.
- **Option buttons** (`.pf-opts .btn.pf-chipbtn`, built in `pfboardv1.js` `showJoinChips`): 32 px felt pieces with a blank on the left (a socket: "add to"), 44 px hit area through `::after`. They need the 44 px context row from section 1, item 6.
- **Legend and speed chips** (Environment, Thorn, Rain, ?, 1x) stay chips. They show state, and a piece shape would say "press me".
- **Icons**: Box `ico/ico-jigsaw-box.svg`, Hint `ico/ico-bulb.svg` plus the count, Undo `ico/ico-undo.svg`. Flip needs a new icon in the same style (mockup: `action-pieces/ico-flip.svg`, two arrows). On phones Undo and Flip show words only, so End turn stays the widest piece at 360. The landscape rail and desktop show icon and word.

### Shape approach
- Pixel art, 1 art px = 2 CSS px (`--px`): 22 art px high (44 px), stepped 1 px corners, 1 art px outline, a light top row, a 2-row shaded foot. The round knob is the hand pieces' `body` knob (parts48 `socks`), redrawn at this scale.
- Each piece is a CSS `border-image` 9-slice: left cap 20 px (holds the blank), stretch, right cap 6 px (flat) or 20 px (with the 14 px knob). The button box is a plain rectangle, at least 44 px high. The shape is cosmetic and never shrinks the tap target.
- The knob sits inside the box: Chromium clips `border-image-outset` under a CSS `filter`. The next piece overlaps it by 16 px (`margin-left: -16px` on every piece with a blank), so its blank sits exactly over the knob. The blank's rim pixels are the knob's outline pixels, so a seated joint is one line.
- Art files: 24 SVGs of crisp rects (`pc-<l|s>-<felt|moss|off>-<f|h><f|k>.svg`, about 3 to 5 KB each), or the same as data URIs in the stylesheet. Both are allowed by CSP `style-src 'self'`, and so is the existing data-URI approach.

### States
| State | Look |
|---|---|
| default | felt or moss, 2 px warm foot shadow (`drop-shadow(0 2px 0 #140c07)`, follows the knob) |
| hover (pointer only) | `brightness(1.07)` |
| pressed | `translateY(2px)`, no shadow: the piece sinks onto its foot |
| focus-visible | 2 px `#a9d6ea` ring, offset 2, `z-index` over neighbours |
| disabled | same shape, flat dark felt `#35261b`, dim rim `#6b4e36`, text `#9c8a70`, no shadow, no stitch, icon greyed |
| End turn as Pass (`#pf-go.pfv-pass`) | felt (tool) piece, not moss |
| Hint, none left | disabled piece showing 0 |

Reduced motion: the 60 ms press transition is removed. The 2 px drop stays, because it is a state, not an animation.

### Accessibility
- Contrast: cream on felt 9.2:1, `#fff3c8` on moss 4.7:1 (AA for 16 px bold), moss against the felt ground 3.1:1 and piping 7.3:1 (component boundary, 1.4.11). Disabled text is 5:1, still readable.
- Tap targets (measured at 360 and 390): every piece's own area is at least 44x44. Box needs `min-width: 60px`, because Undo's blank covers 16 px of it. The opts' 44 px comes from `::after`.
- Icon-only Box and Hint keep their existing `aria-label`s. The `<img>` icons get `alt=""`. Disabled state still uses the `disabled` attribute, so it is not shown by colour alone.

### Files and selectors to change
- `game/includes/pfight_game.php` line 954: replace the emoji with `<img class="ico" src=… alt="">` (box, bulb, flip, run). No shape classes are needed if the CSS keys on ids.
- `game/assets/pfv1.css`
  - Portrait `.pf-v1 .pf-buttons` (322 to 326), `.pf-v1.pfv-fit .pf-buttons .btn` (443, 444), `.pf-v1 .pf-buttons .pfv-hintb` (583: drop the 16 px radius and `align-self`), `#pf-go.pfv-pass` (533).
  - Replace the landscape and desktop chain at 1199 to 1222 (data-URI pictures, `::before` plates, `::after` hit areas) with the same piece rules. Landscape becomes two rows: the chain on top, End turn across the rail under it.
  - New: `.pf-v1 .pf-buttons :is(.pf-box, #pf-undo, #pf-flip, #pf-hint, .pf-runf .btn, #pf-go)` piece rules; `order` Box 1, Undo 2, Flip 3, Hint 4, Run 5, End turn 9.
- `game/assets/pfv1.css` or `pftable.css`: `.pf-opts .pf-chipbtn` as 32 px socket pieces in the 44 px context row.
- `game/assets/img/pfight/btn/` (new): the 24 SVGs and `ico-flip.svg`; build script in `tools/` (the mockup's `gen_pieces.py`).
- `pfboardv1.js`: no change. It already toggles `disabled`, `pfv-pass` and the hint count.

### Risks
- `--pfv-btn` is 48 px on some sizes (`pfboardv1.js` line 848). The art is 44 px, so it needs a 24-art-px set or a centred 44 px piece in a 48 px row. Don't stretch it vertically.
- Long labels: "Confirm start" (first turn) is about 100 px. That fits only because Flip and Hint are absent at the start; check it. Run adds about 50 px: at 360 with Run, End turn drops to about 55 px, so Run must move (to the landscape second row, or behind Box).
- Up to 6 option buttons, with longer "next to X ←" labels: more than 3 at 360 need a second 44 px row or a fold. The context row must not change height mid-turn.
- Text zoom: the piece height is fixed at 44 px and labels don't wrap. At 200% zoom the row overflows; let it wrap into two rows (`flex-wrap`) and accept a dangling knob.
- Hit testing: a seated knob belongs to the next piece. That is harmless inside the tools chain, and it is the reason End turn sits apart.
- Light theme: the fight ground stays dark felt, so the pieces are the same in both themes. Check that this is true on desktop.
- Not tested: Safari and Firefox rendering of SVG `border-image` with `fill` and `crispEdges`, and real fingers.
