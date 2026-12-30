#!/usr/bin/env python3
"""Pictures of every crop and flower growing in a bed: game/assets/img/ph/grow-<slug>-<1..4>.png (64 x 64, clear ground, meant to stand on the soil tiles).
Each crop has a habit (rosette, root, bush, vine, tree, palm ...) painted by crop_paint.py in the colours of the drawn pictures, and carries its own item picture, so
a ripe bed shows the very thing you will pick. Stage 1 sprout, 2 young, 3 big with green fruit or buds, 4 ripe.
Run: python3 -I tools/rework/crop_stage.py [picture folder of the main checkout] [slug ...]     (needs Pillow and numpy)"""
import os, sys, zlib
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from crop_paint import *

SAGE = ramp('2a6a58 3c8a68 5aa87c 82c494 b0e0b0 dcf4c8')   # blue-green that still shows on wet earth
REPO = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
DATA = os.path.join(REPO, 'game/includes/data')
OUT = os.path.join(REPO, 'game/assets/img/ph')
SRC = OUT

# slug: (habit, options). p = palette, n = number of fruits, s = fruit size, r = turn the picture by degrees
CROPS = {
    # whole plants: the item picture is the plant
    'lettuce': ('plant', {'k': 30}), 'spinach': ('plant', {'k': 30}), 'cabbage': ('plant', {'k': 34, 'at': 'two'}), 'napa-cabbage': ('plant', {'k': 32}), 'kale': ('plant', {'k': 34, 'fan': 1}),
    'mint': ('plant', {'k': 34}), 'basil': ('plant', {'k': 34}), 'dill': ('plant', {'k': 38}), 'thyme': ('plant', {'k': 36}), 'oregano': ('plant', {'k': 38}), 'sorrel': ('plant', {'k': 38}),
    'wheat': ('plant', {'k': 40}), 'oats': ('plant', {'k': 40}), 'wild-rice': ('plant', {'k': 42}), 'rye': ('plant', {'k': 40}), 'barley': ('plant', {'k': 40}), 'rice': ('plant', {'k': 38}), 'quinoa': ('plant', {'k': 40}),
    'buckwheat': ('plant', {'k': 40}), 'amaranth': ('plant', {'k': 42}), 'rhubarb': ('plant', {'k': 38}), 'brussels-sprouts': ('plant', {'k': 40}), 'cumin': ('plant', {'k': 36}), 'sesame': ('plant', {'k': 40}),
    'saffron': ('plant', {'k': 36}), 'kangkong': ('plant', {'k': 36}), 'warrigal-greens': ('plant', {'k': 38}), 'lemongrass': ('plant', {'k': 38, 'r': 40}), 'sunflower': ('sunflower', {}), 'corn': ('corn', {}),
    'taro': ('plant', {'k': 36}), 'white-clover': ('clover', {}), 'pineapple': ('pineapple', {}),
    # roots: leaves above, a shoulder of the root showing when ripe
    'radish': ('root', {'part': (.4, .64), 'w': 16, 'h': 20, 'top': 'lobe'}), 'beet': ('root', {'part': (.4, .82), 'w': 16, 'h': 20, 'top': 'lobe', 'p': GREEN}), 'carrot': ('root', {'part': (.5, .84), 'w': 13, 'r': 42, 'top': 'frond', 'h': 21}),
    'onion': ('root', {'part': (.28, .86), 'w': 17, 'top': 'blade', 'h': 20}), 'garlic': ('root', {'part': (.28, .86), 'w': 17, 'top': 'blade', 'h': 20, 'p': GREEN}), 'leek': ('root', {'part': (.45, .88), 'w': 8, 'r': 42, 'top': 'blade', 'h': 24, 'p': SAGE}),
    'daikon': ('root', {'part': (.4, .75), 'w': 12, 'h': 20, 'top': 'lobe'}),
    # leafy tops with the tuber lying at the foot
    'potato': ('tuber', {}), 'sweet-potato': ('tuber', {'leaf': 'heart', 'low': 1, 'p': LEAF}), 'yam': ('tuber', {'leaf': 'heart', 'low': 1}), 'kava': ('tuber', {'leaf': 'heart', 'p': LEAF}), 'ginger': ('tuber', {'leaf': 'blade', 'p': LEAF}),
    'turmeric': ('tuber', {'leaf': 'blade', 'p': LEAF}), 'peanut': ('tuber', {'leaf': 'oval', 'low': 1, 's': 17, 'p': LEAF}),
    # low bushes with fruit
    'tomato': ('bush', {'n': 5, 's': 15, 'stake': 1}), 'bell-pepper': ('bush', {'n': 4, 's': 16}), 'eggplant': ('bush', {'n': 4, 's': 20, 'r': 45}), 'chili-pepper': ('bush', {'n': 5, 's': 19, 'r': 40}), 'okra': ('bush', {'n': 5, 's': 20, 'r': -135, 'p': DARK, 'tone': YELLOW}),
    'strawberry': ('bush', {'n': 5, 's': 17, 'low': 1}), 'raspberry': ('bush', {'n': 5, 's': 18}), 'blueberry': ('bush', {'berry': '2a2f6a 3f4fa0 5f78cc a8c0f0', 'n': 11, 'p': BLUE}), 'cranberry': ('bush', {'berry': '6a1428 a81e34 dc3c48 ff9a90', 'n': 11, 'low': 1, 'p': DARK}),
    'lingonberry': ('bush', {'berry': '7a1420 b82028 e8443c ffa890', 'n': 12, 'low': 1, 'p': DARK}), 'blackcurrant': ('bush', {'berry': '1c1630 33264e 584478 9a88b8', 'n': 11}), 'cloudberry': ('bush', {'n': 4, 's': 15, 'low': 1, 'cut': .55}),
    'elderberry': ('bush', {'n': 4, 's': 19, 'tall': 1, 'cut': .55}), 'lentil': ('bush', {'n': 5, 's': 15, 'p': BLUE, 'low': 1, 'cut': .72}), 'chickpea': ('bush', {'n': 5, 's': 15, 'p': BLUE}), 'fava-bean': ('bush', {'n': 5, 's': 20, 'r': 50, 'p': DARK, 'tall': 1, 'tone': YELLOW}),
    'coffee': ('bush', {'berry': '6a1420 b02430 e8483c ffb090', 'n': 11, 'tall': 1, 'p': DARK}), 'tea': ('tea', {}),
    # climbers on poles
    'pea': ('vine', {'p': DARK, 'n': 5, 's': 20, 'r': 65, 'tone': YELLOW}), 'green-bean': ('vine', {'p': DARK, 'n': 5, 'pod': 'YELLOW'}), 'black-bean': ('vine', {'n': 5, 'pod': 'BLACK'}), 'mung-bean': ('vine', {'n': 5, 'pod': 'STRAW'}), 'cucumber': ('vine', {'n': 4, 's': 21, 'r': 45, 'tone': DARK}),
    'grape': ('vine', {'n': 4, 's': 20, 'wood': 1}), 'kiwi': ('vine', {'n': 4, 's': 18, 'wood': 1, 'cut': .62}), 'passion-fruit': ('vine', {'n': 4, 's': 18, 'wood': 1}), 'vanilla': ('vine', {'n': 5, 'pod': 'BARK', 'wood': 1}),
    'pumpkin': ('ground', {'n': 2, 's': 27}),
    # trees
    'apple': ('tree', {}), 'plum': ('tree', {'p': DARK, 'form': 'oval'}), 'cherry': ('tree', {'form': 'wide', 'n': 6}), 'pear': ('tree', {'form': 'tall', 'p': LEAF}), 'fig': ('tree', {'form': 'wide', 'p': LEAF, 'bark': 'PALE'}), 'olive': ('tree', {'p': OLIVE, 'form': 'gnarl', 'bark': 'PALE', 's': 19}),
    'lemon': ('tree', {'p': DARK, 'form': 'round'}), 'lime': ('tree', {'p': LEAF, 'form': 'round'}), 'finger-lime': ('tree', {'p': OLIVE, 'form': 'oval'}), 'apricot': ('tree', {'form': 'wide'}), 'persimmon': ('tree', {'form': 'round', 'p': RED}), 'pomegranate': ('tree', {'form': 'oval', 'p': LEAF}),
    'mango': ('tree', {'form': 'wide', 'p': DARK, 's': 19}), 'breadfruit': ('tree', {'form': 'tall', 'p': LEAF, 's': 19}), 'rambutan': ('tree', {'form': 'round', 'p': DARK}), 'durian': ('tree', {'form': 'tall', 'p': OLIVE, 's': 20}), 'cacao': ('tree', {'form': 'oval', 'p': LEAF, 's': 19, 'trunk': 1}),
    'chestnut': ('tree', {'form': 'wide', 'p': LEAF, 's': 19}), 'hazelnut': ('tree', {'form': 'oval', 'p': LEAF, 's': 17}), 'walnut': ('tree', {'form': 'wide', 'p': GREEN, 's': 17}), 'pecan': ('tree', {'form': 'tall', 's': 15, 'r': 30}), 'almond': ('tree', {'form': 'oval', 'p': OLIVE, 's': 17}), 'pistachio': ('tree', {'form': 'gnarl', 'p': OLIVE, 's': 16}),
    'macadamia': ('tree', {'form': 'round', 'p': DARK, 's': 18}), 'cinnamon': ('tree', {'form': 'tall', 'p': YELLOW, 'foot': 1, 's': 24}),
    # palms and other shapes of the south
    'coconut': ('palm', {'s': 15, 'n': 3, 'cut': 1}), 'date': ('palm', {'s': 16, 'n': 4, 'r': 35}), 'papaya': ('palm', {'s': 18, 'n': 3, 'fan': 1, 'r': 25}), 'banana': ('palm', {'s': 20, 'n': 2, 'broad': 1}), 'pandanus': ('palm', {'s': 18, 'n': 3, 'stilt': 1}),
    'nopal': ('nopal', {}), 'dragon-fruit': ('dragon', {}), 'sugarcane': ('cane', {}), 'bamboo-shoot': ('bamboo', {}),
    # crosses
    'pluot': ('tree', {'form': 'oval', 'p': DARK}), 'nessberry': ('bush', {'n': 5, 's': 15}), 'pomato': ('bush', {'n': 4, 's': 16, 'stake': 1}), 'kalette': ('plant', {'k': 38}), 'raphanobrassica': ('root', {'part': (.45, .85), 'w': 14, 'h': 20, 'top': 'lobe', 'p': GREEN}),
    'triticale': ('plant', {'k': 40}), 'tritordeum': ('plant', {'k': 40, 'r': 42}),
}
FORMS = {   # clumps of a full crown: x, y, r (back to front)
    'round': [(32, 17, 13), (21, 22, 10), (43, 22, 10), (26, 29, 9), (39, 29, 9), (32, 24, 11)], 'wide': [(32, 15, 11), (18, 21, 10), (46, 21, 10), (24, 27, 9), (41, 27, 9), (32, 22, 12), (13, 26, 6), (51, 26, 6)],
    'tall': [(32, 12, 10), (25, 19, 10), (40, 19, 9), (24, 28, 9), (41, 28, 9), (32, 24, 12), (32, 32, 8)], 'oval': [(32, 13, 11), (22, 20, 9), (42, 20, 9), (24, 28, 9), (40, 28, 9), (32, 23, 13)],
    'gnarl': [(22, 15, 10), (42, 13, 9), (15, 23, 8), (48, 22, 9), (32, 19, 11), (26, 26, 8), (40, 27, 8)]}
