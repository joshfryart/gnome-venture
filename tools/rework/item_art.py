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


ITEMS = {'black-truffle': truffle, 'metal-pins': pins, 'silk-cocoon': cocoon, 'silver-brush': brush, 'sesame-date-sweets': dates, 'toffee-apple': toffee, 'aug-plate-edge': plate, 'windmill-loaf': loaf, 'white-clover': clover, 'silver-birch': birch}

if __name__ == '__main__':
    for name, fn in ITEMS.items():
        cv = blank(); fn(cv); save(cv, f'{OUT}/{name}.png')
