#!/usr/bin/env python3
"""Pictures of the garden that no artist drew: the gnome's hovel (72x56) and the five lamp posts (64x64, the amber lamppost in each region's colour).
   python3 tools/rework/garden5_art.py <game/assets/img of a full checkout> <folder to write to, e.g. game/assets/img/gyard>"""
import colorsys, math, random, sys
from PIL import Image, ImageDraw

SRC, OUT = sys.argv[1], sys.argv[2]
INK = (38, 28, 26, 255)
LAMPS = {'na': None, 'nwe': 0.56, 'ca': 0.02, 'cb': 0.47, 'sa': 0.29}   # hue of the light; none = amber as drawn


def lamp(code, hue):
    im = Image.open(f'{SRC}/ph/amber-lamppost.png').convert('RGBA')
    px = im.load()
    for y in range(im.height):
        for x in range(im.width):
            r, g, b, a = px[x, y]
            h, s, v = colorsys.rgb_to_hsv(r / 255, g / 255, b / 255)
            if a and hue is not None and s > .35 and .02 < h < .2:   # the glass and its flame
                px[x, y] = tuple(int(c * 255) for c in colorsys.hsv_to_rgb((hue + (h - .1) * .5) % 1, s * .85, min(1, v * 1.05))) + (a,)
    im.save(f'{OUT}/lamp-{code}-l1.png')


def hovel():
    W, H, FLOOR = 72, 56, 52
    im = Image.new('RGBA', (W, H)); d = ImageDraw.Draw(im); px = im.load(); rnd = random.Random(7)
    cx, rx, ry = 34, 31, 36
    d.polygon([(58, FLOOR), (71, FLOOR), (66, 38), (60, 34)], fill=(38, 28, 60, 90))   # shadow, to the right like the other houses
    d.rectangle((49, 8, 56, 30), fill=INK); d.rectangle((50, 10, 55, 30), fill=(150, 146, 158, 255)); d.rectangle((54, 10, 55, 30), fill=(112, 106, 124, 255))
    d.rectangle((48, 7, 57, 10), fill=INK); d.rectangle((49, 8, 56, 9), fill=(186, 182, 190, 255))
    for y in (14, 19, 24): d.line((50, y, 53, y), fill=(112, 106, 124, 255))
    greens = [(156, 214, 92), (116, 184, 72), (80, 148, 62), (54, 112, 56), (38, 82, 52)]
    for y in range(H):   # the turf roof
        for x in range(W):
            u, v = (x + .5 - cx) / rx, (y + .5 - FLOOR) / ry
            q = u * u + v * v
            if v > 0 or q > 1: continue
            if q > .925 or y == FLOOR - 1: px[x, y] = INK; continue
            light = .5 + u * .62 + (1 + v) * .5 + rnd.uniform(-.14, .14)
            px[x, y] = greens[max(0, min(4, int(light * 3.2)))] + (255,)
    for _ in range(26):   # tufts
        x, y = rnd.randrange(8, 60), rnd.randrange(20, 46)
        if px[x, y][3] and px[x, y] != INK and px[x, y + 1] != INK: px[x, y] = greens[0] + (255,); px[x, y + 1] = greens[3] + (255,)
    for y in range(29, FLOOR):   # the plastered front, set into the hill
        for x in range(W):
            u, v = (x + .5 - cx) / 24.5, (y + .5 - FLOOR) / 23
            q = u * u + v * v
            if q <= 1: px[x, y] = INK if q > .9 else ((138, 90, 51, 255) if q > .76 else ((246, 226, 178, 255) if u < .35 else (222, 192, 142, 255)))
    d.ellipse((25, 33, 43, 57), fill=INK); d.ellipse((26, 34, 42, 56), fill=(110, 66, 40, 255)); d.ellipse((28, 36, 40, 56), fill=(206, 62, 48, 255))   # the round door
    for x in (31, 34, 37): d.line((x, 37, x, 51), fill=(164, 42, 40, 255))
    d.line((29, 40, 29, 50), fill=(238, 116, 86, 255)); d.rectangle((37, 44, 38, 45), fill=(255, 214, 90, 255))
    for x in (13, 47):   # windows
        d.ellipse((x, 39, x + 8, 47), fill=INK); d.ellipse((x + 1, 40, x + 7, 46), fill=(255, 218, 110, 255)); d.line((x + 4, 40, x + 4, 46), fill=(120, 72, 40, 255)); d.line((x + 1, 43, x + 7, 43), fill=(120, 72, 40, 255))
        d.point((x + 2, 41), fill=(255, 246, 200, 255))
    d.rectangle((0, FLOOR, W, H), fill=(0, 0, 0, 0))
    d.rectangle((25, FLOOR - 1, 43, FLOOR + 2), fill=INK); d.rectangle((26, FLOOR, 42, FLOOR + 1), fill=(168, 162, 170, 255))   # the doorstep
    for x, y, c in ((12, 33, (255, 122, 150)), (20, 25, (255, 236, 120)), (30, 20, (255, 255, 255)), (42, 22, (255, 122, 150)), (55, 34, (255, 236, 120)), (8, 43, (255, 255, 255)), (60, 44, (255, 122, 150))):
        for dx, dy in ((0, -1), (1, 0), (0, 1), (-1, 0)): px[x + dx, y + dy] = c + (255,)
        px[x, y] = (214, 130, 30, 255)
    for x, y, r in ((53, 3, 2), (57, 1, 1)): d.ellipse((x - r, y - r, x + r, y + r), fill=(236, 236, 244, 230))
    im.save(f'{OUT}/hovel-l1.png')


for k, v in LAMPS.items(): lamp(k, v)
hovel()
