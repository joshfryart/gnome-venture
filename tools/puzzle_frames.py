#!/usr/bin/env python3
"""Draws the jigsaw frames of the text boxes (game/assets/pz/*.svg), used by assets/puzzle5.css as border-image.
The tabs sit in the four corner slices, so a frame can take any size without bending them.
  piece-*, pic-*  a big box:  196 x 196, slice 78, 22 px of room outside for the tabs
  row-*  a low box or button: 164 x 82, slice 30 66, 14 px of room outside
Run: python3 tools/puzzle_frames.py"""
import os
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'game', 'assets', 'pz')
# name: face, light edge, ink (outline), thickness of the card below
TINT = {'cream': ('#fbeecb', '#fffaf0', '#4a2c14', '#b98a4e'), 'green': ('#4f9a3c', '#8fd06f', '#1c4219', '#2c6424'), 'red': ('#f7cdb8', '#ffe9dd', '#7a2413', '#c0603f'),
        'mint': ('#dcefc2', '#f6ffe6', '#24511d', '#7fae5c'), 'gold': ('#f6c651', '#ffe9a6', '#5c3a08', '#b97f17'), 'blue': ('#d3e6f5', '#f4fbff', '#1f3f5c', '#7ba3c2')}
KNOB = [((-5, 0), (-3.2, 2.2), (-4.6, 5)), ((-9.5, 9.5), (-6.5, 14), (0, 14)), ((6.5, 14), (9.5, 9.5), (4.6, 5)), ((3.2, 2.2), (5, 0), (10, 0))]

def path(x0, y0, x1, y1, r, k, s):
    """k = {'t','r','b','l': [(place along the side, +1 tab / -1 hole)]}; places count clockwise from the start of the side."""
    d = [f'M{x0 + r},{y0}']
    sides = [('t', (x0, y0), (1, 0), (0, -1), x1 - x0), ('r', (x1, y0), (0, 1), (1, 0), y1 - y0), ('b', (x1, y1), (-1, 0), (0, 1), x1 - x0), ('l', (x0, y1), (0, -1), (-1, 0), y1 - y0)]
    for i, (n, o, t, m, ln) in enumerate(sides):
        for c, way in k.get(n, []):
            f = lambda a, b: f'{round(o[0] + t[0] * (c + a * s) + m[0] * b * s * way, 2)},{round(o[1] + t[1] * (c + a * s) + m[1] * b * s * way, 2)}'
            d.append('L' + f(-10, 0)); d += ['C' + ' '.join(f(*p) for p in seg) for seg in KNOB]
        e = (o[0] + t[0] * (ln - r), o[1] + t[1] * (ln - r)); q = (o[0] + t[0] * ln, o[1] + t[1] * ln); t2 = sides[(i + 1) % 4][2]
        d.append(f'L{e[0]},{e[1]}Q{q[0]},{q[1]} {q[0] + t2[0] * r},{q[1] + t2[1] * r}')
    return ''.join(d) + 'Z'

def svg(name, w, h, p, r, k, s, deep):
    for tint, (face, light, ink, card) in TINT.items():
        a = path(p, p, w - p, h - p - deep, r, k, s)
        body = (f'<path d="{a}" transform="translate(0 {deep})" fill="{card}" stroke="{ink}" stroke-width="3" stroke-linejoin="round"/>'
                f'<path d="{a}" fill="{face}" stroke="{ink}" stroke-width="3" stroke-linejoin="round"/>'
                f'<clipPath id="c"><path d="{a}"/></clipPath><g clip-path="url(#c)"><path d="{a}" transform="translate(0 1)" fill="none" stroke="{light}" stroke-width="6.4"/></g>'
                f'<path d="{a}" fill="none" stroke="{ink}" stroke-width="3" stroke-linejoin="round"/>')
        with open(os.path.join(OUT, f'{name}-{tint}.svg'), 'w') as f:
            f.write(f'<svg xmlns="http://www.w3.org/2000/svg" width="{w}" height="{h}" viewBox="0 0 {w} {h}">{body}</svg>\n')

if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    svg('piece', 196, 196, 22, 10, {'t': [(38, 1)], 'r': [(114, 1)], 'b': [(38, -1)], 'l': [(114, -1)]}, 1.3, 4)
    svg('row', 164, 82, 14, 9, {'t': [(36, 1)], 'b': [(36, -1)]}, .85, 3)
    svg('pic', 196, 196, 22, 10, {'t': [(38, -1)], 'r': [(38, 1)], 'b': [(114, 1)]}, 1.3, 4)
    print(len(os.listdir(OUT)), 'frames')
