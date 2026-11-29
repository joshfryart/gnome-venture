#!/usr/bin/env python3
"""NPC world-sprite mockups (stop-folk species), Hearth Pop v3 section 5.3, built on the creator-guide v2 kit.

Cell 64x80, 3/4 top-down, feet baseline y=70, figure ~48 px, head ~55%, 28x8 two-tone stone ground shadow.
Keys: idle 2 (1 px breathe), walk 4 (front foot drops 2 px, back foot lifts 2 px, body rises 1 px on the passing
frames, arms swing 2 px). The mockup GIFs add eased in-betweens: idle loop = 48 frames, walk loop = 2 cycles x 16
frames (the 4 keys + 3 eased in-betweens each). Strips / .aseprite hold only the 6 key frames.

Every part is drawn with the kit (tools/make_guide_mockups_v2.py, imported, not edited) on its 100x100 layer; the
64x80 cell is the window (18..81, 10..89), so the feet baseline y=70 is layer y=80.
Run: python3 tools/make_npc_sprite_mockups.py [outdir]   (default art-creator-guide-v2/sprites/npc)
"""
import math, os, sys, subprocess, shutil, tempfile
import numpy as np
from PIL import Image

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import make_guide_mockups_v2 as K
from make_guide_mockups_v2 import (Layer, S, INK, CREAM, hx, ramp, EMBER, GOLD, MOSS, SEA, DUSK, PETAL, WOOD, STONE,
                                   SKA, XX, YY, shaded_sphere, shaded_tube, shaded_cone, shade_field, cone_n, sphere_n,
                                   mask_ell, mask_poly, mask_lines, shift, darken, lighten, overlay, grain, lc, hsh,
                                   edge_dist, tone_idx, self_shadow, rim_light, dilate, hat_brim, keys, breath, lid,
                                   dart, h2, fr, sm, tri, wave, tones, pillow_n, round_ear, emarr, emput, TAU)

OX, OY, CW, CH = 18, 10, 64, 80          # cell window on the kit's 100x100 layer
FY = 80                                  # feet baseline (cell y=70)
CX = 50                                  # cell centre x
SKY = ramp('#e4f6ff', '#b9e2f5', '#8bc4ea', '#5f9ad0')
N_IDLE, N_WALK = 48, 32

# ---- species ramps (Hearth Pop recipe: hi warm, shade/deep toward violet) ----
SPINE = ramp('#a87c6a', '#6e4840', '#4a2e3a', '#2e1c30')       # hedgehog spines: cool dark brown
SPTIP = ramp('#fff4d6', '#ecd8bc', '#bfa596', '#7e6670')       # pale spine tips
FACEH = ramp('#fff0d0', '#ecd0a0', '#bd9a7c', '#6e5250')       # hedgehog face / belly: biscuit
FROG = ramp('#d4f08a', '#7cc35a', '#3f9150', '#24544a')        # = moss, brighter hi
BELLY = ramp('#fffbe0', '#f4e8a8', '#c9b880', '#7a6a58')       # frog belly
SAC = ramp('#fff4e8', '#ffd8cc', '#e0a4ae', '#94637e')         # throat sac
PAD = ramp('#9fe0b0', '#3fa878', '#2a7a62', '#1a4a4a')         # lily pad: teal green
MOUSE = ramp('#ffdcaa', '#eba868', '#bb6f47', '#6e3a34')       # field-mouse fawn
EARIN = ramp('#ffd0dc', '#f7a0b8', '#d06a90', '#7d2c5e')
BEE = ramp('#fff0a0', '#f8c630', '#da8a1e', '#8f4a1f')         # bumblebee fuzz
BLK = ramp('#7a6a8a', '#4a3e5c', '#332a44', '#211a2e')         # bee stripes (never pure black)
GLASS = ramp('#f4fcff', '#cdeefa', '#93c8e8', '#5f88c0')
SLUG = ramp('#f6e2f0', '#cfa8c8', '#9878a4', '#58466e')        # snail body: lilac
SHELL = ramp('#ffc88a', '#f08a4a', '#c0563a', '#6e2a34')       # snail shell: orange
HAT = ramp('#a8f0e0', '#3fb8b0', '#2a7f98', '#244a6e')         # snail's gnome hat: teal felt
OLIVE = ramp('#d2eedc', '#8cbfa8', '#548682', '#2e4a5e')       # tortoise skin
AMBER = ramp('#f5c878', '#c8873a', '#8f5228', '#55301f')       # tortoise shell
PLAST = ramp('#fff2c0', '#ecd28a', '#bf9a62', '#76583e')       # plastron
BEARD = K.BEARD
SHA, SHB = STONE[1], STONE[2]                                  # 28x8 two-tone stone ground shadow (sprite)

# ====================== shared rig ======================
def rig(t, mode):
    """the key poses, eased. s = +1 left foot forward (drops 2 px), -1 right foot forward; passing frames s=0."""
    if mode == 'idle':
        br = breath(fr(t * 2), 0, .3, .14, .34)
        return dict(s=0., bob=-br, br=br, fl=0., fr=0., al=0., ar=0., p=fr(t * 2))
    p = fr(t * 2)
    s = keys(p, [(0, 1), (.25, 0), (.5, -1), (.75, 0), (1, 1)])
    return dict(s=s, bob=-(1 - abs(s)), br=0., fl=2 * s, fr=-2 * s, al=-2 * s, ar=2 * s, p=p)

def pill_eye(L, x, y, skin, closed=0., look=(0, 0)):
    """sprite eye (64 px and below): 2x3 ink pill + 1 px cream glint upper-left. closed: 0 open, .4 heavy lid, .85 shut."""
    x, y = int(round(x)), int(round(y))
    if closed >= .85:
        L.line(x, y + 2, x + 1, y + 2, INK); return
    lx, ly = look
    L.emitting = True
    L.rect(x + lx, y + ly, x + 1 + lx, y + 2 + ly, INK); L.px(x + lx, y + ly, CREAM)
    L.emitting = False
    if closed >= .4: L.rect(x, y + ly, x + 1, y + ly, skin)

def nose_tip(L, x, y, w=2, h=1):
    """animal nose tip: ink with one cream glint (top-left)."""
    x, y = int(round(x)), int(round(y))
    L.emitting = True
    L.rect(x, y, x + w - 1, y + h - 1, INK); L.px(x, y, CREAM)
    L.emitting = False

def cheek(L, x, y, col=None):
    col = col or PETAL[1]; L.px(round(x), round(y), col); L.px(round(x) + 1, round(y), col)

def smile(L, x, y, w=2, col=INK):
    x, y = int(round(x)), int(round(y))
    L.px(x - w, y, col); L.line(x - w + 1, y + 1, x + w - 1, y + 1, col); L.px(x + w, y, col)

def feet(L, cx, r, rmp, rx=3.4, ry=2.0, sep=4.5, toes=0, lift=1.):
    """two feet. The lifted (back) one is drawn first; the dropped front foot last with a 1 px contact cast."""
    ms = []
    order = sorted(((-1, r['fl']), (1, r['fr'])), key=lambda q: q[1])
    for sgn, dy in order:
        y = FY - ry + dy * lift
        m, n = shaded_sphere(L, cx + sgn * sep, y, rx, ry, rmp, flat=.6, cast=1 if dy > .5 else 0)
        darken(L, m & ~shift(m, 0, -1) & (YY >= y + ry - .5))            # sole row
        for k in range(toes):
            L.px(round(cx + sgn * sep - rx + 1.5 + k * (2 * rx - 2) / max(toes - 1, 1)), round(y + ry), rmp[3])
        ms.append(m)
    return ms[0] | ms[1]

def limb(L, x0, y0, x1, y1, rmp, w0=1.6, w1=1.3, hand=1.8, hr=None, cast=1):
    m = shaded_tube(L, [(x0, y0, w0), (x1, y1, w1)], rmp, cast=cast, spec=False)[0]
    if hand: m |= shaded_sphere(L, x1, y1 + .5, hand, hand * .9, hr or rmp, cast=cast)[0]
    return m

def tip_overlay(L, m, s, r_from, r_to, at=.7):
    overlay(L, m & (s > at), r_from, r_to)

def fur_marks(L, m, rmp, ox, oy, seed, dens=.13):
    """fur / fuzz: 1-tone tick marks on the lit form, in object-local coords (they ride the part)."""
    U, V = lc(ox, oy)
    grain(L, m & (hsh(U, V, seed) < dens) & (edge_dist(m, 2) > 1), rmp, dark=(1, 2), light=(3, 4))

