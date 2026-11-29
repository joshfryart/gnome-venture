# Pass 1: form + light (model: `opus`)

You get: `FAMILY`, `BATCH`, `DESIGNS`, `IN` (pass 0 dir), `OUT`.

## Read first
- `IN/<id>.spec.md`, `IN/sheet.png`.
- Kit in `tools/restyle/gvkit.py`: `shaded_sphere`, `shaded_cone`, `shaded_cylinder`, `shaded_tube`, `pillow_n`, `shade_field`, `self_shadow`, `ground_shadow`, `rim_light`, `point_light`.
- Proof to match: `art-creator-guide-v2/pass1-volume`, `pass2-light`, `creatures/pass1-form-light`.

## Do
1. Re-cut the silhouette where the draft is weak. Chunky heads, slim objects.
2. Replace every flat part with a kit volume. Snap to 5-6 tones per material (4 for small scene parts).
3. Light: key from the upper-left; clear terminator; bounce on the shade side; AO where parts meet; contact shadow under overlapping parts; ground shadow only for things that stand.
4. Mark emissive parts (`emit_mask`). Do not light from them yet.
5. 1 px ink outline `#2b1c26`, outside only.
6. Render `OUT/<id>.png` and `OUT/sheet.png` at 100/50/25%.

## Do not
- Add texture, faces or small detail. Change canvas or names. Use dither, gradients or semi-transparent pixels.

## Accept when
- Each part reads as a solid from the sheet at 50%.
- Light direction is the same on every design in the batch.
- `python3 tools/restyle/qa.py OUT` reports 0 fails (size, hard pixels, tone count, outline).
- More than 8% of pixels differ from pass 0.

## Return
`{batch, done: [ids], failed: [{id, reason}], notes}`
