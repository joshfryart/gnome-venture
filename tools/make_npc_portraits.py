#!/usr/bin/env python3
"""NPC portraits (80x100) in the polished hard-pixel Hearth Pop style. Shared by all passes.
Run: python3 tools/make_npc_portraits.py art-creator-guide-v2/portraits/live
Imports the palette kit from tools/make_guide_mockups_v2.py (never edits it).
PASS 0 (draft): canvas, disc backdrop, outline, ramps, flat blocks + basic shade band, identity/silhouette.
PASS 1 (form and light): every part lit per pixel from kit normal fields (spheres, cones, tubes, pillows) snapped to
crisp bands, upper-left key, cool-violet shade/deep, warm bounce; AO rows where parts meet, contact casts (head on
collar, hat/turban on face, braids/props on cloth), glossy specular on wet noses, carapace, berries, bowl, charm;
disc-coloured rim light lower-right; the figure casts a 2-band shadow onto the backdrop disc."""
import os, sys
import numpy as np
from PIL import Image, ImageDraw
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import make_guide_mockups_v2 as K
from make_guide_mockups_v2 import hx, ramp, INK, CREAM, EMBER, GOLD, MOSS, SEA, DUSK, PETAL, WOOD, STONE

W, H = 80, 100
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ORIG = os.path.join(ROOT, 'game/assets/img/ph')
DISC_C, DISC_R = (40, 42), 31

# ---- extra ramps (hi, base, shade, deep) ----
LLAMA = ramp('#ecc796', '#cf9c68', '#a06a48', '#613c3c')
LLAMA_L = ramp('#fff4d6', '#f2dfb8', '#cdb09c', '#8c6c7c')
HAT = ramp('#a47450', '#744a34', '#4c2e2e', '#2f1d27')
EAR_IN = ramp('#ffd0c0', '#f2a090', '#c06a6a', '#7a3a4a')
BEETLE = ramp('#c07a4a', '#8e5236', '#5f3430', '#37202a')
BEETLE_L = ramp('#e8b682', '#c98a58', '#9a5e40', '#5e3a36')
GRASS = ramp('#d4ec84', '#86c85c', '#43964e', '#255a4a')
TORT = ramp('#c4e07a', '#86c35a', '#47965a', '#27604f')
TORT_L = ramp('#f2e8a8', '#dcc878', '#b09050', '#6e5040')
SHELL = ramp('#c98c52', '#9a6038', '#6a3e34', '#412530')
SHELL_P = ramp('#fff0b0', '#f0d078', '#c89a50', '#7e5a3e')
BEAK = ramp('#ffe6a8', '#e8b868', '#b87a48', '#6e4034')
BERRY = ramp('#ff8a7a', '#e8493b', '#b52e3f', '#6e2038')
ORANGE = ramp('#ffd070', '#f59a2e', '#c8661f', '#7e3a24')
BOWL = ramp('#a8e4f0', '#5fb4d8', '#3a78b0', '#2a4a7a')
SHROOM = ramp('#e8b090', '#b8745a', '#8a4a48', '#522e3c')
DOG = ramp('#e8b080', '#c07c4c', '#8a5238', '#523028')
GREY = ramp('#d2d4e0', '#9ea2b8', '#6e7290', '#404462')
FERN = ramp('#d4f08a', '#8ed25e', '#46a050', '#256052')
DISC = {'abuela': DUSK, 'bracken': ramp('#a8e070', '#58b858', '#3a8c52', '#22584c'),
        'mossbead': ramp('#8cd078', '#46a463', '#2f7a5c', '#1d4a48')}

SHIRT = ramp('#fff4d6', '#f2e2c4', '#cdb0b0', '#8a6a80')
STEM = ramp('#fff4d6', '#f0e0c0', '#c8aaa0', '#806070')

# ====================== PORTRAIT LIGHT KIT (pass 1: form and light) ======================
# Portraits draw on the kit's 100x100 Layer grid with the 80px canvas offset by OX, so every kit shader (normal fields,
# crisp bands, casts, self_shadow, rim_light) works unchanged; the frame is cropped back to 80x100 at the end.
# Coordinates in this file are portrait coordinates (0..79, 0..99); wrappers add OX.
OX = 10
XX, YY = K.XX, K.YY
PX = XX - OX

