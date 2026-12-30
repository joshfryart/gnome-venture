#!/usr/bin/env python3
"""Gnome Venture - World map v2 underlay ("Delve down", lit and layered), the five regions of the rework.

Native 640x360 pixel art, fixed palette (<=48 colours), no anti-aliasing.
The painter of the 14-region map (3.0.10), with five big caverns, one to a level band. It
paints only the underlay: strata, fog bands, cavern floors in their band
colours (rim light, halo, landmarks), the Mossbottom Market island, roots at the
top and stalagmites at the bottom. No labels, ruler, legend, seals, START tag,
hub-link badges or routes: the game draws those on top, from the layout JSON.

Writes (repo-relative):
  game/assets/img/scenes/map2-world.png         640x360 underlay
  game/includes/data/world_v2_layout.json      cavern ellipses, hub, ruler, route polylines, lost roads
"""
import json, math, os, random
import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, '..', '..'))
W, H = 640, 360
random.seed(11)
rng = np.random.default_rng(11)


def hx(s):
    return tuple(int(s[i:i + 2], 16) for i in (1, 3, 5))


# ---------------------------------------------------------------- palette
PAL = {k: hx(v) for k, v in {
    'K': '#07050a',
    'S0': '#100b0d', 'S1': '#1a1311', 'S2': '#261b14', 'S3': '#33241a',
    'S4': '#44301f', 'S5': '#5a3f26', 'S6': '#7a5632',
    'D1': '#13111c', 'D2': '#1c1927', 'D3': '#272334', 'D4': '#353045',
    'FOG': '#4b4a60',
    'T1': '#8fd14f', 't1': '#34552a', 'T2': '#5ec4e8', 't2': '#214a5e',
    'T3': '#f2c94c', 't3': '#5e4a1c', 'T4': '#f08a3c', 't4': '#633319',
    'T5': '#b58cf0', 't5': '#3f2f63',
    'CR': '#fff3cf', 'GD': '#ffc857',
    'MY': '#b5a57c', 'MD': '#6e6652',
    'NW': '#7df0c0', 'ND': '#2f8f7a',
    'RD': '#d8402f', 'RK': '#8a1f1c', 'RH': '#ff8a6a',
    'GM': '#4f9a3a', 'GK': '#2a5c2e',
    'SN': '#e6cf8a', 'SD': '#c2a05a',
    'RE': '#b5482a',
    'AS': '#6e6a70', 'AL': '#a8a3a8',
    'WA': '#3f9fd0', 'WL': '#9be3f2',
    'PK': '#f29ac0', 'PL': '#ffd3e2',
    'WH': '#f6f6ee',
}.items()}
assert len(PAL) <= 48
TIER_C = {1: ('T1', 't1'), 2: ('T2', 't2'), 3: ('T3', 't3'), 4: ('T4', 't4'), 5: ('T5', 't5')}

img = np.zeros((H, W, 3), np.uint8)
yy, xx = np.mgrid[0:H, 0:W]
B4 = np.array([[0, 8, 2, 10], [12, 4, 14, 6], [3, 11, 1, 9], [15, 7, 13, 5]])
BAY = (B4[yy % 4, xx % 4] + 0.5) / 16.0
BAY2 = (B4[(yy + 1) % 4, (xx + 2) % 4] + 0.5) / 16.0


def put(x, y, c):
    x = int(x); y = int(y)
    if 0 <= x < W and 0 <= y < H:
        img[y, x] = PAL[c]


def rect(x0, y0, x1, y1, c):
    img[max(0, y0):min(H, y1 + 1), max(0, x0):min(W, x1 + 1)] = PAL[c]


def paint(mask, c):
    img[mask] = PAL[c]


def vnoise(scale, seed):
    r = np.random.default_rng(seed)
    gh, gw = H // scale + 3, W // scale + 3
    g = r.random((gh, gw))
    fy = yy / scale; fx = xx / scale
    iy = fy.astype(int); ix = fx.astype(int)
    ty = fy - iy; tx = fx - ix
    ty = ty * ty * (3 - 2 * ty); tx = tx * tx * (3 - 2 * tx)
    a = g[iy, ix] * (1 - tx) + g[iy, ix + 1] * tx
    b = g[iy + 1, ix] * (1 - tx) + g[iy + 1, ix + 1] * tx
    return a * (1 - ty) + b * ty


# ---------------------------------------------------------------- sprites
LET = {'k': 'K', 'g': 'GM', 'G': 'T1', 'd': 'GK', 'r': 'RD', 'R': 'RK', 'h': 'RH', 'o': 'T4', 'y': 'GD',
       'c': 'CR', 'w': 'WH', 'b': 'S5', 'B': 'S6', 'p': 'PK', 'P': 'PL', 'a': 'AS', 'A': 'AL', 'u': 'WA',
       'U': 'WL', 's': 'SN', 'S': 'SD', 'v': 'T5', 't': 'NW', 'e': 'RE', 'n': 'ND', '1': 'S1', '2': 'S2',
       '3': 'S3', 'D': 't1'}


