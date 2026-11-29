#!/usr/bin/env python3
"""Player gnome: 10-layer recolourable rig (art guide v3, 5.3) built with the creator-guide v2 kits.

Every layer is rendered on its own (64x80 RGBA per frame). Tintable layers (boots, tunic, scarf, skin, beard, hat,
trim) are shaded in the four marker greys #f0f0f0 #b4b4b4 #787878 #3c3c3c using the v2 VOLUME kit (per-pixel normal
bands), MATERIAL TEXTURE kit (weave, felt fuzz, knit, strand clumps) and cross-layer AO; fixed layers (shadow,
outline, face) keep their real colours. `recolour()` palette-maps the greys onto a ramp per role (recipe of guide 4,
via v3/models/rig/recolor.py) and `composite()` stacks them in rig order. The mockups only ever show composites of
those recoloured layer images, which is the proof that the rig works.

Run: python3 tools/make_gnome_rig_mockups.py [outdir]   (default art-creator-guide-v2/sprites/gnome)
Writes gnome-rig-walk.gif, gnome-rig-explode.gif, gnome-rig-idle.gif, gnome-player-strip.png, layers/<name>.png and
(if Aseprite runs headless) gnome-player.aseprite with the 10 layers and the idle / walk tags.
"""
import math, os, sys, shutil, subprocess, tempfile, importlib.util
import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
sys.path.insert(0, HERE)
import make_guide_mockups_v2 as K   # kits: volume, light, motion, face + hand, texture (not modified)
from make_guide_mockups_v2 import (S, XX, YY, Layer, shaded_sphere, shaded_cone, shaded_tube, shade_field, tube_field,
                                   mask_ell, mask_poly, mask_lines, shift, dilate, darken, lighten, grain, tones,
                                   lc, hsh, p_weave, fuzz, keys, breath, lid, h2, sm, fr, hx, ramp,
                                   INK, CREAM, PETAL, STONE, MOSS, WOOD)

_spec = importlib.util.spec_from_file_location('rig_recolor', os.path.join(ROOT, 'aseprite-source/v3/models/rig/recolor.py'))
RC = importlib.util.module_from_spec(_spec); _spec.loader.exec_module(RC)

# ---------------------------------------------------------------- rig constants
CW, CH = 64, 80                 # cell
OX, OY = 18, 10                 # cell origin inside the kit's 100x100 canvas -> baseline y=70 is canvas y=80
GREYS = tuple(hx(c) for c in ('#f0f0f0', '#b4b4b4', '#787878', '#3c3c3c'))   # hi base shade deep markers
G = GREYS
LAYERS = [('shadow', None), ('outline', None), ('boots', 'boots'), ('tunic', 'tunic'), ('scarf', 'scarf'),
          ('skin', 'skin'), ('beard', 'beard'), ('face', None), ('hat', 'hat'), ('trim', 'trim')]
NAMES = [n for n, _ in LAYERS]
tones(G)
K.DARKER[G[3]] = G[3]           # deep is the floor of the marker ramp (never leaves the 4 greys)
_SPEC, _BOUNCE = tones(G)[0], tones(G)[5]

def snap(a):
    """force a grey layer onto exactly the 4 markers: kit spec -> hi, bounce rim -> shade, others nearest grey."""
    out = a.copy(); sol = a[..., 3] > 0
    rgb = a[..., :3].astype(int)
    isspec = np.all(rgb == _SPEC, -1); isb = np.all(rgb == _BOUNCE, -1)
    lum = rgb.mean(-1)
    idx = np.abs(lum[..., None] - np.array([240, 180, 120, 60])[None, None]).argmin(-1)
    idx = np.where(isspec, 0, np.where(isb, 2, idx))
    out[..., :3] = np.array(G, np.uint8)[idx]; out[~sol] = 0; out[sol, 3] = 255
    return out

# ---------------------------------------------------------------- the model
def mk():
    return Layer()

def holes(m):
    """pixels enclosed by m (not reachable from the canvas border through ~m)."""
    out = ~m; reach = np.zeros_like(m); reach[0, :] = out[0, :]; reach[-1, :] = out[-1, :]; reach[:, 0] = out[:, 0]; reach[:, -1] = out[:, -1]
    while True:
        nr = (reach | shift(reach, 1, 0) | shift(reach, -1, 0) | shift(reach, 0, 1) | shift(reach, 0, -1)) & out
        if (nr == reach).all(): return out & ~reach
        reach = nr

def cast_onto(L, m, dx=1, dy=1, steps=1, ring2=False, keep=None):
    """cross-layer contact shadow / AO: the part `m` (from a layer above) darkens L just down-right of itself."""
    ok = ~m if keep is None else ~m & ~keep
    sh = (shift(m, dx, dy) | shift(m, 0, dy)) & ok
    darken(L, sh, steps)
    if ring2: darken(L, (shift(m, dx + 1, dy + 1) | shift(m, 0, dy + 1)) & ok & ~sh)