class PL(K.Layer):
    def px(s, x, y, c): K.Layer.px(s, x + OX, y, c)
    def rect(s, x0, y0, x1, y1, c): K.Layer.rect(s, x0 + OX, y0, x1 + OX, y1, c)
    def ell(s, cx, cy, rx, ry, c): K.Layer.ell(s, cx + OX, cy, rx, ry, c)
    def poly(s, pts, c): K.Layer.poly(s, [(x + OX, y) for x, y in pts], c)
    def line(s, x0, y0, x1, y1, c, w=1): K.Layer.line(s, x0 + OX, y0, x1 + OX, y1, c, w)

def Me(cx, cy, rx, ry): return K.mask_ell(cx + OX, cy, rx, ry)
def Mp(*pts): return K.mask_poly([(x + OX, y) for x, y in pts])
def Mr(x0, y0, x1, y1): return (PX >= x0) & (PX <= x1) & (YY >= y0) & (YY <= y1)
def Ml(*segs, w=1): return K.mask_lines([(a + OX, b, c + OX, d) for a, b, c, d in segs], w)
def sn(cx, cy, rx, ry, **kw): return K.sphere_n(cx + OX, cy, rx, ry, **kw)
def sph(L, cx, cy, rx, ry, r, **kw): return K.shaded_sphere(L, cx + OX, cy, rx, ry, r, **kw)
def fld(L, m, n, r, **kw): K.shade_field(L, m, *n, r, **kw); return m
def tube(L, pts, r, **kw): return K.shaded_tube(L, [(x + OX, y, w) for x, y, w in pts], r, **kw)
def tubef(pts): return K.tube_field([(x + OX, y, w) for x, y, w in pts])
def pillow(L, m, r, R=3., **kw): return fld(L, m, K.pillow_n(m, R), r, **kw)
def cone(L, m, r, **kw): return K.shaded_cone(L, m, r, **kw)
HB = dict(hi=.6, base=-.02, shade=-.34)     # faces: bigger lit/base planes, terminator pushed lower-right (appeal)
CB = dict(hi=.55, base=.08, shade=-.25)     # cloth
def concave(n): return (-n[0], -n[1], n[2])
def vis(L, m): return m & K.solid(L)
def gloss(L, m, n, r, k=.9):
    """glossy material: widen the specular hot spot (wet nose, carapace, berries, glazed bowl)."""
    d = n[0] * K.HALF[0] + n[1] * K.HALF[1] + n[2] * K.HALF[2]
    T = K.tones(r); a = L.arr(); sel = m & (d > k) & ~K.emissive(L); a[sel, :3] = T[0]; L.put(a)
def tone_dots(L, pts, r, lit_ramp):
    """paint dots/studs that keep the light band of the surface they sit on (lit -> hi, shade -> shade)."""
    ti = K.tone_idx(L, r)
    for x, y in pts:
        t = ti[y, x + OX]
        L.px(x, y, lit_ramp[0] if t in (0, 1) else lit_ramp[1] if t == 2 else lit_ramp[2])
def snout_nose(L, x, y, rx, ry, r, cast=1, nostrils=None, wet=False):
    """designed nose: lit tip (forced spec), dark underside row, nostril shadows."""
    m, n = sph(L, x, y, rx, ry, r, cast=cast)
    if wet: gloss(L, m, n, r, .93)
    K.darken(L, m & ~K.shift(m, 0, -1))
    for qx, qy in (nostrils or ()): L.px(qx, qy, r[3])
    return m
def ao(L, occ, recv, steps=1):
    """ambient occlusion: a 1px dark row where a part meets the one behind it."""
    K.darken(L, K.dilate(occ, 1) & ~occ & recv & K.solid(L) & ~K.emissive(L), steps)

def disc_layer(r):
    """backdrop disc on the 100px grid: base, 2px shade crescent lower-right, 1px outline in its own deep tone."""
    a = np.zeros((K.S, K.S, 4), np.uint8); cx, cy = DISC_C[0] + OX, DISC_C[1]; R = DISC_R
    d = np.hypot(XX - cx + .5, YY - cy + .5) <= R
    inner = np.hypot(XX - cx + 2.5, YY - cy + 2.5) <= R
    a[d] = (*r[1], 255); a[d & ~inner] = (*r[2], 255)
    edge = d & ~(K.shift(d, 1, 0) & K.shift(d, -1, 0) & K.shift(d, 0, 1) & K.shift(d, 0, -1))
    a[edge] = (*r[3], 255)
    return a, d, edge

