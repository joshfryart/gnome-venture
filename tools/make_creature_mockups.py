#!/usr/bin/env python3
"""Gnome Venture creature mockups: Glimmer Mite (32), Thornback Hound (64), Hollow Stag (96), Marrow Warden (160).
Hard pixels only, 1px warm-ink outline, Hearth Pop ramps + the 3D volume kit and light rig imported from
tools/make_guide_mockups_v2.py (never edited; its canvas size globals are re-pointed per creature by `canvas()`).
Run: python3 tools/make_creature_mockups.py art-creator-guide-v2/creatures/live .
Writes creature-<small|medium|large|boss>.gif and creature-lineup.gif (shared pixel scale, shared ground, gnome reference).

PASS 0 (first draft): silhouettes + flat-ish colour blocking, 2-bone idle motion (bob, breathe, blink, flutter, stomp),
basic shared-ground lineup, output writer.
PASS 1 (form and light): every part is a real volume lit per pixel from a normal field and snapped to the kit's
6 crisp tones (spec / hi / base / shade / deep terminator / bounce). Merged ellipsoid blobs (`blob`) give torsos, heads
and snouts one continuous form with a hard crease where masses meet; limbs, necks, antlers and the serpent coil are
kit tubes; caps, horns and the stump are cones; sockets and the stag's ribcage hollow are concave bowls. Contact AO
(`cast`) where parts overlap, quantised self-shadows (head over mane, mane over back, torso over legs).
Light rig per creature: key light upper-left (baked in the bands) -> each creature's own glow as a hard 2-band coloured
point light on its own surface (mite dust glimmer, hound chest lantern, stag rib lanterns + hoof runes, warden central eye,
stump hollow and glyph ring) -> cool lilac rim on the lower-right silhouette. Emissive parts (eyes, lanterns, runes,
glyphs, dust) ignore all shading. On the ground: a projected key-light cast shadow (hard contact core + cast band, falling
lower-right like the light) and each glow's coloured, 3-band spill; big glows also ring the background with hard halos.
PASS 2 (life, face and presence): weight-matched timing on the kit's motion curves (keys / flap / breath / lid / dart /
h2 / squash) plus a damped `spring` for impacts. Mite: fast 8-beat flap (power stroke, eased recovery), squash/stretch
from its bob, antennae and dust trail drawn from where it WAS (follow-through), eye-darts, eased blinks; quirk: a
wind-up -> ACHOO glimmer-dust sneeze (> < eyes, open mouth, recoil). Hound: anticipation head-lift -> nose to the ground,
sniff-sniff twitch frames (nostril flare, lantern gulps), snap up with overshoot, ear flick, whip-lag tail lash, caps and
mane rippling after the body, focus/wide brows; quirk: its third eye keeps its own hours. Stag: rear-up anticipation,
slow paw raise, 2-frame slam, squash + dust ring, then body -> head -> moss -> antlers ring out on successively later
springs; heavy sleepy lid, scowl on the wind-up; quirks: lazy moss-chewing and rib lantern-eyes that look around on
their own. Warden: one huge eased breath per loop (coils swell bottom-up, head/horns/ring lag), fronds drag behind the
head and curl on the inhale, 12-slot ring creeps 1/6 turn per loop with every eye tracking a wandering target and
glyphs rewriting on the exhale, calm eye that never darts (content lower-lid squint), sigh mouth + motes; quirk: the
four face-eyes blink in a ripple. Line-work (ink_px, faces) is tagged so the light rig never tints it.
PASS 3 (scene, scale and FX): each creature gets a themed close-up set (mite: dusk spore meadow with glowing puffs
pooling light on the grass; hound: root-tangled glade with roots snaking across the floor and green-gold shafts; stag:
moonlit hollow with banded moon, ground mist and a stomp that shakes the camera and runs dust + rune rings out along the
floor; warden: cavern with stalactites, a spiral portal behind it, light shafts with falling dust, aura pulses and a
glyph ring lying on the floor around the coil). All sets are layered sky -> far -> perspective floor (world-space
pattern, 4 hard fog bands) -> mid (watcher eyes) -> rays / mist -> props + back FX -> creature (untouched, highest
contrast) -> front FX -> kit-shaded near framing layer, with camera parallax; backgrounds snap to one fixed palette per
scene. The lineup is a scale-comparison scene: shared tiled perspective ground, parallax dusk backdrop, the 48px gnome,
a measuring post (notch per 8px, number per 32px) and two-row nameplates with heights. GIF frames now store only
changed pixels (transparent index) so the scenes stay small.
PASS 4 (polish and material texture): hand-pixelled material marks that are 1-tone steps on each pixel's own band and
are indexed in the part's own space (rounded anchor coords, a limb's arc/cross space, angle bins round a blob), so they
follow the form and never crawl: bark grain bowing round the barrels with carved cracks (lit lower lip) and knots, root
fibre + knuckle rings down legs/tail/coil, moss cushions (shadow crescent + lit crown) on mane, back, neck, coil bands
and the warden's crown, stray single-pixel sprigs/rootlets/velvet on silhouettes, mushroom wax warts, gill ticks and
stem skirts, antler ridges, moth-wing scale rows + fringe (kit wing), lantern panes and glass rims, hoof growth rings,
chipped rune-stones, iris fibres and a wet line on the warden's eye, cream wet-glints on the small eyes. Polish: the
mite's under-glow narrowed so its face reads clean. A run into a directory named `final` also writes
creature-<size>-strip.png (6 native frames) and, when the Aseprite CLI runs headless, creature-<size>.aseprite.
"""
import math, os, sys
import numpy as np
from PIL import Image, ImageDraw

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), '.'))
import make_guide_mockups_v2 as K

TAU = math.tau
INK, CREAM = K.INK, K.CREAM
EMBER, GOLD, MOSS, SEA, DUSK, PETAL, WOOD, STONE = K.EMBER, K.GOLD, K.MOSS, K.SEA, K.DUSK, K.PETAL, K.WOOD, K.STONE
BARK, EYEW, ORB = K.BARK, K.BEARD, K.ORB
N = 32            # frames per loop, every creature, so the lineup loops seamlessly
MS = 80
BG = K.hx('#3b2d5a'); GROUND = K.hx('#32264d'); SHADOW = K.hx('#241a3a')
CAST, CONTACT = K.hx('#281e42'), K.hx('#1e1631')          # ground shadow: cast band, contact core (cool violet, never black)
RIM = K.hx('#b9a6f0')                                       # cool lilac moon rim
SIZES = dict(small=32, medium=64, large=96, boss=160)
FRAME = dict(small=40, medium=80, large=120, boss=192)      # solo frame (creature canvas + room for its ground + shadow)
SAVE_SCALE = dict(small=10, medium=5, large=4, boss=2)      # -> 400 / 400 / 480 / 384 px
NAMES = dict(small='GLIMMER MITE', medium='THORNBACK HOUND', large='HOLLOW STAG', boss='MARROW WARDEN')
ROOT = K.ramp('#a07a5a', '#6e5040', '#4a3436', '#2c1e28')       # dark root-bark (Hearth Pop wood pushed to violet)
HORN = K.ramp('#d8c8a8', '#a8927a', '#76606a', '#463848')
HOLLOW = K.ramp('#54407e', '#3a2c66', '#281e4c', '#181232')     # the stag's ribcage hollow (dark, so the lanterns sing)       # pale antler / root-tip bone
NOSEK = K.ramp('#8a6a8e', '#4f3850', '#2b1c26', '#1e131c')      # ink-dark wet nose (spec = cream glint)
SOCK = K.ramp('#6e5040', '#4a3436', '#2c1e28', '#1c1220')       # hollows / sockets (concave)
DUST = K.ramp('#c8b6d8', '#9a88b4', '#6c5c8c', '#463a66')         # kicked-up floor dust (cool, matches the ground)
SH_SX, SH_SY = .42, .13                                         # cast-shadow projection: px right / px down per px of height

# ---------------------------------------------------------------- tiny kit
def sm(x): x = max(0., min(1., x)); return x * x * (3 - 2 * x)
def wave(t, k=1, ph=0.): return math.sin(TAU * (t * k + ph))
def lerp(a, b, f): return a + (b - a) * f
def blink_at(t, centers=(.18, .70), w=.035): return any(abs((t - c + .5) % 1 - .5) < w for c in centers)

def canvas(n):
    """point the kit's canvas globals (S, XX, YY) at an n x n sprite and return a fresh kit Layer."""
    K.S = n; K.YY, K.XX = np.mgrid[0:n, 0:n].astype(float)
    return K.Layer()

def ell_n(cx, cy, rx, ry, rz):
    """mask, height and normals of an ellipsoid (rz = depth toward the viewer)."""
    u, v = (K.XX - cx) / (rx + .5), (K.YY - cy) / (ry + .5)
    q = 1 - u * u - v * v; m = q > 0; w = np.sqrt(np.clip(q, .02, 1))
    nx, ny, nz = u / (rx + .5), v / (ry + .5), w / (rz + .5)
    l = np.sqrt(nx * nx + ny * ny + nz * nz)
    return m, np.where(m, rz * w, -1e9), (nx / l, ny / l, nz / l)

def blob(L, ells, r, clip=None, **kw):
    """one continuous form from several ellipsoids (cx, cy, rx, ry[, rz]): the highest surface wins per pixel, so masses
    merge with a hard crease (a natural terminator) where they meet. Shaded with the kit bands."""
    H = np.full(K.XX.shape, -1e9); NX = np.zeros_like(H); NY = NX.copy(); NZ = np.ones_like(H)
    for e in ells:
        cx, cy, rx, ry = e[:4]; rz = e[4] if len(e) > 4 else min(rx, ry)
        m, h, (nx, ny, nz) = ell_n(cx, cy, rx, ry, rz)
        s = h > H; H = np.where(s, h, H); NX = np.where(s, nx, NX); NY = np.where(s, ny, NY); NZ = np.where(s, nz, NZ)
    m = H > -1e8
    if clip is not None: m &= clip
    K.shade_field(L, m, NX, NY, NZ, r, **kw); return m

def tube(L, pts, r, far=False, **kw):
    m, n, s = K.tube_field(pts)
    if far: kw['off'] = np.where(m, 1, 0)
    K.shade_field(L, m, *n, r, **kw); return m, s

def cone(L, pts, r, tilt=0., **kw):
    m = K.mask_poly(pts); n = K.cone_n(m, tilt)
    K.shade_field(L, m, *n, r, **kw); return m

def pillow(L, m, r, R=3., **kw):
    n = K.pillow_n(m, R); K.shade_field(L, m, *n, r, **kw); return m

def bowl(L, cx, cy, rx, ry, r, **kw):
    """concave hollow: the upper-left inner wall falls into shadow, the lower-right wall catches the key light."""
    return K.shaded_sphere(L, cx, cy, rx, ry, r, concave=True, spec=False, rim=False, **kw)[0]

def emit(L, fn, *a):
    L.emitting = True; fn(*a); L.emitting = False

def orb(L, x, y, r, rmp=GOLD, hot=CREAM):
    """emissive glow orb: hard concentric bands (deep rim -> base -> hi -> hot core offset up-left)."""
    L.emitting = True
    L.ell(x, y, r, r, rmp[2]); L.ell(x, y, max(.5, r - 1), max(.5, r - 1), rmp[1])
    if r >= 2.5: L.ell(x - .5, y - .5, max(.5, r - 2.2), max(.5, r - 2.2), rmp[0])
    L.px(round(x - r * .35), round(y - r * .35), hot)
    L.emitting = False

def glow_eye(L, x, y, col, blink=False, look=0, w=3, h=2, lid=INK, lidv=0., tilt=0, lift=0, lidc=None):
    """designed small creature eye: emissive iris block, lid-shadow top row, ink slit pupil, cream glint; blink = ink lid.
    pass 2: lidv 0..1 is an eased lid (>.35 = upper lid drops over the top row in lidc with an ink lash, >.8 = shut);
    the brow line tilts (+1 = inner/front end down: focus, -1 = up: soft/curious) and lifts (surprise)."""
    x, y = int(round(x)), int(round(y))
    lift = int(round(lift))
    by_ = y - 1 - lift
    if blink or lidv > .8:
        L.line(x, y + (h > 1), x + w - 1, y + (h > 1), INK); L.px(x - 1, y + (h > 1) - 1, INK)    # shut: lash curve
        L.line(x - 1, by_, x + w - 1, by_ + (1 if tilt > 0 else 0), lid); return
    L.emitting = True
    L.rect(x, y, x + w - 1, y + h - 1, col[1]); L.rect(x, y, x + w - 1, y, col[2])
    px_ = x + w // 2 + look
    L.rect(px_, y, px_, y + h - 1, INK); L.px(x, y, CREAM if w >= 3 and px_ > x else col[0]); L.px(x + w - 1, y + h - 1, col[0])
    L.emitting = False
    if lidv > .35 and h > 1:
        L.rect(x, y, x + w - 1, y, lidc or lid); L.line(x, y + 1, x + w - 1, y + 1, INK) if lidv > .62 else None
        L.px(px_, y + 1, INK)
    # brow: an ink bar w+1 long; tilt drops its front (right / snout) end
    for i in range(w + 1):
        u = i / w; L.px(x - 1 + i, by_ + int(round(tilt * (u - .5) * 1.4 + .01)) + (1 if lift < 0 else 0), lid)

def big_eye(L, cx, cy, rx, ry, iris, ir, blink=False, look=(0, 0), lid=None, lidc=None, low=0.):
    """volumetric eyeball (lit as a glossy sphere) with an emissive banded iris, ink pupil and 2 glints.
    lid 0..1: upper lid (lidc ramp) covering that share of the ball, with its own cast shadow on the eye.
    pass 2: lid >= .92 shuts the eye (eased blinks drive lid through the in-betweens); low 0..1 raises a lower lid
    (content squint / smile-eye)."""
    if lid is not None and lid >= .92: blink = True
    m, _ = K.shaded_sphere(L, cx, cy, rx, ry, EYEW)
    if blink:
        K.shaded_sphere(L, cx, cy, rx, ry, lidc or MOSS)
        L.line(cx - rx + 1, round(cy + ry * .25), cx + rx - 1, round(cy + ry * .25), INK); return m
    ix, iy = cx + look[0], cy + look[1] + ry * .08
    L.emitting = True
    L.ell(ix, iy, ir, ir, iris[2]); L.ell(ix + .4, iy + .5, ir - 1, ir - 1, iris[1])
    if ir >= 5:                                                         # pass 4: iris fibres (ride the iris)
        for k in range(12):
            an = TAU * (k + .5) / 12
            for rr in (ir * .62, ir * .82):
                L.px(round(ix + math.cos(an) * rr), round(iy + math.sin(an) * rr), iris[2] if k % 2 else iris[0])
    L.ell(ix + ir * .35, iy + ir * .4, max(.5, ir * .38), max(.5, ir * .3), iris[0])   # lower-right iris catchlight
    pr = max(.6, ir * .45); L.ell(ix, iy, pr, pr, INK)
    gx, gy = round(ix - ir * .5), round(iy - ir * .55)
    L.px(gx, gy, CREAM); L.px(gx + 1, gy, CREAM)
    if ir >= 4: L.px(gx, gy + 1, CREAM); L.px(round(ix + ir * .45), round(iy + ir * .2), CREAM)
    if rx >= 8:                                                         # pass 4: wet line on the lower rim of the ball
        wy = round(cy + ry * .78); L.px(round(cx - rx * .38), wy, CREAM); L.px(round(cx - rx * .38) + 1, wy + (ry >= 8), CREAM)
    L.emitting = False
    if lid:
        lm = m & (K.YY < cy - ry + 2 * ry * lid)
        K.shade_field(L, lm, *K.sphere_n(cx, cy, rx, ry), lidc or MOSS)
        edge = lm & ~K.shift(lm, 0, -1)
        a = L.arr(); a[edge & m, :3] = INK; L.put(a)
        K.darken(L, K.shift(edge, 0, 1) & m & ~lm)                     # lid casts a row of shadow on the ball
        if low > .05:
            bm = m & (K.YY > cy + ry - 2 * ry * low) & ~lm
            K.shade_field(L, bm, *K.sphere_n(cx, cy, rx, ry), lidc or MOSS)
            be = bm & ~K.shift(bm, 0, 1); a = L.arr(); a[be, :3] = INK; L.put(a)
    else:
        K.darken(L, m & (K.YY < cy - ry * .55) & ~K.emissive(L))       # brow shadow on the top of the ball
    return m

def ink_px(L, x, y, c=INK):
    x, y = int(round(x)), int(round(y))
    if 0 <= x < K.S and 0 <= y < K.S:
        a = L.arr(); a[y, x] = (*c, 255); L.put(a)
        e = K.emarr(L); e[y, x] = 2; K.emput(L, e)            # line-work: tagged so the light rig never tints it

def dodge(c, col, k):
    """warm coloured light that keeps saturation: multiply-dodge by the light colour plus a little of it added
    (dark violet goes plum-warm, wood goes honey, never chalky grey like a plain screen)."""
    return tuple(int(min(255, c[i] * (1 + 2.2 * col[i] / 255 * k) + col[i] * k * .22)) for i in range(3))

def plight(L, x, y, col, R, h=6., k=(.55, .3), cut=(.42, .12), mask=None, wrap=0.):
    """the kit's point light (lambert from stored normals x radial falloff, 2 hard bands) with the dodge tint."""
    ok = K.solid(L) & ~K.emissive(L)
    if mask is not None: ok &= mask
    Nn = K.normals(L); dx, dy = x - K.XX, y - K.YY; l = np.sqrt(dx * dx + dy * dy + h * h)
    d = (Nn[..., 0] * dx + Nn[..., 1] * dy + Nn[..., 2] * h) / l
    I = np.clip(d + wrap, 0, 1) * np.clip(1 - np.hypot(dx, dy) / max(R, 1), 0, 1)
    b1 = ok & (I > cut[0]); b2 = ok & (I > cut[1]) & ~b1
    K.recolor(L, b1, lambda c: dodge(c, col, k[0])); K.recolor(L, b2, lambda c: dodge(c, col, k[1]))

def light(L, glows, rim=True, rimk=(.3, .14)):
    """the creature's own glows as hard 2-band coloured point lights on its surface, then the cool rim."""
    for g in glows:
        if g.get('self', True):
            plight(L, g['x'], g['y'], g['col'], g['R'], h=g.get('h', 5.), k=g.get('k', (.55, .28)),
                          cut=g.get('cut', (.42, .14)), wrap=g.get('wrap', .15), mask=g.get('mask'))
    if rim: K.rim_light(L, RIM, k=rimk[0], k2=rimk[1])

class Sprite:
    def __init__(s, L, feet, glows):
        s.a = L.arr().copy(); s.em = K.emissive(L).copy(); s.feet = feet; s.glows = glows
        s.H, s.W = s.a.shape[:2]

def G(x, y, col, R, k=1., **kw):
    d = dict(x=x, y=y, col=col, R=R, gk=k); d.update(kw); return d

# ---------------------------------------------------------------- pass 2 motion helpers
def spring(t, t0, lag=0., k=7., f=2.2, span=.55):
    """damped impact spring: 1 at the hit (t0 + lag), rings down with decaying cosine; 0 outside span (loop-safe)."""
    d = (t - t0 - lag) % 1
    return math.exp(-d * k) * math.cos(TAU * d * f) if d < span else 0.

