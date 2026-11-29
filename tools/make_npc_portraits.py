#!/usr/bin/env python3
"""NPC portraits (80x100) in the polished hard-pixel Hearth Pop style. Shared by all passes.
Run: python3 tools/make_npc_portraits.py art-creator-guide-v2/portraits/live
Imports the palette kit from tools/make_guide_mockups_v2.py (never edits it).
PASS 0 (draft): canvas, disc backdrop, outline, ramps, flat blocks + basic shade band, identity/silhouette.
PASS 1 (form and light): every part lit per pixel from kit normal fields (spheres, cones, tubes, pillows) snapped to
crisp bands, upper-left key, cool-violet shade/deep, warm bounce; AO rows where parts meet, contact casts (head on
collar, hat/turban on face, braids/props on cloth), glossy specular on wet noses, carapace, berries, bowl, charm;
disc-coloured rim light lower-right; the figure casts a 2-band shadow onto the backdrop disc.
PASS 2 (face, material): expression, designed noses, strands/tufts, weave, creases, stitches, jewels.
PASS 3 (backdrop, props, consistency): bevelled 62px disc (lit lip upper-left, 2px shade crescent lower-right, own-deep
outline) with a hard-band halo core behind the head and a per-villager motif ring in disc tones; the figure's cast on
the disc steps band for band through the disc palette; quirk props get contact shadows (key cast + 1px seam AO) and
emissive glints; silhouette tidy (1px notches filled, stray spurs cut) before the ink outline; one shared rim rule.
PASS 4 (final: material texture and polish): hand-placed texture as 1-tone steps on the lit form (never crossing a light
band): woven poncho with interlocked stripe joins and stray wool fibres, fleece clumps (lit top, dark underside), felt
nap, chitin pits + sheen streaks and a veined wing, shell scutes with growth rings and moss, turban dot lattice and fold
stitching, skin scales, leaf speckle, berry bloom, glaze reflex. Optional .aseprite export if Aseprite runs headless."""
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
# pass 3: the two green villagers are split by hue so they never read as one family colour (and their figures pop):
# Bracken = warm sunlit lime behind the brown carapace, Mossbead = cool pond teal behind the lime skin.
DISC = {'abuela': DUSK, 'bracken': ramp('#c6ea7c', '#7cc256', '#4e9450', '#2a5e48'),
        'mossbead': ramp('#8edcc0', '#3fa08c', '#2b7474', '#1a4652')}
MOTIF = {'abuela': 'diamond', 'bracken': 'leaf', 'mossbead': 'bead'}

SHIRT = ramp('#fff4d6', '#f2e2c4', '#cdb0b0', '#8a6a80')
WING = ramp('#f4fff0', '#cdeedd', '#8fc3b8', '#4f7f88')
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

# ====================== FACE + MATERIAL KIT (pass 2: face, expression, material detail) ======================
# Every mark is a 1-tone step on the lit form (darken in the light, lighten in the shade) or a designed pixel cluster,
# so it keeps the pass-1 lighting. Placed before render() so the rim light and casts still fall across it.
def crease(L, segs, m, lit=(1, 1), deep=1):
    """fabric fold line: a dark crease with a lit lip on the side facing the light."""
    d = Ml(*segs) & m & K.solid(L) & ~K.emissive(L)
    K.darken(L, d, deep); K.lighten(L, K.shift(d, *lit) & m & ~d & ~K.emissive(L))
    return d
def stitch(L, segs, m, col, every=2, ph=0):
    """running stitch: thread pixels on every `every`th pixel of a line (contrast thread colour)."""
    ln = Ml(*segs) & m
    sel = ln & (((PX + YY + ph) % every) == 0)
    a = L.arr(); a[sel, :3] = col; L.put(a)
def strands(L, segs, m, r):
    """hair/fur strand lines: dark in the lit tones, pale in the shadow tones (kit grain)."""
    K.grain(L, Ml(*segs) & m, r, dark=(0, 1, 2), light=(3, 4))
def tuft(L, pts, r, cast=1):
    """a fur clump: tapered tube = lit top, mid, dark underside; separated from its neighbour by a 1px cast."""
    return tube(L, pts, r, cast=cast, spec=False)[0]
def weave(L, m, r, n=4, seed=0, dark=(1, 2)):
    """twill ticks on cloth: one tone step on the lit + base bands only (keeps the shade clean at 50%)."""
    U, V = PX.astype(np.int64), YY.astype(np.int64)
    K.grain(L, m & K.p_weave(U + seed, V, n), r, dark=dark, light=())
def pxs(L, pts, c):
    for x, y in pts: L.px(x, y, c)
def jewel(L, x, y, rx, ry, r, setting=GOLD):
    """gem in a gold bezel: setting ring, glossy stone, forced 1px specular upper-left."""
    sph(L, x, y, rx + 1, ry + 1, setting, cast=1)
    m, n = sph(L, x, y, rx, ry, r, cast=0); gloss(L, m, n, r, .9)
    L.px(round(x - rx * .5), round(y - ry * .5), CREAM)
    return m

# ====================== BACKDROP + PROP KIT (pass 3) ======================
GLYPHS = {   # tiny motifs in the disc's own tones: (dx, dy, lit?)
    'diamond': [(0, -1, 1), (-1, 0, 1), (1, 0, 0), (0, 1, 0)],                      # Andean stepped diamond (hollow)
    'leaf': [(0, -1, 1), (-1, 0, 1), (0, 0, 0), (1, 0, 0), (0, 1, 0)],               # fern leaflet / plus sprig
    'bead': [(0, 0, 1), (1, 0, 0), (0, 1, 0), (1, 1, 0)],                            # moss bead (lit corner)
}
def disc_layer(r, motif=None):
    """backdrop disc on the 100px grid (pass 3): base, hard-band halo core behind the head, 1px lit lip on the
    upper-left inside the rim, 2px shade crescent lower-right, motif ring in disc tones, 1px outline in its own deep
    tone (never ink). Returns the array, disc mask, outline mask and a {colour: (far, near)} cast table."""
    a = np.zeros((K.S, K.S, 4), np.uint8); cx, cy = DISC_C[0] + OX, DISC_C[1]; R = DISC_R
    dist = lambda ox, oy: np.hypot(XX - cx + .5 - ox, YY - cy + .5 - oy)
    d = dist(0, 0) <= R
    edge = d & ~(K.shift(d, 1, 0) & K.shift(d, -1, 0) & K.shift(d, 0, 1) & K.shift(d, 0, -1))
    cres = d & ~(dist(2, 2) <= R)                       # lower-right shade crescent (2px at its widest)
    lip = d & ~(dist(-1.5, -1.5) <= R) & ~edge          # lit lip upper-left (the disc is a bevelled plaque)
    core = dist(-1, -1) <= R - 9                         # hard-band halo behind the head, nudged toward the light
    halo, lipc, mot = K.mix(r[1], r[0], .3), K.mix(r[1], r[0], .6), K.mix(r[1], r[0], .45)
    a[d] = (*r[1], 255); a[core & d] = (*halo, 255); a[cres] = (*r[2], 255); a[lip] = (*lipc, 255)
    if motif:
        for k in range(16):
            th = np.pi * 2 * k / 16 + .2
            gx, gy = cx + .5 + (R - 4.5) * np.cos(th) - .5, cy + .5 + (R - 4.5) * np.sin(th) - .5
            gx, gy = int(round(gx)), int(round(gy))
            for dx, dy, lit in GLYPHS[motif]:
                x, y = gx + dx, gy + dy
                if not d[y, x] or edge[y, x] or lip[y, x]: continue
                if cres[y, x]: c = r[1] if lit else K.mix(r[2], r[1], .5)
                else: c = lipc if lit else mot
                a[y, x] = (*c, 255)
    a[edge] = (*r[3], 255)
    deep2 = K.mix(r[2], r[3], .5)
    cast = {r[1]: (r[2], deep2), r[2]: (r[3], r[3]), halo: (r[1], r[2]), lipc: (halo, r[1]), mot: (r[1], r[2]),
            K.mix(r[2], r[1], .5): (r[2], r[3])}
    return a, d, edge, cast

