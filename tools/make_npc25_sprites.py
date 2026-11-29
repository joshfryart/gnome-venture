#!/usr/bin/env python3
"""2.5D NPC world sprites for the three portrait NPCs: Abuela Quilla (llama), Bracken Spurwing (beetle),
Auntie Mossbead (tortoise).  Hearth Pop v3 section 5.3: 3/4 top-down, cell 64x80, feet baseline y=70, figure ~48-50 px,
head ~55 %, 28x8 two-tone stone ground shadow, 1 px warm-ink outline, 2x3 pill eyes with a glint.

Builds on the kit (tools/make_guide_mockups_v2.py) and on helpers from tools/make_npc_sprite_mockups.py (both imported,
never edited).  Keys: idle 2 (1 px breathe), walk 4 (front foot drops 2 px, back foot lifts, body 1 px, arms swing 2 px).
The GIFs add eased in-betweens: idle loop 48 frames (2 keys eased), walk loop 32 frames = 2 cycles x 16 (the 4 keys + 3 eased
in-betweens per key gap).  Strips / .aseprite hold only the 6 key frames.

Scenes are 96x96 native (x4 nearest = 384): soft backdrop, grass, cobble patch, props, the NPC with its stone shadow.
Badges: tools/circle_fade_gifs.py <in> <out> 4 .72 (dithered circular fade, transparent outside).

Pass 1 (form + light): every part goes through vol() - per-pixel normals snapped to 6 tones (spec / hi / base /
shade at the terminator / deep core / warm ground bounce), matte vs glossy spec, normals tipped to the 3/4 camera,
contact casts, quantised self-shadows (hat on face, head on body, garden on shell), sky rim, plus ground_cast(): the
figure's own down-right cast shadow on the scene ground under the stone contact shadow. Lineup GIF: shared palette +
lossless frame deltas.

Pass 2 (detail, face, material, motion): faces re-planned to read at 64 px (eyes clear of hat / band / turban shadow,
tiny brows, lit nose / snout / beak tips, flat light face plates so no beard-like core band; Bracken keeps a soft closed
smile, no teeth); 3 chunky fingers / claws via fingers(); materials: fleece curls, poncho twill + tassel fringe, chitin
plate seams + elbow rings + dome sheen + wing-bud veins, moss on the scute seams + worn nicks, glaze speckle and an
incised band on the bowl, berry bloom; Abuela's dog redrawn as a readable trotting dog that follows ~.12 loop behind
her step (own hop, diagonal leg pairs, floppy ear + tail drag, pants and looks up in the idle, own stone shadow).
Motion: squash() adds walk squash / stretch on the in-betweens only (keys unchanged), drag on pencil, fringe,
antenna tips (two lag orders), wing buds, sprig, fruit and bowl berries (each later than its parent).

Pass 3 (scene, consistency, badges): one scene recipe for the family, themed per NPC - 4 hard sky bands, far layer
(highland peaks / pine line / orchard crowns) at 55 % haze, mid hedge at 30 %, a static kit-lit set piece on the back
bank (ichu tussocks + apacheta cairn / mossy log + fern clump / berry bush + mushrooms), and a true perspective ground
plane (cobble lane + grass sampled in world space, hard perspective LOD bands, 3 hard depth-fog bands). On the walk the
ground recedes toward the horizon (pass 0-2 scrolled it the wrong way), 1 px/frame under the feet, faster in front,
sub-pixel at the back (parallax by depth); world-anchored themed ground details shrink through 3 LOD sizes as they
recede; light motes drift and twinkle. 32 walk frames = exactly one 8-unit world period -> seamless loop.

Run: python3 tools/make_npc25_sprites.py OUTDIR [SHEETDIR]
"""
import math, os, sys, subprocess, shutil
import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import make_guide_mockups_v2 as K
from make_guide_mockups_v2 import (Layer, S, INK, CREAM, hx, ramp, EMBER, GOLD, MOSS, SEA, DUSK, PETAL, WOOD, STONE,
                                   shaded_sphere, shaded_tube, shaded_cone, mask_ell, mask_poly, shift, darken, lighten,
                                   overlay, grain, lc, hsh, edge_dist, keys, lid, h2, fr, tri, TAU, XX, YY, mask_lines,
                                   tones, cone_n, sphere_n, emarr, emput)
import make_npc_sprite_mockups as M
from make_npc_sprite_mockups import (rig, feet, limb, pill_eye, nose_tip, cheek, smile, fur_marks, fuzz_edge, light_rig,
                                     shaded_cylinder_h, pad_disc, post, cell, shadow_mask, cobble, grass, backdrop,
                                     put_sprite, save_gif, export_aseprite, idle_ms, walk_ms, IDLE_KEYS, WALK_KEYS,
                                     SHA, SHB, MORTAR, GLASS, CX, FY, OX, OY, CW, CH)

N_IDLE, N_WALK = 48, 32
M.N_IDLE, M.N_WALK = N_IDLE, N_WALK

# ------------------------- ramps (portrait palettes) -------------------------
LLAMA = ramp('#f2d8ae', '#cfa67c', '#9a6e5c', '#5c3c4a')       # tan fur
LMUZ = ramp('#fff6e4', '#f2e0c4', '#cbaa98', '#7e6670')        # cream muzzle
EARP = ramp('#ffe0e4', '#f5b0bc', '#c8788c', '#7d4060')       # inner ear pink
HATB = ramp('#c09064', '#82563a', '#5a3830', '#36202c')        # bowler brown
GREY = ramp('#d8d4e6', '#a6a4bc', '#767498', '#44446a')        # grey braids
BLUEP = ramp('#c4ecfa', '#72c4ec', '#4088c2', '#2a4a7c')       # blue charm / bowl
CREAMR = ramp('#fffbea', '#f6e8c4', '#cdb494', '#7e6670')
HOOF = ramp('#94746a', '#664848', '#42303e', '#2a1c2c')
DOG = ramp('#f6cf98', '#cc9058', '#8e583a', '#52322e')
BEET = ramp('#c88a68', '#8e5238', '#5e3232', '#3a2032')        # chestnut chitin
BSHELL = ramp('#c08460', '#82482e', '#582e30', '#341e2c')
BFACE = ramp('#e8b088', '#c07a54', '#8a4e3e', '#523232')
BDARK = ramp('#8a5e50', '#5e3a3a', '#3e2834', '#281a28')
FERN = ramp('#d6f08a', '#8ccc5e', '#44985a', '#245a4e')
TSKIN = ramp('#d6eaa4', '#98c46c', '#5e9650', '#355c4c')       # tortoise green skin
TSHELL = ramp('#d8a864', '#a87848', '#785040', '#48303a')
BEAK = ramp('#fff0b8', '#e8be76', '#b0804a', '#664030')
BRWN = ramp('#c8924e', '#9a6438', '#6e4230', '#432a2c')        # earthy shell soil
CAPR = ramp('#ff9a78', '#e6503e', '#b03040', '#6e2038')


def _sway(t, mode, ph=0., a=1.):
    return a * h2(t - ph, 1 if mode == 'idle' else 2, .1)


def _bands(m, y0, spec):
    return m


# ============================== PASS 1: FORM & LIGHT kit ==============================
# Every part is lit per pixel from its normal field and snapped to the 6 kit tones
#   0 spec | 1 hi | 2 base | 3 shade (terminator band) | 4 core / deep | 5 bounce (warm ground light on the far rim)
# Matte materials (fur, felt, cloth, skin) get no spec at all; glossy ones (eyes, noses, chitin, berries, glaze,
# charm, pencil paint) get a spec lobe sized by `gloss`. `cast` throws a contact shadow down-right onto what is
# already drawn; light_rig() adds the quantised self-shadows (hat on face, head on body, shell under the garden)
# and the sky rim. Normals are tipped toward screen-up (`lift` < 0) so tops of heads, hats and the shell catch the
# key light: that is what sells the 3/4 top-down camera.
LX, LY, LZ = K.LIGHT
HLX, HLY, HLZ = K.HALF


def _nrm(nx, ny, nz):
    ln = np.sqrt(nx * nx + ny * ny + nz * nz) + 1e-9
    return nx / ln, ny / ln, nz / ln