def build(P):
    """P: pose dict. Returns {layer name: 64x80 RGBA uint8 array} (tintable layers in marker greys)."""
    by = P.get('by', 0); br = P.get('br', 0)
    up = by - br                                   # head / shoulders offset (bob + breath)
    Ls = {n: mk() for n in NAMES}
    # ---- boots: rounded leather clogs seen from 3/4 above: lit instep, specular toe cap, dark sole + crease
    bo = Ls['boots']; bm = np.zeros((S, S), bool); boots = []
    for side, fx in ((-1, 44.5), (1, 55.5)):
        dy = P['fl'] if side < 0 else P['fr']
        cy = 77 + dy; cx = fx + side * .3
        shaft = shaded_cone(bo, [(cx - 3.2, cy - 6), (cx + 3.2, cy - 6), (cx + 3.4, cy - 1), (cx - 3.4, cy - 1)], G, tilt=-.2, spec=False)[0]
        toe, n = shaded_sphere(bo, cx - side * .2, cy, 4.2, 3.1, G, lift=-.35, cast=0, bands=dict(hi=.8, base=.25))
        sole = toe & ~shift(toe, 0, -1)
        sole |= shift(sole, 0, -1) & toe & (YY > cy + 1.5)
        a = bo.arr(); a[sole & (YY > cy + 1), :3] = G[3]; bo.put(a)
        crease = mask_lines([(cx - 2.5, cy - 2, cx + 2.5, cy - 2)]) & toe
        grain(bo, crease, G, dark=(1, 2), light=(3,))
        # specular toe glint: 2x1 hi + the brightest px
        tx_, ty_ = int(round(cx - side * .2 - 1.6)), int(round(cy - 1.2))
        a = bo.arr(); a[ty_, tx_:tx_ + 2, :3] = G[0]; bo.put(a)
        bm |= toe | shaft; boots.append((cx, cy, toe | shaft))
    # inner boot is in the shade of the outer one (AO between the feet)
    gap = dilate(boots[0][2], 1) & boots[1][2] | dilate(boots[1][2], 1) & boots[0][2]
    darken(bo, gap & (XX > 46) & (XX < 54))

    # ---- tunic: flared bell (cone normals, tilted up at the shoulders), fold facets at the hem, twill weave, belt
    tu = Ls['tunic']
    sy, hy = 57 + up, 75 + by
    body = [(42.5, sy), (57.5, sy), (60.5, sy + 6), (62.2, hy - 2), (61, hy), (56, hy + 1.3), (50, hy + 1.8), (44, hy + 1.3),
            (39, hy), (37.8, hy - 2), (39.5, sy + 6)]
    tm, tn = shaded_cone(tu, body, G, tilt=-.15, folds=3, fold_amp=.35, cast=0, bands=dict(hi=.62, base=.18, shade=-.15))
    # shoulders face the camera/sky in 3/4 top-down: lift the top rows one band
    lighten(tu, tm & (YY < sy + 2.5) & (XX < 54) & (XX > 41))
    U, V = lc(50, 60)
    grain(tu, tm & p_weave(U, V, 4) & (YY > sy + 2), G, dark=(1,), light=(3,))
    # hem: lit lower lip (turned-up hem) + deep row under it
    hem = tm & ~shift(tm, 0, -1); hem2 = shift(hem, 0, -1) & tm
    darken(tu, hem); lighten(tu, hem2 & (XX < 52))
    # belt: 2-row sash in the deep tone with a lit top edge
    by0 = 67 + by
    belt = tm & (YY >= by0) & (YY <= by0 + 1)
    a = tu.arr(); a[belt, :3] = G[2]; a[belt & (YY == by0 + 1), :3] = G[3]; a[belt & (YY == by0) & (XX < 50), :3] = G[1]; tu.put(a)
    # sleeves: tubes from shoulder to wrist, cuff ring, cast onto the body
    arms = []
    for side in (-1, 1):
        hd = P['hl'] if side < 0 else P['hr']; hx_ = P.get('hxl' if side < 0 else 'hxr', 0)
        x0, y0 = 50 + side * 8.0, sy + 2.4
        x2, y2 = 50 + side * 11.6 + hx_, 66 + by + hd
        x1, y1 = (x0 + x2) / 2 + side * 1.4, (y0 + y2) / 2
        pre = tu.arr()[..., 3] > 0
        sm_, sn, ss = shaded_tube(tu, [(x0, y0, 2.4), (x1, y1, 2.3), (x2, y2, 2.1)], G, cast=1, spec=False)
        # selective outline: deep crease where the sleeve's inner edge lies on the body (rule 2)
        crease = dilate(sm_, 1) & ~sm_ & pre & ((XX - x1) * side < 0) & (YY > y0 + 1)
        a = tu.arr(); a[crease, :3] = G[3]; tu.put(a)
        cuff = sm_ & (ss > .82)
        darken(tu, cuff & ~shift(cuff, 0, -1) & (ss < .9)); lighten(tu, cuff & (sn[1] < -.1))
        grain(tu, sm_ & (ss > .15) & (ss < .75) & (((XX + YY) % 4) == 0), G, dark=(1,), light=(3,))
        arms.append((x2, y2 + 1.6, sm_))
    # ---- scarf: knit roll round the neck + one tail over the near (right) shoulder that drags behind the walk
    sc = Ls['scarf']
    ny = 56.8 + up
    ring = [(40.6 + i * 2.1, ny - .4 + 2.4 * math.sin(math.pi * i / 9), 2.0) for i in range(10)]
    scm, scn, scs = shaded_tube(sc, ring, G, cast=1, spec=False, bands=dict(hi=.6, base=.15))
    lag = P.get('lag', 0.)
    tx0, ty0 = 56.0, ny + 1.5
    tail = [(tx0, ty0, 2.3), (tx0 + 1.4 + lag * .4, ty0 + 4, 2.1), (tx0 + 1.9 + lag, ty0 + 8.0, 2.0)]
    tlm, tln, tls = shaded_tube(sc, tail, G, cast=1, spec=False)
    U, V = lc(50, ny)
    knit = (scm & (((U + V) % 3) == 0)) | (tlm & ((V % 2) == 0) & (tls < .85))
    grain(sc, knit, G, dark=(1,), light=(3, 4))
    # fringe: alternating 1px threads below the tail end
    ex, ey = tail[-1][0], tail[-1][1] + 1.6
    a = sc.arr()
    for i, dx in enumerate((-1, 0, 1, 2)):
        if i % 2 == 0 or True:
            ln = 2 if i % 2 == 0 else 1
            for k in range(ln):
                yy, xx = int(round(ey + 1 + k)), int(round(ex + dx - .5))
                if 0 <= yy < S and 0 <= xx < S: a[yy, xx, :3] = G[2 if k == 0 else 3]; a[yy, xx, 3] = 255
    sc.put(a); scm = scm | tlm | (sc.arr()[..., 3] > 0)
    # ---- skin: head ball (mostly under the hat), ears, warm designed nose with lit tip, mitten hands
    sk = Ls['skin']
    hcx, hcy = 50, 50.5 + up
    hm, hn = shaded_sphere(sk, hcx, hcy, 9.3, 7.6, G, bands=dict(hi=.72, base=.18, shade=-.2), spec=False)
    ears = []
    for side in (-1, 1):
        ex_, ey_ = hcx + side * 9.6, hcy + .6
        em_, _ = shaded_sphere(sk, ex_, ey_, 2.1, 2.9, G, spec=False, cast=0)
        darken(sk, mask_ell(ex_ - side * .4, ey_ + .6, .8, 1.4) & em_)       # inner ear cup
        ears.append(em_)
    # gnome ears point up-and-out a touch
    for side in (-1, 1):
        a = sk.arr(); px, py = int(round(hcx + side * 10.4)), int(round(hcy - 2.4)); a[py, px, :3] = G[2 if side > 0 else 1]; a[py, px, 3] = 255; sk.put(a)
    # cheeks: two soft cheek balls lift the lower face (volume under the eyes)
    for side in (-1, 1):
        shaded_sphere(sk, hcx + side * 4.6 - .8, hcy + 3.2, 2.8, 2.2, G, spec=False, rim=False, bands=dict(hi=.6, base=.15, shade=-.3))
    nx_, ny_ = 48.7, 52.6 + up
    nm, nn = shaded_sphere(sk, nx_, ny_, 3.0, 2.5, G, cast=2, spec=False, bands=dict(hi=.93, base=.42, shade=.02))
    under = nm & ~shift(nm, 0, -1) & (XX > nx_ - 2)
    darken(sk, under)
    rim_ = dilate(nm, 1) & ~nm & ((XX > nx_ + .5) | (YY > ny_ + .5)); darken(sk, rim_, 2)       # nose casts on the cheek
    a = sk.arr(); a[int(round(ny_ - 1)), int(round(nx_ - 1)):int(round(nx_ + 1)), :3] = G[0]; sk.put(a)   # lit tip 2x1
    a = sk.arr()
    for px in (int(round(nx_ - 1.4)), int(round(nx_ + 1.6))): a[int(round(ny_ + 1.6)), px, :3] = G[3]
    sk.put(a)
    hands = []
    for (x2, y2, _), side in zip(arms, (-1, 1)):
        hm_, _ = shaded_sphere(sk, x2 + side * .2, y2 + .4, 2.3, 2.1, G, cast=1, bands=dict(hi=.6, base=.15))
        th = int(round(x2 - side * 2.0)), int(round(y2 - .6))      # thumb nub toward the body
        a = sk.arr(); a[th[1], th[0], :3] = G[1]; a[th[1], th[0], 3] = 255; sk.put(a)
        hm_ = hm_.copy(); hm_[th[1], th[0]] = True
        knuck = hm_ & ~shift(hm_, 0, -1) & (XX != th[0]); darken(sk, knuck)
        hands.append(hm_)
    # ---- beard: one big lit mass (sphere normals) carved into 5 clump tubes; clump normals blended in, each clump
    #      casts on its neighbour, a combed groove per clump; moustache rolls sit under the nose
    be = Ls['beard']
    sway = P.get('sway', 0.); bmask = np.zeros((S, S), bool)
    b0 = 57.4 + up
    mass_n = K.sphere_n(49.2, b0 + 3.5, 7.5, 8.5)
    for i in sorted(range(5), key=lambda i: -abs(i - 2)):
        u = (i - 2) / 2
        x0 = 49.4 + u * 4.8; l = 11.2 * (1 - .3 * abs(u))
        sw = sway * (1 + .4 * abs(u)) + .35 * h2(P.get('t', 0.), 1, i * .17)
        pts = [(x0, b0, 2.6 - .2 * abs(u)), (x0 + u * 1.3 + sw * .5, b0 + l * .55, 2.2 - .2 * abs(u)), (x0 + u * 2.0 + sw, b0 + l, .5)]
        mi, ni, si = tube_field(pts)
        nx = mass_n[0] * .62 + ni[0] * .38; ny = mass_n[1] * .62 + ni[1] * .38; nz = mass_n[2] * .62 + ni[2] * .38
        ln_ = np.sqrt(nx * nx + ny * ny + nz * nz)
        shade_field(be, mi, nx / ln_, ny / ln_, nz / ln_, G, cast=1 if i != 2 else 0, spec=False, bands=dict(hi=.55, base=.1, shade=-.25))
        if abs(u) > .1:
            groove = mask_lines([(pts[0][0] - u * 1.2, pts[0][1] + 2.5, pts[1][0] - u * 1.0, pts[1][1] + 1)]) & mi
            grain(be, groove, G, dark=(1, 2), light=(4,))
        bmask |= mi
    must = np.zeros((S, S), bool)
    for side in (1, -1):
        mi = shaded_tube(be, [(48.9 + side * .8, b0 - .9, 1.6), (48.9 + side * 3.6, b0 - .1, 1.4), (48.9 + side * 6.0, b0 - 1.3, .6)], G, cast=1,
                         spec=False, bands=dict(hi=.5, base=.1, shade=-.3))[0]
        must |= mi
    bmask = bmask | must
    # ---- face (fixed): 2x3 ink pill eyes + glint, petal cheeks, cream nose glint, blink
    fa = Ls['face']
    ey = int(round(49.2 + up))
    for exx in (44, 52):
        if P.get('blink', 0) >= .85:
            fa.line(exx, ey + 2, exx + 1, ey + 2, INK)
        elif P.get('blink', 0) >= .3:
            fa.rect(exx, ey + 1, exx + 1, ey + 2, INK)
        else:
            fa.rect(exx, ey, exx + 1, ey + 2, INK); fa.px(exx, ey, CREAM)
    cy_ = int(round(52.6 + up))
    for cx_ in (41, 54): fa.rect(cx_, cy_, cx_ + 1, cy_, PETAL[1])
    fa.px(int(round(nx_ - 1.3)), int(round(ny_ - 1.3)), CREAM)
    # ---- hat: felt cone (cone normals, up-tilted), brim disc seen from above, floppy tip with drag, fuzz + speckle
    ha = Ls['hat']
    hy0 = 44.4 + up; tl = P.get('tip', 0.)
    K.hat_brim(ha, 50, hy0, 11.6, 3.4, G)
    brim = ha.arr()[..., 3] > 0
    apx, apy = 50.2 + tl * .4, 32.6 + up
    cone = [(39.3, hy0 + .4), (41.8, hy0 - 5.5), (45.6, hy0 - 9.8), (apx - 1.2, apy + 1.5), (apx + 1.4, apy + .2),
            (54.0, hy0 - 8.6), (58.0, hy0 - 4.0), (60.7, hy0 + .4), (56, hy0 + 2.2), (50, hy0 + 2.8), (44, hy0 + 2.2)]
    cm, cn = shaded_cone(ha, cone, G, tilt=-.42, folds=2, fold_amp=.22, fold_skew=.06, cast=0, bands=dict(hi=.6, base=.16, shade=-.18))
    # dent / fold across the cone where the floppy top bends over
    dent = mask_lines([(45.5, hy0 - 10.5, 54.5, hy0 - 9.2)]) & cm
    darken(ha, dent); lighten(ha, shift(dent, 0, -1) & cm & (XX < 52))
    tip = [(apx, apy + .6, 2.0), (apx + 4.0 + tl * .6, apy - 1.2 - tl * .1, 1.7), (apx + 8.6 + tl * 1.2, apy + .6 + tl * .3, 1.3), (apx + 10.6 + tl * 1.6, apy + 3.6 + tl * .4, 1.0)]
    tm_, tn_, ts_ = shaded_tube(ha, tip, G, cast=1, spec=False, bands=dict(hi=.6, base=.15))
    hat = cm | brim | tm_
    # brim lip in front of the cone: re-shade the front band of the brim (so the cone sits *in* the brim)
    front = brim & ~cm & (YY > hy0 - .5)
    lip = front & ~shift(front, 0, 1)
    darken(ha, lip)
    # felt: stable speckle (1-step marks) + stray fibres on the silhouette
    U, V = lc(50, hy0)
    speck = (hsh(U, V, 7) < .11) & cm & ~dent
    grain(ha, speck, G, dark=(1, 2), light=(3, 4))
    fz = fuzz(ha, cone, [(1, .4), (2, .55), (5, .5), (6, .3), (3, .5)], cm)
    hat |= fz
    # ---- trim (tintable, gold default): stitched hat band (2 on 1 off), bell on the tip, belt buckle
    tr = Ls['trim']
    band_y = lambda x: hy0 + 1.6 * math.sqrt(max(0., 1 - ((x - 50) / 10.6) ** 2))
    xs = [x for x in range(40, 61)]
    for i, x in enumerate(xs):
        if i % 3 == 2: continue
        y = int(round(band_y(x) - .6))
        tr.px(x, y, G[1] if x < 52 else G[2])
    bx, byy = tip[-1][0] + .3, tip[-1][1] + 2.3
    bellm, _ = shaded_sphere(tr, bx, byy, 2.1, 2.1, G, cast=0, bands=dict(hi=.5, base=.1))
    a = tr.arr(); a[int(round(byy + 1.6)), int(round(bx)), :3] = G[3]; a[int(round(byy + 1.6)), int(round(bx)), 3] = 255; tr.put(a)
    bkx, bky = 50, by0
    bk = np.zeros((S, S), bool); bk[bky - 1:bky + 3, bkx - 2:bkx + 2] = True
    a = tr.arr(); a[bk, :3] = G[1]; a[bk, 3] = 255
    a[bky - 1, bkx - 2:bkx + 2, :3] = G[0]; a[bky + 2, bkx - 2:bkx + 2, :3] = G[2]; a[bky - 1:bky + 3, bkx + 1, :3] = G[2]
    a[bky - 1, bkx - 2, :3] = G[0]
    a[bky:bky + 2, bkx - 1:bkx + 1, :3] = G[3]          # buckle eye (belt shows through)
    a[bky, bkx - 1, :3] = G[2]
    tr.put(a)

    # ---- cross-layer ambient occlusion / contact shadows (each lower layer is shadowed by the parts above it)
    M = {n: (Ls[n].arr()[..., 3] > 0) for n in NAMES}
    cast_onto(bo, M['tunic'], 0, 1, 2); cast_onto(bo, M['tunic'], 0, 2, 1)                       # hem over boot tops
    cast_onto(tu, M['scarf'], 1, 1, 2, ring2=True)                                               # scarf over chest
    cast_onto(tu, M['beard'], 1, 1, 2, ring2=True)                                               # beard over tunic
    for h in hands: cast_onto(tu, h, 1, 1, 1)
    cast_onto(sc, M['beard'], 1, 1, 2)
    cast_onto(sk, M['hat'], 1, 1, 2, ring2=True, keep=dilate(nm, 1))                                                # brim over the face
    cast_onto(sk, M['beard'], 1, 1, 1, keep=nm)
    cast_onto(tu, M['trim'] & (YY > 60), 1, 1, 1)
    cast_onto(ha, M['trim'] & (YY < 45), 1, 1, 1)
    # beard over the scarf/chin and the nose over the moustache
    cast_onto(be, nm, 1, 1, 1)

    # ---- outline (fixed ink): one ring outside the whole figure; ground shadow (fixed, 2-tone stone)
    fig = np.zeros((S, S), bool)
    for n in NAMES[2:]: fig |= Ls[n].arr()[..., 3] > 0
    hole = holes(fig)        # pockets the outline would otherwise ring (under the flopped hat tip, arm/body gaps): deep tone
    for n, sel in (('hat', YY < hy0), ('tunic', YY >= hy0)):
        hm2 = hole & sel
        if hm2.any(): a = Ls[n].arr(); a[hm2, :3] = G[3]; a[hm2, 3] = 255; Ls[n].put(a)
    fig |= hole
    ringm = dilate(fig, 1) & ~fig
    ol = Ls['outline']; a = ol.arr(); a[ringm, :3] = INK; a[ringm, 3] = 255; ol.put(a)
    shd = Ls['shadow']; a = shd.arr()
    m2, m1 = mask_ell(50, 80.5, 13.5, 3.5), mask_ell(50.5, 80.5, 9.5, 2.2)
    a[m2, :3] = STONE[1]; a[m1, :3] = STONE[2]; a[m2, 3] = 255; shd.put(a)

    out = {}
    for n, role in LAYERS:
        a = Ls[n].arr()[OY:OY + CH, OX:OX + CW].copy()
        a[a[..., 3] == 0] = 0
        out[n] = snap(a) if role else a
    return out