def render(L, r):
    """light rig + compose: disc-coloured rim on the lower-right silhouette, figure cast onto the disc, ink outline."""
    K.rim_light(L, r[0], k=.55, k2=.28)
    a, d, edge = disc_layer(r)
    fig = K.solid(L)
    out = K.dilate(fig, 1) & ~fig
    near = (K.shift(fig, 2, 3) | K.shift(fig, 3, 4)) & d & ~edge & ~fig & ~out
    far = (K.shift(fig, 4, 6) | K.shift(fig, 5, 7)) & d & ~edge & ~fig & ~out & ~near
    step = {r[1]: r[2], r[2]: r[3], r[3]: r[3]}
    for m, k in ((near, 2), (far, 1)):
        for c0 in (r[1], r[2]):
            sel = m & np.all(a[..., :3] == c0, -1)
            c1 = c0
            for _ in range(k): c1 = step[c1]
            if k == 2 and c0 == r[1]: c1 = K.mix(r[2], r[3], .5)   # near core shadow sits between shade and deep
            a[sel, :3] = c1
    f = L.arr(); a[fig] = f[fig]; a[out] = (*INK, 255)
    a = a[:, OX:OX + W].copy(); a[a[..., 3] > 0, 3] = 255
    return Image.fromarray(a, 'RGBA')