def spr(x, y, rows, over=None, k=1):
    """draw a sprite k times its size, bottom-centre at (x, y)."""
    h = len(rows); w = len(rows[0])
    x0, y0 = x - w * k // 2, y - h * k + 1
    for r, row in enumerate(rows):
        for q, ch in enumerate(row):
            if ch == '.':
                continue
            c = (over or {}).get(ch, LET[ch])
            for i in range(k * k):
                put(x0 + q * k + i % k, y0 + r * k + i // k, c)


TREE = ['..kkkk..', '.kGGggk.', 'kGGggggk', 'kGggggdk', 'kggggddk', '.kgdddk.', '..kbbk..', '..kbBk..', '..kkkk..']
TREE_S = ['.kkkk.', 'kGGgdk', 'kGggdk', '.kddk.', '.kbbk.', '.kkkk.']
BIGTREE = ['...kkkkkk...', '.kkGGGgggkk.', 'kGGGggggggdk', 'kGGgggggdddk', 'kggggdgdddkk', '.kkddkbkddk.',
           '...kkkbkkk..', '....kbBk....', '....kbBk....', '....kkkk....']
ACACIA = ['..kkkkkkkk..', '.kGGGgggggk.', 'kGggggggdddk', '.kkkkbkkkkk.', '..kbkbk.....', '...kbbk.....',
          '....kbk.....', '....kbk.....', '....kkk.....']
BIRCH = ['.kkkk.', 'kGGgdk', 'kGggdk', 'kggddk', '.kwkk.', '.kwk..', '.kak..', '.kwk..', '.kkk..']
PALM = ['.kk...kk.', 'kGgk.kgdk', '.kggkggk.', 'kgkkbkkgk', 'kk.kbk.kk', '...kBk...', '..kbk....', '..kbk....',
        '..kkk....']
SHROOM = ['..kkkk..', '.krwrrk.', 'krrrrwrk', 'kkkcckkk', '..kcSk..', '..kkkk..']
VOLCANO = ['....hy.y...', '...kyoyk...', '..kaoyoak..', '..kaAoaak..', '.kaAaaoaak.', 'kaAaaaaaaak', 'kkkkkkkkkkk']
VOLC_S = ['...yo...', '..kook..', '.k1aa1k.', 'k1a1111k', 'kkkkkkkk']
PEAK = ['....kk....', '...kwwk...', '..kwwAak..', '..kwAaak..', '.kAAaaaak.', 'kAAaaaaaak', 'kkkkkkkkkk']
PEAK_S = ['...kk...', '..kwAk..', '.kwAaak.', 'kAAaaaak', 'kkkkkkkk']
CRYSTAL = ['..k..', '.kUk.', 'kUuuk', 'kUuuk', 'kUunk', '.kkk.']
STONE = ['.kkkk.', 'kAAaak', 'kAaaak', 'kkkkkk']
MENHIR = ['.kk.', 'kAak', 'kAak', 'kAak', 'kaak', 'kkkk']
COLUMN = ['kkkkk', 'kwwAk', '.kwk.', '.kAk.', '.kwk.', '.kAk.', 'kwwAk', 'kkkkk']
CORAL = ['k.k.k.k', 'pkpkPkp', 'kpkpkpk', '.kpPpk.', '..kpk..', '..kkk..']
MAIZE = ['.ky.', 'kGyk', 'kgGk', 'kygk', 'kgGk', '.kk.']
MOUND = ['..kk..', '.kehk.', '.keek.', 'keeRek', 'kkkkkk']
GNOME = ['....k....', '...krk...', '..krhrk..', '..krrrk..', '.krrrrrk.', '.kkssskk.', '.kwwwwkk.',
         'kuwwwukyk', '.kuuuukck', '.kbkkbkk.', '.kk..kk..']
SEAL = ['..kkkkk..', '.kRrrrRk.', 'kRhhrrrRk', 'krhRRRrrk', 'krrRcRrrk', 'krrRRRrRk', 'kRrrrrRRk', '.kRRRRRk.',
        '..kkkkk..']
BADGE = ['.kkkkk.', 'krrwrrk', 'krwrrrk', 'kkkckkk', '.kcck..', '.kkkk..']

MAPLE = {'g': 'T4', 'G': 'GD', 'd': 'RD'}
MAPLE_R = {'g': 'RD', 'G': 'T4', 'd': 'RK'}
JUNGLE = {'g': 'GK', 'G': 'GM', 'd': 't1'}
OLIVE = {'g': 'GK', 'G': 'AL', 'd': 't1'}
BLOSSOM = {'g': 'PK', 'G': 'PL', 'd': 'RE'}
CYANCAP = {'r': 'WA', 'w': 'WL'}

# ---------------------------------------------------------------- layout
BAND_Y = [12, 76, 140, 204, 268, 332]
CAV = {  # code: (cx, cy, hw, hh, label lines)
    'NA': (154, 44, 118, 35, ['MAPLEWOLD']),
    'NWE': (468, 107, 118, 35, ['MISTMOOR']),
    'CA': (154, 172, 118, 35, ['MAIZEHOLLOW']),
    'CB': (468, 236, 118, 35, ['SUNSPRINKLE ISLES']),
    'SA': (154, 299, 118, 35, ['RAINROOT REACHES']),
}
# band of each region, in play order: green, cyan, gold, orange, violet
TIER = {'NA': 1, 'NWE': 2, 'CA': 3, 'CB': 4, 'SA': 5}
BAND_NAME = {1: 'green', 2: 'cyan', 3: 'gold', 4: 'orange', 5: 'violet'}
ROADS = [('NA', 'CA'), ('NA', 'NWE'), ('CA', 'CB'), ('CA', 'SA'), ('CB', 'SA')]
assert set(CAV) == set(TIER)

HUB = (590, 306)
LANTERN = (120, 40)

# route waypoints (through cavern interiors; caverns are painted over them)
WAY = {
    ('NA', 'CA'): [(154, 44), (92, 58), (54, 84), (46, 112), (62, 140), (98, 160), (154, 172)],
    ('NA', 'NWE'): [(154, 44), (222, 52), (290, 66), (372, 90), (468, 107)],
    ('CA', 'CB'): [(154, 172), (222, 178), (290, 194), (372, 218), (468, 236)],
    ('CA', 'SA'): [(154, 172), (92, 186), (54, 212), (46, 240), (62, 268), (98, 287), (154, 299)],
    ('CB', 'SA'): [(468, 236), (396, 252), (322, 274), (270, 290), (218, 296), (154, 299)],
}
# roads the Big Shrug took: last village still there -> where it stands, then the broken road beyond it
LOST = {
    'v-na-1-3': [(214, 30), (278, 26), (330, 24)],
    'v-nwe-1-3': [(528, 124), (584, 144), (616, 160)],
    'v-nwe-2-1': [(532, 90), (590, 76), (622, 66)],
    'v-cb-2-1': [(532, 222), (590, 208), (622, 198)],
    'v-sa-2-2': [(216, 312), (284, 322), (328, 327)],
    'v-sa-2-3': [(84, 303), (22, 284), (6, 278)],
}
assert set(WAY) == set(ROADS)

# ---------------------------------------------------------------- cavern geometry
geo = {}
for i, (code, (cx, cy, hw, hh, lab)) in enumerate(CAV.items()):
    r = random.Random(100 + i)
    p = [r.uniform(0, 6.28) for _ in range(3)]
    dx = xx - cx; dy = yy - cy
    th = np.arctan2(dy * hw / hh, dx)
    rm = 1 + 0.055 * np.sin(3 * th + p[0]) + 0.04 * np.sin(5 * th + p[1]) + 0.025 * np.sin(9 * th + p[2])
    ed = np.sqrt((dx / hw) ** 2 + (dy / hh) ** 2) / rm
    d = np.sqrt(dx * dx + dy * dy)
    dist = d * (1 - 1 / np.maximum(ed, 1e-6))
    geo[code] = dict(mask=ed <= 1, dist=dist, ed=ed)


def dil4(m):
    r = m.copy()
    r[1:] |= m[:-1]; r[:-1] |= m[1:]; r[:, 1:] |= m[:, :-1]; r[:, :-1] |= m[:, 1:]
    return r


def dil8(m):
    r = dil4(m)
    r[1:, 1:] |= m[:-1, :-1]; r[1:, :-1] |= m[:-1, 1:]; r[:-1, 1:] |= m[1:, :-1]; r[:-1, :-1] |= m[1:, 1:]
    return r


def plaque_rect(code):
    cx, cy = CAV[code][:2]
    return (cx - 62, cy + 14, cx + 62, cy + 36)


# ================================================================ 1. FAR LAYER: lit strata
n1 = vnoise(24, 1); n2 = vnoise(6, 2); n3 = vnoise(3, 3)
strata = np.sin((yy + 7 * np.sin(xx / 37.0) + 14 * n1) / 5.0)
v = 0.25 + 0.10 * n1 + 0.07 * n2 + 0.045 * strata + 0.04 * n3
v *= 1 - 0.28 * (yy / H)
v -= 0.07 * (np.abs(xx - 320) / 320.0) ** 2
# light sources
dl = np.hypot(xx - LANTERN[0], yy - LANTERN[1])
v += 0.42 * np.exp(-(dl / 26.0) ** 2)
dh = np.hypot(xx - HUB[0], yy - HUB[1])
v += 0.34 * np.exp(-(dh / 30.0) ** 2)
for code, g in geo.items():
    gl = np.clip(1 - g['dist'] / 22.0, 0, 1)
    v += np.where(g['dist'] > 0, 0.16 * gl * gl, 0)
idx = np.floor(v * 7 + BAY).astype(int).clip(0, 5)
cool = np.clip((yy - 120) / 190.0, 0, 1) * 0.92 > BAY2
WARM = ['S0', 'S1', 'S2', 'S3', 'S4', 'S5']
COOL = ['S0', 'D1', 'D2', 'D3', 'D4', 'D4']
for i in range(6):
    paint((idx == i) & ~cool, WARM[i])
    paint((idx == i) & cool, COOL[i])
# strata cracks
crack = (np.abs(strata) < 0.07) & (n2 > 0.56)
paint(crack & ~cool, 'S0'); paint(crack & cool, 'S0')
# pebbles
for _ in range(240):
    x = random.randrange(44, W); y = random.randrange(14, H - 8)
    deep = y > 200 and random.random() < (y - 150) / 200
    put(x, y, 'D4' if deep else 'S5'); put(x + 1, y, 'D3' if deep else 'S4')
    if random.random() < .4:
        put(x, y - 1, 'FOG' if deep else 'S6')
# v2: the old depth-ruler strip (x < 44) is plain ground now; own RNG so the rest stays as delve-3
RL = random.Random(44)
for _ in range(18):
    x = RL.randrange(0, 42); y = RL.randrange(14, H - 8)
    deep = y > 200 and RL.random() < (y - 150) / 200
    put(x, y, 'D4' if deep else 'S5'); put(x + 1, y, 'D3' if deep else 'S4')
    if RL.random() < .4:
        put(x, y - 1, 'FOG' if deep else 'S6')

# fog bands between strata
fogn = vnoise(16, 9)
for bi, y0 in enumerate(BAND_Y[1:5]):
    ph = bi * 1.7
    yc = y0 + 2.5 * np.sin(xx / 29.0 + ph) + 1.5 * np.sin(xx / 11.0 + ph * 2)
    dyf = np.abs(yy - yc)
    dens = np.clip((fogn - 0.30) * 2.2, 0, 1) * np.clip(1 - dyf / 5.0, 0, 1)
    paint((dens > BAY + 0.10) & (dyf > 1.5), 'D4')
    paint((dens > BAY + 0.10) & (dyf <= 1.5), 'FOG')

# coloured halos (dithered) around each cavern in band colour
for code, g in geo.items():
    bright, dim = TIER_C[TIER[code]]
    hval = np.clip(1 - g['dist'] / 13.0, 0, 1)
    paint((g['dist'] > 0) & (hval ** 1.6 > BAY + 0.04), dim)

# tiny far crystals
inany = np.zeros((H, W), bool)
for g in geo.values():
    inany |= g['dist'] < 6
for _ in range(110):
    x = random.randrange(46, W - 3); y = random.randrange(16, H - 16)
    if inany[y, x]:
        continue
    b, dm = random.choice([('T2', 't2'), ('T5', 't5'), ('NW', 'ND'), ('GD', 't3'), ('PK', 't4')])
    if y > 215 and random.random() < .6:
        put(x, y, dm); put(x, y + 1, 'D2')
    else:
        put(x, y, b); put(x, y + 1, dm)
        if random.random() < .35:
            put(x, y - 1, 'WH'); put(x + 1, y + 1, dm)


# ================================================================ 2. ROUTE GEOMETRY (not painted: the game draws routes)
def catmull(pts, n=24):
    P = [pts[0]] + list(pts) + [pts[-1]]
    out = []
    for i in range(1, len(P) - 2):
        p0, p1, p2, p3 = P[i - 1], P[i], P[i + 1], P[i + 2]
        for k in range(n):
            t = k / n
            out.append(tuple(0.5 * ((2 * p1[j]) + (-p0[j] + p2[j]) * t + (2 * p0[j] - 5 * p1[j] + 4 * p2[j] - p3[j]) * t * t
                                    + (-p0[j] + 3 * p1[j] - 3 * p2[j] + p3[j]) * t ** 3) for j in (0, 1)))
    out.append(pts[-1])
    return out


def thread_path(pts, seed):
    """The wobbling thread centre line (float points) exactly as delve-3 drew it."""
    c = catmull(pts)
    ph = seed * 1.3
    px = []
    s = 0.0
    for i, (x, y) in enumerate(c):
        if i:
            s += math.hypot(x - c[i - 1][0], y - c[i - 1][1])
        j = min(i + 1, len(c) - 1); k = max(i - 1, 0)
        tx, ty = c[j][0] - c[k][0], c[j][1] - c[k][1]
        L = math.hypot(tx, ty) or 1
        wob = 1.1 * math.sin(s / 6.5 + ph) + 0.6 * math.sin(s / 2.9 + ph * 2)
        px.append((x - ty / L * wob, y + tx / L * wob))
    return px


# ================================================================ 3. MID LAYER: caverns
FLOOR = {  # base, texture, edge
    'NA': ('GM', 'T1', 'GK'), 'CA': ('AS', 'AL', 'S3'), 'NWE': ('GK', 't1', 'S2'),
    'SA': ('GK', 'GM', 't1'), 'CB': ('SN', 'CR', 'SD'),
}
texn = vnoise(2, 21)
for code, g in geo.items():
    cx, cy, hw, hh, lab = CAV[code]
    bright, dim = TIER_C[TIER[code]]
    m = g['mask']
    d1 = dil8(m); d2 = dil4(d1); d3 = dil8(d2); d4 = dil4(d3)
    paint(d4 & ~d3, dim)
    paint(d3 & ~d2, bright)
    paint(d2 & ~d1, bright)
    paint(d1 & ~m, 'K')
    # rim texture: broken light on the lower half
    paint((d3 & ~d2) & (yy > cy + 4) & ((xx + yy) % 3 == 0), dim)
    base, tex, edge = FLOOR[code]
    paint(m, base)
    paint(m & (texn > 0.70), tex)
    paint(m & (texn < 0.22), edge)
    inner = m & ~(~dil4(~m))
    paint(inner, edge)
    up3 = np.zeros_like(m); up3[3:] = m[:-3]
    paint(m & ~up3 & ((xx + yy) % 2 == 0), edge)
    g['rim'] = d4


def clip_ellipse(code, x, y, rx, ry, c, c2=None, outline=None):
    m = geo[code]['mask']
    e = ((xx - x) / rx) ** 2 + ((yy - y) / ry) ** 2
    if outline:
        eo = ((xx - x) / (rx + 1)) ** 2 + ((yy - y) / (ry + 1)) ** 2
        paint(m & (eo <= 1), outline)
    paint(m & (e <= 1), c)
    if c2:
        paint(m & (e <= 1) & (yy < y) & (e > 0.25) & (xx < x + rx * 0.3), c2)


def dots(code, pts, c):
    cx, cy = CAV[code][:2]
    for dx, dy in pts:
        if geo[code]['mask'][cy + dy, cx + dx]:
            put(cx + dx, cy + dy, c)


def place(code, items):
    cx, cy = CAV[code][:2]
    for it in sorted(items, key=lambda t: t[1]):
        dx, dy, rows = it[:3]
        spr(cx + dx, cy + dy, rows, it[3] if len(it) > 3 else None, 2)   # twice the size: the map is shown small on a phone


R = random.Random(5)


def scatter(code, n, c, ymin=-13, ymax=9):
    cx, cy, hw = CAV[code][:3]
    for _ in range(n):
        dx = R.randint(-hw + 6, hw - 6); dy = R.randint(ymin, ymax)
        if geo[code]['mask'][cy + dy, cx + dx]:
            put(cx + dx, cy + dy, c)


def grove(code, n, kinds, seed, ymin=-22, ymax=30, xmin=-104, xmax=104, gap=17):
    """n sprites at random free spots of a cavern, off the pin in its middle and off the name plate; far ones first."""
    r = random.Random(seed)
    cx, cy = CAV[code][:2]
    m = geo[code]['mask']; got = []
    for _ in range(n * 60):
        if len(got) >= n:
            break
        dx, dy = r.randint(xmin, xmax), r.randint(ymin, ymax)
        if not m[cy + dy, cx + dx] or not m[max(0, cy + dy - 12), cx + dx]:
            continue
        if abs(dx) < 26 and -26 < dy < 14 or abs(dx) < 60 and dy > 12 or BUSY[cy + dy, cx + dx]:
            continue
        if any(abs(dx - a) < gap and abs(dy - b) < gap * 0.65 for a, b, _k in got):
            continue
        got.append((dx, dy, r.choice(kinds)))
    place(code, [(dx, dy, k[0], k[1]) for dx, dy, k in got])


def busy(code, dx, dy, rx, ry):
    global BUSY
    cx, cy = CAV[code][:2]
    BUSY = BUSY | (((xx - cx - dx) / rx) ** 2 + ((yy - cy - dy) / ry) ** 2 <= 1)


BUSY = np.zeros((H, W), bool)
# --- Maplewold: maples, prairie, a snowy corner in the north
scatter('NA', 120, 'GD', -26, 28); scatter('NA', 70, 'GK', -26, 28)
cx, cy = CAV['NA'][:2]
clip_ellipse('NA', cx + 74, cy - 14, 24, 10, 'AL', 'WH', 'GK'); busy('NA', 76, -4, 30, 20)
clip_ellipse('NA', cx + 66, cy + 16, 17, 5, 'WA', 'WL', 'GK'); busy('NA', 66, 16, 20, 7)
place('NA', [(62, -12, PEAK_S), (78, -9, PEAK), (92, -8, TREE_S, {'g': 'AL', 'G': 'WH'})])
grove('NA', 20, [(TREE, MAPLE), (TREE, MAPLE_R), (TREE, {}), (TREE_S, MAPLE), (TREE_S, MAPLE_R)], 1)
# --- Maizehollow: volcanic ash, maize fields, a warm desert corner
cx, cy = CAV['CA'][:2]
clip_ellipse('CA', cx + 66, cy - 6, 34, 15, 'GK'); clip_ellipse('CA', cx + 66, cy - 8, 31, 12, 'GM'); busy('CA', 66, -8, 34, 17)
clip_ellipse('CA', cx - 66, cy + 13, 30, 9, 'SN', 'CR', 'SD')
scatter('CA', 60, 'S3', -26, 28)
place('CA', [(40 + (k % 6) * 11, -9 + (k // 6) * 11, MAIZE) for k in range(12)])
place('CA', [(-56, 0, VOLCANO, {'a': 'S3', 'A': 'S5'}), (-84, 2, VOLC_S)]); busy('CA', -62, -6, 40, 14)
grove('CA', 7, [(MAIZE, {}), (STONE, {}), (MOUND, {}), (TREE_S, {})], 2)
# --- Mistmoor: peat, pools, a ring of stones, fog
cx, cy = CAV['NWE'][:2]
for dx, dy, rx, ry in [(-72, 13, 22, 6), (60, -12, 20, 6), (74, 14, 14, 5)]:
    clip_ellipse('NWE', cx + dx, cy + dy, rx, ry, 'WA', 'WL', 'K'); busy('NWE', dx, dy, rx + 3, ry + 4)
scatter('NWE', 80, 'GM', -26, 28); scatter('NWE', 50, 'S4', -26, 28)
place('NWE', [(-64, -10, MENHIR), (-50, -14, MENHIR), (-36, -10, MENHIR), (-62, 0, MENHIR), (-38, 0, MENHIR)]); busy('NWE', -50, -8, 24, 13)
grove('NWE', 14, [(TREE_S, JUNGLE), (TREE, JUNGLE), (SHROOM, CYANCAP), (STONE, {}), (TREE_S, {})], 3)
m = geo['NWE']['mask']
mist = (np.sin(xx / 7.0 + yy * 1.9) > 0.55) & (yy % 6 == 1) & (yy < cy + 26)
paint(m & mist & (xx % 2 == 0), 'AL'); paint(m & mist & (xx % 2 == 1), 'WH')
# --- Sunsprinkle Isles: islands in a warm sea
cx, cy = CAV['CB'][:2]
m = geo['CB']['mask']
paint(m, 'WA'); paint(m & (texn > 0.74), 'WL')
for dx, dy, rx, ry in [(0, -4, 34, 14), (-62, -10, 27, 11), (-64, 14, 19, 7), (60, -15, 21, 8), (74, 6, 26, 10), (0, 22, 44, 9)]:
    clip_ellipse('CB', cx + dx, cy + dy, rx + 2, ry + 2, 'WL'); clip_ellipse('CB', cx + dx, cy + dy, rx, ry, 'SN', 'CR', 'SD')
land = (img == np.array(PAL['WA'])).all(2) | (img == np.array(PAL['WL'])).all(2)
BUSY |= m & land
grove('CB', 9, [(PALM, {}), (PALM, {}), (TREE_S, {}), (SHROOM, {})], 4)
place('CB', [(-34, 9, CORAL), (38, 4, CORAL, {'p': 'RH', 'P': 'PL'}), (-94, 4, CORAL), (46, 22, CORAL, {'p': 'T5', 'P': 'PL'}), (-36, -20, CORAL, {'p': 'RH'})])
# --- Rainroot Reaches: jungle, a wide river, cloud peaks
cx, cy = CAV['SA'][:2]
m = geo['SA']['mask']
riv = np.abs(yy - (cy + 9 + 7 * np.sin((xx - cx) / 19.0))) < 3
paint(m & riv, 'WA'); paint(m & riv & ((xx + yy) % 7 == 0), 'WL')
BUSY |= dil8(dil8(riv))
place('SA', [(-86, -2, PEAK), (-66, -8, PEAK), (-46, -3, PEAK)]); busy('SA', -66, 2, 36, 22)
grove('SA', 18, [(BIGTREE, JUNGLE), (TREE, JUNGLE), (TREE, JUNGLE), (TREE_S, {}), (BIGTREE, {})], 5, ymin=-16)
dots('SA', [(-20, -22), (28, -23), (52, -18), (76, -9), (40, -14)], 'RH')


# ================================================================ 6. HUB island (right column)
hxc, hyc = HUB
for i in range(16):
    a = i * math.pi / 8 + 0.2
    r0, r1 = (25, 33) if i % 2 == 0 else (26, 30)
    for rr2 in range(r0, r1 + 1):
        if i % 2 == 1 and rr2 % 2:
            continue
        put(hxc + math.cos(a) * rr2 * 1.25, hyc + 2 + math.sin(a) * rr2, 'GD' if rr2 < r1 - 1 else 'CR')
glow = np.clip(1 - np.hypot((xx - hxc) / 1.25, yy - hyc - 2) / 24.0, 0, 1)
paint((glow > 0) & (glow ** 1.4 > BAY + 0.10), 't3')
paint((glow ** 2.2 > BAY + 0.25), 'S6')
# floating island
e = ((xx - hxc) / 25.0) ** 2 + ((yy - hyc - 10) / 6.0) ** 2
eo = ((xx - hxc) / 26.0) ** 2 + ((yy - hyc - 10) / 7.0) ** 2
under = (np.abs(xx - hxc) < 22 - (yy - hyc - 10) * 2.2) & (yy >= hyc + 10) & (yy <= hyc + 19)
under_o = (np.abs(xx - hxc) < 23.5 - (yy - hyc - 10) * 2.2) & (yy >= hyc + 10) & (yy <= hyc + 20)
paint(under_o, 'K'); paint(under, 'S4'); paint(under & ((xx + yy) % 3 == 0), 'S3'); paint(under & (xx < hxc - 8) & ((xx + yy) % 2 == 0), 'S5')
paint(eo <= 1, 'K'); paint(e <= 1, 'GM'); paint((e <= 1) & (yy < hyc + 9), 'T1'); paint((e <= 1) & (yy > hyc + 12), 'GK')
paint((e <= 1) & (vnoise(2, 33) > .72), 'GK')
# big mushroom
capc = (hxc, hyc - 2)
ec = ((xx - capc[0]) / 13.0) ** 2 + ((yy - capc[1]) / 10.0) ** 2
eco = ((xx - capc[0]) / 14.0) ** 2 + ((yy - capc[1]) / 11.0) ** 2
rect(hxc - 4, hyc - 2, hxc + 4, hyc + 9, 'K'); rect(hxc - 3, hyc - 1, hxc + 3, hyc + 9, 'CR'); rect(hxc + 1, hyc - 1, hxc + 3, hyc + 9, 'SN')
rect(hxc - 3, hyc - 1, hxc + 3, hyc, 'SD')
cap_o = (eco <= 1) & (yy <= capc[1] + 1); cap = (ec <= 1) & (yy <= capc[1])
paint(cap_o, 'K'); paint(cap, 'RD')
paint(cap & (((xx - capc[0] + 4) / 13.0) ** 2 + ((yy - capc[1] + 3) / 10.0) ** 2 < 0.35), 'RH')
paint(cap & (xx > capc[0] + 6) & (ec > 0.55), 'RK'); paint(cap & (yy == capc[1]), 'RK')
for (dx, dy, rr3) in [(-6, -6, 2), (3, -7, 1.6), (7, -3, 1.5), (-1, -3, 1.3), (-10, -2, 1.2)]:
    paint(cap & (np.hypot(xx - capc[0] - dx, yy - capc[1] - dy) <= rr3), 'WH')
spr(hxc - 17, hyc + 10, SHROOM); spr(hxc + 17, hyc + 11, SHROOM, CYANCAP)
spr(hxc + 9, hyc + 12, CRYSTAL)
for (dx, dy) in [(-22, -14), (20, -18), (-14, -22), (12, -24), (26, -6), (-27, -4)]:
    put(hxc + dx, hyc + dy, 'CR'); put(hxc + dx, hyc + dy + 1, 'GD')

# ================================================================ 9. NEAR LAYER: roots, stalactites, stalagmites
def spike(x0, w, h, up):
    for i in range(w):
        t = 1 - abs((i + 0.5) / w * 2 - 1)
        hh_ = int(round(h * t ** 0.8))
        for j in range(hh_ + 1):
            y = (H - 1 - j) if up else j
            c = 'S1'
            if i <= w * 0.3 and j < hh_:
                c = 'S4'
            if j >= hh_ - 0 or i == 0 or i == w - 1:
                c = 'K'
            if c == 'S1' and (i + j) % 5 == 0:
                c = 'S2'
            put(x0 + i, y, c)


rect(0, 0, W - 1, 2, 'K')
rect(0, H - 3, W - 1, H - 1, 'K')
# v2: fill the old ruler strip (x < 43) first, with its own RNG
RL = random.Random(43)
x = -3
while True:
    w = RL.randint(5, 11)
    if x + w > 44:
        break
    spike(x, w, RL.randint(3, 6) + 2, False)
    x += w - RL.randint(0, 2)
x = -4
while True:
    w = RL.randint(6, 14)
    if x + w > 44:
        break
    spike(x, w, RL.randint(4, 13) + 2, True)
    x += w - RL.randint(0, 3)
x = 43
RS = random.Random(3)
while x < W:
    w = RS.randint(5, 13)
    h = RS.randint(3, 10)
    if 40 < x < 260:
        h = min(h, 5)
    if x > 320:
        h += 3
    spike(x, w, h + 2, False)
    x += w - RS.randint(0, 2)
x = 43
while x < W:
    w = RS.randint(6, 16)
    h = RS.randint(4, 15)
    spike(x, w, h + 2, True)
    x += w - RS.randint(0, 3)


def root(x0, y1, thick, seed):
    r = random.Random(seed)
    ph = r.uniform(0, 6)
    pts = []
    for y in range(0, y1 + 1):
        x = x0 + int(round(2.2 * math.sin(y / 5.0 + ph) + 1.0 * math.sin(y / 2.3 + ph)))
        pts.append((x, y))
    for (x, y) in pts:
        t = thick if y < y1 - 5 else 1
        rect(x - 1, y, x + t, y, 'K')
    for (x, y) in pts:
        t = thick if y < y1 - 5 else 1
        rect(x, y, x + t - 1, y, 'S5')
        put(x, y, 'S6')
        if y % 6 == 3 and t > 1:
            put(x + t - 1, y, 'S4')
    x, y = pts[-1]
    put(x, y + 1, 'K')
    for k in range(3, len(pts) - 4, 7):  # rootlets
        x, y = pts[k]
        sgn = r.choice([-1, 1])
        for t in range(1, r.randint(3, 6)):
            put(x + sgn * (t + (thick if sgn > 0 else 0)), y + t, 'S5')


for (x0, y1, th, sd) in [(84, 13, 2, 1), (108, 9, 3, 2), (134, 8, 2, 3), (165, 9, 3, 4), (196, 11, 2, 5), (226, 15, 2, 6),
                         (300, 17, 1, 7), (438, 29, 2, 8), (372, 25, 1, 9), (620, 32, 2, 10), (538, 28, 3, 11)]:
    root(x0, y1, th, sd)
# floor dressing
for (x, c) in [(296, None), (372, None), (486, CYANCAP), (520, None)]:
    spr(x, H - 5, SHROOM, c)
for x in (312, 406, 440, 536):
    spr(x, H - 4, CRYSTAL, {'U': 'PL', 'u': 'T5', 'n': 't5'} if x % 4 == 0 else None)
root(24, 19, 2, 12)
spr(16, H - 5, SHROOM, CYANCAP)


# ================================================================ output: underlay PNG
def check_palette():
    cols = np.unique(img.reshape(-1, 3), axis=0)
    allowed = {tuple(c) for c in PAL.values()}
    assert all(tuple(c) in allowed for c in cols), 'off-palette pixel'
    return len(cols)


print('colours used:', check_palette())
png_path = os.path.join(ROOT, 'game', 'assets', 'img', 'scenes', 'map2-world.png')
Image.fromarray(img, 'RGB').save(png_path, optimize=True)
print('wrote', png_path)

# ================================================================ output: layout JSON
def decimate(px, step=3.0):
    """Keep a point every `step` px of arc length (plus the last one)."""
    out = [px[0]]
    acc = 0.0
    for i in range(1, len(px)):
        acc += math.hypot(px[i][0] - px[i - 1][0], px[i][1] - px[i - 1][1])
        if acc >= step:
            out.append(px[i]); acc = 0.0
    if out[-1] != px[-1]:
        out.append(px[-1])
    return [[round(x, 1), round(y, 1)] for x, y in out]


layout = {
    'w': W, 'h': H,
    'note': 'Native-pixel coordinates on map2-world.png (generated by tools/map_v2/world.py). '
            'regions: cavern floor ellipse centre (x,y) and half-axes (rx,ry); the lit rim adds ~4 px. '
            'label: the box in the lower half of the cavern kept plain for the name plate. '
            'routes: the glowing thread centre line from rim to rim (the part that shows), first code to second; '
            'routes_full: the same thread running on to the cavern centres ; '
            'lost: last village still on a road into a closed region -> where it stands, then the broken road beyond it.',
    'regions': {},
    'hub': {'x': HUB[0], 'y': HUB[1], 'rx': 33, 'ry': 26, 'label_y': HUB[1] + 34},
    'start': {'x': LANTERN[0], 'y': LANTERN[1]},
    'routes': {},
    'routes_full': {},
    'lost': {k: [list(p) for p in v] for k, v in LOST.items()},
}
for code, (cx, cy, hw, hh, lab) in CAV.items():
    layout['regions'][code] = {'x': cx, 'y': cy, 'rx': hw, 'ry': hh, 'band': BAND_NAME[TIER[code]],
                               'tier': TIER[code], 'label': list(plaque_rect(code))}
RIM_ANY = np.zeros((H, W), bool)
for g in geo.values():
    RIM_ANY |= g['rim']


def visible_part(px):
    """The stretch of thread between the two cavern rims (delve-3 painted caverns over the rest)."""
    out = [k for k, (x, y) in enumerate(px) if not RIM_ANY[int(round(y)), int(round(x))]]
    assert out, 'the two caverns touch'
    return px[max(0, out[0] - 1):out[-1] + 2]


for i, r in enumerate(ROADS):
    key = '%s-%s' % r
    full = thread_path(WAY[r], i)
    layout['routes'][key] = decimate(visible_part(full))
    layout['routes_full'][key] = decimate(full)
json_path = os.path.join(ROOT, 'game', 'includes', 'data', 'world_v2_layout.json')
with open(json_path, 'w') as f:
    f.write('{\n')
    keys = list(layout)
    for ki, k in enumerate(keys):
        v = layout[k]
        if isinstance(v, dict) and k in ('regions', 'routes', 'routes_full', 'lost'):
            f.write('  %s: {\n' % json.dumps(k))
            sub = list(v)
            for si, sk in enumerate(sub):
                f.write('    %s: %s%s\n' % (json.dumps(sk), json.dumps(v[sk], separators=(',', ':')),
                                            ',' if si < len(sub) - 1 else ''))
            f.write('  }')
        else:
            f.write('  %s: %s' % (json.dumps(k), json.dumps(v)))
        f.write(',\n' if ki < len(keys) - 1 else '\n')
    f.write('}\n')
json.load(open(json_path))
print('wrote', json_path)