# ---------------------------------------------------------------- poses
def walk_pose(p):
    """walk phase p in [0,1): 8-step eased cycle. Planted foot slides back 1px/step with the ground (no skating),
    swing foot lifts on its way forward; body up 1px on the passing poses; arms swing 2px against the legs."""
    def foot(q):
        q = fr(q)
        if q < .5: return 2 - 8 * q                       # stance: +2 (front, dropped) -> -2 (back)
        u = (q - .5) / .5
        return -2 + 4 * sm(u) - 2.2 * math.sin(math.pi * u)   # swing: lift on the way forward
    by = -1 if (round(p * 8) % 4) == 2 else 0
    by = int(round(keys(p, [(0, 0), (.25, -1), (.5, 0), (.75, -1), (1, 0)])))
    arm = lambda q: 1.0 * math.cos(math.tau * q)
    return dict(fl=int(round(foot(p))), fr=int(round(foot(p + .5))), by=by,
                hl=-arm(p) * 1.0, hr=arm(p) * 1.0, hxl=-.4 * arm(p), hxr=-.4 * arm(p),
                lag=-1.2 * h2(p * 2, 1, -.18, a2=.2), tip=1.0 * h2(p * 2, 1, -.25, a2=.25), sway=.7 * h2(p * 2, 1, -.12), t=p * 2)

