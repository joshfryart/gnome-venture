#!/usr/bin/env python3
"""Stop recipe (claude/proposal-stop-states.md slices 2, 3 and the slice 4 art): ruined / under repair twins of every stop picture.

    python3 tools/stop_states/make_states.py stops [--out ROOT] [--sheets DIR] [--only KEY,KEY] [--check]

ROOT defaults to game/assets/img. One command writes every picture below, deterministic (seeds from the file key, no clock):
  scenes/here-<layout key>-ruin.png / -work.png   108 kind + landscape looks (stop-<kind>-<landscape>_<style>), the 11 kind
                                                  fallbacks (stop-<kind>), the generic stop scene (stop) and the off-road
                                                  village scene (village): 121 x 2 = 242
  scenes/stop-<kind>-ruin.png / -work.png         the 11 stop headers (stop-market-* is the town recipe's): 22
  stops/<kind>-ruin.png / -work.png               the 12 small 48 x 48 stop pictures: 24
  map/state-<unknown|ruin|work|fixed>.png         the 12 x 12 state badges: 4
  scenes/here-stop-dress-<prop>-<landscape>.png   the overlay props (stocked, bunting, lantern, lamppost, banner, handcart)
                                                  in the 9 landscape palettes: 54
The fixed pictures are only read, never written. The prop sheet (every sprite of the generator) goes to
tools/stop_states/prop-sheet.png (4x).

ruin  = lamps-out dusk (ruin_rgb, the town recolour), every light out and the lit windows boarded, a hole punched through the
        roof of the main building (and one home) with broken rafters, plank crosses, cobwebs, moss, ivy, cracks, rubble at
        the wall feet, the kind's broken piece fallen by the main building (wheel, sign, bell, beacon basket, boat, tent,
        hive, awning, ladder, pipe, anvil), a fallen beam and a barrel, weeds and dust all over the ground, half the bunting
        torn off and the rest faded. Water-side kinds lose deck planks (black water), the spring silts up green, orchard
        and herb plots wither.
work  = half the ruin recolour, the main building back in its fixed colours, its roof hole under a blue tarp on a scaffold
        with a ladder, the homes still run down with their boards, the kind's piece being mended (on trestles, on a
        hoist), a cart of planks, sawhorse, plank stack, bucket, rope, work lamps lit, fewer weeds.
fixed = the existing picture.
Every position comes from the spot boxes in game/includes/data/here_layouts.json (headers: HEADER_SPOTS). The middle 40% of
every spot box is never painted over (Props refuses it; restored at the end), so names, the door and the stamp post stay
readable. Each twin is snapped to its fixed picture's palette family (fixed colours, their run-low and mending recolours,
the house prop palette) and asserted to stay inside it; when the family fits 256 colours the file is a palette PNG.
"""
import json, os, random
import numpy as np
from PIL import Image

import make_states as M
from make_states import (PAL, INK, SPRITES, stamp, sprite_size, line, glow, heal_synth, overgrow, roof_line, ladder,
                         scaffold, lantern_on, tarp, ruin_rgb, small_lit, components, darken_lights, board_window, rect_mask,
                         shop_keep, centre, corner_cands, Props, snap, visible, contact, text, to_hsv, bunting, sag)

HERE = os.path.dirname(os.path.abspath(__file__))
REPO = M.REPO
IMG = os.path.join(REPO, 'game', 'assets', 'img')
KINDS = ['camp', 'ferry', 'herb', 'inn', 'jetty', 'market', 'mill', 'orchard', 'shrine', 'spring', 'tower', 'workshop']
LOOKS = ['grassland_maplewold', 'forest_pinewood', 'wetland_reed', 'coast_driftwood', 'island_palm', 'mountain_granite',
         'desert_adobe', 'rainforest_canopy', 'tundra_frost']
RUIN_ST = 1.0          # one strength for every stop (as the towns): the state must read at a glance
WORK_ST = .45          # the mending recolour share

# Stop-only colours (kept out of PAL so the town recipe's palette and output stay as committed)
XPAL = {
    'V': (34, 24, 32),     # void: the inside of a roof hole
    'A': (66, 60, 64),     # ash, cold coal
    'x': (150, 84, 52),    # rust
    'd': (156, 128, 74),   # dead leaf
    'D': (108, 82, 50),    # dead leaf shade
    'Q': (92, 104, 62),    # murk (silted pool)
    'q': (118, 128, 78),
    'e': (30, 42, 54),     # black water under missing planks
    'U': (44, 104, 132),   # tarp fold
}
ALLP = dict(PAL, **XPAL)


def put(a, name, x, y, flip=False):
    stamp(a, name, x, y, flip=flip, recol=XPAL)


class SProps(Props):
    """Props with the stop colours."""

    def put(self, name, x, y, flip=False):
        w, h = sprite_size(name)
        if not self.free(x, y, w, h):
            return False
        put(self.a, name, x, y, flip)
        self.mark(x, y, w, h)
        return True


# ---------------------------------------------------------------------------------------------
# The prop sheet: kind pieces drawn on a small grid (procedural, so a change is one line), registered in SPRITES
# ---------------------------------------------------------------------------------------------
class G:
    def __init__(self, w, h):
        self.w, self.h = w, h
        self.g = [['.'] * w for _ in range(h)]

    def p(self, x, y, c):
        if 0 <= x < self.w and 0 <= y < self.h:
            self.g[y][x] = c

    def line(self, x0, y0, x1, y1, c):
        n = max(abs(x1 - x0), abs(y1 - y0)) + 1
        for i in range(n):
            t = i / max(1, n - 1)
            self.p(round(x0 + (x1 - x0) * t), round(y0 + (y1 - y0) * t), c)

    def rect(self, x0, y0, x1, y1, c, edge='k'):
        for y in range(y0, y1):
            for x in range(x0, x1):
                self.p(x, y, edge if edge and (x in (x0, x1 - 1) or y in (y0, y1 - 1)) else c)

    def ell(self, cx, cy, rx, ry, c, fill=None, gap=None):
        import math
        for i in range(360):
            if gap and gap[0] <= i < gap[1]:
                continue
            t = math.radians(i)
            self.p(round(cx + rx * math.cos(t)), round(cy + ry * math.sin(t)), c)
        if fill:
            for y in range(self.h):
                for x in range(self.w):
                    if ((x - cx) / max(rx - 1, .5)) ** 2 + ((y - cy) / max(ry - 1, .5)) ** 2 < 1 and self.g[y][x] == '.':
                        self.g[y][x] = fill

    def ink(self):
        """1px ink outline round everything drawn."""
        out = [r[:] for r in self.g]
        for y in range(self.h):
            for x in range(self.w):
                if self.g[y][x] != '.':
                    continue
                for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1)):
                    xx, yy = x + dx, y + dy
                    if 0 <= xx < self.w and 0 <= yy < self.h and self.g[yy][xx] not in '.k':
                        out[y][x] = 'k'
                        break
        self.g = out
        return self

    def rows(self):
        return [''.join(r) for r in self.g]


def _wheel(broken):
    g = G(24, 13) if broken else G(19, 19)
    if broken:                                   # lying on its side in the grass, a third of the rim gone, loose paddles
        g.ell(11, 6, 10, 4, 'B', gap=(300, 360))
        g.ell(11, 6, 9, 3, 'b', gap=(290, 360))
        for x0, y0, x1, y1 in ((11, 6, 3, 5), (11, 6, 17, 3), (11, 6, 7, 9)):
            g.line(x0, y0, x1, y1, 'b')
        g.rect(10, 5, 13, 8, 'S')
        g.line(19, 11, 23, 9, 'B'); g.line(16, 12, 20, 12, 'b')
    else:                                        # upright, new rim and paddles in fresh wood
        g.ell(9, 9, 8, 8, 'W'); g.ell(9, 9, 7, 7, 'w')
        for x1, y1 in ((9, 2), (16, 9), (9, 16), (2, 9), (4, 4), (14, 14), (14, 4), (4, 14)):
            g.line(9, 9, x1, y1, 'w')
        g.rect(8, 8, 11, 11, 'S')
    return g.ink().rows()


