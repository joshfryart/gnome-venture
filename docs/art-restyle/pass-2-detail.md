# Pass 2: detail, faces, materials (model: `opus`)

You get: `FAMILY`, `BATCH`, `DESIGNS`, `IN` (pass 1 dir), `OUT`.

## Read first
- `IN/sheet.png`, the spec lines.
- Kit: face + hand (`eye_pair`, `brow`, `mouth`, `nose`, `cheeks`, `hand`, ears, `beard_clumps`), texture (`grain`, `overlay`, `p_weave`, `fuzz`), light rig (`point_light`, `tint`), motion (`breath`, `hover`, `flap`, `lid`).
- Proof: `art-creator-guide-v2/pass4-faces`, `pass6-texture`, `creatures/pass2-life-menace`.

## Do, by family
| Family | Focus |
|---|---|
| Sprites, acts | Small eye (2x3 ink pill + glint), nose, hands; idle 2 and walk 4 keys; same frame layout as the game strip |
| Portraits | Locked eye (5x5 cream disc, 3x3 pupil, glint), designed nose, hair or fur clumps, cloth folds, backdrop disc, one prop |
| Creatures, pals | Eyes and mouth with character, species tell, glow from emissive parts |
| Wear, items | Material first: weave, leather, wood grain, metal bevel, wax bloom; one specular |
| Scenes | Depth planes, hero landmarks, small vignettes, fog by depth |

Then for all:
1. Textures follow the form: index patterns in the part's own space; each mark is a 1-tone step on the current band.
2. Coloured glow-spill from emissive parts onto near surfaces (`point_light`), after textures.
3. Add the one quirk from the spec.
4. Render `OUT/<id>.png`, strips where the game file is a strip, `OUT/sheet.png`.

## Do not
- Flatten the pass 1 bands. Reuse one face or pattern across designs. Change canvas or names.

## Accept when
- Face reads at 50%; material is nameable from the sheet at 100%.
- No two designs in the batch share a face or texture layout.
- `python3 tools/restyle/qa.py OUT` reports 0 fails.

## Return
`{batch, done: [ids], failed: [{id, reason}], notes}`
