#!/usr/bin/env python3
"""Draws the test app's launcher icon from the game's own: a dusk violet badge instead of green, and a lit lamp beside the hat.
Usage: test_icon.py <repo folder>   (writes android/app/src/debug/res/mipmap-xxxhdpi/ic_launcher.png, which is kept in git)"""
import os, sys
from PIL import Image
root = sys.argv[1]
im = Image.open(os.path.join(root, 'game/assets/img/icon-192.png')).convert('RGBA').resize((64, 64), Image.NEAREST)
rgb = lambda h: tuple(int(h[i:i + 2], 16) for i in (0, 2, 4)) + (255,)
px = im.load()
for y in range(64):
    for x in range(64):
        r, g, b, a = px[x, y]
        if a and g > r and g > b: px[x, y] = (g * 6 // 10 + r // 8, g * 4 // 10, min(255, g + 20), a)
LAMP = """
....kkk....
...k...k...
...k...k...
..kkkkkkk..
..kbbbbbk..
.kkkkkkkkk.
.kyyywyyyk.
.kyywwwyyk.
.kyywwwyyk.
.kyyywyyyk.
.koyyyyyok.
.kkkkkkkkk.
..kbbbbbk..
..kkkkkkk..""".split()
INK = {'k': rgb('2a1a10'), 'b': rgb('9a6b3f'), 'y': rgb('f5cf6a'), 'w': rgb('fff3c8'), 'o': rgb('f08a24')}
for j, row in enumerate(LAMP):
    for i, c in enumerate(row):
        if c in INK: px[47 + i, 12 + j] = INK[c]
out = os.path.join(root, 'android/app/src/debug/res/mipmap-xxxhdpi/ic_launcher.png')
os.makedirs(os.path.dirname(out), exist_ok=True)
im.resize((192, 192), Image.NEAREST).save(out)
