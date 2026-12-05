# Landscape phone puzzle fight: two layout mockups (2026-12-05)

Static mockups only. No game code changed. Open `a.html` / `b.html` in a browser (phone landscape size). URL options: `?s=idle|held|planned` and `&c=owl|snail` (owl = 5x5, snail = 3x3).
Pieces, gnome, creature, action pieces: real art, read out of a live 2.9.96 fight (new rules). Pictures: `shots/` (2x).

Rules shown (claude/table-ui-rules.md, new fights): one Yield bar + its guard; your health + guard; `R3 · You` step and chain dots; one piece a turn, Pass when nothing is placed, End turn when planned; Undo; Flip; Hint with count; Run; no set-aside; the creature's aim with its total; its class rule (`Two turns`); the environment's next pieces with life pips; Played list (tap = rewind); piece card with a 44 px close; hint line / two-line plan; status chip (`−1 draw`), tool wear chip; help, speed, puzzle box.

## A: versus bar (`a.html`)
- Top bar, 46 px: you (health, guard, status, tool wear) | round + chain (tap = what happens in a round) | creature (name, lv / temper / hand, guard, Yield) | box, help, speed.
- Left rail, 74 px: hand, one column, full height.
- Stage: gnome left, creature right, board centred. Over the gnome: the environment's next pieces. Over the creature: its rule and its aim bubble. Under the board: hint / plan, two lines' room.
- Right rail: its next move | Played list (the piece card takes this slot while a piece is held) | Flip, Hint, Run | Undo, End turn.

## B: two flanks, hand under the board (`b.html`)
- No top bar, no actors beside the board. The middle is only the board with the hand in a row under it.
- Left flank (yours): round + chain, hint / plan (three lines' room), gnome + health + guard, status / wear chips, Played list (card takes its slot), box / help / speed.
- Right flank (the creature and the turn): creature picture, name, Yield, guard | its next move | environment next + its rule | Flip, Hint, Run | Undo, End turn.

## Measured (Chromium, 5x5 board width x height in px)
| Window | Game now (2.9.96) | A | B |
|---|---|---|---|
| 844x390 | 270x182 | 345x235 | 390x265 |
| 740x360 | 212x143 | 290x195 | 320x215 |
| 780x304 (phone with the browser bar showing) | not measured | 245x165 | 270x180 |

Played rows fully visible (idle): A 4 / 3 / 2, B 4 / 2 / 2. Hand piece: A 64x60 (64x48 at 304 high), B 66x58 (66x50).
Checked by script at 844x390, 780x360, 740x360, 780x304, 915x412 x idle / held / planned / 3x3: no scroll, every tap 44 px (hit-tested), no text under 11 px, no text cut or outside its box, no block over another, nothing off screen. 40 cases each, all pass.

## Trade-offs
- A keeps the table look (gnome and creature stand at the board, throws stay as built). Board about 28% wider than now.
- B has the biggest board (about 44% wider than now) and the hand right under it, but the actors become portraits: the throw animations would need new start points.
- At 304 px high both keep everything; B drops the gnome's name line, hides the hint while a piece is held (the card says it) and shows the card's title only once the piece is planned (the plan line says what it does).

## Not in the mockups
Rewind note, result card, creature's turn (replay), a hand of 6 to 8 pieces, a long creature name, old-rule (2.6.94) fights. Not seen on a real phone.