def pmouth(L, x, y, shape, lit=None, tongue=None):
    """tiny pixel mouths for small faces: smile (v), ooh (1x2), o (3x2 open), flat."""
    x, y = int(round(x)), int(round(y))
    if shape == 'smile':
        L.px(x - 1, y, INK); L.px(x, y + 1, INK); L.px(x + 1, y, INK)
    elif shape == 'ooh':
        L.px(x, y, INK); L.px(x, y + 1, INK)
    elif shape == 'o':
        L.rect(x - 1, y, x + 1, y + 1, INK); L.px(x, y + 1, tongue or PETAL[1])
    else:
        L.line(x - 1, y, x + 1, y, INK)
    if lit: L.px(x, y + 2, lit)

# ---------------------------------------------------------------- pass 4 material-texture kit
# Every mark is a 1-tone step on the pixel's CURRENT band (K.grain / K.overlay), so the light bands survive, and every
# pattern is indexed in the part's own space - integer coords off the part's rounded anchor (K.lc), a limb's own
# (arc, cross) space (tube_uv), or an angle bin round a blob - so it rides the part and never crawls. Applied right
# after a part is shaded and before the light rig, so self-shadows, glows and the rim fall across the texture.
def tube_uv(pts, L0):
    """a limb's own space: A = distance along it (px of its NOMINAL length L0, so stretch never slides the pattern),
    C = signed px across it (0 on the centre line)."""
    best = np.full(K.XX.shape, 1e9); A = np.zeros_like(best); C = np.zeros_like(best); n = len(pts)
    for i in range(n - 1):
        (x0, y0, w0), (x1, y1, w1) = pts[i], pts[i + 1]
        vx, vy = x1 - x0, y1 - y0; ll = vx * vx + vy * vy + 1e-9; ln = math.sqrt(ll)
        tt = np.clip(((K.XX - x0) * vx + (K.YY - y0) * vy) / ll, 0, 1)
        dx, dy = K.XX - (x0 + tt * vx), K.YY - (y0 + tt * vy)
        dist = np.hypot(dx, dy) - (w0 + (w1 - w0) * tt); sel = dist < best
        best = np.where(sel, dist, best); A = np.where(sel, (i + tt) / (n - 1) * L0, A); C = np.where(sel, (dy * vx - dx * vy) / ln, C)
    return A, C