SPOTS = [(22, 19), (41, 17), (31, 28), (47, 27), (17, 29), (32, 10)]


def fruit_of(o, small=0):
    """The crop's own picture at fruit size."""
    im = o['icon']
    if o.get('cut') and o['cut'] < 1: im = im[:int(im.shape[0] * o['cut'])]
    if o.get('r'): im = turn(im, o['r'])
    s = o.get('s', 17) - small
    im = size(im, s, s)
    return toned(im, o['tone']) if o.get('tone') else im


def toned(im, pal):
    """The same picture in one row of tones: green pods have to stand out from green leaves."""
    c = im[..., :3].astype(float) @ [.3, .55, .15]
    ok = im[..., 3] > 0
    lo, hi = np.percentile(c[ok], (8, 95))
    out = im.copy()
    out[..., :3] = np.array(pal, np.uint8)[np.clip((.15 + .84 * (c - lo) / (hi - lo + 1)) * len(pal), 0, len(pal) - 1).astype(int)]
    out[~ok] = 0
    return out


PODS = {'YELLOW': (YELLOW, 1.7), 'BLACK': (ramp('2a1c2c 453048 6c5070 a08aa0'), 2), 'STRAW': (STRAW, 1.6), 'BARK': (ramp('3a2018 5e3826 8a5a3a b88050'), 1.4)}


