# Pass 3: consistency, scene and props, readability (model: `opus`)

You get: `FAMILY`, `BATCH`, `DESIGNS`, `IN` (pass 2 dir), `OUT`.

## Read first
- `IN/sheet.png` and the sheets of already finished batches in `art-restyle/<FAMILY>/final/`.
- `docs/ART-RESTYLE-PLAN.md` sections 5 and 6.

## Do
1. Lineup: put this batch beside finished ones. Fix scale, outline weight, light angle, ramp drift and eye size so the family reads as one set.
2. Scene and props: ground shadows, held props, backdrop discs, scene fit (a sprite over a `here-*` scene, an item on light and dark UI).
3. Readability: view at 100, 50 and 25% on grey and dark. Fix what fails. Check the black silhouette at 32 px (16 px for icons).
4. Derived files: render every game file in `files` (views, tiers, strips, cards, minis) from the design. Stage them in `art-restyle/<FAMILY>/final/<relative game path>`.
5. Run `python3 tools/restyle/qa.py OUT --dupes --sil` and `python3 tools/restyle/install.py <FAMILY> --check`.
6. Write `OUT/sheet.png` and `OUT/report.md` (one line per id: pass or the fail).

## Do not
- Redesign. Install into `game/`. Change canvas, names or frame layout.

## Accept when
- `install.py --check`: 0 size or name mismatches for this batch.
- `qa.py`: 0 fails; no duplicate pairs.
- Every id passes the 25% read or is listed in `failed`.

## Return
`{batch, done: [ids], failed: [{id, reason}], failRate, notes}`