# ================= ABUELA QUILLA: llama elder =================
def abuela():
    L = PL()
    # ears (tall tubes behind the hat) with a concave pink inner
    ears = np.zeros((K.S, K.S), bool)
    for sx in (1, -1):
        cx = 40 + sx * 21
        m, n, s = tube(L, [(cx, 40, 4.2), (cx + sx * .8, 24, 3.6), (cx + sx * 2, 10, .7)], LLAMA)
        im_, inn, _ = tubef([(cx + sx * .3, 36, 1.8), (cx + sx * 1.0, 24, 1.6), (cx + sx * 1.8, 15, .3)])
        fld(L, im_ & m, concave(inn), EAR_IN, spec=False, rim=False)
        ears |= m
    # neck: cylinder down into the poncho
    neck = cone(L, Mr(30, 58, 50, 84), LLAMA, tilt=.1, curve=.85, spec=False, bands=HB)[0]
    # poncho: flared cone, shoulders face up into the light, soft folds, stripes re-skinned band for band
    pon = Mp((8, 100), (12, 88), (24, 80), (31, 76), (49, 76), (56, 80), (68, 88), (72, 100))
    cone(L, pon, EMBER, tilt=-.22, folds=3, fold_amp=.38, curve=.8, spec=False, bands=CB)
    for y0, y1, rr, sft in ((86, 89, SEA, 0), (90, 91, GOLD, 0), (92, 95, PETAL, 0), (96, 97, SEA, 1), (98, 99, EMBER, 1)):
        K.overlay(L, pon & Mr(0, y0, 79, y1), EMBER, rr, sft)
    for x in range(14, 68, 4):
        tone_dots(L, [(x, 87), (x + 1, 88)], SEA, (CREAM, SHIRT[1], SHIRT[2]))
    K.self_shadow(L, vis(L, neck) & Mr(0, 0, 79, 79), pon, near=2, far=3, deep=1)   # neck/head on the collar
    ao(L, neck, pon)
    # braids: plaited lobes hanging over the poncho, each lobe casts on the next
    braids = np.zeros((K.S, K.S), bool)
    for sx in (1, -1):
        bx = 40 + sx * 22
        for i, y in enumerate(range(52, 84, 4)):
            braids |= sph(L, bx - .5 + (.6 if i % 2 else -.6), y + 2, 2.3, 2.7, GREY, cast=1, spec=False)[0]
        braids |= sph(L, bx - .5, 85, 2.2, 1.3, EMBER, cast=1, spec=False)[0]
        braids |= tube(L, [(bx - .5, 86, 1.6), (bx - .5 + sx * .5, 89, 1.2)], GREY, cast=1, spec=False)[0]
    # charm on the right braid (glossy bead)
    cm, cn = sph(L, 59.5, 81, 1.8, 2.6, SEA, cast=1); gloss(L, cm, cn, SEA)
    # head: wide fluffy dome, cast onto the neck
    head = Me(40, 50, 20, 17) | (Mr(21, 40, 59, 56) & Me(40, 48, 22, 20))
    hn = sn(40, 48, 21, 19)
    fld(L, head, hn, LLAMA, cast=3, spec=False, bands=HB)
    ao(L, head, neck | ears)
    # cheek fluff tufts (small tubes, lit top, dark underside)
    for y in (45, 51, 57):
        for sx in (1, -1):
            x = 40 + sx * 20
            tube(L, [(x - sx * 1.5, y, 1.4), (x + sx * 1.5, y + 1.5, .5)], LLAMA, spec=False)
    head |= K.solid(L) & Mr(17, 43, 63, 60) & ~braids & ~ears
    # muzzle: a raised pale dome that casts down onto the chin
    mz, mzn = sph(L, 40, 58, 10, 8, LLAMA_L, cast=1, spec=False, bands=HB)
    ao(L, mz, head)
    # nose: pink, wet, lit tip, underside row, nostrils
    snout_nose(L, 39.5, 55, 3.2, 2.2, EAR_IN, nostrils=((38, 56), (41, 56)), wet=True)
    L.px(39, 58, LLAMA_L[3]); L.px(40, 58, LLAMA_L[3])
    for x, y in [(35, 60), (36, 61), (37, 62), (38, 62), (39, 62), (40, 62), (41, 62), (42, 62), (43, 61), (44, 60)]:
        L.px(x, y, LLAMA_L[3])
    L.px(39, 63, LLAMA_L[0]); L.px(40, 63, LLAMA_L[0])                    # lit lower lip
    L.eye(31, 48, LLAMA[1]); L.eye(49, 48, LLAMA[1])
    for x in range(29, 34): L.px(x, 44, LLAMA[3])
    for x in range(47, 52): L.px(x, 44, LLAMA[3])
    L.px(29, 45, LLAMA[3]); L.px(51, 45, LLAMA[3])
    L.cheek = None
    for x in (25, 53): L.px(x, 52, PETAL[1]); L.px(x + 1, 52, PETAL[1])
    # hat: lit up-facing brim with a dark lip, cone crown, red band, crown top
    brim = Me(40, 37, 21, 5) | Me(40, 38, 21, 5)
    K.hat_brim(L, 40 + OX, 37, 21, 5, HAT)
    crown = Mr(28, 18, 52, 35) & ~Me(28, 18, 3, 3) & ~Me(52, 18, 3, 3)
    cone(L, crown, HAT, tilt=-.15, curve=.8, spec=False, cast=0, bands=CB)
    sph(L, 40, 19, 11, 2.6, HAT, flat=.4, lift=-.6, spec=False, rim=False)
    crown |= Me(40, 19, 11, 2.6)
    K.overlay(L, crown & Mr(0, 28, 79, 32), HAT, EMBER)
    K.darken(L, crown & Mr(0, 32, 79, 32))
    tone_dots(L, [(x, 30) for x in range(30, 52, 4)], EMBER, GOLD)
    ao(L, crown, brim)
    # pencil tucked in the band (thin lit tube, red eraser, graphite tip into the band)
    pm = tube(L, [(46.5, 29, 1.0), (52, 20, 1.0), (57.5, 11.5, 1.0)], GOLD, cast=1, spec=False)[0]
    sph(L, 58.3, 10, 1.5, 1.6, EMBER, cast=1)
    K.self_shadow(L, brim | crown, head | mz | ears, near=2, far=3, deep=1)   # hat shadow on the face
    # companion dog peeking from the corner
    db = sph(L, 69, 96, 9, 7, DOG, clip=Mr(0, 87, 79, 99), cast=0, spec=False)[0]
    for x0, x1 in ((59.5, 58), (66, 67.5)):
        tube(L, [(x0 + (1 if x0 < 62 else -1), 88, 1.4), (x1, 84.5, .5)], DOG, spec=False)
    dh, dn = sph(L, 62, 90.5, 4.5, 4, DOG, cast=2, spec=False)
    sph(L, 58.8, 92, 2.2, 1.6, LLAMA_L, cast=1, spec=False)
    L.px(57, 91, INK); L.px(57, 90, INK); L.px(56, 91, CREAM) if False else None
    L.px(61, 89, INK); L.px(61, 90, INK); L.px(60, 89, CREAM)
    L.px(58, 93, DOG[3]); L.px(59, 93, DOG[3])
    ao(L, dh, db)
    return render(L, DISC['abuela'])