def pods(cv, x, y, kind):
    """Two long pods on one stalk."""
    pal, w = PODS[kind]
    for d in (-1, 1): stem(cv, [(x + d, y - 7), (x + d * 6, y - 2), (x + d * 3, y + 6 + d)], w * .8, pal, taper=.3)


def sprout(cv, o, xs=((18, 40), (45, 41), (32, 57)), tall=0):
    """Stage 1: three seedlings in the furrows."""
    for n, (x, y) in enumerate(xs):
        soilfoot(cv, [x], y, 6)
        stem(cv, [(x, y), (x + (n - 1), y - 7 - tall)], 1.2, STALK)
        p = o.get('p', LEAF)
        for d in (-1, 1): leaf(cv, [(x, y - 6 - tall), (x + d * 5, y - 14 - tall), (x + d * 11, y - 11 - tall)], 3.8, p, 'oval', seed=n * 3 + d)
        if tall: leaf(cv, [(x, y - 7), (x + 1, y - 12), (x + 1, y - 18)], 2, p, 'lance', seed=n)
    return cv


TRIO = ((17, 41), (47, 41), (32, 60))


def plant(cv, st, o):
    if st == 1: return sprout(cv, o)
    im = o['icon']
    if o.get('r'): im = turn(im, o['r'])
    k = o['k'] + 4
    if st == 2: small = greener(size(im, h=int(k * .62)), 1)
    elif st == 3: small = greener(size(im, h=int(k * .86)), .72)
    else: small = size(im, h=k)
    where = TRIO if o.get('at') != 'two' else ((17, 40), (47, 40), (32, 60))
    for n, (x, y) in enumerate(where):
        soilfoot(cv, [x], y - 1, 7)
        if small.shape[0] > y: y = min(small.shape[0] + 1, 46)
        one = small if n != 1 else small[:, ::-1]
        if o.get('fan'):   # a head of single leaves
            for d in (-34, 34, 0): put(cv, turn(one, -d) if d else one, x + d * .22, y + (0 if d else 1), 'foot')
        else: put(cv, one, x, y, 'foot')
    return cv


def root(cv, st, o):
    """A shoulder of the root in the earth, a full tuft of leaves above it."""
    top = o.get('top', 'lance')
    if st == 1: return sprout(cv, o, tall=3 if top == 'blade' else 0)
    im = turn(o['icon'], o['r']) if o.get('r') else o['icon']
    a, b = o['part']
    body = size(trim(im[int(im.shape[0] * a):int(im.shape[0] * b)]), o['w'])
    if st == 3: body = size(body, o['w'] * .6)
    p = o.get('p', LEAF)
    k = {2: .95 if top == 'blade' else .8, 3: 1, 4: 1}[st]
    for n, (x, y) in enumerate(TRIO):
        y1 = y - (0 if st == 2 else body.shape[0] - 3)
        h = o.get('h', 17) * k
        for i, d in enumerate((-3, 3, -2, 2, -1, 1, 0) if top == 'blade' else (-2.6, 2.6, -1.3, 1.3, 0)):
            tip = (x + d * (4.2 if top == 'blade' else 5.2) * k, y1 - h * (1 - abs(d) * (.16 if top == 'blade' else .24)))
            if top == 'blade' and i in (0, 1): continue
            leaf(cv, [(x + d * .5, y1), (x + d * (2 if top == 'blade' else 3) * k, y1 - h * (.7 if top == 'blade' else .62)), tip], {'blade': 2.1, 'lance': 3, 'frond': 2.7, 'lobe': 3}[top] * (.75 + .25 * k), SAGE if top == 'blade' and i % 2 else p, top, top != 'frond', seed=n * 9 + i)
        if st > 2: put(cv, body, x, y + 1, 'foot')
        soilfoot(cv, [x], y + 1, 8)
    return cv


def tuber(cv, st, o):
    if st == 1: return sprout(cv, o)
    p = o.get('p', GREEN)
    kind = o.get('leaf', 'oval')
    low = o.get('low')
    for n, (x, y) in enumerate(((18, 38), (46, 38), (32, 53))):
        soilfoot(cv, [x], y, 8)
        k = {2: .8, 3: 1, 4: 1}[st]
        h = (19 if low else 22) * k
        if kind == 'blade':
            stem(cv, [(x, y), (x, y - h)], 1.5, STALK)
            for i, d in enumerate((-1, 1, -1, 1, -1)): leaf(cv, [(x, y - h * (.2 + i * .19)), (x + d * 7 * k, y - h * (.45 + i * .2)), (x + d * 13 * k, y - h * (.3 + i * .22))], 2.6, p, 'lance', seed=n * 9 + i)
            leaf(cv, [(x, y - h * .8), (x + 1, y - h), (x + 2, y - h * 1.35)], 2.6, p, 'lance', seed=n)
        else:
            for i, (dx, dy) in enumerate(((-11, .5), (11, .5), (-8, .95), (8, .95), (0, 1.2), (-4, .4), (5, .35))):
                bx, by = x + dx * k * .35, y - h * dy * .55
                leaf(cv, [(bx, by), (bx + dx * k * .5, by - 4), (x + dx * k, y - h * dy + (3 if low else 0))], 5.2 * k, p, kind, seed=n * 9 + i)
        if st == 3 and kind != 'blade': ball(cv, x + 1, y - h * 1.12, 2.1, ramp('8a58c9 c0a0f0 fff4d6') if 'potato' in o['slug'] else ramp('d8b040 f6dc70 fff4d6'))
    if st == 4:
        f = size(o['icon'], 23 if o.get('s') is None else o['s'] + 4, 19)
        for x, y in ((15, 48), (50, 48), (33, 61)): put(cv, f, x, y, 'foot')
        for x, y in ((15, 48), (50, 48)): soilfoot(cv, [x], y, 6)
    return cv