def _sign(broken):
    if broken:                                   # the sign down in the dirt, one chain snapped
        g = G(20, 10)
        for i in range(5):
            g.line(2 + i, 8 - i // 2, 16 + i, 6 - i // 2, 'b' if i % 2 else 'B')
        g.rect(8, 4, 11, 7, 'Y', None)
        g.line(16, 3, 19, 0, 'S'); g.p(18, 2, 'T')
    else:                                        # rehung on a new post, fresh board
        g = G(16, 22)
        g.rect(1, 0, 3, 22, 'W', None); g.line(1, 2, 14, 2, 'W')
        g.line(7, 3, 7, 5, 'S'); g.line(13, 3, 13, 5, 'S')
        g.rect(5, 6, 16, 13, 'W'); g.rect(9, 8, 12, 11, 'g', None)
    return g.ink().rows()


def _bell(broken):
    if broken:                                   # the bell on its side, cracked
        g = G(16, 11)
        g.ell(7, 5, 6, 4, 'Y', fill='Y'); g.line(12, 2, 14, 8, 'B'); g.line(13, 2, 15, 8, 'B')
        g.line(4, 3, 7, 6, 'k'); g.p(2, 5, 'B'); g.p(3, 6, 'B')
    else:                                        # hanging from a tripod hoist
        g = G(18, 24)
        g.line(1, 23, 9, 0, 'W'); g.line(17, 23, 9, 0, 'W'); g.line(9, 0, 9, 23, 'w')
        g.line(9, 1, 9, 9, 'y')
        g.ell(9, 13, 4, 4, 'G', fill='G'); g.line(4, 17, 14, 17, 'Y')
    return g.ink().rows()


def _basket(broken):
    if broken:                                   # the beacon basket tipped over, cold coal spilled
        g = G(20, 10)
        for i in range(0, 10, 3):
            g.line(2 + i, 1, 4 + i, 8, 'T')
        g.line(2, 1, 13, 1, 'S'); g.line(4, 8, 14, 8, 'S')
        for x, y in ((14, 7), (15, 8), (17, 8), (16, 6), (18, 7)):
            g.p(x, y, 'A')
    else:                                        # going up on a rope and pulley
        g = G(16, 26)
        g.rect(1, 0, 3, 26, 'W', None); g.line(1, 1, 13, 1, 'W'); g.rect(11, 2, 15, 6, 'S')
        g.line(13, 6, 13, 15, 'y')
        for i in range(0, 9, 3):
            g.line(8 + i // 2, 16, 9 + i, 22, 'T')
        g.line(8, 16, 17, 16, 'S'); g.line(9, 22, 16, 22, 'S'); g.p(12, 15, 'o'); g.p(13, 14, 'g')
    return g.ink().rows()


def _hull(broken):
    if broken:                                   # the boat upturned, planks stove in
        g = G(26, 8)
        g.ell(12, 6, 11, 5, 'B', fill='b')
        for y in range(6, 8):
            for x in range(26):
                g.p(x, y, '.')
        g.rect(8, 2, 12, 5, 'V', None); g.line(9, 2, 12, 4, 'B')
    else:                                        # on two trestles, half the planks new
        g = G(28, 14)
        g.ell(13, 1, 12, 6, 'b', fill='b')
        for y in range(0, 1):
            for x in range(28):
                g.p(x, y, '.')
        for x in range(2, 13):
            for y in range(1, 7):
                if g.g[y][x] == 'b':
                    g.g[y][x] = 'W' if y % 2 else 'w'
        for x0 in (4, 20):
            g.line(x0, 8, x0 - 2, 13, 'B'); g.line(x0, 8, x0 + 2, 13, 'B'); g.line(x0 - 2, 8, x0 + 2, 8, 'W')
    return g.ink().rows()


def _tent(broken):
    if broken:                                   # collapsed, the pole snapped through the canvas
        g = G(24, 9)
        for i in range(6):
            g.line(1 + i, 8 - i, 22 - i, 8 - i // 2, 'y' if i % 2 else 'Y')
        g.line(14, 5, 18, 0, 'B'); g.rect(6, 6, 9, 8, 'V', None)
    else:                                        # one side pitched again
        g = G(16, 14)
        for y in range(1, 14):
            g.line(8 - y // 2, y, 8 + y // 2, y, 'W' if y % 3 else 'y')
        g.line(8, 0, 8, 13, 'b'); g.line(7, 9, 9, 13, 'V')
    return g.ink().rows()


def _hive(broken):
    if broken:                                   # the straw skep on its side
        g = G(14, 10)
        g.ell(6, 5, 6, 4, 'y', fill='y')
        for x in (2, 5, 8):
            g.line(x, 1, x, 9, 'Y')
        g.p(12, 5, 'V'); g.p(12, 4, 'V')
    else:                                        # upright on its stand
        g = G(12, 16)
        g.ell(6, 6, 5, 6, 'y', fill='y')
        for y in (3, 6, 9):
            g.line(1, y, 11, y, 'Y')
        g.rect(4, 9, 8, 12, 'V', None); g.line(1, 12, 11, 12, 'W'); g.line(2, 13, 2, 15, 'w'); g.line(10, 13, 10, 15, 'w')
    return g.ink().rows()


def _awning(broken):
    if broken:                                   # torn striped cloth on the ground, the frame snapped
        g = G(24, 9)
        for x in range(1, 20):
            for y in range(4, 8):
                g.p(x + (y - 4), y, 'r' if (x // 3) % 2 else 'c')
        g.line(2, 3, 9, 0, 'B'); g.line(14, 4, 22, 2, 'B')
    else:                                        # a bare new frame, one awning up
        g = G(22, 22)
        g.rect(1, 4, 3, 22, 'W', None); g.rect(19, 4, 21, 22, 'W', None); g.line(1, 14, 20, 14, 'W')
        for x in range(0, 22):
            for y in range(1, 5):
                g.p(x, y, 'r' if (x // 3) % 2 else 'c')
    return g.ink().rows()


def _ladder(broken):
    if broken:                                   # the picking ladder snapped in the grass
        g = G(26, 8)
        g.line(1, 6, 12, 3, 'B'); g.line(1, 7, 12, 4, 'B')
        g.line(15, 4, 25, 1, 'B'); g.line(15, 5, 25, 2, 'B')
        for x in (4, 8, 18, 22):
            g.line(x, 4, x, 6, 'b')
        for x, y in ((14, 7), (16, 7), (18, 7)):
            g.p(x, y, 'D')
    else:
        g = G(10, 26)
        g.line(1, 25, 3, 0, 'W'); g.line(8, 25, 6, 0, 'W')
        for y in range(3, 25, 4):
            g.line(2, y, 7, y, 'w')
    return g.ink().rows()


def _pipe(broken):
    if broken:                                   # the hot-water pipe in two cracked lengths, silt bucket
        g = G(26, 8)
        g.rect(0, 2, 11, 6, 'S'); g.line(1, 3, 9, 3, 's'); g.p(10, 1, 'S')
        g.rect(13, 3, 24, 7, 'S'); g.line(14, 4, 22, 4, 's'); g.line(17, 3, 19, 6, 'k')
        g.p(12, 6, 'Q'); g.p(11, 7, 'q'); g.p(25, 7, 'Q')
    else:                                        # a new length on trestles
        g = G(26, 12)
        g.rect(1, 1, 25, 5, 'W'); g.line(2, 2, 23, 2, 'c')
        for x0 in (5, 20):
            g.line(x0, 5, x0 - 2, 11, 'B'); g.line(x0, 5, x0 + 2, 11, 'B')
    return g.ink().rows()


def _anvil(broken):
    if broken:                                   # cold anvil, rusted tongs and hammer in the yard
        g = G(22, 9)
        g.rect(2, 1, 13, 4, 'T', None); g.line(13, 2, 15, 2, 'T'); g.rect(5, 4, 10, 8, 'T', None)
        g.p(4, 2, 'x'); g.p(8, 1, 'x'); g.p(11, 3, 'x')
        g.line(15, 7, 21, 5, 'x'); g.line(17, 8, 20, 8, 'x')
    else:                                        # the forge lit again beside it
        g = G(22, 14)
        g.rect(12, 2, 21, 14, 'T'); g.rect(14, 5, 19, 10, 'o'); g.rect(15, 6, 18, 9, 'g', None)
        g.rect(1, 7, 10, 10, 'S', None); g.rect(3, 10, 8, 14, 'S', None)
    return g.ink().rows()


def _beam():
    g = G(30, 8)
    g.line(0, 7, 29, 1, 'B'); g.line(0, 6, 29, 0, 'b'); g.line(1, 7, 29, 2, 'B')
    return g.ink().rows()


def _bramble():
    g = G(11, 8)
    for x0, h in ((1, 5), (3, 7), (5, 6), (7, 7), (9, 4)):
        g.line(x0, 7, x0 + (1 if x0 % 4 else -1), 7 - h, 'n')
        g.p(x0, 7 - h, 'M'); g.p(x0 + 1, 6 - h // 2, 'm')
    g.line(0, 7, 10, 7, 'n')
    return g.rows()


SPRITES.update({
    'wheel_down': _wheel(True), 'wheel_up': _wheel(False),
    'sign_down': _sign(True), 'sign_up': _sign(False),
    'bell_down': _bell(True), 'bell_up': _bell(False),
    'basket_down': _basket(True), 'basket_up': _basket(False),
    'hull_down': _hull(True), 'hull_up': _hull(False),
    'tent_down': _tent(True), 'tent_up': _tent(False),
    'hive_down': _hive(True), 'hive_up': _hive(False),
    'awning_down': _awning(True), 'awning_up': _awning(False),
    'ladder_down': _ladder(True), 'ladder_up': _ladder(False),
    'pipe_down': _pipe(True), 'pipe_up': _pipe(False),
    'anvil_down': _anvil(True), 'anvil_up': _anvil(False),
    'beam': _beam(), 'bramble': _bramble(),
})

PIECE = {'mill': 'wheel', 'inn': 'sign', 'shrine': 'bell', 'tower': 'basket', 'ferry': 'hull', 'jetty': 'hull',
         'camp': 'tent', 'herb': 'hive', 'market': 'awning', 'orchard': 'ladder', 'spring': 'pipe', 'workshop': 'anvil',
         None: 'beam'}


# ---------------------------------------------------------------------------------------------
# Spots
# ---------------------------------------------------------------------------------------------
LAYOUTS = M.LAYOUTS
DO_K = ('do', 'stall')
HOME_K = ('homes', 'cottages', 'rest')

# The headers stop-<kind>.png have no layout: main building ('do') and the second building ('homes'), by eye
HEADER_SPOTS = {
    'camp': [('do', (180, 120, 300, 250)), ('homes', (25, 85, 150, 205)), ('homes', (340, 120, 478, 210))],
    'ferry': [('do', (200, 185, 455, 256)), ('homes', (380, 90, 478, 195)), ('homes', (45, 60, 240, 160))],
    'herb': [('do', (5, 20, 150, 158)), ('homes', (305, 60, 478, 205)), ('people', (0, 165, 480, 270))],
    'inn': [('do', (60, 30, 380, 205)), ('people', (380, 180, 478, 268))],
    'jetty': [('do', (0, 105, 400, 268)), ('homes', (350, 185, 478, 232))],
    'mill': [('do', (105, 25, 290, 205)), ('homes', (268, 60, 372, 200))],
    'orchard': [('do', (160, 88, 285, 198)), ('homes', (285, 88, 362, 206)), ('wild', (0, 20, 150, 268))],
    'shrine': [('do', (150, 35, 315, 210)), ('homes', (55, 50, 178, 190))],
    'spring': [('do', (10, 130, 478, 268)), ('homes', (5, 50, 122, 162))],
    'tower': [('do', (290, 30, 420, 210)), ('people', (340, 225, 420, 268))],
    'workshop': [('do', (90, 15, 390, 210)), ('people', (390, 180, 478, 268))],
}
HEADER_HORIZON = {'camp': 150, 'ferry': 80, 'herb': 150, 'inn': 190, 'jetty': 120, 'mill': 180, 'orchard': 180,
                  'shrine': 200, 'spring': 120, 'tower': 190, 'workshop': 200}


def layout_spots(key):
    L = json.load(open(LAYOUTS))[key]
    out = []
    for s in L['spots']:
        b = s['box']
        out.append((s['k'], (max(17, b[0]), max(15, b[1]), min(463, b[2]), min(269, b[3]))))
    return out, int(L.get('horizon', 110))


def kind_of(key):
    if key == 'village':
        return None
    if key == 'stop':                     # the generic stop scene is a camp round a fire pit
        return 'camp'
    p = key.split('-')
    return p[1] if len(p) > 1 and p[1] in KINDS else None


# ---------------------------------------------------------------------------------------------
# The scene and the two recipes
# ---------------------------------------------------------------------------------------------
def stop_lit(src, maxn, maxwh):
    """small_lit with bigger parts allowed (the header windows are big)."""
    m = M.lit_mask(src)
    keep = np.zeros_like(m)
    for n, x0, y0, x1, y1 in components(m, maxn):
        if n <= maxn and (x1 - x0) <= maxwh and (y1 - y0) <= maxwh:
            keep[y0:y1, x0:x1] |= m[y0:y1, x0:x1]
    return keep


def lights_out(a, src, comps):
    """Every light out: the lit pixels (found on the fixed picture, the recolour hides them) to cold stone, their warm rims
    to stone shade."""
    lm = M.lit_mask(src)
    h = to_hsv(src)
    rim = (h[..., 0] >= 10) & (h[..., 0] <= 40) & (h[..., 1] >= 120) & (h[..., 2] >= 200)
    for n, x0, y0, x1, y1 in comps:
        sl = (slice(max(0, y0 - 1), y1 + 1), slice(max(0, x0 - 1), x1 + 1))
        sub = a[sl]
        sub[rim[sl]] = PAL['T']
        sub[lm[sl]] = PAL['S']


def own_mask(src, box, glob_n=60):
    """A building's own pixels: shop_keep (box minus the ring's common colours) minus every colour used 60+ times outside
    the box (ground, sand, water dither), so a recolour follows the building, never a rectangle of ground."""
    m = shop_keep(src, [box])
    codes = (src[..., 0].astype(np.int32) << 16) | (src[..., 1].astype(np.int32) << 8) | src[..., 2]
    v, c = np.unique(codes[~rect_mask(src.shape, box)], return_counts=True)
    return m & ~np.isin(codes, v[c >= glob_n])


class Scene:
    def __init__(self, src, spots, horizon, kind, header=False):
        self.src, self.kind, self.header = src, kind, header
        self.spots = [(k, k, b) for k, b in spots]                      # Props wants (k, behaviour, box)
        self.do = next((b for k, b in spots if k in DO_K), spots[0][1])
        self.homes = [b for k, b in spots if k in HOME_K]
        self.horizon = horizon
        H, W = src.shape[:2]
        self.edge = 0 if header else 17                                # headers have no frame
        self.own_do = own_mask(src, self.do)
        self.own_homes = [own_mask(src, b) for b in self.homes]
        self.any_own = self.own_do.copy()
        for m in self.own_homes:
            self.any_own |= m
        lit = stop_lit(src, 600, 40) if header else small_lit(src)
        self.lit = lit
        self.lights = components(lit)
        h = to_hsv(src)                                                 # the frame bunting (top band)
        f = (h[..., 1] >= 110) & (h[..., 2] >= 120)
        f[44:] = False
        if header:
            f[:] = False
        self.flags = []
        for c in components(f):
            n, x0, y0, x1, y1 = c
            if 3 <= n <= 40 and x1 - x0 <= 10 and y1 - y0 <= 10:
                m = np.zeros((H, W), bool)
                m[y0:y1, x0:x1] = f[y0:y1, x0:x1]
                self.flags.append((c, m))
        self.holes = []                                                 # (x0, y0, x1, y1) of each roof hole (ruin), tarped in work

    def in_do(self, c):
        n, x0, y0, x1, y1 = c
        X0, Y0, X1, Y1 = self.do
        return X0 <= x0 and x1 <= X1 and Y0 <= y0 and y1 <= Y1

    def ground(self, rng, n, lo=None):
        lo = max(lo or 0, self.horizon + 6)
        e = self.edge
        return [(rng.randint(e + 2, 478 - e - 12), rng.randint(lo, 260)) for _ in range(n)]


def roof_hole(a, S, P, box, own, rng, size):
    """Punch a hole through the roof of box (the upper part, above the protected centre, or an outer third): void inside,
    broken rafters across, tile chips below. The roof is the first solid pixel (shop_keep: not sky, not ground) of each column."""
    x0, y0, x1, y1 = box
    w, h = x1 - x0, y1 - y0
    hw, hd = size
    hw = max(6, min(hw, int(w * .3)))
    solid = shop_keep(S.src, [box])
    own = solid
    cands = list(range(x0 + 3, x1 - hw - 3, 3))
    rng.shuffle(cands)
    cands.sort(key=lambda x: abs((x + hw / 2) - (x0 + w * (.25 if rng.random() < .5 else .75))) // 12)
    for hx in cands:
        tops = []
        for x in range(hx, hx + hw):
            col = np.nonzero(solid[y0:y1, x])[0]
            tops.append(int(y0 + col[0]) + 3 if len(col) else None)
        if any(t is None for t in tops) or max(abs(p - q) for p, q in zip(tops, tops[1:])) > 3:   # flat or sloped roof, no step
            continue
        yt = int(np.median(tops)) - 2
        if yt > y0 + h * .55:
            continue
        reg = np.array([own[t:t + hd, x].mean() if t + hd <= y1 - 4 else 0 for t, x in zip(tops, range(hx, hx + hw))])
        if reg.mean() < .8:
            continue
        if not P.free(hx, min(tops), hw, max(tops) - min(tops) + hd):
            continue
        m = np.zeros(a.shape[:2], bool)
        for i, x in enumerate(range(hx, hx + hw)):                     # jagged top and bottom edges
            top = tops[i] + 2 + (0 if 1 < i < hw - 2 else 2) + rng.randint(0, 1)
            bot = tops[i] + 2 + hd - (0 if 1 < i < hw - 2 else 3) - rng.randint(0, 2)
            m[top:bot, x] = True
        m &= own
        a[m] = XPAL['V']
        ring = np.zeros_like(m)
        ring[1:] |= m[:-1]; ring[:-1] |= m[1:]; ring[:, 1:] |= m[:, :-1]; ring[:, :-1] |= m[:, 1:]
        a[ring & ~m] = INK
        ys, xs = np.nonzero(m)
        my0, my1 = ys.min(), ys.max()
        t = a.copy()
        for k in range(2):                                              # broken rafters across the hole (inside it only)
            rx = hx + 2 + k * max(3, hw // 2)
            line(t, (rx, my0), (rx + 2 + k, my1 - 1 - rng.randint(0, 2)), PAL['B'])
        a[m] = t[m]
        for _ in range(4):                                              # loose tiles below the hole
            cx, cy = rng.randint(hx - 2, hx + hw + 1), my1 + rng.randint(2, 6)
            if 0 <= cy < a.shape[0] and 0 <= cx < a.shape[1] and own[cy, cx]:
                a[cy, cx] = PAL['T']
        P.mark(hx - 1, min(tops) - 1, hw + 2, max(tops) - min(tops) + hd + 2)
        S.holes.append((hx, int(my0), hx + hw, int(my1) + 1))
        return True
    return False


def plank_gaps(a, S, P, rng, n=6):
    """Water-side kinds: deck planks missing over black water (outer thirds of the do box)."""
    x0, y0, x1, y1 = S.do
    src = S.src.astype(int)
    wood = (src[..., 0] > src[..., 2] + 30) & (src.sum(axis=2) > 240) & S.own_do
    done = 0
    for _ in range(60):
        w, h = rng.randint(10, 16), rng.randint(4, 6)
        x = rng.randint(x0 + 2, max(x0 + 3, x1 - w - 2))
        y = rng.randint(y0 + 2, max(y0 + 3, y1 - h - 2))
        if wood[y:y + h, x:x + w].mean() > .75 and P.free(x, y, w, h):
            a[y:y + h, x:x + w] = XPAL['e']
            a[y, x:x + w] = INK
            a[y + h - 1, x:x + w] = INK
            for xx in range(x + 1, x + w - 1, 3):
                a[y + 1 + (xx % 2), xx] = (60, 84, 100)                  # a glint on the black water
            P.mark(x - 1, y - 1, w + 2, h + 2)
            done += 1
            if done == n:
                break
    return done


def murk(a, S, rng):
    """Spring: the pools silt up (water in the do box to murky green, dithered)."""
    h = to_hsv(S.src)
    wat = (h[..., 0] >= 105) & (h[..., 0] <= 160) & (h[..., 1] >= 90) & (h[..., 2] >= 110)   # saturated cyan to blue only (not snow shade)
    m = wat & rect_mask(a.shape, S.do)
    yy, xx = np.nonzero(m)
    for y, x in zip(yy, xx):
        a[y, x] = XPAL['Q'] if (x + y) % 3 else XPAL['q']


def wither(a, S, box, rng, share=.55):
    """Orchard, herb: foliage in the box dries out in clumps (dead leaf colours)."""
    src = S.src
    h = to_hsv(src)
    green = (h[..., 0] >= 45) & (h[..., 0] <= 110) & (h[..., 1] >= 70) & rect_mask(a.shape, box) & S.own_do
    H, W = green.shape
    cell = 6
    r = random.Random(rng.random())
    for cy in range(0, H, cell):
        for cx in range(0, W, cell):
            sub = green[cy:cy + cell, cx:cx + cell]
            if sub.any() and r.random() < share:
                v = src[cy:cy + cell, cx:cx + cell].sum(axis=2)
                tgt = a[cy:cy + cell, cx:cx + cell]
                tgt[sub & (v > 300)] = XPAL['d']
                tgt[sub & (v <= 300)] = XPAL['D']


def place_near(P, name, box, rng, below=True):
    """A prop by the foot of box (outside its centre), else round its corners, else on the ground nearby."""
    w, h = sprite_size(name)
    x0, y0, x1, y1 = box
    c = [(x0 - w - 2, y1 - h + 2), (x1 + 2, y1 - h + 2), (x0 + 2, y1 + 1), (x1 - w - 2, y1 + 1),
         (x0 + 2, y1 - h - 1), (x1 - w - 2, y1 - h - 1)]
    c += [(rng.randint(x0 - 40, x1 + 40 - w), rng.randint(y1 - h, y1 + 30)) for _ in range(60)]
    return P.first(name, c, flip=rng.random() < .5)


NO_ROOF = ('ferry', 'jetty', 'spring', 'orchard', 'herb', 'camp')      # the main 'building' has no roof: the hole goes in a home


def stop_ruin(S, seed):
    rng = random.Random(seed)
    src = S.src
    a = ruin_rgb(src, RUIN_ST)
    if S.header:                                                      # flat header art: a touch less dark, it has no frame
        a = ruin_rgb(src, RUIN_ST * .85)
    lights_out(a, src, S.lights)
    P = SProps(a, S.spots)
    for i, (c, m) in enumerate(S.flags):                              # the frame bunting: half torn off, the rest faded
        n, x0, y0, x1, y1 = c
        if rng.random() < .5:
            mm = m.copy()
            mm[y0:y1 + 1, x0:x1] |= src[y0:y1 + 1, x0:x1].sum(axis=2) < 200
            heal_synth(a, mm, rng, reach=20, share=.2)
        else:
            a[m] = ruin_rgb(src, 1.4)[m]
    for c in S.lights:                                                # lit windows boarded
        n, wx0, wy0, wx1, wy1 = c
        if n >= 4 and wx1 - wx0 >= 3 and wy1 - wy0 >= 3 and S.any_own[wy0:wy1, wx0:wx1].mean() > .3:
            if not P.no[max(0, wy0 - 1):wy1 + 1, max(0, wx0 - 1):wx1 + 1].any() and rng.random() < .85:
                board_window(a, wx0, wy0, wx1, wy1)
    k = S.kind
    if k in ('camp', 'workshop'):                                     # the fire ring / forge cold: its flames out
        fire_area = np.zeros(a.shape[:2], bool)
        for _, _, b in S.spots:
            fire_area |= rect_mask(a.shape, b)
        core = M.lit_mask(src) & fire_area
        hh = to_hsv(src)
        flame = (hh[..., 0] <= 32) & (hh[..., 1] >= 140) & (hh[..., 2] >= 170) & fire_area
        fl = np.zeros_like(flame)
        for n, x0, y0, x1, y1 in components(flame, 4000):              # flame parts that touch a lit core
            if n <= (4000 if S.header else 500) and core[y0:y1, x0:x1].any():
                fl[y0:y1, x0:x1] |= flame[y0:y1, x0:x1]
        a[fl] = XPAL['A']
        a[core] = PAL['T']
    base = a.copy()
    # the main building
    if k in ('ferry', 'jetty'):
        plank_gaps(a, S, P, rng)
    elif k == 'spring':
        murk(a, S, rng)
    elif k in ('orchard', 'herb') and not S.header:
        wither(a, S, S.do, rng)
    if k not in NO_ROOF or S.header:
        if k not in ('ferry', 'jetty', 'spring', 'camp'):
            w = S.do[2] - S.do[0]
            roof_hole(a, S, P, S.do, S.own_do, rng, (max(12, w // 6), 22 if S.header else (12 if w > 80 else 9)))
    for b, own in zip(S.homes[:2], S.own_homes[:2]):                 # one hole in the first home, a patch on the next
        if not S.holes or k in NO_ROOF:
            if roof_hole(a, S, P, b, own, rng, (max(9, (b[2] - b[0]) // 6), 8)):
                continue
        for _ in range(12):
            x = rng.randint(b[0] + 3, max(b[0] + 4, b[2] - 9))
            y = roof_line(a, x, b[1], b[3])
            if y is not None and P.put(rng.choice(['patch', 'patch_w']), x, y + 2):
                break
    # plank crosses, cobwebs, overgrowth on every building
    for b, own in [(S.do, S.own_do)] + list(zip(S.homes, S.own_homes)):
        x0, y0, x1, y1 = b
        hgt = y1 - y0
        put_n = 0
        for _try in range(50):
            x = rng.randint(x0 + 2, max(x0 + 3, x1 - 13))
            y = rng.randint(y0 + int(hgt * .3), max(y0 + int(hgt * .3) + 1, y1 - 12))
            if own[y:y + 9, x:x + 11].mean() > .75 and P.put('boards_x', x, y):
                put_n += 1
                if put_n == (3 if b == S.do else 2):
                    break
        yy = y0 + int(hgt * .15)
        if own[yy:yy + 6, x0 + 1:x0 + 7].mean() > .5:
            P.put('web', x0 + 1, yy)
        if own[yy:yy + 6, x1 - 7:x1 - 1].mean() > .5:
            P.put('web', x1 - 7, yy, flip=True)
        skip = lambda x, y: P.no[min(max(y, 0), 269), min(max(x, 0), 479)] or P.no[max(0, min(y - 4, 269)), min(x + 4, 479)]
        overgrow(a, b, rng, moss=7 if b == S.do else 4, ivy=6 if b == S.do else 3, rubble=0, cracks=3, weeds=0, skip=skip)
        for _ in range(3 if b == S.do else 1):                       # rubble at the wall feet
            nm = rng.choice(['rubble_a', 'rubble_b', 'rubble_c'])
            w, h = sprite_size(nm)
            P.first(nm, [(rng.randint(x0 - 4, max(x0 - 3, x1 - w + 4)), y1 - h + rng.randint(0, 3)) for _ in range(12)])
    # the kind's broken piece, a fallen beam, a barrel
    place_near(P, PIECE.get(k, 'beam') + ('_down' if k in PIECE and k else ''), S.do, rng)
    place_near(P, 'beam', S.do, rng)
    place_near(P, 'barrel_side', S.homes[0] if S.homes else S.do, rng)
    # weeds, brambles, dust and rubble all over the ground
    for x, y in S.ground(rng, 260):
        r = rng.random()
        nm = 'bramble' if r < .25 else ('weeds' if r < .75 else ('dust' if r < .9 else 'rubble_b'))
        w, h = sprite_size(nm)
        if not S.any_own[y:y + h, x:x + w].any():
            P.put(nm, x, y)
    a[P.no] = base[P.no]                                              # nothing over a spot's centre, ever
    return a


def stop_work(S, ruined, seed):
    rng = random.Random(seed + 1)
    src = S.src
    a = ruin_rgb(src, RUIN_ST * WORK_ST * (.85 if S.header else 1))
    for c in S.lights:                                               # the main building's lamps lit, the rest out
        n, x0, y0, x1, y1 = c
        sl = (slice(max(0, y0 - 1), y1 + 1), slice(max(0, x0 - 1), x1 + 1))
        a[sl] = src[sl] if (S.in_do(c) or rng.random() < .35) else ruined[sl]
    for own in S.own_homes:                                          # the homes still run down, boards and all
        a[own] = ruined[own]
    a[S.own_do] = src[S.own_do]                                      # the main building back in its colours
    k = S.kind
    if k in ('ferry', 'jetty', 'orchard', 'herb'):                    # half the deck / plot still to do
        x0, y0, x1, y1 = S.do
        xm = (x0 + x1) // 2
        sl = (slice(y0, y1), slice(xm, x1))
        a[sl] = np.where(S.own_do[sl][..., None] & (ruined[sl] != ruin_rgb(src, RUIN_ST)[sl]).any(axis=2)[..., None], ruined[sl], a[sl])
    for i, (c, m) in enumerate(S.flags):                              # bunting: rehung, every third still missing
        if i % 3 == 2:
            a[m] = ruined[m]
        else:
            a[m] = src[m]
    base = a.copy()
    P = SProps(a, S.spots)
    for hx0, hy0, hx1, hy1 in S.holes:                               # the hole under a tarp on a scaffold
        tw = hx1 - hx0
        tx0, ty0, tx1, ty1 = hx0 - 3, hy0 - 3, hx1 + 3, hy1 + 3
        tarp(a, tx0, ty0, tx1, ty1)
        bx = S.do if (S.do[0] <= hx0 <= S.do[2] and S.do[1] <= hy0 <= S.do[3]) else next(
            (b for b in S.homes if b[0] <= hx0 <= b[2] and b[1] <= hy0 <= b[3]), S.do)
        sy1 = bx[3] - 2
        if sy1 - ty1 >= 14:
            sw = max(14, tw + 6)
            scaffold(a, (tx0, ty1, tx0 + sw, sy1), bay=max(10, sw // 2), lift=max(10, (sy1 - ty1) // 2))
            P.mark(tx0 - 3, ty0, sw + 9, sy1 - ty0)
            lx = tx0 + sw + 3 if tx0 < (bx[0] + bx[2]) // 2 else tx0 - 11
            if P.free(lx, ty1, 9, sy1 - ty1):
                ladder(a, lx, ty1, sy1)
                P.mark(lx, ty1, 9, sy1 - ty1)
        P.mark(tx0, ty0, tx1 - tx0, ty1 - ty0)
    if not S.holes:                                                  # water / plot kinds: a scaffold on the home that had the hole
        b = S.homes[0] if S.homes else S.do
        x0, y0, x1, y1 = b
        w = max(14, int((x1 - x0) * .28))
        top = y0 + int((y1 - y0) * .25)
        for sx0 in (x0 + 2, x1 - w - 4):
            if y1 - top > 16 and P.free(sx0 - 3, top - 1, w + 9, y1 - top):
                scaffold(a, (sx0, top, sx0 + w, y1 - 2), bay=max(10, w // 2), lift=max(10, (y1 - top) // 2))
                tarp(a, sx0 + 2, top + 1, sx0 + w - 1, top + int((y1 - top) * .45))
                P.mark(sx0 - 3, top - 1, w + 9, y1 - top)
                break
    # the kind's piece being mended, a cart of planks, tools
    place_near(P, PIECE.get(k) + '_up' if k in PIECE and k else 'sawhorse', S.do, rng)
    place_near(P, 'cart_planks', S.do, rng)
    for nm in ('planks', 'sawhorse', 'bucket', 'rope_coil', 'crate'):
        place_near(P, nm, S.do, rng)
    w, h = sprite_size('work_lantern')
    lamps = 0
    for b in [S.do] + S.homes:
        if P.lamp(corner_cands(b, w, h)[4:6] + corner_cands(b, w, h)[:2]):
            lamps += 1
        if lamps == 2:
            break
    for x, y in S.ground(rng, 70):                                    # a few weeds left
        nm = 'weeds' if rng.random() < .8 else 'bramble'
        if not S.any_own[y:y + 8, x:x + 11].any():
            P.put(nm, x, y)
    a[P.no] = base[P.no]
    return a


# ---------------------------------------------------------------------------------------------
# Palette family, writing
# ---------------------------------------------------------------------------------------------
def family(fixed, header=False):
    cols = np.unique(fixed.reshape(-1, 3), axis=0)[None]
    f = .85 if header else 1
    ss = [RUIN_ST * f, RUIN_ST * WORK_ST * f, 1.4]
    allc = [cols[0]] + [ruin_rgb(cols, s)[0] for s in ss] + [np.array(list(ALLP.values()), np.uint8)]
    return np.unique(np.concatenate(allc), axis=0)


def to256(arr):
    """At most 256 colours: the rarer colours snap to the nearest of the 256 most used (all already in the family)."""
    used, cnt = np.unique(arr.reshape(-1, 3), axis=0, return_counts=True)
    if len(used) <= 256:
        return arr
    top = used[np.argsort(-cnt, kind='stable')[:256]]
    return snap(arr, top)


def write(arr, path, pal_set, check=False):
    arr = to256(arr)
    used, cnt = np.unique(arr.reshape(-1, 3), axis=0, return_counts=True)
    assert all(tuple(c) in pal_set for c in used.tolist()), path + ': colour outside the palette family'
    assert arr.shape[2] == 3
    if check:
        return len(used)
    im = Image.fromarray(arr, 'RGB')
    if len(used) <= 256:
        p = im.quantize(colors=len(used), method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
        if np.array_equal(np.array(p.convert('RGB')), arr):            # lossless: palette PNG
            im = p
    os.makedirs(os.path.dirname(path), exist_ok=True)
    im.save(path, optimize=True)
    return len(used)


def scene_jobs():
    """(layout key, fixed file) of every stop scene with a layout: 108 looks, 11 kind fallbacks, the generic stop, the village."""
    L = json.load(open(LAYOUTS))
    out = []
    for k in KINDS:
        for lk in LOOKS:
            out.append((f'stop-{k}-{lk}', f'here-stop-{k}-{lk}.png'))
    for k in KINDS:
        if f'stop-{k}' in L and os.path.isfile(os.path.join(IMG, 'scenes', f'here-stop-{k}.png')):
            out.append((f'stop-{k}', f'here-stop-{k}.png'))
    out.append(('stop', 'here-stop.png'))
    out.append(('village', 'here-village.png'))
    return out


def make_scene(key, srcf, header=False):
    src = np.array(Image.open(os.path.join(IMG, 'scenes', srcf)).convert('RGB'))
    if header:
        kind = key
        spots, hz = HEADER_SPOTS[kind], HEADER_HORIZON[kind]
    else:
        kind = kind_of(key)
        spots, hz = layout_spots(key)
    S = Scene(src, spots, hz, kind, header)
    seed = sum(map(ord, key)) * 7 + len(key)
    fam = family(src, header)
    r = snap(stop_ruin(S, seed), fam)
    w = snap(stop_work(S, r, seed), fam)
    return src, r, w, {tuple(c) for c in fam.tolist()}


# ---------------------------------------------------------------------------------------------
# Small pictures: 48 x 48 stop pictures, 12 x 12 badges, dress props
# ---------------------------------------------------------------------------------------------
def icon_state(rgba, state, seed, kind=None):
    rng = random.Random(seed)
    a = rgba.copy()
    op = a[..., 3] > 0
    rgb = a[..., :3]
    if state == 'ruin' and kind in ('camp', 'tower', 'workshop'):     # the fire out
        hh = to_hsv(rgba[..., :3].copy())
        fl = (hh[..., 0] <= 32) & (hh[..., 1] >= 140) & (hh[..., 2] >= 200) & op
        if kind == 'workshop':
            fl &= hh[..., 2] < 0                                        # the gear is the workshop: nothing burns
        rgb[fl] = XPAL['A']
    ys, xs = np.nonzero(op)
    x0, x1, y0, y1 = xs.min(), xs.max(), ys.min(), ys.max()
    if state == 'ruin':
        keep = (rgb == np.array(XPAL['A'], np.uint8)).all(axis=2)
        rgb[op & ~keep] = ruin_rgb(rgb, 1.15)[op & ~keep]
        # a bite out of the top right: the roof broken away, new ink edge
        cut = np.zeros(op.shape, bool)
        for y in range(y0, y0 + 13):
            for x in range(x1 - 15, x1 + 1):
                if (x - (x1 - 15)) + (y0 + 13 - y) * 1.2 > 14 + (x * 7 + y * 3) % 3:
                    cut[y, x] = True
        cut &= op
        a[cut, 3] = 0
        op2 = a[..., 3] > 0
        ring = np.zeros_like(op2)
        ring[1:] |= cut[:-1]; ring[:-1] |= cut[1:]; ring[:, 1:] |= cut[:, :-1]; ring[:, :-1] |= cut[:, 1:]
        rgb[ring & op2] = INK
        # cracks and a plank cross on the body, weeds at the foot
        cx, cy = (x0 + x1) // 2, (y0 + y1) // 2
        for (px, py), (qx, qy) in (((cx - 6, cy - 6), (cx - 3, cy + 2)), ((cx - 3, cy + 2), (cx - 5, cy + 7))):
            line(rgb, (px, py), (qx, qy), INK)
        bx, by = cx + 2, cy + 3
        for d in range(7):
            for (xx, yy) in ((bx + d, by + d), (bx + 6 - d, by + d)):
                if op2[yy, xx]:
                    rgb[yy, xx] = PAL['w']
        for xw in (x0 + 1, x0 + 6, x1 - 8, x1 - 3):
            for j, (dx, dy) in enumerate(((0, 0), (0, -1), (0, -2), (1, -1), (-1, -2), (1, -3))):
                xx, yy = xw + dx, y1 + dy
                if 0 <= xx < 48 and 0 <= yy < 48:
                    rgb[yy, xx] = PAL['n'] if j % 2 else PAL['M']
                    a[yy, xx, 3] = 255
    else:
        rgb[op] = ruin_rgb(rgb, .45)[op]
        # a scaffold on the right side: two poles, two boards, a blue tarp on top
        sx0, sx1 = x1 - 12, x1 + 1
        sy0 = y0 + 6
        for x in (sx0, sx1 - 1):
            rgb[sy0:y1 + 1, x] = PAL['W']; a[sy0:y1 + 1, x, 3] = 255
            rgb[sy0:y1 + 1, min(47, x + 1)] = INK; a[sy0:y1 + 1, min(47, x + 1), 3] = 255
        for y in (sy0 + 10, sy0 + 20):
            if y < y1:
                rgb[y, sx0 - 1:sx1 + 1] = PAL['W']; rgb[y + 1, sx0 - 1:sx1 + 1] = INK; a[y:y + 2, sx0 - 1:sx1 + 1, 3] = 255
        rgb[sy0 - 5:sy0 + 1, sx0 - 1:sx1 + 1] = PAL['u']
        rgb[sy0 - 6, sx0 - 1:sx1 + 1] = INK; rgb[sy0 + 1, sx0 - 1:sx1 + 1] = INK
        rgb[sy0 - 6:sy0 + 2, sx0 - 2] = INK; rgb[sy0 - 6:sy0 + 2, min(47, sx1 + 1)] = INK
        for x in range(sx0 + 1, sx1, 3):
            rgb[sy0 - 4:sy0, x] = XPAL['U']
        a[sy0 - 6:sy0 + 2, sx0 - 2:sx1 + 2, 3] = 255
        # a plank stack at the left foot
        for j, c in enumerate((INK, PAL['W'], INK, PAL['w'], INK)):
            rgb[y1 - 4 + j, x0:x0 + 11] = c
            a[y1 - 4 + j, x0:x0 + 11, 3] = 255
    a[..., :3] = rgb
    return a


BADGE = {
    'unknown': ["..kkkkkkkk..", ".kSSSSSSSSk.", "kSTSTkkTSTSk", "kTSTk..kSTSk", "kSTSTSTkTSTk", "kTSTSTkSTSTk",
                "kSTSTSkTSTSk", "kTSTSTSTSTSk", "kSTSTSkTSTSk", "kTSTSTSTSTSk", ".kSSSSSSSSk.", "..kkkkkkkk.."],
    'ruin': ["..kkkkkkkk..", ".kTTTTTTTTk.", "kTSSSkSSSSTk", "kTSSSkSSSSTk", "kTSSkSSSSSTk", "kTSSSkkSSSTk",
             "kTSSSSSkSSTk", "kTSSSSkSSSTk", "kTSSSSSkSSTk", "kTmMSSSSSlTk", ".kTTTTTTTTk.", "..kkkkkkkk.."],
    'work': ["..kkkkkkkk..", ".kuuuuuuuuk.", "kuuSSkkuuuuk", "kuuSTTkuuuuk", "kuuukTkuuuuk", "kuuuukbkuuuk",
             "kuuuuukbkuuk", "kuWWWWWWWWuk", "kuwwwwwwwwuk", "kuuuuuuuuuuk", ".kuuuuuuuuk.", "..kkkkkkkk.."],
    'fixed': ["..kkkkkkkk..", ".kggggggggk.", "kgggGmmGgggk", "kggGmMMmGggk", "kgGmMMMMmGgk", "kgGmMMMMmGgk",
              "kggGmMMmGggk", "kgggGnGgGggk", "kggggnggGggk", "kgggnggggggk", ".kggggggggk.", "..kkkkkkkk.."],
}

# dress props: one sprite each, its wood / cloth recoloured per landscape (the 9 looks)
SPRITES.update({
    'stocked': [
        "kkkkkkkkkkkkkkkkkkkkkkkk......",
        "kWWWWWWWWWWWWWWWWWWWWWWk......",
        "kbbbbbbbbbbbbbbbbbbbbbbk..kkk.",
        "kkkkkkkkkkkkkkkkkkkkkkkk.kyyYk",
        ".kbk.krkrk.kgkgk.krk.kbk..kYk.",
        ".kbkkrRrRrkgGgGgkrRrkkbk.kyyyYk",
        ".kbkkkkkkkkkkkkkkkkkkkbk kycyYk".replace(' ', '.'),
        "kkkkkkkkkkkkkkkkkkkkkk..kyyyyYk",
        "kWWWWWWWbkkWWWWWWWbk....kYyyYYk",
        "kWkwwwwkbkkWkwwwwkbk.....kkkkk.",
        "kWwkwwkwbkkWwkwwkwbk..........",
        "kWwwkkwwbkkWwwkkwwbk..........",
        "kWwkwwkwbkkWwkwwkwbk..........",
        "kbbbbbbbbkkbbbbbbbbk..........",
        "kkkkkkkkkkkkkkkkkkkk..........",
    ],
    'lantern_hang': ["..k..", "..k..", ".kkk.", "kRrRk", "kGgGk", "kgcgk", "kGgGk", "kRrRk", ".kkk."],
    'lamppost': ["..kkkkk..", ".kTgggTk.", ".kgcccgk.", ".kgcccgk.", ".kTgggTk.", "..kkkkk..", "...kbk...", "...kbk...",
                 "...kbk...", "...kbk...", "...kbk...", "...kbk...", "...kbk...", "...kbk...", "..kbbbk..", ".kkkkkkk."],
    'banner': ["kk..........", "kbkkkkkkkkkk", "kbkrrrrrrrrk", "kbkrrgggrrrk", "kbkrgGGGgrrk", "kbkrrgggrrrk",
               "kbkrrrrrrrk.", "kbkrrrrrrk..", "kbk.kkkkk...", "kbk.........", "kbk.........", "kbk.........", "kkk........."],
    'handcart': [
        "........kkkkkkkkkkkkkk",
        "........kWWWWWWWWWWWWk",
        "kkkkkkkkkwwwgwwwwrwwwk",
        "kWWWWWWWkbbbbbbbbbbbbk",
        "kkkkkkkkkkkkkkkkkkkkkk",
        "...........kkk....kkk.",
        "..........kSTSk..kSTSk",
        "..........kTkTk..kTkTk",
        "...........kkk....kkk.",
    ],
})
DRESS = ['stocked', 'bunting', 'lantern', 'lamppost', 'banner', 'handcart']
# per landscape: (fresh wood W, wood w, old wood b, cloth r) - the wood of each look
LOOK_WOOD = {
    'grassland_maplewold': ((240, 221, 170), (214, 180, 120), (166, 116, 70), (214, 50, 43)),
    'forest_pinewood': ((214, 180, 120), (166, 116, 70), (122, 74, 31), (79, 154, 69)),
    'wetland_reed': ((217, 186, 124), (170, 130, 80), (122, 74, 31), (63, 143, 176)),
    'coast_driftwood': ((201, 197, 188), (170, 160, 140), (139, 143, 150), (63, 143, 176)),
    'island_palm': ((240, 221, 170), (217, 186, 124), (170, 130, 80), (228, 106, 155)),
    'mountain_granite': ((214, 180, 120), (166, 116, 70), (122, 74, 31), (168, 36, 31)),
    'desert_adobe': ((245, 207, 106), (217, 186, 124), (170, 130, 80), (240, 138, 36)),
    'rainforest_canopy': ((214, 180, 120), (166, 116, 70), (122, 74, 31), (232, 163, 23)),
    'tundra_frost': ((255, 244, 214), (201, 197, 188), (139, 143, 150), (122, 92, 192)),
}


def dress_img(prop, look):
    W, w, b, r = LOOK_WOOD[look]
    rec = {'W': W, 'w': w, 'b': b, 'r': r}
    if prop == 'bunting':                                  # one tile, 28 wide: the page repeats it along the roof
        a = np.zeros((10, 28, 4), np.uint8)
        rgb = np.zeros((10, 28, 3), np.uint8)
        al = np.zeros((10, 28), bool)
        cols = [r, PAL['g'], PAL['u'], PAL['m']]
        for x in range(28):
            y = 1 + (1 if 5 < x % 14 < 9 else 0)
            rgb[y, x] = PAL['K']; al[y, x] = True
        for i in range(4):
            g = ["kkkkk", "kfffk", ".kfk.", "..k.."]
            for j, row in enumerate(g):
                for k, ch in enumerate(row):
                    if ch != '.':
                        rgb[2 + j + (i % 2), 1 + i * 7 + k] = INK if ch == 'k' else cols[i]
                        al[2 + j + (i % 2), 1 + i * 7 + k] = True
        a[..., :3] = rgb
        a[..., 3] = al * 255
        return a
    name = {'lantern': 'lantern_hang'}.get(prop, prop)
    g = SPRITES[name]
    hh, ww = len(g), max(len(r_) for r_ in g)
    a = np.zeros((hh, ww, 4), np.uint8)
    for j, row in enumerate(g):
        for i, ch in enumerate(row):
            if ch == '.':
                continue
            c = rec.get(ch) or ALLP.get(ch)
            if c is None:
                continue
            a[j, i, :3] = c
            a[j, i, 3] = 255
    return a


def prop_sheet(path, scale=4):
    names = list(SPRITES)
    cells = []
    for nm in names:
        g = SPRITES[nm]
        cells.append((nm, len(g), max(len(r) for r in g)))
    cw = max(w for _, _, w in cells) + 2
    ch = max(h for _, h, _ in cells) + 10
    cols = 8
    rows = (len(cells) + cols - 1) // cols
    a = np.zeros((rows * ch, cols * cw, 3), np.uint8)
    a[:] = (58, 46, 52)
    for i, (nm, h, w) in enumerate(cells):
        x, y = (i % cols) * cw + 1, (i // cols) * ch + 9
        put(a, nm, x, y)
    big = np.array(Image.fromarray(a).resize((a.shape[1] * scale, a.shape[0] * scale), Image.NEAREST))
    for i, (nm, h, w) in enumerate(cells):
        x, y = (i % cols) * cw * scale + 4, (i // cols) * ch * scale + 4
        text(big, nm.replace('_', ' ')[:16], x, y, PAL['c'], 2)
    Image.fromarray(big).save(path, optimize=True)


# ---------------------------------------------------------------------------------------------
# Contact sheets
# ---------------------------------------------------------------------------------------------
def kind_sheet(kind, rows, path):
    """2x of the first row (the Maplewold look), then every look at 1x (phone size), 3 states each."""
    labels = ('RUINED', 'WORKING', 'FIXED')
    t2, t1 = path + '.2x.png', path + '.1x.png'
    contact(rows[:1], t2, 2, labels)
    contact(rows, t1, 1, labels)
    a2, a1 = np.array(Image.open(t2)), np.array(Image.open(t1))
    W = max(a2.shape[1], a1.shape[1])
    out = np.zeros((a2.shape[0] + a1.shape[0], W, 3), np.uint8)
    out[:] = INK
    out[:a2.shape[0], :a2.shape[1]] = a2
    out[a2.shape[0]:, :a1.shape[1]] = a1
    Image.fromarray(out).save(path)
    os.remove(t2); os.remove(t1)


def main(out=None, sheets=None, only=None, check=False):
    root = out or IMG
    n = 0
    report = []
    by_kind = {}
    jobs = scene_jobs()
    jobs = [(k, f) for k, f in jobs if not only or k in only]
    from multiprocessing import Pool
    with Pool(min(8, os.cpu_count() or 1)) as pool:                   # same output in any order: seeds come from the key
        made = pool.starmap(make_scene, jobs)
    for (key, srcf), (src, r, w, fam) in zip(jobs, made):
        base = srcf[:-4]
        for arr, suf in ((r, 'ruin'), (w, 'work')):
            nc = write(arr, os.path.join(root, 'scenes', f'{base}-{suf}.png'), fam, check)
            report.append((f'{base}-{suf}.png', nc, round(100 * float(visible(arr, src).mean()), 1)))
            n += 1
        by_kind.setdefault(kind_of(key) or key, []).append((key.replace('stop-', '').replace('_', ' '),
                                                            [Image.fromarray(r), Image.fromarray(w), Image.fromarray(src)]))
    for kind in HEADER_SPOTS:                                          # the stop headers (market: the town recipe's)
        if only and f'header-{kind}' not in only and 'headers' not in only:
            continue
        src, r, w, fam = make_scene(kind, f'stop-{kind}.png', header=True)
        for arr, suf in ((r, 'ruin'), (w, 'work')):
            nc = write(arr, os.path.join(root, 'scenes', f'stop-{kind}-{suf}.png'), fam, check)
            report.append((f'stop-{kind}-{suf}.png', nc, round(100 * float(visible(arr, src).mean()), 1)))
            n += 1
        by_kind.setdefault('headers', []).append((f'header {kind}', [Image.fromarray(r), Image.fromarray(w), Image.fromarray(src)]))
    if not only or 'small' in only:
        icons = []
        os.makedirs(os.path.join(root, 'stops'), exist_ok=True)
        for kind in KINDS:                                             # 48 x 48
            rgba = np.array(Image.open(os.path.join(IMG, 'stops', f'{kind}.png')).convert('RGBA'))
            fam = family(rgba[..., :3][rgba[..., 3] > 0][None])
            fam = {tuple(c) for c in np.unique(np.concatenate([fam, ruin_rgb(np.unique(rgba[..., :3].reshape(-1, 3), axis=0)[None], 1.15)[0]]), axis=0).tolist()}
            row = []
            for st in ('ruin', 'work'):
                ic = icon_state(rgba, st, sum(map(ord, kind + st)), kind)
                ic[..., :3] = snap(ic[..., :3], np.array(sorted(fam), np.uint8))
                vis = ic[..., :3][ic[..., 3] > 0]
                assert all(tuple(c) in fam for c in np.unique(vis, axis=0).tolist()), kind + st
                if not check:
                    Image.fromarray(ic, 'RGBA').save(os.path.join(root, 'stops', f'{kind}-{st}.png'), optimize=True)
                row.append(ic)
                n += 1
            row.append(rgba)
            icons.append((kind, row))
        os.makedirs(os.path.join(root, 'map'), exist_ok=True)
        for st, g in BADGE.items():                                    # 12 x 12 badges
            a = np.zeros((12, 12, 4), np.uint8)
            for j, rw in enumerate(g):
                for i, ch in enumerate(rw):
                    if ch != '.':
                        a[j, i, :3] = ALLP[ch]; a[j, i, 3] = 255
            if not check:
                Image.fromarray(a, 'RGBA').save(os.path.join(root, 'map', f'state-{st}.png'), optimize=True)
            n += 1
        for look in LOOKS:                                             # dress props
            for prop in DRESS:
                if not check:
                    Image.fromarray(dress_img(prop, look), 'RGBA').save(
                        os.path.join(root, 'scenes', f'here-stop-dress-{prop}-{look}.png'), optimize=True)
                n += 1
        if sheets:
            small_sheet(icons, os.path.join(sheets, 'contact-small.png'))
    if sheets:
        os.makedirs(sheets, exist_ok=True)
        for kind, rows in by_kind.items():
            kind_sheet(kind, rows, os.path.join(sheets, f'contact-{kind}.png'))
        if not check:
            prop_sheet(os.path.join(HERE, 'prop-sheet.png'))
    print(f'{"picture":52} colours  visible diff % (RGB distance >= 36)')
    for nm, nc, sh in report:
        print(f'{nm:52} {nc:7}  {sh:5}')
    print('pictures:', n)
    return n


def small_sheet(icons, path):
    """48 x 48 pictures at 4x and 1x, ruin / work / fixed, plus the badges and the dress props of the Maplewold."""
    os.makedirs(os.path.dirname(path), exist_ok=True)
    cell = 48 * 4 + 8
    W = 3 * cell * 4 + 40
    H = 3 * cell + 200
    a = np.zeros((H, W, 3), np.uint8)
    a[:] = (250, 246, 236)
    for i, (kind, row) in enumerate(icons):
        gx, gy = (i % 4) * (3 * cell + 10), (i // 4) * cell
        for j, ic in enumerate(row):
            im = Image.fromarray(ic, 'RGBA').resize((192, 192), Image.NEAREST)
            bg = Image.fromarray(a[gy:gy + 192, gx + j * cell:gx + j * cell + 192].copy())
            bg.paste(im, (0, 0), im)
            a[gy:gy + 192, gx + j * cell:gx + j * cell + 192] = np.array(bg)
    y = 3 * cell + 10
    x = 4
    for kind, row in icons:                                           # 1x row
        for ic in row:
            bg = Image.fromarray(a[y:y + 48, x:x + 48].copy())
            im = Image.fromarray(ic, 'RGBA')
            bg.paste(im, (0, 0), im)
            a[y:y + 48, x:x + 48] = np.array(bg)
            x += 50
        x += 10
        if x > W - 160:
            break
    Image.fromarray(a).save(path)