# ================= BRACKEN SPURWING: beetle =================
def bracken():
    L = PL()
    for sx in (1, -1):
        x0 = 40 + sx * 12
        tube(L, [(x0, 34, 1.0), (x0 + sx * 2.5, 22, .9), (x0 + sx * 6, 13, .8)], BEETLE, spec=False)
        tm, tn = sph(L, x0 + sx * 7, 11, 2.6, 2.6, BEETLE, cast=1); gloss(L, tm, tn, BEETLE, .9)
    neck = cone(L, Mr(30, 64, 50, 84), BEETLE, spec=False)[0]
    sho = Mp((4, 100), (6, 90), (16, 82), (30, 76), (50, 76), (64, 82), (74, 90), (76, 100))
    cone(L, sho, EMBER, tilt=.05, folds=3, fold_amp=.42, curve=.8, spec=False, bands=dict(CB, hi=.72))
    vee = Mp((33, 76), (47, 76), (40, 92))
    pillow(L, vee, SHIRT, R=2, spec=False, rim=False)
    K.self_shadow(L, Mp((33, 76), (47, 76), (40, 80)) & ~vee | (sho & Mr(0, 76, 79, 77)), vee, near=1, far=2, deep=1)
    lap = Mp((32, 76), (35, 76), (40, 87), (39, 88))
    fld(L, lap, sn(30, 80, 12, 14), EMBER, cast=1, spec=False)
    for y in (90, 95):
        bm, bn = sph(L, 40.5, y + .5, 1.3, 1.3, GOLD, cast=1)
    K.self_shadow(L, vis(L, neck) & Mr(0, 0, 79, 76), sho | vee, near=2, far=3, deep=1)
    ao(L, neck, sho | vee)
    for x in (10, 70):
        am, an = sph(L, x, 94, 6, 5, BEETLE, cast=2); gloss(L, am, an, BEETLE, .93)
        ao(L, am, sho)
    # head: glossy carapace, cast onto the neck/collar
    head, hn = sph(L, 40, 48, 21, 21, BEETLE, cast=3, bands=dict(HB, base=-.14, shade=-.42))
    gloss(L, head, hn, BEETLE, .9)
    ao(L, head, neck | sho)
    # headband: sits proud of the shell (bigger sphere normals), 1px cast under it; knot + tails on the right
    band = Mr(19, 36, 61, 42) & head
    fld(L, band, sn(40, 48, 22.5, 22.5), DUSK, cast=1, spec=False)
    tube(L, [(61, 41, 1.6), (64, 46, 1.4), (66, 52, .6)], DUSK, cast=1, spec=False)
    tube(L, [(61, 39, 1.5), (64, 37, 1.3), (67, 36, .6)], DUSK, cast=1, spec=False)
    sph(L, 61.5, 40, 2.6, 2.6, DUSK, cast=1, spec=False)
    K.self_shadow(L, band, head & ~band, near=1, far=2, deep=1)
    # face
    L.eye(31, 49, BEETLE[1]); L.eye(49, 49, BEETLE[1])
    for x in (24, 54): L.px(x, 54, PETAL[1]); L.px(x + 1, 54, PETAL[1])
    for x in range(29, 34): L.px(x, 45, BEETLE[3])
    for x in range(47, 52): L.px(x, 45, BEETLE[3])
    snout_nose(L, 40, 54, 4.6, 3.6, BEETLE_L, cast=2, nostrils=((38, 56), (42, 56)), wet=True)
    for x, y in [(33, 60), (34, 61), (35, 62), (36, 62), (37, 62), (38, 62), (39, 62), (40, 62), (41, 62), (42, 62), (43, 62), (44, 62), (45, 61), (46, 60)]:
        L.px(x, y, INK)
    for x in range(36, 45): L.px(x, 61, EMBER[2])
    L.px(39, 63, BEETLE[0]); L.px(40, 63, BEETLE[0])
    for sx in (1, -1):
        tube(L, [(40 + sx * 14.5, 54, 1.1), (40 + sx * 13.5, 59, 1.0), (40 + sx * 11.5, 63, .5)], BEETLE_L, cast=1, spec=False)
    # fern frond: stem tube, paired leaflets (each casts on the one below), fiddlehead curl
    tube(L, [(66, 30, .8), (65, 64, .8), (65.5, 99, .9)], FERN, spec=False)
    for k, y in enumerate(range(34, 96, 4)):
        ln = max(4, 12 - abs(k - 4))
        tube(L, [(65.5, y, 1.1), (65.5 + ln * .55, y + ln * .2, 1.0), (65.5 + ln, y + ln * .38, .4)], FERN, cast=1, spec=False)
        l2 = max(2, ln - 5)
        tube(L, [(64.5, y + 1, 1.0), (64.5 - l2 * .6, y + 1 + l2 * .25, .8), (64.5 - l2, y + 1 + l2 * .45, .4)], FERN, cast=1, spec=False)
    fm, fn = sph(L, 66, 28, 3.2, 3.2, FERN, cast=1)
    L.px(66, 28, FERN[3]); L.px(67, 28, FERN[3]); L.px(67, 27, FERN[2])
    return render(L, DISC['bracken'])

