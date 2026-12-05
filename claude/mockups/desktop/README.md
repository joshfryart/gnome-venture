# Desktop puzzle fight (table look): three layout mockups (2026-12-05)

Static mockups only. No game code changed. Open `index.html` (table, live viewer, shots) or `a.html` / `b.html` / `c.html` at a desktop window size.
URL options: `?c=owl|boar|snail` (creature) `&b=5|4` (board) `&h=5|8` (hand) `&s=idle|held|planned`, or as a hash `#owl-5-8-held`.
Pieces, hand, gnome, creatures: real art, read out of a live 2.9.99 fight (new rules, `pfight_table = admin`, 1920x1080). Pictures: `shots/` (1x).
The fight box is the window less the 32 px site bar (what the wander fight gets today). The fit to the Trail map, the stage setting, the pre-fight screen, the intro and result cards is step 2, after a pick.

Rules shown (`claude/table-ui-rules.md`, new fights): one Yield bar + its guard; your health + guard; `R3 · You` step and chain dots; one piece a turn, Pass when nothing is placed, End turn when planned; Undo; Flip; Hint with count; Run; no set-aside; the creature's aim with its total and the aimed cell; its class rule (`Two turns`); the environment's next pieces with life pips; Played list; piece card with a 44 px close; hint line / plan lines; status chip (`−1 draw`), tool wear chip; puzzle box, help, speed.

## A: versus bar (`a.html`)
- Table look kept: gnome left, creature right, beside the board, feet on one line. Throws stay as built.
- Top bar 52 px: you (health, guard, chips) | round + chain | creature (rule, Yield, guard, name).
- Left gutter over the gnome: Played list. Right gutter over the creature: environment next, its next move.
- Front strip: piece card + box / help / speed | hand | Flip, Hint, Run / Undo, End turn.
- Held piece: at the gnome's hand, .7 size.

## B: two flanks (`b.html`)
- The landscape phone's layout (2.9.97) at desktop size. Middle = board, hand under it. Actors are portraits.
- Left flank: round + chain, hint / plan, gnome + health + guard + chips, Played list, piece card, box / help / speed.
- Right flank: creature + name + Yield + guard + rule, its next move, environment next, Flip, Hint, Run / Undo, End turn.
- Held piece: stays at its hand tile (as on the phone).

## C: stage above (`c.html`)
- Gnome and creature face each other on a stage band over the board (23% of the window's height); your bars left of the gnome, the creature's bars and next move right of it; round, chain and hint between them.
- Left column: Played list (whole height), box / help / speed. Right column: environment next, piece card, buttons. Hand under the board.
- Held piece: at the gnome's hand.

## Measured (Chromium, device scale 1; board = the felt's cells, width x height in px)
| Window | Game now 5x5 / 4x4 | A 5x5 / 4x4 | B 5x5 / 4x4 | C 5x5 / 4x4 |
|---|---|---|---|---|
| 1280x800 | 441x297 (both) | 685x455 / 588x388 | 630x415 / 588x388 | 575x380 / 564x372 |
| 1440x900 | 528x355 (both) | 815x540 / 660x436 | 710x470 / 660x436 | 665x440 / 652x432 |
| 1920x1080 | 696x468 (both) | 1000x660 / 800x528 | 1000x660 / 800x528 | 815x540 / 800x528 |

| | A | B | C |
|---|---|---|---|
| Actors, owl (1280 / 1440 / 1920) | 200 / 225 / 260 | 152 / 171 / 205 | 154 / 177 / 218 |
| Actors, boar (wide) | 146 / 174 / 240 (both shrink: the gutter) | as owl | as owl |
| Hand tile, 5 pieces | 110x98 / 123x110 / 165x147 | same | same |
| Hand tile, 8 pieces | 73x65 / 84x75 / 143x128 | 80x71 / 91x81 / 136x121 | 80x71 / 91x81 / 138x123 |
| End turn / Pass | 201x44 / 225x44 / 225x44 | 181x44 / 210x44 / 251x44 | 171x44 / 199x44 / 236x44 |
| Played rows in view, 1280x800 | 10 | 6 | 14 |

The cell is capped at 11.5% of the window's width (200 px at most); a hand piece at 8.6% (168 px at most).

Checked by script (not in the repo) at 1280x800, 1440x900, 1920x1080, 1024x768, 1000x600 x 3 creatures x 5x5 / 4x4 x hand 5 / 8 x idle / held / planned = 180 cases a mockup, 540 in all, 0 failed: no scroll, every tap 44 px and not covered (hit-tested), no text under 11 px, no text cut or off screen, no block over another, nothing over the board or a piece (tabs included), board centred in the window (1 px), every hand piece whole, gnome and creature one height.

## Trade-offs
- A: biggest board (+55% wide at 1280x800 against now) and biggest actors; reads as the table. A wide creature makes both actors smaller. The hand shares its strip: 8 pieces are 73 px at 1280.
- B: one form on phone and desktop; nothing ever shrinks for a creature's shape. The actors leave the table: throws start from the portraits (the 2.9.97 flank code path).
- C: the creature has the room it needs, the scene reads as a face-off, the left column is all Played list. Board about 16% narrower than A at 1280x800. Throws need new start points (from above).

## Not in the mockups
Rewind note, result card, pre-fight screen, intro card, the creature's turn (replay), turn banner, a 3x3 board, a long creature name, old-rule (2.6.94) fights, the Trail map box, `pfight_stage`. UI text stays 13 to 17 px at 1920x1080 (not scaled up). Chromium only.