def fibre(A, C, seed=0, gap=2, ln=5, keep=.7):
    """root fibre / fur strands: broken lines running ALONG a limb (lanes every `gap` px across, staggered dashes)."""
    lane = np.round(C).astype(np.int64); a = np.floor(A).astype(np.int64)
    q = a + (K.hsh(lane, 0, seed) * 97).astype(np.int64)
    return (lane % gap == 0) & ((q % (ln + 2)) < ln) & (K.hsh(lane, q // (ln + 2), seed + 1) < keep)

def bark(U, V, hw, seed=0, gap=3, ln=7, keep=.75):
    """bark grain on a barrel: broken lines along the body that bow like latitudes, so they wrap the round form."""
    Vb = np.round(V / np.sqrt(np.clip(1 - (U / hw) ** 2 * .7, .25, 1))).astype(np.int64)
    q = U + (K.hsh(Vb, 0, seed) * 53).astype(np.int64)
    return (Vb % gap == 0) & ((q % (ln + 3)) < ln) & (K.hsh(Vb, q // (ln + 3), seed + 1) < keep)

def scallop(U, V, seed=0, keep=.8):
    """moss clumps: little cushions in a brick lay - a shadow crescent under/right of each, a lit dot on its crown."""
    r = (V // 3) % 2; u = (U + r * 2) % 4; v = V % 3
    ok = K.hsh((U + r * 2) // 4, V // 3, seed) < keep
    return ok & (((v == 2) & ((u == 1) | (u == 2))) | ((v == 1) & (u == 3))), ok & (v == 0) & (u == 1)

def mossy(L, m, U, V, r=MOSS, seed=0, keep=.8):
    d, l = scallop(U, V, seed, keep); ti = K.tone_idx(L, r)
    K.darken(L, m & d & np.isin(ti, (0, 1, 2, 3))); K.lighten(L, m & l & np.isin(ti, (2, 3, 4)))

def crack(L, m, segs, r, lip=True):
    """a carved split: 2 tones down, with a lit lip on its lower-right edge where the key light catches the wood."""
    c = K.mask_lines(segs) & m; ti = K.tone_idx(L, r)
    if lip: K.lighten(L, K.shift(c, 1, 1) & m & ~c & np.isin(ti, (2, 3, 4)))
    K.darken(L, c & (ti >= 0) & (ti <= 3), 2); K.darken(L, c & (ti >= 4))

def knot(L, m, x, y, r):
    """a bark knot: dark ring, lit eye."""
    x, y = int(round(x)), int(round(y)); ring = np.zeros(K.XX.shape, bool); eye = ring.copy(); n = K.S
    for dx, dy in ((0, -1), (-1, 0), (1, 0), (0, 1), (-1, -1), (1, 1)):
        if 0 <= x + dx < n and 0 <= y + dy < n: ring[y + dy, x + dx] = True
    if 0 <= x < n and 0 <= y < n: eye[y, x] = True
    ti = K.tone_idx(L, r); K.darken(L, ring & m & (ti >= 0) & (ti <= 3)); K.lighten(L, eye & m & (ti >= 2))

def grow(L, m, pick):
    """stray fuzz: chosen free pixels touching part m take the colour (and normal) of the pixel they grow from."""
    a = L.arr(); free = a[..., 3] == 0; done = np.zeros_like(m)
    for dx, dy in ((0, -1), (1, 0), (-1, 0), (0, 1)):
        sel = pick & free & K.shift(m, dx, dy) & ~done
        if sel.any():
            ys, xs = np.nonzero(sel); a[ys, xs] = a[ys - dy, xs - dx]; L.N[ys, xs] = L.N[ys - dy, xs - dx]; done |= sel
    L.put(a); e = K.emarr(L); e[done] = 0; K.emput(L, e); return done

def fuzz_blob(L, m, cx, cy, n, dens=.3, seed=0, where=None):
    """single stray fibres on a blob's silhouette at fixed ANGLES round its centre (n bins ~ its perimeter in px)."""
    key = np.floor((np.arctan2(K.YY - round(cy), K.XX - round(cx)) / TAU + .5) * n).astype(np.int64)
    pick = K.dilate(m) & ~m & (K.hsh(key, 0, seed) < dens)
    if where is not None: pick &= where
    return grow(L, m, pick)

def fuzz_tube(L, m, A, C, dens=.25, seed=0, side=0, step=1.):
    """stray fibres / velvet along a limb's silhouette at fixed stations of its own length (side: +1 / -1 / 0 both)."""
    sd = (C > 0).astype(np.int64)
    pick = K.dilate(m) & ~m & (K.hsh(np.floor(A / step).astype(np.int64), sd, seed) < dens)
    if side: pick &= (C > 0) if side > 0 else (C < 0)
    return grow(L, m, pick)

def facets(L, x, y, r, rmp=GOLD):
    """glass lantern: a lead line splits the pane, the lower-right facet drops a tone, a cream streak rides the glass
    on the upper left and a bright rim catches on the lower right (emissive: the glow ignores the key light)."""
    x, y = int(round(x)), int(round(y)); q = int(round(r * .55)); L.emitting = True
    for k in range(-q, q + 1): L.px(x + 1, y + k, rmp[2])
    for k in range(1, q + 1): L.px(x + 1 + k, y + 1, rmp[2])
    L.px(x - q, y - q + 1, CREAM); L.px(x - q + 1, y - q, CREAM)
    L.px(x + q, y + q - 1, rmp[0]); L.px(x + q - 1, y + q, rmp[0])
    L.emitting = False

# ---------------------------------------------------------------- 1 SMALL: Glimmer Mite (32px)
FEET_S = 28
# quirk: it sneezes its own glimmer dust. eased timeline (0..1 loop): .36-.47 wind-up (stretch tall, eye squeezes,
# 'ooh'), .48 ACHOO (squash, recoil, eye shut, open mouth, burst of gold dust), .50-.66 recover with overshoot.
SNZ = [(0, 0), (.34, 0), (.46, 1), (.48, -1), (.53, -1), (.58, .25), (.66, 0), (1, 0)]
def mite_pos(t):
    sn = K.keys(t, SNZ)
    bx = 16 + 1.3 * K.h2(t, 1, .1) - 1.6 * min(0, sn)                        # recoil backward-right on the sneeze
    by = 14 + 1.7 * K.hover(t, 0, 2) + .8 * (K.flap(t, 8) - .5) - 1.4 * max(0, sn) + 1.6 * min(0, -sn) * 0
    by += 1.2 * max(0, -sn)
    return bx, by, sn
def small(t):
    L = canvas(32)
    bx, by, sn = mite_pos(t)
    wind, snz = max(0, sn), max(0, -sn)
    fl = 2 * K.flap(t, 8) - 1                                                 # quick power stroke, eased recovery (8/loop)
    fl = lerp(fl, 1, wind * .8)                                               # wings flare up on the wind-up
    f = .62 + .38 * (.5 + .5 * fl)
    tw = .5 + .5 * wave(t, 4, .1)
    # squash & stretch from the bob curve + the sneeze
    sq = K.squash(lambda u: mite_pos(u)[1], t, k=2.2, kv=.25) * .5 - wind * .9 + snz * 1.0
    rx, ry = 6.2 * (1 + .09 * sq), 7 * (1 - .09 * sq)
    for sg in (-1, 1):
        K.wing(L, bx + sg * 2, by - 1, sg, -.5 - .35 * fl, 12, 5.4, DUSK, f=f, scales=True)   # pass 4: scale rows + hairy fringe
        K.wing(L, bx + sg * 2, by + 2, sg, .5 + .18 * fl, 8, 3.6, K.IRID, f=f)
        ex, ey = bx + sg * (2 + 7 * f * math.cos(.5 + .35 * fl)), by - 1 - 7 * math.sin(.5 + .35 * fl)
        orb(L, ex, ey, 1.2)
    # antennae: the tips trail the body (follow-through: drawn where the head was a moment ago)
    px_, py_, _ = mite_pos(t - .07)
    for sg in (-1, 1):
        ax = bx + sg * 2; tx = ax + sg * (3 + .6 * fl + wind) + (px_ - bx) * .9; ty = by - 10 - wind * 1.5 + (py_ - by) * 1.1 + snz * 1.5
        L.line(ax, by - 6 + wind, (ax + tx) / 2, (by - 6 + ty) / 2 - .6, ROOT[1]); L.line((ax + tx) / 2, (by - 6 + ty) / 2 - .6, tx, ty, ROOT[1])
        orb(L, tx + sg * .5, ty - 1, .6)
    body = blob(L, [(bx, by + 1.5, rx, ry, 6)], PETAL, cast=1)
    # pass 4: moth fluff - stray fibres on the silhouette (at 32px the body itself stays clean)
    fuzz_blob(L, body, bx, by + 1.5, 40, dens=.34, seed=5, where=K.YY < by + 5)
    # brow tuft: a 3px fluff ridge over the eye that jumps up on the wind-up (surprise) and crunches down on the sneeze
    bl = K.lid(t, [(.17, .03, .02, .07), (.83, .03, .03, .08)])
    lidv = max(.22, bl, .22 + .55 * wind, 1. if snz > .3 else 0)
    lk = K.dart(t, [(0, 0, 0), (.1, -1, 0), (.24, 1, 0), (.3, 1, -1), (.62, 0, 1), (.74, -1, 0), (.9, 0, 0)])
    big_eye(L, bx, by - .4 * wind, 4.5, 4.5 + .4 * wind, SEA, 3, look=lk, lid=lidv, lidc=PETAL, low=.18 * snz)
    if snz > .3:                                                               # squeezed-shut sneeze eye: > < creases
        cy_ = round(by)
        for sg in (-1, 1):
            x0 = round(bx) + sg * 3
            L.line(x0 - sg * 0, cy_ - 2, x0 - sg * 2, cy_, INK); L.line(x0 - sg * 2, cy_, x0, cy_ + 2, INK)
    bty = by - 5.6 - 1.2 * wind + .8 * snz
    for i in (-1, 0, 1): ink_px(L, bx + i, bty + (abs(i) if snz > .3 else 0) - (0 if i else 0), PETAL[3])
    # nose + mouth: smile -> ooh (wind-up) -> o (achoo)
    if snz > .3: pmouth(L, bx, by + 4.5, 'o', lit=PETAL[0])
    else: ink_px(L, bx, by + 5.5, PETAL[3]); pmouth(L, bx, by + 7, 'ooh' if wind > .4 else 'smile')
    ink_px(L, bx - 2, by + 9.5 + .5 * snz, ROOT[2]); ink_px(L, bx + 2, by + 9.5 + .5 * snz, ROOT[2])
    # dust trail rides the wobble path: each mote is dropped where the mite WAS (age u), then sinks
    for i in range(8):
        u = (t * 3 + i / 8) % 1; ox, oy, _ = mite_pos(t - u * .2)
        x = ox - 1 + 1.2 * wave(u, 1, i * .31); y = oy + 9 + u * 9
        if u < .9:
            col = GOLD[0] if u < .3 else (GOLD[1] if u < .65 else GOLD[2])
            emit(L, L.px, round(x), round(y), col)
    # ACHOO burst: a fan of gold motes thrown out of the mouth, decelerating, fading
    d = (t - .48) % 1
    if d < .2:
        for k in range(7):
            a = math.pi * (.15 + .7 * k / 6); r = 3 + 26 * (1 - (1 - d / .2) ** 2) * (.55 + .15 * (k % 3))
            x, y = bx + math.cos(a) * r * .9, by + 8 + math.sin(a) * r * .45
            col = GOLD[0] if d < .07 else (GOLD[1] if d < .14 else GOLD[2])
            if d < .05 and k % 2 == 0: emit(L, L.spark, round(x), round(y), GOLD[0])
            else: emit(L, L.px, round(x), round(y), col)
    if (t * 8) % 2 < 1: emit(L, L.spark, round(bx - 7), round(by + 7), GOLD[0])
    glows = [G(bx, by + 10, GOLD[1], 12, h=3., k=(.14 + .04 * tw + .1 * snz, 0), cut=(.56, 9), wrap=.2, gk=.9 + .6 * snz, gcol=GOLD[1])]
    light(L, glows, rimk=(.3, 0))
    glows[0]['halo'] = 7 + 3 * snz
    return Sprite(L, FEET_S, glows)

# ---------------------------------------------------------------- 2 MEDIUM: Thornback Hound (64px)
FEET_M = 60
# idle beat: look (0-.12) -> anticipation head-lift (.14) -> nose drops to the ground (.24) -> sniff-sniff-sniff (.26-.52,
# nose twitches on alternate frames, lantern breathes in) -> head snaps up with overshoot (.6) -> ear flick (.66) ->
# settle + tongue blep (.78-.9). The tail lashes twice per loop, every joint lagging the one before it.
HD_Y = [(0, 0), (.1, 0), (.15, -1.5), (.25, 10), (.52, 10), (.58, -2.2), (.66, .5), (.74, 0), (1, 0)]
HD_X = [(0, 0), (.12, -.6), (.25, 2), (.52, 2), (.6, -.6), (.7, 0), (1, 0)]
def medium(t):
    L = canvas(64)
    bob = .8 * wave(t, 2, .25); brt = K.breath(t, .1, rise=.3, hold=.1, fall=.4)
    gy = FEET_M; by = 34 + bob
    hdy, hdx = K.keys(t, HD_Y), K.keys(t, HD_X)
    sniff = .25 < t < .53; tw = sniff and (int(round(t * N)) % 2 == 0)
    fk = .5 + .5 * wave(t, 2) * (.6 + .4 * wave(t, 6)) + (.35 if tw else 0)     # lantern flickers + gulps on each sniff
    lean = hdy / 6                                                               # weight shifts onto the forelegs
    def leg(hx_, fx, sw, far, front=False, y0=4):
        kx = (hx_ + fx) / 2 + sw * .5 * wave(t, 1) + (lean * 1.4 if front else -lean * .5)
        ky = by + 14 + (lean * 1.2 if front else 0)
        lp = [(hx_ + (lean if front else 0), by + y0 + (lean if front else 0), 3.3), (kx, ky, 2.4), (fx, gy - 3, 2.0)]
        m, _ = tube(L, lp, ROOT, far=far, cast=1)
        A, C = tube_uv(lp, 24)                                                   # pass 4: root fibre + a knee knot + rootlets
        K.grain(L, m & fibre(A, C, seed=int(hx_), ln=4), ROOT)
        K.darken(L, m & (np.abs(A - 12) < .6) & (C > -1), only=ROOT)
        if not far: fuzz_tube(L, m, A, C, dens=.14, seed=int(hx_), step=2.)
        p = blob(L, [(fx + 1, gy - 1.5, 3.6, 1.9, 2)], ROOT, cast=1, off=None if not far else np.ones((64, 64), int))
        U, V = K.lc(fx + 1, gy - 1.5); K.darken(L, p & (U % 3 == 1) & (V >= 0), only=ROOT)      # toe splits
        return m | p
    leg(24, 20, 0, True); leg(47, 46, 1, True, front=True)
    # tail: a whip of lagged joints (overlap / follow-through), leaf tip trails the last joint
    base = [(13, by - 2, 2.4), (8, by - 8, 2.0), (6, by - 15, 1.5), (9, by - 19, 1.1)]
    tp = []
    for j, (x, y, r) in enumerate(base):
        amp = (0, 2.0, 3.6, 4.6)[j]
        tp.append((x + amp * K.h2(t, 2, -j * .07), y + .6 * amp * K.h2(t, 2, .25 - j * .07) * .5, r))
    tm, _ = tube(L, tp, WOOD)
    A, C = tube_uv(tp, 26); K.grain(L, tm & fibre(A, C, seed=2, ln=4), WOOD)        # pass 4: twisted-root tail, rootlet fuzz
    fuzz_tube(L, tm, A, C, dens=.2, seed=4, step=2.)
    lx_, ly_ = tp[-1][0] + 1.6 * K.h2(t, 2, -.3), tp[-1][1] - 1.5
    lf_ = blob(L, [(lx_, ly_, 2.6, 1.6, 1.6)], MOSS, cast=1)
    U, V = K.lc(lx_, ly_); K.darken(L, lf_ & (V == 0) & (U > -2), only=MOSS)         # leaf midrib
    # mushroom spine: caps bob after the body (each one a little later -> a ripple along the back)
    caps = [(20, 17, 3.4, EMBER), (26, 15, 4.4, PETAL), (32, 15, 3.8, EMBER), (38, 17, 3.2, PETAL)]
    capm = np.zeros((64, 64), bool)
    for i, (x, y, r, rp) in enumerate(caps):
        d = 1.0 * wave(t, 2, .25 - (i + 1) * .07) + .5 * wave(t, 1, -i * .12) + .25 * K.keys(t - .03 * i, HD_Y) * (i / 3)
        yy = by - (34 - y) + d + 3 - bob
        st_, _ = tube(L, [(x, by - 6, 1.7), (x + .3 + .3 * d, yy + 2, 1.3)], EYEW)
        K.darken(L, st_ & (K.YY == round(yy + 3)), only=EYEW)                         # pass 4: skirt ring on the stem
        cm = blob(L, [(x + .3 * d, yy + 1, r, r * .95 - .15 * d, r * .9)], rp, clip=K.YY <= yy + 1.2, cast=1)
        U, V = K.lc(x + .3 * d, yy + 1)
        # wax speckle: pale warts at fixed spots on the cap, re-skinned band for band so they stay on the dome
        sp_ = [(-1, -2), (1, -1), (-2, 0), (2, -2)] if i % 2 == 0 else [(0, -2), (-2, -1), (2, -1), (1, -3), (-1, 0)]
        wart = np.zeros((64, 64), bool)
        for du, dv in sp_: wart |= (U == du) & (V == dv)
        K.overlay(L, cm & wart, rp, EYEW)
        gill = cm & ~K.shift(cm, 0, -1); K.darken(L, gill, 2)
        K.lighten(L, gill & (U % 2 == 0))                                            # gill lines under the rim
        K.lighten(L, cm & ((np.abs(K.XX - (x - r * .4)) < .6) & (np.abs(K.YY - (yy - r * .3)) < .6)), 2)
        capm |= cm
    hdy_, hdx_ = K.keys(t - .02, HD_Y), K.keys(t - .02, HD_X)                    # neck leads, head follows a frame behind
    tube(L, [(44, by - 3, 6), (46 + hdx_ * .6, by - 4 + hdy_ * .5, 6), (48.5 + hdx_, by - 6 + hdy_, 5.5)], WOOD, cast=1)   # neck
    tor = blob(L, [(29, by + 1, 17, 9 + .7 * brt, 9), (40 + .4 * lean, by + .5 + .3 * lean, 11, 9.5 + .7 * brt, 10)], WOOD, cast=2)
    # pass 4: bark - grain bowing round the barrel, two carved cracks with lit lips, a knot on the haunch, belly fuzz
    U, V = K.lc(29, by + 1)
    K.grain(L, tor & bark(U, V, 19, seed=1) & (U < 8), WOOD)
    by_i = round(by + 1)
    crack(L, tor, [(18, by_i - 5, 21, by_i - 2), (21, by_i - 2, 20, by_i + 2), (30, by_i - 7, 32, by_i - 4)], WOOD)
    knot(L, tor, 16, by_i + 1, WOOD)
    fuzz_blob(L, tor, 29, by + 1, 90, dens=.1, seed=7, where=(K.YY > by + 6) & (K.XX < 36))
    K.darken(L, tor & (K.YY > by + 7.5 + .7 * brt) & (K.XX < 34))
    K.self_shadow(L, capm, tor, near=1, far=2, deep=1)
    # near-side legs (the far pair is drawn behind the barrel): diagonal stance so four legs read at a glance
    for hx_n, fx_n, sw_n, fr_n in ((33, 30, -1, False), (41, 40, 1, True)):
        ln_ = leg(hx_n, fx_n, sw_n, False, front=fr_n, y0=9)
        K.darken(L, ln_ & (K.YY < by + 13) & ~K.emissive(L))                    # belly shadow on the leg tops
    gl = 3.0 + .5 * fk
    cx_ = 41 + .4 * lean
    bowl(L, cx_, by + 3, gl + 1.6, gl + 1.6, SOCK)
    orb(L, cx_, by + 3, gl)
    facets(L, cx_, by + 3, gl)                                                   # pass 4: glass lantern panes
    cr = K.mask_lines([(cx_ + 4, by, cx_ + 6, by - 3), (cx_ - 4, by + 1, cx_ - 6, by - 1), (cx_ + 3, by + 6, cx_ + 5, by + 8)])
    L.emitting = True; a = L.arr(); a[cr & tor, :3] = GOLD[2]; L.put(a); K.emit_mask(L, cr & tor); L.emitting = False
    # moss mane: front clumps follow the head down (dragged, lagged), back clumps stay with the body
    mane = np.zeros((64, 64), bool)
    for i, (x, y, r) in enumerate([(32, by - 6, 4), (36, by - 8.5, 4.6), (41, by - 8.5, 4.4), (46, by - 6, 3.6), (36, by - 3, 3.4)]):
        fol = (x - 30) / 16
        dy = .7 * wave(t, 1, i * .13 + .3) + fol * .45 * K.keys(t - .04, HD_Y); dx = fol * .4 * K.keys(t - .04, HD_X)
        mb = blob(L, [(x + dx, y + dy, r, r * .85, r * .8)], MOSS, cast=1)
        U, V = K.lc(x + dx, y + dy); mossy(L, mb, U, V, seed=i)                      # pass 4: moss cushions + stray sprigs
        fuzz_blob(L, mb, x + dx, y + dy, 26, dens=.3, seed=20 + i)
        mane |= mb
    K.self_shadow(L, mane, tor, near=1, far=3, deep=1)
    # head (offset by the sniff keyframes), ears: perk forward while sniffing, the right one flicks at .66
    hy = by - 7 + hdy; hx = hdx
    perk = 1.2 if sniff else 0
    fl_ = math.exp(-((t - .67) / .025) ** 2) * 3.0
    ears = cone(L, [(44 + hx, hy - 3), (45.5 + hx + perk, hy - 13 + perk * .4), (49 + hx, hy - 5)], ROOT, tilt=-.3) | \
        cone(L, [(49 + hx, hy - 5), (52.5 + hx + perk - fl_, hy - 14 + fl_ * 1.4), (54 + hx, hy - 4)], ROOT, tilt=-.3)
    dn = max(0., hdy) / 10                                                       # 0..1: how far the head is pitched down
    head = blob(L, [(48.5 + hx, hy - .5, 7, 6.5, 6.5), (55 + hx - dn, hy + 2.6 + 1.6 * dn, 6.5, 3.6, 4.2), (49.5 + hx, hy + 4, 5, 3.6, 4)], WOOD, cast=2)
    K.darken(L, ears & K.shift(head, 0, -2) & ~head)
    # pass 4: short bark-fur on the cheek and jaw (the face itself stays clean), a ruff of stray hairs under the jaw
    U, V = K.lc(48.5 + hx, hy - .5)
    K.grain(L, head & ((U - V) % 4 == 0) & (V % 2 == 0) & (U < 1) & (V > -1) & (K.hsh(U, V, 9) < .8), WOOD)
    fuzz_blob(L, head, 48.5 + hx, hy + 2, 44, dens=.3, seed=11, where=(K.YY > hy + 4) & (K.XX < 54 + hx))
    K.darken(L, ears & (K.shift(ears, 1, 0) & K.shift(ears, -1, 0) & K.shift(ears, 0, -1) & K.shift(ears, -1, 1)) & ((K.XX + K.YY).astype(int) % 2 == 0) & ~head, only=ROOT)
    K.self_shadow(L, head, mane | tor, near=2, far=3, deep=1)
    # nose: wet ink ball; twitches up a pixel and flares its nostril on every sniff frame
    ny = hy + 1.5 + 1.6 * dn - (1 if tw else 0)
    K.shaded_sphere(L, 60 + hx - dn, ny, 1.7 + (.3 if tw else 0), 1.4, NOSEK)
    if tw: ink_px(L, 61 + hx - dn, ny + 1.5)                                         # nostril flare
    if sniff:                                                                    # whiffs: dust motes sucked up toward the nose
        for k in range(3):
            u = (t * 8 + k / 3) % 1; x = 60 + hx + 4 - 3 * u + k; y = gy - 2 - (gy - 4 - ny) * u
            L.px(round(x), round(y), STONE[0] if u < .5 else STONE[1])
    # mouth: smirk + fang; tongue blep after the sniff
    blep = .78 < t < .9
    hy += 1.4 * dn
    L.line(52 + hx, hy + 5.5, 57 + hx - dn, hy + 5, INK); emit(L, L.px, round(55 + hx), round(hy + 6), CREAM)
    if blep:
        L.px(round(57 + hx), round(hy + 6), PETAL[1]); L.px(round(57 + hx), round(hy + 7), PETAL[2]); L.px(round(56 + hx), round(hy + 6), PETAL[1])
    # eyes: focused half-lids + furrowed brow while sniffing, wide + lifted brow when it snaps up, eased blinks
    lidv = K.keys(t, [(0, .1), (.2, .1), (.26, .55), (.52, .55), (.56, 0), (.72, 0), (.8, .1), (1, .1)])
    lidv = max(lidv, K.lid(t, [(.06, .02, .03, .04), (.88, .02, .02, .05)]))
    tilt = K.keys(t, [(0, 0), (.2, 0), (.26, 1), (.52, 1), (.56, -1), (.72, -1), (.8, 0), (1, 0)])
    lift = K.keys(t, [(0, 0), (.54, 0), (.58, 1), (.7, 1), (.76, 0), (1, 0)])
    lk = K.dart(t, [(0, 0, 0), (.1, -1, 0), (.26, 1, 0), (.56, 0, 0), (.72, 1, 0), (.86, 0, 0)])[0]
    glow_eye(L, 51 + hx, hy - 2, GOLD, look=lk, lidv=lidv, tilt=round(tilt), lift=lift, lidc=WOOD[2])
    glow_eye(L, 46 + hx, hy - 1, GOLD, w=2, look=min(0, lk), lidv=lidv, tilt=round(tilt), lift=lift, lidc=WOOD[2])
    # quirk: the third (forehead) eye keeps its own hours - asleep through the sniff, pops open after, darts around
    # the wrong way, then nods off again
    l3 = K.keys(t, [(0, 1), (.56, 1), (.6, 0), (.8, 0), (.86, .5), (.9, 1), (1, 1)])
    l3k = K.dart(t, [(0, 0, 0), (.6, -1, 0), (.68, 1, 0), (.75, -1, 0), (.82, 0, 0)])[0]
    glow_eye(L, 49 + hx, hy - 6.5 - (1 if .58 < t < .64 else 0), SEA, look=l3k, w=2, h=2 if l3 < .3 else 1, lid=ROOT[3], lidv=l3, lidc=ROOT[2])
    glows = [G(cx_, by + 3, GOLD[0], 16 + 3 * (fk - .5), h=3., k=(.2 + .06 * fk, .09), cut=(.42, .16), wrap=.15, halo=0, gk=1., gcol=GOLD[1],
               mask=~head)]
    plight(L, cx_, by + 3, GOLD[0], 14, h=4., k=(.1, 0), cut=(.5, 9), mask=head)       # the dipped head only catches a rim of it
    light(L, glows)
    return Sprite(L, FEET_M, glows)

# ---------------------------------------------------------------- 3 LARGE: Hollow Stag (96px)
FEET_L = 92
# the heavy stomp: .08-.24 anticipation (rears up 2px, leans back, brow down) -> .24-.38 near foreleg rises slowly and
# holds -> .40-.44 slams down in 2 frames -> IMPACT .44: body squashes and drops, then everything rings out on a damped
# spring, each part later than the last (body -> head -> antlers -> hanging moss) -> .7-1 slow chewing, breathing.
T_HIT = .44
LIFT = [(0, 0), (.22, 0), (.34, 1), (.40, 1), (.44, 0), (1, 0)]
REAR = [(0, 0), (.08, 0), (.26, -2.2), (.40, -2.4), (.44, 0), (1, 0)]
LEAN = [(0, 0), (.08, 0), (.28, -1.5), (.40, -1.2), (.44, .8), (.56, 0), (1, 0)]
def large(t):
    L = canvas(96)
    gy = FEET_L
    lift = K.keys(t, LIFT); rear = K.keys(t, REAR); lean = K.keys(t, LEAN)
    imp = spring(t, T_HIT, 0, k=8, f=2.0)                         # body
    imp_h = spring(t, T_HIT, .035, k=7, f=1.8)                    # head lags
    imp_a = spring(t, T_HIT, .07, k=5.5, f=1.6)                   # antlers lag more, ring longer
    imp_m = spring(t, T_HIT, .05, k=5, f=2.4)                     # moss strands
    br = K.breath(t, .55, rise=.3, hold=.1, fall=.45)
    dip = 4.2 * max(0, imp) - 1.2 * max(0, -imp)
    by = 62 + rear + dip - .6 * br
    sqx = .1 * max(0, imp)                                         # impact squash: wider + flatter barrel
    land = max(0., 1 - ((t - T_HIT) % 1) / .14)                   # 1 at the hit, fading
    runes = []
    def leg(hx_, fx, lft=0., far=False, hy_=7):
        up = 9 * lft
        hx_ += lean
        k = ((hx_ + fx) / 2 + 1 + 12 * lft, by + 16 - 5 * lft, 2.8)
        lp = [(hx_, by + hy_, 4.0 - (hy_ > 7) * .6), k, (fx + 17 * lft, gy - 6 - up, 2.2)]
        m, _ = tube(L, lp, ROOT, far=far, cast=1)
        A, C = tube_uv(lp, 30)                                    # pass 4: root fibre down the leg, a knuckle ring at the knee
        K.grain(L, m & fibre(A, C, seed=int(fx), gap=3, ln=5, keep=.6), ROOT, light=(4,))
        K.darken(L, m & (np.abs(A - 15) < .6) & (C > -1.5), only=ROOT)
        if not far: fuzz_tube(L, m, A, C, dens=.1, seed=int(fx), step=2.)
        fx = fx + 17 * lft; fy = gy - 3 - up
        hv = cone(L, [(fx - 2.5, fy - 3), (fx + 2.5, fy - 3), (fx + 3.5 + sqx * 10 * (lft == 0), fy + 2), (fx - 3.5, fy + 2)], STONE, tilt=.25,
                  cast=1, off=np.ones((96, 96), int) if far else None)
        K.darken(L, hv & (K.YY < fy - 1.5))
        U, V = K.lc(fx, fy); K.grain(L, hv & (V == 1) & (U % 3 != 0), STONE)          # a growth ring chipped into the hoof
        pulse = .5 + .5 * wave(t, 2, .2) + (2.2 * land if hx_ > 50 and not far else .4 * land)
        L.emitting = True
        c = SEA[0] if pulse > .7 else SEA[1]
        L.px(fx, fy, c); L.px(fx - 1, fy, SEA[1]); L.px(fx + 1, fy, SEA[1]); L.px(fx, fy + 1, SEA[2])
        if pulse > 1.4: L.px(fx, fy - 1, SEA[0]); L.px(fx - 2, fy, SEA[2]); L.px(fx + 2, fy, SEA[2])
        L.emitting = False
        runes.append((fx, fy, pulse, far))
        return m | hv
    leg(24, 20, far=True); leg(61, 63, far=True)
    legN = leg(30, 28)
    tor = blob(L, [(40 + lean, by, 27 * (1 + sqx), 14.5 * (1 - sqx) + .5 * br, 13), (57 + lean, by - 4, 12, 12 * (1 - sqx) + .4 * br, 12)], WOOD, cast=2)
    # pass 4: bark grain bowing round the barrel, carved cracks with lit lips, knots, a few lichen flecks on the rump
    U, V = K.lc(40 + lean, by)
    K.grain(L, tor & bark(U, V, 30, seed=2, gap=3, ln=9), WOOD)
    bi, li = round(by), round(40 + lean)
    crack(L, tor, [(li - 22, bi - 6, li - 19, bi - 1), (li - 19, bi - 1, li - 21, bi + 4), (li + 20, bi - 9, li + 23, bi - 4),
                   (li + 23, bi - 4, li + 22, bi + 2), (li + 26, bi + 5, li + 29, bi + 9)], WOOD)
    knot(L, tor, li - 21, bi + 7, WOOD); knot(L, tor, li + 27, bi - 8, WOOD)
    K.overlay(L, tor & (K.hsh(U // 2, V // 2, 5) < .09) & (U < -17) & (V < 2) & (U % 2 == 0), WOOD, MOSS)
    K.darken(L, tor & (K.YY > by + 11) & (K.XX < 56))
    K.self_shadow(L, tor, legN, near=2, far=4, deep=1)
    cav = bowl(L, 40 + lean, by + 1, 17, 10, HOLLOW)
    K.darken(L, cav & (K.YY < by - 5))
    K.grain(L, cav & (U % 4 == 1) & (K.hsh(U, V // 3, 8) < .7), HOLLOW, dark=(), light=(2, 3, 4))   # heartwood grooves in the hollow
    flk = .5 + .5 * wave(t, 2) + .8 * land
    # hanging moss strands: swing on their own lagged spring after the hit + slow idle sway (tips swing most)
    a = L.arr()
    for i, x in enumerate(range(26, 56, 3)):
        ln = 4 + (i * 5 % 6)
        for j in range(ln):
            sw_ = (j / ln) * (2.2 * imp_m + .8 * wave(t, 1, i * .1 - j * .03))
            yy_ = int(round(by)) - 8 + j - int(round(dip * .4 * (j / ln))); xx_ = int(round(x + lean + sw_))
            if 0 <= yy_ < 96 and 0 <= xx_ < 96 and cav[yy_, xx_]: a[yy_, xx_, :3] = MOSS[1 + (j > ln - 3)]; a[yy_, xx_, 3] = 255
    L.put(a)
    # quirk: the ribcage lantern-eyes are someone else's - they look around on their own schedule (eased darts),
    # flare at the hit, and blink one after the other instead of together
    lan = [(35 + lean, by + 3), (45 + lean, by + 3)]
    lk = K.dart(t, [(0, -1, 0), (.14, 1, -1), (.3, 0, 1), (.5, -1, -1), (.62, 1, 0), (.8, 0, 0)])
    for n_, (ex, ey) in enumerate(lan):
        lv = K.lid(t, [(.2 + n_ * .06, .03, .02, .06), (.78 + n_ * .05, .03, .03, .07)])
        r = 3.6 + .3 * flk
        if lv > .8:
            emit(L, L.line, ex - 2, round(ey), ex + 2, round(ey), GOLD[2])
        else:
            orb(L, ex, ey, r)
            emit(L, L.px, round(ex + r * .55), round(ey + r * .5), GOLD[0]); emit(L, L.px, round(ex - r * .6), round(ey - r * .15), CREAM)   # pass 4: glass rim + wet glint
            if lv > .3: emit(L, L.rect, ex - 3, round(ey - r), ex + 3, round(ey - r + 2), GOLD[3])   # half-lidded
            emit(L, L.px, round(ex + lk[0] * 1.5), round(ey + lk[1]), INK)
            emit(L, L.px, round(ex + lk[0] * 1.5) + 1, round(ey + lk[1]), INK)
    for x, bend in ((26, -3.5), (32, -2), (48, 2), (54, 3.5)):
        x += lean
        tube(L, [(x + bend * .3, by - 10, 1.0), (x + bend, by - 4, 1.3), (x + bend * .9, by + 4, 1.3), (x + bend * .2, by + 10, 1.0)],
             WOOD, cast=2)
    # near foreleg sits in front of the barrel (from the belly line down), so the raised stomp leg reads in full
    lf = leg(54, 52, lift, hy_=10.5)
    K.darken(L, lf & (K.YY < by + 15) & ~K.emissive(L))                          # belly shadow on the upper foreleg
    # neck to head: the head rides its own lagged spring and pulls back on the rear-up (anticipation)
    hx0 = 76 + lean * 1.4
    hy0 = by - 25 - dip + 5.5 * max(0, imp_h) - 1.2 * max(0, -imp_h) + rear * .4 - 1.0 * br
    npts = [(58 + lean, by - 4, 6.5), (66 + lean * 1.2, (by - 4 + hy0) / 2 + 1, 5.2), (hx0 - 4, hy0 + 4, 4.4)]
    nk, _ = tube(L, npts, WOOD, cast=1)
    # pass 4: neck fur - strands in clumps running down the neck (dark in the light, sheen in the shade), a throat ruff
    A, C = tube_uv(npts, 30)
    K.grain(L, nk & fibre(A, C, seed=6, gap=3, ln=5, keep=.5) & (A > 3), WOOD, light=(4,))
    fuzz_tube(L, nk, A, C, dens=.12, seed=3, side=1, step=3.)
    mos = np.zeros((96, 96), bool)
    for i, (x, y) in enumerate([(46, by - 13), (52, by - 13.5), (58, by - 15), (64, by - 19)]):
        my_ = y + .6 * wave(t, 1, i * .15) + 1.2 * spring(t, T_HIT, .02 + i * .015, k=7)
        mb = blob(L, [(x + lean, my_, 3.9, 3, 3)], MOSS, cast=1)
        U, V = K.lc(x + lean, my_); mossy(L, mb, U, V, seed=i + 3); fuzz_blob(L, mb, x + lean, my_, 22, dens=.3, seed=30 + i)
        mos |= mb
    K.self_shadow(L, mos, tor | nk, near=1, far=2, deep=1)
    ef = spring(t, T_HIT, .09, k=9, f=3)                                         # ear flops after the hit
    ear = cone(L, [(hx0 - 6, hy0 - 3), (hx0 - 12 - 2 * ef, hy0 - 10 + 4 * ef), (hx0 - 3, hy0 - 6)], ROOT, tilt=-.2)
    head = blob(L, [(hx0, hy0, 7, 6, 6), (hx0 + 7, hy0 + 3, 7, 4.5, 5)], WOOD, cast=2)
    U, V = K.lc(hx0, hy0)                                                         # pass 4: cheek fur, chin whiskers
    K.grain(L, head & ((U - V) % 4 == 0) & (V % 2 == 0) & (U < 0) & (V > 0) & (K.hsh(U, V, 4) < .8), WOOD)
    fuzz_blob(L, head, hx0, hy0 + 2, 40, dens=.3, seed=13, where=(K.YY > hy0 + 4) & (K.XX < hx0 + 3))
    K.self_shadow(L, head, nk | tor, near=2, far=3, deep=1)
    K.shaded_sphere(L, hx0 + 12, hy0 + 4, 3.6, 3, PETAL, cast=1)
    ink_px(L, hx0 + 12, hy0 + 5); ink_px(L, hx0 + 14, hy0 + 4)
    # slow chewing (cud of moss): jaw drops 1px on a 3-beat cycle late in the loop, a moss strand dangles and bobs
    chew = .66 < t < .96 and wave(t, 10) > 0
    jy = round(hy0 + 7 + (1 if chew else 0))
    L.line(hx0 + 5, jy, hx0 + 9, jy, WOOD[3]); L.px(hx0 + 4, jy - 1, WOOD[3])
    if chew: L.line(hx0 + 6, jy - 1, hx0 + 8, jy - 1, INK)
    for j in range(5):
        L.px(round(hx0 + 7 + (j / 4) * (1.2 * wave(t, 2, -j * .05) - 1)), jy + 1 + j, MOSS[1 if j < 3 else 2])
    # eye: heavy sleepy lid, brow drops into a scowl on the wind-up, eye squeezes on the hit, slow eased blink
    lidv = K.keys(t, [(0, .45), (.1, .45), (.24, .3), (.42, .3), (.44, .9), (.5, .7), (.6, .45), (1, .45)])
    lidv = max(lidv, K.lid(t, [(.82, .04, .04, .1)]))
    tilt = K.keys(t, [(0, 0), (.1, 0), (.22, 1), (.44, 1), (.56, 0), (1, 0)])
    glow_eye(L, hx0, hy0 - 2, GOLD, look=1 if .1 < t < .44 else 0, w=3, h=2, lidv=lidv, tilt=round(tilt), lidc=WOOD[2])
    # antlers: rooted to the skull but lag it - they whip on their own spring after the hit and sway idly
    sway = .8 * wave(t, 1, .1) + 3.2 * imp_a - .9 * rear; tips = []
    for ox in (hx0 - 2, hx0 + 3):
        dy_ = 2.6 * imp_a
        trunk = [(ox, hy0 - 5, 1.3), (ox - 2 + sway * .5, hy0 - 13 + dy_ * .4, 1.1), (ox - 5 + sway, hy0 - 20 + dy_ * .7, .9), (ox - 6 + sway * 1.3, hy0 - 26 + dy_, .5)]
        am, _ = tube(L, trunk, HORN, cast=1)
        A, C = tube_uv(trunk, 24)                                                 # pass 4: antler ridges + velvet fuzz
        K.darken(L, am & (np.floor(A) % 4 == 1) & (np.abs(C - .4) < .55) & (A > 2), only=HORN)
        fuzz_tube(L, am, A, C, dens=.12, seed=int(ox), step=1.5)
        for bx_, by_, ex_, ey_ in ((ox - 2 + sway * .5, hy0 - 13, ox + 6 + sway * 1.2, hy0 - 19 + dy_), (ox - 5 + sway, hy0 - 20, ox + 2 + sway * 1.4, hy0 - 26 + dy_),
                                   (ox - 4 + sway * .8, hy0 - 16, ox - 12 + sway * 1.3, hy0 - 21 + dy_)):
            tube(L, [(bx_, by_ + dy_ * .5, .8), (ex_, ey_, .4)], HORN, cast=1); tips.append((ex_, ey_ - 1))
        tips.append((ox - 6 + sway * 1.3, hy0 - 28 + dy_))
    for x, y in tips: orb(L, x, y, .8 + .5 * land)
    glows = [G(40 + lean, by + 3, GOLD[0], 30 + 4 * land, h=3., k=(.32 + .08 * flk, .16), cut=(.36, .1), wrap=.4, gk=1., gcol=GOLD[1])]
    for fx, fy, p, far in runes:
        glows.append(G(fx, fy, SEA[0], 7 + 3 * min(1, p) + 6 * min(1, max(0, p - 1)), h=2., k=(.18, .08), wrap=.3, gk=.35 + .35 * min(2., p), self=not far))
    glows.append(G(sum(x for x, _ in tips) / len(tips), hy0 - 22, GOLD[0], 10, h=3., k=(.28, .12), gk=0))
    light(L, glows)
    # impact dust: a ring of chunky puffs kicked out from the stomping hoof, arcing up and settling
    d = (t - T_HIT) % 1
    if d < .3:
        u = d / .3
        for k in range(8):
            sg = -1 if k % 2 else 1; sp = 1 + (k // 2) * .45
            x = 53.5 + sg * (4 + 13 * sp * (1 - (1 - u) ** 2)); y = gy - 1.5 - 6 * sp * u * (1 - u) * 2.4 + (k // 2 == 3) * 1
            r = (2.9 - 2.3 * u) * (1.1 - .18 * (k // 2))
            if r > .5: K.shaded_sphere(L, x, y, r, r, DUST, spec=False)
    return Sprite(L, FEET_L, glows)

# ---------------------------------------------------------------- 4 BOSS: The Marrow Warden (160px)
FEET_B = 156
GLY = ['10101,01110,11111,01110,10101', '11100,00100,11111,00100,00111', '01110,10001,10101,10001,01110',
       '10001,01010,00100,01010,10001', '11110,10001,11110,10000,10000', '00100,01110,00100,01110,00100']
def glyph(L, x, y, g, col):
    L.emitting = True
    for j, row in enumerate(GLY[g % len(GLY)].split(',')):
        for i, ch in enumerate(row):
            if ch == '1': L.px(round(x) - 2 + i, round(y) - 2 + j, col)
    L.emitting = False

# one slow breath per loop: eased inhale (.0-.38: head rises, coils swell bottom-up, eye opens wide, fronds curl in),
# held, long exhale (.5-.88: head sinks, coils settle top-down, mouth parts with a sigh of motes, the big eye squints
# content). The glyph ring creeps 1/6 turn per loop (6 eyes + 6 glyphs, so slot k+2 replaces slot k seamlessly);
# every glyph rewrites itself at the bottom of the exhale. All eyes track a wandering point (the player, lower left).
def warden_breath(t): return K.breath(t, 0, rise=.38, hold=.12, fall=.38)
def warden_head(t): return 40 - 3.4 * warden_breath(t - .04) + .5 * K.h2(t, 2, .1)
def boss(t):
    L = canvas(160)
    cx = 80; gy = FEET_B
    br = warden_breath(t)
    HCX, HCY = cx + .8 * K.h2(t, 1, .3), warden_head(t)
    hv = warden_head(t) - warden_head(t - .03)                         # head velocity (drives frond drag)
    # the gaze target: drifts around where the player stands (lower left), with a sudden look to the right at .62
    TX = K.keys(t, [(0, -40), (.3, -60), (.55, -30), (.62, 120), (.74, 110), (.82, -20), (1, -40)]); TY = 150 + 10 * wave(t, 1)
    def look_at(x, y, k=1.5, ky=1.2):
        dx, dy = TX - x, TY - y; d = math.hypot(dx, dy) + 1e-6
        return (round(k * dx / d), round(ky * dy / d))
    RX, RY = 66 + 2 * br, 20; n = 12
    rot = t / 6
    ringy = HCY - 8 + 1.5 * (warden_head(t - .08) - 40)                # the ring floats after the head (lag)
    ring = []
    for i in range(n):
        a = TAU * (i / n + rot)
        ring.append((math.cos(a), HCX + RX * math.sin(a), ringy + RY * math.cos(a) + 1.5 * math.sin(3 * a), i, a))   # bob keyed to the angle: loop-safe
    gstep = int(math.floor(t)) + (1 if (t % 1) >= .86 else 0)                                 # glyph rewrite at the end of the exhale
    flash = max(0., 1 - abs(((t - .86) % 1)) / .06) if ((t - .86) % 1) < .06 else 0.
    def draw_ring(front):
        for cz, x, y, i, a in sorted(ring):
            if (cz > 0) != front: continue
            off = None if front else np.ones((160, 160), int)
            if i % 2 == 0:
                blob(L, [(x, y, 5.5, 5.5, 5)], ORB, off=off, cast=1 if front else 0)
                side = abs(math.sin(a))                                   # eyes blink as they swing round the far side
                lv = max(.25 if front else .45, sm((side - .9) / .08) if side > .9 else 0)
                big_eye(L, x, y, 3.6, 3.6, PETAL, 2.2, look=look_at(x, y, 1.2, 1.), lid=lv, lidc=ORB)
            else:
                gm_ = blob(L, [(x, y, 4.6, 4.6, 4)], DUSK, off=off, cast=1 if front else 0)
                U, V = K.lc(x, y)                                         # pass 4: chipped rune-stone (pits ride the stone)
                K.grain(L, gm_ & (K.hsh(U, V, (i // 2 + int(math.floor(t))) % 6) < .1) & ((np.abs(U) > 2) | (np.abs(V) > 2)), DUSK)   # keyed to the stone, loop-safe
                g = (i // 2 + gstep) % 6
                glyph(L, x, y, g, (CREAM if flash > .3 else GOLD[0]) if front else GOLD[2])
    draw_ring(False)
    # serpent helix: breath swells the coils bottom-up (lagged by height), a slow travelling wave shifts them sideways
    turns = 2.6; M = 120; pts = []
    for k in range(M + 1):
        s_ = k / M; bl = warden_breath(t - .1 * (1 - s_))
        a = TAU * turns * s_ + math.pi * .15 + .22 * K.h2(t, 1, -s_ * .8)
        R = lerp(40, 30, s_) * (1 + .045 * bl); y = lerp(144, 86, s_) - 2.6 * bl * s_
        pts.append((s_, cx + R * math.cos(a), y + 7 * math.sin(a), math.sin(a), lerp(8.5, 6.2, s_) * (1 + .06 * bl)))
    runs, cur = [], [pts[0]]
    for p in pts[1:]:
        if (p[3] > 0) == (cur[-1][3] > 0): cur.append(p)
        else: cur.append(p); runs.append(cur); cur = [p]
    runs.append(cur)
    coil = np.zeros((160, 160), bool)
    def draw_runs(front):
        nonlocal coil
        for rn in runs:
            if (sum(p[3] for p in rn) > 0) != front: continue
            rp_ = [(p[1], p[2], p[4]) for p in rn]
            m, s = tube(L, rp_, ROOT, far=not front, cast=2 if front else 1)
            sg = rn[0][0] + s * (rn[-1][0] - rn[0][0])
            K.overlay(L, m & ((sg * 26) % 2 < 1), ROOT, MOSS)
            # pass 4, in the coil's own (length, girth) space so it rides the breathing serpent: root fibre on the bark
            # bands, moss cushions on the moss bands, a shadow seam where moss overlaps bark, stray sprigs on the moss
            _, C = tube_uv(rp_, 1.); A = sg * 560
            Ai, Ci = np.floor(A).astype(np.int64), np.round(C).astype(np.int64)
            K.grain(L, m & fibre(A, C, seed=3, gap=3, ln=7, keep=.7), ROOT)
            mossy(L, m, Ai, Ci, seed=2, keep=.85)
            K.darken(L, m & (((sg * 26) % 1) < .05), only=ROOT)
            if front: fuzz_tube(L, m & ((sg * 26) % 2 < 1), A, C, dens=.2, seed=9, step=2.)
            coil |= m
    draw_runs(False)
    top = 64
    stump = K.mask_poly([(cx - 26, gy - 2), (cx - 22, 100), (cx - 24, 78), (cx - 20, top + 6), (cx - 14, top + 14), (cx - 11, top - 2),
                         (cx - 4, top + 10), (cx + 2, top - 5), (cx + 8, top + 8), (cx + 14, top - 1), (cx + 17, top + 12),
                         (cx + 22, 82), (cx + 24, 104), (cx + 26, gy - 2)])
    K.shaded_cylinder(L, stump, WOOD, cast=3)
    # pass 4: stump bark - long vertical grain plates, staggered, with knots (the stump never moves: canvas space)
    U, V = K.lc(cx, 0)
    q_ = V + (K.hsh(U, 0, 4) * 31).astype(np.int64)
    K.grain(L, stump & (U % 3 == 0) & ((q_ % 11) < 8) & (K.hsh(U, q_ // 11, 6) < .8), WOOD)
    for kx_, ky_ in ((cx - 15, 96), (cx + 16, 90), (cx - 6, 122), (cx + 7, 138)): knot(L, stump, kx_, ky_, WOOD)
    K.darken(L, stump & (K.YY > gy - 8))
    hol = bowl(L, cx, top + 8, 12, 5, SOCK)
    hg = 1 - br                                                          # the hollow glows brightest on the exhale
    L.emitting = True
    L.ell(cx, top + 9, 8 + hg, 3, GOLD[2]); L.ell(cx, top + 9, 5 + hg, 2, GOLD[1]); L.ell(cx - 1, top + 9, 2.5 + hg, 1, GOLD[0])
    L.emitting = False
    cr = K.mask_lines([(cx - 12, 92, cx - 9, 108), (cx - 9, 108, cx - 11, 116), (cx + 10, 110, cx + 13, 128),
                       (cx + 4, 80, cx + 2, 92), (cx - 3, 132, cx - 1, 146)])
    a = L.arr(); a[cr & stump, :3] = GOLD[1] if hg < .6 else GOLD[0]; L.put(a); K.emit_mask(L, cr & stump)
    draw_runs(True)
    K.self_shadow(L, coil, stump & ~coil, near=2, far=4, deep=1)
    s0, x0, y0, z0, w0 = pts[-1]
    nb = warden_head(t - .02)
    npts = [(x0, y0, 6.2), (cx + 28, 76 - .4 * br, 6.6), (cx + 26, 58 + (nb - 40) * .4, 7.2 + .3 * br), (cx + 14, 46 + (nb - 40) * .8, 7.8),
            (HCX + 6, HCY + 12, 8)]
    neck, _ = tube(L, npts, MOSS, cast=2)
    A, C = tube_uv(npts, 60)                                                 # pass 4: moss cushions up the neck
    mossy(L, neck, np.floor(A).astype(np.int64), np.round(C).astype(np.int64), seed=5, keep=.8)
    fuzz_tube(L, neck, A, C, dens=.2, seed=6, step=2.)
    for i, (x, y) in enumerate([(cx + 31, 74), (cx + 29, 63), (cx + 24, 52)]):
        y += (nb - 40) * (.2 + .3 * i)
        rp2 = PETAL if i % 2 else EMBER
        sh_ = blob(L, [(x + 1, y, 4, 2.4, 3)], rp2, clip=K.YY <= y + 1, cast=2)
        U, V = K.lc(x + 1, y)                                                # shelf fungus: wax speckle + gill ticks under the lip
        K.overlay(L, sh_ & (((U == -2) & (V == -1)) | ((U == 1) & (V == -2)) | ((U == 3) & (V == -1))), rp2, EYEW)
        K.darken(L, sh_ & ~K.shift(sh_, 0, -1) & (U % 2 == 0))
    # horns lag the head a touch and flare on the inhale
    hl = warden_head(t - .06) - HCY
    horns = cone(L, [(HCX - 17, HCY - 8), (HCX - 27 - br, HCY - 25 + hl), (HCX - 11, HCY - 14)], ROOT, tilt=-.2) | \
        cone(L, [(HCX + 17, HCY - 8), (HCX + 27 + br, HCY - 25 + hl), (HCX + 11, HCY - 14)], ROOT, tilt=-.2)
    U, V = K.lc(HCX, HCY)                                                    # pass 4: growth rings up the root horns
    K.grain(L, horns & ((V + np.abs(U) // 3) % 3 == 0) & (V < -10), ROOT)
    head = blob(L, [(HCX, HCY - 1, 20 + .6 * br, 16, 15), (HCX - 9, HCY + 8, 10, 8 - .4 * br, 9), (HCX + 9, HCY + 8, 10, 8 - .4 * br, 9)], MOSS, cast=3)
    # pass 4: the face is a moss cushion - clumps on the crown and cheeks (the eye field stays clean), sprigs on the rim
    mossy(L, head & (((U / 15.) ** 2 + ((V - 1) / 12.5) ** 2) > 1), U, V, seed=7, keep=.8)
    fuzz_blob(L, head, HCX, HCY, 110, dens=.22, seed=17, where=K.YY < HCY + 10)
    K.self_shadow(L, head, neck | coil, near=3, far=6, deep=1)
    # quirk: its four little face-eyes blink in a ripple round the face (clockwise) - and they dart, the big one never does
    rip = [(-1, -8, 13, 2, 2, 1.2, .60), (1, -8, 13, 2, 2, 1.2, .64), (1, 6, 14, 3, 3, 1.8, .68), (-1, 6, 14, 3, 3, 1.8, .72)]
    for sg, oy, ox, rx_, ry_, ir, t0 in rip:
        ex, ey = HCX + sg * ox, HCY + oy
        bowl(L, ex, ey, rx_ + 1, ry_ + 1 - (oy < 0) * .4, SOCK)
        lv = max(.3 if oy > 0 else .35, K.lid(t, [(t0, .02, .03, .04), (t0 - .45, .02, .02, .04)]))
        lk = K.dart(t, [(0, -1, 1), (.2, 0, 1), (.4, -1, 0), (.62, 1, 0), (.8, -1, 1)])
        big_eye(L, ex, ey, rx_, ry_, GOLD if oy > 0 else PETAL, ir, look=lk if rx_ > 2 else (lk[0], 0), lid=lv, lidc=MOSS)
    # huge calm central eye: opens wide on the inhale, heavy-lidded on the exhale, a slow lower-lid squint (content)
    # at the end of the breath, one long slow blink; its gaze follows the target slowly (eased, never darts)
    bowl(L, HCX, HCY, 12, 10.5, SOCK)
    big = 10 + .6 * br
    elid = lerp(.38, .16, br); elid = max(elid, K.lid(t, [(.92, .04, .04, .1)]))
    low = .2 * sm((t - .7) / .12) * (1 - sm((t - .9) / .06)) if .7 < t < .96 else 0
    gx = K.keys(t, [(0, -1), (.3, -2), (.55, -1), (.68, 2), (.78, 2), (.88, -1), (1, -1)])
    big_eye(L, HCX, HCY, big, 8.6 + .4 * br, SEA, 5.6, look=(round(gx), 1 + round(.4 * (1 - br))), lid=elid, lidc=MOSS, low=low)
    # mouth: a calm line that parts into a soft 'o' with a sigh of rising motes on the exhale
    op = sm((t - .52) / .1) * (1 - sm((t - .8) / .1)) if .52 < t < .92 else 0
    my = round(HCY + 12); hx_ = round(HCX)
    L.emitting = True                                                                         # face paint ignores the lights
    if op > .4:
        L.rect(hx_ - 3, my - 1, hx_ + 3, my + 2, INK); L.line(hx_ - 2, my + 2, hx_ + 2, my + 2, PETAL[2]); L.px(hx_ - 1, my + 1, PETAL[1])
        L.line(hx_ - 2, my + 3, hx_ + 2, my + 3, MOSS[0])                                        # lit lower lip
        ink_px(L, hx_ - 5, my - 2); ink_px(L, hx_ + 5, my - 2); ink_px(L, hx_ - 4, my - 1); ink_px(L, hx_ + 4, my - 1)
    else:                                                                                    # calm closed smile
        L.line(hx_ - 4, my + 1, hx_ + 4, my + 1, INK); L.line(hx_ - 3, my + 2, hx_ + 3, my + 2, MOSS[0])
        ink_px(L, hx_ - 5, my); ink_px(L, hx_ + 5, my); ink_px(L, hx_ - 6, my - 1); ink_px(L, hx_ + 6, my - 1)
    L.emitting = False
    # thread-like tentacle fronds: drag behind the head's motion (lag grows down the thread), curl outward on the inhale
    def frond(x, y, ang, ln, ph, col, side):
        px_, py_ = x, y
        for j in range(ln):
            u = j / ln
            a = ang + .45 * K.h2(t, 1, ph - u * .5) * u * 1.6 + side * .55 * (warden_breath(t - .08 - u * .1) - .4) * u \
                + 6 * (warden_head(t - u * .08) - warden_head(t - u * .08 - .03)) * u * side
            px_ += math.sin(a); py_ += math.cos(a)
            if j == ln - 1: emit(L, L.px, round(px_), round(py_), GOLD[0])
            else: ink_px(L, px_, py_, col)
    for i in range(7):
        frond(HCX - 15 + i * 5 + (2 if i == 3 else 0) * 0, HCY + 16 + abs(i - 3) * -.7, (i - 3) * .16, 14 + (i * 3 % 7), i * .13, SEA[1] if i % 2 else MOSS[0], (i - 3) / 3)
    for i, (x, y) in enumerate([(cx - 36, 124), (cx - 30, 134), (cx + 34, 128), (cx - 14, 150), (cx + 20, 150), (cx + 38, 112)]):
        frond(x, y, (i - 2) * .1, 13 + i * 2, i * .2, MOSS[0], -1 if x < cx else 1)
    draw_ring(True)
    # exhale sigh: motes rising from the parted mouth, drifting and fading
    for k in range(6):
        u = ((t - .55) * 1.4 - k * .08)
        if 0 < u < .5:
            x = HCX + 3 * math.sin(TAU * (u * 1.5 + k * .3)) + (k - 2.5); y = my + 2 - u * 40
            emit(L, L.px, round(x), round(y), SEA[0] if u < .25 else SEA[1])
    glows = [G(HCX, HCY + 2, SEA[0], 46 + 4 * br, h=12., k=(.22, .1), cut=(.42, .14), wrap=.2, halo=32 + 4 * br, gk=.55),
             G(cx, top + 9, GOLD[0], 30, h=5., k=(.18 + .08 * hg, .1), cut=(.38, .12), wrap=.3, gk=0),
             G(cx - 8, 118, GOLD[1], 22, h=4., k=(.18, .08), wrap=.1, gk=.9)]
    for cz, x, y, i, a in ring:
        if cz > .45 and i % 2: glows.append(G(x, y, GOLD[0], 14, h=5., k=(.22 + .12 * flash, .1), wrap=.1, gk=0, halo=7 + 3 * flash))
    light(L, glows)
    return Sprite(L, FEET_B, glows)

CREATURES = dict(small=(small, FEET_S), medium=(medium, FEET_M), large=(large, FEET_L), boss=(boss, FEET_B))

# ---------------------------------------------------------------- ground + compositing (shared by solo + lineup)
def scr_arr(out, m, col, k):
    out[m] = 255 - (255 - out[m]) * (255 - np.array(col, float) * k) / 255

def outline_rgba(sp):
    a = sp.a.copy(); m = a[..., 3] > 0
    d = np.zeros_like(m); d[1:] |= m[:-1]; d[:-1] |= m[1:]; d[:, 1:] |= m[:, :-1]; d[:, :-1] |= m[:, 1:]
    a[d & ~m] = (*INK, 255); return a

def ground_pass(out, sp, ox, oy, gtop):
    """cast shadow + coloured glow spill on the shared floor (rows >= gtop) for a sprite pasted at (ox, oy).
    Shadow: every sprite row is projected onto the floor away from the upper-left key light (right + toward the viewer);
    rows near the feet make the hard contact core, the rest the cast band."""
    H, W = out.shape[:2]; feet = oy + sp.feet
    m = sp.a[..., 3] > 0
    hmin = np.full((H, W), 1e9)
    for y in range(sp.H):
        row = m[y]
        if not row.any(): continue
        h = sp.feet - y
        if h < -1: continue
        h = max(0, h)
        ty = feet + 1 + int(h * SH_SY); dx = int(round(h * SH_SX))
        if not (0 <= ty < H): continue
        xs = np.flatnonzero(row) + ox + dx; xs = xs[(xs >= 0) & (xs < W)]
        hmin[ty, xs] = np.minimum(hmin[ty, xs], h)
        if ty + 1 < H and h < 3: hmin[ty + 1, xs] = np.minimum(hmin[ty + 1, xs], h)    # 2-row contact core under the feet
    # close 1px gaps between projected rows
    for _ in range(2):
        hmin = np.minimum(hmin, np.where(np.isfinite(hmin), 1e9, 1e9))
        up = np.roll(hmin, 1, 0); dn = np.roll(hmin, -1, 0)
        fill = (hmin > 1e8) & (up < 1e8) & (dn < 1e8); hmin[fill] = np.maximum(up, dn)[fill]
    yy, xx = np.mgrid[0:H, 0:W]
    floor = yy >= gtop
    cut = max(3, sp.H * .06)
    out[floor & (hmin < 1e8)] = CAST
    out[floor & (hmin <= cut)] = CONTACT
    # glow spill: hard 3-band coloured light on the floor (falls off with source height + distance)
    for g in sp.glows:
        if g.get('gk', 0) <= 0: continue
        gx, gyy = ox + g['x'], oy + g['y']; hgt = max(0., feet - gyy)
        R = g['R'] * 1.1 * g['gk'] + 2
        d = np.sqrt(((xx - gx) / R) ** 2 + ((yy - feet) / (R * .3)) ** 2) + hgt / (R * 2.4)
        I = np.clip(1 - d, 0, 1) * min(1., g['gk'])
        gc = np.array(g.get('gcol', g['col']), float)
        for lo, k in ((.6, .34), (.36, .2), (.14, .1)):
            band = floor & (I > lo); out[band] = out[band] * (1 - k) + gc * k; floor = floor & ~band

def halo_pass(out, sp, ox, oy, gtop):
    H, W = out.shape[:2]; yy, xx = np.mgrid[0:H, 0:W]; wall = yy < gtop
    for g in sp.glows:
        R = g.get('halo', 0)
        if not R: continue
        d = np.hypot(xx - (ox + g['x']), yy - (oy + g['y']))
        scr_arr(out, wall & (d <= R * .55), g['col'], .16); scr_arr(out, wall & (d > R * .55) & (d <= R), g['col'], .08)

def paste(out, sp, ox, oy):
    a = outline_rgba(sp); H, W = out.shape[:2]
    y0, x0 = max(0, oy), max(0, ox); y1, x1 = min(H, oy + sp.H), min(W, ox + sp.W)
    sub = a[y0 - oy:y1 - oy, x0 - ox:x1 - ox]; mm = sub[..., 3] > 0
    out[y0:y1, x0:x1][mm] = sub[..., :3][mm]

def floor_canvas(H, W, gtop):
    out = np.zeros((H, W, 3), float); out[:] = BG; out[gtop:] = GROUND
    out[gtop] = K.mix(GROUND, BG, .5)
    return out

def solo_frame(name, i):
    fn, feet = CREATURES[name]; sp = fn(i / N); F = FRAME[name]; H = SIZES[name]
    ox = (F - H) // 2; feetF = int(F * .80); oy = feetF - feet
    gtop = feetF - max(3, H // 10)
    out = floor_canvas(F, F, gtop)
    halo_pass(out, sp, ox, oy, gtop); ground_pass(out, sp, ox, oy, gtop)
    out = np.round(out).astype(np.uint8); paste(out, sp, ox, oy)
    return Image.fromarray(out)

GN = None
def gnome_frame(i):
    global GN
    here = os.path.dirname(os.path.abspath(__file__)); base = os.path.join(here, '..', 'art-creator-guide-v2', 'sprites', 'gnome')
    if GN is None:
        strip = np.array(Image.open(os.path.join(base, 'gnome-player-strip.png')).convert('RGBA'))
        u = np.zeros(strip.shape[:2], bool)
        for f in os.listdir(os.path.join(base, 'layers')):
            if not f.startswith('shadow'): u |= np.array(Image.open(os.path.join(base, 'layers', f)).convert('RGBA'))[..., 3] > 0
        strip[~u] = 0; GN = [strip[19:74, k * 64 + 12:k * 64 + 52] for k in range(6)]
    return GN[i * 6 // N]

class Raw:
    """an already-outlined RGBA sprite (the gnome) wrapped for ground_pass/paste."""
    def __init__(s, a, feet): s.a = a; s.H, s.W = a.shape[:2]; s.feet = feet; s.glows = []

LW, LH = 400, 236; GROUND_Y = 188
XS = dict(small=26, medium=92, gnome=142, large=210, boss=322)
def lineup_frame(i):
    gtop = GROUND_Y - 12
    out = floor_canvas(LH, LW, gtop)
    sps = {}
    for name in ('boss', 'large', 'medium', 'small'):
        fn, feet = CREATURES[name]; sps[name] = fn(i / N)
    g = gnome_frame(i); gm = g.copy(); gsp = Raw(gm, g.shape[0] - 3)
    order = ['boss', 'large', 'medium', 'small']
    pos = {nm: (XS[nm] - SIZES[nm] // 2, GROUND_Y - CREATURES[nm][1]) for nm in order}
    pos['gnome'] = (XS['gnome'] - g.shape[1] // 2, GROUND_Y - gsp.feet)
    for nm in order: halo_pass(out, sps[nm], *pos[nm], gtop)
    for nm in order: ground_pass(out, sps[nm], *pos[nm], gtop)
    ground_pass(out, gsp, *pos['gnome'], gtop)
    out = np.round(out).astype(np.uint8)
    for nm in order: paste(out, sps[nm], *pos[nm])
    gx, gy = pos['gnome']; sub = out[gy:gy + g.shape[0], gx:gx + g.shape[1]]; mm = g[..., 3] > 0; sub[mm] = g[..., :3][mm]
    for nm, txt in list(NAMES.items()) + [('gnome', 'GNOME')]:
        pix_text(out, txt, XS[nm], LH - 12)
    return Image.fromarray(out)

FONT = {  # 3x5 pixel font
 'A': '010101111101101', 'B': '110101110101110', 'C': '011100100100011', 'D': '110101101101110', 'E': '111100110100111', 'F': '111100110100100',
 'G': '011100101101011', 'H': '101101111101101', 'I': '111010010010111', 'K': '101101110101101', 'L': '100100100100111', 'M': '101111111101101',
 'N': '110101101101101', 'O': '010101101101010', 'P': '110101110100100', 'R': '110101110101101', 'S': '011100010001110', 'T': '111010010010010',
 'U': '101101101101111', 'W': '101101111111101', 'Y': '101101010010010', 'Z': '111001010100111', ' ': '000000000000000'}
def pix_text(out, txt, cx, y, col=K.hx('#e6d6c4')):
    w = len(txt) * 4 - 1; x = cx - w // 2
    out[y - 2:y + 7, x - 2:x + w + 2] = K.hx('#241a3a')                 # tiny dark plate behind the name
    for ch in txt:
        g = FONT.get(ch, FONT[' '])
        for k, b in enumerate(g):
            if b == '1': out[y + k // 3, x + k % 3] = col
        x += 4

def save_gif(frames, path, scale, ms=MS):
    """one global palette for the loop (no shimmer). Over 256 colours: the two nearest colours merge into the more
    common one until 256 remain (lone glints survive, near-twin light tints merge first). No dither."""
    raw = np.stack([np.array(f.convert('RGB')) for f in frames]); n, h, w, _ = raw.shape
    cols, inv, cnt = np.unique(raw.reshape(-1, 3), axis=0, return_inverse=True, return_counts=True)
    inv = inv.ravel(); rep = np.arange(len(cols))
    if len(cols) > 256:
        alive = np.ones(len(cols), bool); C = cols.astype(float)
        D = ((C[:, None] - C[None]) ** 2 * (.3, .59, .11)).sum(-1); D[np.diag_indices(len(C))] = 1e9
        wgt = cnt.astype(float)
        while alive.sum() > 256:
            i, j = np.unravel_index(D.argmin(), D.shape)
            if wgt[i] < wgt[j]: i, j = j, i
            rep[rep == j] = i; wgt[i] += wgt[j]; alive[j] = False; D[j, :] = 1e9; D[:, j] = 1e9
    keep = np.unique(rep); lut = np.zeros(len(cols), int); lut[keep] = np.arange(len(keep))
    idx = lut[rep][inv].reshape(n, h, w).astype(np.uint8)
    pal = cols[keep].astype(np.uint8).ravel().tolist(); pal += [0] * (768 - len(pal))
    fs = []
    for k in range(n):
        im = Image.fromarray(idx[k], 'P'); im.putpalette(pal); fs.append(im.resize((w * scale, h * scale), Image.NEAREST))
    fs[0].save(path, save_all=True, append_images=fs[1:], duration=ms, loop=0, disposal=1, optimize=False)
    return os.path.getsize(path), len(cols)

# ================================================================ PASS 3: SCENE, SCALE AND FX
# Every creature now stands in its own small set, and the lineup is a real scale-comparison scene. All layers are
# hard-banded and loop-safe (every motion is an integer number of cycles per loop), rendered back to front:
#   sky bands (+ stars / moon / cave dark)  ->  far silhouettes (heavy fog, 1px lit top edge, slide WITH the camera)
#   -> perspective floor plane (pattern in world X/Z, 4 hard depth-fog bands, shears with the camera)
#   -> portal (boss) -> mid silhouettes (dark, saturated, lit UL edge / shade DR edge) with blinking watcher eyes
#   -> hard god-ray / light-shaft wedges -> ground mist band -> back props (spore puffs, glowing caps)
#   -> back FX (aura pulses, floor glyph ring, stomp rings) -> creature halo + cast shadow + glow spill (pass 1)
#   -> hard-band vignette  -> [ background snapped to ONE fixed palette per scene: no shimmer ]
#   -> CREATURE (outlined, untouched, so it stays the highest-contrast focal point)
#   -> front FX (front half of the glyph ring, spore motes, stomp dust) -> near framing layer (low-key, kit-shaded,
#      ink-outlined, slides AGAINST the camera) -> near motes.
FRAME = dict(small=48, medium=88, large=120, boss=208)
SAVE_SCALE = dict(small=8, medium=5, large=4, boss=2)          # -> 384 / 440 / 480 / 416 px
FEETF = dict(small=42, medium=79, large=109, boss=176)          # the creature's feet line inside its solo frame

def hxs(*a): return [K.hx(c) for c in a]
def fogc(a, col, k): return np.asarray(a, float) * (1 - k) + np.array(col, float) * k
def scr(a, col, k): return 255 - (255 - np.asarray(a, float)) * (255 - np.array(col, float) * k) / 255
def fr(x): return x % 1.
def hsh(i, s=0): return fr(np.sin(i * 12.9898 + s * 78.233) * 43758.5453)

class Scene:
    """per-frame scene context: float canvas B (H x W), the camera, and a fixed theme dict."""
    def __init__(s, W, H, hz, t, th):
        s.W, s.H, s.hz, s.t, s.th = W, H, hz, t, th
        s.yy, s.xx = np.mgrid[0:H, 0:W].astype(float)
        s.c = K.cam(t); s.u = th.get('paru', min(W, 140) / 100.)
        s.B = np.zeros((H, W, 3))
    def off(s, k): return k * s.c * s.u
    def put(s, x, y, col, k=None):
        x, y = int(round(x)), int(round(y))
        if 0 <= x < s.W and 0 <= y < s.H: s.B[y, x] = col if k is None else scr(s.B[y, x], col, k)

def sil(shapes, off, W, H):
    """silhouette mask (W x H) from simple shapes slid by `off` px."""
    im = Image.new('L', (W, H), 0); d = ImageDraw.Draw(im); R = lambda v: int(round(v))
    for s in shapes:
        k, x = s[0], s[1] + off
        if k == 'hill':
            _, _, cy, rx, ry = s; d.ellipse([R(x - rx), R(cy - ry), R(x + rx), R(cy + ry)], fill=1)
        elif k == 'mush':
            _, _, b, h, r = s; w = max(1, r * .2)
            d.polygon([(R(x - w), R(b)), (R(x + w), R(b)), (R(x + w * .7), R(b - h)), (R(x - w * .7), R(b - h))], fill=1)
            d.chord([R(x - r), R(b - h - r * .65), R(x + r), R(b - h + r * .65)], 180, 360, fill=1)
        elif k == 'spire':
            _, _, b, h, w = s; d.polygon([(R(x - w), R(b)), (R(x + w), R(b)), (R(x + w * .2), R(b - h)), (R(x - w * .1), R(b - h + 2))], fill=1)
        elif k == 'pine':
            _, _, b, h, w = s
            for j in range(3):
                yb = b - h * j * .28; d.polygon([(R(x - w * (1 - j * .22)), R(yb)), (R(x + w * (1 - j * .22)), R(yb)), (R(x), R(yb - h * .45))], fill=1)
            d.rectangle([R(x - 1), R(b), R(x), R(b + 2)], fill=1)
        elif k == 'tree':
            _, _, b, h, w = s; d.rectangle([R(x - w * .16), R(b - h * .6), R(x + w * .16), R(b)], fill=1)
            for ox, oy, rr in ((0, -h * .72, w * .6), (-w * .42, -h * .55, w * .42), (w * .45, -h * .58, w * .44)):
                d.ellipse([R(x + ox - rr), R(b + oy - rr * .8), R(x + ox + rr), R(b + oy + rr * .8)], fill=1)
        elif k == 'dead':
            _, _, b, h, w = s; tw = max(1.5, w * .16)
            d.polygon([(R(x - tw), R(b)), (R(x + tw), R(b)), (R(x + tw * .5), R(b - h)), (R(x - tw * .5), R(b - h))], fill=1)
            for fy, ln, sg in ((.45, w, -1), (.62, w * .8, 1), (.8, w * .55, -1), (.3, w * .6, 1)):
                y0 = b - h * fy; d.line([R(x), R(y0), R(x + sg * ln), R(y0 - ln * .7)], fill=1, width=max(1, R(tw * .6)))
                d.line([R(x + sg * ln * .6), R(y0 - ln * .42), R(x + sg * ln * .75), R(y0 - ln * 1.0)], fill=1, width=1)
        elif k == 'stal':                                  # hanging stalactite (from a ceiling line)
            _, _, top, h, w = s; d.polygon([(R(x - w), R(top)), (R(x + w), R(top)), (R(x + w * .2), R(top + h)), (R(x - w * .1), R(top + h * .9))], fill=1)
        elif k == 'mite':                                  # standing stalagmite
            _, _, b, h, w = s; d.polygon([(R(x - w), R(b)), (R(x + w), R(b)), (R(x + w * .15), R(b - h)), (R(x - w * .2), R(b - h * .92))], fill=1)
        elif k == 'arch':
            _, _, b, h, w, th = s; d.arc([R(x - w), R(b - h), R(x + w), R(b + h)], 180, 360, fill=1, width=th)
        elif k == 'root':                                  # a thick root humping out of the ground between x and x1
            _, _, b, x1, h, w = s; x1 += off
            pts = [(R(x + (x1 - x) * u), R(b - h * math.sin(math.pi * u))) for u in np.linspace(0, 1, 16)]
            d.line(pts, fill=1, width=w)
            for p in (pts[0], pts[-1]): d.ellipse([p[0] - w // 2 - 1, p[1] - w // 3, p[0] + w // 2 + 1, p[1] + w // 2], fill=1)
        elif k == 'rect':
            _, _, y0, x1, y1 = s; d.rectangle([R(x), R(y0), R(x1 + off), R(y1)], fill=1)
        elif k == 'grass':
            _, _, b, h, n = s
            for j in range(n):
                a = (j / max(1, n - 1) - .5) * 1.1; d.line([R(x + j - n / 2), R(b), R(x + j - n / 2 + math.sin(a) * h * .5), R(b - h * math.cos(a) * (.7 + .3 * hsh(j, x)))], fill=1)
    return np.array(im) > 0

def edge_ul(m): return m & (~K.shift(m, 1, 0) | ~K.shift(m, 0, 1))
def edge_dr(m): return m & (~K.shift(m, -1, 0) | ~K.shift(m, 0, -1))

def paint_sil(sc, m, base, hi, lo):
    B = sc.B; B[m] = base; B[edge_dr(m)] = lo; B[edge_ul(m)] = hi

def sky(sc):
    th = sc.th; bands = th['sky']; Hz = sc.hz
    bi = np.clip((sc.yy * len(bands) / max(Hz, 1)).astype(int), 0, len(bands) - 1)
    sc.B[:] = np.array(bands, float)[bi]
    for i in range(th.get('stars', 0)):                                      # stars: fixed, a few twinkle (2 states)
        x, y = hsh(i, 1) * sc.W + sc.off(th.get('par_far', 1.) * .5), hsh(i, 2) * Hz * .85
        tw = (int(sc.t * 8) + i) % 5 == 0
        col = K.CREAM if (i % 4 == 0 and not tw) else th.get('starc', K.hx('#9a88c8'))
        sc.put(x, y, col)
        if i % 9 == 0 and not tw:
            for dx, dy in ((1, 0), (-1, 0), (0, 1), (0, -1)): sc.put(x + dx, y + dy, th.get('starc', K.hx('#9a88c8')), .5)
    mo = th.get('moon')
    if mo:                                                                   # banded moon (lit upper-left) + 3 hard halo bands
        x, y, r, rmp = mo; x += sc.off(th.get('par_far', 1.) * .6)
        d = np.hypot(sc.xx - x, sc.yy - y)
        for R_, k in ((r * 2.6, .07), (r * 1.9, .1), (r * 1.4, .14)):
            m = d <= R_; sc.B[m] = scr(sc.B[m], rmp[1], k)
        sc.B[d <= r] = rmp[2]
        d2 = np.hypot(sc.xx - x + r * .25, sc.yy - y + r * .25); sc.B[(d <= r) & (d2 <= r * .92)] = rmp[1]
        d3 = np.hypot(sc.xx - x + r * .45, sc.yy - y + r * .45); sc.B[(d <= r) & (d3 <= r * .5)] = rmp[0]
        for cx_, cy_, cr in ((.3, .2, .2), (-.25, .35, .14), (.1, -.35, .12)):     # craters: shaded dimples
            m = (np.hypot(sc.xx - x - cx_ * r, sc.yy - y - cy_ * r) <= cr * r) & (d <= r)
            sc.B[m] = rmp[2]; sc.B[m & (np.hypot(sc.xx - x - cx_ * r - 1, sc.yy - y - cy_ * r - 1) > cr * r)] = rmp[3]

def far(sc):
    th = sc.th
    for key, par in (('far2', .6), ('far', 1.)):
        if key not in th: continue
        sh, base, hi = th[key]
        m = sil(sh, round(sc.off(th.get('par_far', 1.) * par)), sc.W, sc.H)
        sc.B[m] = base; sc.B[edge_ul(m) & ~K.shift(m, 0, 1)] = hi

def floor(sc):
    """perspective floor: world X/Z from screen rows, a pattern in world space, 4 hard fog bands toward the horizon."""
    th = sc.th; Hz = sc.hz; yp = th['yp']; vx = th.get('vx', sc.W / 2)
    fl = sc.yy >= Hz; dz = np.maximum(sc.yy - Hz + .6, .6)
    shear = sc.c * th.get('shear', 2.) * sc.u * (yp - sc.yy) / max(yp - Hz, 1)
    X = (sc.xx - vx - shear) * 9. / dz; Z = 9. * 16 / dz - 9. * 16 / (yp - Hz + .6)
    cols = th['floor']; kind = th['fkind']; t = sc.t
    if kind == 'rings':
        r = np.hypot(X * .9, Z * 1.6); ang = np.arctan2(Z * 1.6, X * .9)
        ring = np.floor(r / th.get('ringp', 7.) - 2 * t) % 2; spoke = np.floor(ang * th.get('spokes', 12) / TAU + t * 2) % 2
        pat = np.where(r < th.get('ringmax', 60), (ring + spoke * (r > 9)) % 2, (np.floor(X / 6) + np.floor(Z / 4)) % 2)
    elif kind == 'tiles':                                   # flagstones: mortar lines converge on the vanishing point
        tx, tz = th.get('tile', (7., 3.))
        u, v = X / tx + .5 * (np.floor(Z / tz) % 2), Z / tz
        pat = ((fr(u) < .09 * dz / 6 + .06) | (fr(v) < .14)).astype(int)
        pat = np.where(pat == 0, (hsh(np.floor(u) * 7 + np.floor(v) * 13) > .7).astype(int) * 2, 1)
    elif kind == 'meadow':                                  # grass stripes + sparse tufts (fixed in world space)
        pat = (np.floor(Z / th.get('stripe', 3.)) % 2).astype(int)
        tuft = (fr(X / 3.1 + .37 * np.floor(Z / 1.3)) < .12) & (fr(Z / 1.3) < .3)
        pat = np.where(tuft, 2, pat)
    else:                                                   # 'soil' with roots snaking across in world space
        pat = (np.floor(Z / 4) % 2).astype(int)
        for i, (x0, a, f, w) in enumerate(th.get('roots', ())):
            cxr = x0 + a * np.sin(Z * f + i)
            dd = np.abs(X - cxr)
            pat = np.where(dd < w, 2, pat); pat = np.where((dd < w) & (X - cxr < -w * .4), 3, pat)
    F = np.array(cols, float)[np.clip(pat, 0, len(cols) - 1).astype(int)]
    d = (sc.yy - Hz) / max(sc.H - Hz, 1)
    fk = np.where(d < .12, .62, np.where(d < .3, .42, np.where(d < .55, .22, 0.)))
    F = F * (1 - fk[..., None]) + np.array(th['fog'], float) * fk[..., None]
    sc.B[fl] = F[fl]
    sc.B[sc.yy == Hz] = fogc(th['fog'], K.CREAM, .2)
    sc.X, sc.Z, sc.dz = X, Z, dz

def world_to_screen(sc, X, Z):
    """inverse of the floor mapping (for props/rings placed in world space)."""
    th = sc.th; yp = th['yp']; Hz = sc.hz
    dz = 9. * 16 / (Z + 9. * 16 / (yp - Hz + .6)); y = Hz - .6 + dz
    shear = sc.c * th.get('shear', 2.) * sc.u * (yp - y) / max(yp - Hz, 1)
    return th.get('vx', sc.W / 2) + shear + X * dz / 9., y, dz

def spiral(sc, cx, cy, pal, arms=2, ring=8., warp=1.2):
    dx, dy = sc.xx - cx, sc.yy - cy; r, a = np.hypot(dx, dy), np.arctan2(dy, dx); n = len(pal)
    v = r / ring + arms * n * a / TAU + warp * np.sin(r * .25 - TAU * sc.t) - sc.t * n
    return np.array(pal, float)[np.floor(v).astype(int) % n], r, a

def portal(sc):
    po = sc.th.get('portal')
    if not po: return
    x, y, R, pal, rim = po; x += sc.off(.8)
    P, r, a = spiral(sc, x, y, pal, **sc.th.get('pspin', {}))
    inside = r <= R
    sc.B[inside] = fogc(P[inside], sc.th['fog'], .12)
    lip = inside & (r > R - 3); sc.B[lip] = fogc(sc.B[lip], INK, .5)
    halo = (r > R + 2.6) & (r <= R + 9) & (sc.yy < sc.hz)
    sc.B[halo] = scr(sc.B[halo], rim, .16)
    sc.B[(r > R) & (r <= R + 1.4)] = rim; sc.B[(r > R + 1.4) & (r <= R + 2.6)] = INK
    for i in range(16):                                    # counter-rotating tick runes on the rim (1/16 turn per loop)
        q = TAU * (i / 16 - sc.t / 16); sc.put(x + (R + .7) * math.cos(q), y + (R + .7) * math.sin(q), K.CREAM)

def mid(sc):
    th = sc.th
    if 'mid' not in th: return
    m = sil(th['mid'], round(sc.off(th.get('par_mid', 1.8))), sc.W, sc.H)
    if 'midclip' in th: m &= sc.yy < sc.hz + th['midclip']
    paint_sil(sc, m, th['midc'], th['midhi'], th['midlo'])
    sc.midm = m

def watchers(sc, pts, col, lidc, par=1.8, size=1):
    """pairs of watcher eyes in the dark: open, blink on their own clocks, pupils dart (curious, never menacing)."""
    for i, (x, y) in enumerate(pts):
        x = round(x + sc.off(par)); o = 1 - K.lid(sc.t, [(fr(i * .29 + .1), .05, .06, .1), (fr(i * .29 + .55), .03, 0., .05)])
        pd = (int(sc.t * 4) + i) % 3 == 0
        for ex in (x - 1 - size, x + 1):
            if o > .5:
                for yy in range(size + 1):
                    for xx in range(size + 1): sc.put(ex + xx, y - yy, col)
                if size: sc.put(ex + (1 if pd else 0), y, INK)
            else:
                for xx in range(size + 1): sc.put(ex + xx, y, lidc)

def rays(sc):
    th = sc.th
    if 'rays' not in th: return
    ox, oy = th.get('rayo', (-sc.W * .18, -sc.H * .26))
    for j, (a, w, k) in enumerate(th['rays']):
        a = a + .02 * K.h2(sc.t, 1, j * .3); L_ = 3 * max(sc.W, sc.H)
        pts = [(ox, oy), (ox + L_ * math.cos(a - w), oy + L_ * math.sin(a - w)), (ox + L_ * math.cos(a + w), oy + L_ * math.sin(a + w))]
        im = Image.new('L', (sc.W, sc.H), 0); ImageDraw.Draw(im).polygon([(round(p[0]), round(p[1])) for p in pts], fill=1)
        m = np.array(im) > 0
        if th.get('raystop'): m &= sc.yy < th['raystop']
        sc.B[m] = scr(sc.B[m], th['ray'], k)
        if th.get('raymotes'):                              # dust specks drifting down inside each shaft
            for i in range(th['raymotes']):
                h = hsh(i + j * 31, 5); s_ = fr(h + sc.t * (1 + i % 2))
                yy = s_ * sc.H; xx = ox + (yy - oy) / math.tan(a) + (hsh(i, 9) - .5) * w * 2.2 * (yy - oy) + 1.5 * math.sin(TAU * (sc.t + h))
                if 0 <= yy < sc.hz + 30 and m[min(sc.H - 1, int(yy)), min(sc.W - 1, max(0, int(xx)))]: sc.put(xx, yy, th['ray'], .6)

def mist(sc, y0, h, col, k, wl=30.):
    """ground mist: a hard band whose top edge rolls along (loop-safe: one wave length per loop)."""
    top = y0 + np.round(1.2 * np.sin(TAU * (sc.xx / wl + sc.t)) + .8 * np.sin(TAU * (sc.xx / (wl * .53) - 2 * sc.t)))
    m = (sc.yy >= top) & (sc.yy < y0 + h); sc.B[m] = fogc(sc.B[m], col, k)
    m2 = (sc.yy >= top - 2) & (sc.yy < top); sc.B[m2] = fogc(sc.B[m2], col, k * .5)

def vignette(sc):
    cx, cy = sc.W / 2 - .5, sc.H / 2 - .5
    e = ((sc.xx - cx) / (sc.W * .6)) ** 2 + ((sc.yy - cy) / (sc.H * .6)) ** 2
    for lim, k in ((1.0, .15), (1.22, .25), (1.5, .34)):
        m = e > lim; sc.B[m] = fogc(sc.B[m], sc.th['vig'], k)

# ---------- props on a kit Layer (shaded by the key light, ink outline), stamped into the scene
def prop_layer(sc):
    return canvas(max(sc.W, sc.H))
def stamp(dst, L, fogcol=None, fk=0., outline=True, H=None, W=None):
    a = L.arr(); H = H or dst.shape[0]; W = W or dst.shape[1]; a = a[:H, :W]; m = a[..., 3] > 0
    if not m.any(): return m
    col = a[..., :3].astype(float)
    if fogcol is not None and fk > 0:
        em = K.emissive(L)[:H, :W]; col[~em] = fogc(col[~em], fogcol, fk)
    if outline:
        ring = K.dilate(m, 1) & ~m; dst[ring] = INK if fogcol is None or fk == 0 else fogc(INK, fogcol, fk * .7)
    dst[m] = col[m]; return m

def puff(L, x, b, h, r, t, ph, rmp=GOLD, stem=None, sway=1.):
    """glowing spore puff: a thin bending stem and an emissive banded seed-head that bobs."""
    sw = sway * K.h2(t, 1, ph); hx = x + sw; hy = b - h + .4 * K.hover(t, ph)
    L.line(x, b, (x + hx) / 2 + sw * .3, (b + hy) / 2, (stem or ROOT)[1]); L.line((x + hx) / 2 + sw * .3, (b + hy) / 2, hx, hy, (stem or ROOT)[1])
    orb(L, hx, hy, r, rmp)
    if r >= 2: emit(L, L.px, round(hx + r + .5), round(hy - 1), rmp[0]); emit(L, L.px, round(hx - r - .5), round(hy + 1), rmp[1])
    return hx, hy

def capshroom(L, x, b, h, r, rmp, t, ph, glow=False):
    s_ = K.shaded_cylinder(L, [(x - max(1, r * .3), b - h), (x + max(1, r * .3), b - h), (x + max(1, r * .38), b), (x - max(1, r * .38), b)], EYEW, spec=False)
    cy = b - h + .3 * K.hover(t, ph)
    if glow:
        L.emitting = True; L.ell(x, cy, r, r * .6, rmp[1]); L.ell(x - .5, cy - .5, r * .6, r * .35, rmp[0]); L.emitting = False
        a = L.arr(); m = K.mask_ell(x, cy, r, r * .6) & (K.YY > cy); a[m, :3] = rmp[2]; L.put(a)
    else:
        K.shaded_sphere(L, x, cy, r, r * .65, rmp, clip=K.YY <= cy + 1, cast=1)

def motes(dst, W, H, t, n, cols, box, seed=1, mode='rise', k=1, big=0, put=None):
    """loop-safe motes: rise (spores) / fall (dust) / orbit. box = (x0, y0, x1, y1)."""
    x0, y0, x1, y1 = box
    for i in range(n):
        h = hsh(i, seed); kk = k + (i % 2)
        s_ = fr(h + t * kk * (1 if mode == 'rise' else -1))
        y = y1 - s_ * (y1 - y0)
        x = x0 + hsh(i, seed + 3) * (x1 - x0) + 2.2 * math.sin(TAU * (s_ * 2 + h)) * (1 + big)
        c = cols[0] if s_ < .45 or mode != 'rise' else (cols[1] if s_ < .8 else cols[2])
        if mode == 'rise' and s_ > .92: continue
        xi, yi = int(round(x)), int(round(y))
        if put: put(xi, yi, c, i); continue
        if 0 <= xi < W - big and 0 <= yi < H - big:
            dst[yi:yi + 1 + big, xi:xi + 1 + big] = c

# ---------- creature FX (drawn in frame coordinates; ox, oy = creature placement)
def aura_pulses(sc, x, y, cols, R0, R1, n=2, k=.22, below=None):
    """hard concentric rings expanding out of the warden (n per loop), screen-tinted onto the background only."""
    r = np.hypot(sc.xx - x, (sc.yy - y) * 1.08)
    for j in range(n):
        u = fr(sc.t * 1 + j / n); R = R0 + (R1 - R0) * K.sm(u) ** .8
        w = 2.5 - 1.2 * u; kk = k * (1 - u) ** .7
        m = (r > R - w) & (r <= R)
        if below is not None: m &= sc.yy < below
        sc.B[m] = scr(sc.B[m], cols[j % len(cols)], kk)
        m2 = (r > R - w - 3) & (r <= R - w)
        if below is not None: m2 &= sc.yy < below
        sc.B[m2] = scr(sc.B[m2], cols[j % len(cols)], kk * .35)

def floor_ellipse(sc, x, y, rx, ry, w=1.):
    d = np.hypot((sc.xx - x) / max(rx, .5), (sc.yy - y) / max(ry, .5))
    return (d <= 1) & (d > 1 - w / max(ry, .5) * .9)

def glyph_ring(dst, x, y, rx, ry, n, t, cols, front, fogcol=None):
    """a ring of runes lying on the floor around (x, y): a dashed gold ellipse (dashes crawl round) carrying 5x5
    glyphs that creep one slot per loop. Back half dim (fogged), front half bright and ink-backed so it reads over
    feet and coils."""
    H, W = dst.shape[:2]
    def P(px, py, c):
        if 0 <= px < W and 0 <= py < H: dst[py, px] = c
    lc = GOLD[1] if front else tuple(int(v) for v in fogc(GOLD[2], fogcol, .4))
    seen = set()
    for a in np.linspace(0, TAU, int(rx * 7), endpoint=False):
        if (math.sin(a) >= 0) != front: continue
        if (int(a * 48 / TAU + t * 6)) % 3 == 0: continue
        px, py = int(round(x + rx * math.cos(a))), int(round(y + ry * math.sin(a)))
        if (px, py) not in seen: seen.add((px, py)); P(px, py, lc)
    for i in range(n):
        a = TAU * (i / n + t / n); z = math.sin(a)
        if (z >= 0) != front: continue
        gx, gy = int(round(x + rx * math.cos(a))), int(round(y + ry * z)) - 1
        col = cols[i % len(cols)]
        if not front and fogcol is not None: col = tuple(int(v) for v in fogc(col, fogcol, .45))
        rows = GLY[(i * 5 + int(t * 1)) % len(GLY)].split(',')
        pts = [(gx - 2 + ii, gy - 2 + j) for j, row in enumerate(rows) for ii, ch in enumerate(row) if ch == '1']
        bk = INK if front else tuple(int(v) for v in fogc(INK, fogcol, .3))
        for px, py in pts:
            for qx, qy in ((1, 0), (-1, 0), (0, 1), (0, -1)):
                if (px + qx, py + qy) not in pts: P(px + qx, py + qy, bk)
        for px, py in pts: P(px, py, col)

# ---------- near framing layer (low-key, slides against the camera, rim-lit by the scene's light)
def near_layer(sc, out):
    th = sc.th; els = th.get('near', ())
    if not els: return
    oN = sc.off(th.get('par_near', -4.))
    L = prop_layer(sc); fg = th['fg']; t = sc.t
    for el in els:
        k = el[0]; ph = el[-1]
        sw = 1.0 * K.h2(t, 1, ph)
        if k == 'leaf':
            _, x, y, a, ln, wd, cu, ph = el; K.leaf(L, x + oN, y, a + .05 * K.h2(t, 1, ph), ln, wd, th.get('fgl', fg), cu)
        elif k == 'root':
            _, pts, ph = el; K.shaded_tube(L, [(px + oN + sw * i / len(pts) * .6, py, w) for i, (px, py, w) in enumerate(pts)], th.get('fgw', fg), cast=1)
        elif k == 'mush':
            _, x, b, h, r, ph = el; capshroom(L, x + oN, b, h, r, th.get('fgc', fg), t, ph, glow=th.get('fgglow', False))
        elif k == 'puff':
            _, x, b, h, r, ph = el; puff(L, x + oN, b, h, r, t, ph, th.get('puffc', GOLD), stem=fg, sway=1.4)
        elif k == 'grass':
            _, x, b, n, ln, ph = el
            for j in range(n):
                a = -math.pi / 2 + (j / max(1, n - 1) - .5) * 1.0 + .08 * K.h2(t, 1, ph + j * .1)
                K.leaf(L, x + oN + j * 2 - n, b, a, ln * (.7 + .3 * hsh(j, x)), max(1.4, ln * .12), th.get('fgl', fg), .15 * (j - n / 2) / n, veins=False)
        elif k == 'stalag':
            _, x, b, h, w, ph = el; x += oN
            K.shaded_cone(L, [(x - w, b), (x + w, b), (x + w * .15, b - h), (x - w * .15, b - h)], th.get('fgs', fg), tilt=.1)
        elif k == 'stalac':
            _, x, top, h, w, ph = el; x += oN
            K.shaded_cone(L, [(x - w, top), (x + w, top), (x + w * .1, top + h)], th.get('fgs', fg), tilt=-.1)
        elif k == 'vine':
            _, x, top, ln, ph = el; x += oN
            pts = [(x + 2.2 * K.h2(t, 1, ph - j * .07) * j / 6, top + j * ln / 6, 1.1 - j * .08) for j in range(7)]
            K.shaded_tube(L, pts, th.get('fgw', fg))
            for j in (2, 4, 6):
                px_, py_, _ = pts[j]; K.leaf(L, px_, py_, .6 + (j % 4) * .5 - .4, 4 + j * .4, 1.6, th.get('fgl', fg), .2, veins=False)
        elif k == 'eye':
            _, x, y, r, ph = el; x += oN; y += 1.2 * K.hover(t, ph)
            lx = 1 if x < sc.W / 2 else -1
            K.shaded_tube(L, [(x, y, 1.1), (x - lx * 4, y - 7 + sw, .9), (x - lx * 6, y - 14, .8)], th.get('fgw', fg), cast=1)
            K.eye_orb(L, x, y, r, th.get('fge', ORB), t, ph, (lx, 1))
    lt = th.get('nearlight')
    if lt:
        x, y, col, R = lt; K.point_light(L, x, y, col, R, h=3, k=(.34, .16), cut=(.5, .25))
    stamp(out, L, H=sc.H, W=sc.W)

# ---------- themes
FGM = K.ramp('#6a9a5a', '#3a6a48', '#24443a', '#142a26')        # dark meadow grass (near plane)
FGR = K.ramp('#8a6a5a', '#5a4040', '#3a2830', '#22161e')        # near-plane root bark
FGC = K.ramp('#8a86a8', '#5a587a', '#3a3858', '#222038')        # near-plane cave stone
FGB = K.ramp('#5a8ac0', '#36589a', '#22346a', '#141838')        # night-blue near ramp
SPORE = K.ramp('#f4ffd0', '#c4f07a', '#6ac05a', '#2a6a4a')        # pale-green glowing spore heads
MOONR = K.ramp('#fff4d6', '#e6e0f8', '#b8b0e0', '#8a80c0')

TH_SMALL = dict(   # Glimmer Mite: over a glowing spore meadow at dusk
    sky=hxs('#1a1236', '#221844', '#2c1f54', '#3a2a66', '#4c3878'), stars=18, starc=K.hx('#8a78c8'), hz=27, yp=42, paru=.5,
    far=([('hill', 6, 30, 14, 5), ('hill', 34, 31, 18, 5), ('mush', 40, 27, 8, 4)], K.hx('#3e3070'), K.hx('#5a4a92')),
    floor=hxs('#3a5a50', '#30484a', '#5a8a62'), fkind='meadow', stripe=2.5, fog=K.hx('#4c4a80'),
    mid=[('mush', 4, 31, 9, 7), ('mush', 13, 30, 4, 3), ('mush', 45, 31, 6, 5), ('grass', 38, 30, 4, 4)],
    midc=K.hx('#1c1838'), midhi=K.hx('#4a3a80'), midlo=K.hx('#120e24'), watch=[(4, 26)], wcol=GOLD[0],
    vig=K.hx('#0c0a1c'), par_near=-2.5,
    fg=FGM, near=[('grass', 4, 49, 4, 9, .2), ('grass', 45, 49, 3, 8, .6), ('puff', 42, 49, 11, 1.6, .4)],
    puffc=SPORE, nearlight=(24, 30, SPORE[1], 40))
TH_MEDIUM = dict(  # Thornback Hound: a root-tangled glade, green-gold shafts
    sky=hxs('#0e2228', '#122a30', '#163238', '#1c3c40', '#24484a'), hz=47, yp=80,
    far=([('pine', 6, 47, 24, 7), ('pine', 18, 47, 16, 5), ('pine', 70, 47, 22, 6), ('pine', 84, 47, 28, 7), ('hill', 44, 54, 50, 9)],
         K.hx('#24504e'), K.hx('#3a6c64')),
    floor=hxs('#2a4a3a', '#22403a', '#4a3a36', '#6a5040'), fkind='soil', fog=K.hx('#2e6460'),
    roots=[(-14, 5, .12, 1.6), (12, 6, .09, 2.0), (34, 4, .14, 1.4), (-34, 7, .07, 2.2)],
    mid=[('root', -6, 52, 22, 26, 5), ('root', 64, 51, 96, 22, 5), ('root', 8, 50, 30, 12, 3), ('tree', 3, 50, 44, 18), ('tree', 86, 50, 40, 16),
         ('root', 74, 50, 90, 14, 3)],
    midc=K.hx('#0e2024'), midhi=K.hx('#3f9150'), midlo=K.hx('#081418'), watch=[(9, 46), (80, 44), (20, 50)], wcol=SEA[0],
    rays=[(.62, .05, .2), (.84, .03, .13), (1.04, .05, .15)], ray=K.hx('#e4ffd0'), raymotes=10, vig=K.hx('#061014'),
    fg=FGR, fgl=FGM, near=[('root', [(-4, 70, 4), (8, 82, 3.4), (12, 92, 2.6)], .2), ('root', [(92, 74, 4), (80, 84, 3), (76, 94, 2.4)], .6),
                           ('leaf', -4, 2, .55, 22, 6, .4, .1), ('leaf', 92, 3, 2.6, 20, 5, -.4, .7), ('mush', 78, 87, 7, 4, .5)],
    fgc=K.ramp('#ffd27a', '#f08a4a', '#b04a3a', '#5a2430'), fgglow=True, nearlight=(48, 52, GOLD[0], 70))
TH_LARGE = dict(   # Hollow Stag: a moonlit hollow
    sky=hxs('#0a0c22', '#0e1230', '#141a3e', '#1c244e', '#26305e', '#323c6e'), stars=30, starc=K.hx('#7a8ac8'), hz=70, yp=110,
    moon=(26, 22, 11, MOONR),
    far2=([('hill', 20, 78, 40, 14), ('hill', 100, 76, 44, 16)], K.hx('#262e5e'), K.hx('#3a4880')),
    far=([('pine', 8, 70, 22, 6), ('pine', 16, 70, 15, 4), ('pine', 104, 70, 26, 7), ('pine', 114, 70, 18, 5), ('hill', 60, 78, 70, 9)],
         K.hx('#1e2650'), K.hx('#34407a')),
    floor=hxs('#2a3a6a', '#22305a', '#3a4c80'), fkind='meadow', stripe=4., fog=K.hx('#3a4a84'),
    mid=[('hill', -10, 76, 34, 24), ('hill', 130, 76, 32, 22), ('dead', 6, 72, 44, 15), ('dead', 110, 72, 50, 15), ('grass', 34, 71, 5, 5), ('grass', 88, 71, 5, 4)], midclip=3,
    midc=K.hx('#0c0e24'), midhi=K.hx('#5a6aaa'), midlo=K.hx('#06070f'), watch=[(6, 74), (114, 76), (26, 80)], wcol=GOLD[0],
    rays=[(.55, .04, .16), (.74, .03, .11), (.92, .045, .12)], ray=K.hx('#d8e0ff'), rayo=(10, -6), vig=K.hx('#04050e'),
    mist=(67, 10, K.hx('#6a7ab8'), .4), par_near=-5.,
    fg=FGB, near=[('leaf', -6, 118, -.6, 24, 6, .4, .2), ('leaf', -2, 112, -.2, 16, 5, .3, .5), ('leaf', 126, 118, -2.55, 22, 6, -.4, .6),
                  ('vine', 112, -2, 26, .3)],
    nearlight=(26, 22, MOONR[1], 140))
TH_BOSS = dict(    # Marrow Warden: a cavern, spiral portal behind, light shafts
    sky=hxs('#0c0818', '#120c22', '#18102c', '#1e1436', '#261a40'), hz=128, yp=178, paru=1.6,
    far=([('mite', 10, 130, 40, 12), ('mite', 30, 130, 26, 8), ('mite', 178, 130, 46, 12), ('mite', 196, 130, 30, 9), ('hill', 104, 140, 120, 14)],
         K.hx('#241a44'), K.hx('#3a2c66')),
    floor=hxs('#3a2c5a', '#2a2046', '#4a3a6a'), fkind='rings', ringp=7, spokes=16, ringmax=46, fog=K.hx('#3a2c62'),
    portal=(104, 64, 60, hxs('#1a1030', '#35295f', '#5a459e', '#35295f', '#1a1030', '#4a1f4f', '#7d2c5e', '#4a1f4f'), K.hx('#ff8ae6')),
    pspin=dict(arms=2, ring=9., warp=1.4),
    mid=[('rect', -10, -4, 218, 6), ('stal', 14, 4, 26, 9), ('stal', 34, 4, 14, 5), ('stal', 58, 4, 20, 6), ('stal', 150, 4, 18, 6), ('stal', 176, 4, 30, 9),
         ('stal', 196, 4, 16, 6), ('stal', 92, 4, 9, 4), ('stal', 124, 4, 11, 4),
         ('hill', -14, 90, 30, 70), ('hill', 222, 90, 30, 70), ('mite', 20, 134, 30, 8), ('mite', 190, 134, 36, 9)],
    midc=K.hx('#140e26'), midhi=K.hx('#5a3e8a'), midlo=K.hx('#0a0614'),
    watch=[(6, 60), (10, 92), (4, 120), (198, 52), (202, 84), (196, 116), (40, 14), (166, 14)], wcol=PETAL[0],
    rays=[(.42, .03, .2), (.58, .022, .14), (.74, .034, .16)], ray=K.hx('#ffe6b0'), rayo=(-30, -40), raymotes=14, raystop=178,
    vig=K.hx('#05030c'), par_near=-6.,
    fg=FGC, fgs=FGC, fgw=FGR, fgl=K.ramp('#7a5aa8', '#4e3878', '#2e2252', '#1a1230'),
    near=[('stalag', 6, 212, 34, 9, .1), ('stalag', 20, 212, 18, 5, .3), ('stalag', 200, 212, 40, 10, .6), ('stalag', 186, 212, 16, 5, .8),
          ('vine', 30, -2, 30, .2), ('vine', 178, -2, 36, .7), ('eye', 12, 150, 5, .35), ('eye', 196, 140, 4, .75)],
    fge=ORB, nearlight=(104, 64, K.hx('#ff8ae6'), 220))
THEMES = dict(small=TH_SMALL, medium=TH_MEDIUM, large=TH_LARGE, boss=TH_BOSS)

# ---------- per-creature scene FX
def fx_small_back(sc, sp, ox, oy, L):
    """spore meadow: glowing puffs at three depths (smaller + fogged further back), bobbing on their own clocks,
    each pooling a hard 2-band glow on the grass under it."""
    for i, (X, Z, h) in enumerate([(-30, 14, 7), (-14, 30, 6), (12, 22, 6), (26, 8, 8), (-6, 6, 9), (40, 26, 5), (-40, 4, 8),
                                   (-22, 44, 5), (30, 40, 5), (2, 52, 4), (-48, 24, 6), (50, 14, 7)]):
        x, y, dz = world_to_screen(sc, X, Z); s_ = dz / 16
        pk = .5 + .5 * K.h2(sc.t, 1, i * .23)
        for R, k in ((5.5 * s_, .1 + .05 * pk), (3 * s_, .2)):
            m = floor_ellipse(sc, x, y, R, R * .3, 99) & (sc.yy >= sc.hz); sc.B[m] = scr(sc.B[m], SPORE[1], k)
        puff(L, x, y, h * s_, max(.6, 1.6 * s_), sc.t, i * .17, SPORE, sway=.6)
def fx_small_front(sc, out, sp, ox, oy):
    cols = (SPORE[0], SPORE[1], SPORE[2])
    motes(out, sc.W, sc.H, sc.t, 9, cols, (0, 4, sc.W, sc.H - 4), seed=3, mode='rise', k=1)
    motes(out, sc.W, sc.H, sc.t, 3, (SPORE[0], SPORE[1], SPORE[1]), (0, 0, sc.W, sc.H), seed=5, mode='rise', k=2, big=1)

def fx_medium_front(sc, out, sp, ox, oy):
    # fireflies weaving through the roots (2-state blink) + spore motes drifting off the mushroom spine
    for i in range(7):
        h = hsh(i, 11); a = TAU * (sc.t * (1 + i % 2) + h)
        x = 8 + hsh(i, 12) * 72 + 6 * math.cos(a); y = 20 + hsh(i, 13) * 40 + 3 * math.sin(2 * a)
        on = (int(sc.t * 16) + i * 3) % 6 != 0
        if on and 0 <= x < sc.W and 0 <= y < sc.H: out[int(y), int(x)] = GOLD[0]
    motes(out, sc.W, sc.H, sc.t, 6, (PETAL[0], PETAL[1], PETAL[2]), (ox + 16, oy + 4, ox + 42, oy + 20), seed=7, mode='rise', k=1)

def stomp_t(t): return (t - T_HIT) % 1
def fx_large_back(sc, sp, ox, oy, L):
    """the stomp shakes the hollow: a hard dust ring + a faster rune ring run out along the floor from the hoof."""
    d = stomp_t(sc.t); hx_, hy_ = ox + 53.5 + 17 * 0, oy + FEET_L
    if d < .4:
        u = d / .4
        for R, col, kk, w in ((6 + 52 * (1 - (1 - u) ** 2), DUST[0], .5 * (1 - u), 2.), (4 + 70 * (1 - (1 - min(1, u * 1.6)) ** 2), SEA[0], .7 * max(0, 1 - u * 1.6), 1.)):
            if kk <= .03: continue
            m = floor_ellipse(sc, hx_, hy_ + 1, R, R * .22, w) & (sc.yy >= sc.hz)
            sc.B[m] = scr(sc.B[m], col, kk)
def fx_large_front(sc, out, sp, ox, oy):
    d = stomp_t(sc.t)
    # dust kicked up beyond the sprite's own puffs: chunky motes thrown sideways along the floor, settling
    if d < .35:
        u = d / .35
        for k in range(10):
            sg = -1 if k % 2 else 1; sp_ = .6 + hsh(k, 21) * .9
            x = ox + 53.5 + sg * (8 + 34 * sp_ * (1 - (1 - u) ** 2)); y = oy + FEET_L - 1 - 9 * sp_ * u * (1 - u) * 2.4
            if u < .85:
                c = DUST[0] if u < .3 else (DUST[1] if u < .6 else DUST[2])
                xi, yi = int(round(x)), int(round(y))
                if 0 <= xi < sc.W - 1 and 0 <= yi < sc.H - 1: out[yi:yi + 1 + (u < .4), xi:xi + 1 + (u < .4)] = c
    # fireflies
    for i in range(6):
        h = hsh(i, 31); a = TAU * (sc.t + h)
        x = ox - 2 + hsh(i, 32) * 100 + 5 * math.cos(a); y = oy + 14 + hsh(i, 33) * 60 + 3 * math.sin(2 * a)
        if (int(sc.t * 16) + i * 5) % 7 and 0 <= x < sc.W and 0 <= y < sc.H: out[int(y), int(x)] = GOLD[0]

def boss_head_pos(t, ox, oy): return ox + 80 + .8 * K.h2(t, 1, .3), oy + warden_head(t)
def fx_boss_back(sc, sp, ox, oy, L):
    hx_, hy_ = boss_head_pos(sc.t, ox, oy)
    br = warden_breath(sc.t)
    aura_pulses(sc, hx_, hy_ + 30, (SEA[0], K.hx('#ff8ae6')), 30, 110, n=2, k=.3, below=sc.hz + 30)
    # floor: a slow glyph ring lying on the ground round the coil (back half here, front half over the creature)
    glyph_ring(sc.B, ox + 80, oy + FEET_B - 3, 78, 13, 12, sc.t, (GOLD[0], SEA[0], PETAL[0]), False, fogcol=sc.th['fog'])
    # warm floor bloom under the stump (2 hard bands)
    m = floor_ellipse(sc, ox + 80, oy + FEET_B, 50, 9, 99) ; sc.B[m] = scr(sc.B[m], GOLD[1], .12 + .06 * (1 - br))
def fx_boss_front(sc, out, sp, ox, oy):
    glyph_ring(out, ox + 80, oy + FEET_B - 3, 78, 13, 12, sc.t, (GOLD[0], SEA[0], PETAL[0]), True)
    motes(out, sc.W, sc.H, sc.t, 12, (SEA[0], SEA[1], SEA[2]), (30, 30, 180, 190), seed=17, mode='rise', k=1)
    motes(out, sc.W, sc.H, sc.t, 6, (K.hx('#ffc4f0'), PETAL[1], PETAL[2]), (0, 0, sc.W, sc.H), seed=19, mode='rise', k=2, big=1)

FX = dict(small=(fx_small_back, fx_small_front), medium=(None, fx_medium_front), large=(fx_large_back, fx_large_front),
          boss=(fx_boss_back, fx_boss_front))

# ---------- scene build (shared by solo + lineup)
def ground_shadow_blend(out, sp, ox, oy, gtop, sh):
    """pass-3 cast shadow: the pass-1 projection, blended toward the scene's shadow colour so the floor pattern
    still reads through (cast band 55%, contact core 80%)."""
    tmp = out.copy(); ground_pass(tmp, sp, ox, oy, gtop)
    cast = np.all(tmp == np.array(CAST, float), -1) & ~np.all(out == np.array(CAST, float), -1)
    core = np.all(tmp == np.array(CONTACT, float), -1)
    spill = ~cast & ~core & np.any(tmp != out, -1)
    out[spill] = tmp[spill]
    out[cast] = fogc(out[cast], sh, .55); out[core] = fogc(out[core], sh, .82)

_PAL = {}
def snap(B, key, frames_fn, ncol=110):
    """snap a float background to ONE fixed palette per scene (median cut over 4 loop phases, no dither)."""
    if key not in _PAL:
        strip = np.concatenate([np.round(frames_fn(q)).clip(0, 255).astype(np.uint8) for q in (0, .25, .5, .75)], 1)
        _PAL[key] = Image.fromarray(strip).quantize(ncol, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
    im = Image.fromarray(np.round(B).clip(0, 255).astype(np.uint8)).quantize(palette=_PAL[key], dither=Image.Dither.NONE)
    return np.array(im.convert('RGB'))

def scene_back(name, t, sp, ox, oy, F):
    th = THEMES[name]; sc = Scene(F, F, th['hz'], t, th)
    sky(sc); far(sc); floor(sc); portal(sc); mid(sc)
    if 'watch' in th: watchers(sc, th['watch'], th['wcol'], th['midlo'], par=th.get('par_mid', 1.8), size=1 if F >= 80 else 0)
    rays(sc)
    if 'mist' in th: mist(sc, *th['mist'])
    L = prop_layer(sc)
    bk = FX[name][0]
    if bk: bk(sc, sp, ox, oy, L)
    stamp(sc.B, L, fogcol=th['fog'], fk=.18, H=F, W=F)
    halo_pass(sc.B, sp, ox, oy, sc.hz)
    ground_shadow_blend(sc.B, sp, ox, oy, sc.hz, th.get('shadow', K.hx('#120c20')))
    vignette(sc)
    return sc

def solo_frame(name, i):
    t = i / N; fn, feet = CREATURES[name]; F = FRAME[name]; n = SIZES[name]
    sp = fn(t)
    ox = (F - n) // 2 + (2 if name == 'medium' else 0); oy = FEETF[name] - feet
    sc = scene_back(name, t, sp, ox, oy, F)
    def raw(q):
        s2 = fn(q); return scene_back(name, q, s2, ox, oy, F).B
    out = snap(sc.B, name, raw).copy()
    paste(out, sp, ox, oy)
    canvas(F)                                                     # near props live on a frame-sized kit canvas
    FX[name][1](sc, out, sp, ox, oy)
    near_layer(sc, out)
    if name == 'large':                                           # the stomp shakes the camera (2 frames, hard)
        s = spring(t, T_HIT, 0, k=10, f=2.)
        dy = int(round(1.6 * s)) if abs(s) > .3 else 0
        if dy: out = np.concatenate([out[dy:], np.repeat(out[-1:], dy, 0)]) if dy > 0 else np.concatenate([np.repeat(out[:1], -dy, 0), out[:dy]])
    return Image.fromarray(out.astype(np.uint8))

# ---------- the lineup: a scale-comparison scene on one shared perspective ground
LW, LH = 400, 236; GROUND_Y = 190; L_HZ = 150
XS = dict(ruler=12, small=34, medium=88, gnome=140, large=206, boss=318)
DIG = {'0': '111101101101111', '1': '010110010010111', '2': '110001010100111', '3': '110001010001110', '4': '101101111001001',
       '5': '111100110001110', '6': '011100111101111', '7': '111001010010010', '8': '111101111101111', '9': '111101111001110'}
TH_LINE = dict(
    sky=hxs('#120e2a', '#181236', '#1e1842', '#261e50', '#30265e', '#3c306c', '#4a3a78'), stars=60, starc=K.hx('#7a6ab8'), hz=L_HZ, yp=GROUND_Y + 4,
    paru=1.6, par_far=1.2, moon=(52, 34, 13, MOONR),
    far2=([('hill', 40, 162, 90, 34), ('hill', 230, 160, 110, 40), ('hill', 380, 164, 70, 30), ('spire', 150, 150, 40, 7), ('spire', 160, 150, 26, 5)],
          K.hx('#2a2456'), K.hx('#3e3672')),
    far=([('mush', 108, 150, 34, 16), ('mush', 126, 150, 20, 9), ('pine', 20, 150, 26, 7), ('pine', 32, 150, 18, 5), ('pine', 262, 150, 30, 8),
          ('pine', 274, 150, 20, 6), ('mush', 384, 150, 28, 14), ('tree', 186, 150, 22, 14), ('hill', 200, 158, 220, 9)],
         K.hx('#221e4a'), K.hx('#3a3270')),
    floor=hxs('#423a78', '#1e1838', '#4e4688'), fkind='tiles', tile=(8., 3.4), fog=K.hx('#3c3670'), shear=1.6, vx=200,
    mid=[('mush', -2, 156, 44, 18), ('mush', 22, 156, 22, 9), ('tree', 250, 156, 40, 22), ('mush', 384, 158, 50, 20), ('mush', 364, 157, 24, 10),
         ('dead', 160, 156, 36, 10), ('grass', 60, 156, 6, 7), ('grass', 120, 156, 5, 6), ('grass', 290, 156, 6, 7)],
    midc=K.hx('#161230'), midhi=K.hx('#5a4a92'), midlo=K.hx('#0c0a1c'), watch=[(6, 140), (246, 132), (392, 136), (160, 138)], wcol=GOLD[0],
    rays=[(.5, .03, .1), (.66, .022, .07), (.82, .03, .08)], ray=K.hx('#ffe6c8'), rayo=(-40, -60), raystop=GROUND_Y + 30,
    mist=(L_HZ - 3, 10, K.hx('#6a5aa0'), .26, 60.), vig=K.hx('#080614'), par_near=-5.,
    fg=K.FGV, fgl=FGM, fgw=FGR,
    near=[('grass', 4, 238, 5, 16, .2), ('leaf', -8, 226, -.4, 26, 6, .3, .4), ('grass', 392, 238, 5, 18, .7), ('leaf', 408, 224, -2.7, 26, 6, -.3, .6),
          ('vine', 96, -2, 30, .3), ('vine', 380, -2, 24, .8), ('puff', 404, 238, 22, 2.4, .5), ('puff', -2, 236, 18, 2.2, .1)],
    puffc=SPORE, nearlight=(318, 70, SEA[0], 300))

def ruler(out, x, gy, top, t):
    """a little wooden measuring post at the left: notch every 8 px, a long notch + number every 32 px of creature."""
    out[top:gy, x:x + 2] = WOOD[1]; out[top:gy, x + 2] = WOOD[2]; out[top:gy, x - 1] = INK; out[top:gy, x + 3] = INK; out[top - 1, x - 1:x + 4] = INK
    out[top, x:x + 2] = WOOD[0]
    for h in range(8, gy - top + 1, 8):
        y = gy - h
        if h % 32 == 0:
            out[y, x + 4:x + 8] = K.hx('#e6d6c4'); out[y, x + 8] = INK
            s_ = str(h); xx = x + 10
            for ch in s_:
                g = DIG[ch]
                for k, b in enumerate(g):
                    if b == '1': out[y - 2 + k // 3, xx + k % 3] = K.hx('#b3a0b8')
                xx += 4
        else: out[y, x + 4:x + 6] = K.hx('#9a88b4')

def lineup_back(t, sps, pos, gsp):
    th = TH_LINE; sc = Scene(LW, LH, L_HZ, t, th)
    sky(sc); far(sc); floor(sc); mid(sc)
    watchers(sc, th['watch'], th['wcol'], th['midlo'], par=1.8, size=1)
    rays(sc); mist(sc, *th['mist'])
    # tiny scene props: spore puffs at depth behind the line
    L = prop_layer(sc)
    for i, (X, Z, h) in enumerate([(-150, 30, 6), (-90, 18, 7), (-40, 40, 5), (30, 26, 6), (86, 36, 5), (150, 22, 7), (-170, 8, 8), (120, 6, 9)]):
        x, y, dz = world_to_screen(sc, X, Z); s_ = dz / 16
        puff(L, x, y, h * s_, max(.6, 1.6 * s_), t, i * .17, SPORE, sway=.6)
    # creature FX on the shared ground: boss aura + floor glyph ring, stag stomp rings
    bx, by = pos['boss']; hx_, hy_ = boss_head_pos(t, bx, by)
    stamp(sc.B, L, fogcol=th['fog'], fk=.22, H=LH, W=LW)
    aura_pulses(sc, hx_, hy_ + 30, (SEA[0], K.hx('#ff8ae6')), 30, 120, n=2, k=.22, below=GROUND_Y + 20)
    glyph_ring(sc.B, bx + 80, by + FEET_B - 3, 78, 11, 12, t, (GOLD[0], SEA[0], PETAL[0]), False, fogcol=th['fog'])
    fx_large_back(sc, None, *pos['large'], None)
    for nm in ('boss', 'large', 'medium', 'small'): halo_pass(sc.B, sps[nm], *pos[nm], L_HZ)
    for nm in ('boss', 'large', 'medium', 'small'): ground_shadow_blend(sc.B, sps[nm], *pos[nm], L_HZ, K.hx('#100c22'))
    ground_shadow_blend(sc.B, gsp, *pos['gnome'], L_HZ, K.hx('#100c22'))
    vignette(sc)
    return sc

def lineup_frame(i):
    t = i / N
    sps = {nm: CREATURES[nm][0](t) for nm in ('boss', 'large', 'medium', 'small')}
    g = gnome_frame(i); gsp = Raw(g.copy(), g.shape[0] - 3)
    pos = {nm: (XS[nm] - SIZES[nm] // 2, GROUND_Y - CREATURES[nm][1]) for nm in sps}
    pos['gnome'] = (XS['gnome'] - g.shape[1] // 2, GROUND_Y - gsp.feet)
    sc = lineup_back(t, sps, pos, gsp)
    def raw(q):
        s2 = {nm: CREATURES[nm][0](q) for nm in sps}; g2 = gnome_frame(int(q * N)); return lineup_back(q, s2, pos, Raw(g2.copy(), g2.shape[0] - 3)).B
    out = snap(sc.B, 'lineup', raw, 100).copy()
    ruler(out, XS['ruler'], GROUND_Y, GROUND_Y - 160, t)
    for nm in ('boss', 'large', 'medium', 'small'): paste(out, sps[nm], *pos[nm])
    gx, gy = pos['gnome']; sub = out[gy:gy + g.shape[0], gx:gx + g.shape[1]]; mm = g[..., 3] > 0; sub[mm] = g[..., :3][mm]
    bx, by = pos['boss']
    glyph_ring(out, bx + 80, by + FEET_B - 3, 78, 11, 12, t, (GOLD[0], SEA[0], PETAL[0]), True)
    fx_large_front(Scene(LW, LH, L_HZ, t, TH_LINE), out, None, *pos['large'])
    motes(out, LW, LH, t, 22, (SPORE[0], SPORE[1], SPORE[2]), (0, 20, LW, GROUND_Y + 10), seed=41, mode='rise', k=1)
    canvas(LW)
    sc.c = K.cam(t); near_layer(sc, out)
    for nm, txt in list(NAMES.items()) + [('gnome', 'GNOME')]:
        h = 48 if nm == 'gnome' else SIZES[nm]
        pix_text(out, f'{txt} {h}', XS[nm], GROUND_Y + (26 if nm in ('medium', 'large') else 15))
    return Image.fromarray(out.astype(np.uint8))

FONT.update(DIG)

def save_gif(frames, path, scale, ms=MS):
    """pass 3: as before (one global palette, nearest-colour merge above 255, no dither), but frames after the first
    only store the pixels that changed (the rest become a transparent index), so the static parts of a scene cost
    almost nothing."""
    raw = np.stack([np.array(f.convert('RGB')) for f in frames]); n, h, w, _ = raw.shape
    cols, inv, cnt = np.unique(raw.reshape(-1, 3), axis=0, return_inverse=True, return_counts=True)
    inv = inv.ravel(); rep = np.arange(len(cols))
    if len(cols) > 255:
        alive = np.ones(len(cols), bool); C = cols.astype(float)
        D = ((C[:, None] - C[None]) ** 2 * (.3, .59, .11)).sum(-1); D[np.diag_indices(len(C))] = 1e9
        wgt = cnt.astype(float)
        while alive.sum() > 255:
            i, j = np.unravel_index(D.argmin(), D.shape)
            if wgt[i] < wgt[j]: i, j = j, i
            rep[rep == j] = i; wgt[i] += wgt[j]; alive[j] = False; D[j, :] = 1e9; D[:, j] = 1e9
    keep = np.unique(rep); lut = np.zeros(len(cols), int); lut[keep] = np.arange(len(keep))
    idx = lut[rep][inv].reshape(n, h, w).astype(np.uint8)
    pal = cols[keep].astype(np.uint8).ravel().tolist(); pal += [0] * (768 - len(pal))
    TR = 255; fs = []
    for k in range(n):
        f = idx[k].copy()
        if k: f[idx[k] == idx[k - 1]] = TR
        im = Image.fromarray(f, 'P'); im.putpalette(pal); im.info['transparency'] = TR
        fs.append(im.resize((w * scale, h * scale), Image.NEAREST))
    fs[0].save(path, save_all=True, append_images=fs[1:], duration=ms, loop=0, disposal=1, optimize=False, transparency=TR)
    return os.path.getsize(path), len(cols)

def find_ase():
    """the Aseprite CLI, if it can run headless here: $ASE, `aseprite` on PATH, or the repo AppImage (extract-and-run)."""
    import shutil, subprocess
    here = os.path.dirname(os.path.abspath(__file__))
    app = os.path.join(here, '..', 'aseprite-source', 'Aseprite_1.3.18.6-x64.AppImage')
    for c in (os.environ.get('ASE'), shutil.which('aseprite'), app if os.path.exists(app) else None):
        if not c: continue
        try:
            env = dict(os.environ, APPIMAGE_EXTRACT_AND_RUN='1')
            if subprocess.run([c, '--batch', '--version'], capture_output=True, timeout=120, env=env).returncode == 0: return c, env
        except Exception: pass
    return None, None

def export_extras(name, frames, out, ase):
    """pass 4 hand-off files: a strip PNG (first 6 frames, native pixels) and, when the Aseprite CLI runs, a native-size
    .aseprite of the whole loop (one frame per cel, 80 ms each). Skips the .aseprite silently when it cannot."""
    import subprocess, tempfile
    w, h = frames[0].size; strip = Image.new('RGB', (w * 6, h))
    for k in range(6): strip.paste(frames[k].convert('RGB'), (k * w, 0))
    strip.save(os.path.join(out, f'creature-{name}-strip.png'))
    if not ase[0]: return
    try:
        with tempfile.TemporaryDirectory() as tmp:
            for k, f in enumerate(frames): f.convert('RGB').save(os.path.join(tmp, f'f{k:02d}.png'))
            lua = os.path.join(tmp, 'dur.lua')
            with open(lua, 'w') as fh:
                fh.write('local s = app.activeSprite\nfor _, f in ipairs(s.frames) do f.duration = %g end\n'
                         's.filename = app.params["out"]\ns:saveAs(app.params["out"])\n' % (MS / 1000))
            dst = os.path.abspath(os.path.join(out, f'creature-{name}.aseprite'))
            subprocess.run([ase[0], '--batch', os.path.join(tmp, 'f00.png'), '--script-param', 'out=' + dst, '--script', lua],
                           capture_output=True, timeout=300, env=ase[1])
    except Exception: pass

if __name__ == '__main__':
    out = sys.argv[1] if len(sys.argv) > 1 else 'art-creator-guide-v2/creatures/live'
    os.makedirs(out, exist_ok=True)
    only = sys.argv[3:] or list(CREATURES) + ['lineup']
    extras = os.path.basename(os.path.normpath(out)) == 'final'            # hand-off files only for the final export
    ase = find_ase() if extras else (None, None)
    for name in CREATURES:
        if name not in only: continue
        fs = [solo_frame(name, i) for i in range(N)]
        p = os.path.join(out, f'creature-{name}.gif'); print(p, *save_gif(fs, p, SAVE_SCALE[name]))
        if extras: export_extras(name, fs, out, ase)
    if 'lineup' in only:
        p = os.path.join(out, 'creature-lineup.gif'); print(p, *save_gif([lineup_frame(i) for i in range(N)], p, 3))