# ================= AUNTIE MOSSBEAD: tortoise =================
def mossbead():
    L = PL()
    # shell dome behind the shoulders with a scute ring
    shell, shn = sph(L, 40, 100, 37, 22, SHELL, spec=False)
    ring = Me(40, 100, 27, 14); K.darken(L, ring & ~K.shift(ring, 1, 1) | ring & ~K.shift(ring, -1, -1))
    for x in (18, 62): K.darken(L, Ml((x, 82, x + (4 if x < 40 else -4), 99)) & shell & ~ring)
    # bushes (clumps of leafy balls), fruit (glossy), mushrooms (cap over a stem)
    for x, y in [(8, 83), (70, 82), (16, 78), (62, 78)]:
        for dx, dy, rr in ((-2, 1, 3.2), (2, 1, 3.2), (0, -1, 3.4)):
            sph(L, x + dx, y + dy, rr, rr * .9, GRASS, cast=1, spec=False)
    for x, y, rr in [(14, 83, BERRY), (25, 86, ORANGE), (56, 86, BERRY), (66, 83, ORANGE)]:
        m, n = sph(L, x, y, 2.2, 2.2, rr, cast=1); gloss(L, m, n, rr, .93)
    for x, y in [(8, 91), (71, 90)]:
        cone(L, Mr(x - 1, y, x + 1, y + 5), STEM, spec=False, cast=1)
        sph(L, x, y, 4.2, 3, SHROOM, clip=YY <= y + 1, cast=2)
        for qx in (-2, 1): L.px(x + qx, y - 1, CREAM)
    # body/neck cylinder with neck folds and a pale collar
    body = cone(L, Mr(24, 64, 56, 86), TORT, curve=.85, spec=False, bands=HB)[0]
    for y in (72, 76): K.darken(L, body & Mr(27, y, 53, y))
    K.overlay(L, body & Mr(26, 80, 54, 84), TORT, TORT_L)
    K.darken(L, body & Mr(26, 84, 54, 84))
    ao(L, body, shell)
    # plastron plates in front (pillowed)
    for x0 in (22, 34, 46):
        pm = pillow(L, Mr(x0, 88, x0 + 9, 99), SHELL_P, R=2.5, spec=False, cast=1)
    # head: big rounded dome, cast onto the neck
    head, hn = sph(L, 40, 52, 22, 17, TORT, cast=3, spec=False, bands=HB)
    ao(L, head, body)
    for x, y in [(26, 61), (54, 61), (35, 45), (45, 45), (27, 52), (56, 50), (31, 59)]:
        tone_dots(L, [(x, y)], TORT, (TORT[1], TORT[2], TORT[3]))
    L.eye(30, 51, TORT[1]); L.eye(50, 51, TORT[1])
    for x in range(28, 33): L.px(x, 47, TORT[3])
    for x in range(48, 53): L.px(x, 47, TORT[3])
    for x in (23, 55): L.px(x, 56, PETAL[1]); L.px(x + 1, 56, PETAL[1])
    # beak: hooked, pillowed with a wet lit tip, underside shadow
    beak = Mp((35, 54), (45, 54), (43, 62), (40, 64), (37, 62))
    pn, qn = K.pillow_n(beak, 3.), sn(40, 57, 7, 8)
    bn = tuple((pn[i] + qn[i]) for i in range(3)); l = np.sqrt(bn[0] ** 2 + bn[1] ** 2 + bn[2] ** 2); bn = tuple(c / l for c in bn)
    fld(L, beak, bn, BEAK, cast=2)
    gloss(L, beak, bn, BEAK, .93)
    K.darken(L, beak & ~K.shift(beak, 0, -1))
    L.px(38, 57, BEAK[3]); L.px(42, 57, BEAK[3])
    for x in range(36, 45): L.px(x, 65, TORT[3])
    L.px(35, 64, TORT[3]); L.px(45, 64, TORT[3])
    # turban: three wraps, each casting onto the one below, fold line, gold studs, orange trim
    wrap = Me(40, 38, 24, 8) & (YY <= 43)
    fld(L, wrap, sn(40, 40, 25, 10), DUSK, cast=2, spec=False)
    mid = Me(40, 28, 13, 9) & (YY <= 38)
    fld(L, mid, sn(40, 29, 14, 10), DUSK, cast=2, spec=False)
    bun, bunn = sph(L, 40, 21, 6, 4, DUSK, cast=1, spec=False)
    turb = wrap | mid | bun
    K.darken(L, Ml((31, 40, 52, 27)) & turb)
    K.lighten(L, Ml((31, 39, 51, 27)) & turb & ~Ml((31, 40, 52, 27)))
    tone_dots(L, [(21, 39), (27, 41), (33, 42), (40, 42), (47, 42), (53, 41), (59, 39), (29, 35), (36, 36), (44, 36), (51, 35),
                  (32, 29), (40, 30), (48, 29), (36, 24), (44, 24), (40, 20)], DUSK, GOLD)
    trim = Mr(16, 43, 64, 44) & Me(40, 44, 25, 6)
    fld(L, trim, sn(40, 46, 26, 12), ORANGE, cast=1, spec=False)
    K.self_shadow(L, turb | trim, head, near=2, far=3, deep=1)
    # berry sprig on the bun
    tube(L, [(36, 13, .4), (38.5, 15, 1.2), (40, 16, .8)], GRASS, cast=1, spec=False)
    tube(L, [(44.5, 13, .4), (41.5, 15, 1.2), (40, 16, .8)], GRASS, cast=1, spec=False)
    bm, bnn = sph(L, 40, 13.5, 2.2, 2.2, BERRY, cast=1); gloss(L, bm, bnn, BERRY, .93)
    # bowl of berries in her hands: glazed bowl, lit rim, berry pile (each casts on the next)
    hands = sph(L, 24, 94, 4, 3, TORT, cast=1, spec=False)[0]
    bowl, bwn = sph(L, 62, 92, 11, 8, BOWL, clip=YY >= 91, lift=.1, cast=2)
    gloss(L, bowl, bwn, BOWL, .9)
    tube(L, [(51.5, 91, 1.0), (72.5, 91, 1.0)], BOWL, spec=False)
    for x, y in [(55, 88), (59, 87), (63, 88), (67, 87), (70, 89), (57, 90), (65, 90), (61, 85)]:
        m, n = sph(L, x, y, 2, 2, BERRY, cast=1); gloss(L, m, n, BERRY, .95)
    hands |= sph(L, 52, 96, 3, 3, TORT, cast=1, spec=False)[0]
    return render(L, DISC['mossbead'])

