# Review gate (model: `fable`; optional mid-pipeline review: `opus`)

One gate per family batch (25-150 designs). Never per asset.

You get: `FAMILY`, `IDS`, `SHEETS` (list of `sheet.png` paths), `REPORTS`.

## Do
1. Read only the contact sheets and reports. Do not open single files unless a sheet is unclear.
2. Score each design 1-5 on: silhouette at 32 px, volume and light, material, face (if any), family fit, read at 25%.
3. Mark `redo` when any score is 2 or less, or the design looks like a recolour of another.
4. Give one short fix line per redo. Name the pass that should fix it (`1`, `2` or `3`).
5. List family-wide faults once (for example "all boots too dark"), with the kit or generator function to change.

## Do not
- Edit art or code. Ask for more than one redo round.

## Accept (family passes) when
- Redo list is under 10% of designs and no family-wide fault is open.

## Return
`{family, pass: bool, redo: [{id, fromPass, fix}], familyFaults: [text], notes}`