def idle_pose(b, blink=0., t=0.):
    return dict(fl=0, fr=0, by=0, br=b, hl=0 - .0 * b, hr=0, lag=0, tip=-.6 * b, sway=0, blink=blink, t=0.)

SPEC_FRAMES = [('idle', idle_pose(0)), ('idle', idle_pose(1))] + [('walk', walk_pose(k / 4)) for k in range(4)]

# ---------------------------------------------------------------- recolour + composite
def recolour(layer_img, rmp):
    """palette mapping: each marker grey -> the matching hi/base/shade/deep of the ramp. Other colours untouched."""
    a = layer_img.copy(); rgb = a[..., :3]; sol = a[..., 3] > 0
    for g, c in zip(G, rmp):
        m = sol & np.all(rgb == g, -1); a[m, :3] = c
    return a

def ramp_of(role, spec):
    return tuple(hx(c) for c in RC.resolve(role, spec))

def composite(layers, colours, greys=False):
    out = np.zeros((CH, CW, 4), np.uint8)
    for n, role in LAYERS:
        a = layers[n] if (role is None or greys) else recolour(layers[n], ramp_of(role, colours.get(role)))
        m = a[..., 3] > 0; out[m] = a[m]
    return out

PRESETS = [
    ('MOSS', dict(hat='ember red', tunic='moss', scarf='gold', beard='white', boots='wood', skin='skinA', trim='gold')),
    ('EMBER', dict(hat='navy', tunic='ember red', scarf='sky', beard='blond', boots='dark leather', skin='skinB', trim='silver')),
    ('DUSK', dict(hat='gold', tunic='dusk', scarf='teal', beard='silver', boots='black-brown', skin='skinC', trim='copper')),
    ('SEA', dict(hat='petal', tunic='sea', scarf='cream', beard='ginger', boots='tan', skin='porcelain', trim='gold')),
    ('FOREST', dict(hat='plum', tunic='forest', scarf='orange', beard='chestnut', boots='oxblood', skin='rose', trim='brass')),
    ('STONE', dict(hat='sky', tunic='stone', scarf='berry', beard='lilac', boots='dusk', skin='moss sprite', trim='copper')),
]