NPCS = [('npc-abuela-quilla', abuela), ('npc-bracken-spurwing', bracken), ('npc-auntie-mossbead', mossbead)]

def compare(outdir, imgs):
    T = 4 * 80, 4 * 100; pad = 12
    sheet = Image.new('RGBA', (pad + 6 * (T[0] + pad), pad + 2 * (T[1] + pad)), (255, 255, 255, 255))
    grounds = [(112, 200, 96, 255), (34, 28, 44, 255)]
    for r, g in enumerate(grounds):
        for i, (name, new) in enumerate(imgs):
            old = Image.open(os.path.join(ORIG, name + '.png')).convert('RGBA')
            for j, im in enumerate((old, new)):
                bgi = Image.new('RGBA', T, g); bgi.alpha_composite(im.resize(T, Image.NEAREST))
                sheet.paste(bgi, (pad + (i * 2 + j) * (T[0] + pad), pad + r * (T[1] + pad)))
    sheet.save(os.path.join(outdir, 'portraits-compare.png'))

def main(outdir):
    os.makedirs(outdir, exist_ok=True); imgs = []
    for name, fn in NPCS:
        im = fn(); a = np.array(im); assert set(np.unique(a[..., 3])) <= {0, 255}
        short = name.replace('npc-', '')
        im.save(os.path.join(outdir, short + '.png'))
        im.resize((W * 4, H * 4), Image.NEAREST).save(os.path.join(outdir, short + '-x4.png'))
        imgs.append((name, im))
    compare(outdir, imgs)

if __name__ == '__main__':
    main(sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'art-creator-guide-v2/portraits/live'))
