#!/usr/bin/env python3
"""Creator-guide mockups: 5 animated 300x300 GIFs (100x100 hard-pixel art, x3).
Hearth Pop rules: 1px ink outline, hi/base/shade/deep ramps, no gradients, no AA.
Run: python3 tools/make_guide_mockups.py [outdir]"""
import math, os, sys
import numpy as np
from PIL import Image, ImageDraw

S, SC, N, MS = 100, 3, 24, 80
TAU = math.tau

def hx(h):
    h = h.lstrip('#'); return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))
INK, CREAM = hx('#2b1c26'), hx('#fff4d6')
def ramp(*a): return tuple(hx(c) for c in a)
EMBER = ramp('#ff8a5c', '#e8493b', '#b52e3f', '#6e2038')
GOLD = ramp('#ffe38a', '#f5b82e', '#d98322', '#8f4a1f')
MOSS = ramp('#c4e07a', '#7cc35a', '#3f9150', '#24544a')
SEA = ramp('#b6f0e0', '#5fc4c8', '#3a86b0', '#2a4a7a')
DUSK = ramp('#c9b2f0', '#8a6fd0', '#5a459e', '#35295f')
PETAL = ramp('#ffc4d8', '#f5809f', '#c94f84', '#7d2c5e')
WOOD = ramp('#e8b982', '#b97a4a', '#864c33', '#51302b')
STONE = ramp('#e2e0e6', '#aaa9b8', '#74758c', '#444663')
SKA = ramp('#ffe0bd', '#f0b98d', '#c98462', '#7a4036')
SKB = ramp('#d9a070', '#b57850', '#8a5638', '#55332a')
SKMINT = ramp('#e4fff0', '#b6ecd0', '#7cc3a8', '#3f7f7a')

# ---------- backgrounds (hard bands, palette cycling, loop-safe) ----------
def bg(pal, t, kind, arms=3, ring=7.0, warp=0.0, cx=49.5, cy=49.5):
    yy, xx = np.mgrid[0:S, 0:S].astype(float)
    dx, dy = xx - cx, yy - cy
    r, th = np.hypot(dx, dy), np.arctan2(dy, dx)
    L = len(pal)
    if kind == 'spiral':
        v = r / ring + arms * L * th / TAU + warp * np.sin(r * 0.25 - TAU * t) - t * L
    elif kind == 'rays':
        v = arms * L * th / TAU + r * 0.03 + warp * np.sin(r * 0.2 - TAU * t) + t * L
    elif kind == 'tunnel':
        v = 11 * np.log(r + 3) + arms * L * th / TAU - t * L
    else:  # kaleido
        a = np.abs((th % (TAU / 6)) - TAU / 12)
        x, y = r * np.cos(a), r * np.sin(a)
        v = x / ring + np.sin(y * 0.28 + TAU * t) * 1.6 + np.sin(x * 0.17 - TAU * t) * 1.2 - t * L
    idx = np.floor(v).astype(int) % L
    return np.array(pal, dtype=np.uint8)[idx]