def fuzz_edge(L, m, ox, oy, seed, dens=.3):
    """stray fibres: 1 px outside the top / side silhouette of m, coloured like the pixel they grow from."""
    a = L.arr(); e = emarr(L); U, V = lc(ox, oy)
    for dx, dy in ((0, -1), (-1, 0), (1, 0)):
        grow = shift(m, dx, dy) & ~m & (a[..., 3] == 0) & (hsh(U, V, seed + dx * 7 + dy * 3) < dens)
        src = shift(grow, -dx, -dy)
        ys, xs = np.nonzero(src)
        for y, x in zip(ys, xs):
            a[y + dy, x + dx] = a[y, x]; e[y + dy, x + dx] = 0; L.N[y + dy, x + dx] = L.N[y, x]
    L.put(a); emput(L, e)

def light_rig(L, pairs, rim=SKY[1]):
    for occ, recv, kw in pairs: self_shadow(L, occ, recv, **kw)
    rim_light(L, rim, k=.42, k2=.18)

# ====================== 1. HEDGEHOG ======================
def hedgehog(t, mode):
    L = Layer(); r = rig(t, mode); rl2 = rig(t - .13, mode)
    b, bl = r['bob'], rl2['bob']
    cx = CX; hcy = 46 + b
    ft = feet(L, cx, r, SPINE, rx=3.3, ry=1.9, sep=4.6)
    # back spine fan: thick clumps radiating from behind head + back, tips lag the bob (they spring)
    back = np.zeros((S, S), bool); apple = None
    for i, a in enumerate(range(-40, 221, 20)):
        ar = math.radians(a); ln = 5.5 + 2.5 * hsh(i, 3, 5) + (1.5 if 50 < a < 130 else 0)
        bx_, by_ = cx + math.cos(ar) * 11.5, hcy + 5 - math.sin(ar) * 11
        lag = (bl - b) * 1.6 * max(0, math.sin(ar) + .3)
        tx_, ty_ = bx_ + math.cos(ar) * ln, by_ - math.sin(ar) * ln + lag
        m, n, s = shaded_tube(L, [(bx_, by_, 3.4), ((bx_ + tx_) / 2, (by_ + ty_) / 2, 2.0), (tx_, ty_, .45)], SPINE, cast=1)
        tip_overlay(L, m, s, SPINE, SPTIP, .86); back |= m
        if a == 40: apple = (tx_ - 1, ty_ + 1.5)
    body, _ = shaded_sphere(L, cx, 68 + b, 9, 7.5, FACEH, cast=1)
    fur_marks(L, body, FACEH, cx, 68 + b, 3)
    arms = np.zeros((S, S), bool)
    for sgn, sw in ((-1, r['al']), (1, r['ar'])):
        arms |= limb(L, cx + sgn * 7, 64 + b, cx + sgn * 10, 69 + b + sw, SPINE, 1.5, 1.2, 1.7)
    # head: biscuit face, sphere tilted up (3/4 top-down: we see the crown)
    head, hn = shaded_sphere(L, cx - .5, hcy, 12.5, 10.5, FACEH, cast=2, lift=-.2)
    fur_marks(L, head & (YY > hcy + 3), FACEH, cx, hcy, 9, .08)
    # spine cap over the crown: 3 rows of clumps lying back along the head, back rows first; widow's peak in front
    cap = np.zeros((S, S), bool)
    for row in (2, 1, 0):
        yb = hcy - 4 - row * 2.6; w = 9.5 - row * 1.5; nn = 6 - (row > 1)
        for j in range(nn):
            u = (j - (nn - 1) / 2) / ((nn - 1) / 2)
            x0 = cx - .5 + u * w + (row % 2) * 1.2
            lag = (bl - b) * (1 + row * .5)
            x1, y1 = x0 + u * 3.6, yb - 6 - (1 - abs(u)) * 1.5 + lag
            y0 = yb + (1 - abs(u)) * 1.5 + (1.5 if row == 0 and abs(u) < .25 else 0) - abs(u) * 2.6
            m, n, s = shaded_tube(L, [(x0, y0, 2.7), ((x0 + x1) / 2, (y0 + y1) / 2, 1.8), (x1, y1, .45)], SPINE, cast=1)
            tip_overlay(L, m, s, SPINE, SPTIP, .86); cap |= m
    # face: eyes, long biscuit muzzle with ink nose tip, cheeks
    el = lid(t, [(.3, .03, .03, .06), (.81, .03, .02, .05)])
    look = dart(t, [(0, 0, 0), (.42, -1, 0), (.62, 0, 0), (.9, 1, 0)]) if mode == 'idle' else (0, 0)
    sniff = 1 if (mode == 'idle' and .5 < fr(t) < .68 and int(t * N_IDLE) % 2) else 0
    ey = hcy + 1
    pill_eye(L, cx - 7, ey, FACEH[1], el, look); pill_eye(L, cx + 2, ey, FACEH[1], el, look)
    cheek(L, cx - 10, ey + 4); cheek(L, cx + 5, ey + 4)
    mz = shaded_tube(L, [(cx - 2, hcy + 4.5, 3.4), (cx - 3.2, hcy + 7.5 - sniff, 2.2)], FACEH, cast=1)[0]
    darken(L, mz & ~shift(mz, 0, -1) & (YY > hcy + 6))
    nose_tip(L, cx - 4.5, hcy + 8 - sniff, 3, 2)
    L.px(cx - 3, hcy + 11 - sniff // 1, INK); L.px(cx - 4, hcy + 11, FACEH[3]); L.px(cx - 2, hcy + 11, FACEH[3])
    # tiny ember scarf: a short roll at the neck + one tail that flutters behind the bob (lag)
    sc = shaded_cylinder_h(L, cx - 8, cx + 8, 59.5 + b, 1.6, EMBER)
    U, V = lc(cx, 59 + b); grain(L, sc & ((U + V) % 3 == 0), EMBER, dark=(1,), light=(3,))
    fl = (rl2['bob'] - b) * 1.5 + .8 * h2(t, 2 if mode == 'walk' else 1, .2)
    tail = shaded_tube(L, [(cx + 5, 60 + b, 1.6), (cx + 7 + fl * .4, 64 + b, 1.4), (cx + 8 + fl, 67.5 + b + fl * .3, 1.2)], EMBER, cast=1)[0]
    L.px(round(cx + 8 + fl), round(68.5 + b + fl * .3), EMBER[2]); L.px(round(cx + 7 + fl), round(68.5 + b + fl * .3), EMBER[1])
    # quirk: a crab-apple stuck on one spine, riding that spine's spring
    ax, ay = apple
    shaded_sphere(L, ax, ay, 2.4, 2.2, EMBER, cast=1)
    L.px(round(ax), round(ay - 3), WOOD[3]); L.px(round(ax) + 1, round(ay - 3), MOSS[1]); L.px(round(ax) + 2, round(ay - 4), MOSS[0])
    light_rig(L, [(head | sc, body | arms, dict(near=2, far=3, deep=1))])
    return L

def shaded_cylinder_h(L, x0, x1, y, h, rmp, cast=1):
    """horizontal roll (scarf, belt, ring): lit across its round section."""
    m = mask_poly([(x0, y - h), (x1, y - h), (x1, y + h), (x0, y + h)]) | mask_ell(x0, y, 1.2, h) | mask_ell(x1, y, 1.2, h)
    shade_field(L, m, *cone_n(m, 0, axis='h'), rmp, cast=cast)
    return m

def pad_disc(L, cx, cy, rx, ry, rmp, notch=None, cast=1):
    """flat disc seen from above (lily pad / brim) with an optional wedge notch: dark lip under, lit top."""
    wedge = mask_poly(notch) if notch else np.zeros((S, S), bool)
    under = mask_ell(cx, cy + 1, rx, ry) & ~shift(wedge, 0, 1)
    shade_field(L, under, *sphere_n(cx, cy + 1, rx, ry, 1., False, .9), rmp, spec=False, rim=False, cast=cast)
    top = mask_ell(cx, cy, rx - .5, ry - .5) & ~wedge
    shade_field(L, top, *sphere_n(cx, cy, rx, ry, .4, False, -.55), rmp, spec=False, rim=False)
    return under | top, top

def post(L, x, y, c):
    """pixels drawn after the outline pass (whiskers, the fly): thin marks that must stay 1 px."""
    if not hasattr(L, 'post'): L.post = []
    L.post.append((int(round(x)), int(round(y)), c))

# ====================== 2. FROG ======================
def frog(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .08, mode); rl2 = rig(t - .16, mode)
    b, bl = r['bob'], rl2['bob']
    cx = CX; hcy = 53 + b
    feet(L, cx, r, FROG, rx=4.2, ry=2.0, sep=5.6, toes=3)
    body, _ = shaded_sphere(L, cx, 68 + b, 10.5, 8, FROG, cast=1)
    bel = body & mask_ell(cx - 1, 70.5 + b, 6.5, 5.5)
    overlay(L, bel, FROG, BELLY)
    U, V = lc(cx, 68 + b)                                                         # skin: a few darker warts on the back/flanks
    grain(L, body & ~bel & (hsh(U // 2, V // 2, 21) < .16) & ((U + V) % 2 == 0) & (edge_dist(body, 2) > 1), FROG, dark=(1, 2), light=(3, 4))
    arms = np.zeros((S, S), bool)
    for sgn, sw in ((-1, r['al']), (1, r['ar'])):
        arms |= limb(L, cx + sgn * 8, 63 + b, cx + sgn * 11.5, 69 + b + sw, FROG, 1.4, 1.1, 1.8)
        for k in (-1, 0, 1): L.px(round(cx + sgn * 11.5 + k * 1.2), round(71 + b + sw), FROG[2])    # three finger pads
    head, _ = shaded_sphere(L, cx - .5, hcy, 14, 8.5, FROG, cast=2, lift=-.2)
    U, V = lc(cx, hcy)
    grain(L, head & (hsh(U // 2, V // 2, 22) < .12) & ((U + V) % 2 == 0) & (YY < hcy) & (edge_dist(head, 2) > 2), FROG)
    # eye bumps on the crown (3/4: whole face turned 1 px toward the light)
    bumps = np.zeros((S, S), bool); eyes = []
    for sgn in (-1, 1):
        ex = cx - 1 + sgn * 7.5
        m, _ = shaded_sphere(L, ex, hcy - 7, 4.6, 4.2, FROG, cast=1); bumps |= m
        eyes.append(ex)
    # throat sac: inflates in held pulses while idling, a small puff on each step
    if mode == 'idle': v = breath(fr(t * 3), 0, .22, .18, .3)
    else: v = .35 * (1 - abs(r['s']))
    sac, _ = shaded_sphere(L, cx - 1.5, hcy + 7 + 1.2 * v, 3.5 + 3 * v, 2.2 + 2.2 * v, SAC, cast=1)
    # the fly (quirk): orbits the head; he tracks it, and once per idle loop flicks his tongue at it and misses
    a = TAU * ((t - .75) * (1 if mode == 'idle' else 2)) + .35
    fx, fy = cx + 1 + 17 * math.cos(a), 43 + 8 * math.sin(a) + 1.5 * math.sin(3 * a)
    flick = mode == 'idle' and .70 < fr(t) < .80
    el = lid(t, [(.24, .03, .03, .06), (.83, .025, .06, .06)])
    look = (1 if fx > cx + 4 else (-1 if fx < cx - 4 else 0), 0)
    for ex in eyes: pill_eye(L, ex - 1, hcy - 8, FROG[1], el, look)
    # snout: nostril pair with lit tip between the bumps, wide mouth with lifted corners, lit lower lip
    nose_tip(L, cx - 4, hcy - 1, 1, 1); nose_tip(L, cx + 1, hcy - 1, 1, 1)
    L.px(cx - 2, hcy - 2, FROG[0]); L.px(cx - 1, hcy - 2, FROG[0])
    my = hcy + 3
    for x in range(cx - 10, cx + 9):
        L.px(x, my - (1 if abs(x - (cx - 1)) >= 8 else 0), INK)
    L.line(cx - 6, my + 1, cx + 4, my + 1, FROG[0])
    cheek(L, cx - 12, my - 2); cheek(L, cx + 9, my - 2)
    if flick:
        k = tri((fr(t) - .70) / .10)                                              # out and back
        tx0, ty0 = cx + 6, my
        tx1, ty1 = tx0 + (fx - 2 - tx0) * k, ty0 + (fy + 1 - ty0) * k
        sol = L.arr()[..., 3] > 0                                                  # only where it leaves the face
        for q in np.linspace(0, 1, 24):
            qx, qy = int(round(tx0 + (tx1 - tx0) * q)), int(round(ty0 + (ty1 - ty0) * q))
            if not sol[qy, qx] or q == 0: post(L, qx, qy, PETAL[1])
        post(L, tx1, ty1, PETAL[0]); post(L, tx1 + 1, ty1, PETAL[2]); post(L, tx1, ty1 + 1, PETAL[2])
    # lily-pad hat: notched pad, veins, a pink water-lily; lags the head bob (it is only resting there)
    py = hcy - 12.5 + (rl['bob'] - b) * 1.4
    padm, top = pad_disc(L, cx + .5, py, 8.5, 2.8, PAD, notch=[(cx + 1, py), (cx + 6, py + 4), (cx + 2.5, py + 4)])
    darken(L, mask_lines([(cx + .5, py, cx - 6, py - 1), (cx + .5, py, cx - 2, py - 3), (cx + .5, py, cx + 5, py - 2)]) & top)
    shaded_sphere(L, cx - 3, py - 1.6, 2.6, 2, PETAL, cast=1)
    L.px(cx - 4, py - 3.5, PETAL[0]); L.px(cx - 2, py - 3.5, PETAL[1]); L.px(cx - 3, py - 2, GOLD[0]); L.px(cx - 2, py - 1, GOLD[1])
    # the fly (drawn last, outside the outline: 1 px body, flickering wings)
    if not (math.sin(a) < -.15 and L.arr()[int(round(fy)), int(round(fx)), 3] > 0):    # hidden while it passes behind him
        post(L, fx, fy, INK); w = int(t * 48) % 2
        post(L, fx - 1, fy - 1 + w, SKY[0]); post(L, fx + 1, fy - 1 + w, SKY[0])
    light_rig(L, [(head | sac, body | arms, dict(near=2, far=3, deep=1)), (padm, head | bumps, dict(near=1, far=2, deep=1))])
    return L

# ====================== 3. FIELD MOUSE ======================
MUZ = ramp('#fffaf0', '#f6e6cc', '#d2b0a0', '#8a6466')
def mouse(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .07, mode); rl2 = rig(t - .15, mode)
    b, bl = r['bob'], rl2['bob']
    cx = CX; hcy = 47 + b
    # tail first (behind): a pink tube that sweeps out and curls; each point lags more toward the tip
    pts = []
    for i in range(12):
        s = i / 11
        ang = -.3 + 3.6 * s ** 1.3
        rad = 9 * (1 - .55 * s)
        sway = 1.6 * h2(t - s * .35, 1 if mode == 'idle' else 2, .1) * s + (rig(t - s * .2, mode)['bob'] - b) * 2 * s
        pts.append((cx + 8 + 5 * s + rad * math.sin(ang) * .9 + sway, 70 + b - 9 * s - rad * (1 - math.cos(ang)) * .55, 1.3 - .7 * s))
    tail, tn, ts = shaded_tube(L, pts, EARIN, cast=1)
    grain(L, tail & ((np.floor(ts * 28) % 3) == 0), EARIN, dark=(1, 2), light=(3, 4))          # tail rings
    bx_, by_ = pts[8][0], pts[8][1]                                              # quirk: a blue ribbon bow on the tail
    bow = shaded_sphere(L, bx_ - 1.8, by_, 1.8, 1.4, SEA, cast=1)[0] | shaded_sphere(L, bx_ + 1.8, by_, 1.8, 1.4, SEA, cast=1)[0]
    L.px(round(bx_), round(by_), SEA[2]); L.px(round(bx_) - 1, round(by_) + 2, SEA[1]); L.px(round(bx_) + 1, round(by_) + 2, SEA[2])
    feet(L, cx, r, EARIN, rx=3.4, ry=1.8, sep=4.4)
    body, _ = shaded_sphere(L, cx, 67 + b, 8.5, 8, MOUSE, cast=1)
    fur_marks(L, body, MOUSE, cx, 67 + b, 31, .07)
    # apron: petal cotton panel over the belly, twill ticks, one gold stitch on the hem (the one stitch)
    apron = [(cx - 5.5, 61 + b), (cx + 4.5, 61 + b), (cx + 7, 74 + b), (cx - 8, 74 + b)]
    am, _ = shaded_cone(L, apron, PETAL, tilt=.2, folds=2, fold_amp=.35, cast=1)
    U, V = lc(cx, 61 + b)
    grain(L, am & K.p_weave(U, V) & (edge_dist(am, 2) > 1), PETAL, dark=(2,), light=(3,))
    overlay(L, am & (YY == round(72 + b)) & (U % 3 < 2) & (edge_dist(am, 2) > 1), PETAL, GOLD)
    pk = mask_poly([(cx - 3, 66 + b), (cx + 1, 66 + b), (cx + 1, 69 + b), (cx - 3, 69 + b)]) & am   # pocket
    darken(L, pk & ~shift(pk, 0, 1)); darken(L, pk & ~shift(pk, 0, -1) | (pk & ~shift(pk, -1, 0)))
    arms = np.zeros((S, S), bool)
    for sgn, sw in ((-1, r['al']), (1, r['ar'])):
        arms |= limb(L, cx + sgn * 6.5, 63 + b, cx + sgn * 9.5, 68 + b + sw, MOUSE, 1.4, 1.1, 1.5, hr=EARIN)
    # big round ears: lag the head, the left one flicks twice in the idle
    ears = np.zeros((S, S), bool)
    tw = mode == 'idle' and (.56 < fr(t) < .6 or .64 < fr(t) < .68)
    for sgn in (-1, 1):
        ex = cx - 1 + sgn * 10 + (sgn if (tw and sgn < 0) else 0)
        ey = hcy - 9 + (rl['bob'] - b) * 1.5 - (1 if (tw and sgn < 0) else 0)
        m, _ = shaded_sphere(L, ex, ey, 6.2, 6, MOUSE, cast=1); ears |= m
        im, _ = shaded_sphere(L, ex - sgn * .6 + .3, ey + .8, 3.8, 3.8, EARIN, concave=True, spec=False, rim=False)
        darken(L, im & ~shift(im, 0, 1) & (YY < ey))
    head, _ = shaded_sphere(L, cx - .5, hcy, 11, 9.5, MOUSE, cast=2, lift=-.2)
    fur_marks(L, head & (YY < hcy - 3), MOUSE, cx, hcy, 32, .05)
    darken(L, mask_lines([(cx - 1, hcy - 9, cx - 1, hcy - 6)]) & head)   # crown stripe of fur
    el = lid(t, [(.18, .03, .03, .06), (.7, .03, .02, .05), (.77, .03, .02, .05)])
    look = dart(t, [(0, 0, 0), (.3, -1, 0), (.5, 1, 0), (.86, 0, 0)]) if mode == 'idle' else (0, 0)
    pill_eye(L, cx - 7, hcy, MOUSE[1], el, look); pill_eye(L, cx + 2, hcy, MOUSE[1], el, look)
    cheek(L, cx - 10, hcy + 4); cheek(L, cx + 5, hcy + 4)
    tw2 = 1 if (mode == 'idle' and int(t * N_IDLE) % 6 == 0) else 0             # nose twitch
    mz = shaded_tube(L, [(cx - 2, hcy + 3.5, 3.2), (cx - 2.8, hcy + 5.5, 2.4)], MUZ, cast=1)[0]
    nose_tip(L, cx - 4, hcy + 6 - tw2, 2, 2)
    L.px(cx - 4, hcy + 9, INK); L.px(cx - 3, hcy + 9, MUZ[3]); L.px(cx - 2, hcy + 9, INK)
    for sgn in (-1, 1):                                                           # whiskers (1 px, after the outline)
        x0 = cx - 3 + sgn * 5
        for k, dy in enumerate((-.5, 1)):
            for q in range(3): post(L, x0 + sgn * (q + 1), hcy + 6 + dy + q * dy * .5, MOUSE[3])
    light_rig(L, [(head, body | arms | am, dict(near=2, far=3, deep=1))])
    return L

# ====================== 4. BUMBLEBEE ======================
def bee(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .06, mode); rl2 = rig(t - .14, mode)
    b, bl = r['bob'], rl2['bob']
    cx = CX; hcy = 46 + b
    nf = N_IDLE if mode == 'idle' else N_WALK
    buzz = int(round(t * nf)) % 2
    wm = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        f = .55 + .45 * buzz
        wm |= K.wing(L, cx + sgn * 5, 57 + b, sgn, -.95 - .2 * buzz, 15, 5.5, GLASS, f, veins=False)
    feet(L, cx, r, BLK, rx=3, ry=1.8, sep=4.2)
    body, bn = shaded_sphere(L, cx, 66 + b, 10, 9.5, BEE, cast=1)
    u, v = (XX - cx) / 10, (YY - (66 + b)) / 9.5
    vv = v + .3 * u * u
    stripe = body & (((vv > -.18) & (vv < .2)) | ((vv > .55) & (vv < .85)))
    overlay(L, stripe, BEE, BLK)
    fur_marks(L, body, BEE, cx, 66 + b, 41, .16); fur_marks(L, body, BLK, cx, 66 + b, 42, .16)
    fuzz_edge(L, body, cx, 66 + b, 43, .35)
    # stinger-staff in the right hand: wood shaft, gold binding, a pale polished stinger on top; sways with the arm
    sw = r['ar']; sx = cx + 12.5
    staff, _, ss = shaded_tube(L, [(sx + .5 + sw * .3, 49 + b + sw * .5, 1.0), (sx, 79 + sw * .2, 1.0)], WOOD, cast=1)
    grain(L, staff & ((np.floor(ss * 30) % 5) == 0), WOOD, dark=(1, 2), light=(3, 4))
    sk = shaded_cone(L, [(sx - 1.6 + sw * .3, 50 + b + sw * .5), (sx + 2.4 + sw * .3, 50 + b + sw * .5), (sx + .6 + sw * .3, 41.5 + b + sw * .5)], STONE, cast=1)[0]
    shaded_cylinder_h(L, sx - 1.2 + sw * .3, sx + 2 + sw * .3, 51.5 + b + sw * .5, .9, GOLD)
    arms = np.zeros((S, S), bool)
    arms |= limb(L, cx - 7, 62 + b, cx - 10.5, 67 + b + r['al'], BLK, 1.4, 1.1, 1.6)
    arms |= limb(L, cx + 7, 62 + b, sx + .2 + sw * .3, 63 + b + sw * .4, BLK, 1.4, 1.1, 1.7)
    # head: gold fuzzy face under a dark fuzzy hood (the crown of the head we see from above)
    head, hn = shaded_sphere(L, cx - .5, hcy, 11, 9.5, BEE, cast=2, lift=-.2)
    hood = head & ((YY - hcy) / 9.5 + .35 * ((XX - cx) / 11) ** 2 < -.28)
    overlay(L, hood, BEE, BLK)
    fur_marks(L, head, BLK, cx, hcy, 44, .18); fur_marks(L, head & ~hood, BEE, cx, hcy, 45, .1)
    # antennae: lag the head; the right one is bent and flops (quirk)
    ant = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        lg = (rl2['bob'] - b) * 1.8 + .7 * h2(t - .1, 2, .3 * sgn)
        x0, y0 = cx - .5 + sgn * 4, hcy - 8
        if sgn < 0: p = [(x0, y0, .8), (x0 - 2, y0 - 5 + lg * .5, .7), (x0 - 4, y0 - 9 + lg, .6)]; tip = p[-1]
        else: p = [(x0, y0, .8), (x0 + 2, y0 - 5 + lg * .4, .7), (x0 + 4.5, y0 - 6 + lg * .8, .6), (x0 + 6.5, y0 - 3.5 + lg, .6)]; tip = p[-1]
        ant |= shaded_tube(L, p, BLK, cast=1)[0]
        ant |= shaded_sphere(L, tip[0], tip[1], 1.6, 1.5, BLK, cast=1)[0]
    el = lid(t, [(.36, .03, .03, .06), (.9, .03, .03, .05)])
    look = dart(t, [(0, 0, 0), (.2, 1, 0), (.55, -1, 0), (.75, 0, 0)]) if mode == 'idle' else (0, 0)
    pill_eye(L, cx - 7, hcy, BEE[1], el, look); pill_eye(L, cx + 2, hcy, BEE[1], el, look)
    cheek(L, cx - 10, hcy + 4, EMBER[0]); cheek(L, cx + 5, hcy + 4, EMBER[0])
    nm, _ = shaded_sphere(L, cx - 3, hcy + 4.5, 1.8, 1.5, BLK, cast=1)      # button nose with glint
    L.px(cx - 4, hcy + 4, CREAM)
    ms = 'o' if (mode == 'idle' and .6 < fr(t) < .7) else 'smile'
    if ms == 'o': L.rect(cx - 4, hcy + 7, cx - 3, hcy + 8, INK)
    else: smile(L, cx - 3, hcy + 7, 2)
    light_rig(L, [(head, body | arms, dict(near=2, far=3, deep=1)), (sk | staff, body, dict(near=1, far=2, deep=1))])
    return L

# ====================== 5. SNAIL ======================
def snail(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .08, mode); rl2 = rig(t - .18, mode)
    b, bl = r['bob'], rl2['bob']
    lean = 1.4 * h2(t, 1, .1) if mode == 'idle' else .8 * r['s']               # slow lean
    cx = CX - 3; hcy = 50 + b
    # shell (behind, to the right): sphere + spiral groove in shell-polar coords, growth lines, lags the body
    scx, scy = cx + 10, 61 + (rl2['bob']) * .8
    sh, sn = shaded_sphere(L, scx, scy, 11.5, 11, SHELL, cast=1, lift=-.1)
    dx, dy = XX - (scx + 1.5), YY - (scy + .5); rr = np.hypot(dx, dy); th = np.arctan2(dy, dx)
    q = rr / 3.3 - th / TAU
    groove = sh & (np.abs(q - np.round(q)) < .14) & (rr > 1)
    darken(L, groove, 2); lighten(L, sh & shift(groove, -1, -1) & ~groove & (rr > 2))
    grain(L, sh & ~groove & ((np.floor(th * 9) % 3) == 0) & (hsh(np.floor(rr), 0, 51) < .5) & (edge_dist(sh, 2) > 1), SHELL, dark=(1,), light=(3,))
    # quirk: a tiny pink toadstool growing on the shell
    mx, my = scx + 3, scy - 11
    shaded_tube(L, [(mx, my + 2.5, .9), (mx, my - .5, .8)], MUZ, cast=1)
    cm, _ = shaded_sphere(L, mx, my - 1, 2.8, 1.8, PETAL, cast=1, clip=YY <= my - .5)
    L.px(round(mx) - 1, round(my) - 2, CREAM)
    # foot: wide slug foot with a muscular ripple travelling back in the walk
    fm, _ = shaded_sphere(L, cx + 2, 76.5, 14 + .8 * r['s'], 3.6, SLUG, flat=.5, cast=1)
    if mode == 'walk':
        darken(L, fm & (((XX + np.floor(r['p'] * 12)) % 6) < 2) & (YY > 76))
    lighten(L, fm & ~shift(fm, 0, 1) & (YY < 75))
    # body column rising out of the foot, leaning; head on top
    col, _, _ = shaded_tube(L, [(cx + 1, 74, 6), (cx + lean * .5, 66 + b, 5.5), (cx + lean, 58 + b, 6)], SLUG, cast=1)
    U, V = lc(cx, 60 + b)
    grain(L, col & (hsh(U, V, 52) < .1) & (edge_dist(col, 2) > 1), SLUG)
    hx_ = cx - .5 + lean
    head, _ = shaded_sphere(L, hx_, hcy, 10.5, 9, SLUG, cast=2, lift=-.1)
    # gnome hat (teal felt): brim + cone whose tip drags behind the lean and flops
    hb = hcy - 4.5
    drag = (rl2['bob'] - b) * 1.5; tsw = -1.6 * (lean - 1.4 * h2(t - .15, 1, .1) if mode == 'idle' else lean - .8 * rig(t - .15, mode)['s'])
    tipx, tipy = hx_ + 7 + tsw, hb - 17 + drag
    hpts = [(hx_ - 9, hb), (hx_ + 9, hb), (hx_ + 5 + tsw * .3, hb - 9 + drag * .4), (tipx, tipy), (hx_ - 3 + tsw * .2, hb - 10 + drag * .3)]
    hm, _ = shaded_cone(L, hpts, HAT, tilt=-.15, cast=1)
    U, V = lc(hx_, hb)
    grain(L, hm & (hsh(U, V, 53) < .1) & ((U + V) % 2 == 0) & (edge_dist(hm, 2) > 1), HAT)
    K.fuzz(L, hpts, [(1, .4), (2, .5), (3, .5), (4, .4)], hm)
    darken(L, mask_lines([(hx_ - 2, hb - 6, hx_ + 4 + tsw * .3, hb - 7)]) & hm)   # crumple fold
    bm, _ = pad_disc(L, hx_, hb, 11, 2.4, HAT); hm |= bm
    darken(L, mask_ell(hx_ + 1, hb + 3, 10, 1.4) & head)                           # brim shadow on the brow
    # eye stalks: out from under the brim, they wave on lagged curves; eyes on the tips
    stalks = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        w_ = 1.2 * h2(t - .1 - .05 * sgn, 1 if mode == 'idle' else 2, .25 * sgn) + (rl['bob'] - b)
        x0, y0 = hx_ + sgn * 5 - 1, hb + 2
        x1, y1 = x0 + sgn * 5.5 + w_ * .6, y0 - 9 + w_ * .4
        stalks |= shaded_tube(L, [(x0, y0, 1.4), ((x0 + x1) / 2 + sgn * 1.5, (y0 + y1) / 2, 1.1), (x1, y1, 1.0)], SLUG, cast=1)[0]
        stalks |= shaded_sphere(L, x1, y1 - .5, 2.6, 2.6, SLUG, cast=1)[0]
        el = lid(t - .04 * (sgn > 0), [(.32, .05, .05, .1), (.88, .04, .03, .08)])
        pill_eye(L, x1 - 1, y1 - 1.5, SLUG[1], el)
    # face: soft rounded snout bump with a lit tip + tiny ink nostril, smile, cheeks
    sm_, _ = shaded_sphere(L, hx_ - 2, hcy + 3, 3.5, 2.6, SLUG, cast=1)
    nose_tip(L, hx_ - 3.5, hcy + 3, 2, 1)
    smile(L, hx_ - 2, hcy + 6.5, 2)
    cheek(L, hx_ - 8, hcy + 3); cheek(L, hx_ + 3, hcy + 3)
    light_rig(L, [(hm, head, dict(near=1, far=2, deep=1)), (head, col, dict(near=2, far=3, deep=1)), (col | head, sh, dict(near=2, far=3, deep=1))])
    return L

# ====================== 6. TORTOISE ELDER ======================
def tortoise(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .1, mode); rl2 = rig(t - .2, mode)
    b, bl = r['bob'], rl2['bob']
    cx = CX
    nod = (keys(t, [(0, 0), (.1, 0), (.2, 1), (.34, 1), (.46, 0), (1, 0)]) if mode == 'idle' else 0)
    # cane (left hand): crook top, taps once in the idle; walks with the left arm
    tap = keys(t, [(0, 0), (.58, 0), (.62, -1.5), (.66, 0), (1, 0)]) if mode == 'idle' else 0
    cs = r['al'] * .6
    ctx, cty = cx - 15, FY - .5 + tap + min(0, cs)
    hx0, hy0 = cx - 13.5 + cs * .3, 61 + b + cs * .4
    cane, _, cs_ = shaded_tube(L, [(ctx, cty, 1.0), (hx0, hy0, 1.0), (hx0 + .2, hy0 - 4, 1.0), (hx0 + 2, hy0 - 6, 1.0), (hx0 + 4, hy0 - 5, .9), (hx0 + 4.5, hy0 - 3, .8)], WOOD, cast=1)
    grain(L, cane & ((np.floor(cs_ * 34) % 6) == 0), WOOD, dark=(1, 2), light=(3, 4))
    # shell (behind): dome, scute seams in normal space (they curve over the form), marginal rim, moss on top
    scx, scy = cx + 3, 59 + (b + rl['bob']) / 2
    sh, (nx, ny, nz) = shaded_sphere(L, scx, scy, 15, 13, AMBER, cast=1, lift=-.25)
    qx, qy = nx * 2.1 + .5, ny * 2.3
    row = np.floor(qy); qx2 = qx + .5 * (row % 2)
    seam = sh & ((np.abs(qx2 - np.round(qx2)) < .09) | (np.abs(qy - np.round(qy)) < .07))
    darken(L, seam, 1); lighten(L, sh & ~seam & shift(seam, 1, 1) & ~shift(seam, 0, 0))
    grain(L, sh & ~seam & (hsh(np.floor(qx2 * 4), np.floor(qy * 4), 61) < .3) & (((XX + YY) % 3) == 0), AMBER, dark=(1,), light=(3, 4))
    rim = sh & (YY > scy + 8.5) & ~(mask_ell(scx, scy - 1, 14, 9.5))
    darken(L, rim & ((XX % 4) == 0)); darken(L, rim & ~shift(rim, 0, -1))
    U, V = lc(scx, scy)
    moss = sh & (ny < -.5) & ((hsh(U // 3, V // 2, 62) < .5) | (ny < -.78))
    overlay(L, moss, AMBER, MOSS)
    grain(L, moss & (hsh(U, V, 63) < .25), MOSS, dark=(1, 2), light=(3, 4))
    fuzz_edge(L, moss & ~shift(moss, 0, 1) | (moss & ~shift(moss, 0, -1)), scx, scy, 64, .45)
    # quirk: a tiny forget-me-not growing out of the moss, nodding behind the walk
    fl = (rl2['bob'] - b) * 1.5 + .8 * h2(t - .2, 1 if mode == 'idle' else 2)
    fx, fy = scx + 5, scy - 11.5
    shaded_tube(L, [(fx, fy, .6), (fx + fl * .4, fy - 3, .6), (fx + fl, fy - 5, .6)], MOSS, cast=0, spec=False)
    fxx, fyy = round(fx + fl), round(fy - 6)
    for dx_, dy_ in ((-1, 0), (1, 0), (0, -1), (0, 1)): L.px(fxx + dx_, fyy + dy_, SEA[1] if dx_ + dy_ < 0 else SEA[2])
    L.px(fxx, fyy, GOLD[0])
    feet(L, cx, r, OLIVE, rx=4, ry=2.2, sep=6, toes=0)
    for sgn, dy in ((-1, r['fl']), (1, r['fr'])):
        for k in (-1, 1): L.px(round(cx + sgn * 6 + k * 1.5 - .5), round(FY + dy), CREAM)         # toenails
    plast, _ = shaded_sphere(L, cx - 2, 68 + b, 8.5, 7, PLAST, cast=1)
    darken(L, plast & ((YY == round(66 + b)) | (YY == round(70 + b)) | (XX == round(cx - 2) - 0) & (YY > 64 + b)))
    arms = np.zeros((S, S), bool)
    arms |= limb(L, cx - 8, 63 + b, hx0 + .2, hy0 + .2, OLIVE, 1.7, 1.4, 1.9)
    arms |= limb(L, cx + 5, 63 + b, cx + 7, 68 + b + r['ar'], OLIVE, 1.7, 1.4, 1.9)
    # neck + head: poked forward-left, slow nod (head lags the body), wrinkle rings
    hcx, hcy = cx - 3, 47 + (b + rl['bob']) / 2 + nod
    nk, _, ns = shaded_tube(L, [(cx - 1, 62 + b, 4.5), (hcx + .5, hcy + 5, 4)], OLIVE, cast=1)
    darken(L, nk & ((np.floor(ns * 9) % 3) == 1))
    head, _ = shaded_sphere(L, hcx, hcy, 10.5, 9, OLIVE, cast=2, lift=-.25)
    U, V = lc(hcx, hcy)
    grain(L, head & (hsh(U // 2, V // 2, 65) < .2) & ((U + V) % 2 == 0) & (edge_dist(head, 2) > 2), OLIVE)
    # face: heavy half-lids, bushy cream brows, rounded beak-snout with ink nose tip, white chin tuft, chewing
    el = max(.45, lid(t, [(.4, .05, .06, .14), (.92, .04, .04, .1)]))
    pill_eye(L, hcx - 6, hcy - 1, OLIVE[1], el); pill_eye(L, hcx + 2, hcy - 1, OLIVE[1], el)
    for ex in (hcx - 6, hcx + 2):
        L.line(ex - 1, hcy - 3, ex + 2, hcy - 3, BEARD[0]); L.px(ex - 2, hcy - 2, BEARD[2]); L.px(ex + 3, hcy - 2, BEARD[1])
    sn = shaded_tube(L, [(hcx - 1.5, hcy + 2.5, 3.6), (hcx - 3, hcy + 4.5, 2.8)], OLIVE, cast=1)[0]
    nose_tip(L, hcx - 5, hcy + 4, 2, 1)
    chew = 1 if (mode == 'idle' and int(t * N_IDLE) % 4 < 2 and .7 < fr(t) < .9) else 0
    L.line(hcx - 5, hcy + 7, hcx + 0, hcy + 7, INK); L.px(hcx - 6, hcy + 6, INK)
    if chew: L.px(hcx - 3, hcy + 8, OLIVE[3])
    cheek(L, hcx - 9, hcy + 3, PETAL[2]); cheek(L, hcx + 4, hcy + 3, PETAL[2])
    bd = np.zeros((S, S), bool)
    L.px(hcx - 4, hcy + 9, OLIVE[2]); L.px(hcx - 2, hcy + 9, OLIVE[2])           # chin wrinkles
    light_rig(L, [(head | bd, nk | plast | arms, dict(near=2, far=3, deep=1)), (head | nk, sh, dict(near=2, far=4, deep=1))])
    return L

NPCS = [('hedgehog', 'HEDGEHOG', hedgehog), ('frog', 'FROG', frog), ('field-mouse', 'FIELD MOUSE', mouse),
        ('bumblebee', 'BUMBLEBEE', bee), ('snail', 'SNAIL', snail), ('tortoise', 'TORTOISE', tortoise)]

# ====================== rendering ======================
def cell(L, shadow=True):
    """layer -> 64x80 RGBA cell: 1 px warm-ink outline around the whole figure, two-tone stone ground shadow."""
    a = L.arr()
    m = a[..., 3] > 0
    ring = dilate(m, 1) & ~m
    out = np.zeros((S, S, 4), np.uint8)
    out[m] = a[m]; out[ring, :3] = INK; out[ring, 3] = 255
    for x, y, col in getattr(L, 'post', []):
        if 0 <= x < S and 0 <= y < S: out[y, x, :3] = col; out[y, x, 3] = 255
    c = out[OY:OY + CH, OX:OX + CW].copy()
    if shadow:
        sh = np.zeros((CH, CW, 4), np.uint8)
        yy, xx = np.mgrid[0:CH, 0:CW]
        o = ((xx - 32.5) / 14) ** 2 + ((yy - 70) / 4) ** 2 <= 1
        i = ((xx - 33) / 9) ** 2 + ((yy - 70.3) / 2.6) ** 2 <= 1
        sh[o] = SHA + (255,); sh[i] = SHB + (255,)
        keep = c[..., 3] == 0
        c[keep] = sh[keep]
    return c

def shadow_mask():
    yy, xx = np.mgrid[0:CH, 0:CW]
    o = ((xx - 32.5) / 14) ** 2 + ((yy - 70) / 4) ** 2 <= 1
    i = ((xx - 33) / 9) ** 2 + ((yy - 70.3) / 2.6) ** 2 <= 1
    return o, i


# ====================== ground, plates, scenes ======================
SAND = ramp('#f6e4c8', '#d4bb9e', '#9c8278', '#5e4c58')
MORTAR = (hx('#9a8a86'), hx('#7a6a74'))
def cobble(W, H, scroll=0, y0=0):
    """3/4 cobble path, rows 4 px, hash repeats every 8 rows (32 px) so a 1 px/frame scroll over 32 frames loops."""
    yy, xx = np.mgrid[0:H, 0:W]
    y2 = yy + y0 - scroll
    row = np.floor(y2 / 4).astype(int); xo = xx + (row % 2) * 3.5
    col = np.floor(xo / 7).astype(int)
    lx = xo - col * 7 - 3.5; ly = y2 - row * 4 - 1.8
    d = (lx / 3.3) ** 2 + (ly / 1.9) ** 2
    hv = hsh(col, row % 8, 71)
    T1, T2 = np.array(tones(STONE), np.uint8), np.array(tones(SAND), np.uint8)
    T = np.where((hv < .45)[..., None], T1[None, None, 2], T2[None, None, 2])
    out = np.zeros((H, W, 3), np.uint8)
    hi_ = (lx + ly * 1.6 < -3.0); sh_ = (lx + ly * 1.6 > 2.2)
    for k, m in ((1, hi_), (2, ~hi_ & ~sh_), (3, sh_)):
        out[m] = np.where((hv < .45)[..., None], T1[k], T2[k])[m]
    gap = d > 1
    out[gap] = MORTAR[0]
    out[gap & (ly > 0)] = MORTAR[1]
    moss = gap & (hsh(col * 3 + (lx > 0), row % 8, 73) < .12)
    out[moss & (ly <= 0)] = MOSS[2]
    return out

def grass(W, H, scroll=0, seed=0, period=None):
    yy, xx = np.mgrid[0:H, 0:W]
    y2 = (yy - scroll) if period is None else (yy - scroll) % period
    out = np.zeros((H, W, 3), np.uint8); out[:] = MOSS[1]
    h = hsh(xx // 2, y2 // 3, 80 + seed)
    out[h < .22] = MOSS[0]; out[(h > .8)] = MOSS[2]
    blade = (hsh(xx, y2 // 2, 81 + seed) < .12)
    out[blade] = MOSS[0]
    fl = hsh(xx // 1, y2, 82 + seed) < .006
    out[fl] = CREAM; out[shift(fl, 0, 1)[:H, :W] & ~fl] = GOLD[1]
    return out

FONT = {'A': ['.#.', '#.#', '###', '#.#', '#.#'], 'B': ['##.', '#.#', '##.', '#.#', '##.'], 'D': ['##.', '#.#', '#.#', '#.#', '##.'],
        'E': ['###', '#..', '##.', '#..', '###'], 'F': ['###', '#..', '##.', '#..', '#..'], 'G': ['.##', '#..', '#.#', '#.#', '.##'],
        'H': ['#.#', '#.#', '###', '#.#', '#.#'], 'I': ['###', '.#.', '.#.', '.#.', '###'], 'L': ['#..', '#..', '#..', '#..', '###'],
        'M': ['#.#', '###', '###', '#.#', '#.#'], 'N': ['##.', '#.#', '#.#', '#.#', '#.#'],
        'O': ['.#.', '#.#', '#.#', '#.#', '.#.'], 'R': ['##.', '#.#', '##.', '#.#', '#.#'], 'S': ['.##', '#..', '.#.', '..#', '##.'],
        'T': ['###', '.#.', '.#.', '.#.', '.#.'], 'U': ['#.#', '#.#', '#.#', '#.#', '###'], ' ': ['..', '..', '..', '..', '..']}
def text_w(s): return sum(len(FONT[c][0]) + 1 for c in s) - 1
def plate(img, cx, y, s):
    """tiny pixel nameplate: honey-wood plank, lit top row, shaded bottom row, ink outline, ink letters."""
    w = text_w(s) + 4; x0 = int(round(cx - w / 2)); h = 9
    img[y:y + h, x0:x0 + w] = INK
    img[y + 1:y + h - 1, x0 + 1:x0 + w - 1] = WOOD[0]
    img[y + 1, x0 + 1:x0 + w - 1] = GOLD[0]
    img[y + h - 2, x0 + 1:x0 + w - 1] = WOOD[1]
    img[y + h - 2, x0 + 1] = WOOD[2]; img[y + h - 2, x0 + w - 2] = WOOD[2]
    img[y + h, x0 + 1:x0 + w + 1] = np.round(img[y + h, x0 + 1:x0 + w + 1] * .55 + np.array(INK) * .45)   # contact shadow
    x = x0 + 2
    for c in s:
        g = FONT[c]
        for j, rowp in enumerate(g):
            for i, ch in enumerate(rowp):
                if ch == '#': img[y + 2 + j, x + i] = INK
        x += len(g[0]) + 1

def put_sprite(img, c, x0, y0, shadow=True):
    """paste a 64x80 cell (no baked shadow) at (x0, y0); the ground under it is darkened in 2 hard bands instead."""
    H, W = img.shape[:2]
    if shadow:
        o, i = shadow_mask()
        for m, k in ((o & ~i, .4), (i, .62)):
            ys, xs = np.nonzero(m); ys, xs = ys + y0, xs + x0
            ok = (ys >= 0) & (ys < H) & (xs >= 0) & (xs < W)
            img[ys[ok], xs[ok]] = np.round(img[ys[ok], xs[ok]] * (1 - k) + np.array(INK) * k)
    a = c[..., 3] > 0; ys, xs = np.nonzero(a)
    ok = (ys + y0 >= 0) & (ys + y0 < H) & (xs + x0 >= 0) & (xs + x0 < W)
    img[ys[ok] + y0, xs[ok] + x0] = c[ys[ok], xs[ok], :3]

SKYB = [hx('#cfe6ee'), hx('#dcefe8'), hx('#ecf2dc'), hx('#f8efd4')]
def backdrop(W, H, gy):
    yy, xx = np.mgrid[0:H, 0:W]
    img = np.zeros((H, W, 3), np.uint8)
    band = np.clip(((yy + 1.5 * np.sin(xx * .05)) / (gy - 10) * 4).astype(int), 0, 3)
    img[:] = np.array(SKYB, np.uint8)[band]
    hill = gy - 10 - 5 * np.sin(xx * .035 + .5) - 3 * np.sin(xx * .09)
    img[yy > hill] = hx('#b4d8c0'); img[(yy > hill) & (yy < hill + 1)] = hx('#d4ecd4')
    hedge = gy - 4 - 2.5 * np.abs(np.sin(xx * .16)) - 1.5 * np.sin(xx * .05)
    img[yy > hedge] = hx('#86bc92'); img[(yy > hedge) & (yy < hedge + 1)] = hx('#a8d8a0')
    return img

LW, LH, SPC, LX0, CTOP = 280, 100, 46, 25, 4
def lineup_frame(t, mode, cells):
    """cells: list of 6 RGBA cells (outline, no shadow). Shared ground: back grass, cobble path, front grass."""
    gy = 58
    img = backdrop(LW, LH, gy)
    k = int(round(t * N_WALK)) if mode == 'walk' else 0
    img[gy:gy + 6] = grass(LW, 6, 0, 1)
    img[gy + 5] = MOSS[2]
    img[gy + 6:LH - 6] = cobble(LW, LH - 6 - gy - 6, k, gy + 6)
    img[gy + 6] = np.round(img[gy + 6] * .6 + np.array(MORTAR[1]) * .4)
    img[LH - 6:] = grass(LW, 6, k, 2, 16)
    img[LH - 6] = MOSS[0]
    for i, c in enumerate(cells):
        put_sprite(img, c, LX0 + i * SPC - 32, CTOP)
    for i, (_, label, _) in enumerate(NPCS):
        plate(img, LX0 + i * SPC + .5, 84, label)
    return img

def closeup_frame(c):
    """6x close-up: plain two-band backdrop + one ground tile (grass slab with a cobble inset) under the feet."""
    img = np.zeros((CH, CW, 3), np.uint8); yy, xx = np.mgrid[0:CH, 0:CW]
    img[:] = hx('#f3ead6'); img[yy > 40] = hx('#ebe0c8')
    side = ((xx - 32) / 29) ** 2 + ((yy - 72.5) / 8.5) ** 2 <= 1
    top = ((xx - 32) / 29) ** 2 + ((yy - 69.5) / 8.5) ** 2 <= 1
    img[side] = WOOD[2]; img[side & (yy > 74)] = WOOD[3]
    g = grass(CW, CH, 0, 5); img[top] = g[top]
    img[top & ~(((xx - 32) / 29) ** 2 + ((yy - 70.5) / 8.5) ** 2 <= 1)] = MOSS[2]
    img[top & ~(((xx - 32) / 29) ** 2 + ((yy - 68.5) / 8.5) ** 2 <= 1) & (yy < 66)] = MOSS[0]
    inset = ((xx - 32) / 22) ** 2 + ((yy - 70) / 6.2) ** 2 <= 1
    cb = cobble(CW, CH, 0, 2); img[inset] = cb[inset]
    put_sprite(img, c, 0, 0)
    return img

# ====================== output ======================
def save_gif(frames, path, scale, durs):
    raw = np.stack(frames)
    cols, inv, cnt = np.unique(raw.reshape(-1, 3), axis=0, return_inverse=True, return_counts=True)
    rep = np.arange(len(cols)); alive = np.ones(len(cols), bool); C = cols.astype(float)
    if len(cols) > 256:
        D = ((C[:, None] - C[None]) ** 2 * (.3, .59, .11)).sum(-1); D[np.diag_indices(len(C))] = 1e9; w = cnt.astype(float)
        while alive.sum() > 256:
            i, j = np.unravel_index(D.argmin(), D.shape)
            if w[i] < w[j]: i, j = j, i
            rep[rep == j] = i; w[i] += w[j]; alive[j] = False; D[j, :] = 1e9; D[:, j] = 1e9
    keep = np.flatnonzero(alive); lut = np.zeros(len(cols), int); lut[keep] = np.arange(len(keep))
    idx = lut[rep][inv.ravel()].reshape(raw.shape[:3])
    pal = cols[keep].astype(np.uint8).ravel().tolist(); pal += [0] * (768 - len(pal))
    fs = []
    for k in range(len(frames)):
        im = Image.fromarray(idx[k].astype(np.uint8), 'P'); im.putpalette(pal)
        fs.append(im.resize((im.width * scale, im.height * scale), Image.NEAREST))
    fs[0].save(path, save_all=True, append_images=fs[1:], duration=durs, loop=0, disposal=1, optimize=False)
    cv = shutil.which('convert')            # lossless: unchanged pixels become transparent (much smaller LZW)
    if cv:
        tmp = path + '.opt.gif'
        try:
            subprocess.run([cv, path, '-layers', 'OptimizeTransparency', tmp], timeout=300, check=True, capture_output=True)
            if os.path.getsize(tmp) < os.path.getsize(path): os.replace(tmp, path)
        except Exception: pass
        if os.path.exists(tmp): os.remove(tmp)
    return path, len(cols)

IDLE_KEYS, WALK_KEYS = (0, .21), (0, .125, .25, .375)
def idle_ms(n): return [int(round(90 + 10 * math.cos(TAU * 4 * i / n))) for i in range(n)]
def walk_ms(n): return [int(round(62 + 8 * math.cos(TAU * 4 * i / n))) for i in range(n)]

def export_aseprite(name, keyc, out):
    exe = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'aseprite-source', 'Aseprite_1.3.18.6-x64.AppImage')
    if not os.path.exists(exe): return None
    tmp = tempfile.mkdtemp()
    o, i = shadow_mask()
    for k, c in enumerate(keyc):
        Image.fromarray(c, 'RGBA').save(os.path.join(tmp, 'b%d.png' % k))
    sh = np.zeros((CH, CW, 4), np.uint8); sh[o] = SHA + (255,); sh[i] = SHB + (255,)
    Image.fromarray(sh, 'RGBA').save(os.path.join(tmp, 'sh.png'))
    dst = os.path.abspath(os.path.join(out, 'npc-%s.aseprite' % name))
    lua = os.path.join(tmp, 'mk.lua')
    open(lua, 'w').write(f"""
local d = "{tmp}"
local spr = Sprite(64, 80, ColorMode.RGB)
local shl = spr.layers[1]; shl.name = "shadow"
local body = spr:newLayer(); body.name = "{name}"
for i = 1, 6 do
  if i > 1 then spr:newEmptyFrame() end
  spr:newCel(shl, i, Image{{fromFile = d .. "/sh.png"}}, Point(0, 0))
  spr:newCel(body, i, Image{{fromFile = d .. "/b" .. (i - 1) .. ".png"}}, Point(0, 0))
  spr.frames[i].duration = (i <= 2) and 0.5 or 0.15
end
local a = spr:newTag(1, 2); a.name = "idle"
local b = spr:newTag(3, 6); b.name = "walk"
spr:saveAs("{dst}")
""")
    try:
        env = dict(os.environ, APPIMAGE_EXTRACT_AND_RUN='1')
        subprocess.run([exe, '--batch', '--script', lua], env=env, cwd=tmp, timeout=240, capture_output=True)
    except Exception:
        return None
    finally:
        shutil.rmtree(tmp, ignore_errors=True)
    return dst if os.path.exists(dst) else None

def contact_sheets(keys_all, sp):
    """100%, 50%, 25% (box-filtered, as a viewer sees it) and black silhouettes at 32 px wide."""
    bgc = np.array((236, 226, 206), np.uint8)
    rows = []
    for name, cs in keys_all:
        r_ = []
        for c in cs:
            a = c[..., 3:4] / 255.; rgb = (c[..., :3] * a + bgc * (1 - a)).astype(np.uint8)
            r_.append(rgb)
        rows.append(np.concatenate(r_, 1))
    full = np.concatenate(rows, 0); im = Image.fromarray(full)
    im.resize((im.width * 2, im.height * 2), Image.NEAREST).save(os.path.join(sp, 'sheet-100.png'))
    for f, nm in ((2, '50'), (4, '25')):
        sm_ = im.resize((im.width // f, im.height // f), Image.BOX)
        sm_.resize((sm_.width * 2 * f // 2 * 1, sm_.height * 2 * f // 2), Image.NEAREST).save(os.path.join(sp, 'sheet-%s.png' % nm))
    sil = []
    for name, cs in keys_all:
        m = (cs[0][..., 3] > 0).astype(np.uint8) * 255
        s_ = Image.fromarray(255 - m).resize((32, 40), Image.BOX).point(lambda v: 0 if v < 128 else 255)
        sil.append(np.array(s_))
    Image.fromarray(np.concatenate(sil, 1)).resize((32 * 6 * 4, 160), Image.NEAREST).save(os.path.join(sp, 'sheet-sil32.png'))

def main(out, sp=None, only=None):
    os.makedirs(out, exist_ok=True)
    keys_all = []; idle_cells, walk_cells = {}, {}
    for name, label, fn in NPCS:
        if only and name not in only: continue
        idle_cells[name] = [cell(fn(i / N_IDLE, 'idle'), shadow=False) for i in range(N_IDLE)]
        walk_cells[name] = [cell(fn(i / N_WALK, 'walk'), shadow=False) for i in range(N_WALK)]
        keyc = [cell(fn(t, 'idle'), shadow=False) for t in IDLE_KEYS] + [cell(fn(t, 'walk'), shadow=False) for t in WALK_KEYS]
        keys_all.append((name, keyc))
        # strip (64 px per frame, shadow baked) + aseprite (shadow on its own layer)
        o, i = shadow_mask(); st = []
        for c in keyc:
            c2 = c.copy(); free = c2[..., 3] == 0
            sh = np.zeros_like(c2); sh[o] = SHA + (255,); sh[i] = SHB + (255,)
            c2[free] = sh[free]; st.append(c2)
        Image.fromarray(np.concatenate(st, 1), 'RGBA').save(os.path.join(out, 'npc-%s-strip.png' % name))
        print(name, 'ase:', export_aseprite(name, keyc, out))
        p, nc = save_gif([closeup_frame(c) for c in idle_cells[name]], os.path.join(out, 'npc-%s-idle.gif' % name), 6, idle_ms(N_IDLE))
        print(p, nc, os.path.getsize(p))
    if sp: contact_sheets(keys_all, sp)
    if only: return
    ph = [0, .29, .53, .13, .71, .41]          # idle: each villager on its own clock (loop-safe phase offsets)
    fr_i = [lineup_frame(0, 'idle', [idle_cells[n][(k + round(ph[j] * N_IDLE)) % N_IDLE] for j, (n, _, _) in enumerate(NPCS)]) for k in range(N_IDLE)]
    p, nc = save_gif(fr_i, os.path.join(out, 'npc-lineup-idle.gif'), 4, idle_ms(N_IDLE)); print(p, nc, os.path.getsize(p))
    wph = [0, 4, 8, 12, 2, 6]                   # walk: quarter-step offsets so the feet don't march in unison
    fr_w = [lineup_frame(k / N_WALK, 'walk', [walk_cells[n][(k + wph[j]) % N_WALK] for j, (n, _, _) in enumerate(NPCS)]) for k in range(N_WALK)]
    p, nc = save_gif(fr_w, os.path.join(out, 'npc-lineup-walk.gif'), 4, walk_ms(N_WALK)); print(p, nc, os.path.getsize(p))

if __name__ == '__main__':
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    sp = next((a[5:] for a in sys.argv[1:] if a.startswith('--sp=')), None)
    only = next((a[7:].split(',') for a in sys.argv[1:] if a.startswith('--only=')), None)
    main(args[0] if args else 'art-creator-guide-v2/sprites/npc', sp, only)
