#!/usr/bin/env python3
"""Build the pixel-art piece frames for the puzzle-fight action buttons (table look, assets/pftable.css).

One art pixel (u) = 2 CSS px (DESIGN.md --px). Output: SVG files of crisp rects, used as CSS border-image
9-slices (left cap | stretch | right cap with the knob). Usage: python3 tools/gen_pf_btn_pieces.py game/assets/img/pfight/btn
First drawn for the mockup claude/mockups/table-layout/action-pieces.html (proposal-table-layout.md, "Action buttons as pieces").
"""
import os, sys

OUT = sys.argv[1]
os.makedirs(OUT, exist_ok=True)

INK = '#2a1a10'
SCHEMES = {
    #        fill       light      shade      outline
    'felt':  ('#4a3426', '#5e4532', '#35251a', '#c9a96e'),   # tools: felt with cream piping (the hand pieces' RIM_ME)
    'moss':  ('#3f7a37', '#5e9a4c', '#2f5a2a', INK),         # primary: moss, umber outline, gold stitch in CSS
    'off':   ('#35261b', '#35261b', '#35261b', '#6b4e36'),   # disabled: flat, dim rim, no depth
}
# round knob, cols relative to the seam column (0), rows relative to a 22-row piece
KNOB = [
    (6,  '...OOO..'),
    (7,  '..OLLLO.'),
    (8,  'OOFFFFFO'),
    (9,  'FFFFFFFO'),
    (10, 'FFFFFFFO'),
    (11, 'FFFFFFFO'),
    (12, 'FFFFFFFO'),
    (13, 'OOFFFFFO'),
    (14, '..OSSSO.'),
    (15, '...OOO..'),
]
LC, MID, RC, K = 10, 2, 3, 7
SIZES = {'l': 22, 's': 16}   # 44 px and 32 px tall


def piece(h, left, right):
    """Return dict (x,y)->role for one piece. left: f|h, right: f|k."""
    shift = (h - 22) // 2
    B = LC + MID + RC
    W = B + (K if right == 'k' else 0)
    g = {}
    for y in range(h):
        for x in range(B):
            if (x in (0, B - 1)) and (y in (0, h - 1)):
                continue                      # stepped (notched) corner
            if x in (0, B - 1) or y in (0, h - 1):
                g[(x, y)] = 'O'
            elif y == 1:
                g[(x, y)] = 'L'
            elif y >= h - 3:
                g[(x, y)] = 'S'
            else:
                g[(x, y)] = 'F'
    for (r, row) in KNOB:
        y = r + shift
        for c, ch in enumerate(row):
            if ch == '.':
                continue
            if right == 'k':
                g[(B - 1 + c, y)] = ch
            if left == 'h':
                # the blank: knob fill is cut away, knob outline becomes this piece's rim
                if ch == 'O':
                    g[(c, y)] = 'O'
                else:
                    g.pop((c, y), None)
    return g, W


def svg(g, W, h, scheme):
    fill, light, shade, line = SCHEMES[scheme]
    col = {'O': line, 'F': fill, 'L': light, 'S': shade}
    rects = []
    for y in range(h):
        x = 0
        while x < W:
            r = g.get((x, y))
            if r is None:
                x += 1
                continue
            x2 = x
            while x2 + 1 < W and g.get((x2 + 1, y)) == r:
                x2 += 1
            rects.append(f'<rect x="{x}" y="{y}" width="{x2 - x + 1}" height="1" fill="{col[r]}"/>')
            x = x2 + 1
    return (f'<svg xmlns="http://www.w3.org/2000/svg" width="{W * 2}" height="{h * 2}" '
            f'viewBox="0 0 {W} {h}" shape-rendering="crispEdges">' + ''.join(rects) + '</svg>\n')


for sz, h in SIZES.items():
    for scheme in SCHEMES:
        for left in 'fh':
            for right in 'fk':
                g, W = piece(h, left, right)
                name = f'pc-{sz}-{scheme}-{left}{right}.svg'
                with open(os.path.join(OUT, name), 'w') as f:
                    f.write(svg(g, W, h, scheme))
print('ok', len(os.listdir(OUT)))