# ---------------------------------------------------------------- tiny pixel font (3x5)
FONT = {
 'A': '010101111101101', 'B': '110101110101110', 'C': '011100100100011', 'D': '110101101101110', 'E': '111100110100111',
 'F': '111100110100100', 'G': '011100101101011', 'H': '101101111101101', 'I': '111010010010111', 'J': '001001001101010',
 'K': '101101110101101', 'L': '100100100100111', 'M': '101111111101101', 'N': '110101101101101', 'O': '010101101101010',
 'P': '110101110100100', 'Q': '010101101110011', 'R': '110101110101101', 'S': '011100010001110', 'T': '111010010010010',
 'U': '101101101101111', 'V': '101101101101010', 'W': '101101111111101', 'X': '101101010101101', 'Y': '101101010010010',
 'Z': '111001010100111', '0': '111101101101111', '1': '010110010010111', '2': '110001010100111', '3': '110001010001110',
 '4': '101101111001001', '5': '111100110001110', '6': '011100111101111', '7': '111001010010010', '8': '111101111101111',
 '9': '111101111001110', ' ': '000000000000000', '-': '000000111000000', '.': '000000000000010', ':': '000010000010000',
 '/': '001001010100100', '+': '000010111010000', 'x': '000101010101000', '#': '101111101111101'}
