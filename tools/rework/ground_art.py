#!/usr/bin/env python3
"""Small garden pictures of the rework, painted by crop_paint.py into game/assets/img/ph:
  tile-rubble-1..4  a broken bed (twin of tile-tilled): split earth, stones, snapped boards, weeds
  trait-na, -nwe, -ca, -cb, -sa  the garden trait of each region, for the seed card (read at 20 px and up)
Run: python3 -I tools/rework/ground_art.py     (needs Pillow and numpy)"""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from crop_paint import *

OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), 'game/assets/img/ph')
ROCK = ramp('3a3440 56505c 7a7480 9e98a0 c4beBe e4ded8'.lower())
EARTH = ramp('3a2620 4e342a 634436 785643 8d6a50')
BOARD = ramp('4a2c26 74482f 9c6a3e bd8c54 dcb47c')


def earth(seed):
    """Dry, uneven ground with cracks instead of furrows."""
    g = noise(seed)
    soft = g.copy()
    for _ in range(3): soft = (soft + np.roll(soft, 1, 0) + np.roll(soft, 1, 1) + np.roll(soft, -1, 0) + np.roll(soft, -1, 1)) / 5
    soft = (soft - soft.min()) / (soft.max() - soft.min())
    im = shade(np.ones((N, N), bool), np.clip(.12 + soft * .7 + (g - .5) * .16, 0, .999), EARTH)
    r = np.random.RandomState(seed)
    for _ in range(6):
        x, y, d = r.randint(6, 58), r.randint(6, 58), r.choice((-1, 1))
        for _ in range(r.randint(8, 20)):
            dot(im, x, y, rgb('24161a')); dot(im, x, y + 1, rgb('9a7658'))
            x += d if r.rand() > .3 else 0; y += r.randint(-1, 2)
    return im


def stone(cv, x, y, w, h, seed):
    dx, dy = (XX - x) / w, (YY - y) / h
    m = np.abs(dx) ** 2.6 + np.abs(dy) ** 2.6 < 1
    v = .56 - .22 * dx - .42 * dy + (noise(seed) - .5) * .12
    v[(dy > .1) & (dx > .2)] -= .1
    lay(cv, shade(m, np.clip(v, 0, .999), ROCK))
    for i in range(int(w)):   # moss on the shoulder
        if noise(seed)[3, i] > .45: dot(cv, x - w * .6 + i, y - h * .82 + abs(i - w * .5) * .12, rgb('6a9a4a')); dot(cv, x - w * .6 + i, y - h * .82 + 1 + abs(i - w * .5) * .12, rgb('46743a'))


def board(cv, x, y, a, L):
    """A snapped plank."""
    r = math.radians(a)
    u, v = (XX - x) * math.cos(r) - (YY - y) * math.sin(r), (XX - x) * math.sin(r) + (YY - y) * math.cos(r)
    end = L + 2.4 * np.sin(v * 2.2)
    m = (u > -L) & (u < end) & (np.abs(v) < 4)
    t = .62 - v * .09 + .1 * np.sin(u * .5 + v * 3) - .12 * (np.abs(v) > 3)
    lay(cv, shade(m, np.clip(t, 0, .999), BOARD))
    k = -L + 3
    dot(cv, x + k * math.cos(r), y - k * math.sin(r), rgb('2b1c26'))


def weed(cv, x, y, s, k=1.0):
    for i, d in enumerate((-2, 2, -1, 1, 0)): leaf(cv, [(x, y), (x + d * 2 * k, y - 7 * k), (x + d * 4.4 * k, y - (12 - abs(d) * 2.4) * k)], 1.8 * k, OLIVE if s % 2 else LEAF, 'blade', seed=s + i)


def rubble():
    kits = [
        lambda c: (board(c, 22, 20, 24, 15), stone(c, 44, 25, 12, 10, 3), stone(c, 20, 46, 13, 11, 4), stone(c, 39, 53, 7, 6, 5), weed(c, 52, 50, 2), weed(c, 10, 30, 3, .8)),
        lambda c: (weed(c, 14, 20, 1), stone(c, 38, 20, 14, 11, 7), board(c, 40, 44, -18, 17), stone(c, 16, 44, 9, 8, 8), stone(c, 29, 55, 6, 5, 9), weed(c, 54, 34, 4, .8)),
        lambda c: (stone(c, 17, 20, 11, 9, 11), weed(c, 34, 22, 6), board(c, 47, 26, 62, 14), board(c, 24, 47, 8, 15), stone(c, 46, 50, 12, 9, 12), weed(c, 10, 60, 5, .8)),
        lambda c: (weed(c, 50, 20, 8), weed(c, 12, 24, 9, .9), stone(c, 30, 26, 15, 13, 13), stone(c, 51, 40, 8, 7, 14), board(c, 28, 52, -10, 17), stone(c, 11, 47, 6, 6, 15)),
    ]
    for n, kit in enumerate(kits, 1):
        c = earth(20 + n)
        kit(c)
        save(c, f'{OUT}/tile-rubble-{n}.png')


