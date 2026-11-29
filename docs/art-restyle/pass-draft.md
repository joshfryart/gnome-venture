# Pass 0: draft (model: `sonnet`)

You get: `FAMILY`, `BATCH`, `DESIGNS` (json list of `{id, canvas, files, hint}`), `OUT`.

## Read first
- `aseprite-source/art-style-guide-v3.md` sections 3-5.
- `docs/ART-RESTYLE-PLAN.md` section 1.
- `tools/restyle/gvkit.py` function list (do not rewrite kit code).
- The current game file of each design under `game/assets/img/` (view it; keep subject, pose and framing).

## Do
1. For each design write one spec line in `OUT/<id>.spec.md`: subject, 3-5 volumes (sphere, cone, cylinder, tube, pillow), materials, ramp per material, emissive parts, `quirk:`.
2. Add the design to `tools/restyle/<FAMILY>.py` as a function `draw_<id>(t)` that builds flat-colour parts from kit masks at the exact canvas size. No shading yet.
3. Render `OUT/<id>.png` and `OUT/sheet.png` (old beside new, plus black silhouette at 32 px).

## Do not
- Shade, texture or polish. Change canvas, file name, frame count or cell width. Copy one design's shapes to another.

## Accept when
- Every id has a spec, a function and a PNG at the manifest canvas size.
- The silhouette at 32 px matches the old file's subject.
- `python3 tools/restyle/qa.py OUT --size-only` reports 0 fails.

## Return
`{batch, done: [ids], failed: [{id, reason}], notes}`