class Layer:
    def __init__(self):
        self.im = Image.new('RGBA', (S, S), (0, 0, 0, 0)); self.d = ImageDraw.Draw(self.im)
    def px(self, x, y, c):
        if 0 <= x < S and 0 <= y < S: self.d.point((int(x), int(y)), fill=c + (255,))
    def rect(self, x0, y0, x1, y1, c): self.d.rectangle([round(x0), round(y0), round(x1), round(y1)], fill=c + (255,))
    def ell(self, cx, cy, rx, ry, c):
        rx, ry = max(rx, .5), max(ry, .5); self.d.ellipse([round(cx - rx), round(cy - ry), round(cx + rx), round(cy + ry)], fill=c + (255,))
    def poly(self, pts, c): self.d.polygon([(round(x), round(y)) for x, y in pts], fill=c + (255,))
    def line(self, x0, y0, x1, y1, c, w=1): self.d.line([round(x0), round(y0), round(x1), round(y1)], fill=c + (255,), width=w)
    def ball(self, cx, cy, rx, ry, r):
        self.ell(cx, cy, rx, ry, r[2])
        self.ell(cx - 1, cy - 1, rx - 1.5, ry - 1.5, r[1])
        self.ell(cx - rx * .35, cy - ry * .4, max(rx * .28, .8), max(ry * .26, .8), r[0])
    def eye(self, cx, cy, skin, blink=False, lx=0, ly=0, iris=None):
        cx, cy = round(cx), round(cy)
        if blink:
            self.rect(cx - 2, cy - 1, cx + 2, cy + 1, skin); self.line(cx - 2, cy, cx + 2, cy, INK); return
        self.rect(cx - 1, cy - 2, cx + 1, cy + 2, CREAM); self.rect(cx - 2, cy - 1, cx + 2, cy + 1, CREAM)
        self.rect(cx - 1 + lx, cy - 1 + ly, cx + 1 + lx, cy + 1 + ly, iris or INK)
        if iris: self.px(cx + lx, cy + ly, INK)
        self.px(cx - 1 + lx, cy - 1 + ly, CREAM)
    def spark(self, x, y, c=CREAM, big=False):
        x, y = round(x), round(y)
        self.px(x, y, c); self.px(x - 1, y, c); self.px(x + 1, y, c); self.px(x, y - 1, c); self.px(x, y + 1, c)
        if big: self.px(x - 2, y, c); self.px(x + 2, y, c); self.px(x, y - 2, c); self.px(x, y + 2, c)

def compose(bgarr, mid, char):
    out = bgarr.copy()
    if mid is not None:
        a = np.array(mid.im); m = a[..., 3] > 0; out[m] = a[..., :3][m]
    a = np.array(char.im); m = a[..., 3] > 0
    d = m.copy(); d[1:] |= m[:-1]; d[:-1] |= m[1:]; d[:, 1:] |= m[:, :-1]; d[:, :-1] |= m[:, 1:]
    out[d & ~m] = INK; out[m] = a[..., :3][m]
    return Image.fromarray(out)

def wing(L, sx, sy, sgn, ang, ln, wd, cols, f=1.0, veins=False):
    ca, sa = math.cos(ang), math.sin(ang)
    def P(k, sc):
        a = TAU * k / 20; ex, ey = (ln * .5) * (1 + math.cos(a)) * sc, wd * math.sin(a) * sc
        return (sx + sgn * (ex * ca - ey * sa) * f, sy + (ex * sa + ey * ca))
    for sc, c in ((1, cols[2]), (.86, cols[1]), (.55, cols[0])):
        L.poly([P(k, sc) for k in range(20)], c)
    if veins:
        for q in (.3, .5, .7):
            x0, y0 = P(0, 1); x1, y1 = P(10, 1); L.line(sx, sy, sx + sgn * (ln * q * ca) * f, sy + ln * q * sa, cols[2])

def sm(x): x = max(0, min(1, x)); return x * x * (3 - 2 * x)
def wave(t, k, ph=0): return math.sin(TAU * (t * k + ph))

def tentacle(L, x0, y0, ang, ln, t, ph, rampc, w0=3, tip=None, bend=7, k=1):
    pts = []
    for i in range(14):
        s = i / 13
        a = ang + bend * 0.04 * math.sin(TAU * (t * k + ph) + s * 5) * (s + .3)
        x = x0 + math.sin(a) * ln * s + 4 * s * math.sin(TAU * (t * k + ph) + s * 4)
        y = y0 + math.cos(a) * ln * s
        pts.append((x, y, w0 * (1 - s * .75) + .5))
    for x, y, w in pts: L.ell(x, y, w, w, rampc[2])
    for x, y, w in pts: L.ell(x - .6, y - .6, max(w - 1, .5), max(w - 1, .5), rampc[1])
    for x, y, w in pts[::3]: L.px(x - w * .4, y - w * .4, rampc[0])
    if tip:
        x, y, _ = pts[-1]; L.ell(x, y, 1.6, 1.6, tip); L.px(x, y, CREAM)

