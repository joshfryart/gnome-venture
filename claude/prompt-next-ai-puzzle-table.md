# Prompt for the next AI: puzzle table fight look (Gnome Venture)

Repo `joshfryart/gnome-venture`, PHP 8.1 + vanilla JS, no framework. CSP `style-src 'self'` (no inline styles). Main = 2.9.96 (PR 123). Owner: Josh, short replies, wants exact descriptions. Read `claude/table-ui-final.md`, `claude/plan-puzzle-table.md`, `claude/table-ui-rules.md` first.

## What it is
Opt-in "puzzle table" look for puzzle fights (setting `pfight_table`: 0 off, `admin`, 1). Files: `game/assets/pftable.js`, `pftable.css` (table layer), `pfboardv1.js` + `pfv1.css` (v1 fight, hand-patched: NEVER rerun its builder), `pfstage.js/.css` (Trail fight in a dialog, setting `pfight_stage`), `dock.css` (Trail page). Three layouts: portrait phone, landscape phone ("rails": media `(orientation: landscape) and (max-height: 599px) and (min-width: 560px)`), desktop (1000x600+, "three-up"). Table CSS is keyed on ids (`#pfight`, `#pf-go`...).

Tests (headless Chromium, SQLite): `tests/pftable.sh` (`PBOX_RULES=new` for new-rule fights), `tests/pftable_layout.sh` (env VIEWS, SIZES, SLUGS, SHOT=dir keeps pictures), `tests/pf_tapskip.sh`, `tests/pfv1_endturn.js` (2.6.79 End turn regression, NOT table-aware). Release: bump `APP_VERSION` in `game/includes/bootstrap.php`, `CHANGELOG.md` entry, `bash tests/build_update.sh X 2.9.89 $PWD/releases slim`, commit zip and `tests/manifests/X.txt`.

## Done this session (2.9.91 to 2.9.96, all on main)
- 2.9.91 flat pieces on the tilted board (throw kept), layout pass.
- 2.9.92 landscape-phone Trail fight (`pfight_stage`) fills the window (`pfstage.js` `visBox`, `railsMq`).
- 2.9.93 and 2.9.95 End turn flash: hide the fight's children until `pft-built`; the frozen ghost copy (`ghostSnap`/`ghostShow` in `pfboardv1.js`) now keeps ids when the table is built, and stays until `pft-built`.
- 2.9.94 Trail map bigger on a landscape phone (`dock.css`, pinned strip).
- 2.9.96 Played list (left half) and turn chips / aim (right half) share the "sky" above the board (`placeSky` in `pftable.js`; portrait up to 170 px, landscape reserves 50 px by `--pft-rise: 74px`).

## What did NOT work / is unverified (start here)
1. **End turn / first-move "screen changes then goes back" is NOT confirmed fixed.** Josh reported it three times. My fixes reduced the plain-layout flash from about 8 frames to 1-2 in a CDP screencast, but some frames looked odd (dark page, text "the path / Heybrook", half-width frames); I never proved they were capture artefacts. Never tested the "Confirm start" (first move) path at all. Only forms with `do` = `pfb_play`, `pfb_pass`, `pfb_flip`, `pf_redraw` get a ghost. `pfv1_endturn.js` does not cover table mode. Next step: record a real screencast of both paths on table mode and diff frame layouts; check that the sky block, `pft-sky-on` and `--pft-skyt/h` are not set late (the sky only appears after the first `fit()`, so it may itself flash).
2. **2.9.96 "history above board" was a guess.** Josh said: "history above the board, the other half is the text about upcoming actions"; he pointed at the old mockup `claude/mockups/table-layout/proposed-history-above-board.png` (left: Played list, right: Environment etc.). I put Played list left and turn chips/aim right, NOT the Environment legend. Unconfirmed that this is what he wants; he has not seen 2.9.96 yet. Landscape list shows only 1-2 rows and the board shrank about 20%. Ask for a screenshot of the target.
3. **No real device testing at all** (phone, Safari, Firefox, safe-area insets, 200% zoom). Josh tests on a Samsung phone in Chrome.
4. `tests/pftable_perf.js` in table mode fails (a lit-spot tap does not plan the piece); it fails on older commits too. Could be a real touch bug on iPhone emulation. Unsolved.
5. `tests/pfstage.sh` fails in this container with or without my changes (browser timeout).
6. Old-rule test seeds show two Yield bars; new-rule fights show one. Tests default to old rules unless `PBOX_RULES=new`.
7. Open, undecided: 5 px desktop actor height gap; 5x5 board is only about 105 px wide at 320x568; phone info-over-actors.

## Rules that bit me
- Clones with ids stripped lose all table CSS (the root cause of the End turn flash).
- `rel()` returns centres; flat pieces use `cy: r.y`.
- The layout test reads actors with everything else hidden; new overlays must be added to its hide list (`.pft-sky`, `.pfv-row` already are).
- Do not write inline styles or inline scripts (CSP).
- Stop hook demands commit + push; WIP commits to the dev branch are fine. Do not open a PR unless asked.