def bush(cv, st, o):
    if st == 1: return sprout(cv, o)
    p = o.get('p', GREEN)
    low, tall = o.get('low'), o.get('tall')
    top = 30 if low else 12 if tall else 18
    seed = zlib.crc32(o['slug'].encode())
    soilfoot(cv, [32], 58, 20 if st > 2 else 13)
    if o.get('stake'):
        for x in ((20, 44) if st > 2 else (32,)): stem(cv, [(x, 57), (x, 10 if st > 2 else 24)], 1.5, WOOD)
    if st == 2:
        for d in (-1, 1): stem(cv, [(32, 57), (32 + d * 3, 48), (32 + d * 9, 42)], 1.2, WOOD)
        crown(cv, [(24, 46 - (low is None) * 4, 8), (41, 46 - (low is None) * 4, 8), (32, 40 - (low is None) * 5, 10), (32, 48, 9)], p, seed)
        for i, (x, y, a) in enumerate(((21, 42, -10), (43, 42, 10), (27, 36, -6), (38, 36, 6), (32, 36, 1))): leaf(cv, [(x, y), (x + a * .5, y - 5), (x + a, y - 9)], 3.2, p, 'lance', seed=i)
        return cv
    for d in (-1, 1): stem(cv, [(32 + d * 4, 58), (32 + d * 6, 50), (32 + d * 14, 44)], 1.6, WOOD)
    if low: blobs = [(18, 42, 10), (46, 42, 10), (32, 39, 12), (11, 49, 8), (53, 49, 8), (23, 50, 9), (42, 50, 9), (32, 51, 9)]
    else: blobs = [(32, top + 9, 12), (20, top + 15, 10), (45, top + 15, 10), (13, 43, 9), (51, 43, 9), (32, top + 20, 12), (24, 48, 9), (41, 48, 9)]
    crown(cv, blobs, p, seed)
    for i, (x, y, a, b) in enumerate(((13, 41, -9, -7), (51, 41, 9, -7), (22, top + 8, -9, -7), (43, top + 8, 9, -7), (32, top + 2, 1, -11), (14, 51, -10, -2), (50, 51, 10, -2), (27, top + 3, -6, -9), (38, top + 3, 6, -9))): leaf(cv, [(x, y), (x + a * .5, y + b * .7), (x + a, y + b)], 3.1, p, 'lance', seed=i)
    n = o['n']
    lo = 32 if low else top + 5
    spots = [(20, .30), (43, .22), (32, .55), (15, .72), (49, .66), (27, .92), (41, .95), (31, .12), (38, .42), (24, .60), (53, .86), (11, .95)][:n] if n > 5 else [(19, .30), (45, .26), (32, .62), (14, .92), (50, .88)][:n]
    for i, (x, f) in enumerate(spots):
        y = lo + f * (54 - lo)
        if st == 3:
            if i % 2 == 0: flower5(cv, x, y - 2)
            else: ball(cv, x, y, 2.4, ramp('4a7a2c 86b848 cfe88a'))
        elif o.get('berry'):
            b = ramp(o['berry'])
            ball(cv, x - 2.5, y - 1, 2.7, b); ball(cv, x + 2.5, y, 2.7, b); ball(cv, x, y + 3.5, 2.7, b)
        else: put(cv, fruit_of(o), x, y)
    return cv


def flower5(cv, x, y, c=('f4c8d8', 'fff4f0', 'f0c040')):
    x, y = int(x), int(y)
    im = blank()
    for dx, dy, k in ((0, -2, 1), (-2, 0, 1), (2, 0, 1), (0, 2, 0), (-1, -1, 1), (1, -1, 1), (-1, 1, 0), (1, 1, 0), (0, -1, 1), (-1, 0, 1), (1, 0, 1), (0, 1, 1), (0, 0, 2)): im[min(63, y + dy), min(63, x + dx)] = (*rgb(c[k]), 255)
    return lay(cv, im)