# ====================== 1. THE MOTH-WEAVER ======================
def m1(t):
    B = bg([hx(c) for c in ('#241a44', '#35295f', '#5a459e', '#35295f', '#241a44', '#4a1f4f', '#7d2c5e', '#4a1f4f')], t, 'spiral', 2, 8, 1.2)
    mid, L = Layer(), Layer()
    f = .72 + .28 * math.cos(TAU * t * 2)
    for sgn in (-1, 1):
        wing(L, 50 + sgn * 3, 46, sgn, -.5, 44, 17, PETAL, f)
        wing(L, 50 + sgn * 3, 50, sgn, .45, 30, 11, PETAL, f)
        ex, ey = 50 + sgn * 27 * f, 33
        L.ell(ex, ey, 5 * f + 1, 5, DUSK[3]); L.ell(ex, ey, 3.5 * f + .5, 3.5, GOLD[1]); L.ell(ex, ey, 1.5, 1.5, INK); L.px(ex - 1, ey - 1, CREAM)
    # robe
    L.poly([(40, 58), (60, 58), (68, 90), (32, 90)], DUSK[1]); L.poly([(54, 58), (60, 58), (68, 90), (52, 90)], DUSK[2])
    for i in range(5): L.px(40 + i * 5 + (t * 24) % 5, 70 + (i * 7) % 15, GOLD[0])
    L.rect(38, 66, 62, 68, GOLD[1]); L.rect(47, 65, 53, 69, GOLD[0]); L.px(50, 67, GOLD[3])
    # beard of threads
    for i in range(8):
        x0 = 42 + i * 2.3
        for y in range(48, 72 + (i % 3) * 5):
            x = x0 + 2.2 * math.sin(TAU * t + i * .9 + y * .13) * (y - 46) / 20
            L.px(x, y, CREAM if (i + y // 3) % 2 else GOLD[0]); L.px(x + 1, y, DUSK[0] if i % 2 else GOLD[1])
    # hat
    sw = 3 * wave(t, 1)
    L.poly([(36, 36), (64, 36), (56 + sw * .3, 20), (52 + sw * .8, 6), (44 + sw, 3), (42 + sw, 8), (44, 20)], DUSK[2])
    L.poly([(38, 35), (56, 35), (52 + sw * .5, 20), (47 + sw * .8, 8), (44 + sw, 5), (43, 14)], DUSK[1])
    L.ell(50, 36, 17, 3, DUSK[3]); L.ell(50, 35, 16, 2, DUSK[2])
    L.ell(50 + sw * .3, 24, 6, 5, DUSK[3])
    L.eye(50 + sw * .3, 24, DUSK[3], blink=.46 < t < .52, lx=round(2 * wave(t, 1)), iris=GOLD[1])
    # face
    L.ball(50, 43, 9, 7, SKA); L.ball(50, 46, 3, 3, SKB)
    for sgn in (-1, 1): L.eye(50 + sgn * 5, 42, SKA[1], blink=.46 < t < .5, lx=round(wave(t, 1)))
    L.px(44, 46, PETAL[1]); L.px(56, 46, PETAL[1])
    # hands + travelling thread
    for sgn in (-1, 1):
        hx0, hy0 = 50 + sgn * 22, 70 + 2 * wave(t, 1, .25 * sgn)
        for xx in range(0, 30):
            x = hx0 + sgn * xx; y = hy0 + 4 * math.sin(xx * .35 - TAU * t * 2 + (0 if sgn < 0 else 1))
            if 0 <= x < S: mid.px(x, y, GOLD[0] if xx % 4 else CREAM); mid.px(x, y + 1, GOLD[2])
        L.ball(hx0, hy0, 4, 4, SKA)
    for i in range(6):
        a = TAU * (t + i / 6); mid.spark(50 + 44 * math.cos(a), 46 + 38 * math.sin(a), (GOLD[0], CREAM, SEA[0])[i % 3], big=i % 2 == 0)
    return compose(B, mid, L)

# ====================== 2. THE SPORE-SAGE ======================
def m2(t):
    B = bg([hx(c) for c in ('#163038', '#24544a', '#2a4a7a', '#24544a', '#35295f', '#2a4a7a')], t, 'spiral', 0, 6, 2.2)
    mid, L = Layer(), Layer()
    for i in range(16):
        y = 100 - ((t + i / 16) * 112) % 112; x = 50 + (14 + (i * 7) % 28) * math.sin(TAU * (t + i * .37)) * (1 if i % 2 else -1)
        mid.spark(x, y, (MOSS[0], SEA[0], CREAM, GOLD[0])[i % 4], big=i % 5 == 0)
    L.ell(50, 96, 46, 12, MOSS[3]); L.ell(50, 94, 44, 10, MOSS[2]); L.ell(46, 92, 38, 7, MOSS[1])
    for i, (x, y, r) in enumerate([(12, 86, 5), (88, 84, 6), (24, 92, 3), (76, 92, 4), (6, 94, 3)]):
        b = 1.2 * wave(t, 1, i * .2)
        L.rect(x - 1, y - 2, x + 1, y + 6, CREAM); L.ell(x, y - 2 + b, r, r * .7, EMBER[1]); L.px(x - 1, y - 3 + b, CREAM)
    # body
    L.ball(50, 76, 13, 13, MOSS); L.rect(38, 78, 62, 80, GOLD[2]); L.rect(47, 77, 53, 81, GOLD[0])
    for sgn in (-1, 1): L.ball(50 + sgn * 17, 76 + 2 * wave(t, 1, .25 * sgn), 4, 4, SKB)
    # held glowing spore
    sr = 3 + 1.5 * (1 + wave(t, 2)) / 2
    mid.ell(50, 90, sr + 3, sr + 3, SEA[2]); L.ell(50, 88, sr, sr, SEA[0]); L.ell(50, 88, sr - 1.5, sr - 1.5, CREAM)
    # face
    L.ball(50, 52, 9, 8, SKB); L.ball(50, 55, 3, 3, SKA)
    for sgn in (-1, 1): L.eye(50 + sgn * 5, 51, SKB[1], blink=.6 < t < .65, lx=round(wave(t, 1)), ly=1)
    L.poly([(44, 60), (56, 60), (53, 68 + 1.5 * wave(t, 2)), (50, 71), (47, 68 + 1.5 * wave(t, 2))], CREAM)
    L.line(46, 59, 54, 59, SKB[3])
    # cap
    p = 1 + .04 * wave(t, 1)
    Y = -9
    L.ell(50, 40 + Y, 31 * p, 7, EMBER[3]); L.ell(50, 36 + Y, 31 * p, 18 * p, EMBER[2]); L.ell(49, 35 + Y, 30 * p, 17 * p, EMBER[1])
    L.ell(41, 28 + Y, 12, 5, EMBER[0])
    for i, (x, y, r) in enumerate([(24, 28, 4), (76, 27, 5), (33, 15, 3), (66, 15, 4), (82, 33, 2)]):
        L.ell(x, y, r + .9 * wave(t, 1, i * .2), r * .7 + .5, CREAM); L.px(x - 1, y - 1, CREAM)
    # third eye in cap
    o = sm(abs(wave(t, 1, .1)) * 2.2)
    L.ell(50, 24, 8, 6, EMBER[3])
    if o > .25:
        L.ell(50, 24, 7, 5 * o + 1, CREAM); L.ell(50 + 2 * wave(t, 1), 24, 3, 3 * o + .5, GOLD[1]); L.ell(50 + 2 * wave(t, 1), 24, 1, 1, INK); L.px(48, 22, CREAM)
    else: L.line(43, 24, 57, 24, INK)
    return compose(B, mid, L)

# ====================== 3. THE HOLLOW ELDER ======================
GLYPHS = ['10101,01110,11111,01110,10101', '11100,00100,11111,00100,00111', '01110,10001,10101,10001,01110', '10001,01010,00100,01010,10001', '11110,10001,11110,10000,10000', '00100,01110,00100,01110,00100']
def m3(t):
    B = bg([hx(c) for c in ('#2b1c26', '#51302b', '#6e2038', '#51302b', '#8f4a1f', '#51302b')], t, 'rays', 2, 0, 2.5)
    mid, L = Layer(), Layer()
    for i in range(8):
        a = TAU * (t / 2 + i / 8)
        gx, gy = 50 + 43 * math.cos(a), 50 + 42 * math.sin(a)
        if 2 < gx < 96 and 2 < gy < 96 and (i + int(t * 8)) % 7:
            g = GLYPHS[i % 6].split(',')
            for yy, row in enumerate(g):
                for xx, ch in enumerate(row):
                    if ch == '1': mid.px(gx - 2 + xx, gy - 2 + yy, GOLD[0] if (i + int(t * 6)) % 2 else CREAM)
            mid.ell(gx, gy, 6, 6, WOOD[3]) if False else None
    # roots
    for i, (x, a) in enumerate([(30, -1.3), (38, -.8), (62, .8), (70, 1.3)]):
        tentacle(L, x, 88, a, 20, t, i * .25, WOOD, 3, None, 4, 1)
    # trunk
    L.poly([(32, 88), (36, 40), (44, 32), (56, 32), (64, 40), (68, 88)], WOOD[2])
    L.poly([(32, 88), (36, 40), (44, 32), (52, 32), (50, 88)], WOOD[1])
    for x in (36, 41, 58, 62, 65):
        for y in range(46 + x % 5, 86, 6): L.line(x, y, x, y + 3, WOOD[3])
    L.poly([(34, 70), (40, 56), (40, 80)], WOOD[0]) if False else None
    L.ell(60, 70, 4, 6, WOOD[3]); L.ell(60, 70, 2, 4, MOSS[3])   # knot hole
    for y in range(40, 86, 5): L.px(38, y, WOOD[0])
    # face in bark
    L.ball(50, 46, 15, 11, WOOD)
    L.ell(50, 36, 14, 3, WOOD[3])
    L.ball(50, 51, 4, 5, WOOD); L.px(49, 54, WOOD[3]); L.px(51, 54, WOOD[3])
    # three glowing eyes
    glow = .5 + .5 * wave(t, 2)
    for ex, ey in ((41, 43), (59, 43), (50, 36)):
        L.ell(ex, ey, 4, 3, WOOD[3]); L.ell(ex, ey, 3, 2, GOLD[1] if glow > .5 else GOLD[0])
        L.px(ex + round(wave(t, 1)), ey, INK)
        if ey == 43: L.px(ex + round(wave(t, 1)), ey + 1, INK)
    L.rect(44, 59, 56, 59, WOOD[3])
    # acorn-cap hat
    L.ell(50, 28, 19, 8, WOOD[3]); L.ell(50, 27, 18, 7, WOOD[2]); L.ell(46, 25, 12, 5, WOOD[1])
    for yy in range(21, 34, 2):
        for xx in range(34 + (yy // 2) % 2, 67, 2):
            if abs(xx - 50) < 17 - abs(yy - 27) * .6: L.px(xx, yy, WOOD[2] if xx < 50 else WOOD[3])
    L.rect(48, 14, 52, 22, WOOD[2]); L.rect(48, 12, 52, 14, WOOD[3]); L.px(49, 15, WOOD[0])
    L.ell(55 + 3 * wave(t, 1), 11, 3, 2, MOSS[1]); L.px(54 + 3 * wave(t, 1), 10, MOSS[0])
    # root-tentacle beard
    for i, (x, a, w) in enumerate([(40, -.35, 3), (45, -.1, 4), (50, .05, 4), (55, .15, 4), (60, .4, 3)]):
        tentacle(L, x, 56, a, 24 + (i % 2) * 6, t, i * .21, WOOD, w, MOSS[0] if i % 2 else GOLD[0], 9, 1)
    for i in range(6):
        mid.spark(10 + (i * 17 + t * 100) % 80, 100 - ((t + i / 6) * 100) % 100, MOSS[0] if i % 2 else GOLD[0])
    return compose(B, mid, L)

# ====================== 4. THE LANTERN-FEY ======================
def m4(t):
    B = bg([hx(c) for c in ('#120d24', '#1d1638', '#120d24', '#2a2060', '#120d24', '#1f3a6a')], t, 'tunnel', 1)
    mid, L = Layer(), Layer()
    for i, (x, y, s) in enumerate([(12, 14, 1), (86, 12, 1.2), (8, 52, .9), (92, 48, 1), (14, 86, 1.1), (86, 86, 1)]):
        o = sm(.5 + 1.2 * wave(t, 1, i * .17))
        w, h = int(9 * s), max(1, int(5 * s * o))
        if o > .08:
            mid.ell(x, y, w, h + 1, SEA[3]); mid.ell(x, y, w - 1, h, CREAM if o > .5 else SEA[0])
            mid.ell(x + 3 * wave(t, 1, i * .3), y, 2, h, INK) if h > 1 else None
            mid.px(x - 2, y - 1, CREAM)
        else: mid.line(x - w, y, x + w, y, SEA[2])
    # lantern glow rings
    lx, ly = 74, 52 + 2 * wave(t, 1)
    for k in range(3):
        r = ((t * 1 + k / 3) % 1) * 30 + 6
        for a in range(0, 360, 7):
            mid.px(lx + r * math.cos(math.radians(a)), ly + r * math.sin(math.radians(a)), GOLD[0] if k % 2 else SEA[0])
    # wings: four dragonfly
    fl = .55 + .45 * abs(math.cos(TAU * t * 2))
    for sgn in (-1, 1):
        wing(L, 50 + sgn * 3, 50, sgn, -.55 + .25 * math.cos(TAU * t * 2), 40, 9, SEA, fl, True)
        wing(L, 50 + sgn * 3, 54, sgn, .5 - .25 * math.cos(TAU * t * 2), 32, 7, SEA, fl, True)
    # cloak
    L.poly([(42, 50), (58, 50), (66, 92), (34, 92)], DUSK[2]); L.poly([(42, 50), (50, 50), (50, 92), (34, 92)], DUSK[1])
    for i in range(7): L.px(38 + (i * 5) % 22, 62 + (i * 9) % 26, CREAM if (i + int(t * 6)) % 3 else GOLD[0])
    L.rect(40, 66, 60, 67, GOLD[2])
    # staff + lantern
    L.line(66, 94, 72, 46, WOOD[2], 2); L.px(65, 90, WOOD[0])
    L.rect(70, 44, 78, 46, STONE[2]); L.rect(70, ly + 4, 78, ly + 6, STONE[2])
    L.rect(70, ly - 4 + 2, 78, ly + 4, SEA[1]); L.rect(71, ly - 2 + 2, 77, ly + 3, CREAM)
    fx = 74 + round(wave(t, 2)); L.poly([(fx, ly - 2 + 2), (fx + 2, ly + 2), (fx - 2, ly + 2)], GOLD[1]); L.px(fx, ly + 1, GOLD[0])
    L.px(71, ly, SEA[0])
    # hood hat (drooping) + antlers
    sw = 2 * wave(t, 1)
    for sgn in (-1, 1):
        for b in range(3):
            tentacle(L, 50 + sgn * (5 + b * 2), 24 - b * 2, sgn * (.9 - b * .35), 18 - b * 3, t, b * .15, WOOD, 1.6, GOLD[0] if b == 2 else None, 0, 1) if False else None
        L.line(50 + sgn * 6, 26, 50 + sgn * 14, 14, WOOD[2], 2); L.line(50 + sgn * 11, 19, 50 + sgn * 19, 18, WOOD[2]); L.line(50 + sgn * 14, 14, 50 + sgn * 16, 6, WOOD[2])
        L.px(50 + sgn * 19, 17, GOLD[0] if int(t * 4) % 2 else CREAM); L.px(50 + sgn * 16, 5, GOLD[0] if int(t * 4) % 2 == 0 else CREAM)
        L.px(50 + sgn * 13, 15, WOOD[0])
    L.poly([(38, 38), (62, 38), (60, 27), (50 + sw, 14), (40, 27)], DUSK[3]); L.poly([(40, 37), (50, 37), (50 + sw * .5, 17), (42, 28)], DUSK[2])
    L.poly([(50 + sw, 14), (58 + sw * 2, 12), (66 + sw * 2, 20 + sw), (58 + sw * 2, 17)], DUSK[2])
    L.px(66 + sw * 2, 20 + sw, GOLD[0])
    # face
    L.ball(50, 41, 8, 7, SKMINT); L.ball(50, 44, 2, 2, SKMINT)
    for sgn in (-1, 1): L.eye(50 + sgn * 4, 40, SKMINT[1], blink=.8 < t < .86, lx=round(2 * wave(t, 1)), iris=SEA[2])
    L.px(46, 44, PETAL[1]); L.px(54, 44, PETAL[1])
    L.ball(50 + 22 * 0 + 24, ly + 8, 3, 3, SKMINT)
    for i in range(7):
        a = TAU * (t + i / 7); mid.spark(50 + 42 * math.cos(a * 1), 50 + 38 * math.sin(a * 1), GOLD[0] if i % 2 else SEA[0])
    return compose(B, mid, L)

# ====================== 5. THE MANY-FACED POTTER ======================
STAGES = [dict(sk=SKA, ear=3, eyes=2, nose=3, beard=7, hat='cone', hc=EMBER),
          dict(sk=SKMINT, ear=11, eyes=2, nose=1.4, beard=0, hat='crown', hc=PETAL),
          dict(sk=DUSK, ear=6, eyes=4, nose=0, beard=0, hat='tent', hc=MOSS)]
def lerp(a, b, f): return a + (b - a) * f
def m5(t):
    B = bg([hx(c) for c in ('#35295f', '#7d2c5e', '#f5809f', '#8f4a1f', '#f5b82e', '#3f9150', '#3a86b0', '#5a459e')], t, 'kaleido', 0, 6)
    mid, L = Layer(), Layer()
    u = t * 3; k = int(u) % 3; f = sm((u % 1 - .35) / .5)
    A, Bn = STAGES[k], STAGES[(k + 1) % 3]
    cur = Bn if f > .5 else A
    sq = 1 + .14 * math.sin(math.pi * f); sq2 = 1 / sq
    ear, nose, beard = lerp(A['ear'], Bn['ear'], f), lerp(A['nose'], Bn['nose'], f), lerp(A['beard'], Bn['beard'], f)
    cx, cy = 50, 44 + 2 * wave(t, 3)
    # wheel
    L.ell(50, 90, 30, 7, STONE[3]); L.ell(50, 88, 30, 7, STONE[1]); L.ell(50, 87, 28, 5, STONE[0])
    for i in range(5):
        a = TAU * (t * 3 + i / 5); L.px(50 + 24 * math.cos(a), 87 + 4 * math.sin(a), STONE[2])
    L.ball(50, 82, 14, 6, cur['sk']); L.rect(45, 56, 55, 78, cur['sk'][2]); L.rect(45, 56, 50, 78, cur['sk'][1])
    # ears
    for sgn in (-1, 1):
        e = ear + 1.5 * wave(t, 3, .2)
        L.poly([(cx + sgn * 12, cy - 1), (cx + sgn * (12 + e), cy - 5 - e * .25), (cx + sgn * 12, cy + 4)], cur['sk'][2])
        L.poly([(cx + sgn * 12, cy), (cx + sgn * (11 + e), cy - 4 - e * .25), (cx + sgn * 12, cy + 2)], cur['sk'][1])
    # head
    rx, ry = 14 * sq, 12 * sq2
    L.ball(cx, cy, rx, ry, cur['sk'])
    # nose
    if nose > .5: L.ball(cx, cy + 3, nose, nose, SKB if cur['sk'] is SKA else cur['sk'])
    # eyes
    n = cur['eyes']; blink = .9 < t < .95
    pos = [(-5, -3), (5, -3)] if n == 2 else [(-6, -4), (6, -4), (-3, 2), (3, 2)]
    for ex, ey in pos:
        L.eye(cx + ex, cy + ey, cur['sk'][1], blink=blink, lx=round(wave(t, 1)), iris=GOLD[1] if n == 4 else (SEA[2] if n == 2 and cur['sk'] is SKMINT else None))
    if n == 4: L.rect(cx - 4, cy + 6, cx + 4, cy + 6, INK); L.px(cx - 5, cy + 5, INK); L.px(cx + 5, cy + 5, INK)
    # beard
    if beard > 1:
        L.poly([(cx - 8, cy + 4), (cx + 8, cy + 4), (cx + 4, cy + 4 + beard + 1), (cx, cy + 6 + beard), (cx - 4, cy + 4 + beard + 1)], CREAM)
        L.poly([(cx + 1, cy + 4), (cx + 8, cy + 4), (cx + 4, cy + 4 + beard), (cx + 1, cy + 4 + beard * .7)], STONE[0])
    # hat
    h = cur['hat']; hc = cur['hc']; ty = cy - ry
    if h == 'cone':
        L.poly([(cx - 11, ty + 3), (cx + 11, ty + 3), (cx + 3, ty - 14), (cx + 6 + 2 * wave(t, 3), ty - 22)], hc[2])
        L.poly([(cx - 10, ty + 2), (cx + 2, ty + 2), (cx + 1, ty - 12), (cx + 6 + 2 * wave(t, 3), ty - 21)], hc[1])
        L.ell(cx, ty + 3, 13, 2, hc[3]); L.ell(cx, ty + 2, 12, 1.5, hc[2])
    elif h == 'crown':
        for i in range(7):
            a = math.pi + i * math.pi / 6; px_, py_ = cx + 12 * math.cos(a), ty + 4 + 9 * math.sin(a)
            L.ell(px_, py_ - 1, 3.2, 3.2, PETAL[1] if i % 2 else GOLD[1]); L.px(px_, py_ - 1, CREAM)
        L.rect(cx - 10, ty + 2, cx + 10, ty + 4, MOSS[2])
    else:
        for i in range(5):
            tentacle(L, cx - 8 + i * 4, ty + 3, math.pi + (i - 2) * .5, 15, t, i * .2, MOSS, 2.4, GOLD[0], 6, 3)
    # hands
    for sgn in (-1, 1):
        hxp = cx + sgn * (31 - 2 * math.sin(math.pi * f)) + 2 * wave(t, 3, .25)
        hyp = cy + 6 + 3 * wave(t, 3, .5 * (sgn > 0))
        L.ball(hxp, hyp, 5, 5, GOLD); L.ell(hxp - sgn * 5, hyp - 1, 2, 2, GOLD[1])
        for q in range(4): mid.px(hxp - sgn * (8 + q * 2), hyp + 2 * math.sin(q + TAU * t * 3), CREAM)
    for i in range(5):
        a = TAU * (-t * 2 + i / 5); mid.spark(50 + 44 * math.cos(a), 46 + 36 * math.sin(a), (CREAM, GOLD[0], PETAL[0], SEA[0], MOSS[0])[i], big=True)
    return compose(B, mid, L)

MOCKS = [('1-moth-weaver', m1, 'The Moth-Weaver: threads, hat-eye, eyespot wings'),
         ('2-spore-sage', m2, 'The Spore-Sage: toadstool cap, third eye, rising spores'),
         ('3-hollow-elder', m3, 'The Hollow Elder: bark face, three eyes, root beard, rune ring'),
         ('4-lantern-fey', m4, 'The Lantern-Fey: antlers, dragonfly wings, watching dark'),
         ('5-many-faced-potter', m5, 'The Many-Faced Potter: shapes gnome, fey, eldritch faces')]

def save(name, fn, out):
    fr = [fn(i / N).resize((S * SC, S * SC), Image.NEAREST).convert('P', palette=Image.ADAPTIVE, colors=256) for i in range(N)]
    p = os.path.join(out, f'creator-guide-{name}.gif')
    fr[0].save(p, save_all=True, append_images=fr[1:], duration=MS, loop=0, disposal=1, optimize=False)
    return p

if __name__ == '__main__':
    out = sys.argv[1] if len(sys.argv) > 1 else 'art-creator-guide'
    os.makedirs(out, exist_ok=True)
    for name, fn, _ in MOCKS: print(save(name, fn, out))
    rows = ''.join(f'<figure><img src="creator-guide-{n}.gif" width="300" height="300" style="image-rendering:pixelated"><figcaption>{d}</figcaption></figure>' for n, _, d in MOCKS)
    open(os.path.join(out, 'index.html'), 'w').write(f'<!doctype html><meta charset=utf-8><title>Creator guide mockups</title><body style="background:#2a1a10;color:#f2e4c0;font:14px sans-serif;display:flex;flex-wrap:wrap;gap:16px;padding:16px">{rows}')