def text(img, x, y, s, col, sc=1, shadow=None):
    """draw tiny pixel text into an HxWx3 array (sc = pixel size)."""
    for i, ch in enumerate(s.upper() if s != 'x' else s):
        g = FONT.get(ch, FONT[' '])
        for k, b in enumerate(g):
            if b == '1':
                gx, gy = x + (i * 4 + k % 3) * sc, y + (k // 3) * sc
                if shadow is not None: img[gy + sc:gy + 2 * sc, gx + sc:gx + 2 * sc] = shadow
                img[gy:gy + sc, gx:gx + sc] = col
    return x + len(s) * 4 * sc
def text_w(s, sc=1): return len(s) * 4 * sc - sc

# ---------------------------------------------------------------- ground (grass + cobble path), hard pixels
GRASS = ramp('#a8d06a', '#6cb055', '#3f8a50', '#2a5a4a')
COB = ramp('#dcd2c6', '#b8aea8', '#8e8592', '#5e566e')
DIRT = ramp('#c9a27a', '#9a7258', '#6e5048', '#463240')
def ground(scroll=0):
    """64x80 ground strip: cobble path down the middle, grass verges with tufts; world scrolls up by `scroll` px.
    Everything is periodic in 16 world rows so a 16-frame scroll at 1 px/frame loops seamlessly."""
    g = np.zeros((CH, CW, 3), np.uint8)
    yy, xx = np.mgrid[0:CH, 0:CW]
    wy = yy + scroll; wq = wy % 16
    el = 8 + np.round(1.1 * np.sin(wy * math.tau / 16)).astype(int)
    er = CW - 9 + np.round(1.1 * np.sin((wy + 6) * math.tau / 16)).astype(int)
    path = (xx >= el) & (xx <= er)
    g[:] = GRASS[1]
    hs2 = hsh(xx // 3, wq // 2, 5); g[hs2 < .3] = GRASS[2]
    tuft = (hsh(xx, wq, 3) < .07) & ~shift(path, 0, 0); g[tuft] = GRASS[0]
    g[shift(tuft, 0, 1) & ~tuft] = GRASS[2]
    g[path] = DIRT[2]
    # cobbles: brick lay, 8px rows of 10px stones, each a little pillow: lit top-left rim, shaded bottom-right rim,
    # a few stones one band darker / with a moss crack; thin violet-grey mortar gaps
    row = wy // 8; ox = (row % 2) * 5
    cxs = (xx + ox) // 10; lx = (xx + ox) % 10; ly = wy % 8
    corner = ((lx == 1) | (lx == 9)) & ((ly == 1) | (ly == 7))
    stone = path & (lx >= 1) & (ly >= 1) & ~corner
    v = hsh(cxs % 7, row % 2, 11)
    base = np.where(v < .7, 1, 2); col = np.array(COB, np.uint8)
    g[stone] = col[base[stone]]
    hi = stone & (((ly == 1) & (lx < 8)) | ((lx == 1) & (ly < 5))); g[hi] = col[np.clip(base[hi] - 1, 0, 3)]
    lo = stone & (((ly == 7) & (lx > 2)) | ((lx == 9) & (ly > 2))); g[lo] = col[np.clip(base[lo] + 1, 0, 3)]
    pit = stone & (hsh(xx, wq, 41) < .04) & ~hi & ~lo; g[pit] = col[np.clip(base[pit] + 1, 0, 3)]
    gap = path & ~stone; g[gap] = COB[3]
    g[gap & (hsh(xx, wq, 21) < .2)] = GRASS[3]
    # verge: dark lip where grass meets the path (AO), lit grass blades hanging over the edge
    lip = ~path & (shift(path, 1, 0) | shift(path, -1, 0)); g[lip] = GRASS[3]
    blade = path & (shift(~path, 1, 0) | shift(~path, -1, 0)) & (hsh(xx, wq, 31) < .4); g[blade] = GRASS[2]
    return g

def scene(layers, colours, scroll=0, label=None):
    """one 64x80 panel: ground + recoloured composite (shadow and all)."""
    g = ground(scroll)
    c = composite(layers, colours)
    m = c[..., 3] > 0; g[m] = c[m, :3]
    return g

def up(a, k): return np.repeat(np.repeat(a, k, 0), k, 1)

# ---------------------------------------------------------------- GIF writer (one global palette, exact colours)
def save_gif(frames, path, durs):
    raw = np.stack(frames)
    cols, inv = np.unique(raw.reshape(-1, 3), axis=0, return_inverse=True)
    assert len(cols) <= 256, len(cols)
    pal = cols.astype(np.uint8).ravel().tolist(); pal += [0] * (768 - len(pal))
    H, W = raw.shape[1:3]; ims = []
    for k in range(len(frames)):
        im = Image.fromarray(inv.ravel()[k * H * W:(k + 1) * H * W].reshape(H, W).astype(np.uint8), 'P'); im.putpalette(pal); ims.append(im)
    ims[0].save(path, save_all=True, append_images=ims[1:], duration=durs, loop=0, disposal=1, optimize=False)
    return path

PANEL_BG = hx('#2b1c26')
def label_plate(img, x, y, s, sc, col=CREAM, plate=None):
    w = text_w(s, sc); plate = plate or hx('#3a2836')
    img[y - sc:y + 6 * sc, x - 2 * sc:x + w + 2 * sc] = plate
    text(img, x, y, s, col, sc)

# ---------------------------------------------------------------- 1) walk sheet
def walk_gif(out, Z=5):
    NW = 8; frames = []; durs = []
    cache = {k: build(walk_pose(k / NW)) for k in range(NW)}
    for f in range(2 * NW):
        k = f % NW
        row = []
        for name, col in PRESETS[:3]:
            pan = up(scene(cache[k], col, scroll=f), Z)
            label_plate(pan, 8, 8, name, 2)
            row.append(pan)
        gut = np.zeros((CH * Z, 4, 3), np.uint8); gut[:] = PANEL_BG
        frames.append(np.concatenate([row[0], gut, row[1], gut, row[2]], 1))
        durs.append(95 if k in (0, 4) else 85)
    return save_gif(frames, os.path.join(out, 'gnome-rig-walk.gif'), durs)

# ---------------------------------------------------------------- 3) idle grid
def idle_frames(N=32):
    """breath on an eased curve (inhale, hold, exhale), quantised to the rig's 1px; one blink; hat tip follows late."""
    res = []
    for i in range(N):
        t = i / N
        b = breath(t * 2, rise=.3, hold=.2, fall=.3)
        bl = lid(t, [(.62, .03, .03, .06)])
        bi = int(b > .5)
        bprev = int(breath((t - 1.5 / N) * 2, rise=.3, hold=.2, fall=.3) > .5)
        res.append(dict(idle_pose(bi, bl), tip=-.7 * bprev - .3 * bi))
    return res

def idle_gif(out, Z=5):
    poses = idle_frames(); cache = {}; frames = []
    for P in poses:
        key = (P['br'], round(P['blink'], 1) >= .85, P['blink'] >= .3, round(P['tip'], 2))
        if key not in cache: cache[key] = build(P)
        L = cache[key]; rows = []
        for r in range(2):
            row = []
            for c in range(3):
                name, col = PRESETS[r * 3 + c]
                pan = up(scene(L, col, scroll=0), Z); label_plate(pan, 8, 8, name, 2); row.append(pan)
                if c < 2: g = np.zeros((CH * Z, 4, 3), np.uint8); g[:] = PANEL_BG; row.append(g)
            rows.append(np.concatenate(row, 1))
            if r == 0: g = np.zeros((4, rows[0].shape[1], 3), np.uint8); g[:] = PANEL_BG; rows.append(g)
        frames.append(np.concatenate(rows, 0))
    return save_gif(frames, os.path.join(out, 'gnome-rig-idle.gif'), [90] * len(frames))

# ---------------------------------------------------------------- 2) exploded view
def blit(img, src, m, x0, y0):
    H, W = img.shape[:2]; h, w = m.shape
    sx0, sy0 = max(0, -x0), max(0, -y0); sx1, sy1 = min(w, W - x0), min(h, H - y0)
    if sx1 <= sx0 or sy1 <= sy0: return
    mm = m[sy0:sy1, sx0:sx1]; img[y0 + sy0:y0 + sy1, x0 + sx0:x0 + sx1][mm] = src[sy0:sy1, sx0:sx1, :3][mm]
EXB = hx('#241a2e'); EXG = hx('#2f2440'); EXL = hx('#6a5a86'); EXH = hx('#8a7aa8')
def explode_gif(out, W=400, Hh=400, Z=3, N=56):
    A, B = PRESETS[0], PRESETS[1]
    poses = idle_frames(N)
    cache = {}
    frames, durs = [], []
    ox, oy = 52, 30
    for i in range(N):
        t = i / N
        P = poses[i]; key = (P['br'], P['blink'] >= .85, P['blink'] >= .3, round(P['tip'], 2))
        if key not in cache: cache[key] = build(P)
        L = cache[key]
        e = keys(t, [(0, 0), (.1, 0), (.26, 1), (.74, 1), (.9, 0), (1, 0)])
        # colour state per layer: A -> greys (cascade up) -> B (cascade up) ... B -> A wipe while assembled
        img = np.zeros((Hh, W, 3), np.uint8); img[:] = EXB
        yy, xx = np.mgrid[0:Hh, 0:W]
        img[((xx % 16 == 0) | (yy % 16 == 0))] = EXG
        status = ''; labels = []
        wipe = keys(t, [(0, 0), (.93, 0), (.985, 1), (1, 1)])
        for li, (n, role) in enumerate(LAYERS):
            tg = .34 + li * .012; tb = .52 + li * .012
            if t < tg: st = 'A'
            elif t < tb: st = 'G'
            else: st = 'B'
            a = L[n]
            if role:
                if st == 'G': rmp = G
                else: rmp = ramp_of(role, (A if st == 'A' else B)[1].get(role))
                a = recolour(a, rmp)
            else: rmp = None
            dx = int(round(e * (li - 4.5) * 19)); dy = int(round(-e * (li - 4.5) * 17))
            big = up(a, Z); m = big[..., 3] > 0
            x0, y0 = ox + dx, oy + dy
            # B -> A wipe at the end (left to right while assembled)
            if st == 'B' and wipe > 0 and role:
                ra = up(recolour(L[n], ramp_of(role, A[1].get(role))), Z)
                cut = int(wipe * (CW * Z + 8)) - 4
                big = big.copy(); big[:, :max(cut, 0)] = ra[:, :max(cut, 0)]
            # plate: dotted cell frame for each layer when exploded
            if e > .15:
                ys, xs = np.nonzero(a[..., 3] > 0)
                if len(ys):
                    bx0, bx1, by0, by1 = (xs.min() - 2) * Z + x0, (xs.max() + 3) * Z + x0, (ys.min() - 2) * Z + y0, (ys.max() + 3) * Z + y0
                    dash = lambda k: (k // 3) % 2 == 0
                    for xq in range(bx0, bx1):
                        if dash(xq) and 0 <= xq < W:
                            for yq in (by0, by1):
                                if 0 <= yq < Hh: img[yq, xq] = EXL
                    for yq in range(by0, by1):
                        if dash(yq) and 0 <= yq < Hh:
                            for xq in (bx0, bx1):
                                if 0 <= xq < W: img[yq, xq] = EXL
            if n == 'outline' and e > .15:   # ink on a dark set: a 1px pale halo so the outline layer reads on its own
                halo = dilate(m, 1) & ~m; hb = np.zeros_like(big); hb[..., :3] = EXH; blit(img, hb, halo, x0, y0)
            blit(img, big, m, x0, y0)
            ys, xs = np.nonzero(a[..., 3] > 0)
            if len(ys): labels.append((li, n, role, rmp, y0 + int(ys.mean() * Z), x0 + (xs.max() + 1) * Z))
        # labels: one column on the right, dotted leader to each layer, marker / ramp swatches under the name
        if e > .62:
            LX = 318; placed = []
            for li, n, role, rmp, cy, xr in sorted(labels, key=lambda q: q[4]):
                ly = cy - 5
                if placed and ly < placed[-1] + 15: ly = placed[-1] + 15
                placed.append(ly)
                for xq in range(xr + 3, LX - 3):
                    if xq % 2 == 0: img[ly + 2, xq] = EXL
                text(img, LX, ly, f'{li} {n}', CREAM if role else hx('#ffe38a'), 1, shadow=INK)
                if role:
                    for k, c in enumerate(rmp): img[ly + 7:ly + 11, LX + k * 5:LX + k * 5 + 4] = c
                else:
                    text(img, LX, ly + 7, 'FIXED', hx('#aaa9b8'), 1)
        # status line
        ph = 'G' if (.34 + 9 * .012) <= t < .52 else ('A' if t < .34 else 'B')
        if t < .40 or t >= .985: status = f'RECOLOURED: {A[0]}'
        elif t < .63: status = 'MARKER GREYS F0 B4 78 3C'
        elif t < .93: status = f'RECOLOURED: {B[0]}'
        else: status = f'RECOLOURED: {A[0]}'
        img[352:400] = EXB
        title = '10-LAYER GNOME RIG'
        text(img, (W - text_w(title, 2)) // 2, 358, title, CREAM, 2, shadow=INK)
        text(img, (W - text_w(status, 1)) // 2, 378, status, hx('#ffe38a'), 1, shadow=INK)
        if status.startswith('MARKER'):
            for k, c in enumerate(G): img[388:392, W // 2 - 16 + k * 8:W // 2 - 16 + k * 8 + 6] = c
        frames.append(img); durs.append(120 if e in (0, 1) else 70)
    return save_gif(frames, os.path.join(out, 'gnome-rig-explode.gif'), durs)

# ---------------------------------------------------------------- 4) strips + layer strips + .aseprite
def strips(out):
    built = [build(P) for _, P in SPEC_FRAMES]
    os.makedirs(os.path.join(out, 'layers'), exist_ok=True)
    for n, _ in LAYERS:
        Image.fromarray(np.concatenate([b[n] for b in built], 1), 'RGBA').save(os.path.join(out, 'layers', f'{n}.png'))
    comp = np.concatenate([composite(b, PRESETS[0][1]) for b in built], 1)
    Image.fromarray(comp, 'RGBA').save(os.path.join(out, 'gnome-player-strip.png'))
    return built

ASE = os.path.join(ROOT, 'aseprite-source', 'Aseprite_1.3.18.6-x64.AppImage')
def aseprite(out):
    if not os.path.exists(ASE): return None
    lua = os.path.join(tempfile.mkdtemp(), 'rig.lua')
    names = ','.join(f'"{n}"' for n, _ in LAYERS)
    open(lua, 'w').write(f'''
local dir = app.params["dir"]
local names = {{{names}}}
local spr = Sprite(64, 80, ColorMode.RGB)
for f = 2, 6 do spr:newEmptyFrame() end
for li, n in ipairs(names) do
  local L = (li == 1) and spr.layers[1] or spr:newLayer()
  L.name = n
  local strip = Image{{ fromFile = dir .. "/layers/" .. n .. ".png" }}
  for f = 1, 6 do
    local im = Image(64, 80, ColorMode.RGB)
    im:drawImage(strip, Point(-(f - 1) * 64, 0))
    spr:newCel(L, f, im, Point(0, 0))
  end
end
local a = spr:newTag(1, 2) a.name = "idle"
local b = spr:newTag(3, 6) b.name = "walk"
for f = 1, 6 do spr.frames[f].duration = (f <= 2) and 0.5 or 0.15 end
spr:saveAs(dir .. "/gnome-player.aseprite")
''')
    env = dict(os.environ, APPIMAGE_EXTRACT_AND_RUN='1')
    for _ in range(2):
      try:
        subprocess.run([ASE, '-b', '--script-param', f'dir={os.path.abspath(out)}', '--script', lua], env=env,
                       cwd=os.path.dirname(lua), capture_output=True, timeout=300)
      except Exception:
        return None
      if os.path.exists(os.path.join(out, 'gnome-player.aseprite')): break
    p = os.path.join(out, 'gnome-player.aseprite')
    return p if os.path.exists(p) else None

if __name__ == '__main__':
    out = sys.argv[1] if len(sys.argv) > 1 else os.path.join(ROOT, 'art-creator-guide-v2', 'sprites', 'gnome')
    only = sys.argv[2].split(',') if len(sys.argv) > 2 else ['strips', 'walk', 'idle', 'explode', 'ase']
    os.makedirs(out, exist_ok=True)
    if 'strips' in only: strips(out); print('strips')
    if 'walk' in only: print(walk_gif(out))
    if 'idle' in only: print(idle_gif(out))
    if 'explode' in only: print(explode_gif(out))
    if 'ase' in only: print(aseprite(out))