def vol(L, m, n, r, cast=0, gloss=0., bounce=True, hi=.6, base=.18, shade=-.1):
    if not m.any(): return m
    nx, ny, nz = n
    if cast:
        darken(L, (shift(m, cast // 2, cast) | shift(m, max(1, cast // 2), max(1, cast - 1))) & ~m)
    d = nx * LX + ny * LY + nz * LZ
    idx = np.where(d > hi, 1, np.where(d > base, 2, np.where(d > shade, 3, 4)))
    if bounce and m.sum() > 30:
        ed = edge_dist(m, 2)
        idx = np.where((idx == 4) & (ed <= 1) & (ny > .15), 5, idx)           # ground bounce on the lower rim
    if gloss > 0:
        h = nx * HLX + ny * HLY + nz * HLZ
        sp = m & (h > .985 - .1 * gloss)
        if not sp.any():
            hh = np.where(m, h, -9); y, x = np.unravel_index(hh.argmax(), hh.shape); sp[y, x] = True
        idx = np.where(sp, 0, idx)
    T = np.array(tones(r), np.uint8)
    a = L.arr(); a[m, :3] = T[idx[m]]; a[m, 3] = 255; L.put(a)
    e = emarr(L); e[m] = 0; emput(L, e); L.N[m] = np.stack([nx, ny, nz], -1)[m]
    return m


def ball(L, cx, cy, rx, ry, r, lift=0., clip=None, flat=1., **kw):
    m = mask_ell(cx, cy, rx, ry)
    if clip is not None: m = m & clip
    n = sphere_n(cx, cy, rx, ry, flat, False, lift)
    vol(L, m, n, r, **kw)
    return m, n


def tube(L, pts, r, concave=False, lift=0., **kw):
    m, (nx, ny, nz), s = K.tube_field(pts)
    if concave: nx, ny = -nx, -ny
    n = _nrm(nx, ny + lift, nz)
    vol(L, m, n, r, **kw)
    return m, n, s


def drape(L, m, r, tilt=0., folds=0, fold_amp=.4, top=None, **kw):
    """cloth cone with planar fold facets; `top` = (mask, normals) of the shoulder plane seen from above."""
    n = cone_n(m, tilt, folds, fold_amp)
    if top is not None:
        tm, tn = top
        n = tuple(np.where(tm, a_, b_) for a_, b_ in zip(tn, n))
    vol(L, m, n, r, **kw)
    return m, n


def bevel(L, seam, part):
    """raised plates between engraved seams: the plate edge facing the key is lit, the edge turned away is shaded."""
    darken(L, part & ~seam & shift(seam, -1, -1))          # seam lies lower-right -> edge turns from the light
    lighten(L, part & ~seam & shift(seam, 1, 1))           # seam lies upper-left -> lit bevel


def berry(L, x, y, r=EMBER):
    """2x2 glossy berry: spec glint upper-left, deep lower-right (hard pixels)."""
    x, y = int(round(x)), int(round(y))
    L.px(x, y, mix_spec(r)); L.px(x + 1, y, r[1]); L.px(x, y + 1, r[1]); L.px(x + 1, y + 1, r[2])


def mix_spec(r): return tones(r)[0]


def ground_cast(img, c, x0, y0, k=.32):
    """the figure's cast shadow on the ground: silhouette projected away from the upper-left key (down-right),
    squashed onto the ground plane, one hard cool-violet band under the 2-tone stone contact shadow."""
    a = c[..., 3] > 0
    ys, xs = np.nonzero(a)
    h = np.clip(70 - ys, 0, None).astype(float)
    gx = np.round(xs + h * .42).astype(int) + x0
    gy = np.round(70 + h * .13).astype(int) + y0
    H, W = img.shape[:2]
    m = np.zeros((H, W), bool)
    ok = (gx >= 0) & (gx < W) & (gy >= 0) & (gy < H)
    m[gy[ok], gx[ok]] = True
    m = m | shift(m, 1, 0)
    img[m] = np.round(img[m] * (1 - k) + np.array(K.VIOLET) * k)


# ============================== PASS 2: DETAIL, FACE, MATERIAL & MOTION kit ==============================
# fingers()   3 chunky fingers / claws: two 1 px notches cut into the hand's bottom row (the outline fills them with ink)
#             plus a one-step crease above each notch.
# brow()      tiny 2 px brow, outer end 1 px higher (kind, not cross).
# squash()    walk squash & stretch on the in-betweens only: the rows above a pivot (the torso) slide 1 px down just
#             after each contact (squash) and 1 px up on the way to the passing pose (stretch). The key poses (contact,
#             passing) are untouched, so the strips / .aseprite keys keep the spec 1 px body shift.
# curls()     fleece / wool clumps: 2x2 cells in object space, lit top-left pixel one step up, bottom-right one down.
# bloom()     dusty pale bloom pixel on a berry (the waxy bloom of a real blueberry / sloe), opposite the glint.
BLOOM = hx('#f6d6e6')


def fingers(L, hm, claw=None):
    a = L.arr(); ys, xs = np.nonzero(hm & (a[..., 3] > 0))
    if not len(ys): return
    yb = ys.max(); row = np.sort(xs[ys == yb])
    if len(row) < 3: return
    x0, x1 = row[0], row[-1]
    cut = [x0 + 1, x1 - 1] if x1 - x0 >= 4 else [x0 + 1]
    for x in cut:
        a[yb, x] = 0
    L.put(a)
    e = emarr(L)
    for x in cut: e[yb, x] = 0
    emput(L, e)
    for x in cut: darken(L, (XX == x) & (YY == yb - 1) & hm)
    if claw is not None:                                               # pale claw tips on the three fingers
        for x in (x0, (x0 + x1) // 2 if len(cut) > 1 else x1, x1):
            if a[yb, x, 3]: L.px(x, yb, claw)


def brow(L, x, y, col, sgn):
    """sgn -1 = left eye (outer end is left), +1 = right eye."""
    x, y = int(round(x)), int(round(y))
    if sgn < 0: L.px(x - 1, y - 1, col); L.px(x, y, col); L.px(x + 1, y, col)
    else: L.px(x, y, col); L.px(x + 1, y, col); L.px(x + 2, y - 1, col)


def sns(t, mode):
    """walk squash (+1) / stretch (-1) on the in-betweens; 0 on the 4 keys (contact q=0, passing q=.5)."""
    if mode != 'walk': return 0
    return int(round(keys(fr(t * 4), [(0, 0), (.12, 1), (.25, 0), (.36, -1), (.48, 0), (1, 0)])))


def squash(L, pivot, d):
    if not d: return
    pivot = int(pivot)
    a = L.arr(); e = emarr(L); N = L.N.copy()
    for arr in (a, e, N):
        if d > 0:
            arr[1:pivot + 1] = arr[0:pivot].copy(); arr[0] = 0
        else:
            arr[0:pivot - 1] = arr[1:pivot].copy()
    L.put(a); emput(L, e); L.N = N
    if 'post' in L.__dict__:
        L.post = [(x, y + (d if y < pivot else 0), c) for x, y, c in L.post]


def curls(L, m, rmp, ox, oy, seed, dens=.45):
    U, V = lc(ox, oy)
    cell_ = (hsh(U // 2, V // 2, seed) < dens) & (edge_dist(m, 2) > 1)
    tl = m & cell_ & (U % 2 == 0) & (V % 2 == 0)
    br = m & cell_ & (U % 2 == 1) & (V % 2 == 1)
    ti = K.tone_idx(L, rmp)
    lighten(L, tl & np.isin(ti, (2, 3, 4))); darken(L, br & np.isin(ti, (1, 2)))


def bloom(L, x, y):
    L.px(int(round(x)) + 1, int(round(y)) + 1, BLOOM)


def post_shadow(L, cx, cy, rx, ry):
    """a tiny two-tone stone shadow for a companion (drawn after the outline, only on empty ground)."""
    a = L.arr()[..., 3] > 0
    near = K.dilate(a, 1)
    o = mask_ell(cx, cy, rx, ry) & ~near; i = mask_ell(cx, cy, rx * .6, ry * .6) & ~near
    if 'post' not in L.__dict__: L.post = []
    for m, col in ((o & ~i, SHA), (i, SHB)):
        ys, xs = np.nonzero(m)
        L.post += [(x, y, col) for y, x in zip(ys, xs)]


# ============================== 1. ABUELA QUILLA (llama) ==============================
def llama(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .1, mode); rl2 = rig(t - .2, mode)
    b = r['bob']
    cx = CX
    hcx, hcy = cx - 1, 46 + (b + rl['bob']) / 2
    fm = feet(L, cx, r, HOOF, rx=3.2, ry=2.0, sep=4.6)
    # tall ears behind head + hat: furry tubes with a cupped (concave) pink inner; the left one flicks in the idle
    tw = 1 if (mode == 'idle' and (.52 < fr(t) < .58)) else 0
    ears = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        fl = (tw * -1.5 if sgn < 0 else 0) + (rl2['bob'] - b) * 1.3
        em = tube(L, [(hcx + sgn * 6, hcy - 3, 3.0), (hcx + sgn * 8, hcy - 12, 2.8), (hcx + sgn * 8.6 + sgn * .6 * tw, hcy - 20 + fl, 1.2)],
                  LLAMA, lift=-.2, cast=1)[0]
        tube(L, [(hcx + sgn * 6.2, hcy - 5, 1.5), (hcx + sgn * 8, hcy - 12, 1.4), (hcx + sgn * 8.5, hcy - 17 + fl, .6)], EARP,
             concave=True, bounce=False)
        ears |= em
    # long neck into the poncho
    nk = tube(L, [(cx, 66 + b, 4.4), (hcx + .5, hcy + 7, 4.0)], LLAMA, cast=1)[0]
    fur_marks(L, nk, LLAMA, cx, 58, 71, .1)
    curls(L, nk, LLAMA, cx, 58, 73, .5)                                                                    # pass 2: fleece clumps
    # poncho: a cone with 3 fold planes, the shoulder plane seen from above, a hem that bows toward the camera
    top, hem = 62.5 + b, 75.5 + b
    pm = (mask_poly([(cx - 7.5, top + 1), (cx + 7.5, top + 1), (cx + 12.5, hem), (cx - 12.5, hem)])
          | (mask_ell(cx, hem, 12.4, 2.2) & (YY >= hem)) | mask_ell(cx, top + 2, 8.2, 2.6))
    sh_top = mask_ell(cx, top + 2, 8.6, 3.0) & (YY < top + 3.5)
    drape(L, pm, EMBER, tilt=.12, folds=2, fold_amp=.3, top=(sh_top, sphere_n(cx, top + 3, 9, 4, 1., False, -1.1)), cast=1)
    u = np.clip(K._rowspan(pm, 'v'), -1, 1)
    hs = YY - top - 2.2 * np.sqrt(np.clip(1 - u * u, 0, 1)) * np.clip((YY - top) / (hem - top), 0, 1)
    for lo, hi_, rr in ((4.6, 5.6, CREAMR), (5.6, 7.6, SEA), (7.6, 8.6, CREAMR), (8.6, 10.6, PETAL), (10.6, 11.6, GOLD)):
        overlay(L, pm & (hs >= lo) & (hs < hi_), EMBER, rr)
    U, V = lc(cx, top)
    ys_, xs_ = np.nonzero(pm & (hs >= 3.2) & (hs < 4.2) & (U % 3 == 0) & (edge_dist(pm, 2) > 1))              # woven cream dot row
    for y_, x_ in zip(ys_, xs_): L.px(x_, y_, CREAMR[0] if x_ < cx - 3 else CREAMR[1] if x_ < cx + 4 else CREAMR[2])
    # pass 2: felted wool weave (twill ticks one tone step, riding the poncho) on the red field above the stripes
    grain(L, pm & (hs < 4.6) & K.p_weave(U, V, 4) & (edge_dist(pm, 2) > 1), EMBER, dark=(1,), light=(3, 4))
    # pass 2: fringe = 2 px tassels on the bowed hem that drag behind the body (lag) and swing on the walk
    fd = (rl['bob'] - b) * 1.0 + (r['s'] * .6 if mode == 'walk' else 0)
    for x in range(int(cx - 12), int(cx + 13)):                                                             # fringe on the bowed hem
        yv = hem + 2.2 * math.sqrt(max(0., 1 - ((x - cx) / 12.6) ** 2)) + 1
        c1, c2 = (CREAMR[1], CREAMR[2]) if x < cx + 4 else (CREAMR[2], CREAMR[3])
        L.px(x, round(yv), c1 if x % 2 else c2)
        if x % 2 == 0: L.px(x + round(fd * .5), round(yv) + 1, c2)
    # ribbed red collar: a little torus round the neck, top lit
    col_ = mask_ell(hcx + .5, top + .6, 5.2, 1.9) & ~mask_ell(hcx + .5, top - .2, 3.2, 1.0)
    vol(L, col_, sphere_n(hcx + .5, top + .6, 5.2, 1.9, 1., False, -.7), EMBER, cast=1)
    # hands at the poncho edge (swing)
    hands = np.zeros((S, S), bool)
    for sgn, sw in ((-1, r['al']), (1, r['ar'])):
        hm = limb(L, cx + sgn * 11, 70 + b, cx + sgn * 13.5, 73 + b + sw, LLAMA, 1.4, 1.2, 2.1)
        fingers(L, hm); hands |= hm
    # braids: plaited lobes (each a little lit ball) hanging over the poncho, the blue charm on the right one
    br = (rl2['bob'] - b) * 1.5 + _sway(t, mode, .2, .6)
    braids = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        x0, y0 = hcx + sgn * 9.2, hcy + 2
        x1, y1 = hcx + sgn * 10.6 + br * sgn * .4, 66.5 + b
        nl = 7
        for kk in range(nl):
            f = kk / (nl - 1)
            braids |= ball(L, x0 + (x1 - x0) * f + (.45 if kk % 2 else -.45) * sgn, y0 + (y1 - y0) * f, 1.45, 1.5, GREY, lift=-.25, cast=1)[0]
        L.px(round(x1) - 1, round(y1) + 2, EMBER[1]); L.px(round(x1), round(y1) + 2, EMBER[2])                # tie
        if sgn > 0:
            braids |= ball(L, x1, y1 + 4.3, 2.0, 2.2, BLUEP, gloss=.9, cast=1)[0]
    # head: tipped up so its crown takes the key; fur marks only in the lower (lit-to-shade) half
    hd = ball(L, hcx, hcy, 9.4, 9.2, LLAMA, lift=-.3, cast=2)[0]
    fur_marks(L, hd & (YY > hcy - 1), LLAMA, hcx, hcy, 72, .1)
    curls(L, hd & (YY > hcy + 1), LLAMA, hcx, hcy, 74, .4)                                                 # pass 2: fleece clumps
    for sgn in (-1, 1):                                                                                     # fluffy cheek tufts
        for k, (ox_, oy_) in enumerate(((9.6, 2.5), (9.0, 5.0))):
            ball(L, hcx + sgn * ox_ - (sgn > 0) * .0, hcy + oy_, 1.5, 1.3, LLAMA, lift=-.2, bounce=False)
    mz = ball(L, hcx - 1, hcy + 5.4, 6.1, 4.5, LMUZ, lift=.05, cast=1)[0]                                    # muzzle juts out
    el = lid(t, [(.3, .03, .03, .06), (.84, .03, .02, .05)])
    ey = hcy - .4                                                                                           # pass 2: eyes clear of the brim shadow
    pill_eye(L, hcx - 6, ey, LLAMA[1], el); pill_eye(L, hcx + 3, ey, LLAMA[1], el)
    brow(L, hcx - 6, ey - 1.6, LLAMA[3], -1); brow(L, hcx + 3, ey - 1.6, LLAMA[3], 1)
    cheek(L, hcx - 9, hcy + 3); cheek(L, hcx + 6, hcy + 3)
    ball(L, hcx - 2, hcy + 4.2, 2.1, 1.5, PETAL, gloss=1., cast=1)                                            # wet pink nose
    L.px(hcx - 2, hcy + 5, PETAL[3])
    L.px(round(hcx - 3), round(hcy + 3), CREAM)                                                            # pass 2: lit tip glint
    L.px(hcx - 2, hcy + 7, INK); L.px(hcx - 4, hcy + 8, INK); L.px(hcx, hcy + 8, INK); L.line(hcx - 3, hcy + 9, hcx - 1, hcy + 9, INK)
    # bowler: dark brim lip, top-lit brim plane, crown dome with a crease, banded ribbon, glossy pencil (quirk)
    by_ = hcy - 6.5 + (rl['bob'] - b) * 1.2
    lip = mask_ell(hcx, by_ + 1, 10.8, 2.8)
    vol(L, lip, sphere_n(hcx, by_ + 1, 10.8, 2.8, 1., False, .9), HATB, cast=1, bounce=False)
    btop = mask_ell(hcx, by_, 10.2, 2.3)
    vol(L, btop, sphere_n(hcx, by_, 10.4, 2.6, .4, False, -.25), HATB)
    cr = ball(L, hcx, by_ - 3.4, 6.7, 5.7, HATB, lift=-.12, clip=(YY < by_ - .5), cast=1)[0]
    darken(L, cr & (XX == round(hcx)) & (YY < by_ - 5)); lighten(L, cr & (XX == round(hcx) - 1) & (YY < by_ - 5) & (YY > by_ - 8))
    bnd = shaded_cylinder_h(L, hcx - 6.7, hcx + 6.7, by_ - 1.3, 1.5, EMBER)
    U, V = lc(hcx, by_)
    overlay(L, bnd & (U % 2 == 0) & (YY == round(by_ - 1.3)), EMBER, GOLD)                                # gold dot row
    px_, py_ = hcx + 4, by_ - 4
    pd = (rl2['bob'] - b) * .9 + _sway(t, mode, .3, .4)                                                    # pass 2: pencil tip drags
    tube(L, [(px_, py_, .9), (px_ + 3.5 + pd * .4, py_ - 5, .9), (px_ + 6.5 + pd, py_ - 10, .9)], GOLD, gloss=.6, cast=1)
    L.px(round(px_ + 7.5 + pd), round(py_ - 11.5), EMBER[0]); L.px(round(px_ + 6.5 + pd), round(py_ - 10.5), EMBER[2])
    L.px(round(px_ + 6 + pd), round(py_ - 9), CREAMR[1])                                                    # bare wood collar
    hat = lip | btop | cr | bnd
    light_rig(L, [(hat, hd | mz | ears, dict(near=1, far=1, deep=1)),
                  (hd | mz, pm | nk | col_, dict(near=2, far=3, deep=1)),
                  (braids, pm | hands, dict(near=1, far=2, deep=1)),
                  (pm, fm, dict(near=1, far=2, deep=1))])
    squash(L, 73 + b, sns(t, mode))
    dog(L, cx, t, mode)
    return L


def dog(L, cx, t, mode):
    """pass 2: her little dog, side-on facing her, trotting at her right heel ~0.12 loop behind her step (lag):
    it hops on its own (delayed) contacts, front/back legs alternate, ears and tail drag; in the idle it pants,
    wags and looks up at her now and then."""
    rd = rig(t - .12, mode); rd2 = rig(t - .2, mode)
    walk = mode == 'walk'
    hop = -1 if (walk and abs(rd['s']) < .5) else 0
    dx = cx + 17 + (round(.6 * h2(t - .12, 2, .1)) if walk else 0)
    dy = 77 + hop
    look = 1 if (not walk and .3 < fr(t) < .62) else 0                   # looks up at her
    legs = np.zeros((S, S), bool)
    st = (int(fr(t - .12) * 16) % 4) < 2 if walk else True
    for lx, ph in ((dx - 3, 0), (dx - 1, 1), (dx + 3, 1), (dx + 5, 0)):  # four stubby legs, diagonal pairs move together
        up = walk and ((ph == 0) == st)
        legs |= mask_poly([(lx - .4, dy - 2), (lx + .6, dy - 2), (lx + .6, dy + 1.4 - up + (-hop)), (lx - .4, dy + 1.4 - up + (-hop))])
    vol(L, legs, cone_n(legs), DOG, bounce=False)
    tl = _sway(t, mode, .1, 1.4) * (1.6 if not walk else 1) + (rd2['bob'] - rd['bob']) * 1.5
    tube(L, [(dx + 5.5, dy - 3, .9), (dx + 7.2 + tl * .3, dy - 5.5, .8), (dx + 7.2 + tl, dy - 8, .7)], DOG, bounce=False, cast=1)
    body = ball(L, dx + 1.5, dy - 3, 4.6, 2.8, DOG, lift=-.4, cast=1)[0]
    U, V = lc(dx, dy)
    overlay(L, body & (YY >= dy - 1) & (XX < dx + 3), DOG, CREAMR)                                    # cream belly
    hx_, hy_ = dx - 3.5, dy - 6.5 - look * .5
    head = ball(L, hx_, hy_, 3.1, 2.8, DOG, lift=-.4, cast=1)[0]
    ear_d = (rd2['bob'] - rd['bob']) * 1.6 + look * .5
    tube(L, [(hx_ + 1.2, hy_ - 2, 1.3), (hx_ + 2.6, hy_ + .5 + ear_d, 1.0)], DOG, bounce=False, cast=1)   # floppy ear
    darken(L, (XX >= hx_ + 1.5) & (XX <= hx_ + 3.5) & (YY >= hy_ - 1) & (YY <= hy_ + 2 + ear_d) & ~head, 1, only=DOG)
    mzz = ball(L, hx_ - 2.6, hy_ + 1 - look, 1.9, 1.4, CREAMR, bounce=False)[0]                     # cream muzzle
    L.px(round(hx_ - 4.2), round(hy_ + .4 - look), INK); L.px(round(hx_ - 4.2), round(hy_ - .6 - look), CREAM)  # lit nose
    L.px(round(hx_ - .8), round(hy_ - 1 - look), INK); L.px(round(hx_ - .8), round(hy_ - look), INK)    # eye pill
    if not walk and int(fr(t) * N_IDLE) % 4 < 2: L.px(round(hx_ - 2.4), round(hy_ + 2.6 - look), PETAL[1])   # pants
    L.px(round(hx_ + 1), round(hy_ + 2.4), EMBER[1]); L.px(round(hx_ + 2), round(hy_ + 2.2), EMBER[2])          # red collar
    L.px(round(hx_ + 1), round(hy_ + 3.3), GOLD[0])                                                    # tag
    post_shadow(L, dx + 1, 80, 6.5, 1.6)


# ============================== 2. BRACKEN SPURWING (beetle) ==============================
def beetle(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .08, mode); rl2 = rig(t - .16, mode)
    b = r['bob']
    cx = CX
    hcx, hcy = cx, 47 + (b + rl['bob']) / 2
    # wing buds, tiny and glassy, behind the shoulders (a 1 px tremble in the idle)
    tr = 1 if (mode == 'idle' and int(t * N_IDLE) % 12 < 2) else 0
    wl = (rl2['bob'] - b) * 1.4                                                                           # pass 2: buds drag on the bob
    for sgn in (-1, 1):
        wy = 59 + b - tr + wl
        wm = ball(L, cx + sgn * 9.5, wy, 2.2, 3.6, GLASS, lift=-.2, gloss=.7, bounce=False)[0]
        darken(L, wm & (XX == round(cx + sgn * 9.5)) & (YY > wy - 1))                                      # one vein
    fm = feet(L, cx, r, BDARK, rx=3.2, ry=1.9, sep=4.4)
    # round glossy carapace behind the vest, the elytra seam down its back
    sh = ball(L, cx, 67 + b, 13.5, 11.2, BSHELL, lift=-.35, gloss=.6, cast=1)[0]
    darken(L, sh & (XX == cx) & (YY > 58 + b))
    lighten(L, sh & (XX == cx - 1) & (YY > 58 + b) & (YY < 66 + b))
    pseam = sh & ((YY == round(64 + b)) | (YY == round(69 + b)) | (YY == round(73 + b))) & (np.abs(XX - cx) > 6)
    darken(L, pseam); bevel(L, pseam, sh)                                                                   # pass 2: chitin plates
    # fern frond held in the right hand: bends with a slow lag; leaflets lit on their upper-left faces
    fl = (rl2['bob'] - b) * 1.5 + _sway(t, mode, .25, .8)
    fx = cx + 14.5
    sw = r['ar']
    tube(L, [(fx + fl, 31, 1.0), (fx + fl * .4, 52, 1.1), (fx + sw * .3, 74 + b, 1.2)], FERN, bounce=False)
    for i, y in enumerate(range(35, 72, 2)):
        ln = min(4, 1 + (y - 33) // 5) if y < 56 else max(1, 4 - (y - 56) // 5)
        ox = fl * (1 - (y - 31) / 43.)
        for sgn in (-1, 1):
            c = FERN[0] if sgn < 0 else FERN[1]
            L.line(fx + ox + sgn * (ln + 1), y, fx + ox + sgn, y, c)
            L.px(fx + ox + sgn * (ln + 1), y + 1, FERN[2])
    L.px(round(fx + fl) + 1, 30, FERN[0]); L.px(round(fx + fl) + 1, 29, FERN[1]); L.px(round(fx + fl), 29, FERN[2])     # fiddlehead
    # vest: red cloth cone with fold planes and a shoulder plane seen from above; cream shirt V, lapel folds
    top, hem = 60 + b, 74 + b
    vm = mask_poly([(cx - 8, top + 1), (cx + 8, top + 1), (cx + 9.5, hem), (cx - 9.5, hem)]) | mask_ell(cx, top + 2, 8.4, 2.4)
    vtop = mask_ell(cx, top + 2, 8.8, 2.8) & (YY < top + 3)
    drape(L, vm, EMBER, tilt=.1, folds=2, fold_amp=.32, top=(vtop, sphere_n(cx, top + 3, 9, 4, 1., False, -1.1)), cast=1)
    vee = mask_poly([(cx - 3, top), (cx + 3, top), (cx, top + 5.5)])
    overlay(L, vee & vm, EMBER, CREAMR)
    darken(L, vm & ~vee & (shift(vee, 1, 0) | shift(vee, -1, 0)) & (YY > top))          # lapel fold shadow
    darken(L, vm & (XX == cx) & (YY > top + 5))
    for y in (top + 7, top + 10):
        L.px(cx + 1, y, GOLD[0]); L.px(cx + 2, y, GOLD[2]); L.px(cx + 1, y + 1, GOLD[2]); L.px(cx + 2, y + 1, GOLD[3])    # domed buttons
    # arms: left hand free, right holds the fern
    arms = np.zeros((S, S), bool)
    for x0_, x1_, sw_ in ((cx - 9, cx - 12, r['al']), (cx + 9, fx - .5 + sw * .2, sw)):
        hm = limb(L, x0_, 62 + b, x1_, 70 + b + sw_, BEET, 1.5, 1.2, 2.1)
        darken(L, hm & (YY == round(66 + b + sw_ * .5)) & ~mask_ell(x1_, 70.5 + b + sw_, 2.2, 2.2))       # elbow joint ring
        fingers(L, hm, claw=BFACE[0]); arms |= hm
    # antennae: curve out and up, glossy club tips lag + sway
    ant = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        a = (rl2['bob'] - b) * 1.2 + _sway(t, mode, .15 + .1 * (sgn > 0), .8)
        ay = (rig(t - .26, mode)['bob'] - b) * 1.3                                                           # pass 2: tips drag later than the stalk
        ant |= tube(L, [(hcx + sgn * 4, hcy - 8, 1.5), (hcx + sgn * 6 + a * .35, hcy - 14, 1.2), (hcx + sgn * 10 + a, hcy - 19 + ay, 1.0)], BEET, cast=1, bounce=False)[0]
        ant |= ball(L, hcx + sgn * 10.5 + a, hcy - 20 + ay, 1.8, 1.8, K.KNOB, gloss=.8)[0]
    # head: glossy chestnut dome tipped to the camera; the face is the same form re-skinned lighter (no ring)
    hd = ball(L, hcx, hcy, 11.4, 10, BEET, lift=-.2, gloss=.5, cast=2)[0]
    # the face plate: a soft, low muzzle swell lit from above (no deep band -> no beard-like ring round the mouth)
    face = vol(L, hd & mask_ell(hcx - .5, hcy + 3.8, 9.6, 7.2) & (YY > hcy - 2), sphere_n(hcx - 1, hcy + 1.5, 12, 10, 1., False, -.9),
               BFACE, bounce=False, shade=-.9, base=-.2)
    for k in range(3):                                                                                     # pass 2: chitin sheen streak
        lighten(L, hd & (XX == round(hcx - 7 + k)) & (YY == round(hcy - 6 - k)), 2)
    # purple headband: a ring standing 1 px proud of the dome, bowing down at the front, casting onto the brow
    u = np.clip((XX - hcx) / 12.2, -1, 1)
    yc = hcy - 6.2 + 2.4 * np.sqrt(1 - u * u)
    bandm = mask_ell(hcx, hcy, 12.2, 10.8) & (np.abs(YY - yc) <= 1.6)
    vol(L, bandm, sphere_n(hcx, hcy, 12.2, 10.8, 1., False, .05), DUSK, cast=1)
    ft = _sway(t, mode, .1, 1.) + (rl2['bob'] - b)
    knot = tube(L, [(hcx + 10.5, hcy - 3.5, 1.6), (hcx + 13 + ft * .3, hcy - 1, 1.4), (hcx + 14.5 + ft, hcy + 2, 1.0)], DUSK, cast=1, bounce=False)[0]
    # face: pill eyes, glossy round nose (casts onto the face), SOFT CLOSED SMILE (no teeth)
    el = lid(t, [(.28, .03, .03, .06), (.8, .03, .02, .05)])
    fy = int(round(hcy))                                                                                     # face marks on one integer row grid
    # pass 2: eyes 1 px lower so a tiny brow fits under the band; chestnut bulb nose with a lit tip; soft closed smile
    pill_eye(L, hcx - 7, fy, BFACE[1], el); pill_eye(L, hcx + 5, fy, BFACE[1], el)
    brow(L, hcx - 7, fy - 1.6, BDARK[3], -1); brow(L, hcx + 5, fy - 1.6, BDARK[3], 1)
    cheek(L, hcx - 10, fy + 4, PETAL[1]); cheek(L, hcx + 8, fy + 4, PETAL[1])
    nm = ball(L, hcx - .5, fy + 3.6, 2.6, 2.1, BEET, gloss=1., lift=-.3, shade=-.95, bounce=False)[0]
    L.px(hcx - 2, fy + 2, CREAM)                                                                             # lit tip glint
    L.px(hcx - 4, fy + 7, BDARK[3]); L.line(hcx - 3, fy + 8, hcx + 2, fy + 8, BDARK[3]); L.px(hcx + 3, fy + 7, BDARK[3])  # soft smile
    L.line(hcx - 2, fy + 9, hcx + 1, fy + 9, BFACE[0])                                                       # lit lower lip: soft, no teeth
    light_rig(L, [(hd | bandm | knot, vm | sh | arms, dict(near=2, far=3, deep=1)),
                  (bandm, hd, dict(near=1, far=1, deep=1)),
                  (vm, fm, dict(near=1, far=2, deep=1))])
    squash(L, 71 + b, sns(t, mode))
    return L


# ============================== 3. AUNTIE MOSSBEAD (tortoise) ==============================
def tortoise_npc(t, mode):
    L = Layer(); r = rig(t, mode); rl = rig(t - .1, mode); rl2 = rig(t - .2, mode)
    b = r['bob']
    cx = CX
    nod = keys(t, [(0, 0), (.1, 0), (.2, 1), (.34, 1), (.46, 0), (1, 0)]) if mode == 'idle' else 0
    scx, scy = cx + 4, 62 + (b + rl['bob']) / 2
    # domed shell, top seen from the camera; raised scutes between engraved seams; a dark marginal rim at the bottom
    sh, (nx, ny, nz) = ball(L, scx, scy, 17, 14, TSHELL, lift=-.35, gloss=.2, cast=1)
    qx, qy = nx * 2.1 + .5, ny * 2.3
    row = np.floor(qy); qx2 = qx + .5 * (row % 2)
    seam = sh & ((np.abs(qx2 - np.round(qx2)) < .09) | (np.abs(qy - np.round(qy)) < .07))
    darken(L, seam, 1)
    bevel(L, seam, sh)
    rimm = sh & (YY > scy + 8.5) & ~mask_ell(scx, scy - 1, 15.5, 10.5)
    darken(L, rimm & ((XX % 4) == 0)); darken(L, rimm & ~shift(rimm, 0, -1))
    U, V = lc(scx, scy)
    soil = sh & (ny < -.55) & (hsh(U // 3, V // 2, 91) < .55)
    overlay(L, soil, TSHELL, BRWN)
    # pass 2: moss creeping along the scute seams on the lit upper half (1-2 px tufts, object-space hash -> no crawl)
    mossm = sh & seam & (ny < -.25) & (hsh(U // 2, V // 2, 93) < .3) & ~rimm
    overlay(L, mossm, TSHELL, MOSS); overlay(L, mossm, BRWN, MOSS)
    lighten(L, sh & ~seam & shift(seam, 1, 1) & (ny < -.2) & (hsh(U, V, 94) < .5))                       # worn scute growth-ring nicks
    # garden riding the dome (lags the body): matte leafy bushes with glossy berries, glossy mushroom caps
    lag = (rl2['bob'] - b) * 1.3
    garden = np.zeros((S, S), bool)
    for bx_, by_, rr in ((scx + 1.5, scy - 14.5, 4.8), (scx + 10, scy - 10.5, 4.2), (scx + 16, scy - 3, 3.2)):
        bsh = ball(L, bx_, by_ + lag, rr, rr * .85, MOSS, lift=-.3, cast=1)[0]
        grain(L, bsh & (hsh(*lc(bx_, by_), 92) < .22), MOSS)
        garden |= bsh
        for j, (dx_, dy_) in enumerate(((-1.5, -1), (1.2, .3), (-.2, 1.6))):
            fb = (rig(t - .28 - .04 * j, mode)['bob'] - b) * 1.6                                            # pass 2: fruit bounce, later than the bush
            berry(L, bx_ + dx_, by_ + dy_ + lag + fb)
            if j == 1: bloom(L, bx_ + dx_, by_ + dy_ + lag + fb - 1)
    for mx, my, rr in ((scx + 12.5, scy + 4, 2.6), (scx + 6, scy - 6, 2.6)):
        stem = mask_poly([(mx - 1, my), (mx + .4, my), (mx + .4, my + 2.5), (mx - 1, my + 2.5)])
        vol(L, stem, cone_n(stem), CREAMR, bounce=False)
        cap = ball(L, mx, my - .5, rr, rr * .75, CAPR, lift=-.4, gloss=.6, clip=(YY < my + 1), cast=1)[0]
        L.px(round(mx + 1), round(my - 1), CREAM)
        garden |= cap | stem
    fm = feet(L, cx, r, TSKIN, rx=4, ry=2.2, sep=6)
    # arms: left carries the berry bowl, right swings
    bsw = r['al'] * .5
    # neck + head: ridged neck, head tipped to the camera
    hcx, hcy = cx - 3, 48 + (b + rl['bob']) / 2 + nod
    nk, _, ns = tube(L, [(cx - 1, 64 + b, 4.5), (hcx + .5, hcy + 6, 3.9)], TSKIN, cast=1)
    ridge = nk & ((np.floor(ns * 8) % 3) == 1)
    darken(L, ridge); lighten(L, nk & ~ridge & shift(ridge, 0, 1))
    plast = ball(L, cx - 2, 69 + b, 8, 6.8, BEAK, lift=-.1, cast=1)[0]                                     # plastron over the neck root
    pseam = plast & ((YY == round(66.5 + b)) | (YY == round(70.5 + b)) | ((XX == round(cx - 2)) & (YY > 64 + b)))
    darken(L, pseam); bevel(L, pseam, plast)
    arms = limb(L, cx - 8, 64 + b, cx - 11, 70 + b + bsw, TSKIN, 1.7, 1.4, 1.9)
    hm = limb(L, cx + 5, 64 + b, cx + 7, 69 + b + r['ar'], TSKIN, 1.7, 1.4, 2.2)
    fingers(L, hm, claw=BEAK[0]); arms |= hm
    # glazed blue bowl seen from above: dark inner well, lit rim, berries heaped in it
    bx_, by_ = cx - 12, 71 + b + bsw
    bowl = ball(L, bx_, by_, 6.2, 3.8, BLUEP, gloss=.7, clip=(YY > by_ - 1), cast=1)[0]
    well = mask_ell(bx_, by_ - 1, 5.6, 1.6)
    vol(L, well, sphere_n(bx_, by_ - 1, 5.6, 1.6, 1., True, 0.), BLUEP, bounce=False)
    U, V = lc(bx_, by_)
    grain(L, bowl & ~well & (YY > by_ + .5) & ((U + V) % 3 == 0) & (V % 2 == 0), BLUEP, dark=(1,), light=(3,))   # pass 2: glaze speckle
    darken(L, bowl & ~well & (YY == round(by_ + 1.5)) & (U % 2 == 0))                                        # incised band
    bh = (rig(t - .3, mode)['bob'] - b) * 1.2                                                               # berries settle late
    for k, (dx_, dy_) in enumerate(((-3, -1.6), (0, -2.6), (3, -1.6), (-1.5, -1.0), (1.6, -1.0))):
        ball(L, bx_ + dx_, by_ + dy_ + (bh if k < 3 else 0), 1.6, 1.5, EMBER if k != 1 else DUSK, gloss=.9, bounce=False)
        if k in (0, 2): bloom(L, bx_ + dx_ - 1, by_ + dy_ - 1 + bh)
    fingers(L, mask_ell(cx - 11, 70.5 + b + bsw, 2.2, 2.2) & ~bowl)
    hd = ball(L, hcx, hcy, 10.2, 9, TSKIN, lift=-.3, cast=2)[0]
    # pass 2: a flatter, lighter face plate (the face must read at 64 px), wrinkle marks, kind elder eyes, hooked beak
    fpl = vol(L, hd & mask_ell(hcx - 1.5, hcy + 2.5, 8.6, 6.2) & (YY > hcy - 2),
              sphere_n(hcx - 2, hcy + 1, 12, 10, 1., False, -.8), TSKIN, bounce=False, shade=-.9, base=-.25)
    U, V = lc(hcx, hcy)
    grain(L, hd & ~fpl & (hsh(U // 2, V, 95) < .25) & (edge_dist(hd, 2) > 1), TSKIN)                       # pebbly skin
    el = lid(t, [(.4, .05, .06, .14), (.78, .04, .04, .1)])
    ey = round(hcy)
    pill_eye(L, hcx - 6, ey, TSKIN[1], el); pill_eye(L, hcx + 2, ey, TSKIN[1], el)
    brow(L, hcx - 6, ey - 1.6, TSKIN[3], -1); brow(L, hcx + 2, ey - 1.6, TSKIN[3], 1)
    L.px(hcx - 8, ey + 3, TSKIN[2]); L.px(hcx + 5, ey + 3, TSKIN[2])                                       # smile-crease wrinkles
    cheek(L, hcx - 9, ey + 2, PETAL[1]); cheek(L, hcx + 5, ey + 2, PETAL[1])
    bk = mask_poly([(hcx - 4.2, ey + 2.6), (hcx + 1.2, ey + 2.6), (hcx - 1.5, ey + 6.4)]) | mask_ell(hcx - 1.5, ey + 3, 2.4, 1.1)
    vol(L, bk, sphere_n(hcx - 1.5, ey + 3, 3.5, 3.5, 1., False, -.2), BEAK, gloss=.6, cast=1, bounce=False)   # hooked beak
    L.px(hcx - 3, ey + 2, BEAK[0]); L.px(round(hcx - 1.5), ey + 6, BEAK[2])                                # lit top, hooked tip
    # purple spotted turban: dome + knot behind, two wraps bowing toward the camera, gold trim, brooch, berry sprig
    ty = hcy - 8 + (rl['bob'] - b) * .8
    dome = ball(L, hcx + .5, ty - 3.4, 8.6, 5.0, DUSK, lift=0., cast=1, hi=.74)[0]
    knot = ball(L, hcx + 3.5, ty - 7, 4.2, 3.2, DUSK, lift=0., cast=1, hi=.74)[0]
    w2 = tube(L, [(hcx - 9.6, ty - 1.2, 2.4), (hcx + .5, ty + .2, 2.5), (hcx + 10, ty - 1.6, 2.2)], DUSK, lift=.1, cast=1, hi=.74)[0]
    w1 = tube(L, [(hcx - 10.8, ty + 1.6, 2.6), (hcx, ty + 3.0, 2.7), (hcx + 10.8, ty + 1.2, 2.4)], DUSK, lift=.15, cast=1, hi=.74)[0]
    trim = tube(L, [(hcx - 10, ty + 4.0, .7), (hcx, ty + 5.3, .7), (hcx + 10, ty + 3.6, .7)], GOLD, bounce=False)[0]
    allt = dome | knot | w1 | w2
    U, V = lc(hcx, ty)
    overlay(L, allt & ((U + 3 * V) % 7 == 0) & (V % 2 == 0) & (edge_dist(allt, 2) > 1), DUSK, GOLD)
    ball(L, hcx + 4, ty + 2.4, 1.5, 1.5, GOLD, gloss=.9)                                                   # brooch
    L.px(hcx + 4, ty + 2, EMBER[1])
    sx, sy = hcx + 3 + round(_sway(t, mode, .35, .9) + (rl2['bob'] - b) * .6), ty - 10.5 + (rl2['bob'] - b) * .8   # pass 2: sprig sways late
    L.px(sx - 1, sy, MOSS[1]); L.px(sx + 2, sy, MOSS[0]); L.px(sx - 2, sy - 1, MOSS[2]); L.px(sx + 3, sy - 1, MOSS[1])
    berry(L, sx, sy - 1)
    tur = allt | trim
    light_rig(L, [(tur, hd, dict(near=1, far=1, deep=1)),
                  (hd, nk | plast | arms, dict(near=2, far=3, deep=1)),
                  (hd | nk, sh, dict(near=2, far=4, deep=1)),
                  (garden, sh, dict(near=1, far=2, deep=1)),
                  (plast | sh, fm, dict(near=1, far=2, deep=1))])
    squash(L, 72 + b, sns(t, mode))
    return L


NPCS = [('abuela-quilla', 'ABUELA QUILLA', llama), ('bracken-spurwing', 'BRACKEN SPURWING', beetle),
        ('auntie-mossbead', 'AUNTIE MOSSBEAD', tortoise_npc)]

# ============================== 96x96 scenes ==============================
SW = 96
PAL = dict(k=INK, r=EMBER[1], R=EMBER[2], w=CREAM, s=M.PLAST[1], S=M.PLAST[2], g=MOSS[1], G=MOSS[2], l=MOSS[0], y=GOLD[1],
           p=PETAL[1], a=STONE[1], A=STONE[2], h=STONE[0], o=WOOD[1], O=WOOD[2], q=WOOD[0], b=SEA[2], d=DUSK[1])
PROPS = {
    'mush': ['..kkkkk..', '.krrwrrk.', 'krrrrrwrk', 'kRRRRRRRk', '.kkksskk.', '...kSsk..', '...kSSk..', '....kk...'],
    'stone': ['..kkkk..', '.khhaak.', 'khaaaaAk', 'kaaaaAAk', '.kAAAAk.', '..kkkk..'],
    'flower': ['.kpk.', 'kpwpk', '.kpk.', '..kgk', '.kgk.', 'kglk..', '.kk...'],
    'post': ['.kkkkk.', 'kqqqqok', 'kqqoook', 'kooooOk', 'koooOOk', 'koooOOk', 'koooOOk', 'kooOOOk', '.kkkkk.'],
    'tuft': ['.k..k.k.', 'klk.klkk', 'kglkgglk', '.kggGGk.', '..kkkk..'],
    'bush': ['..kkkk....', '.klggglk..', 'kllggggGk.', 'kgglgggGGk', 'kgggggGGGk', '.kGGGGGGk.', '..kkkkkk..'],
}


def stamp(img, name, x, y, shadow=True):
    g = PROPS[name]; h, w = len(g), len(g[0])
    if shadow:
        for i in range(w):
            for j in (h, h + 1):
                xx, yy = x + i, y + j - 1
                if 0 <= xx < SW and 0 <= yy < SW and g[h - 1][i] != '.' and j == h:
                    img[yy, xx] = np.round(img[yy, xx] * .6 + np.array(INK) * .4)
    for j, row in enumerate(g):
        for i, ch in enumerate(row):
            if ch != '.' and 0 <= y + j < SW and 0 <= x + i < SW: img[y + j, x + i] = PAL[ch]


def scene_bg(k, mode, kind):
    """static ground (grass + cobble patch) with the cobble / grass scrolling on the walk (period 32 -> loop)."""
    gy = 44
    img = backdrop(SW, SW, gy)
    sc = k if mode == 'walk' else 0
    img[gy:] = grass(SW, SW - gy, 0, {'abuela-quilla': 1, 'bracken-spurwing': 4, 'auntie-mossbead': 7}[kind])
    img[gy] = MOSS[2]
    yy, xx = np.mgrid[0:SW, 0:SW]
    cb = cobble(SW, SW, sc, 0)
    pat = ((xx - 48) / 38.0) ** 2 + ((yy - 75) / 14.5) ** 2 <= 1
    rim = pat & ~(((xx - 48) / 36.0) ** 2 + ((yy - 75) / 12.8) ** 2 <= 1)
    img[pat] = cb[pat]
    img[rim] = MOSS[2]
    # far trees / hedge puffs for a soft backdrop depth
    for x0, r_ in ((14, 8), (30, 6), (70, 7), (86, 9)):
        m = ((xx - x0) / r_) ** 2 + ((yy - (gy - 3)) / (r_ * .75)) ** 2 <= 1
        img[m & (yy < gy)] = hx('#a6d0b0'); img[m & (yy < gy - r_ * .45)] = hx('#b6dcba')
    return img


def scene_props(img, kind):
    if kind == 'abuela-quilla':
        stamp(img, 'mush', 6, 72); stamp(img, 'flower', 12, 84); stamp(img, 'post', 84, 58); stamp(img, 'tuft', 80, 86)
    elif kind == 'bracken-spurwing':
        stamp(img, 'bush', 2, 56); stamp(img, 'stone', 82, 76); stamp(img, 'flower', 8, 80); stamp(img, 'tuft', 76, 88)
    else:
        stamp(img, 'mush', 80, 80); stamp(img, 'bush', 84, 55); stamp(img, 'flower', 5, 78); stamp(img, 'stone', 10, 60)


def scene_frame_p2(c, k, mode, kind):
    """pass 0-2 scene (kept for reference / regression compare)."""
    img = scene_bg(k, mode, kind)
    scene_props(img, kind)
    ground_cast(img, c, 16, 4)
    put_sprite(img, c, 16, 4)
    return img


# ============================== PASS 3: SCENE, CONSISTENCY & BADGES ==============================
# One scene recipe for the whole family, themed per NPC:
#   sky in 4 hard bands -> far layer (theme silhouette: highland peaks / pine line / orchard crowns) at 55 % haze ->
#   mid hedge at 30 % haze -> back bank with a static, kit-lit set piece (tussocks + cairn / mossy log + fern /
#   berry bush + mushrooms) -> a true perspective ground plane: cobble lane + grass, sampled in world space
#   (X = screen-x / depth, Z = KZ / depth), so the stone rows shrink toward the horizon in hard perspective bands, and
#   3 hard depth-fog bands (52 / 32 / 15 % haze) lie over its far rows.
# Walk: the camera tracks the NPC who walks toward us, so the ground recedes (flows up toward the horizon - pass 0-2
# scrolled it down, a moonwalk). The plane moves 0.25 world units / frame = 1 px / frame under the feet, more in the
# foreground, a fraction of a pixel at the back (parallax by depth); 32 frames = 8 units = one texture / prop period,
# so the loop is seamless. World-anchored ground details (themed: flowering tufts, fern sprigs, clover, pebbles,
# fallen berries, leaves, tiny mushrooms) ride the plane, entering at the bottom and shrinking through 3 hard LOD
# sizes (L outlined / M outlined / S bare pixels in the fog) as they recede. The far layers are static (infinitely far).
# Light motes drift in the air (periodic per loop, twinkle twice per loop). Idle: plane still, motes move.
HY, BANK, KZ, PER = 38, 45, 324., 8.
HAZE = hx('#e8f0e0')
FOG = ((10, .52), (16, .32), (25, .15))
SKY3 = [hx('#cfe8f2'), hx('#dcefea'), hx('#eaf2dc'), hx('#f6efd2')]
STRAW = ramp('#fbe7a6', '#e0bb68', '#b08548', '#6e5038')
SANDR = M.SAND
SCX = 48.5


def mixc(c, h, f):
    return np.round(np.asarray(c, float) * (1 - f) + np.asarray(h, float) * f).astype(np.uint8)


def fog_k(d):
    for lim, f in FOG:
        if d < lim: return f
    return 0.


def p3_scroll(k, mode):
    return .25 * k if mode == 'walk' else 0.


# ---------- static backdrop (sky / far / mid / bank) ----------
def p3_backdrop(kind):
    yy, xx = np.mgrid[0:SW, 0:SW]
    img = np.zeros((SW, SW, 3), np.uint8)
    band = np.clip(((yy + 1.2 * np.sin(xx * .06)) / 34 * 4).astype(int), 0, 3)
    img[:] = np.array(SKY3, np.uint8)[band]
    x = np.arange(SW).astype(float)
    if kind == 'abuela-quilla':          # highland peaks, snow caps, lit left faces
        pk = [(18, 13, .95), (44, 8, .8), (74, 15, .9), (96, 9, .8)]
        ridge = 34 - np.max([np.maximum(0, h - np.abs(x - c) * s) for c, h, s in pk], 0)
        top = np.argmax([np.maximum(0, h - np.abs(x - c) * s) for c, h, s in pk], 0)
        base, lit = hx('#8f98c8'), hx('#b8bce0')
        far = yy >= ridge[None]
        img[far] = mixc(base, HAZE, .45)
        cx_ = np.array([pk[i][0] for i in top])
        litm = far & (xx < cx_[None]) & (yy < ridge[None] + 5)
        img[litm] = mixc(lit, HAZE, .45)
        snow = far & (yy < ridge[None] + 2.5) & (ridge[None] < 25)
        img[snow] = mixc(CREAM, HAZE, .2)
    elif kind == 'bracken-spurwing':      # a pine / spruce line
        h = 9 + 5 * hsh(np.floor(x / 7).astype(int), 0, 31)
        ph = (x % 7) - 3.5
        ridge = 36 - np.maximum(0, h - np.abs(ph) * 2.2)
        far = yy >= ridge[None]
        img[far] = mixc(hx('#4f8c78'), HAZE, .5)
        img[far & (ph[None] < 0) & (yy < ridge[None] + 4)] = mixc(hx('#6faa88'), HAZE, .5)
    else:                                  # orchard: round crowns with fruit dots
        ridge = np.full(SW, 40.)
        for c, r in ((8, 7), (24, 9), (44, 6), (62, 8), (82, 9), (98, 6)):
            ridge = np.minimum(ridge, 35 - np.sqrt(np.clip(r * r - (x - c) ** 2, 0, None)) * .9)
        far = yy >= ridge[None]
        img[far] = mixc(hx('#5f9c74'), HAZE, .5)
        img[far & (yy < ridge[None] + 2)] = mixc(hx('#86bc8a'), HAZE, .5)
        dots = far & (hsh(xx // 3, yy // 3, 33) < .08) & (xx % 3 == 1) & (yy % 3 == 1) & (yy < 37)
        img[dots] = mixc(EMBER[1], HAZE, .5)
    # mid hedge, 30 % haze, lit top row
    hedge = 41 - 2.2 * np.abs(np.sin(x * .17 + .4)) - 1.4 * np.sin(x * .05)
    mid = yy >= hedge[None]
    img[mid] = mixc(hx('#6fae7e'), HAZE, .3)
    img[mid & (yy < hedge[None] + 1)] = mixc(hx('#9cd08e'), HAZE, .3)
    return img


# ---------- static set pieces on the back bank (kit-lit, outlined) ----------
def _outline(L, fogf=0.):
    a = L.arr(); m = a[..., 3] > 0
    ring = K.dilate(m, 1) & ~m
    out = np.zeros((S, S, 4), np.uint8); out[m] = a[m]; out[ring, :3] = INK; out[ring, 3] = 255
    for x, y, col in getattr(L, 'post', []):
        if 0 <= x < S and 0 <= y < S: out[y, x, :3] = col; out[y, x, 3] = 255
    if fogf:
        o = out[..., 3] > 0; out[o, :3] = mixc(out[o, :3], HAZE, fogf)
    return out[:SW, :SW]


def tussock(L, cx, by, r, seed, flowers=(PETAL, CREAMR, GOLD)):
    """a highland bunch-grass (ichu) tussock: a lit straw mound (outlined) and a crown of loose 1 px blades that stay
    un-outlined (post pixels) so the top reads feathery, with flower plumes on some tips."""
    my = by - r * .4
    ball(L, cx, my, r * .85, r * .45, STRAW, lift=-.6, clip=(YY <= by), cast=1)
    U, V = lc(cx, my)
    m = mask_ell(cx, my, r * .85, r * .45) & (YY <= by)
    darken(L, m & (U % 2 == 0) & (YY > my) & (hsh(U, V // 2, seed) < .5))                 # blade bundles in the mound
    if 'post' not in L.__dict__: L.post = []
    n = int(r * 1.8)
    for i in range(n):
        f = (i + .5) / n * 2 - 1
        x0 = cx + f * r * .7; y0 = my - r * .45 * math.sqrt(max(0., 1 - f * f)) + 1
        h = r * (1.0 + .5 * hsh(i, 0, seed)) * (1 - .35 * f * f)
        x1 = x0 + f * h * .55 + (hsh(i, 3, seed) - .5) * 1.5; y1 = y0 - h
        col = STRAW[1] if f < -.2 else STRAW[2] if f < .4 else STRAW[3]
        if hsh(i, 1, seed) < .2: col = MOSS[1] if f < 0 else MOSS[2]
        steps = int(max(abs(x1 - x0), abs(y1 - y0))) + 1
        for k in range(steps + 1):
            q = k / steps
            L.post.append((round(x0 + (x1 - x0) * q * q ** .3), round(y0 + (y1 - y0) * q), col if q < .8 else STRAW[0] if f < .4 else STRAW[1]))
        if hsh(i, 2, seed) < .35:
            rr = flowers[i % len(flowers)]
            L.post += [(round(x1), round(y1) - 1, tones(rr)[0]), (round(x1), round(y1), rr[1]), (round(x1) + 1, round(y1), rr[2])]


def fern_frond(L, x0, y0, ang, ln, side_len=3, col=FERN, bend=1.2):
    """an arching frond: the stem leaves the ground at `ang` and curls outward; paired leaflets on every other step
    (the outline fills the 1 px gaps -> the comb reads), upper-left leaflets lit, tip a curled fiddle."""
    sgn = 1 if math.cos(ang) >= 0 else -1
    x, y = float(x0), float(y0)
    pts = []
    for i in range(int(ln) + 1):
        f = i / ln
        a = ang - sgn * bend * f * f
        pts.append((x, y, a)); x += math.cos(a); y -= math.sin(a)
    for i, (px_, py_, a) in enumerate(pts):
        L.px(round(px_), round(py_), col[2])
    for i, (px_, py_, a) in enumerate(pts):
        if 1 < i < len(pts) - 1 and i % 2 == 0:
            sl = max(1, round(side_len * min(1, 2.0 * (1 - i / len(pts)))))
            for side in (-1, 1):
                b = a + side * 1.0
                for k in range(1, sl + 1):
                    c = col[0] if (side > 0) == (sgn > 0) else col[1]
                    if a > math.pi / 2 + .3 or a < math.pi / 2 - .3: c = col[0] if side > 0 else col[1]
                    L.px(round(px_ + math.cos(b) * k), round(py_ - math.sin(b) * k), c)
    L.px(round(pts[-1][0]), round(pts[-1][1]), col[0])


SETCACHE = {}


def set_piece(kind):
    if kind in SETCACHE: return SETCACHE[kind]
    L = Layer()
    if kind == 'abuela-quilla':
        tussock(L, 14, 47, 8, 3)
        tussock(L, 26, 46, 5, 4)
        cs = [(80, 45, 6, 2.2), (78.5, 41.4, 4.6, 1.5), (81, 38.6, 3.6, 1.3), (79, 36.0, 2.6, 1.0), (80, 33.8, 1.4, .8)]   # apacheta cairn
        for j, (x_, y_, rx, ry) in enumerate(cs):
            sm = ball(L, x_, y_, rx, ry, STONE, lift=-.5, cast=1)[0]
            if j:                                                                       # ink seam where it sits
                ys_, xs_ = np.nonzero(sm); 
                for xq in np.unique(xs_):
                    L.px(xq, ys_[xs_ == xq].max() + 1, INK)
        tussock(L, 88, 47, 4, 5)
    elif kind == 'bracken-spurwing':
        fern_frond(L, 10, 44, 1.75, 10, 2); fern_frond(L, 14, 44, 1.25, 9, 2)
        lg, n_, s_ = tube(L, [(2, 44, 4.4), (14, 44.8, 4.4), (25, 45.5, 4.3)], WOOD, lift=-.3, cast=1)
        U, V = lc(14, 44)
        moss = lg & (YY < 43.5 + 1.2 * np.sin(XX * .7)) 
        overlay(L, moss, WOOD, MOSS)
        darken(L, lg & ~moss & (V % 3 == 0) & (hsh(U // 3, V, 41) < .6))                                   # bark grooves
        cap = mask_ell(25.5, 45.5, 2.4, 4.0)
        vol(L, cap, sphere_n(25.5, 45.5, 3, 4.5, .2, False, 0.), WOOD, bounce=False)
        rings = cap & (np.abs(np.hypot((XX - 25.5) * 1.6, YY - 45.5) - 2.2) < .6)
        overlay(L, cap, WOOD, K.KNOB); darken(L, rings)
        L.px(25, 45, K.KNOB[2])
        ball(L, 8, 40, 1.8, 1.1, CAPR, gloss=.6, lift=-.5); L.px(8, 41, CREAMR[1]); L.px(7, 40, CREAM)       # a tiny cap on the log
        fern_frond(L, 78, 47, 2.3, 10, 2, bend=1.); fern_frond(L, 86, 47, .85, 10, 2, bend=1.); fern_frond(L, 82, 47, 1.62, 14, 3, bend=.7)
    else:
        bs = ball(L, 84, 40, 9.5, 7.4, MOSS, lift=-.4, clip=(YY <= 47), cast=1)[0]
        curls(L, bs, MOSS, 84, 40, 51, .5)
        ball(L, 75, 44.5, 4.0, 3.4, MOSS, lift=-.4, cast=1)
        for j, (dx_, dy_) in enumerate(((-6, -3), (-2, -6), (3, -4), (7, -1), (-4, 1), (1, 0), (5, 3), (-8, 3), (-1, 4))):
            berry(L, 84 + dx_, 40 + dy_, EMBER if j % 3 else DUSK)
            if j % 3 == 1: bloom(L, 84 + dx_, 40 + dy_ - 1)
        for mx, my, rr in ((14, 44, 2.8), (20, 46, 2.0)):
            stem = mask_poly([(mx - .8, my), (mx + .5, my), (mx + .5, my + 2.5), (mx - .8, my + 2.5)])
            vol(L, stem, cone_n(stem), CREAMR, bounce=False)
            ball(L, mx, my - .5, rr, rr * .7, CAPR, lift=-.4, gloss=.6, clip=(YY < my + 1), cast=1)
            L.px(round(mx - 1), round(my - 1), CREAM)
        ball(L, 26, 46, 2.6, 1.7, STONE, lift=-.5)
    out = _outline(L, .1)
    SETCACHE[kind] = out
    return out


# ---------- perspective ground plane ----------
def p3_ground(img, s, kind):
    ys = np.arange(BANK, SW); d = (ys - HY + .5)[:, None]
    xx = (np.arange(SW) + .5)[None, :]
    X = (xx - SCX) / d; Wd = KZ / d - s
    rows = np.floor(Wd).astype(int); fz = Wd - rows
    lane_w = .62
    ax = np.abs(X)
    lane = ax < lane_w; rim = (ax < lane_w + .06) & ~lane
    cu = X / .19 + .5 * (rows % 2); col = np.floor(cu).astype(int); fx = cu - col
    lx = (fx - .5) * 2; ly = -(fz - .5) * 2
    hv = hsh(col, rows % 8, 71)
    T1, T2 = np.array(tones(STONE), np.uint8), np.array(tones(SANDR), np.uint8)
    lit = lx + ly
    kk = np.where(lit < -.75, 1, np.where(lit > .6, 3, 2))
    rowh = d * d / KZ
    kk = np.where(rowh < 1.3, 2, kk)
    stone = np.where((hv < .45)[..., None], T1[kk], T2[kk])
    gap = (lx / .86) ** 2 + (ly / .8) ** 2 > 1
    gap = np.where(rowh < 1.3, (fz < .3) & (np.broadcast_to(rowh, gap.shape) > .75), gap)
    mort = np.where((ly > 0)[..., None], np.array(MORTAR[1], np.uint8), np.array(MORTAR[0], np.uint8))
    mossgap = gap & (hsh(col * 3 + (lx > 0), rows % 8, 73) < .12)
    G = np.zeros(X.shape + (3,), np.uint8); G[:] = MOSS[1]
    seed = {'abuela-quilla': 1, 'bracken-spurwing': 4, 'auntie-mossbead': 7}[kind]
    # grass in hard perspective LOD bands: each band samples world cells sized to ~2-3 screen px
    # (cell depths .25 / .5 / 1 / 2 world units all divide the 8-unit loop period -> seamless)
    db = np.broadcast_to(d, X.shape)
    band = np.where(db >= 44, 0, np.where(db >= 30, 1, np.where(db >= 20, 2, 3)))
    czs = np.array([.25, .5, 1., 2.])[band]; dcs = np.array([50., 37., 25., 15.])[band]
    cw = 2.6 / dcs
    gu = np.floor(X / cw).astype(int); gv = np.floor(Wd / czs).astype(int) % np.round(PER / czs).astype(int)
    gh = hsh(gu, gv * 4 + band, 80 + seed)
    gtop = (Wd / czs - np.floor(Wd / czs)) > .5          # upper half of a cell (farther) -> lit tuft top
    G[gh < .16] = MOSS[0]
    G[(gh >= .16) & (gh < .24) & gtop] = MOSS[0]
    G[gh > .86] = MOSS[2]
    if kind == 'abuela-quilla':
        G[(gh > .66) & (gh <= .86)] = STRAW[1]; G[(gh > .66) & (gh <= .86) & ~gtop] = STRAW[2]
    elif kind == 'bracken-spurwing':
        G[(gh > .74) & (gh <= .86) & ~gtop] = MOSS[2]
    else:
        G[(gh > .8) & (gh <= .86) & gtop] = GOLD[0]
    out = G
    lan = np.where(gap[..., None], np.where(mossgap[..., None], np.array(MOSS[2], np.uint8), mort), stone)
    out = np.where(lane[..., None], lan, out)
    out = np.where(rim[..., None], np.array(MOSS[2], np.uint8), out)
    # perspective band: the back edge of the bank gets a 1 px dark lip, the far 3 bands take hard haze
    for j, y in enumerate(ys):
        f = fog_k(y - HY + .5)
        row = out[j]
        if f: row = mixc(row, HAZE, f)
        img[y] = row
    img[BANK - 1] = mixc(MOSS[2], HAZE, .5)


# ---------- world-anchored ground details (3 hard LOD sizes) ----------
DETAILS = {'abuela-quilla': ['ftuft', 'ftuft', 'tuft', 'pebble', 'ftuft'],
           'bracken-spurwing': ['fern', 'clover', 'pebble', 'fern', 'tuft', 'shroom'],
           'auntie-mossbead': ['berries', 'clover', 'leaf', 'shroom', 'tuft', 'berries']}


def _det_list(kind):
    rng = np.random.RandomState({'abuela-quilla': 11, 'bracken-spurwing': 12, 'auntie-mossbead': 13}[kind])
    out = []
    for i in range(12):
        side = -1 if i % 2 else 1
        out.append((side * (.76 + rng.rand() * .6), (i + rng.rand() * .8) * PER / 12, DETAILS[kind][i % len(DETAILS[kind])], i))
    for i in range(2):                                  # a couple of loose pebbles on the lane edge
        out.append(((-1 if i else 1) * (.42 + rng.rand() * .1), (i * 4 + 1.5 + rng.rand()), 'pebble', 20 + i))
    return out


def _detail(kind_, sz, i):
    """small RGBA sprite (anchor = bottom centre at (8, 13)); sz 3 = L, 2 = M, 1 = S."""
    c = np.zeros((16, 16, 4), np.uint8)

    def P(x, y, col):
        x, y = 8 + int(x), 13 + int(y)
        if 0 <= x < 16 and 0 <= y < 16: c[y, x, :3] = col; c[y, x, 3] = 255
    if kind_ in ('tuft', 'ftuft'):
        bl = {3: [(-2, -2, 4), (-1, -1, 6), (1, 1, 5), (2, 2, 3)], 2: [(-1, -1, 3), (0, 0, 4), (1, 1, 3)], 1: [(0, 0, 2), (1, 1, 1)]}[sz]
        for j, (dx, ln, h) in enumerate(bl):
            colb = (MOSS[0], MOSS[1], MOSS[1], MOSS[2])[min(j, 3)] if kind_ == 'tuft' else (MOSS[0], STRAW[1], MOSS[1], MOSS[2])[min(j, 3)]
            for k in range(h):
                P(dx + round(ln * k / max(h, 1)), -k, colb)
            if kind_ == 'ftuft' and sz > 1 and (j % 2 == 1 - (i % 2) or sz == 2 and j == 1):
                rr = (PETAL, CREAMR, GOLD)[(i + j) % 3]
                tx, ty = dx + ln, -h
                P(tx, ty, tones(rr)[0]); P(tx, ty + 1, rr[1])
                if sz == 3: P(tx + 1, ty, rr[1]); P(tx + 1, ty + 1, rr[2])
    elif kind_ == 'fern':
        n = {3: 6, 2: 4, 1: 2}[sz]
        for k in range(n):
            x = round(-k * .5 + (k * k) * .08); P(x, -k, FERN[2])
            if 0 < k < n - 1 and sz > 1:
                P(x - 1, -k, FERN[0]); P(x + 1, -k + 1, FERN[1])
                if sz == 3 and k < n - 2: P(x - 2, -k + 1, FERN[1]); P(x + 2, -k + 2, FERN[2])
        if sz == 1: P(1, 0, FERN[1])
    elif kind_ == 'clover':
        if sz == 1: P(0, 0, MOSS[0]); P(1, 0, MOSS[2])
        else:
            for (x, y) in ((-1, -1), (1, -1), (0, 0)) if sz == 3 else ((0, -1), (1, 0)):
                P(x * (sz - 1), y * (sz - 1), MOSS[0]); P(x * (sz - 1) + 1, y * (sz - 1), MOSS[1])
                if sz == 3: P(x * 2, y * 2 + 1, MOSS[1]); P(x * 2 + 1, y * 2 + 1, MOSS[2])
            if i % 3 == 0 and sz == 3: P(0, -4, CREAM); P(0, -3, PETAL[0])
    elif kind_ == 'pebble':
        if sz == 1: P(0, 0, STONE[1])
        else:
            w = 4 if sz == 3 else 3
            for x in range(w):
                P(x - w // 2, 0, STONE[2] if x < w - 1 else STONE[3])
                if sz == 3 or x < w - 1: P(x - w // 2, -1, STONE[0] if x == 0 else STONE[1])
    elif kind_ == 'shroom':
        if sz == 1: P(0, 0, CAPR[1])
        else:
            P(0, 0, CREAMR[1]); P(1, 0, CREAMR[2])
            if sz == 3: P(0, -1, CREAMR[1]); P(1, -1, CREAMR[2])
            cy = -2 if sz == 3 else -1
            for x in range(-1, 3) if sz == 3 else range(0, 2):
                P(x, cy, CAPR[1] if x < 1 else CAPR[2])
            if sz == 3:
                P(0, cy - 1, CAPR[0]); P(1, cy - 1, CAPR[1]); P(0, cy, CREAM)
    elif kind_ == 'berries':
        if sz == 1: P(0, 0, EMBER[1])
        else:
            P(-1, -1, MOSS[0]); P(0, -1, MOSS[1])
            for (x, y, rr) in ((0, 0, EMBER), (2, 0, DUSK)) if sz == 3 else ((0, 0, EMBER), (1, 0, DUSK)):
                if sz == 3:
                    P(x, y - 1, tones(rr)[0]); P(x + 1, y - 1, rr[1]); P(x, y, rr[1]); P(x + 1, y, rr[2])
                else:
                    P(x, y, rr[1])
    elif kind_ == 'leaf':
        if sz == 1: P(0, 0, GOLD[1])
        else:
            P(-1, 0, GOLD[0]); P(0, 0, GOLD[1]); P(1, -1 if sz == 3 else 0, GOLD[2])
            if sz == 3: P(0, -1, GOLD[0]); P(2, -1, EMBER[2])
    m = c[..., 3] > 0
    if sz > 1:
        ring = np.zeros_like(m)
        ring[1:] |= m[:-1]; ring[:-1] |= m[1:]; ring[:, 1:] |= m[:, :-1]; ring[:, :-1] |= m[:, 1:]
        ring &= ~m
        c[ring, :3] = INK; c[ring, 3] = 255
    return c


def p3_details(img, s, kind):
    items = []
    for X, W0, kd, i in _det_list(kind):
        for n in range(-1, 8):
            Z = W0 + n * PER + s
            if Z <= 0: continue
            d = KZ / Z; y = HY + d - .5
            if not (BANK + 1 <= y < SW + 8): continue
            sz = 3 if d >= 40 else 2 if d >= 26 else 1 if d >= 13 else 0
            if not sz: continue
            items.append((Z, int(round(SCX + X * d)), int(round(y)), kd, sz, i, d))
    for Z, x, y, kd, sz, i, d in sorted(items, key=lambda t: -t[0]):
        c = _detail(kd, sz, i); m = c[..., 3] > 0
        f = fog_k(d)
        ys_, xs_ = np.nonzero(m); gy, gx = ys_ - 13 + y, xs_ - 8 + x
        # contact shadow: down-right of the footprint, cool violet, on the ground only
        if sz > 1:
            sh = np.zeros_like(m); sh[1:, 1:] = m[:-1, :-1]; sh &= ~m
            sy, sx = np.nonzero(sh & (np.arange(16)[:, None] >= 12))
            sy, sx = sy - 13 + y, sx - 8 + x
            ok = (sy >= BANK) & (sy < SW) & (sx >= 0) & (sx < SW)
            img[sy[ok], sx[ok]] = mixc(img[sy[ok], sx[ok]], K.VIOLET, .3)
        ok = (gy >= BANK - 2) & (gy < SW) & (gx >= 0) & (gx < SW)
        cols = c[ys_[ok], xs_[ok], :3]
        if f: cols = mixc(cols, HAZE, f)
        img[gy[ok], gx[ok]] = cols


# ---------- light motes ----------
def p3_motes(img, t, kind):
    rng = np.random.RandomState(7)
    for i in range(9):
        x0, y0, p = 6 + rng.rand() * 84, 16 + rng.rand() * 44, rng.rand()
        a = 1.5 + rng.rand() * 2
        x = int(round(x0 + a * math.sin(TAU * (t + p))))
        y = int(round(y0 + 2 * math.sin(TAU * (t + p * 1.7) * 2) - 1.5 * math.cos(TAU * (t + p))))
        core = CREAM if i % 2 else GOLD[0]
        if not (0 < x < SW - 1 and 0 < y < SW - 1): continue
        tw = fr(2 * t + p) < .12
        if tw:
            for dx, dy in ((-1, 0), (1, 0), (0, -1), (0, 1)):
                img[y + dy, x + dx] = mixc(img[y + dy, x + dx], GOLD[0], .6)
        img[y, x] = core


def scene_frame(c, k, mode, kind):
    n = N_WALK if mode == 'walk' else N_IDLE
    t = k / n
    s = p3_scroll(k, mode)
    img = p3_backdrop(kind)
    sp = set_piece(kind)
    p3_ground(img, s, kind)
    m = sp[..., 3] > 0
    img[m] = sp[m, :3]
    p3_details(img, s, kind)
    p3_motes(img, t, kind)
    ground_cast(img, c, 16, 4)
    put_sprite(img, c, 16, 4)
    return img


# ============================== output ==============================
def run(cmd):
    subprocess.run(cmd, check=True)


def badge(src, dst):
    run([sys.executable, os.path.join(HERE, 'circle_fade_gifs.py'), src, dst, '4', '.72'])


def read_rgba(path):
    from PIL import ImageSequence
    im = Image.open(path)
    return [np.array(f.convert('RGBA')) for f in ImageSequence.Iterator(im)], [f.info.get('duration', 80) for f in ImageSequence.Iterator(Image.open(path))]


def save_rgba_gif(frames, path, durs):
    """shared palette (<=255 colours + index 255 transparent), then a lossless ImageMagick frame optimise if it is
    smaller and decodes to the identical frames (keeps the lineup well under the size budget)."""
    raw = np.stack(frames); op = raw[..., 3] > 127
    cols, inv = np.unique(raw[..., :3][op].reshape(-1, 3), axis=0, return_inverse=True)
    if len(cols) > 255:      # merge the closest (luma-weighted) pairs, rarer colour into the commoner one, like save_gif
        cnt = np.bincount(inv.ravel(), minlength=len(cols)).astype(float); C = cols.astype(float)
        D = ((C[:, None] - C[None]) ** 2 * (.3, .59, .11)).sum(-1); D[np.diag_indices(len(C))] = 1e9
        rep = np.arange(len(cols)); alive = np.ones(len(cols), bool)
        while alive.sum() > 255:
            i, j = np.unravel_index(D.argmin(), D.shape)
            if cnt[i] < cnt[j]: i, j = j, i
            rep[rep == j] = i; cnt[i] += cnt[j]; alive[j] = False; D[j, :] = 1e9; D[:, j] = 1e9
        keep = np.flatnonzero(alive); lut = np.zeros(len(cols), int); lut[keep] = np.arange(len(keep))
        inv = lut[rep][inv.ravel()]; cols = cols[keep]
    idx = np.full(op.shape, 255, np.uint8); idx[op] = inv.ravel()
    pal = cols.astype(np.uint8).ravel().tolist(); pal += [0] * (768 - len(pal))
    ims = []
    for k in range(len(frames)):          # lossless delta: pixels equal to the previous frame go transparent (disposal 1)
        q = idx[k].copy()
        if k: q[(idx[k] == idx[k - 1])] = 255
        im = Image.fromarray(q, 'P'); im.putpalette(pal); im.info['transparency'] = 255; ims.append(im)
    ims[0].save(path, save_all=True, append_images=ims[1:], duration=durs, loop=0, disposal=1, transparency=255, optimize=False)


def sheets(keys_all, sp, out):
    os.makedirs(sp, exist_ok=True)
    M.contact_sheets(keys_all, sp)
    # badge sheet: first walk frame of each badge on cream / dark / blue at 100/50/25 %
    bg = [(240, 230, 208), (34, 28, 44), (84, 120, 190)]
    rows = []
    for name, _, _ in NPCS:
        fs, _ = read_rgba(os.path.join(out, name + '-walk-badge.gif'))
        a = fs[3]
        rows.append(a)
    for pct, f in (('100', 1), ('50', 2), ('25', 4)):
        strip = []
        for col in bg:
            tiles = []
            for a in rows:
                im = Image.fromarray(a)
                if f > 1: im = im.resize((im.width // f, im.height // f), Image.BOX)
                base = Image.new('RGBA', im.size, col + (255,)); base.alpha_composite(im); tiles.append(np.array(base))
            strip.append(np.concatenate(tiles, 1))
        Image.fromarray(np.concatenate(strip, 0)).convert('RGB').save(os.path.join(sp, 'badges-%s.png' % pct))


def main(out, sp=None):
    os.makedirs(out, exist_ok=True)
    keys_all, idle_f, walk_f = [], {}, {}
    for name, label, fn in NPCS:
        idle_f[name] = [cell(fn(i / N_IDLE, 'idle'), shadow=False) for i in range(N_IDLE)]
        walk_f[name] = [cell(fn(i / N_WALK, 'walk'), shadow=False) for i in range(N_WALK)]
        keyc = [cell(fn(t, 'idle'), shadow=False) for t in IDLE_KEYS] + [cell(fn(t, 'walk'), shadow=False) for t in WALK_KEYS]
        keys_all.append((name, keyc))
        o, i = shadow_mask(); st = []
        for c in keyc:
            c2 = c.copy(); free = c2[..., 3] == 0
            shd = np.zeros_like(c2); shd[o] = SHA + (255,); shd[i] = SHB + (255,)
            c2[free] = shd[free]; st.append(c2)
        Image.fromarray(np.concatenate(st, 1), 'RGBA').save(os.path.join(out, '%s-strip.png' % name))
        tmp = os.path.join(out, '_ase'); os.makedirs(tmp, exist_ok=True)
        try:
            p = export_aseprite(name, keyc, tmp)
            if p: shutil.move(p, os.path.join(out, name + '.aseprite'))
        except Exception:
            pass
        shutil.rmtree(tmp, ignore_errors=True)
        for mode, cells, n, ms in (('idle', idle_f[name], N_IDLE, idle_ms(N_IDLE)), ('walk', walk_f[name], N_WALK, walk_ms(N_WALK))):
            frames = [scene_frame(cells[k], k, mode, name) for k in range(n)]
            g = os.path.join(out, '%s-%s.gif' % (name, mode))
            pth, nc = save_gif(frames, g, 4, ms)
            badge(g, os.path.join(out, '%s-%s-badge.gif' % (name, mode)))
            print(pth, nc, os.path.getsize(pth))
    # lineup: three walking badges side by side (quarter-cycle phase offsets so the feet do not march)
    off = [0, 11, 21]
    frames = []
    for k in range(N_WALK):
        tiles = []
        for j, (name, _, _) in enumerate(NPCS):
            f = scene_frame(walk_f[name][(k + off[j]) % N_WALK], k, 'walk', name)
            tiles.append(np.kron(f, np.ones((4, 4, 1), np.uint8)))
        frames.append(np.concatenate(tiles, 1))
    tmpg = os.path.join(out, '_lineup.gif')
    save_gif([f[::4, ::4] for f in frames], tmpg, 4, walk_ms(N_WALK))   # native lineup frames at x4
    # fade each 96x96 tile separately so each reads as its own badge
    bad = []
    for j in range(3):
        tj = [f[:, j * 384:(j + 1) * 384] for f in frames]
        tg = os.path.join(out, '_t%d.gif' % j)
        save_gif([t[::4, ::4] for t in tj], tg, 4, walk_ms(N_WALK)); badge(tg, tg + '.b.gif')
        bad.append(read_rgba(tg + '.b.gif')[0]); os.remove(tg); os.remove(tg + '.b.gif')
    os.remove(tmpg)
    comp = [np.concatenate([bad[j][k] for j in range(3)], 1) for k in range(N_WALK)]
    lp = os.path.join(out, 'npc3-lineup-badge.gif')
    save_rgba_gif(comp, lp, walk_ms(N_WALK)); print(lp, os.path.getsize(lp))
    if sp: sheets(keys_all, sp, out)


if __name__ == '__main__':
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    out = args[0] if args else 'art-creator-guide-v2/sprites/npc3/live'
    sp = args[1] if len(args) > 1 and args[1] != '.' else '/tmp/claude-0/-home-user-gnome-venture/c55a2b2a-2107-58c9-8358-79bf9c79d833/scratchpad'
    main(out, sp)
