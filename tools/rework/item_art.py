#!/usr/bin/env python3
"""Item pictures that were stand-ins, painted again by crop_paint.py into game/assets/img/ph (64 x 64).
Run: python3 -I tools/rework/item_art.py     (needs Pillow and numpy)"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from crop_paint import *

OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), 'game/assets/img/ph')
STEEL = ramp('3c4258 5a6480 8490ac b0bcd0 dce6f0 ffffff')
CRUST = ramp('5e3018 8a4c22 b8702e d89644 f0bc68 fbe0a0')
SILK = ramp('8c7c6c b8a890 dccfb4 f0e6d0 fcf8ec ffffff')


def shadow(cv, x, y, w):
    m = ((XX - x) / w) ** 2 + ((YY - y) / 2.6) ** 2 < 1
    cv[m] = (*rgb('aaa9b8'), 255)
    m &= YY > y + 1
    cv[m] = (*rgb('74758c'), 255)


def solid(cv, m, v, pal): return lay(cv, shade(m, np.clip(v, 0, .999), pal))


def egg(x, y, w, h, a=0):
    r = math.radians(a)
    u, v = (XX - x) * math.cos(r) - (YY - y) * math.sin(r), (XX - x) * math.sin(r) + (YY - y) * math.cos(r)
    return u / w, v / h


def truffle(c):
    shadow(c, 32, 55, 24)
    p = ramp('1a1216 2c2024 443238 604a4c 84686a a88e8a')
    crown(c, [(25, 28, 15), (40, 32, 14), (24, 40, 14), (35, 42, 13)], p, 8, tuft=.7)
    for x, y in ((20, 24), (30, 20), (43, 26), (17, 40), (27, 45), (28, 32), (37, 30)): ball(c, x, y, 2.6, p[1:5], line=False, shine=False)
    u, v = egg(45, 44, 13, 10, 20)   # the cut half, marbled
    m = u * u + v * v < 1
    solid(c, m, .5 + 0 * u, ramp('5a4038 7a5a4c'))
    solid(c, u * u + v * v < .72, .2 + .75 * (np.sin(XX * .9 + 2.6 * np.sin(YY * .55)) > .55), ramp('6a4c42 846456 f0dcc0'))


def pins(c):
    shadow(c, 32, 57, 22)
    for x, a in ((17, -9), (32, 0), (47, 9)):
        r = math.radians(a)
        pts = [(x - 10 * math.sin(-r), 56), (x, 34), (x + 10 * math.sin(-r) * 0, 16)]
        stem(c, [(x, 14), (x, 34), (x + a * .3, 56)], 3, STEEL, taper=.75)
        solid(c, (np.abs(XX - x) < 7) & (np.abs(YY - 11) < 3.4), .75 - (YY - 8) / 14 - (XX - x) / 40, STEEL)
        stem(c, [(x + 2, 19), (x + 8, 19), (x + 7, 25)], 1.4, STEEL)


def cocoon(c):
    shadow(c, 32, 56, 17)
    u, v = egg(32, 33, 16, 23, -18)
    m = np.abs(u) ** 2.2 + np.abs(v) ** 2.4 < 1
    solid(c, m, .68 - .3 * u - .28 * v + .07 * np.sin(v * 15 + u * 4) - .22 * (np.sin(v * 13 + np.cos(u * 3) * 2.2) > .86), SILK)
    for p in ([(18, 30), (10, 22), (13, 12)], [(43, 48), (53, 47), (56, 38)], [(24, 14), (30, 5), (40, 7)]): stem(c, p, .6, [rgb('fcf8ec')])


def brush(c):
    shadow(c, 34, 57, 22)
    n = 34
    for i in range(n):   # bristles
        k = i / (n - 1)
        x, y = 22 + k * 27, 23 + k * 21 * .72
        stem(c, [(x, y), (x - 5, y + 13 + (i % 3))], .8, [ramp('a8763c d8a860 f4d898')[i % 3]], line=i in (0, n - 1))
    stem(c, [(8, 11), (30, 22), (57, 42)], 5.4, STEEL)
    u, v = egg(12, 13, 9, 7, -28)
    solid(c, u * u + v * v < 1, .7 - .3 * u - .3 * v, STEEL)
    for x, y in ((26, 20), (34, 25), (42, 31)): ball(c, x, y, 1.6, ramp('3c5a8c 6c94cc a8d0f4'), line=False)
    stem(c, [(18, 14), (32, 20), (50, 33)], .6, [rgb('ffffff')], line=False)


def dates(c):
    shadow(c, 32, 55, 26)
    u, v = egg(32, 50, 26, 6)
    solid(c, u * u + v * v < 1, .7 - .35 * v - .2 * u, ramp('5a78a8 8cacd4 c8dcf0 f4fafe'))
    seed = np.random.RandomState(4)
    for x, y in ((20, 42), (44, 42), (32, 45), (26, 31), (38, 31), (32, 20)):
        u, v = egg(x, y, 9.6, 7.4)
        m = u * u + v * v < 1
        solid(c, m, .6 - .3 * u - .38 * v, ramp('3e1a14 662c1c 92482a b86c3c dc9c5c'))
        for _ in range(17):
            a, r = seed.rand() * 6.3, seed.rand() ** .5 * .82
            px, py = x + math.cos(a) * r * 9.6, y + math.sin(a) * r * 7.4
            dot(c, px, py, rgb('fbeccb')); dot(c, px + 1, py, rgb('e0c48c'))
        ball(c, x, y - 6, 2, ramp('8c1830 d02c48 ff7c88'))


def toffee(c):
    shadow(c, 32, 58, 17)
    stem(c, [(36, 26), (40, 3)], 2, ramp('a8763c d8a860 f4d898'))
    u, v = egg(32, 39, 19, 17.5)
    m = np.abs(u) ** 2.2 + np.abs(v + .12 * np.exp(-(u * 3) ** 2)) ** 2.2 < 1
    solid(c, m, .62 - .32 * u - .3 * v, ramp('5c0f1c 8c1a22 bc2c28 e04c34 f47c4c'))
    solid(c, m & (YY < 40 + 4 * np.sin(XX * .75) + 2 * np.sin(XX * .31)), .66 - .3 * u - .34 * v, ramp('7a3410 a8541a d47e28 f0a83c fcd070'))
    for x, y in ((21, 30), (22, 29), (23, 28), (21, 31), (20, 33), (20, 34), (26, 27)): dot(c, x, y, rgb('fffbe8'))


def plate(c):
    shadow(c, 33, 56, 23)
    stem(c, [(10, 50), (24, 32), (54, 10)], 7.6, STEEL)   # a steel edge ...
    stem(c, [(14, 53), (29, 37), (57, 16)], 2.6, ramp('7c5228 b07c38 dcae54 f8dc8c'))   # ... with a brass lip
    for x, y in ((14, 41), (23, 30), (34, 21), (46, 12)): ball(c, x, y, 2.2, ramp('7c5228 dcae54 f8dc8c'))
    for x, y in ((29, 24), (30, 23), (31, 22), (19, 34), (20, 33)): dot(c, x, y, rgb('ffffff'))


def loaf(c):
    shadow(c, 32, 54, 26)
    u, v = egg(32, 37, 25, 17)
    solid(c, (u * u + np.abs(v) ** 2.2 < 1), .66 - .24 * u - .42 * v + (noise(9) - .5) * .1, CRUST)
    for a in (45, 135, 225, 315):   # the four sails of the mill, cut into the crust
        r = math.radians(a)
        leaf(c, [(32 + math.cos(r) * 2, 32 - math.sin(r) * 1.4), (32 + math.cos(r + .25) * 10, 32 - math.sin(r + .25) * 6.6), (32 + math.cos(r) * 19, 32 - math.sin(r) * 11.5)], 2.6, ramp('d8b070 f0d8a0 fbf0d0'), 'oval', False, a, line=False)
    seed = np.random.RandomState(2)
    for _ in range(46):
        a, r = seed.rand() * 6.3, seed.rand() ** .5 * .8
        dot(c, 32 + math.cos(a) * r * 24, 34 + math.sin(a) * r * 13, rgb('fff8e4'))


def clover(c):
    shadow(c, 32, 58, 18)
    for x, y, b in ((18, 30, 27), (47, 28, 38), (32, 40, 32)): stem(c, [(32, 58), (b, 46), (x, y)], 1.2, STALK)
    for x, y in ((18, 28), (47, 27), (32, 44)):
        for a, d in ((-7, 2), (7, 2), (0, -6)):
            ball(c, x + a, y + d, 6, LEAF, shine=False)
            stem(c, [(x + a * .3, y + d * .3), (x + a * 1.2, y + d * 1.2)], .5, [rgb('cdf08e')], line=False)
    stem(c, [(32, 58), (33, 36), (32, 16)], 1.2, STALK)
    crown(c, [(32, 13, 9)], ramp('c0a0b4 dcc4d0 f4e8ec ffffff ffffff'), 3, tuft=1.1)


def birch(c):
    shadow(c, 32, 58, 16)
    bark, green = ramp('6c7088 a4a8bc d4d6e2 f2f2f8 ffffff'), ramp('1c4a34 2f7040 4c9848 7cc050 b4e070')
    stem(c, [(30, 58), (31, 40), (33, 16)], 3.4, bark, taper=.5)
    stem(c, [(32, 38), (22, 29)], 1.3, bark)
    stem(c, [(32, 33), (43, 25)], 1.3, bark)
    for x, y, w in ((29, 53, 3), (32, 48, 2), (29, 44, 3), (32, 40, 2)):   # the black marks of the bark
        for i in range(w): dot(c, x + i, y, rgb('2c2a3c'))
    crown(c, [(32, 13, 10), (21, 21, 8), (43, 20, 8), (18, 30, 6), (46, 29, 6), (32, 23, 8)], green, 5, tuft=1.1)


def nettle(c):
    shadow(c, 32, 59, 13)
    stem(c, [(32, 59), (31, 36), (33, 10)], 1.8, STALK)
    for y, w in ((46, 19), (33, 16), (21, 12)):   # toothed leaves in pairs
        for d in (-1, 1): leaf(c, [(32, y), (32 + d * w * .55, y - 7), (32 + d * w * 1.25, y + 3)], w * .36, GREEN, 'lobe', True, y + d)
    for d in (-1, 1): leaf(c, [(33, 14), (33 + d * 5, 7), (33 + d * 9, 7)], 3, LEAF, 'lobe', True, d)
    for x, y in ((27, 40), (38, 41), (28, 28), (37, 28), (31, 17)): stem(c, [(32, y - 3), (x, y), (x, y + 5)], .8, ramp('8c9c4c c4cc74 eef0a8'), line=False)


def raspleaf(c):
    shadow(c, 32, 58, 15)
    stem(c, [(32, 59), (33, 46), (32, 34)], 1.6, ramp('6a3a34 a05c48 cc8c68'))
    for pts, w in (([(32, 44), (20, 44), (6, 33)], 8), ([(32, 44), (44, 44), (58, 33)], 8), ([(32, 38), (31, 24), (33, 5)], 11)):
        leaf(c, pts, w, GREEN, 'lobe', True, w + int(pts[2][0]))
        p = curve(pts)
        for k in (14, 22, 30):
            for d in (-1, 1):
                t = p[k + 2] - p[k]; t = t / (np.hypot(*t) + 1e-6)
                stem(c, [p[k], p[k] + t * 4 + np.array([-t[1], t[0]]) * d * w * .55], .4, [rgb('6cc258')], line=False)


def spruce(c):
    shadow(c, 32, 58, 18)
    for pts, n in (([(30, 57), (22, 42), (14, 26)], 11), ([(33, 57), (42, 44), (50, 28)], 11), ([(32, 57), (32, 34), (33, 12)], 15)):
        stem(c, pts, 1.5, WOOD)
        p = curve(pts)
        for i in range(n):
            k = 10 + int(i * 37 / n)
            t = p[min(k + 1, 47)] - p[k]; t = t / (np.hypot(*t) + 1e-6)
            old = i < n * .55
            for d in (-1, 1): stem(c, [p[k], p[k] + t * 5 + np.array([-t[1], t[0]]) * d * (7 if old else 5)], 1.1, (DARK if old else LEAF)[2:6])
        x, y = p[-1]
        leaf(c, [(x, y + 5), (x, y), (x, y - 7)], 3.4, ramp('4a8e3c 7ab44c a4d860 d4f498'), 'oval', False, int(x))   # the soft new tip


def elderflower(c):
    shadow(c, 32, 59, 13)
    for d in (-1, 1): leaf(c, [(32, 50), (32 + d * 12, 44), (32 + d * 25, 50)], 5.5, GREEN, 'lance', True, d + 3)
    for x, y in ((12, 26), (22, 20), (32, 17), (42, 20), (52, 26), (26, 28), (39, 28)): stem(c, [(32, 58), (32, 42), (x, y)], 1, STALK)
    seed = np.random.RandomState(5)
    for x, y, r in ((13, 25, 8), (51, 25, 8), (23, 17, 9), (42, 17, 9), (32, 13, 9), (25, 27, 8), (40, 27, 8), (32, 24, 9)):
        crown(c, [(x, y, r)], ramp('b0a888 d4ccac f0ead0 fffcec ffffff'), int(x), tuft=1.2)
        for _ in range(7):
            a, q = seed.rand() * 6.3, seed.rand() ** .5 * r * .75
            dot(c, x + math.cos(a) * q, y + math.sin(a) * q, rgb('e8c44c'))


def hips(c):
    shadow(c, 32, 58, 20)
    stem(c, [(10, 8), (30, 8), (54, 18)], 1.8, WOOD)
    for x0, y0, x, y in ((24, 9, 18, 24), (36, 11, 34, 28), (47, 15, 49, 30)): stem(c, [(x0, y0), (x, y0 + 5), (x, y)], 1.1, STALK)
    leaf(c, [(30, 9), (24, 4), (12, 16)], 4.6, GREEN, 'oval', True, 2)
    leaf(c, [(44, 13), (54, 4), (61, 9)], 4.6, GREEN, 'oval', True, 4)
    for x, y in ((18, 36), (49, 42), (34, 42)):
        for a in (-5, 0, 5): stem(c, [(x, y + 10), (x + a, y + 16)], .9, ramp('4a3a20 7c6430 a88c44'))
        u, v = egg(x, y, 9, 12)
        m = u * u * (1 + .25 * v) + v * v < 1
        solid(c, m, .62 - .34 * u - .3 * v, ramp('701420 a81e24 d8342a f05c38 fc9058'))
        for i in range(4): dot(c, x - 4, y - 5 + i, rgb('ffe0c8'))


def linden(c):
    shadow(c, 32, 59, 14)
    leaf(c, [(40, 14), (22, 20), (6, 44)], 6, ramp('6c8c3c 98b44c c0d470 e4f0a4'), 'lance', True, 3)   # the pale wing the flowers hang from
    leaf(c, [(38, 13), (50, 12), (58, 32)], 10, GREEN, 'heart', True, 6)
    stem(c, [(28, 8), (38, 11), (46, 6)], 1.6, WOOD)
    for x, y in ((24, 46), (35, 51), (45, 45), (33, 39)): stem(c, [(30, 23), (32, 34), (x, y)], .9, STALK)
    for x, y in ((24, 47), (45, 46), (33, 39), (35, 52)):
        for a in range(5):
            r = a * 1.257 - 1.57
            ball(c, x + math.cos(r) * 4, y + math.sin(r) * 4, 2.8, ramp('c8a83c ecd468 fcf0a4 fffbdc'), shine=False)
        ball(c, x, y, 2.2, ramp('b0701c e8a430 fcd068'), line=False)


def root(c, pal, kids, top):
    """A dug-up root: a thick bent one with side roots, and what grew on it."""
    for p, w in kids: stem(c, p, w, pal, taper=.75)
    stem(c, [(28, 20), (34, 36), (30, 60)], 5.6, pal, taper=.8)
    for y, w in ((27, 5), (33, 4), (39, 4), (45, 3)): stem(c, [(31 - w * .7, y), (31 + w, y + 1)], .45, [pal[0]], line=False)
    top(c)


def dandelion(c):
    def top(c):
        for a, b, y in ((8, 14, 20), (54, 44, 18), (17, 22, 5), (43, 38, 5), (30, 30, 3)): leaf(c, [(29, 20), (b, 12 if y > 9 else 10), (a, y)], 4.6, GREEN, 'lobe', True, a)
    root(c, ramp('4a2c1c 74482a a06c3c c89858 e8c88c'), [([(31, 32), (42, 38), (48, 50)], 2.2), ([(32, 40), (22, 44), (17, 55)], 2)], top)


def licorice(c):
    shadow(c, 32, 56, 25)
    bark = ramp('3a2018 5c3424 80502f a87442 cc9c60')
    for pts, x, y in (([(6, 46), (26, 41), (54, 50)], 55, 50), ([(9, 26), (30, 32), (55, 24)], 56, 24), ([(11, 53), (30, 36), (50, 12)], 51, 11)):
        stem(c, pts, 4.6, bark)
        p = curve(pts)
        for k in (9, 19, 30): stem(c, [p[k] + (-1, -4), p[k] + (1, 4)], .5, [bark[0]], line=False)
        ball(c, x, y, 4.8, ramp('a87424 d8a83c f4d468 fcec9c'), shine=False)   # the yellow heart
        ball(c, x, y, 1.6, ramp('b07c28 d0983c'), line=False, shine=False)
    stem(c, [(20, 28), (27, 38), (22, 52)], 1.8, ramp('8c2c34 c84848 f08070'))   # tied with a bit of red wool
    stem(c, [(22, 52), (17, 56)], 1.2, ramp('8c2c34 c84848 f08070'))


def repairkit(c):
    shadow(c, 32, 57, 26)
    stem(c, [(20, 26), (15, 8)], 2.4, WOOD)   # a mallet, a file and a coil of twine look out of the roll
    stem(c, [(7, 11), (24, 6)], 5, ramp('5c3a24 8a5a34 b88450 dcb078'))
    stem(c, [(33, 27), (34, 5)], 2.6, STEEL, taper=.4)
    ball(c, 48, 20, 8, STRAW, shine=False)
    for r in (3, 5.4): c[np.abs(np.hypot(XX - 48, YY - 20) - r) < .5] = (*rgb('9a7230'), 255)
    cloth = ramp('3c2a4c 5c3f68 80588a a878ac cc9ccc')
    m = (np.abs(XX - 32) < 24 + 1.5 * np.sin(YY * .3)) & (YY > 27) & (YY < 55 - np.abs(XX - 32) * .06)
    solid(c, m, .72 - (YY - 27) / 48 - (XX - 32) / 110 + (noise(8) - .5) * .08, cloth)
    solid(c, m & (YY < 34), .85 - (XX - 32) / 90, cloth[2:])
    stem(c, [(9, 43), (32, 45), (55, 42)], 2.4, ramp('5c3018 8c5028 b87c40 dcac68'))   # the strap
    solid(c, (np.abs(XX - 32) < 5) & (np.abs(YY - 44) < 5), .8 - (YY - 39) / 14, STRAW[1:])
    solid(c, (np.abs(XX - 32) < 2) & (np.abs(YY - 44) < 2), .4 + 0 * XX, cloth[:2])


ITEMS = {'black-truffle': truffle, 'metal-pins': pins, 'silk-cocoon': cocoon, 'silver-brush': brush, 'sesame-date-sweets': dates, 'toffee-apple': toffee, 'aug-plate-edge': plate, 'windmill-loaf': loaf, 'white-clover': clover, 'silver-birch': birch,
    'nettle': nettle, 'raspberry-leaf': raspleaf, 'spruce-tips': spruce, 'elderflower': elderflower, 'rose-hips': hips, 'linden-blossom': linden, 'dandelion-root': dandelion,
    'licorice-root': licorice, 'tool-repair-kit': repairkit}

if __name__ == '__main__':
    for name, fn in ITEMS.items():
        cv = blank(); fn(cv); save(cv, f'{OUT}/{name}.png')