def traits():
    c = blank()   # Maplewold: a tree letting go of its leaves
    stem(c, [(32, 60), (31, 48), (32, 34)], 4.4, WOOD)
    crown(c, [(32, 16, 13), (19, 24, 12), (45, 24, 12), (32, 30, 14)], ramp('6a2420 a03a24 d0602c ec8c3c f8b858 fde08c'), 4)
    for x, y, d in ((13, 50, 1), (50, 53, -1)): leaf(c, [(x - 6 * d, y + 5), (x, y), (x + 6 * d, y - 5)], 4.4, ramp('a03a24 d0602c ec8c3c f8b858 fde08c'), 'oval')
    save(c, f'{OUT}/trait-na.png')
    c = blank()   # Mistmoor: rain on a leaf
    p = ramp('1c3a6a 2c5c9c 4488cc 74b8ec b0e0fc e8faff')
    dx, dy = (XX - 32) / 17, (YY - 36) / 18
    m = (dx ** 2 + dy ** 2 < 1) & (YY >= 34) | (YY < 34) & (YY > 4) & (np.abs(XX - 32) < 17 * np.clip((YY - 4) / 30, 0, 1) ** .8)
    lay(c, shade(m, np.clip(.5 - .3 * dx - .28 * dy, 0, .999), p))
    stem(c, [(23, 34), (22, 42), (28, 47)], 1.4, [rgb('ffffff')], line=False)
    for d in (-1, 1): leaf(c, [(32, 61), (32 + 12 * d, 60), (32 + 25 * d, 47)], 5.4, LEAF, 'oval')
    save(c, f'{OUT}/trait-nwe.png')
    c = blank()   # Maizehollow: a quilt of three kinds
    for i, (x, y, q) in enumerate(((8, 8, 'b8862c e4b83c fbe07c'), (33, 8, '8c2c34 c84a40 f08a68'), (8, 33, '1e6a5c 34a088 7cd8b8'), (33, 33, 'b8862c e4b83c fbe07c'))):
        m = (XX >= x) & (XX < x + 23) & (YY >= y) & (YY < y + 23)
        lay(c, shade(m, np.clip(.75 - (XX - x + YY - y) / 60, 0, .999), ramp(q)))
        for k in range(3, 21, 5):
            for a, b in ((k, 2), (k, 20), (2, k), (20, k)): dot(c, x + a, y + b, rgb('fff8e0')); dot(c, x + a + (b in (2, 20)), y + b + (a in (2, 20)), rgb('fff8e0'))
    save(c, f'{OUT}/trait-ca.png')
    c = blank()   # Sunsprinkle: three in a row above a wave
    for x in (12, 32, 52):
        stem(c, [(x, 38), (x, 24)], 1.6, STALK)
        for d in (-1, 1): leaf(c, [(x, 26), (x + d * 4, 15), (x + d * 8, 13)], 4.2, LEAF, 'oval')
    q = ramp('17507a 2478a8 3ca4cc 78d0e4 c8f4f8 ffffff')
    top = 41 + 3.4 * np.sin(XX / 64 * 6 * math.pi)
    lay(c, shade((YY > top) & (YY < 60) & (XX > 1) & (XX < 62), np.clip(.98 - (YY - top) / 19 + .1 * np.sin(XX / 3 + YY), 0, .999), q))
    save(c, f'{OUT}/trait-cb.png')
    c = blank()   # Rainroot: steps up the hill
    for i, (x, y) in enumerate(((24, 12), (13, 28), (2, 44))):
        lay(c, shade((XX > x) & (XX < 62) & (YY > y + 6) & (YY < y + 17), np.clip(.7 - (YY - y) / 40 - .3 * (((XX + i * 5) % 11 < 1) | (np.abs(YY - y - 12) < .6)), 0, .999), ROCK))
        lay(c, shade((XX > x - 1) & (XX < 62) & (YY > y) & (YY < y + 7), np.clip(.95 - (YY - y) / 9 + (noise(i) - .5) * .2, 0, .999), GREEN))
        weed(c, x + 9, y + 3, 2, .9)
    save(c, f'{OUT}/trait-sa.png')


if __name__ == '__main__':
    rubble(); traits()