def tea(cv, st, o):
    o = {**o, 'p': GREEN, 'n': 0, 'low': None}
    if st < 3: return bush(cv, st, {**o, 'n': 1})
    for x, y in ((17, 38), (47, 38), (32, 56)):
        soilfoot(cv, [x], y + 1, 11)
        crown(cv, [(x - 7, y - 8, 7), (x + 7, y - 8, 7), (x, y - 11, 8), (x, y - 5, 8)], DARK, x)
        for i, dx in enumerate((-9, -3, 3, 9)):
            for d in (-1, 1): leaf(cv, [(x + dx, y - 14 + abs(dx) // 3), (x + dx + d * 2, y - 18 + abs(dx) // 3), (x + dx + d * 4, y - 20 + abs(dx) // 3)], 1.8, YELLOW if st == 4 else LEAF, 'lance', False, i)
        if st == 3: flower5(cv, x - 4, y - 7); flower5(cv, x + 6, y - 9)
    return cv


def vine(cv, st, o):
    p = o.get('p', LEAF)
    if st == 1: return sprout(cv, o)
    pole = WOOD if o.get('wood') else CANE
    soilfoot(cv, [14, 50], 57, 10)
    if o.get('wood'):
        for x in (11, 53): stem(cv, [(x, 58), (x, 8)], 2, WOOD)
        for y in ((14, 30) if st > 2 else (30,)): stem(cv, [(7, y), (57, y)], 1.3, WOOD)
        cl = [[(18, 58), (10, 44), (26, 34), (20, 16), (32, 12)], [(46, 58), (56, 44), (38, 34), (46, 18), (34, 12)]]
    else:
        for a, b in ((12, 27), (52, 37), (32, 32)): stem(cv, [(a, 58), (b, 6)], 1.3, pole)
        cl = [[(15, 58), (22, 44), (10, 32), (30, 20), (28, 8)], [(49, 58), (42, 44), (54, 32), (34, 20), (36, 8)]]
    g = {2: .55, 3: 1, 4: 1}[st]
    for n, c in enumerate(cl):
        q = curve(c)
        q = q[:max(4, int(len(q) * g))]
        t, s, tan = near(q)
        lay(cv, shade(np.abs(s) < 1.1, .6 + 0 * s, STALK))
        step = 5 if st > 2 else 7
        for i, k in enumerate(range(3, len(q), step)):
            x, y = q[k]
            for d in (-1, 1):
                j = (i * 5 + n * 3 + d) % 4
                if (i + d) % 2 == 0 or j > (0 if st > 2 else 2): leaf(cv, [(x, y), (x + d * 5, y - 4 + j), (x + d * (8 + j), y + j * 2 - 2)], 3.9 + j * .3, p, 'heart', seed=n * 31 + i * 2 + d)
    if st == 2: return cv
    spots = ((19, 24), (45, 24), (32, 40), (14, 45), (50, 46))[:o['n']]
    for i, (x, y) in enumerate(spots):
        if st == 3: flower5(cv, x, y, ('d8a0e8', 'fbe8ff', 'f0c040') if i % 2 else ('f4c8d8', 'fff4f0', 'f0c040'))
        elif o.get('pod'): pods(cv, x, y, o['pod'])
        else: put(cv, fruit_of(o), x, y)
    return cv


def ground(cv, st, o):
    if st == 1: return sprout(cv, o)
    p = GREEN
    soilfoot(cv, [20, 44], 56, 14)
    stem(cv, [(8, 50), (24, 36), (40, 54), (57, 40)], 1.2, STALK)
    for i, (x, y, d) in enumerate(((10, 48, -1), (18, 38, -1), (30, 36, 1), (42, 38, 1), (54, 42, 1), (12, 56, -1), (52, 54, 1))[:7 if st > 2 else 5]):
        s = 1 if st > 2 else .75
        stem(cv, [(x, y), (x + d * 2, y - 8 * s)], .9, STALK)
        leaf(cv, [(x, y - 5 * s), (x + d * 5 * s, y - 14 * s), (x + d * 9 * s, y - 13 * s)], 7 * s, p, 'heart', seed=i)
    if st == 2: return cv
    if st == 3:
        flower5(cv, 20, 32, ('f0a020', 'ffd24a', 'fff0b0')); flower5(cv, 46, 30, ('f0a020', 'ffd24a', 'fff0b0'))
        put(cv, greener(size(o['icon'], 17), 1), 34, 57, 'foot')
        return cv
    put(cv, size(o['icon'], 23), 47, 49, 'foot'); put(cv, size(o['icon'], 33), 24, 61, 'foot')
    return cv


def tree(cv, st, o):
    p = o.get('p', GREEN)
    bark = PALE if o.get('bark') else WOOD
    seed = zlib.crc32(o['slug'].encode())
    if st == 1:
        soilfoot(cv, [32], 58, 13)
        stem(cv, [(37, 58), (37, 24)], 1.2, CANE)
        stem(cv, [(31, 58), (32, 44), (31, 26)], 1.4, bark)
        for i, (y, d) in enumerate(((46, -1), (41, 1), (36, -1), (31, 1), (28, -1))): leaf(cv, [(31, y), (31 + d * 6, y - 6), (31 + d * 12, y - 3)], 3.6, p, 'oval', seed=i)
        leaf(cv, [(31, 28), (31, 22), (32, 15)], 3.4, p, 'oval', seed=9)
        stem(cv, [(30, 37), (38, 37)], .8, ramp('a03030 e05a4a ffb0a0'))
        return cv
    form = FORMS[o.get('form', 'round')]
    soilfoot(cv, [32], 60, 17 if st > 2 else 13)
    if st == 2:
        k, dy = .66, 17
        stem(cv, [(32, 60), (31, 50), (32, 40)], 2.4, bark, taper=.3)
        crown(cv, [(32 + (x - 32) * k, 8 + (y - 8) * k + dy - 4, r * k) for x, y, r in form], p, seed)
        return cv
    w = 3.6
    if o.get('form') == 'gnarl':
        stem(cv, [(30, 61), (38, 48), (24, 40), (22, 26)], w, bark, taper=.4); stem(cv, [(32, 52), (38, 42), (43, 28)], 2.4, bark, taper=.4)
    else:
        stem(cv, [(32, 61), (31, 48), (32, 30)], w, bark, taper=.25)
        stem(cv, [(31, 46), (24, 40), (20, 30)], 1.8, bark, taper=.3); stem(cv, [(32, 46), (40, 40), (44, 30)], 1.8, bark, taper=.3)
    for d in (-1, 1): stem(cv, [(32 + d * 2, 59), (32 + d * 5, 60), (32 + d * 8, 61)], 1.2, bark)
    crown(cv, form, p, seed)
    if st == 3:
        r = np.random.RandomState(seed)
        blossom = ('f0a8c4', 'ffe4ec', 'f0c040')
        for i in range(7):
            x, y, q = form[i % len(form)]
            x, y = x + r.randint(-5, 6), y + r.randint(-4, 6)
            if i % 2: flower5(cv, x, max(4, y), blossom)
            else: ball(cv, x, max(4, y), 2.4, ramp('4a7a2c 86b848 cfe88a'))
        return cv
    if o.get('foot'):   # bark, not fruit
        put(cv, size(o['icon'], o['s'] + 4), 45, 61, 'foot'); put(cv, size(o['icon'][:, ::-1], o['s']), 17, 61, 'foot')
        return cv
    spots = [(21, 19), (43, 17), (32, 29), (47, 30), (17, 31), (32, 9)][:o.get('n', 5)]
    if o.get('trunk'): spots = [(21, 20), (43, 19), (26, 38), (38, 42), (32, 28)]
    f = fruit_of(o)
    for x, y in spots: put(cv, f, x, y)
    put(cv, fruit_of(o, 2), 49, 61, 'foot')
    return cv


def frond(cv, x, y, a, L, p, w=3.2, drop=.55, seed=1, kind='frond'):
    r = math.radians(a)
    ex, ey = x + math.cos(r) * L, y - math.sin(r) * L
    return leaf(cv, [(x, y), (x + math.cos(r) * L * .55, y - math.sin(r) * L * .55 - L * .32), (ex, ey + L * drop)], w, p, kind, seed=seed)


def palm(cv, st, o):
    p = LEAF if o.get('broad') or o.get('fan') else GREEN
    kind, w = ('oval', 5.2) if o.get('broad') else ('lobe', 5) if o.get('fan') else ('blade', 3) if o.get('stilt') else ('frond', 3.8)
    soilfoot(cv, [32], 60, 14)
    if st == 1:
        for i, a in enumerate((25, 155, 60, 120, 90)): frond(cv, 32, 58, a, 20, p, w * .7, .2 if a != 90 else 0, i, kind)
        return cv
    cx, cy, L = (32, 40, 21) if st == 2 else (32, 21, 27)
    pal = STALK if o.get('broad') else WOOD
    if o.get('stilt') and st > 2:
        for d in (-1, 1): stem(cv, [(32, 46), (32 + d * 6, 52), (32 + d * 9, 60)], 1.4, WOOD)
    pts = [(31, 61), (28 if not o.get('broad') else 32, 44), (cx, cy)]
    stem(cv, pts, 3.4 if st > 2 else 3, pal, taper=.25)
    if pal is WOOD:
        q = curve(pts)
        for k in range(6, 44, 5): stem(cv, [(q[k][0] - 2, q[k][1]), (q[k][0] + 2, q[k][1])], .5, [WOOD[1]], line=False)
    ang = (-18, 198, 8, 172, 35, 145, 62, 118, 90)
    for i, a in enumerate(ang): frond(cv, cx, cy, a, L * (.86 if 60 < a < 120 else 1), p, w, .42 if a < 60 or a > 120 else .12, i, kind)
    if st == 2: return cv
    f = fruit_of(o)
    if st == 3: f = greener(size(f, f.shape[1] * .7), 1)
    for x, y in ((26, 31), (39, 32), (32, 37), (22, 40))[:o['n']]: put(cv, f, x, y)
    return cv


def pad(cv, x, y, a, L, w, p=BLUE, seed=1):
    r = math.radians(a)
    leaf(cv, [(x, y), (x + math.cos(r) * L / 2, y - math.sin(r) * L / 2), (x + math.cos(r) * L, y - math.sin(r) * L)], w, p, 'oval', False, seed)
    g = np.random.RandomState(seed)
    for _ in range(int(L * w / 14)):
        k, s = g.uniform(.2, .85), g.uniform(-.6, .6)
        dot(cv, x + math.cos(r) * L * k + math.sin(r) * w * s, y - math.sin(r) * L * k + math.cos(r) * w * s, rgb('fff4d6'))


def nopal(cv, st, o):
    p = ramp('17402c 24603a 3c8a4a 62b05c 9cd87c d0f0a0')
    soilfoot(cv, [32], 60, 16)
    if st == 1:
        pad(cv, 32, 59, 90, 24, 8, p); return cv
    if st > 2:
        pad(cv, 26, 34, 135, 19, 6.5, p, 4); pad(cv, 38, 34, 50, 21, 7, p, 5); pad(cv, 32, 32, 95, 23, 7, p, 6)
    pad(cv, 28, 48, 150, 20, 7, p, 2); pad(cv, 37, 46, 32, 20, 7, p, 3)
    pad(cv, 32, 60, 90, 29, 10, p, 1)
    tips = ((14, 21), (52, 17), (30, 8), (11, 37), (54, 34))
    if st == 3:
        for x, y in tips: flower5(cv, x, y, ('f0a020', 'ffd24a', 'c03030'))
    if st == 4:
        for x, y in tips: ball(cv, x, y, 3.2, ramp('7a1438 b82450 e84c70 ffa0a8'))
        for x, y in ((24, 23), (42, 24)): ball(cv, x, y, 2.6, ramp('7a1438 b82450 e84c70 ffa0a8'))
    return cv


def dragon(cv, st, o):
    p = ramp('17402c 24603a 3c8a4a 62b05c 9cd87c d0f0a0')
    soilfoot(cv, [32], 60, 13)
    if st == 1:
        for x, h in ((26, 16), (37, 22)): stem(cv, [(x, 59), (x - 1, 59 - h)], 2.4, p)
        return cv
    stem(cv, [(32, 61), (32, 20 if st > 2 else 30)], 2.6, WOOD)
    arms = [(-1, 20, 46), (1, 20, 46), (-1, 11, 36), (1, 11, 36)] + ([(-1, 26, 54), (1, 27, 53)] if st > 2 else [])
    top = 14 if st > 2 else 26
    for i, (d, w, y) in enumerate(arms):
        if st == 2: w, y = w * .7, y + 4
        stem(cv, [(32 + d * 2, 58), (32 + d * 3, top + 4), (32 + d * w * .7, top - 12), (32 + d * w, y)], 2.3, p)
    if st == 3:
        for x, y in ((12, 34), (52, 34), (32, 13)): flower5(cv, x, y, ('e8e0a0', 'ffffff', 'f0c040'))
    if st == 4:
        for x, y in ((12, 40), (52, 40), (23, 22), (42, 22), (32, 47)): put(cv, size(o['icon'], 16, 17), x, y)
    return cv


def cane(cv, st, o):
    if st == 1: return sprout(cv, o, tall=4)
    p = ramp('6a4a6a 9a6a5a c8a048 e8d070') if st == 4 else CANE
    n = 3 if st == 2 else 5
    h = {2: 22, 3: 34, 4: 40}[st]
    soilfoot(cv, [18, 32, 46], 58, 10)
    for i, x in enumerate((14, 50, 23, 41, 32)[5 - n:]):
        t = 58 - h + (i % 2) * 4
        stem(cv, [(x, 59), (x + (x - 32) * .1, t)], 2.1, p)
        for y in range(54, int(t), -7): stem(cv, [(x - 1 + (x - 32) * .05, y), (x + 1 + (x - 32) * .05, y)], .5, [rgb('5a3a2a')], line=False)
        for j, a in enumerate((20, 160, 60, 120)): frond(cv, x + (x - 32) * .1, t + 2, a, 14 if st > 2 else 11, LEAF, 1.9, .3, i * 5 + j, 'blade')
    return cv


def bamboo(cv, st, o):
    g = ramp('2e5a2c 4e8a38 86b84c c8e07c')
    if st == 1:
        for x, y in ((18, 40), (45, 41), (32, 58)): soilfoot(cv, [x], y, 6); leaf(cv, [(x, y), (x, y - 6), (x, y - 13)], 3.4, ramp('4a3a24 7a5a30 a88848 d0b870'), 'heart')
        return cv
    soilfoot(cv, [18, 32, 46], 58, 11)
    for i, (x, t) in enumerate(((13, 14), (51, 12), (24, 6), (41, 5))[: 4 if st > 2 else 2]):
        if st == 2: x, t = (22, 28) if i else (42, 24), 0; x, t = x
        stem(cv, [(x, 58), (x, t)], 1.9, g)
        for y in range(52, int(t) + 2, -8): stem(cv, [(x - 2, y), (x + 2, y)], .5, [g[0]], line=False)
        for j in range(5):
            d = 1 if j % 2 else -1
            leaf(cv, [(x, t + 2 + j * 6), (x + d * 5, t - 1 + j * 6), (x + d * 11, t + 3 + j * 6)], 2.1, LEAF, 'lance', False, i * 7 + j)
    f = size(turn(o['icon'], 38), h=24 if st == 4 else 13)
    if st == 3: f = greener(f, .5)
    for x, y in ((17, 56), (47, 56), (32, 61)): put(cv, f, x, y, 'foot') if st > 2 else None
    return cv


def sunflower(cv, st, o):
    if st == 1: return sprout(cv, o, tall=2)
    im = o['icon'][:int(o['icon'].shape[0] * .7)]
    for x, y, h in ((16, 42, 24), (48, 42, 24), (32, 60, 34)):
        k = {2: .72, 3: .95, 4: 1}[st]
        h *= k
        soilfoot(cv, [x], y, 7)
        stem(cv, [(x, y), (x + 1, y - h)], 1.5, STALK)
        for i, (d, f) in enumerate(((-1, .25), (1, .4), (-1, .6))): leaf(cv, [(x, y - h * f), (x + d * 6 * k, y - h * f - 5), (x + d * 11 * k, y - h * f - 1)], 3.8 * k, LEAF, 'heart', seed=i)
        if st == 3: ball(cv, x + 1, y - h, 4.4, LEAF); leaf(cv, [(x - 1, y - h - 2), (x, y - h - 5), (x + 1, y - h - 8)], 2, YELLOW, 'lance', False)
        if st == 4: put(cv, size(im, 25 if y > 50 else 22), x + 1, y - h)
        if st == 2: leaf(cv, [(x + 1, y - h + 2), (x, y - h - 3), (x + 1, y - h - 7)], 2.4, LEAF, 'lance')
    return cv


def corn(cv, st, o):
    if st == 1: return sprout(cv, o, tall=4)
    ear = o['icon'][:int(o['icon'].shape[0] * .8), int(o['icon'].shape[1] * .24):int(o['icon'].shape[1] * .76)]
    for n, (x, y, h) in enumerate(((16, 42, 38), (48, 42, 38), (32, 61, 48))):
        k = {2: .5, 3: .92, 4: 1}[st]
        h *= k
        soilfoot(cv, [x], y, 7)
        stem(cv, [(x, y), (x, y - h * .84)], 1.6, STALK)
        for i in range(6 if st > 2 else 4):
            d = 1 if i % 2 else -1
            b = y - h * (.12 + i * .14)
            leaf(cv, [(x, b), (x + d * 7 * k, b - 11 * k), (x + d * 13 * k, b - 1)], 2.5 * k + .3, LEAF, 'blade', seed=n * 7 + i)
        if st > 2:
            for a in (-3, 0, 3): stem(cv, [(x, y - h * .84), (x + a, y - h)], .7, STRAW)
        if st == 4: put(cv, size(ear, h=19), x + (4 if n != 1 else -4), y - h * .42)
        if st == 3: leaf(cv, [(x + 2, y - h * .28), (x + 5, y - h * .4), (x + 5, y - h * .58)], 2.8, YELLOW, 'oval', False)
    return cv


def clover(cv, st, o):
    r = np.random.RandomState(5)
    if st == 1: return sprout(cv, o)
    soilfoot(cv, [16, 32, 48], 57, 13)
    n = {2: 13, 3: 26, 4: 26}[st]
    top = {2: 38, 3: 28, 4: 26}[st]
    pts = sorted([(9 + (i * 17) % 47 + r.randint(-2, 3), top + (i * 11) % (55 - top) + r.randint(-1, 2)) for i in range(n)], key=lambda q: q[1])
    heads = [(12, 27), (24, 18), (39, 20), (51, 28), (19, 38), (33, 32), (46, 41)]
    if st > 2:
        for x, y in heads: stem(cv, [(x, y + 20), (x, y)], .8, STALK)
    for i, (x, y) in enumerate(pts):
        for a, b in ((-3.4, 1), (3.4, 1), (0, -3.2)): ball(cv, x + a, y + b, 3.1, GREEN[1:] if i % 3 else LEAF[1:], shine=False)
        dot(cv, x, y, rgb('cdf08e'))
    if st > 2:
        for i, (x, y) in enumerate(heads):
            if st == 3: ball(cv, x, y, 2.4, ramp('6a9a4a a8cc6e e0f0b8'), shine=False); continue
            crown(cv, [(x, y, 4.4)], ramp('b8a0b0 d8c4cc f0e4e4 fff8f0 ffffff'), i + 2, tuft=1.6)
    return cv


def pineapple(cv, st, o):
    for x, y in ((17, 41), (47, 41), (32, 60)):
        soilfoot(cv, [x], y, 9)
        k = {1: .72, 2: .9, 3: 1, 4: 1}[st]
        for i, a in enumerate((12, 168, 35, 145, 60, 120, 90)): frond(cv, x, y, a, 17 * k, SAGE, 2.6, .1, i, 'blade')
        if st == 3: put(cv, greener(size(o['icon'], h=17), .9), x, y - 8, 'foot')
        if st == 4: put(cv, size(o['icon'], h=31 if y > 50 else 27), x, y - 3, 'foot')
        if st > 2:
            for i, a in enumerate((25, 155)): frond(cv, x, y, a, 14, SAGE, 2.4, .1, i, 'blade')
    return cv


# ---- flowers: stems with the tinted heads of assets/img/flowers-pixel ----

def tinted(shape, tint, folder):
    pet = np.array(Image.open(f'{folder}/{shape}-petals.png').convert('RGBA'))
    cen = np.array(Image.open(f'{folder}/{shape}-centre.png').convert('RGBA'))
    c = pet[..., :3].astype(float) / 255 * np.array(rgb(tint)) * 1.25
    pet[..., :3] = np.clip(c, 0, 255)
    m = cen[..., 3] > 0
    if cen.shape == pet.shape: pet[m] = cen[m]
    ys, xs = np.nonzero(pet[..., 3] > 127)
    return pet[ys.min():ys.max() + 1, xs.min():xs.max() + 1]


def bud(cv, x, y, c):
    """A closed bud: green below, the flower's colour at the tip."""
    c = np.array(rgb(c), float)
    leaf(cv, [(x, y + 1), (x, y - 3), (x, y - 7)], 2.6, [tuple(int(v) for v in c * f) for f in (.55, .7, .85, 1)], 'oval', False)
    for d in (-1, 1): leaf(cv, [(x, y + 3), (x + d * 3, y), (x + d * 2, y - 4)], 1.6, LEAF, 'lance', False)
    return cv


def flower(cv, st, o):
    if st == 1: return sprout(cv, o)
    big = o['shape'] in ('spike', 'bell', 'cluster')
    wood = o['slug'] in WOODY
    if wood and st > 2:
        soilfoot(cv, [32], 59, 18)
        for d in (-1, 1): stem(cv, [(32 + d * 3, 59), (32 + d * 6, 50), (32 + d * 12, 42)], 1.8, WOOD)
        crown(cv, [(32, 24, 13), (19, 30, 10), (45, 30, 10), (13, 42, 9), (51, 42, 9), (32, 36, 12), (24, 48, 9), (41, 48, 9)], o['p'], zlib.crc32(o['slug'].encode()))
        spots = ((20, 23), (43, 21), (32, 35), (13, 41), (51, 40), (24, 50), (42, 52), (32, 11))
        for x, y in spots: put(cv, size(o['head'], 16, 17), x, y) if st == 4 else bud(cv, x, y, o['tint'])
        return cv
    k = {2: .72, 3: .95, 4: 1}[st]
    for n, (x, y, h, lean) in enumerate(((15, 41, 23, -2), (49, 41, 23, 2), (32, 40, 29, 0), (22, 60, 25, -2), (43, 60, 27, 2))):
        h *= k
        soilfoot(cv, [x], y, 7)
        stem(cv, [(x, y), (x, y - h * .6), (x + lean, y - h)], 1.1, STALK)
        for i, (d, f) in enumerate(((-1, .1), (1, .12), (-1, .35), (1, .5))):
            if o['blade']: leaf(cv, [(x, y), (x + d * (3 + i), y - h * .5), (x + d * (6 + i), y - h * (.55 + .12 * i))], 1.9, o['p'], 'blade', seed=i)
            else: leaf(cv, [(x, y - h * f), (x + d * 5 * k, y - h * f - 5), (x + d * 9 * k, y - h * f - 2)], 2.9 * k + .3, o['p'], 'lance', seed=i)
        if st == 3: bud(cv, x + lean, y - h, o['tint'])
        if st == 4: put(cv, size(o['head'], 19, 22 if big else 19), x + lean, y - h)
    return cv


WOODY = {'red-hibiscus', 'bougainvillea', 'frangipani', 'ixora', 'allamanda', 'damask-rose', 'bayahibe-rose', 'fuchsia', 'cantuta', 'lignum-vitae', 'pride-of-barbados', 'chaconia', 'copihue', 'passionflower', 'poinsettia', 'heather'}
BLADED = {'lily', 'tulip', 'orchid', 'bell'}
HABITS = {f.__name__: f for f in (plant, root, tuber, bush, tea, vine, ground, tree, palm, nopal, dragon, cane, bamboo, sunflower, corn, clover, pineapple, flower)}


def rows(name):
    with open(os.path.join(DATA, name)) as f: return [[c.strip() for c in l.split('|')] for l in f if '|' in l and l[0] != '#']


def jobs():
    """slug => (habit, options) of everything that can stand in a bed."""
    out = {}
    for s in [r[0] for r in rows('crops5.txt')] + [r[0] for r in rows('hybrids.txt')]:
        if s not in CROPS: print('no habit for', s); continue
        h, o = CROPS[s]
        p = f'{SRC}/{s}.png'
        out[s] = (h, {**o, 'slug': s, 'icon': icon(p) if os.path.exists(p) else None})
    looks = {r[0]: r for r in rows('flower_looks.txt')}
    for r in rows('flowers.txt'):
        look = looks.get(r[0]) or print('no look for', r[0])
        if look: out[r[0]] = ('flower', {'slug': r[0], 'shape': look[1], 'tint': look[2][1:], 'head': tinted(look[1], look[2][1:], SRC + '/../flowers-pixel'), 'blade': look[1] in BLADED, 'p': [LEAF, GREEN, BLUE][zlib.crc32(r[0].encode()) % 3]})
    return out


def main(only):
    os.makedirs(OUT, exist_ok=True)
    n = 0
    for s, (h, o) in jobs().items():
        if only and s not in only and h not in only: continue
        for st in range(1, 5): save(HABITS[h](blank(), st, o), f'{OUT}/grow-{s}-{st}.png'); n += 1
    print(n, 'pictures in', OUT)


if __name__ == '__main__':
    a = sys.argv[1:]
    if a and os.path.isdir(a[0]): SRC = a.pop(0)
    main(set(a))
