# Start prompt: desktop layout for the puzzle combat table look

Copy everything below the line into a new AI session (Fable as orchestrator). Hand back when done.

---

Repo `joshfryart/gnome-venture` (PHP 8.1 + vanilla JS; CSP: no inline styles, scripts or handlers). Work on your own new branch from `main`. Josh wants short, exact, direct answers. Never put a model name in commits, PRs or code.

## Goal
Give the puzzle fight's **table look** (setting `pfight_table`: 0 / admin / 1) a proper **desktop layout**, the same way the landscape phone got its "two flanks" layout in 2.9.97. Desktop = `(min-width: 1000px) and (min-height: 600px)`. A first desktop layout exists (see "What exists"); Josh has not approved it. Treat it as the starting point, not as the answer.

It must work in BOTH places a fight happens:
1. Wandering off trail (the wander scroll / encounter screens).
2. From the adventure map while travelling (Trail map fights; with and without the stage setting `pfight_stage`).

## The pathway (same as landscape phone; do the steps in this order)
1. **Mockups first.** Build 3 static HTML mockups (A, B, C) of the desktop fight in `claude/mockups/desktop/` (`a.html`, `b.html`, `c.html`), real art and real piece sprites, real sizes, at 1280x800, 1440x900 and 1920x1080, each with a 4x4 and a 5x5 board, a hand of 5 and of 8 pieces, a small, a medium and a large creature. Publish them so Josh can look. **Stop and wait for Josh to pick one.** Do not wire anything before he picks.
2. **Fit check before wiring (workflow).** For the picked mockup, check it will fit the real site: the page header, the dock, the wander scroll, the Trail map, the stage on and off, the result card, the pre-fight "Face-off" screen, the intro card. Measure in a real Chromium, list every collision with numbers, fix the design on paper first.
3. **Wire it in** to `game/assets/pftable.css` and `game/assets/pftable.js`, for the test server.
4. **Animation check (workflow).** Trace a few turns frame by frame (table on and off; normal and 4x slower CPU) as was done for 2.9.98: every animation fires at its step, for its length, none missing, no piece hidden and shown again, order of play as the fight's own replay.
5. **Release**: version bump, `CHANGELOG.md` entry with measured sizes, slim update zip (`bash tests/build_update.sh <new> <two releases back> "$PWD/releases"`; `git add -f` the zip), `claude/todo.md` and `claude/plan-puzzle-table.md` updated. Send Josh the zip. PR only when Josh asks.

## Workflows
Josh asked for workflows with Fable orchestrating and the other models used as Fable sees fit (Haiku for mechanical measuring and trace reading, Sonnet for building and per-case review, Opus for design judgement and adversarial checks). Use a workflow for step 2 and step 4 at least. Verify every finding against the real page before acting on it; findings come back in a confident voice whether right or wrong.

## What exists (read first, do not rebuild)
- `claude/plan-puzzle-table.md`: how the table look works; sections "Desktop layout", "Hardening pass", "Landscape phone two flanks layout (2.9.97)", "Replay animations follow the fight's steps (2.9.98)", "Not done / known".
- `claude/table-ui-rules.md`, `claude/table-ui-final.md`, `claude/proposal-table-layout.md` (section 3 = desktop), `claude/puzzle-combat-timings.md`.
- `claude/mockups/landscape-phone/` (mockups A-C; Josh picked B): the form the desktop mockups should take.
- `game/assets/pftable.js` (`fit()`, `heldPt`, `foePt`, `stepWatch`, `slam`, `syncPieces`, `mirrorFx`, `build`) and `game/assets/pftable.css`. The current desktop rules start at `@media (min-width: 1000px) and (min-height: 600px)`. The flank block sits between `/* >>> flanks (landscape phone, mockup B) */` and `/* <<< flanks */`; a layout flag goes to the JS through a CSS variable (`--pft-flank: 1` → `S.flank`). Do the same for desktop if the JS must know.
- Tests: `tests/pftable.sh`, `tests/pf_tapskip.sh`, `tests/pftable_layout.sh` (sizes 844x390, 780x304, 1280x800, 390x664). Extend `tests/pftable_layout.js` for the new desktop layout (add 1440x900 and 1920x1080).

## Hard rules
- **Do not edit `game/assets/pfboardv1.js` or `game/assets/pfv1.css`.** They are hand-patched. If the layout truly needs a change there, stop and ask Josh, saying exactly what and why. `tools/build_pfboardv1.py` must keep rebuilding `pfboardv1.js` byte for byte (`tests/pbox_v1.sh` checks it).
- Every rule lives under `.pf-table`; with `pfight_table` = 0 the fight is exactly as before.
- The phone layouts (portrait, landscape rails, two flanks) must measure the same before and after, box for box. Prove it with `tests/pftable_layout.sh`.
- Board centred; actors one height on one ground line; no layout shift on pick / place; taps at least 44 px; nothing over the board or a piece; hand pieces whole, never cut; the held piece visible.
- No inline styles. No new settings unless Josh asks.
- Never skip, disable or loosen a test to get green. Do not add suites to `RETRY_SUITES` in `.github/workflows/ci.yml` without telling Josh.

## Known open items that touch this (from 2.9.98 / 2.9.99)
- Creature piece's number can show up to 0.4 s before the piece lands (reveal and score share one timer in `pfboardv1.js`); a replay can start before the table is built on a slow device; animation lengths do not scale with replay speed (1x / 1.25x / 2x); a struck piece shows the fire pulse; "undefined" text in quick-aim. All need `pfboardv1.js`: Josh's call.
- Desktop 4x4: gnome / creature height gap up to 5 px (art padding).
- The turn banner crosses the board for 1.4 s.
- Not covered by any trace: win / defeat mid-chain, a real lost turn, Undo / Flip / Pass, 2x speed, Safari.

## Hand back
Short and exact: which mockup was picked, measured sizes per window (board, actors, hand tile, buttons), what was checked and how, what is not done, files changed, the zip.