def contact(L, occ, recv, steps=1):
    """prop sits on/against the body: key-light cast (1 step, 1-2px lower-right) + a 1px seam AO all round."""
    K.self_shadow(L, occ, recv, near=1, far=2, deep=steps)
    ao(L, occ, recv)
def glint(L, pts, c=CREAM):
    """emissive specular glint: 1px that ignores casts and rim tint (eyes, wet noses, glaze, gems, berries)."""
    L.emitting = True
    for x, y in pts: L.px(x, y, c)
    L.emitting = False
def tidy(L, keep=None, trim=()):
    """silhouette clean-up before the ink outline: fill 1px notches (empty px with >=3 solid 4-neighbours, copying the
    upper/left neighbour so the lit side wins), cut listed stray spurs. `keep` masks designed gaps (tuft breaks, fronds)."""
    a = L.arr(); sol = a[..., 3] > 0; e = K.emarr(L)
    nb = K.shift(sol, 1, 0).astype(int) + K.shift(sol, -1, 0) + K.shift(sol, 0, 1) + K.shift(sol, 0, -1)
    hole = ~sol & (nb >= 3) & (XX >= OX) & (XX < OX + W)
    if keep is not None: hole &= ~keep
    for y, x in zip(*np.where(hole)):
        for dx, dy in ((0, -1), (-1, 0), (1, 0), (0, 1)):
            if sol[y + dy, x + dx]:
                a[y, x] = a[y + dy, x + dx]; e[y, x] = e[y + dy, x + dx]; L.N[y, x] = L.N[y + dy, x + dx]; break
    for x, y in trim: a[y, x + OX] = 0
    L.put(a); K.emput(L, e)

# ====================== TEXTURE KIT (pass 4) ======================
# Every mark is one ramp step on whatever band the form already shows there (tone_idx), so the pass-1 bands survive;
# patterns live on the integer pixel grid (hash / lattice), never dithered across a band edge, never on emissive px.
UI, VI = PX.astype(np.int64), YY.astype(np.int64)
def tex(L, m, r, dark=(1, 2), light=(3, 4)): K.grain(L, m & ~K.emissive(L), r, dark=dark, light=light)
def speck(L, m, r, dens, seed=0, dark=(1, 2), light=(3, 4)):
    """sparse single-pixel flecks (felt nap, chitin pits, leaf speckle, horn grain)."""
    tex(L, m & (K.hsh(UI, VI, seed) < dens), r, dark, light)
