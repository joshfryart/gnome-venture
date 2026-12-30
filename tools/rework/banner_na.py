#!/usr/bin/env python3
"""Paints scenes/banner-NA.png, 480x120: the Maplewold. Maples, an inn with its fire lit, a mended lamp by the road.
Same frame, light (from the left) and dark outline as the other banners.   python3 tools/rework/banner_na.py [out.png]"""
import math
import random
import sys
from PIL import Image

W, H = 480, 120
INK = (43, 28, 36)
R = random.Random(7)


def rgb(h):
    return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))


def ramp(s):
    return [rgb(c) for c in s.split()]


def field(seed, cell):
    """Smooth noise 0..1: random values on a grid, blended."""
    r = random.Random(seed)
    g = [[r.random() for _ in range(W * 2 // cell + 40)] for _ in range(H * 3 // cell + 20)]

    def at(x, y):
        x, y = (x + 48) / cell, (y + 24) / cell   # room for what hangs over the left edge
        i, j = int(x), int(y)
        u, v = x - i, y - j
        u, v = u * u * (3 - 2 * u), v * v * (3 - 2 * v)
        return (g[j][i] * (1 - u) + g[j][i + 1] * u) * (1 - v) + (g[j + 1][i] * (1 - u) + g[j + 1][i + 1] * u) * v
    return at


im = Image.new('RGB', (W, H))
px = im.load()


def dot(x, y, c):
    if 0 <= x < W and 0 <= y < H:
        px[x, y] = c


def outlined(cells):
    """Draw {(x, y): colour} with a one-pixel dark edge."""
    for x, y in cells:
        for a, b in ((1, 0), (-1, 0), (0, 1), (0, -1)):
            if (x + a, y + b) not in cells:
                dot(x + a, y + b, INK)
    for (x, y), c in cells.items():
        dot(x, y, c)


def sky():
    cols = ramp('3a8ee0 58a4e8 7cbaf0 a2d2f4 c4e4f4 e4f2e8 f8ecc8')
    for x in range(W):
        for y in range(H):
            n = 0
            for k in range(1, len(cols)):
                if y > k * 12 + 4 * math.sin(x / (17 + 3 * k) + k * 2.1) + 3 * math.sin(x / 9.0 + k):
                    n = k
            dot(x, y, cols[n])


def cloud(x0, y0, w, h):
    hi, mid, low = ramp('fff2cc ffeabc f2b494')
    lumps = [(w * (i + .5) / 9 + R.uniform(-3, 3), h * R.uniform(.45, .62), w * R.uniform(.07, .1), h * R.uniform(.2, .48) * (1 - abs(i - 4) / 7)) for i in range(9)]
    for x in range(w):
        ys = [y for y in range(h) if any(((x - a) / r) ** 2 + ((y - b) / k) ** 2 < 1 for a, b, r, k in lumps)]
        if not ys:
            continue
        end = max(ys) + R.choice((0, 0, 0, 1))
        for y in range(min(ys), end + 1):
            dot(x0 + x, y0 + y, low if y >= end - 1 else hi if y < min(ys) + 3 else mid)


def hills():
    n = field(3, 9)
    far, wood = ramp('8fb59a 84aa90'), ramp('b9714a c98a4c 9a5f48 d3a552 7f9a5c')
    for x in range(W):
        top = 66 + 7 * math.sin(x / 41 + 1) + 4 * math.sin(x / 19)
        for y in range(int(top), 90):
            dot(x, y, far[n(x, y) > .55])
        tree = 75 + 3 * math.sin(x / 33 + 2) - 2.2 * abs(math.sin(x / 4.3)) - 1.5 * abs(math.sin(x / 2.9 + 1))
        for y in range(int(tree), 92):   # the far woods, already turned
            dot(x, y, wood[min(4, int(n(x * .8, y * 1.7) * 5))])


def grass():
    a, b = field(11, 11), field(12, 6)
    cols = ramp('cdee88 b0dc78 9fd06c 8cc860 58a050')
    for x in range(W):
        for y in range(int(84 + 2 * math.sin(x / 37)), 111):
            v = a(x, y) * .7 + b(x, y) * .3 + (y - 84) / 90
            dot(x, y, cols[1 if v < .42 else 2 if v < .55 else 3 if v < .82 else 4])
        dot(x, int(84 + 2 * math.sin(x / 37)), cols[0])


def shadow(x0, x1, y):
    for x in range(x0, x1):
        for d in range(3):
            if abs(x - (x0 + x1) / 2) < (x1 - x0) / 2 - d * 4:
                dot(x, y + d, rgb('4a8c4c'))


def tuft(x, y):
    for i, h in enumerate((2, 4, 3, 5, 2)):
        for k in range(h):
            dot(x + i * 2 - (k > 2), y - k, rgb('d0f08c' if k > 1 else '58a050'))


def maple(cx, base, r, name):
    leaf = ramp({'red': '7a2430 a83434 cc4a38 e8704a f6a068', 'orange': '8c3a20 bc5a24 e07c2c f4a040 fccc6c',
                 'gold': '96601c c08820 e4b030 f6d050 fdee98'}[name])
    bark = ramp('4a2c24 6e4430 94603c b8804c')
    top = base - int(r * 2.5)
    trunk = {}
    tw = max(2, r // 6)
    for y in range(top + r, base):
        flare = max(0, y - base + 5) // 2
        for x in range(-tw - flare, tw + flare + 1):
            trunk[cx + x, y] = bark[3 if x < -tw // 2 else 2 if x < 1 else 1 if x < tw else 0]
    outlined(trunk)
    n, crown = field(cx, 5), {}
    puffs = [(0, 0, .72), (-.55, .28, .5), (.55, .3, .5), (-.3, -.42, .5), (.34, -.38, .48), (0, .5, .5)]
    cy = top + r
    for y in range(-r - 2, r + 1):
        for x in range(-int(r * 1.2), int(r * 1.2) + 1):
            edge = .1 * (n(cx + x * 1.9, cy + y * 1.9) - .5) * 2
            inside = [(x / r - a) ** 2 + (y / r - b) ** 2 < (c + edge) ** 2 for a, b, c in puffs]
            if not any(inside):
                continue
            k = inside.index(True)
            a, b, c = puffs[k]
            light = .5 - ((x / r - a) * .55 + (y / r - b) * .75) / c * .42 - (x / r + y / r) * .13 + (n(cx + x, cy + y) - .5) * .5
            crown[cx + x, cy + y] = leaf[max(0, min(4, int(light * 5)))]
    outlined(crown)
    for _ in range(r):   # leaves on the grass
        x, y = cx + R.randint(-r - 6, r + 8), base + R.randint(-3, 4)
        if (x, y) not in trunk and y < 110:
            dot(x, y, R.choice(leaf[2:]))
    tuft(cx - r // 2, base + 1)


def box(x0, y0, x1, y1, fn):
    outlined({(x, y): fn(x, y) for x in range(x0, x1) for y in range(y0, y1)})


def window(x, y, w=6, h=7):
    glow = ramp('fff6c0 ffe27a f6b844')
    box(x, y, x + w, y + h, lambda a, b: glow[min(2, (a - x + b - y) * 3 // (w + h))])
    for b in range(y, y + h):
        dot(x + w // 2, b, rgb('8a5430'))
    for a in range(x - 1, x + w + 1):
        dot(a, y + h, rgb('b8804c'))


def roof(x0, x1, y0, y1, inset):
    tile, n = ramp('5c2a3c 8c3c44 b45048 d07058 e89878'), field(21, 4)
    cells = {}
    for y in range(y0, y1):
        t = (y - y0) / (y1 - y0 - 1)
        a, b = round(x0 + inset * (1 - t)), round(x1 - inset * (1 - t))
        for x in range(a, b):
            v = 3.6 - (x - x0) / (x1 - x0) * 1.6 - t * .6 + (n(x, y * 2) - .5) * 1.4
            if (y - y0) % 4 == 3:
                v -= 1
            cells[x, y] = tile[0 if y > y1 - 3 else max(1, min(4, int(v)))]
    outlined(cells)


def inn(x, base):
    """Two floors, a porch lamp's glow in every window, a leaf on the sign, smoke from the chimney."""
    shadow(x + 40, x + 108, base - 1)
    plaster, stone, n = ramp('f8ecd0 ecd8b4 d8bc94 b8987c'), ramp('c8beb0 aaa094 8a8078 6c6468'), field(31, 5)
    beam = ramp('94603c 6e4430')

    def wall(a, b):
        u = (a - x) / 82
        if b > base - 9:
            return stone[max(0, min(3, int(u * 2.2 + n(a * 1.6, b * 2) * 1.8)))]
        if (a - x) % 27 in (0, 1) or b in (base - 27, base - 26):
            return beam[u > .6]
        return plaster[max(0, min(3, int(u * 2 + n(a, b) * 1.4)))]
    box(x + 60, base - 70, x + 68, base - 48, lambda a, b: stone[min(3, (a - x - 60) // 2 + (b % 5 == 0))])   # chimney
    box(x, base - 45, x + 82, base, wall)
    roof(x - 6, x + 88, base - 63, base - 43, 20)
    for i in (0, 1, 2):
        window(x + 9 + 27 * i, base - 38)
    window(x + 8, base - 21, 7, 8)
    window(x + 65, base - 21, 7, 8)
    door = ramp('d09050 b07038 8a5430')
    box(x + 35, base - 19, x + 46, base, lambda a, b: door[min(2, (a - x - 35) // 4)])
    dot(x + 43, base - 9, rgb('ffe27a'))
    for a in range(x + 32, x + 49):   # step
        dot(a, base, rgb('c8beb0'))
        dot(a, base + 1, rgb('6c6468'))
    for k, (dx, dy, r) in enumerate(((65, 76, 2), (68, 82, 3), (73, 89, 4))):   # smoke
        outlined({(x + dx + a, base - dy + b): rgb('f4f6fa' if a + b < 1 else 'd4dcea') for a in range(-r, r + 1) for b in range(-r, r + 1) if a * a + b * b <= r * r})
    # the sign: an arm off the corner, a board with a leaf on it
    for a in range(x - 15, x):
        dot(a, base - 35, INK)
        dot(a, base - 34, beam[0])
        dot(a, base - 33, INK)
    dot(x - 12, base - 32, INK), dot(x - 5, base - 32, INK)
    box(x - 15, base - 31, x - 2, base - 20, lambda a, b: rgb('f0d8a0' if b < base - 23 else 'd8b478'))
    for b, row in enumerate(('...#...', '.#.#.#.', '.#####.', '#######', '.#####.', '..###..', '...#...')):
        for a, c in enumerate(row):
            if c == '#':
                dot(x - 12 + a, base - 29 + b, rgb('cc4a38'))
    for t in (4, 24, 52, 74):
        tuft(x + t, base + 2)


def lamp(x, base):
    """The mended lamp: a brass band round the break, and a light in it."""
    for a in range(-17, 18):
        for b in range(-17, 18):
            d = math.hypot(a, b)
            if d < 17 and 0 <= base - 40 + b < 110:
                p, k = px[x + a, base - 40 + b], .5 if d < 10 else .24
                dot(x + a, base - 40 + b, tuple(int(u * (1 - k) + v * k) for u, v in zip(p, (255, 232, 140))))
    shadow(x + 2, x + 26, base - 2)
    iron = ramp('6e6a80 4c4860')
    box(x - 1, base - 34, x + 2, base, lambda a, b: rgb('f5cf6a') if base - 19 <= b < base - 14 else iron[a > x])
    outlined({(x + a, y): rgb('f5cf6a' if a < 1 else 'c08820') for y in (base - 19, base - 18, base - 17, base - 16, base - 15) for a in (-2, -1, 0, 1, 2)})
    box(x - 4, base - 3, x + 5, base, lambda a, b: iron[a > x])
    glow = ramp('fffbe0 fff0a0 ffd45c')
    outlined({(x + a, base - 45 + b): glow[min(2, (abs(a) + abs(b - 5)) // 3)] for b in range(10) for a in range(-4 + b // 4, 5 - b // 4)})
    for b in range(10):
        dot(x, base - 45 + b, glow[0])
    outlined({(x + a, base - 50 + b): iron[a > 0] for b in range(4) for a in range(-2 - b, 3 + b)})
    dot(x, base - 52, INK), dot(x, base - 53, INK)
    tuft(x - 9, base + 1)


def bench(x, base):
    wood = ramp('d09050 b07038')
    for a in (x + 2, x + 17):
        box(a, base - 7, a + 2, base, lambda *_: rgb('8a5430'))
    box(x, base - 9, x + 21, base - 7, lambda a, b: wood[b & 1])
    box(x, base - 15, x + 21, base - 12, lambda a, b: wood[b & 1])
    box(x + 7, base - 13, x + 13, base - 9, lambda a, b: rgb('cc4a38' if a < x + 10 else 'a83434'))   # somebody's cushion


def frame():
    dark, wood, gold = ramp('3d2a1c 4a2c1a f5cf6a')
    y0 = [8 + (R.random() < .5) + 2 * (x % 8 in (0, 1, 2)) for x in range(W)]
    for x in range(W):
        for y in range(y0[x - x % 2]):
            dot(x, y, gold if y in (2, 3) and x % 6 < 4 else dark if y < 6 else wood)
        dot(x, 111, rgb('74462a'))
        for y in range(112, H):
            dot(x, y, gold if y in (116, 117) and x % 6 < 4 else rgb('c9a96e'))


sky()
for c in ((42, 13, 66, 20), (280, 12, 74, 18), (392, 20, 60, 18)):
    cloud(*c)
hills()
grass()
maple(152, 98, 17, 'gold')
maple(372, 97, 16, 'red')
maple(34, 107, 27, 'red')
maple(98, 106, 22, 'orange')
inn(196, 105)
lamp(322, 107)
bench(336, 107)
maple(412, 107, 26, 'orange')
maple(459, 106, 20, 'gold')
for x in (70, 128, 176, 304, 384, 436):
    tuft(x, 105 + x % 4)
frame()
im.quantize(255, dither=Image.Dither.NONE).save(sys.argv[1] if len(sys.argv) > 1 else 'game/assets/img/scenes/banner-NA.png', optimize=True)
