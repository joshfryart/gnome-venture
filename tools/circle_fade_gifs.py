#!/usr/bin/env python3
"""Circular hard-pixel dithered edge fade -> transparent-corner GIFs (works on any bg).
usage: circle_fade_gifs.py in.gif out.gif [scale=4] [inner=.74]"""
import sys, numpy as np
from PIL import Image, ImageSequence
src, dst = sys.argv[1], sys.argv[2]
sc = int(sys.argv[3]) if len(sys.argv) > 3 else 4  # dither cell in output px (multiple of the sprite pixel size)
inner = float(sys.argv[4]) if len(sys.argv) > 4 else .74
im = Image.open(src); W, H = im.size; w, h = W // sc, H // sc
yy, xx = np.mgrid[0:h, 0:w]
r = np.hypot(xx + .5 - w / 2, yy + .5 - h / 2) / (min(w, h) / 2)
bay = np.array([[0, 8, 2, 10], [12, 4, 14, 6], [3, 11, 1, 9], [15, 7, 13, 5]]) / 16.0
thr = bay[yy % 4, xx % 4]
# 6 hard bands: keep fraction falls 1 -> 0 between inner and 1.0
k = np.clip((1 - r) / (1 - inner), 0, 1)
k = np.round(k * 5) / 5
keep = (k > thr) | (k >= 1)
keep &= r < 1.0
mask = np.kron(keep, np.ones((sc, sc), bool))
frames, durs = [], []
for f in ImageSequence.Iterator(im):
    a = np.array(f.convert('RGBA')); a[..., 3] = np.where(mask, 255, 0); frames.append(Image.fromarray(a)); durs.append(f.info.get('duration', 80))
frames[0].save(dst, save_all=True, append_images=frames[1:], duration=durs, loop=0, disposal=2, transparency=0, optimize=False)
print(dst, len(frames), W, H)