def scallop(L, m, r, w=5, h=4, seed=0, keep=.65):
    """fleece clumps / scales on a jittered brick lay: a dark U under each clump, a lit 2px crest on top."""
    row = VI // h
    ux = UI + (row % 2) * (w // 2) + (K.hsh(row, row * 0, seed + 7) * w).astype(np.int64)
    cx, lx, ly = ux // w, ux % w, VI % h
    on = K.hsh(cx, row, seed) < keep
    arc = on & (((ly == h - 1) & (lx >= 1) & (lx <= w - 2)) | ((ly == h - 2) & ((lx == 0) | (lx == w - 1))))
    top = on & (ly == 0) & (lx >= 1) & (lx <= 2)
    tex(L, m & arc, r, dark=(1, 2, 3), light=())
    tex(L, m & top, r, dark=(), light=(2, 3))
def stray(L, m, dens, seed=0, d=(0, -1)):
    """stray fibres: single pixels growing 1px out of the silhouette, in the colour of the pixel they grow from."""
    a = L.arr(); sol = a[..., 3] > 0; hh = K.hsh(UI, VI, seed); e = K.emarr(L)
    for y, x in zip(*np.where(m & sol & (hh < dens) & (e != 2))):
        qx, qy = x + d[0], y + d[1]
        if 0 <= qy < K.S and 0 <= qx < K.S and not sol[qy, qx] and not sol[qy, qx - 1] and not sol[qy, qx + 1]:
            a[qy, qx] = a[y, x]; L.N[qy, qx] = L.N[y, x]; e[qy, qx] = 0; sol[qy, qx] = True
    L.put(a); K.emput(L, e)
def interlock(L, m, y0, ph=1):
    """hand-woven stripe join: every other pixel of the row above the join is pulled up from the stripe below."""
    a = L.arr(); sel = m & (VI == y0) & (UI % 2 == ph) & K.shift(m, 0, -1) & ~K.emissive(L)
    a[sel] = a[K.shift(sel, 0, 1)]; L.put(a)
def sheen(L, segs, m, r):
    """hard specular streak on a glossy plate: 1 tone up, lit side only."""
    tex(L, Ml(*segs) & m, r, dark=(), light=(1, 2))

def render(L, r, motif=None):
    """light rig + compose: disc-coloured rim on the lower-right silhouette, figure cast onto the disc, ink outline."""
    K.rim_light(L, r[0], k=.55, k2=.28)
    a, d, edge, cast = disc_layer(r, motif)
    fig = K.solid(L)
    out = K.dilate(fig, 1) & ~fig
    near = (K.shift(fig, 2, 3) | K.shift(fig, 3, 4)) & d & ~edge & ~fig & ~out
    far = (K.shift(fig, 4, 6) | K.shift(fig, 5, 7)) & d & ~edge & ~fig & ~out & ~near
    src = a.copy()
    for m, k in ((near, 1), (far, 0)):
        for c0, cc in cast.items():
            a[m & np.all(src[..., :3] == c0, -1), :3] = cc[k]
    f = L.arr(); a[fig] = f[fig]; a[out] = (*INK, 255)
    a = a[:, OX:OX + W].copy(); a[a[..., 3] > 0, 3] = 255
    return Image.fromarray(a, 'RGBA')

# ================= ABUELA QUILLA: llama elder =================
def abuela():
    L = PL()
    # ears (tall tubes behind the hat) with a concave pink inner. Pass 2: the left ear flops out (listening tilt),
    # wool tufts on the outer edge and pale inner-ear fur strands.
    ears = np.zeros((K.S, K.S), bool)
    for sx in (1, -1):
        cx = 40 + sx * 21
        flop = 2 if sx > 0 else 4.5
        m, n, s = tube(L, [(cx, 40, 4.2), (cx + sx * (.8 + flop * .3), 24, 3.6), (cx + sx * flop, 10 + (1 if sx < 0 else 0), .7)], LLAMA)
        im_, inn, _ = tubef([(cx + sx * .3, 36, 1.8), (cx + sx * (1.0 + flop * .25), 24, 1.6), (cx + sx * (flop - .2), 15, .3)])
        fld(L, im_ & m, concave(inn), EAR_IN, spec=False, rim=False)
        strands(L, [(cx + sx * .2, 34, cx + sx * (.8 + flop * .3), 25), (cx - sx * .8, 30, cx - sx * .1 + sx * flop * .3, 22)], im_ & m, EAR_IN)
        for y in (33, 27):
            tuft(L, [(cx + sx * 3.2 + sx * flop * .2, y, 1.2), (cx + sx * 5 + sx * flop * .2, y + 1.6, .4)], LLAMA)
        ears |= m
    # neck: cylinder down into the poncho, with wool strand clumps
    neck = cone(L, Mr(30, 58, 50, 84), LLAMA, tilt=.1, curve=.85, spec=False, bands=HB)[0]
    strands(L, [(33, 66, 34, 72), (46, 64, 47, 71), (37, 70, 38, 75), (43, 69, 44, 74)], neck, LLAMA)
    # poncho: flared cone, shoulders face up into the light, soft folds, stripes re-skinned band for band.
    # Pass 2: left shoulder sits 2px higher (she leans on that side), weave, fold creases, rolled collar, motifs.
    pon = Mp((8, 100), (11, 86), (23, 78), (31, 76), (49, 76), (56, 80), (68, 88), (72, 100))
    cone(L, pon, EMBER, tilt=-.22, folds=3, fold_amp=.38, curve=.8, spec=False, bands=CB)
    weave(L, pon & Mr(0, 76, 79, 85), EMBER)
    for y0, y1, rr, sft in ((86, 89, SEA, 0), (90, 91, GOLD, 0), (92, 95, PETAL, 0), (96, 97, SEA, 1), (98, 99, EMBER, 1)):
        K.overlay(L, pon & Mr(0, y0, 79, y1), EMBER, rr, sft)
    for x in range(14, 68, 4):
        tone_dots(L, [(x, 87), (x + 1, 88)], SEA, (CREAM, SHIRT[1], SHIRT[2]))
    # stepped-diamond motif woven into the pink stripe
    for x in range(12, 70, 6):
        tone_dots(L, [(x, 93), (x - 1, 94), (x + 1, 94), (x, 95)], PETAL, (GOLD[0], GOLD[1], GOLD[2]))
    for x in range(15, 70, 6):
        tone_dots(L, [(x, 94)], PETAL, (SEA[0], SEA[1], SEA[2]))
    # fold creases fall from the shoulders, the hem edge of each stripe keeps a 1px lit lip
    for seg in ([(22, 81, 17, 99)], [(29, 79, 27, 92)], [(52, 79, 55, 93)], [(60, 84, 64, 99)]):
        crease(L, seg, pon, lit=(-1, 0))
    K.lighten(L, pon & Mr(0, 90, 79, 90) & ~K.emissive(L))
    K.self_shadow(L, vis(L, neck) & Mr(0, 0, 79, 79), pon, near=2, far=3, deep=1)   # neck/head on the collar
    ao(L, neck, pon)
    # rolled collar over the neckline with gold running stitch
    col = tube(L, [(29.5, 77, 1.4), (35, 78.5, 1.6), (40, 79, 1.6), (45, 78.5, 1.6), (50.5, 77, 1.4)], EMBER, cast=1, spec=False)[0]
    stitch(L, [(30, 77, 35, 78), (35, 78, 45, 78), (45, 78, 50, 77)], col, GOLD[0], every=2)
    # braids: plaited lobes hanging over the poncho, each lobe casts on the next; pass 2: plait cross-strands
    braids = np.zeros((K.S, K.S), bool)
    for sx in (1, -1):
        bx = 40 + sx * 22
        for i, y in enumerate(range(52, 84, 4)):
            ox = (.6 if i % 2 else -.6)
            lm = sph(L, bx - .5 + ox, y + 2, 2.3, 2.7, GREY, cast=1, spec=False)[0]
            d = 1 if i % 2 else -1
            K.grain(L, Ml((round(bx + d * 1.5), y + 1, round(bx - d * .5), y + 3)) & lm, GREY, dark=(0, 1, 2), light=(3, 4))
            braids |= lm
        braids |= sph(L, bx - .5, 85, 2.2, 1.3, EMBER, cast=1, spec=False)[0]
        stitch(L, [(bx - 2, 85, bx + 1, 85)], braids, GOLD[0], every=2)
        tf = tube(L, [(bx - .5, 86, 1.6), (bx - .5 + sx * .5, 89, 1.2)], GREY, cast=1, spec=False)[0]
        strands(L, [(bx - .5, 87, bx - .5 + sx * .5, 89)], tf, GREY)
        braids |= tf
    # charm on the right braid: cord loop, gold cap, glossy turquoise bead with a lit facet
    pxs(L, [(60, 76), (61, 77)], GOLD[2])
    cm, cn = sph(L, 59.5, 81, 1.8, 2.6, SEA, cast=1); gloss(L, cm, cn, SEA)
    pxs(L, [(59, 78), (60, 78)], GOLD[0]); L.px(58, 79, CREAM); L.px(60, 83, SEA[3])
    # head: wide fluffy dome, cast onto the neck
    head = Me(40, 50, 20, 17) | (Mr(21, 40, 59, 56) & Me(40, 48, 22, 20))
    hn = sn(40, 48, 21, 19)
    fld(L, head, hn, LLAMA, cast=3, spec=False, bands=HB)
    ao(L, head, neck | ears)
    # cheek fluff tufts (small tubes, lit top, dark underside)
    for y in (45, 51, 57):
        for sx in (1, -1):
            x = 40 + sx * 20
            tuft(L, [(x - sx * 1.5, y, 1.4), (x + sx * 1.5, y + 1.5, .5)], LLAMA, cast=0)
    # jowl wool: longer clumps hanging below the cheeks onto the neck
    for sx in (1, -1):
        for k, (dx, ln) in enumerate(((15, 5), (11, 6))):
            tuft(L, [(40 + sx * dx, 60, 1.5), (40 + sx * (dx + .5), 60 + ln * .6, 1.0), (40 + sx * (dx - .5), 60 + ln, .4)], LLAMA)
    head |= K.solid(L) & Mr(17, 43, 63, 66) & ~braids & ~ears & ~neck
    strands(L, [(22, 47, 24, 50), (58, 47, 56, 50), (21, 55, 23, 57), (59, 55, 57, 57)], head, LLAMA)
    # muzzle: a raised pale dome that casts down onto the chin
    mz, mzn = sph(L, 40, 58, 10, 8, LLAMA_L, cast=1, spec=False, bands=HB)
    ao(L, mz, head)
    # chin wool tuft under the muzzle
    ct = tuft(L, [(40, 65, 2.0), (40.5, 67, 1.4), (41, 69, .5)], LLAMA_L)
    strands(L, [(40, 66, 41, 68)], ct, LLAMA_L)
    # nose: pink, wet, lit tip, underside row, nostrils; split lip runs from the nose down to the mouth
    snout_nose(L, 39.5, 55, 3.2, 2.2, EAR_IN, nostrils=((37, 56), (42, 56)), wet=True)
    pxs(L, [(40, 58), (40, 59)], LLAMA_L[3]); L.px(39, 58, LLAMA_L[2])
    # mouth: a warm closed smile, right corner lifts higher (amused), dimple, lit lower lip, whisker dots
    pxs(L, [(34, 59), (35, 60), (36, 61), (37, 61), (38, 61), (39, 60), (41, 60), (42, 61), (43, 61), (44, 61), (45, 60), (46, 59), (46, 58)],
        LLAMA_L[3])
    L.px(40, 60, LLAMA_L[3]); pxs(L, [(33, 59), (47, 57)], LLAMA_L[2])
    pxs(L, [(37, 62), (38, 62), (42, 62), (43, 62)], LLAMA_L[0])
    pxs(L, [(34, 56), (33, 58), (46, 55), (47, 56)], LLAMA_L[2])
    # eyes: locked eye + smiling lower lid (cheek pushes up), heavy upper lid line, lashes flick at the outer corner
    for ex, sx in ((31, -1), (49, 1)):
        L.eye(ex, 49, LLAMA[1])
        pxs(L, [(ex - 2, 46), (ex - 1, 46), (ex, 46), (ex + 1, 46), (ex + 2, 46)], LLAMA[3])
        pxs(L, [(ex - 3, 47), (ex + 3, 47)], LLAMA[3]); L.px(ex + sx * 4, 46, LLAMA[3])
        pxs(L, [(ex - 1, 52), (ex, 52), (ex + 1, 52)], LLAMA[2]); pxs(L, [(ex - 2, 51), (ex + 2, 51)], LLAMA[2])
        pxs(L, [(ex - 1, 53), (ex, 53), (ex + 1, 53)], LLAMA[0])
    # rosy cheeks (2px blush + 1px lit)
    for x in (24, 53):
        pxs(L, [(x, 54), (x + 1, 54), (x + 2, 54)], PETAL[1]); L.px(x + 1, 53, PETAL[0])
    # hat: lit up-facing brim with a dark lip, cone crown, red band, crown top
    brim = Me(40, 37, 21, 5) | Me(40, 38, 21, 5)
    K.hat_brim(L, 40 + OX, 37, 21, 5, HAT)
    crown = Mr(28, 18, 52, 35) & ~Me(28, 18, 3, 3) & ~Me(52, 18, 3, 3)
    cone(L, crown, HAT, tilt=-.15, curve=.8, spec=False, cast=0, bands=CB)
    sph(L, 40, 19, 11, 2.6, HAT, flat=.4, lift=-.6, spec=False, rim=False)
    crown |= Me(40, 19, 11, 2.6)
    # felt: pinched crown dent, felt nap ticks, brim edge lit lip + underside stitch
    crease(L, [(40, 17, 40, 22)], crown, lit=(-1, 0))
    stitch(L, [(22, 40, 58, 40)], brim & Mr(0, 39, 79, 41), HAT[0], every=3)
    K.overlay(L, crown & Mr(0, 28, 79, 32), HAT, EMBER)
    K.darken(L, crown & Mr(0, 32, 79, 32))
    tone_dots(L, [(x, 30) for x in range(30, 52, 4)], EMBER, GOLD)
    stitch(L, [(28, 28, 52, 28)], crown, GOLD[2], every=2, ph=1)
    ao(L, crown, brim)
    # pencil tucked in the band: hexagon facets (lit flat), ferrule, red eraser
    pm = tube(L, [(46.5, 29, 1.0), (52, 20, 1.0), (57.5, 11.5, 1.0)], GOLD, cast=1, spec=False)[0]
    K.grain(L, Ml((47, 28, 56, 13)) & pm, GOLD, dark=(), light=(2, 3))
    fe = Ml((55, 15, 57, 13)) & pm
    a = L.arr(); a[fe & K.solid(L), :3] = GREY[1]; L.put(a); L.px(56, 13, GREY[0])
    sph(L, 58.3, 10, 1.5, 1.6, EMBER, cast=1)
    K.self_shadow(L, brim | crown, head | mz | ears, near=2, far=3, deep=1)   # hat shadow on the face
    # wool fringe peeking under the brim (drawn after the hat shadow so it catches its own light)
    for x, d in ((24, -1), (40, 0), (56, 1)):
        tuft(L, [(x, 42, 1.4), (x + d * .8, 43.5, .9), (x + d * 1.2, 45, .35)], LLAMA)
    # pale wool brows under the brim: soft arch, the right one hooks up at the outer end - she is teasing
    pxs(L, [(28, 45), (29, 45), (30, 44), (31, 44), (32, 44), (33, 43)], LLAMA_L[0]); pxs(L, [(30, 45), (31, 45), (32, 45)], LLAMA_L[2])
    pxs(L, [(47, 42), (48, 43), (49, 43), (50, 43), (51, 44), (52, 44)], LLAMA_L[0]); pxs(L, [(48, 44), (49, 44), (50, 44)], LLAMA_L[2])
    # companion dog peeking from the corner: ear inners, eye glint, glossy nose, fur strands, tongue out
    db = sph(L, 69, 96, 9, 7, DOG, clip=Mr(0, 87, 79, 99), cast=0, spec=False)[0]
    strands(L, [(64, 92, 66, 95), (69, 91, 71, 94), (73, 92, 75, 95), (67, 96, 69, 99)], db, DOG)
    dog = db.copy()
    for x0, x1 in ((59.5, 58), (66, 67.5)):
        em_ = tube(L, [(x0 + (1 if x0 < 62 else -1), 88, 1.4), (x1, 84.5, .5)], DOG, spec=False)[0]
        L.px(round((x0 + x1) / 2), 87, DOG[3]); dog |= em_
    # pass 3: head redrawn as a readable 3/4 profile (snout, 2x2 eye with brow, 2x2 wet nose, tongue) + red collar
    dh, dn = sph(L, 62.5, 90, 4.8, 4.3, DOG, cast=2, spec=False)
    sm_ = sph(L, 58.6, 92, 2.6, 1.8, LLAMA_L, cast=1, spec=False, bands=HB)[0]
    dog |= dh | sm_
    K.darken(L, sm_ & ~K.shift(sm_, 0, -1))                            # dark underside of the snout
    pxs(L, [(56, 90), (57, 90), (56, 91), (57, 91)], INK)              # nose
    pxs(L, [(60, 88), (61, 88), (60, 89), (61, 89)], INK)              # eye
    pxs(L, [(59, 87), (60, 86), (61, 86), (62, 87)], DOG[3])           # brow ridge
    pxs(L, [(57, 93), (58, 93), (59, 93)], LLAMA_L[3])                 # mouth line
    pxs(L, [(58, 94), (59, 94)], PETAL[1]); L.px(58, 95, PETAL[2])     # tongue
    ao(L, dh, db)
    cl = tube(L, [(59.5, 95, 1.0), (63, 95.6, 1.1), (67.5, 95, 1.0)], EMBER, cast=1, spec=False)[0]
    tg, tgn = sph(L, 62.5, 97.4, 1.2, 1.2, GOLD, cast=1); dog |= cl | tg
    # pass 3: the dog sits against the poncho: contact shadow onto the poncho and braids, glints are emissive
    contact(L, dog, (pon | braids) & ~dog)
    # ---- pass 4: wool, fleece, felt ----
    ponv = pon & ~braids & ~dog & ~col & ~neck
    for y0 in (85, 95): interlock(L, ponv, y0)                      # woven stripe joins
    speck(L, ponv & Mr(0, 76, 79, 85), EMBER, .06, 3, dark=(), light=(2, 3))     # lit fuzz fibres on the red wool
    stray(L, pon & Mr(0, 76, 79, 92), .2, 5)                                    # stray wool on the shoulder line
    eyes_keep = Mr(25, 42, 37, 55) | Mr(43, 41, 55, 55)
    scallop(L, head & ~eyes_keep & ~mz, LLAMA, 5, 4, seed=1, keep=.5)           # fleece clumps on the head
    scallop(L, neck & Mr(0, 66, 79, 76), LLAMA, 5, 4, seed=2, keep=.6)          # and down the neck
    speck(L, ears, LLAMA, .07, 4, dark=(1, 2), light=())                        # short ear fur
    speck(L, mz & ~Mr(33, 53, 47, 63), LLAMA_L, .08, 6, dark=(1, 2), light=())  # velvet muzzle
    speck(L, crown | brim, HAT, .05, 8, dark=(1, 2), light=(3,))                # felt nap
    stray(L, crown & Mr(30, 0, 50, 20), .12, 9)
    speck(L, dog, DOG, .12, 10, dark=(1, 2), light=())
    glint(L, [(60, 88)]); glint(L, [(56, 90)], GREY[0]); glint(L, [(62, 97)])   # eye, wet nose, collar tag
    glint(L, [(58, 79)]); glint(L, [(58, 10)], CREAM)          # turquoise charm, eraser
    tidy(L, keep=Mr(0, 0, 79, 14) | Mr(12, 30, 22, 70) | Mr(52, 30, 68, 70) | Mr(24, 60, 28, 68), trim=[(29, 19)])
    return render(L, DISC['abuela'], MOTIF['abuela'])

# ================= BRACKEN SPURWING: beetle =================
def bracken():
    L = PL()
    # antennae: segmented (a darker ring every 3px with a lit bead above it), clubbed tips with a segment line.
    # Pass 2: the left antenna bends back (attention), the right one perks forward.
    for sx in (1, -1):
        x0 = 40 + sx * 12
        bend = 0 if sx > 0 else 1.5
        am_ = tube(L, [(x0, 34, 1.0), (x0 + sx * (2.5 + bend), 22, .9), (x0 + sx * (6 + bend), 13 + bend * .7, .8)], BEETLE, spec=False)[0]
        seg = am_ & ((YY.astype(int) % 3) == 0) & (YY < 32)
        K.darken(L, seg); K.lighten(L, K.shift(seg, 0, -1) & am_ & ~seg)
        tx_, ty_ = x0 + sx * (7 + bend), 11 + bend * .7
        tm, tn = sph(L, tx_, ty_, 2.6, 2.6, BEETLE, cast=1); gloss(L, tm, tn, BEETLE, .9)
        K.darken(L, Ml((round(tx_) - 2, round(ty_) + 1, round(tx_) + 2, round(ty_) + 1)) & tm)
    # pass 4: a folded hind wing peeks up behind the left shoulder: pale membrane, dark veins, a lit corner per cell
    wg = Mp((16, 88), (11, 80), (10, 72), (11, 68), (13, 67), (16, 70), (19, 78), (21, 86))
    pillow(L, wg, WING, R=3, spec=False)
    veins = Ml((18, 86, 13, 69), (12, 79, 15, 78), (15, 78, 19, 80), (11, 74, 14, 73), (14, 73, 17, 75)) & wg
    K.darken(L, veins, 1); K.lighten(L, K.shift(veins, 1, 1) & wg & ~veins)
    neck = cone(L, Mr(30, 64, 50, 84), BEETLE, spec=False)[0]
    # neck segment rings
    for y in (68, 72): crease(L, [(31, y, 49, y)], neck, lit=(0, 1))
    # vest: right shoulder raised 2px (he hefts the fern on that side)
    sho = Mp((4, 100), (6, 90), (16, 82), (30, 76), (50, 76), (64, 80), (74, 88), (76, 100))
    cone(L, sho, EMBER, tilt=.05, folds=3, fold_amp=.42, curve=.8, spec=False, bands=dict(CB, hi=.72))
    weave(L, sho, EMBER, n=4, seed=1, dark=(1,))
    vee = Mp((33, 76), (47, 76), (40, 92))
    pillow(L, vee, SHIRT, R=2, spec=False, rim=False)
    # shirt: a placket line down the middle and tiny collar points
    crease(L, [(40, 80, 40, 91)], vee, lit=(-1, 0))
    K.self_shadow(L, Mp((33, 76), (47, 76), (40, 80)) & ~vee | (sho & Mr(0, 76, 79, 77)), vee, near=1, far=2, deep=1)
    for pts in (((34, 76), (39, 76), (37, 80)), ((41, 76), (46, 76), (43, 80))):
        pillow(L, Mp(*pts), SHIRT, R=1.5, spec=False, rim=False, cast=1)
    lap = Mp((32, 76), (35, 76), (40, 87), (39, 88))
    fld(L, lap, sn(30, 80, 12, 14), EMBER, cast=1, spec=False)
    lap2 = Mp((48, 76), (45, 76), (40, 87), (41, 88))
    fld(L, lap2, sn(30, 80, 12, 14), EMBER, cast=1, spec=False)
    # lapel edge stitching, pocket with a flap, fold creases from the armpits, shoulder seams with stitches
    stitch(L, [(33, 77, 39, 87)], lap, GOLD[0], every=2)
    stitch(L, [(47, 77, 41, 87)], lap2, GOLD[0], every=2)
    pillow(L, Mr(18, 88, 25, 90), EMBER, R=1.2, spec=False, cast=1)
    crease(L, [(18, 94, 25, 94)], sho, lit=(0, -1)); crease(L, [(18, 91, 18, 94)], sho, lit=(1, 0))
    stitch(L, [(19, 92, 24, 92)], sho, GOLD[1], every=2)
    for seg in ([(14, 86, 12, 99)], [(27, 84, 29, 99)], [(54, 84, 52, 99)], [(66, 86, 68, 99)]):
        crease(L, seg, sho, lit=(-1, 0))
    for seg in ([(17, 82, 30, 77)], [(50, 77, 63, 81)]):
        stitch(L, seg, sho, EMBER[0], every=2)
    for y in (90, 95):
        bm, bn = sph(L, 40.5, y + .5, 1.3, 1.3, GOLD, cast=1)
        L.px(40, y, CREAM); L.px(41, y + 1, GOLD[3])
    K.self_shadow(L, vis(L, neck) & Mr(0, 0, 79, 76), sho | vee, near=2, far=3, deep=1)
    ao(L, neck, sho | vee)
    for x, y in ((10, 94), (70, 92)):
        am, an = sph(L, x, y, 6, 5, BEETLE, cast=2); gloss(L, am, an, BEETLE, .93)
        K.darken(L, Ml((x - 5, y + 1, x - 1, y + 3), (x - 1, y + 3, x + 5, y + 1)) & am)   # shoulder-plate seam
        ao(L, am, sho)
    # head: glossy carapace, cast onto the neck/collar
    head, hn = sph(L, 40, 48, 21, 21, BEETLE, cast=3, bands=dict(HB, base=-.14, shade=-.42))
    gloss(L, head, hn, BEETLE, .9)
    ao(L, head, neck | sho)
    # carapace: frontal plate seam (dark groove + lit lip), pits on the dome, a sheen streak
    crease(L, [(40, 28, 40, 36)], head, lit=(-1, 0))
    for x, y in ((31, 31), (35, 29), (46, 30), (50, 33), (27, 35)):
        K.thumbprint(L, x + OX, y, BEETLE, head)
    # headband: sits proud of the shell (bigger sphere normals), 1px cast under it; knot + tails on the right
    band = Mr(19, 36, 61, 42) & head
    fld(L, band, sn(40, 48, 22.5, 22.5), DUSK, cast=1, spec=False)
    stitch(L, [(20, 36, 60, 36)], band, DUSK[0], every=2)
    for seg in ([(48, 36, 52, 42)], [(55, 36, 58, 42)]):
        crease(L, seg, band, lit=(-1, 0))
    t1 = tube(L, [(61, 41, 1.6), (64, 46, 1.4), (66, 52, .6)], DUSK, cast=1, spec=False)[0]
    t2 = tube(L, [(61, 39, 1.5), (64, 37, 1.3), (67, 36, .6)], DUSK, cast=1, spec=False)[0]
    crease(L, [(62, 43, 64, 48)], t1, lit=(-1, 0))
    kn = sph(L, 61.5, 40, 2.6, 2.6, DUSK, cast=1, spec=False)[0]
    pxs(L, [(61, 40), (62, 41)], DUSK[3]); L.px(60, 39, DUSK[0])
    K.self_shadow(L, band, head & ~band, near=1, far=2, deep=1)
    # compound eyes: a glossy dark bezel of facets round each locked eye
    for ex in (31, 49):
        ring = Me(ex, 50, 4, 4) & ~Me(ex, 50, 2.6, 2.6) & head
        a = L.arr(); a[ring & K.solid(L), :3] = BEETLE[3]; L.put(a)
        fac = ring & (((PX + YY) % 2) == 0)
        a = L.arr(); a[fac, :3] = BEETLE[2]; L.put(a)
        hi = ring & (PX <= ex - 1) & (YY <= 49)
        a = L.arr(); a[hi & fac, :3] = BEETLE_L[1]; L.put(a)
        L.eye(ex, 50, BEETLE[1])
    # brows: chunky ridge brows - left flat and focused, right cocked up (mischief)
    K.brow(L, 31, 45, -1, BEETLE[3], tilt=1, w=5, thick=2, lit=BEETLE_L[1])
    K.brow(L, 49, 44, 1, BEETLE[3], tilt=-1, w=5, thick=2, lit=BEETLE_L[1])
    for x in (23, 55): pxs(L, [(x, 56), (x + 1, 56), (x + 2, 56)], PETAL[1]); L.px(x + 1, 55, PETAL[0])
    # nose: lit wet tip, underside row, nostrils
    snout_nose(L, 40, 55, 4.2, 3.2, BEETLE_L, cast=2, nostrils=((38, 57), (42, 57)), wet=True)
    # mouth: open lopsided grin, buck tooth, tongue, lit lower lip; right corner hooks up with a dimple
    mo = [(33, 60), (34, 61), (35, 62), (36, 62), (37, 63), (38, 63), (39, 63), (40, 63), (41, 63), (42, 63), (43, 62), (44, 62), (45, 61), (46, 60), (47, 59)]
    pxs(L, mo, INK)
    pxs(L, [(x, 62) for x in range(37, 43)], INK)
    pxs(L, [(x, 61) for x in range(35, 46)], INK)
    pxs(L, [(39, 61), (40, 61)], CREAM); L.px(40, 62, SHIRT[2]); L.px(39, 62, CREAM)
    pxs(L, [(42, 62), (43, 61), (44, 61)], PETAL[1])
    pxs(L, [(38, 64), (39, 64), (40, 64), (41, 64)], BEETLE_L[1]); L.px(48, 59, BEETLE[3])
    # mandibles: hooked, lit along the top edge, ink tips
    for sx in (1, -1):
        mm = tube(L, [(40 + sx * 14.5, 54, 1.2), (40 + sx * 14, 59, 1.1), (40 + sx * 11.5, 63, .8), (40 + sx * 9.5, 64, .4)], BEETLE_L, cast=1, spec=False)[0]
        L.px(40 + sx * 10, 64, BEETLE[3]); K.darken(L, Ml((40 + sx * 15, 57, 40 + sx * 14, 60)) & mm)
    # fern frond: stem tube, paired leaflets (each casts on the one below) with a midrib, fiddlehead curl
    body = K.solid(L).copy()
    stem = tube(L, [(66, 30, .8), (65, 64, .8), (65.5, 99, .9)], FERN, spec=False)[0]
    for k, y in enumerate(range(34, 96, 4)):
        ln = max(4, 12 - abs(k - 4))
        lf = tube(L, [(65.5, y, 1.1), (65.5 + ln * .55, y + ln * .2, 1.0), (65.5 + ln, y + ln * .38, .4)], FERN, cast=1, spec=False)[0]
        K.grain(L, Ml((66, y, round(65.5 + ln * .8), round(y + ln * .3))) & lf, FERN, dark=(0, 1, 2), light=(3, 4))
        l2 = max(2, ln - 5)
        tube(L, [(64.5, y + 1, 1.0), (64.5 - l2 * .6, y + 1 + l2 * .25, .8), (64.5 - l2, y + 1 + l2 * .45, .4)], FERN, cast=1, spec=False)
    fm, fn = sph(L, 66, 28, 3.2, 3.2, FERN, cast=1)
    L.px(66, 28, FERN[3]); L.px(67, 28, FERN[3]); L.px(67, 27, FERN[2]); L.px(65, 29, FERN[3])
    # pass 3: the frond stands in front of the head/vest: contact shadow (key cast + seam AO) onto the body behind it
    fern = K.solid(L) & ~body | stem | fm
    contact(L, fern, body & ~fern)
    # three-claw hand gripping the stem, knuckle highlights
    hm = np.zeros((K.S, K.S), bool)
    for i, y in enumerate((80, 82.5, 85)):
        hm |= tube(L, [(61.5, y, 1.3), (65, y - .3, 1.2), (67.5, y + .4, .8)], BEETLE, cast=1, spec=False)[0]
    hm |= sph(L, 60, 83, 2.6, 3.2, BEETLE, cast=1)[0]
    for y in (81, 84): K.darken(L, Ml((62, y, 67, y)) & hm, 2)
    for y in (80, 82, 85): L.px(64, y - 1, BEETLE_L[1])
    pxs(L, [(68, 80), (68, 83), (68, 85)], BEETLE[3])
    contact(L, hm, fern & ~hm)
    # ---- pass 4: chitin, cloth ----
    speck(L, head & ~Me(40, 55, 15, 11) & ~band, BEETLE, .07, 1, dark=(1, 2), light=())    # carapace pits
    sheen(L, [(44, 29, 49, 31), (25, 44, 23, 49)], head & ~band, BEETLE)                   # plate sheen streaks
    sheen(L, [(33, 65, 33, 67), (33, 69, 33, 71), (33, 73, 33, 75)], neck, BEETLE)          # one glint per neck ring
    for x, y in ((10, 94), (70, 92)):
        pm_ = Me(x, y, 6, 5)
        speck(L, pm_, BEETLE, .1, 2, dark=(1, 2), light=())
        sheen(L, [(x - 3, y - 3, x, y - 4)], pm_, BEETLE)
    speck(L, band, DUSK, .06, 2, dark=(1, 2), light=())                                         # headband cloth
    # emissive glints: antenna clubs, wet nose, carapace sheen, fiddlehead dew, buttons
    for sx in (1, -1):
        bend = 0 if sx > 0 else 1.5
        glint(L, [(round(40 + sx * 12 + sx * (7 + bend) - 1), round(11 + bend * .7 - 1))])
    glint(L, [(38, 53), (31, 33), (65, 26)]); glint(L, [(40, 90), (40, 95)])
    tidy(L, keep=Mr(56, 30, 79, 99))
    return render(L, DISC['bracken'], MOTIF['bracken'])

# ================= AUNTIE MOSSBEAD: tortoise =================
def mossbead():
    L = PL()
    # shell dome behind the shoulders with a scute ring. Pass 2: scute grooves with a lit lip, growth rings inset
    # inside every scute, notched marginal scutes along the rim.
    shell, shn = sph(L, 40, 100, 37, 22, SHELL, spec=False)
    ring = Me(40, 100, 27, 14); K.darken(L, ring & ~K.shift(ring, 1, 1) | ring & ~K.shift(ring, -1, -1))
    for x in (18, 62): crease(L, [(x, 82, x + (4 if x < 40 else -4), 99)], shell & ~ring, lit=(1 if x < 40 else -1, 0))
    marg = shell & ~Me(40, 100, 34, 19)
    for x in range(6, 76, 5): K.darken(L, Ml((x, 76, x + 1, 99)) & marg)
    K.lighten(L, marg & ~K.shift(shell, 0, 1) & ~K.emissive(L))
    for gr in (Me(40, 100, 31, 17) & ~Me(40, 100, 30, 16),):
        K.grain(L, gr & shell & ~ring, SHELL, dark=(1, 2), light=(3, 4))
    # bushes (clumps of leafy balls), fruit (glossy), mushrooms (cap over a stem)
    for x, y in [(8, 83), (70, 82), (16, 78), (62, 78)]:
        for dx, dy, rr in ((-2, 1, 3.2), (2, 1, 3.2), (0, -1, 3.4)):
            bm_ = sph(L, x + dx, y + dy, rr, rr * .9, GRASS, cast=1, spec=False)[0]
            K.darken(L, Ml((x + dx - 1, y + dy, x + dx + 1, y + dy - 1)) & bm_)   # leaf notch
    for x, y, rr in [(14, 83, BERRY), (25, 86, ORANGE), (56, 86, BERRY), (66, 83, ORANGE)]:
        m, n = sph(L, x, y, 2.2, 2.2, rr, cast=1); gloss(L, m, n, rr, .93)
        L.px(x, y - 2, GRASS[3])
    for x, y in [(8, 91), (71, 90)]:
        cone(L, Mr(x - 1, y, x + 1, y + 5), STEM, spec=False, cast=1)
        sph(L, x, y, 4.2, 3, SHROOM, clip=YY <= y + 1, cast=2)
        for qx in (-2, 1): L.px(x + qx, y - 1, CREAM)
        pxs(L, [(x - 2, y + 1), (x, y + 1), (x + 2, y + 1)], SHROOM[3])    # gills under the cap
    # body/neck cylinder with neck folds and a pale collar. Pass 2: curved wrinkle folds with a lit lip,
    # small neck scales on the shaded side.
    body = cone(L, Mr(24, 64, 56, 86), TORT, curve=.85, spec=False, bands=HB)[0]
    for y in (70, 74, 78):
        crease(L, [(27, y + 1, 33, y), (33, y, 47, y), (47, y, 53, y + 1)], body, lit=(0, 1))
    sc = body & Mr(45, 65, 55, 79) & (K.p_weave(PX.astype(np.int64), YY.astype(np.int64), 4))
    K.grain(L, sc, TORT, dark=(1, 2), light=(3, 4))
    K.overlay(L, body & Mr(26, 80, 54, 84), TORT, TORT_L)
    K.darken(L, body & Mr(26, 84, 54, 84))
    for x in range(28, 54, 3): K.darken(L, Ml((x, 81, x, 83)) & body)            # belly plate grooves
    ao(L, body, shell)
    # plastron plates in front (pillowed) with an inset growth line
    for x0 in (22, 34, 46):
        pm = pillow(L, Mr(x0, 88, x0 + 9, 99), SHELL_P, R=2.5, spec=False, cast=1)
        g = Mr(x0 + 2, 90, x0 + 7, 99) & ~Mr(x0 + 3, 91, x0 + 6, 99)
        K.grain(L, g & pm, SHELL_P, dark=(0, 1, 2), light=(3, 4))
    # head: big rounded dome, cast onto the neck; slight tilt: the head sits 1px lower on the right
    head, hn = sph(L, 40, 52, 22, 17, TORT, cast=3, spec=False, bands=HB)
    ao(L, head, body)
    # jowl scales: little scute cells on the cheeks, grooves stay one tone darker
    jw = head & (Me(25, 60, 6, 5) | Me(55, 60, 6, 5))
    K.grain(L, jw & K.p_weave(PX.astype(np.int64), YY.astype(np.int64), 4), TORT, dark=(1, 2), light=(3, 4))
    for x, y in [(35, 45), (45, 45), (27, 52), (56, 50)]:
        tone_dots(L, [(x, y)], TORT, (TORT[1], TORT[2], TORT[3]))
    # eyes: wise elder - heavy hooded upper lid, under-eye bag, crow's-feet creases, soft brow ridges
    for ex, ey, sx in ((30, 51, -1), (50, 52, 1)):
        L.eye(ex, ey, TORT[1])
        pxs(L, [(ex - 2, ey - 3), (ex - 1, ey - 3), (ex, ey - 3), (ex + 1, ey - 3), (ex + 2, ey - 3)], TORT[3])
        pxs(L, [(ex - 3, ey - 2), (ex + 3, ey - 2)], TORT[3])
        pxs(L, [(ex - 1, ey + 3), (ex, ey + 3), (ex + 1, ey + 3)], TORT[2]); pxs(L, [(ex - 1, ey + 4), (ex, ey + 4)], TORT[0])
        pxs(L, [(ex + sx * 4, ey), (ex + sx * 5, ey + 1), (ex + sx * 4, ey + 2), (ex + sx * 5, ey + 3)], TORT[2])
    for x, y in ((22, 57), (55, 58)): pxs(L, [(x, y), (x + 1, y), (x + 2, y)], PETAL[1]); L.px(x + 1, y - 1, PETAL[0])
    # beak: hooked, pillowed with a wet lit tip, underside shadow; a centre ridge, the hook overbite, nostrils
    beak = Mp((35, 54), (45, 54), (43, 62), (40, 64), (37, 62))
    pn, qn = K.pillow_n(beak, 3.), sn(40, 57, 7, 8)
    bn = tuple((pn[i] + qn[i]) for i in range(3)); l = np.sqrt(bn[0] ** 2 + bn[1] ** 2 + bn[2] ** 2); bn = tuple(c / l for c in bn)
    fld(L, beak, bn, BEAK, cast=2)
    gloss(L, beak, bn, BEAK, .93)
    K.darken(L, beak & ~K.shift(beak, 0, -1))
    K.lighten(L, Ml((39, 55, 39, 61)) & beak & ~K.emissive(L))
    crease(L, [(41, 56, 41, 61)], beak, lit=(1, 0))
    pxs(L, [(38, 56), (42, 56)], BEAK[3])
    pxs(L, [(40, 64), (40, 65)], BEAK[3]); L.px(39, 64, BEAK[2])
    # mouth line runs back from the beak into a gentle smile with lifted, creased corners
    pxs(L, [(36, 62), (35, 63), (34, 63), (33, 63), (32, 62), (31, 61)], TORT[3])
    pxs(L, [(44, 62), (45, 63), (46, 63), (47, 63), (48, 62), (49, 61), (50, 60)], TORT[3])
    pxs(L, [(31, 62), (49, 62), (33, 64), (34, 64), (46, 64), (47, 64)], TORT[0])
    pxs(L, [(37, 66), (38, 66), (39, 67), (40, 67), (41, 67), (42, 66), (43, 66)], TORT[2])   # chin fold
    # turban: three wraps, each casting onto the one below, fold lines, gold studs, orange trim
    wrap = Me(40, 38, 24, 8) & (YY <= 43)
    fld(L, wrap, sn(40, 40, 25, 10), DUSK, cast=2, spec=False)
    mid = Me(40, 28, 13, 9) & (YY <= 38)
    fld(L, mid, sn(40, 29, 14, 10), DUSK, cast=2, spec=False)
    bun, bunn = sph(L, 40, 21, 6, 4, DUSK, cast=1, spec=False)
    turb = wrap | mid | bun
    K.darken(L, Ml((31, 40, 52, 27)) & turb)
    K.lighten(L, Ml((31, 39, 51, 27)) & turb & ~Ml((31, 40, 52, 27)))
    for seg in ([(18, 38, 27, 34)], [(56, 41, 63, 37)], [(33, 34, 38, 23)], [(46, 33, 50, 25)], [(37, 20, 43, 23)]):
        crease(L, seg, turb, lit=(-1, -1))
    tone_dots(L, [(21, 39), (27, 41), (33, 42), (40, 42), (47, 42), (53, 41), (59, 39), (29, 35), (36, 36), (44, 36), (51, 35),
                  (32, 29), (40, 30), (48, 29), (36, 24), (44, 24), (40, 20)], DUSK, GOLD)
    trim = Mr(16, 43, 64, 44) & Me(40, 44, 25, 6)
    fld(L, trim, sn(40, 46, 26, 12), ORANGE, cast=1, spec=False)
    stitch(L, [(16, 43, 64, 43)], trim, GOLD[0], every=2)
    K.self_shadow(L, turb | trim, head, near=2, far=3, deep=1)
    # soft brow ridges drawn over the turban's cast so the worried-kind arch stays readable
    for ex, ey, sx in ((30, 51, -1), (50, 52, 1)):
        K.brow(L, ex, ey - 5, sx, TORT[3], tilt=-1, w=5, thick=2, lit=TORT[1])
    # brooch: a berry-red gem in a gold bezel pinned where the wraps cross
    jewel(L, 47.5, 37.5, 1.6, 1.6, EMBER)
    for x, y in ((47, 34), (51, 37), (44, 38), (48, 41)): L.px(x, y, GOLD[1])
    # berry sprig on the bun: leaves with a midrib, berries with a calyx dot
    l1 = tube(L, [(36, 13, .4), (38.5, 15, 1.2), (40, 16, .8)], GRASS, cast=1, spec=False)[0]
    l2 = tube(L, [(44.5, 13, .4), (41.5, 15, 1.2), (40, 16, .8)], GRASS, cast=1, spec=False)[0]
    K.grain(L, Ml((37, 14, 39, 15), (43, 14, 41, 15)) & (l1 | l2), GRASS, dark=(0, 1, 2), light=(3, 4))
    bm, bnn = sph(L, 40, 13.5, 2.2, 2.2, BERRY, cast=1); gloss(L, bm, bnn, BERRY, .93)
    L.px(40, 11, GRASS[3])
    # bowl of berries in her hands: glazed bowl, lit rim, painted glaze band, berry pile with calyx dots
    hands = sph(L, 24, 94, 4, 3, TORT, cast=1, spec=False)[0]
    pxs(L, [(21, 96), (23, 97), (25, 97)], TORT_L[0])                       # claws
    behind = K.solid(L).copy()
    bowl, bwn = sph(L, 62, 92, 11, 8, BOWL, clip=YY >= 91, lift=.1, cast=2)
    gloss(L, bowl, bwn, BOWL, .9)
    tone_dots(L, [(x, 95 + (x % 2)) for x in range(53, 72, 2)], BOWL, (CREAM, SHIRT[1], SHIRT[2]))
    tube(L, [(51.5, 91, 1.0), (72.5, 91, 1.0)], BOWL, spec=False)
    for x, y in [(55, 88), (59, 87), (63, 88), (67, 87), (70, 89), (57, 90), (65, 90), (61, 85)]:
        m, n = sph(L, x, y, 2, 2, BERRY, cast=1); gloss(L, m, n, BERRY, .95)
        L.px(x + 1, y - 1, BERRY[3])
    lf = tube(L, [(63, 84, .4), (65, 83, 1.1), (68, 83.5, .4)], GRASS, cast=1, spec=False)[0]
    # pass 3: bowl + berry pile sit on the plastron/shell: contact shadow, glaze and berry glints are emissive
    pile = K.solid(L) & ~behind
    contact(L, pile, behind & ~pile)
    hands |= sph(L, 52, 96, 3, 3, TORT, cast=1, spec=False)[0]
    pxs(L, [(50, 94), (50, 96)], TORT_L[0])
    # ---- pass 4: shell, scales, turban cloth, leaves, bloom ----
    shv = shell & ~body
    speck(L, shv, SHELL, .1, 1, dark=(1, 2), light=(3,))                                   # horn growth flecks
    for mx, my, rx in ((20, 87, 3.4), (4, 96, 3), (60, 95, 2.5), (76, 96, 3)):            # moss on the up-facing scutes
        K.overlay(L, (Me(mx, my, rx, 1.6) | Me(mx + 1, my + 1, rx - 1, 1.2)) & shv & ~K.emissive(L), SHELL, MOSS)
    for x0 in (22, 34, 46):
        speck(L, Mr(x0, 88, x0 + 9, 99), SHELL_P, .06, 2, dark=(1, 2), light=())
    scallop(L, head & ~Mr(25, 44, 55, 68) & ~jw, TORT, 4, 3, seed=3, keep=.5)   # skin scales
    lat = turb & (VI % 3 == 0) & ((UI + (VI // 3) * 2) % 6 == 0)                           # printed dot lattice
    tex(L, lat, DUSK, dark=(), light=(1, 2, 3, 4))
    for seg in ([(32, 38, 51, 26)], [(19, 37, 27, 33)]):                                    # fold stitching
        st = Ml(*seg) & turb & ((UI + VI) % 2 == 0)
        tex(L, st, DUSK, dark=(), light=(2, 3, 4))
    for bx_, by_ in [(8, 83), (70, 82), (16, 78), (62, 78)]:
        speck(L, Me(bx_, by_, 7, 5), GRASS, .14, 4, dark=(1,), light=(3,))                 # leaf speckle
    for x, y in [(55, 88), (59, 87), (63, 88), (67, 87), (70, 89), (57, 90), (65, 90), (61, 85), (14, 83), (56, 86)]:
        tex(L, Mr(x + 1, y + 1, x + 1, y + 1), BERRY, dark=(), light=(3, 4))               # berry bloom (cool reflex)
    tex(L, Ml((66, 97, 70, 94)) & bowl, BOWL, dark=(), light=(3, 4))                       # glaze reflex lower-right
    tex(L, Ml((38, 59, 42, 59)) & beak, BEAK, dark=(1, 2), light=())                       # keratin growth line
    glint(L, [(54, 92), (55, 92)]); glint(L, [(54, 87), (58, 86), (60, 84), (66, 86), (39, 12)])
    tidy(L, keep=Mr(43, 10, 47, 16))
    return render(L, DISC['mossbead'], MOTIF['mossbead'])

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
