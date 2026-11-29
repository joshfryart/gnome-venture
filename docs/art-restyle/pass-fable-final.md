# Pass 4: final texture and polish (model: `fable`)

Use only for: rigs, archetypes, generators, portraits, hero scenes, material kit functions. Not for per-file polish of generated outputs.

You get: `FAMILY`, `BATCH`, `DESIGNS`, `IN` (pass 3 dir), `OUT`.

## Read first
- `IN/sheet.png`, `IN/report.md`.
- Proof to match or beat: `art-creator-guide-v2/final`, `pass6-texture`, `creatures/final`.

## Do
1. Find the weakest area of each design from the sheet. Fix that first.
2. Texture polish: make weave, grain, fuzz and wax follow the form; keep light bands intact; remove stray pixels and banding.
3. Light polish: tune terminator, bounce, AO and glow-spill colour. One clear specular per object.
4. If the fix belongs in the kit or generator, change it there so every derived file gains. Re-render all derived files.
5. Stage finals in `art-restyle/<FAMILY>/final/<relative game path>`; write `.aseprite` to `aseprite-source/restyle/<FAMILY>/` with the Aseprite CLI (`APPIMAGE_EXTRACT_AND_RUN=1`).
6. Re-run `qa.py` and `install.py <FAMILY> --check`. Write `OUT/sheet.png` (pass 3 beside final).

## Do not
- Change silhouette, pose, colours of record, canvas, names or frame layout. Start over. Spend effort on designs that already pass.

## Accept when
- Sheet shows a visible gain at 100% and no loss at 25%.
- `qa.py` and `install.py --check`: 0 fails.
- Every final PNG has a matching `.aseprite`.

## Return
`{batch, done: [ids], failed: [{id, reason}], kitChanges: [text], notes}`
