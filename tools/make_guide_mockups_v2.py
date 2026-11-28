#!/usr/bin/env python3
"""Creator-guide mockups: 5 animated 300x300 GIFs (100x100 hard-pixel art, x3).
Hearth Pop rules: 1px ink outline, hi/base/shade/deep ramps, no gradients, no AA.
Run: python3 tools/make_guide_mockups_v2.py [outdir]
v2 pass 1 (volume): per-pixel normal-field lighting quantised to crisp bands
(spec / hi / base / shade / deep + bounce rim), cast shadows and AO via darken maps.
v2 pass 2 (light): per-layer normal buffer + emissive map; quantised self-shadows, coloured secondary
point lights from each character's glow source (flicker synced to motion), bg-coloured rim, bg halos,
ground contact shadows. See LIGHT RIG.
v2 pass 6 (texture): material marks as 1-tone steps on the lit form (weave, felt fuzz, hair strands + sheen, bark
grain / cracks / knots / end grain, moss, wax sheen + speckle, wing scales and vein cells, faceted glass, clay
throwing rings + thumbprints). See MATERIAL TEXTURE KIT.
v2 pass 5 (depth): layered 3D sets per character - fogged far sky + silhouettes, perspective ritual floor, spiral
portal, mid silhouettes with watcher eyes, hard god-rays + vignette, camera-orbit parallax, near framing layer,
3D glyph orbit (behind/in front of the hero), near motes. See SCENE KIT."""
import math, os, sys, warnings
import numpy as np
from PIL import Image, ImageDraw

S, SC, N, MS = 100, 3, 32, 80
TAU = math.tau

def hx(h):
    h = h.lstrip('#'); return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))
INK, CREAM = hx('#2b1c26'), hx('#fff4d6')
def ramp(*a): return tuple(hx(c) for c in a)
EMBER = ramp('#ff8a5c', '#e8493b', '#b52e3f', '#6e2038')
GOLD = ramp('#ffe38a', '#f5b82e', '#d98322', '#8f4a1f')
MOSS = ramp('#c4e07a', '#7cc35a', '#3f9150', '#24544a')
SEA = ramp('#b6f0e0', '#5fc4c8', '#3a86b0', '#2a4a7a')
DUSK = ramp('#c9b2f0', '#8a6fd0', '#5a459e', '#35295f')
PETAL = ramp('#ffc4d8', '#f5809f', '#c94f84', '#7d2c5e')
WOOD = ramp('#e8b982', '#b97a4a', '#864c33', '#51302b')
STONE = ramp('#e2e0e6', '#aaa9b8', '#74758c', '#444663')
SKA = ramp('#ffe0bd', '#f0b98d', '#c98462', '#7a4036')
SKB = ramp('#d9a070', '#b57850', '#8a5638', '#55332a')
SKMINT = ramp('#e4fff0', '#b6ecd0', '#7cc3a8', '#3f7f7a')

# ---------- backgrounds (hard bands, palette cycling, loop-safe) ----------
def bg(pal, t, kind, arms=3, ring=7.0, warp=0.0, cx=49.5, cy=49.5):
    yy, xx = np.mgrid[0:S, 0:S].astype(float)
    dx, dy = xx - cx, yy - cy
    r, th = np.hypot(dx, dy), np.arctan2(dy, dx)
    L = len(pal)
    if kind == 'spiral':
        v = r / ring + arms * L * th / TAU + warp * np.sin(r * 0.25 - TAU * t) - t * L
    elif kind == 'rays':
        v = arms * L * th / TAU + r * 0.03 + warp * np.sin(r * 0.2 - TAU * t) + t * L
    elif kind == 'tunnel':
        v = 11 * np.log(r + 3) + arms * L * th / TAU - t * L
    else:  # kaleido
        a = np.abs((th % (TAU / 6)) - TAU / 12)
        x, y = r * np.cos(a), r * np.sin(a)
        v = x / ring + np.sin(y * 0.28 + TAU * t) * 1.6 + np.sin(x * 0.17 - TAU * t) * 1.2 - t * L
    idx = np.floor(v).astype(int) % L
    return np.array(pal, dtype=np.uint8)[idx]

class Layer:
    """RGBA pixels + (pass 2) a parallel material map `em` (0 = shaded solid with normals in N,
    1 = flat paint, 2 = emissive: ignores shadows/secondary light) and a normal buffer N."""
    def __init__(self):
        self.im = Image.new('RGBA', (S, S), (0, 0, 0, 0)); self.d = ImageDraw.Draw(self.im)
        self.em = Image.new('L', (S, S), 0); self.de = ImageDraw.Draw(self.em); self.emitting = False
        self.N = np.zeros((S, S, 3)); self.N[..., 2] = 1
    def _e(self): return 2 if self.emitting else 1
    def px(self, x, y, c):
        if 0 <= x < S and 0 <= y < S: self.d.point((int(x), int(y)), fill=c + (255,)); self.de.point((int(x), int(y)), fill=self._e())
    def rect(self, x0, y0, x1, y1, c):
        b = [round(x0), round(y0), round(x1), round(y1)]; self.d.rectangle(b, fill=c + (255,)); self.de.rectangle(b, fill=self._e())
    def ell(self, cx, cy, rx, ry, c):
        rx, ry = max(rx, .5), max(ry, .5); b = [round(cx - rx), round(cy - ry), round(cx + rx), round(cy + ry)]
        self.d.ellipse(b, fill=c + (255,)); self.de.ellipse(b, fill=self._e())
    def poly(self, pts, c):
        q = [(round(x), round(y)) for x, y in pts]; self.d.polygon(q, fill=c + (255,)); self.de.polygon(q, fill=self._e())
    def line(self, x0, y0, x1, y1, c, w=1):
        q = [round(x0), round(y0), round(x1), round(y1)]; self.d.line(q, fill=c + (255,), width=w); self.de.line(q, fill=self._e(), width=w)
    def ball(self, cx, cy, rx, ry, r):
        self.ell(cx, cy, rx, ry, r[2])
        self.ell(cx - 1, cy - 1, rx - 1.5, ry - 1.5, r[1])
        self.ell(cx - rx * .35, cy - ry * .4, max(rx * .28, .8), max(ry * .26, .8), r[0])
    def eye(self, cx, cy, skin, blink=False, lx=0, ly=0, iris=None, lid=0., lidc=None):
        """locked 5x5 eye. lid 0..1 (pass 3): a slow upper eyelid in the skin tone with an ink lash edge;
        .2-.55 = top row covered (sleepy), .55-.85 = lid on the pupil line, >=.85 = shut (happy curve)."""
        cx, cy = round(cx), round(cy)
        if blink or lid >= .85:
            self.rect(cx - 2, cy - 1, cx + 2, cy + 1, skin); self.line(cx - 1, cy, cx + 1, cy, INK)
            self.px(cx - 2, cy + 1, INK); self.px(cx + 2, cy + 1, INK)
            return
        self.emitting = True   # eyes are emissive: they keep their glint whatever the lighting does
        self.rect(cx - 1, cy - 2, cx + 1, cy + 2, CREAM); self.rect(cx - 2, cy - 1, cx + 2, cy + 1, CREAM)
        self.rect(cx - 1 + lx, cy - 1 + ly, cx + 1 + lx, cy + 1 + ly, iris or INK)
        if iris: self.px(cx + lx, cy + ly, INK)
        self.px(cx - 1 + lx, cy - 1 + ly, CREAM)
        self.emitting = False
        k = 0 if lid < .2 else (1 if lid < .55 else 2)
        if k:
            lc = lidc or skin
            self.rect(cx - 1, cy - 2, cx + 1, cy - 2, lc)
            if k == 2: self.rect(cx - 2, cy - 1, cx + 2, cy - 1, lc)
            self.line(cx - 2 + (k == 1), cy - 2 + k, cx + 2 - (k == 1), cy - 2 + k, INK)
    def spark(self, x, y, c=CREAM, big=False):
        x, y = round(x), round(y)
        self.px(x, y, c); self.px(x - 1, y, c); self.px(x + 1, y, c); self.px(x, y - 1, c); self.px(x, y + 1, c)
        if big: self.px(x - 2, y, c); self.px(x + 2, y, c); self.px(x, y - 2, c); self.px(x, y + 2, c)

def compose(bgarr, mid, char):
    out = bgarr.copy()
    if mid is not None:
        a = np.array(mid.im); m = a[..., 3] > 0; out[m] = a[..., :3][m]
    a = np.array(char.im); m = a[..., 3] > 0
    d = m.copy(); d[1:] |= m[:-1]; d[:-1] |= m[1:]; d[:, 1:] |= m[:, :-1]; d[:, :-1] |= m[:, 1:]
    out[d & ~m] = INK; out[m] = a[..., :3][m]
    return Image.fromarray(out)

# ====================== 3D VOLUME KIT (pass 1) ======================
# Every solid is lit per pixel from a normal field, then snapped to crisp bands:
#   0 spec | 1 hi | 2 base | 3 shade | 4 deep (core shadow / terminator) | 5 bounce (reflected rim)
# Reusable: shaded_sphere, shaded_cylinder, shaded_cone, shaded_tube, shaded_polygon_with_normal_fn,
# shade_field (any mask + normals), darken/lighten (AO, cast shadow, pattern-on-volume).
def _n3(x, y, z): l = math.sqrt(x * x + y * y + z * z); return (x / l, y / l, z / l)
LIGHT = _n3(-.55, -.7, .55)
HALF = _n3(LIGHT[0], LIGHT[1], LIGHT[2] + 1)
YY, XX = np.mgrid[0:S, 0:S].astype(float)
VIOLET = hx('#35295f')
def mix(a, b, f): return tuple(int(round(a[i] + (b[i] - a[i]) * f)) for i in range(3))
DARKER, LIGHTER, _TONES = {}, {}, {}
def tones(r):
    """4-tone Hearth Pop ramp -> 6 tones (spec, hi, base, shade, deep, bounce); registers AO maps."""
    k = tuple(r)
    if k in _TONES: return _TONES[k]
    spec = mix(r[0], CREAM, .6); bounce = mix(mix(r[2], r[1], .45), GOLD[0], .12)
    t = (spec, r[0], r[1], r[2], r[3], bounce)
    _TONES[k] = t
    for a, b in ((spec, r[0]), (r[0], r[1]), (r[1], r[2]), (r[2], r[3]), (bounce, r[2])):
        DARKER.setdefault(a, b); LIGHTER.setdefault(b, a)
    DARKER.setdefault(r[3], mix(r[3], VIOLET, .45))
    return t

def _darker(c): return DARKER.get(c) or mix(c, VIOLET, .38)
def _lighter(c): return LIGHTER.get(c) or mix(c, CREAM, .3)

def L_arr(L): return np.array(L.im)
def emarr(L): return np.array(L.em)
def emput(L, e): L.em = Image.fromarray(e.astype(np.uint8), 'L'); L.de = ImageDraw.Draw(L.em)
def L_set(L, a): L.im = Image.fromarray(a, 'RGBA'); L.d = ImageDraw.Draw(L.im)
Layer.arr, Layer.put = L_arr, L_set

def recolor(L, mask, fn, steps=1):
    a = L.arr(); m = mask & (a[..., 3] > 0)
    if not m.any(): return
    for _ in range(steps):
        rgb = a[..., :3]
        cols = {tuple(int(v) for v in c) for c in rgb[m].reshape(-1, 3)}
        out = rgb.copy()
        for c in cols:
            sel = m & np.all(rgb == c, axis=-1); out[sel] = fn(c)
        a[..., :3] = out
    L.put(a)
def darken(L, mask, steps=1, only=None):
    """AO / cast shadow / carved pattern: push existing pixels one ramp step darker (keeps volume)."""
    if only is not None: mask = mask & colour_mask(L, only)
    recolor(L, mask, _darker, steps)
def lighten(L, mask, steps=1, only=None):
    if only is not None: mask = mask & colour_mask(L, only)
    recolor(L, mask, _lighter, steps)
def colour_mask(L, rmp):
    a = L.arr()[..., :3]; cols = set(rmp) | set(tones(rmp))
    m = np.zeros((S, S), bool)
    for c in cols: m |= np.all(a == c, axis=-1)
    return m & (L.arr()[..., 3] > 0)

def mask_ell(cx, cy, rx, ry):
    return ((XX - cx) / (rx + .5)) ** 2 + ((YY - cy) / (ry + .5)) ** 2 <= 1
def mask_poly(pts):
    im = Image.new('L', (S, S), 0); ImageDraw.Draw(im).polygon([(round(x), round(y)) for x, y in pts], fill=1)
    return np.array(im) > 0
def shift(m, dx, dy):
    o = np.zeros_like(m); H, W = m.shape
    ys, yd = (slice(0, H - dy), slice(dy, H)) if dy >= 0 else (slice(-dy, H), slice(0, H + dy))
    xs, xd = (slice(0, W - dx), slice(dx, W)) if dx >= 0 else (slice(-dx, W), slice(0, W + dx))
    o[yd, xd] = m[ys, xs]; return o
def edge_dist(mask, cap=8):
    """Chebyshev-ish distance (px) of each mask pixel to the outside, capped."""
    d = np.zeros((S, S)); cur = mask.copy()
    for k in range(1, cap + 1):
        er = cur & shift(cur, 1, 0) & shift(cur, -1, 0) & shift(cur, 0, 1) & shift(cur, 0, -1)
        if k % 2 == 0: er &= shift(cur, 1, 1) & shift(cur, -1, -1) & shift(cur, 1, -1) & shift(cur, -1, 1)
        d[cur] = k; cur = er
        if not cur.any(): break
    d[cur] = cap + 1
    return d

def band(nx, ny, nz, spec=.965, hi=.66, base=.2, shade=-.12, rim=True):
    d = nx * LIGHT[0] + ny * LIGHT[1] + nz * LIGHT[2]
    idx = np.where(d > hi, 1, np.where(d > base, 2, np.where(d > shade, 3, 4)))
    if rim: idx = np.where((idx == 4) & (nz < .5) & (d < -.42), 5, idx)
    if spec: idx = np.where(nx * HALF[0] + ny * HALF[1] + nz * HALF[2] > spec, 0, idx)
    return idx, d

def shade_field(L, mask, nx, ny, nz, r, off=None, spec=True, rim=True, cast=0, bands=None, force_spec=True):
    """Paint mask from normals with crisp bands. off: int array of tone shifts (pattern / AO on the form).
    cast: px of contact shadow thrown onto what is already drawn (down-right, away from the light)."""
    if not mask.any(): return
    if cast:
        sh = shift(mask, cast // 2, cast) | shift(mask, max(1, cast // 2), max(1, cast - 1))
        darken(L, sh & ~mask)
    idx, d = band(nx, ny, nz, spec=.965 if spec else 9, rim=rim, **(bands or {}))
    if spec and force_spec and mask.sum() > 10 and not (idx[mask] == 0).any():
        dd = np.where(mask, nx * HALF[0] + ny * HALF[1] + nz * HALF[2], -9); y, x = np.unravel_index(dd.argmax(), dd.shape)
        idx[y, x] = 0
    if off is not None:
        lit = np.where(idx == 5, 3, idx) + off; lit = np.clip(lit, 1 if not spec else 0, 4)
        idx = np.where(off != 0, lit, idx)
    T = np.array(tones(r), dtype=np.uint8)
    a = L.arr(); a[mask, :3] = T[idx[mask]]; a[mask, 3] = 255; L.put(a)
    e = emarr(L); e[mask] = 0; emput(L, e); L.N[mask] = np.stack([nx, ny, nz], -1)[mask]

def shaded_polygon_with_normal_fn(L, pts, r, fn, **kw):
    m = mask_poly(pts) if not isinstance(pts, np.ndarray) else pts
    nx, ny, nz = fn(XX, YY, m); shade_field(L, m, nx, ny, nz, r, **kw); return m, (nx, ny, nz)

def sphere_n(cx, cy, rx, ry, flat=1.0, concave=False, lift=0.):
    u, v = (XX - cx) / (rx + .5), (YY - cy) / (ry + .5)
    q = np.clip(1 - u * u - v * v, .02, 1)
    nx, ny, nz = u, v * flat + lift, np.sqrt(q)
    if concave: nx, ny = -nx, -ny
    l = np.sqrt(nx * nx + ny * ny + nz * nz); return nx / l, ny / l, nz / l

def shaded_sphere(L, cx, cy, rx, ry, r, clip=None, flat=1.0, concave=False, lift=0., **kw):
    """Dome/ball. clip: extra mask (e.g. flat-bottomed mushroom cap). flat<1 = disc seen from above."""
    m = mask_ell(cx, cy, rx, ry)
    if clip is not None: m &= clip
    n = sphere_n(cx, cy, rx, ry, flat, concave, lift)
    shade_field(L, m, *n, r, **kw); return m, n

def _rowspan(m, axis):
    """per-row (axis 'v') or per-column ('h') centre and half width of a mask."""
    mm = m if axis == 'v' else m.T
    idx = np.arange(S)[None, :].repeat(S, 0).astype(float)
    big = np.where(mm, idx, np.nan)
    with warnings.catch_warnings():
        warnings.simplefilter('ignore')
        lo, hi_ = np.nanmin(big, 1), np.nanmax(big, 1)
    c, w = (lo + hi_) / 2, (hi_ - lo) / 2 + .7
    c, w = np.nan_to_num(c), np.nan_to_num(w, nan=1.0)
    if axis == 'v': return (XX - c[:, None]) / w[:, None]
    return (YY - c[None, :]) / w[None, :]

def cone_n(m, tilt=0., folds=0, fold_amp=.5, fold_skew=0., axis='v', curve=1.0):
    u = np.clip(_rowspan(m, axis) * curve, -.98, .98)
    if folds:   # planar fold facets: alternating left/right-facing planes, crisp bands
        ph = (u + 1) * folds * math.pi / 2 + (YY if axis == 'v' else XX) * fold_skew
        u = np.clip(u + fold_amp * np.sign(np.sin(ph)) * (1 - np.abs(u)) * .9, -.98, .98)
    k = math.sqrt(max(1 - tilt * tilt, .05))
    a, b, c = u * k, np.full_like(u, tilt), np.sqrt(1 - u * u) * k
    if axis == 'h': a, b = b, a
    l = np.sqrt(a * a + b * b + c * c); return a / l, b / l, c / l

def shaded_cone(L, pts, r, tilt=0., folds=0, fold_amp=.5, fold_skew=0., axis='v', curve=1.0, **kw):
    """Cone/cylinder/robe: centre + half-width read from the silhouette per row (axis 'v') or column.
    tilt <0 faces up (hats), >0 faces down (flared robes). folds = planar fold facets."""
    m = mask_poly(pts) if not isinstance(pts, np.ndarray) else pts
    n = cone_n(m, tilt, folds, fold_amp, fold_skew, axis, curve)
    shade_field(L, m, *n, r, **kw); return m, n
def shaded_cylinder(L, pts, r, **kw): return shaded_cone(L, pts, r, 0., **kw)

def tube_field(pts, pad=.5):
    """pts: [(x, y, halfwidth)]. Returns mask, normals, and arc-length param s (0..1) of a round tube."""
    best = np.full((S, S), 1e9); NX = np.zeros((S, S)); NY = np.zeros((S, S)); W = np.ones((S, S)); SS = np.zeros((S, S))
    n = len(pts)
    for i in range(n - 1):
        (x0, y0, w0), (x1, y1, w1) = pts[i], pts[i + 1]
        vx, vy = x1 - x0, y1 - y0; ll = vx * vx + vy * vy + 1e-9
        t = np.clip(((XX - x0) * vx + (YY - y0) * vy) / ll, 0, 1)
        px, py = x0 + t * vx, y0 + t * vy; w = w0 + (w1 - w0) * t
        dx, dy = XX - px, YY - py; dist = np.sqrt(dx * dx + dy * dy) - w
        sel = dist < best
        best = np.where(sel, dist, best); NX = np.where(sel, dx, NX); NY = np.where(sel, dy, NY); W = np.where(sel, w, W)
        SS = np.where(sel, (i + t) / (n - 1), SS)
    m = best <= pad - .5 + .25
    u, v = np.clip(NX / (W + .5), -.98, .98), np.clip(NY / (W + .5), -.98, .98)
    q = np.clip(1 - u * u - v * v, .03, 1); nz = np.sqrt(q); l = np.sqrt(u * u + v * v + q)
    return m, (u / l, v / l, nz / l), SS

def shaded_tube(L, pts, r, **kw):
    m, n, s = tube_field(pts); shade_field(L, m, *n, r, **kw); return m, n, s

def pillow_n(m, R=3.0):
    """rounded-edge normals for any silhouette (bevel radius R)."""
    d = edge_dist(m, int(R) + 2).astype(float)
    t = np.clip(d / R, 0, 1); h = R * np.sqrt(1 - (1 - t) ** 2) * m
    gx = (shift(h, -1, 0) - shift(h, 1, 0)) / 2; gy = (shift(h, 0, -1) - shift(h, 0, 1)) / 2
    nx, ny, nz = -gx, -gy, np.ones_like(gx); l = np.sqrt(nx * nx + ny * ny + nz * nz)
    return nx / l, ny / l, nz / l

def ground_shadow(L, cx, cy, rx, ry):
    """contact shadow ellipse: darkens whatever is already drawn there."""
    darken(L, mask_ell(cx + 1, cy, rx, ry))

def relight(L, mask, n, strength=1):
    """light an already-patterned region (beards, threads, stars) by its form: shift each pixel by its band."""
    idx, _ = band(*n, spec=9, rim=False)
    lighten(L, mask & (idx <= 1))
    darken(L, mask & (idx >= 3))
    if strength > 1: darken(L, mask & (idx == 4))
def paste(L, T, cast=0):
    a = T.arr(); m = a[..., 3] > 0
    if cast: darken(L, (shift(m, cast // 2, cast) | shift(m, 1, 1)) & ~m)
    b = L.arr(); b[m] = a[m]; L.put(b)
    e = emarr(L); e[m] = emarr(T)[m]; emput(L, e); L.N[m] = T.N[m]; return m
def mask_lines(segs, w=1):
    im = Image.new('L', (S, S), 0); d = ImageDraw.Draw(im)
    for x0, y0, x1, y1 in segs: d.line([round(x0), round(y0), round(x1), round(y1)], fill=1, width=w)
    return np.array(im) > 0
KNOB = ramp('#f7d6a4', '#d99f66', '#a0643f', '#5e3a2e')
BARK = ramp('#b97a4a', '#864c33', '#5e3a2e', '#3a2226')
BEARD = ramp('#fff4d6', '#e6d6c4', '#b3a0b8', '#6e5a86')

def wing(L, sx, sy, sgn, ang, ln, wd, cols, f=1.0, veins=False, scales=False):
    """curved membrane: billowed normals in wing space, flap turns the whole wing (light rolls across it),
    inner/outer colour zones kept as tone offsets on the form, lit leading edge, cast onto what is below."""
    ca, sa = math.cos(ang), math.sin(ang); f = max(f, .1)
    u = (XX - sx) * sgn / f; v = YY - sy
    ex, ey = u * ca + v * sa, -u * sa + v * ca
    def zone(sc):
        h = ln * .5 * sc + .4
        return ((ex - h) / h) ** 2 + (ey / (wd * sc + .4)) ** 2 <= 1
    m = zone(1)
    if not m.any(): return m
    a_, b_ = np.clip((ex - ln * .5) / (ln * .5), -1, 1), np.clip(ey / wd, -1, 1)
    nlx, nly = .45 * a_, .75 * b_
    nsx, nsy = sgn * (nlx * ca - nly * sa), nlx * sa + nly * ca
    nsx = nsx + sgn * (1 - f) * 1.4
    l = np.sqrt(nsx * nsx + nsy * nsy + 1)
    off = np.where(zone(.86), 0, 1) - np.where(zone(.55), 1, 0)
    er = m & shift(m, 1, 0) & shift(m, -1, 0) & shift(m, 0, 1) & shift(m, 0, -1)
    off = np.where(m & ~er & (b_ < -.15), -2, off)
    shade_field(L, m, nsx / l, nsy / l, 1 / l, cols, off=off, cast=2)
    if veins:
        segs = []
        for k in (-.55, 0, .55):
            ex1, ey1 = ln * .92, wd * k
            segs.append((sx, sy, sx + sgn * (ex1 * ca - ey1 * sa) * f, sy + ex1 * sa + ey1 * ca))
        darken(L, mask_lines(segs) & m & ~zone(.3))
    # pass 6 membrane texture, painted in wing space (ex, ey) so it turns and foreshortens with the flap
    w1 = max(1., 1 / f)
    if scales:   # moth: scalloped rows of scale dashes fanning out from the wing root + a hairy fringe on the margin
        rr = np.hypot(ex, ey * 1.6); row = np.floor(rr / 6); an = np.arctan2(ey * 1.6, ex)
        dots = ((rr % 6) < w1) & (((an * (row * 6 + 3) / 5 + row * .5) % 1) < .62) & (row > 0)
        grain(L, m & er & dots, cols)
        grain(L, m & ~er & (np.floor(an * 16) % 2 == 0) & (ex > ln * .3), cols, dark=(0, 1, 2, 3), light=())
    if veins:    # dragonfly: cross-veins close the long veins into cells; alternate cells flash the second (lilac) tone
        lane = np.clip(np.floor((b_ + 1) * 1.5), 0, 2); q = ex + lane * 3
        ir = ((np.floor(q / 6) + lane) % 2 == 0) & ~zone(.25)
        overlay(L, m & er & ir & np.isin(tone_idx(L, cols), (0, 1)), cols, IRID)
        darken(L, m & er & ((q % 6) < w1) & ~zone(.3))
    return m

def sm(x): x = max(0, min(1, x)); return x * x * (3 - 2 * x)
def wave(t, k, ph=0): return math.sin(TAU * (t * k + ph))

# ====================== MOTION KIT (pass 3) ======================
# Every curve is periodic in t (1.0 = one loop) so all GIFs loop seamlessly. Body motion never uses a bare sine:
# smoothstep-eased triangles with holds, 2-harmonic compounds, keyframes with eased in-betweens, and lagged
# copies of a curve (t - d) for drag / follow-through / overlapping action (hat tips, beards, hems, wings, lanterns).
def fr(x): return x % 1.0
def tri(x): x = fr(x); return 1 - abs(2 * x - 1)
def h2(t, k=1, ph=0., a2=.35, p2=.15):
    """compound 2-harmonic wave in [-1, 1]: asymmetric, organic (not a metronome)."""
    x = TAU * (t * k + ph); return (math.sin(x) + a2 * math.sin(2 * x + TAU * p2)) / (1 + a2)
def hover(t, ph=0., k=1):
    """eased hover/bob in about [-1, 1] (+ = low): smoothstep triangle = soft holds at top and bottom, + 2nd harmonic."""
    x = fr(t * k + ph); return (2 * sm(tri(x)) - 1) * .85 + .15 * math.sin(TAU * 2 * x + .9)
def breath(t, ph=0., rise=.36, hold=.12, fall=.38):
    """0..1 lungs: eased inhale, held top, eased (longer) exhale, held empty."""
    x = fr(t + ph)
    if x < rise: return sm(x / rise)
    if x < rise + hold: return 1.
    if x < rise + hold + fall: return 1 - sm((x - rise - hold) / fall)
    return 0.
def squash(fn, t, k=4., kv=.6):
    """+ = squash (turning at the low point), - = stretch (moving fast), from a bob curve's curvature + speed."""
    e = 1 / 32; a = fn(t + e) + fn(t - e) - 2 * fn(t); v = abs(fn(t + e) - fn(t - e)) / 2
    return max(-1., min(1., -a * k - v * kv))
def keys(x, kf):
    """eased keyframes: kf = [(x, value)...] over 0..1, smoothstep in-betweens, wraps (first/last must match)."""
    x = fr(x)
    for (x0, v0), (x1, v1) in zip(kf, kf[1:]):
        if x0 <= x <= x1: return v0 + (v1 - v0) * sm((x - x0) / max(x1 - x0, 1e-6))
    return kf[-1][1]
def flap(t, k=2, ph=0., down=.32):
    """wing spread 1 -> 0: quick power downstroke, slow eased recovery."""
    x = fr(t * k + ph)
    return 1 - sm(x / down) if x < down else sm((x - down) / (1 - down))
def lid(t, blinks):
    """eyelid closure 0..1. blinks: [(t0, close, hold, open)]: fast eased close, hold, slow eased open."""
    v = 0.
    for t0, c, h, o in blinks:
        x = fr(t - t0)
        if x < c: v = max(v, sm(x / c))
        elif x < c + h: v = 1.
        elif x < c + h + o: v = max(v, 1 - sm((x - c - h) / o))
    return v
def dart(t, ks, mv=1.5 / 32):
    """saccade eye-darts: hold each (t0, lx, ly) gaze, snap to it with one half-way in-between frame."""
    x = fr(t); ks = sorted(ks); i = len(ks) - 1
    for j, k in enumerate(ks):
        if k[0] <= x + 1e-9: i = j
    cur, prev = ks[i], ks[i - 1]
    if fr(x - cur[0]) < mv and (abs(cur[1] - prev[1]) > 1 or abs(cur[2] - prev[2]) > 1):
        return (int(math.floor((cur[1] + prev[1]) / 2 + .5)), int(math.floor((cur[2] + prev[2]) / 2 + .5)))
    return cur[1], cur[2]
def motes(B, t, n, cols, seed=1, mode='orbit', k=1, r=3.):
    """far-plane parallax: dim 1px motes painted into the background (no glow). 'orbit' = slow little circles
    (furthest, slowest), 'rise' = drift up k screens per loop (mid plane). Twinkle on a loop-safe clock."""
    for i in range(n):
        h = (i * 0.6180339 + seed * .1234) % 1; g = (i * 0.4142 + seed * .377) % 1
        if mode == 'orbit':
            a = TAU * (t + h); x, y = 4 + h * 92 + r * math.cos(a), 4 + g * 92 + r * .7 * math.sin(a)
        else:
            y = (g * S - k * S * t) % S; x = 4 + h * 92 + 2 * math.sin(TAU * (t + g))
        if (int(t * 15) + i) % 5 == 0: continue
        xi, yi = int(x) % S, int(y) % S
        B[yi, xi] = cols[i % len(cols)]
def frame_ms(n):
    """per-frame durations (70-90ms): longer on the eased holds at the ends of the bob, quicker through the middle."""
    return [int(round(80 + 10 * math.cos(TAU * 2 * i / n))) for i in range(n)]

def tentacle(L, x0, y0, ang, ln, t, ph, rampc, w0=3, tip=None, bend=7, k=1, cast=0, rings=0, moss=()):
    pts = []
    for i in range(14):
        s = i / 13
        # pass 3: compound wave whose phase LAGS along the length -> the tip trails the root (drag / follow-through)
        a = ang + bend * 0.04 * h2(t, k, ph - s * .7) * 1.25 * (s + .3)
        x = x0 + math.sin(a) * ln * s + 4 * s * h2(t, k, ph - s * .55) * 1.15
        y = y0 + math.cos(a) * ln * s
        pts.append((x, y, (w0 * (1 - s * .75) + .5) * .85))
    m, n, ss = shaded_tube(L, pts, rampc, cast=cast)
    # segment rings follow the tube (darken a 1px band every few px of length) -> reads as round
    if rings:
        ring = m & (np.abs(((ss * ln) % rings) - rings / 2) < .45) & (ss > .08)
        darken(L, ring)
    if rampc is WOOD:   # pass 6: wood grain runs the length of every root - broken lines at a fixed offset across the tube
        c_ = n[0] + n[1]; al = np.floor(ss * ln)
        grain(L, m & (np.abs(c_ - .32) < .13) & (al % 7 < 4) & (ss > .06) & (ss < .8), rampc, dark=(1, 2), light=(4,))
        grain(L, m & (np.abs(c_ + .3) < .11) & ((al + 3) % 9 < 4) & (ss > .1) & (ss < .6), rampc, dark=(1,), light=(3, 4))
    for s0, s1 in moss:   # pass 6: moss sits on the up-facing side of the root, in arc-length space (rides the wiggle)
        mm_ = m & (ss > s0) & (ss < s1) & (n[1] < -.2)
        overlay(L, mm_, rampc, MOSS); lighten(L, mm_ & ~shift(m, 0, 1) & (np.floor(ss * ln) % 2 == 0))
    if tip:
        x, y, _ = pts[-1]; L.ell(x, y, 1.6, 1.6, tip); L.px(x, y, CREAM)
    return m

def hat_brim(L, cx, cy, rx, ry, r):
    """disc seen from above: dark underside lip + lit, up-facing top."""
    shaded_sphere(L, cx, cy + 1, rx, ry, r, lift=.9, spec=False, rim=False)
    shaded_sphere(L, cx, cy, rx - 1, max(ry - 1, 1), r, flat=.4, lift=-.55, spec=False, rim=False)

# ====================== FACE + HAND KIT (pass 4) ======================
# Appeal layer. 3/4 turn: every face is turned a little toward the key light (upper-left), so features slide
# left with the head volume (nose furthest, it protrudes), the far eye tucks in and the near cheek shows more.
# Brows / lids / mouth shapes animate on keyframes; noses are warm, lit-tipped, with an underside row + nostrils;
# hands are a palm + 3-4 chunky tube fingers + thumb that actually grip things; ears and beards are built from clumps.
TURN = 1.6
NOSEA = ramp('#ffd6b8', '#f7a37c', '#c96a52', '#7a3634')      # warm nose for SKA
NOSEB = ramp('#f2b98a', '#d08a5a', '#985436', '#58302a')      # warm nose for SKB
NOSEM = ramp('#f4ffe4', '#cdeec0', '#8fc79c', '#467f78')      # warm nose for SKMINT
def tx(cx, rx, k=1.): return cx - TURN * k * rx / 10
def eye_pair(L, cx, cy, sp, skin, rx=10, **kw):
    """two locked eyes in 3/4: far (lit-side) eye tucked in, near eye further out. Returns their centres."""
    c = tx(cx, rx); a, b = round(c - sp * .86), round(c + sp * 1.06)
    L.eye(a, cy, skin, **kw); L.eye(b, cy, skin, **kw); return a, b
def brow(L, x, y, sgn, col, tilt=0, lift=0, w=4, thick=1, lit=None):
    """chunky brow over an eye. tilt +1 = inner end down (focused / mischief), -1 = inner end up (worried / soft).
    sgn = which side of the face (-1 left, +1 right); lift raises the whole brow (surprise)."""
    x, y = int(math.floor(x + .5)), int(math.floor(y - lift + .5))
    for i in range(w):
        u = i / (w - 1)                                     # 0 = outer end, 1 = inner end
        xx = x + sgn * ((w - 1) // 2 - i)
        yy = y + int(math.floor(tilt * (u - .5) * 1.6 + .5)) + (1 if i == 0 and w > 3 else 0)   # outer end tucks down: a soft arch
        L.px(xx, yy, col)
        if thick > 1 and 0 < i < w - 1: L.px(xx, yy + 1, col)
        if lit and thick > 1 and 0 < i < w - 1: L.px(xx, yy, lit)
def mouth(L, x, y, shape, sk, tongue=None, teeth=CREAM, ink=INK):
    """mouth shapes: smile, grin (open, teeth row + tongue), o, ooh (small o), flat, fang (smirk + 1 fang), toothy
    (wide eldritch zig-zag teeth), smirk. A lit lower-lip px sits under every mouth (skin hi)."""
    x, y = round(x), round(y); tongue = tongue or PETAL[1]
    if shape == 'smile':
        L.px(x - 2, y, ink); L.px(x + 2, y, ink); L.line(x - 1, y + 1, x + 1, y + 1, ink); L.px(x, y + 2, sk[0])
    elif shape == 'smirk':
        L.px(x - 2, y + 1, ink); L.line(x - 1, y + 1, x + 1, y + 1, ink); L.px(x + 2, y, ink); L.px(x, y + 2, sk[0])
    elif shape == 'fang':
        L.px(x - 2, y, ink); L.px(x + 2, y, ink); L.line(x - 1, y + 1, x + 1, y + 1, ink); L.px(x + 1, y + 2, teeth); L.px(x - 1, y + 2, sk[0])
    elif shape == 'grin':
        L.rect(x - 2, y, x + 2, y + 2, ink); L.px(x - 3, y, ink); L.px(x + 3, y, ink)
        L.line(x - 1, y, x + 1, y, teeth); L.line(x - 1, y + 2, x + 1, y + 2, tongue); L.px(x, y + 3, sk[0])
    elif shape == 'o':
        L.rect(x - 1, y, x + 1, y + 2, ink); L.px(x, y + 2, tongue); L.px(x - 1, y + 3, sk[0])
    elif shape == 'ooh':
        L.px(x, y, ink); L.px(x, y + 1, ink); L.px(x - 1, y + 2, sk[0])
    elif shape == 'toothy':
        L.rect(x - 4, y, x + 4, y + 3, ink); L.px(x - 5, y, ink); L.px(x + 5, y, ink)
        for i in range(-3, 4): L.px(x + i, y + (i % 2), teeth)
        for i in range(-3, 4): L.px(x + i, y + 3 - ((i + 1) % 2), teeth)
        L.px(x, y + 2, tongue); L.px(x + 1, y + 2, tongue); L.line(x - 3, y + 4, x + 3, y + 4, sk[0])
    else:  # flat
        L.line(x - 2, y, x + 2, y, ink); L.px(x, y + 1, sk[0])
def nose(L, x, y, r, rmp, cast=2, nostril=True):
    """designed nose: warm ball, forced lit tip (spec), dark underside row, nostril shadows."""
    m, n = shaded_sphere(L, x, y, r, r * .9, rmp, cast=cast)
    under = m & ~shift(m, 0, -1) & (XX > x - r + .5)
    darken(L, under)
    if nostril and r >= 2:
        L.px(round(x - r * .5), round(y + r * .55), rmp[3]); L.px(round(x + r * .5), round(y + r * .55), rmp[3])
    return m
def cheeks(L, xa, xb, y, col=None):
    col = col or PETAL[1]
    for x in (xa, xb): L.px(round(x), round(y), col); L.px(round(x) + 1, round(y), col)
def hand(L, x, y, rmp, ang, n=4, spread=1.0, ln=4., curl=0., thumb=1.2, w=.85, cast=1, palm=(3.2, 2.8)):
    """chunky hand: n tube fingers fanned around `ang` (radians, 0 = right, +pi/2 = down), each bent by `curl`
    at the knuckle, a shorter thumb rotated by `thumb`, then the palm on top. Fingers draw far-to-near with a
    1px cast so each one is separated by its neighbour's shadow. Returns (mask, fingertip list)."""
    m = np.zeros((S, S), bool); tips = []; parts = []
    for i in range(n):
        a = ang + (i - (n - 1) / 2) * spread / max(n - 1, 1)
        x0, y0 = x + math.cos(a) * palm[0] * .45, y + math.sin(a) * palm[1] * .45
        x1, y1 = x0 + math.cos(a) * ln * .55, y0 + math.sin(a) * ln * .55
        a2 = a + curl; x2, y2 = x1 + math.cos(a2) * ln * .55, y1 + math.sin(a2) * ln * .55
        fm = shaded_tube(L, [(x0, y0, w + .1), (x1, y1, w + .05), (x2, y2, w - .05)], rmp, cast=cast, spec=False)[0]
        m |= fm; parts.append(fm); tips.append((x2, y2))
    if thumb:
        a = ang + thumb; x0, y0 = x + math.cos(a) * 1.4, y + math.sin(a) * 1.4
        fm = shaded_tube(L, [(x0, y0, w + .1), (x0 + math.cos(a - thumb * .35) * ln * .7, y0 + math.sin(a - thumb * .35) * ln * .7, w)], rmp, cast=cast, spec=False)[0]
        m |= fm; parts.append(fm)
    pm = shaded_sphere(L, x, y, palm[0], palm[1], rmp, cast=cast)[0]; m |= pm
    # selective outline: deep-tone crease between neighbouring fingers (outside the palm), ink ring around the hand
    vis = [p & ~pm for p in parts]
    for i in range(len(vis)):
        later = np.zeros((S, S), bool)
        for j in range(i + 1, len(vis)): later |= parts[j]
        vis[i] &= ~later
    for i in range(1, len(vis)):
        crease = vis[i - 1] & dilate(vis[i], 1) & ~dilate(pm, 0)
        if crease.sum() < vis[i - 1].sum():
            a_ = L.arr(); a_[crease, :3] = rmp[3]; L.put(a_); emit_mask(L, crease)   # line-work: lights skip it
    ink_ring(L, m)
    return m, tips
def ink_ring(L, m, col=INK):
    """1px warm-ink outline around a part that sits in front of the rest of the character (Aseprite selout)."""
    ring = dilate(m, 1) & ~m
    a = L.arr(); a[ring, :3] = col; a[ring, 3] = 255; L.put(a)
    e = emarr(L); e[ring] = 2; emput(L, e)   # tagged 'emissive' only so the light rig never tints the line-work
def pointy_ear(L, x, y, sgn, ln, up, rmp, w=3.2, inner=True, droop=0.):
    """fey ear: a long tapered tube that sweeps out and up to a sharp tip; darker inner fold."""
    pts = [(x, y, w), (x + sgn * ln * .5, y - up * .45 + droop * .3, w * .62), (x + sgn * ln, y - up + droop, .35)]
    m, n, s = shaded_tube(L, pts, rmp, cast=1)
    if inner:
        im_, _, _ = tube_field([(x + sgn * 1, y + .6, w * .45), (x + sgn * ln * .55, y - up * .45 + droop * .3 + .5, w * .28)])
        darken(L, im_ & m); darken(L, im_ & m & shift(im_, -sgn, 0) & ~shift(im_, sgn * 2, 0))
    return m
def round_ear(L, x, y, sgn, rmp, rx=2.6, ry=3.6):
    m, _ = shaded_sphere(L, x, y, rx, ry, rmp, spec=False)
    darken(L, mask_ell(x - sgn * .3, y + .4, rx * .45, ry * .55) & m)
    return m
def beard_clumps(L, cx, y0, w, ln, rmp, n=5, sway=0., drag=0., t=0., cast=1, tip=1.):
    """gnome beard from clumps: n tapered tubes, middle ones longest, outer ones flick out; each lags a bit more
    toward the tip (drag); drawn outside-in with a cast so the clumps separate. Returns mask."""
    m = np.zeros((S, S), bool)
    order = sorted(range(n), key=lambda i: -abs(i - (n - 1) / 2))
    for i in order:
        u = (i - (n - 1) / 2) / max((n - 1) / 2, 1)
        x0 = cx + u * w * .78; l = ln * (1 - .38 * abs(u)) * tip
        sw = sway + drag * (1 + .3 * abs(u)) + .6 * h2(t, 1, i * .17)
        pts = [(x0, y0, w * .42 / max(n / 3.4, 1) + 1.2), (x0 + u * 1.4 + sw * .45, y0 + l * .55, 1.6 + .2 * (1 - abs(u))),
               (x0 + u * 2.2 + sw, y0 + l, .45)]
        mi, _, si = shaded_tube(L, pts, rmp, cast=cast); m |= mi
        # pass 6 hair: a strand line down each clump (dark in the light, pale in the shadow) + one sheen band across
        st = mask_lines([(pts[0][0] + .6, pts[0][1] + 2, pts[1][0] + .5, pts[1][1]), (pts[1][0] + .5, pts[1][1], pts[2][0], pts[2][1] - 2)]) & mi
        grain(L, st, rmp, dark=(1, 2), light=(4,))
        grain(L, mi & (np.abs(si - .34) < .07) & ~st, rmp, dark=(), light=(2, 3))
    return m
def mustache(L, x, y, rmp, w=5, droop=1., curl=0.):
    m = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        mi = shaded_tube(L, [(x + sgn * .5, y, 1.5), (x + sgn * w * .6, y + .6 + droop * .5, 1.3), (x + sgn * w, y + droop - curl, .5)], rmp, cast=1)[0]
        grain(L, mask_lines([(x + sgn * 1.5, y + .6, x + sgn * w * .7, y + 1 + droop * .55)]) & mi, rmp, dark=(1, 2), light=(4,))   # combed strand
        m |= mi
    return m

# ====================== LIGHT RIG (pass 2) ======================
# One light model per character, applied on top of the pass-1 volume bands (never replaces them):
#   key light (baked, upper-left) -> self_shadow (quantised occluder projection, 2 bands)
#   -> point_light (coloured secondary light from the character's own glow source, n.l * falloff, 2 hard bands)
#   -> rim_light (lower-right silhouette edge, background 'moon' colour) -> compose_lit (bg halo + ground shadows).
# Emissive pixels (em == 2: eyes, runes, flame, orbs) are skipped by every light op.
def emissive(L): return emarr(L) == 2
def solid(L): return L.arr()[..., 3] > 0
def emit_mask(L, mask): e = emarr(L); e[mask & solid(L)] = 2; emput(L, e)
def normals(L):
    N = L.N.copy(); N[emarr(L) >= 1] = (0, 0, 1); return N
def scr(c, col, k): return tuple(int(255 - (255 - c[i]) * (255 - col[i] * k) / 255) for i in range(3))
def tint(L, mask, col, k):
    """additive (screen) coloured light: one hard step, per existing colour."""
    recolor(L, mask & ~emissive(L), lambda c: scr(c, col, k))
def dilate(m, r=1):
    o = m.copy()
    for _ in range(r): o = o | shift(o, 1, 0) | shift(o, -1, 0) | shift(o, 0, 1) | shift(o, 0, -1)
    return o
def self_shadow(L, occ, recv, near=2, far=4, slope=.6, deep=2):
    """occluder projected away from the upper-left key light onto the receiver: near band `deep` steps, far band 1."""
    em = emissive(L); s1 = np.zeros((S, S), bool); s2 = s1.copy()
    for k in range(1, far + 1):
        sh = shift(occ, int(round(k * slope)), k)
        if k <= near: s1 |= sh
        else: s2 |= sh
    base = recv & ~occ & ~em & solid(L)
    s1 &= base; s2 &= base & ~s1
    darken(L, s1, deep); darken(L, s2, 1)
def point_light(L, x, y, col, R, h=6., k=(.55, .3), cut=(.42, .12), mask=None, wrap=0.):
    """coloured secondary light at (x, y, h): lambert from the stored normals x radial falloff, quantised to 2 bands."""
    ok = solid(L) & ~emissive(L)
    if mask is not None: ok &= mask
    N = normals(L); dx, dy = x - XX, y - YY; l = np.sqrt(dx * dx + dy * dy + h * h)
    d = (N[..., 0] * dx + N[..., 1] * dy + N[..., 2] * h) / l
    I = np.clip(d + wrap, 0, 1) * np.clip(1 - np.hypot(dx, dy) / max(R, 1), 0, 1)
    b1 = ok & (I > cut[0]); b2 = ok & (I > cut[1]) & ~b1
    tint(L, b1, col, k[0]); tint(L, b2, col, k[1])
def rim_light(L, col, k=.5, k2=.25, dr=(.72, .55), mask=None):
    """background-coloured rim on the silhouette edge facing away from the key light (1px, 2px where grazing)."""
    sol = solid(L); em = emissive(L)
    border = (XX >= S - 2) | (YY >= S - 2)
    out1 = ~shift(sol, -1, 0) | ~shift(sol, 0, -1) | ~shift(sol, -1, -1)
    out2 = ~shift(sol, -2, 0) | ~shift(sol, 0, -2) | ~shift(sol, -2, -2)
    N = normals(L); f = N[..., 0] * dr[0] + N[..., 1] * dr[1]
    e1 = sol & out1 & ~border & ~em & (f > -.05)
    e2 = sol & ~out1 & out2 & ~border & ~em & (f > .45)
    if mask is not None: e1 &= mask; e2 &= mask
    tint(L, e1, col, k); tint(L, e2, col, k2)
def disc(x, y, r): return np.hypot(XX - x, YY - y) <= r
def compose_lit(B, mid, L, halos=(), grounds=(), mid_glow=None):
    """halos: (mask, col, k) screen bands on the background; grounds: (cx, cy, rx, ry) 2-band contact shadow
    on the background floor; mid_glow: (col, k1, k2) 2-band halo around the emissive mid-layer sparks/threads."""
    out = B.astype(float)
    def scr_arr(m, col, k): out[m] = 255 - (255 - out[m]) * (255 - np.array(col) * k) / 255
    for cx, cy, rx, ry in grounds:
        m1, m2 = mask_ell(cx, cy, rx * .62, ry * .6), mask_ell(cx, cy, rx, ry)
        out[m2 & ~m1] = out[m2 & ~m1] * .6 + np.array(INK) * .4
        out[m1] = out[m1] * .35 + np.array(INK) * .65
    for h in halos:
        if len(h) == 4: out[h[0]] = out[h[0]] * (1 - h[2]) + np.array(h[1]) * h[2]   # 'mix' band (coloured glow on dark bg)
        else: scr_arr(*h)
    if mid is not None and mid_glow:
        mm = mid.arr()[..., 3] > 0; g1 = dilate(mm, 1) & ~mm; g2 = dilate(mm, 2) & ~mm & ~g1
        scr_arr(g1, mid_glow[0], mid_glow[1]); scr_arr(g2, mid_glow[0], mid_glow[2])
    return compose(np.round(out).astype(np.uint8), mid, L)

# ====================== MATERIAL TEXTURE KIT (pass 6) ======================
# Texture is a 1-tone step on top of the lit form (never a new flat colour), so every mark keeps the light band it
# sits in: marks go one step DARKER in the lit tones and one step LIGHTER in the shadow tones. Patterns live in
# object-local integer coords (lc: pixel grid minus the object's rounded anchor) or in a part's own parameter space
# (tube arc length, wing space, polygon edge fractions), so they ride the object and never crawl. Apply right after a
# part is shaded and BEFORE the light rig, so cast shadows / coloured lights fall across the texture too.
#   grain (tone-step marks) | overlay (swap ramp, keep bands: moss, speckle, gold stitch, iridescence, slip)
#   p_weave (twill ticks) | hsh (stable noise) | fuzz (stray fibres on a silhouette) | thumbprint | glint
def lc(ox, oy): return (XX - round(ox)).astype(np.int64), (YY - round(oy)).astype(np.int64)
def hsh(U, V, seed=0):
    """stable integer hash -> [0, 1) per local cell (same cell = same value on every frame)."""
    h = (np.asarray(U, np.int64) * 374761393 + np.asarray(V, np.int64) * 668265263 + seed * 362437 + 1013) & 0xffffffff
    h = ((h ^ (h >> 13)) * 1274126177) & 0xffffffff
    return ((h ^ (h >> 16)) & 0xffff) / 65536.
def tone_idx(L, r):
    """which band of ramp r each pixel currently shows (0 spec .. 4 deep, 5 bounce), -1 = not this material."""
    a = L.arr(); out = np.full((S, S), -1); sol = a[..., 3] > 0
    for i, c in reversed(list(enumerate(tones(r)))): out[sol & np.all(a[..., :3] == c, -1)] = i
    return out
def grain(L, mask, r, dark=(1, 2), light=(3, 4)):
    ti = tone_idx(L, r); md, ml = mask & np.isin(ti, dark), mask & np.isin(ti, light)
    darken(L, md); lighten(L, ml)
def overlay(L, mask, r_from, r_to, shift_=0):
    """re-skin pixels of one material as another, band for band (the form's lighting is untouched)."""
    ti = tone_idx(L, r_from); T = tones(r_to); a = L.arr()
    for i in range(6):
        m = mask & (ti == i)
        if m.any(): a[m, :3] = T[min(4, max(0, (3 if i == 5 else i) + shift_))]
    L.put(a)
def p_weave(U, V, n=4):
    """twill: 2px diagonal ticks in a brick lay."""
    h = n // 2
    return (((U + V) % n == 0) & (V % n < h)) | (((U + V) % n == h) & (V % n >= h))
def fuzz(L, pts, marks, m):
    """felt / wool: stray single fibres 1px outside part mask m, at fixed (edge, fraction) marks on its polygon. Each
    takes the colour of the pixel it grows from, so it is lit like the cloth and travels with the silhouette."""
    a = L.arr(); e = emarr(L); n = len(pts); grown = np.zeros((S, S), bool)
    mx, my = sum(q[0] for q in pts) / n, sum(q[1] for q in pts) / n
    for ei, f in marks:
        (x0, y0), (x1, y1) = pts[ei % n], pts[(ei + 1) % n]
        x, y = x0 + (x1 - x0) * f, y0 + (y1 - y0) * f
        nx, ny = y1 - y0, -(x1 - x0); l = math.hypot(nx, ny) or 1; nx, ny = nx / l, ny / l
        if nx * (x - mx) + ny * (y - my) < 0: nx, ny = -nx, -ny
        prev = None
        for k in range(10):
            qx, qy = int(round(x + nx * (k - 4) * .6)), int(round(y + ny * (k - 4) * .6))
            if not (0 <= qx < S and 0 <= qy < S): break
            if m[qy, qx]: prev = (qx, qy)
            elif prev is not None:
                a[qy, qx] = a[prev[1], prev[0]]; L.N[qy, qx] = L.N[prev[1], prev[0]]; e[qy, qx] = 0; grown[qy, qx] = True
                break
    L.put(a); emput(L, e); return grown
def thumbprint(L, x, y, r, m):
    """a pressed dent lit from the upper-left: dark crescent on its upper-left wall, lit lip lower-right."""
    x, y = round(x), round(y)
    d = np.zeros((S, S), bool); l = d.copy()
    for qx, qy in ((0, -1), (1, -1), (-1, 0)):
        if 0 <= y + qy < S and 0 <= x + qx < S: d[y + qy, x + qx] = True
    for qx, qy in ((2, 0), (2, 1), (0, 2), (1, 2)):
        if 0 <= y + qy < S and 0 <= x + qx < S: l[y + qy, x + qx] = True
    ti = tone_idx(L, r); darken(L, d & m & (ti >= 0) & (ti <= 3)); lighten(L, l & m & (ti >= 2) & (ti <= 4))
IRID = ramp('#f6dcff', '#d3a8f2', '#9a78d8', '#4f3f94')        # dragonfly-wing lilac (the second iridescent tone)
IRON = ramp('#9a9cb8', '#63668a', '#40426a', '#262848')        # dark lantern ironwork (stays readable inside its own glow)
SLIP = ramp('#f2c9a0', '#cf9468', '#9a6044', '#5c3830')        # wet terracotta slip on the wheel

# ====================== SCENE KIT (pass 5) ======================
# Every backdrop is a layered 3D set, all hard-banded and loop-safe:
#   sky  (palette-cycled trippy pattern, heavily fogged per hard row band: far = low contrast + cool)
#   far  silhouettes (hills / spires / pines; fog-coloured, 1px lit top edge)
#   floor plane in perspective (ritual rings + spokes around the character's feet, drifting outward one ring per
#         loop; 4 hard depth-fog bands; shears with the camera: far rows slide one way, near rows the other)
#   portal (the old trippy background, nearly unfogged, spiralling inside a ringed disc behind the character)
#   mid  silhouettes (darker, saturated, lit edge + shade edge) with tiny watcher eyes blinking in their shadows
#   god-rays (hard screen-tinted wedges from the upper-left key light) -> hard-band vignette
#   ... character ...
#   near framing layer (dark low-key shaded leaves / roots / mushrooms / thread loops / floating eye-orbs that
#         overlap the frame edges, rim-lit by the portal, ink-outlined) + front half of the glyph orbit + near motes.
# Parallax = the camera orbits the character: things behind it slide WITH cam(t), things in front slide AGAINST it.
def cam(t): return h2(t, 1, .62, a2=.3)
PAR = dict(far=2.6, portal=1.2, mid=1.8, near=-6.5)
def fogc(a, col, k): return np.asarray(a, float) * (1 - k) + np.array(col, float) * k
def sil(shapes, off, Hz):
    """silhouette mask from simple shapes, slid by `off` px (camera parallax)."""
    im = Image.new('L', (S, S), 0); d = ImageDraw.Draw(im)
    for s in shapes:
        k, x = s[0], s[1] + off
        if k == 'hill':
            _, _, cy, rx, ry = s; d.ellipse([round(x - rx), round(cy - ry), round(x + rx), round(cy + ry)], fill=1)
        elif k == 'mush':
            _, _, b, h, r = s; d.rectangle([round(x - 1), round(b - h), round(x + 1), round(b)], fill=1)
            d.chord([round(x - r), round(b - h - r * .6), round(x + r), round(b - h + r * .6)], 180, 360, fill=1)
            d.rectangle([round(x - r * .8), round(b - h), round(x + r * .8), round(b - h + 1)], fill=1)
        elif k == 'spire':
            _, _, b, h, w = s; d.polygon([(round(x - w), round(b)), (round(x + w), round(b)), (round(x + w * .2), round(b - h)), (round(x - w * .1), round(b - h + 2))], fill=1)
        elif k == 'pine':
            _, _, b, h, w = s
            for j in range(3):
                yb = b - h * j * .28; d.polygon([(round(x - w * (1 - j * .22)), round(yb)), (round(x + w * (1 - j * .22)), round(yb)), (round(x), round(yb - h * .45))], fill=1)
            d.rectangle([round(x - 1), round(b), round(x), round(b + 2)], fill=1)
        elif k == 'tree':
            _, _, b, h, w = s; d.rectangle([round(x - w * .18), round(b - h * .6), round(x + w * .18), round(b)], fill=1)
            for ox, oy, rr in ((0, -h * .72, w * .6), (-w * .42, -h * .55, w * .42), (w * .45, -h * .58, w * .44)):
                d.ellipse([round(x + ox - rr), round(b + oy - rr * .8), round(x + ox + rr), round(b + oy + rr * .8)], fill=1)
        elif k == 'dead':
            _, _, b, h, w = s; d.polygon([(round(x - 2), round(b)), (round(x + 2), round(b)), (round(x + 1), round(b - h)), (round(x - 1), round(b - h))], fill=1)
            for j, (fy, ln, sg) in enumerate(((.45, w, -1), (.62, w * .8, 1), (.8, w * .55, -1), (.3, w * .6, 1))):
                y0 = b - h * fy; d.line([round(x), round(y0), round(x + sg * ln), round(y0 - ln * .7)], fill=1, width=2)
        elif k == 'pot':
            _, _, b, h, w = s; d.ellipse([round(x - w), round(b - h * .75), round(x + w), round(b)], fill=1)
            d.rectangle([round(x - w * .4), round(b - h), round(x + w * .4), round(b - h * .6)], fill=1)
            d.rectangle([round(x - w * .6), round(b - h - 1), round(x + w * .6), round(b - h)], fill=1)
        elif k == 'arch':
            _, _, b, h, w = s; d.arc([round(x - w), round(b - h), round(x + w), round(b + h)], 180, 360, fill=1, width=3)
    return np.array(im) > 0
def edge_ul(m): return m & (~shift(m, 1, 0) | ~shift(m, 0, 1))
def edge_dr(m): return m & (~shift(m, -1, 0) | ~shift(m, 0, -1))
GLY3 = ['010,111,010', '101,010,101', '111,101,111', '110,011,110', '011,110,011', '010,101,010']
def glyph3(put, x, y, g, col):
    for yy, row in enumerate(GLY3[g % len(GLY3)].split(',')):
        for xx, ch in enumerate(row):
            if ch == '1': put(round(x) - 1 + xx, round(y) - 1 + yy, col)
def orbit_pts(t, th):
    o = th.get('orbit')
    if not o: return []
    cy, rx, ry, n, cols = o; pts = []
    for i in range(n):
        a = TAU * (t + i / n); pts.append((50 + rx * math.cos(a), cy + ry * math.sin(a), math.sin(a), i, cols[i % len(cols)]))
    return pts
_SCPAL = {}
def scene_bg(t, th, ncol=80):
    """scene_raw snapped to ONE fixed palette per character (median cut over 4 loop phases, no dither): keeps every
    band hard, stops fog x rays x vignette multiplying colours, and never flickers between frames."""
    key = id(th)
    if key not in _SCPAL:
        strip = np.concatenate([scene_raw(q, th) for q in (0, .25, .5, .75)], 1)
        _SCPAL[key] = Image.fromarray(strip).quantize(ncol, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE)
    return np.array(Image.fromarray(scene_raw(t, th)).quantize(palette=_SCPAL[key], dither=Image.Dither.NONE).convert('RGB'))
def scene_raw(t, th):
    c = cam(t); oF, oP, oM = PAR['far'] * c, PAR['portal'] * c, PAR['mid'] * c
    Hz, Yp, fog = th['hz'], th['yp'], th['fog']
    pal, kind, bga = th['pal'], th['kind'], th.get('bga', {})
    # sky: the trippy pattern slides with the far plane, fogged hard per row band (lighter + cooler toward the horizon)
    sky = bg(pal, t, kind, cx=49.5 + oF, cy=th['pc'][1], **bga).astype(float)
    bands = th['sky']; bi = np.clip((YY * len(bands) / Hz).astype(int), 0, len(bands) - 1)
    B = sky * (1 - th['skyfog']) + np.array(bands, float)[bi] * th['skyfog']
    # far silhouettes: fog-coloured, low contrast, lit top edge
    fm = sil(th['far'], round(oF), Hz)
    B[fm] = th['farc']; B[edge_ul(fm) & ~shift(fm, 0, 1)] = th['farhi']
    # floor plane in perspective
    fl = YY >= Hz; dz = np.maximum(YY - Hz + .6, .6)
    sh_ = c * 3. * (Yp - YY) / max(Yp - Hz, 1)                         # rows above the feet slide with the camera, below against it
    X = (XX - 50 - sh_) * 9. / dz; Z = 9. * 16 / dz - 9. * 16 / (Yp - Hz + .6)
    r = np.hypot(X * .9, Z * 1.6); ang = np.arctan2(Z * 1.6, X * .9)
    ring = np.floor(r / th.get('ringp', 7.) - 2 * t) % 2   # 2 rings per loop: parity-safe
    spoke = np.floor(ang * th.get('spokes', 12) / TAU + 2 * t) % 2
    pat = np.where(r < th.get('ringmax', 60), (ring + spoke * (r > 9)) % 2, (np.floor(X / 6) + np.floor(Z / 4)) % 2)
    F = np.array(th['floor'], float)[pat.astype(int)]
    d = (YY - Hz) / (S - Hz)
    fk = np.where(d < .15, .6, np.where(d < .38, .38, np.where(d < .66, .18, 0.)))   # 4 hard depth-fog bands
    F = F * (1 - fk[..., None]) + np.array(fog, float) * fk[..., None]
    B[fl] = F[fl]; B[YY == Hz] = fogc(fog, CREAM, .18)               # horizon glow line
    # portal: the old trippy background spiralling inside a ringed disc just behind the character
    pcx, pcy = th['pc'][0] + oP, th['pc'][1]; R = th['pr']
    rr = np.hypot(XX - pcx, YY - pcy)
    P = bg(pal, t, kind, cx=pcx, cy=pcy, **bga).astype(float)
    inside = rr <= R
    B[inside] = fogc(P[inside], th['pfog'], th.get('pfk', .12))
    B[inside & (rr > R - 2.2)] = fogc(B[inside & (rr > R - 2.2)], INK, .45)     # inner lip: the portal is a hole
    rim = th['prim']
    halo2 = (rr > R + 2.6) & (rr <= R + 6) & ~fl
    B[halo2] = 255 - (255 - B[halo2]) * (255 - np.array(rim) * .22) / 255
    B[(rr > R) & (rr <= R + 1.3)] = rim; B[(rr > R + 1.3) & (rr <= R + 2.6)] = INK
    for i in range(th.get('pticks', 12)):                              # tick runes on the rim, counter-rotating
        a = TAU * (i / th.get('pticks', 12) - t / 2); x, y = round(pcx + (R + .7) * math.cos(a)), round(pcy + (R + .7) * math.sin(a))
        if 0 <= x < S and 0 <= y < S: B[y, x] = CREAM
    # mid silhouettes (in front of the portal, at the sides): saturated dark, lit UL edge, shade DR edge
    mm = sil(th['mid'], round(oM), Hz)
    B[mm] = th['midc']; B[edge_dr(mm)] = th['midlo']; B[edge_ul(mm)] = th['midhi']
    # watcher eyes in the mid shadows: blink on their own clocks, pupils dart (cute-eldritch, never menacing)
    for i, (x, y) in enumerate(th.get('watch', ())):
        x = round(x + oM); o = 1 - lid(t, [(fr(i * .29 + .1), .06, .08, .12), (fr(i * .29 + .55), .04, .0, .06)])
        pd = 1 if (int(t * 6) + i) % 3 == 0 else 0
        for ex in (x - 2, x + 2):
            if o > .5:
                B[y, ex - 1:ex + 1] = th['wcol']; B[y - 1, ex - 1:ex + 1] = th['wcol']; B[y, ex - 1 + pd] = INK
            else: B[y, ex - 1:ex + 1] = th['midhi']
    # back half of the glyph orbit (dim, behind the character)
    for x, y, z, i, col in orbit_pts(t, th):
        if z < 0:
            def put(px, py, cc):
                if 0 <= px < S and 0 <= py < S: B[py, px] = cc
            glyph3(put, x, y, i + int(t * 6), fogc(col, fog, .45))
    # god-rays: hard wedges from beyond the upper-left corner; slow sway; 2 strengths
    ox, oy = th.get('rayo', (-18, -26))
    for j, (a, w, k) in enumerate(th['rays']):
        a = a + .025 * h2(t, 1, j * .3); L_ = 220
        pts = [(ox, oy), (ox + L_ * math.cos(a - w), oy + L_ * math.sin(a - w)), (ox + L_ * math.cos(a + w), oy + L_ * math.sin(a + w))]
        m = mask_poly(pts); col = np.array(th['ray'], float)
        B[m] = 255 - (255 - B[m]) * (255 - col * k) / 255
    # vignette: 3 hard elliptical bands toward the scene's deep colour
    e = ((XX - 49.5) / 60) ** 2 + ((YY - 49.5) / 60) ** 2
    for lim, k in ((1.0, .28), (1.22, .45), (1.5, .62)):
        m = e > lim; B[m] = fogc(B[m], th['vig'], k * .55)
    return np.round(B).astype(np.uint8)

def leaf(L, x, y, ang, ln, wd, rmp, curl=0., veins=True):
    """near-plane leaf: tapered blade along a curling spine, convex across, darker midrib + veins."""
    pts_l, pts_r, spine = [], [], []
    for i in range(9):
        s = i / 8; a = ang + curl * s
        px_ = x + math.cos(ang) * ln * s + math.cos(a) * 0; py_ = y + math.sin(ang) * ln * s + curl * ln * s * s * .3
        w = wd * math.sin(math.pi * min(.98, s * .9 + .05)) ** .8
        nx_, ny_ = -math.sin(ang), math.cos(ang)
        pts_l.append((px_ + nx_ * w, py_ + ny_ * w)); pts_r.append((px_ - nx_ * w, py_ - ny_ * w)); spine.append((px_, py_))
    m = mask_poly(pts_l + pts_r[::-1])
    nx_, ny_ = -math.sin(ang), math.cos(ang)
    s_ = np.clip(((XX - x) * nx_ + (YY - y) * ny_) / (wd + .5), -1, 1)
    nx, ny = nx_ * s_ * .75, ny_ * s_ * .75; nz = np.sqrt(np.clip(1 - nx * nx - ny * ny, .05, 1))
    shade_field(L, m, nx, ny, nz, rmp, spec=False)
    rib = mask_lines([(spine[0][0], spine[0][1], spine[-2][0], spine[-2][1])]) & m
    darken(L, rib)
    lighten(L, shift(rib, 0, -1) & m & ~rib & (edge_dist(m, 2) > 1))        # pass 6: the midrib is a raised vein, lit on its upper side
    if veins:
        vs = []
        for i in (2, 4, 6):
            sx, sy = spine[i]
            for sg in (-1, 1): vs.append((sx, sy, sx + (nx_ * sg + math.cos(ang) * .9) * wd * .8, sy + (ny_ * sg + math.sin(ang) * .9) * wd * .8))
        darken(L, mask_lines(vs) & m & (edge_dist(m, 2) > 1))
    return m
def eye_orb(L, x, y, r, rmp, t, ph, look=(0, 0)):
    """floating eye-orb: a fleshy shaded ball with one locked-style eye that blinks slowly and looks at the hero."""
    m, _ = shaded_sphere(L, x, y, r, r, rmp, cast=1)
    lv = lid(t, [(fr(ph), .06, .06, .14)])
    L.eye(x - .5, y + .5, rmp[1], lx=look[0], ly=look[1], lid=lv, lidc=rmp[2])
    return m
def scene_front(img, t, th):
    """near framing layer + front half of the glyph orbit + near motes, over the composed character."""
    c = cam(t); oN = PAR['near'] * c
    out = np.array(img).copy(); F = Layer(); fr_ = th['fg']
    for el in th['near']:
        k = el[0]; sw = 1.2 * h2(t, 1, el[-1] if isinstance(el[-1], float) else .3)
        if k == 'leaf':
            _, x, y, a, ln, wd, cu, ph = el; leaf(F, x + oN, y, a + .04 * h2(t, 1, ph), ln, wd, fr_, cu)
        elif k == 'root':
            _, pts, ph = el; shaded_tube(F, [(px + oN + sw * i / len(pts) * .6, py, w) for i, (px, py, w) in enumerate(pts)], th.get('fgw', fr_), cast=1)
        elif k == 'mush':
            _, x, b, h, r, ph = el; x += oN; bob = .6 * hover(t, ph)
            shaded_cylinder(F, [(x - 1.6, b - h + bob), (x + 1.6, b - h + bob), (x + 2, b + 2), (x - 2, b + 2)], th.get('fgs', fr_), spec=False)
            shaded_sphere(F, x, b - h + bob, r, r * .62, th.get('fgc', fr_), clip=YY <= b - h + bob + 1, cast=1)
        elif k == 'loop':
            _, cx_, cy_, rx, ry, a0, a1, w, ph = el; cx_ += oN
            pts = [(cx_ + rx * math.cos(a), cy_ + ry * math.sin(a) + .8 * h2(t, 1, ph + a * .1), w) for a in np.linspace(a0, a1, 14)]
            mm, nn, ss = shaded_tube(F, pts, th.get('fgt', fr_))
            darken(F, mm & (np.floor(ss * 30) % 3 == 0))                  # thread twist
        elif k == 'eye':
            _, x, y, r, ph = el; x += oN; y += 1.2 * hover(t, ph)
            lx = 1 if x < 50 else -1; ly = 1 if y < 50 else -1
            shaded_tube(F, [(x, y, 1.1), (x - lx * 4, y - ly * 7 + sw, .9), (x - lx * 6, y - ly * 14, .8)], th.get('fgw', fr_), cast=1)
            eye_orb(F, x, y, r, th.get('fge', PETAL), t, ph, (lx, ly))
    fm = solid(F)
    if fm.any():
        pcx, pcy = th['pc']
        point_light(F, pcx, pcy, th['prim'], 90, h=3, k=(.38, .18), cut=(.5, .25))   # portal rims the near layer
        a = F.arr(); ring = dilate(fm, 1) & ~fm
        out[ring] = INK; out[fm] = a[..., :3][fm]
    # front half of the glyph orbit: bright, ink-backed so it reads over the character
    for x, y, z, i, col in orbit_pts(t, th):
        if z >= 0:
            pts = []
            glyph3(lambda px, py, cc: pts.append((px, py)), x, y, i + int(t * 6), col)
            for px, py in pts:
                for qx, qy in ((1, 0), (-1, 0), (0, 1), (0, -1)):
                    if 0 <= px + qx < S and 0 <= py + qy < S and (px + qx, py + qy) not in pts: out[py + qy, px + qx] = INK
            for px, py in pts:
                if 0 <= px < S and 0 <= py < S: out[py, px] = col
    # near motes: a few big hard 2x2 motes sweep fast across the front (2 screens per loop)
    for i in range(th.get('nmotes', 4)):
        h = (i * .618 + .2) % 1; y = (h * 110 - 110 * t) % 110 - 5; x = (8 + i * 23 + 6 * math.sin(TAU * (t + h)) + oN) % S
        x, y = int(x), int(y)
        if 0 <= y < S - 1 and x < S - 1: out[y:y + 2, x:x + 2] = th['mote']
    return Image.fromarray(out)

# per-character sets (pass 5). far = cool + low contrast; mid = dark saturated; near = darkest, low-key, rim-lit.
FGV = ramp('#7a5aa8', '#4e3878', '#2e2252', '#1a1230')        # violet low-key near-plane ramp
FGT = ramp('#5f8a6a', '#3a6650', '#244038', '#142420')        # teal-green near ramp
FGE = ramp('#a86a48', '#7a4634', '#4e2a26', '#2c1820')        # ember-wood near ramp
FGN = ramp('#5a8ac0', '#36589a', '#22346a', '#141838')        # night-blue near ramp
ORB = ramp('#f7b6cc', '#c9708f', '#8a3f6a', '#4a2048')        # eye-orb flesh
TH1 = dict(pal=[hx(c) for c in ('#241a44', '#35295f', '#5a459e', '#35295f', '#241a44', '#4a1f4f', '#7d2c5e', '#4a1f4f')], kind='spiral',
           bga=dict(arms=2, ring=8, warp=1.2), hz=80, yp=92, fog=hx('#4c3b7c'),
           sky=[hx('#1d1538'), hx('#271c4a'), hx('#34265c'), hx('#4a3878')], skyfog=.64,
           far=[('hill', 8, 86, 28, 10), ('hill', 66, 88, 38, 10), ('mush', 24, 80, 15, 7), ('mush', 82, 80, 19, 9), ('spire', 44, 80, 9, 3), ('mush', 68, 80, 9, 4)],
           farc=hx('#3f3172'), farhi=hx('#5c4b90'), floor=(hx('#46346e'), hx('#2c2050')), ringp=7, spokes=12,
           pc=(50, 47), pr=37, pfog=hx('#35295f'), pfk=.1, prim=hx('#ff8ae6'),
           mid=[('mush', 5, 85, 30, 9), ('mush', 96, 86, 22, 8), ('spire', 16, 84, 14, 3), ('spire', 87, 85, 11, 3)],
           midc=hx('#1e1534'), midlo=hx('#130d24'), midhi=hx('#6a4c9a'), watch=[(5, 66), (95, 74)], wcol=GOLD[0],
           rays=[(.62, .045, .2), (.86, .03, .13), (1.06, .055, .16)], ray=hx('#ffd6f0'), vig=hx('#0e0a1c'),
           orbit=(80, 42, 6, 6, (GOLD[0], CREAM, PETAL[0])),
           fg=FGV, fgt=ramp('#c79a5a', '#8f6238', '#5a3a2a', '#2e1c1e'), fgw=FGV, fge=ORB,
           near=[('loop', 10, -3, 14, 14, .2, 2.8, 1.3, .1), ('loop', 92, -2, 12, 15, .35, 2.9, 1.3, .5),
                 ('leaf', -6, 99, -.55, 24, 6, .4, .2), ('leaf', 106, 99, -2.55, 21, 6, -.4, .6), ('eye', 6, 77, 4, .35)],
           mote=hx('#ffc4f0'))
TH2 = dict(pal=[hx(c) for c in ('#163038', '#24544a', '#2a4a7a', '#24544a', '#35295f', '#2a4a7a')], kind='spiral',
           bga=dict(arms=0, ring=6, warp=2.2), hz=74, yp=95, fog=hx('#3a7a74'),
           sky=[hx('#122a32'), hx('#16343c'), hx('#1c4046'), hx('#244e50')], skyfog=.62,
           far=[('pine', 6, 74, 26, 7), ('pine', 18, 74, 18, 5), ('pine', 84, 74, 24, 6), ('pine', 95, 74, 30, 7), ('hill', 50, 80, 60, 10)],
           farc=hx('#2c5e5c'), farhi=hx('#447a72'), floor=(hx('#2f6a4a'), hx('#24544a')), ringp=6, spokes=10,
           pc=(50, 40), pr=40, pfog=hx('#163038'), pfk=.08, prim=SEA[0],
           mid=[('mush', 5, 78, 38, 11), ('mush', 97, 77, 30, 9), ('pine', 14, 78, 26, 5)],
           midc=hx('#10262a'), midlo=hx('#0a1a1e'), midhi=hx('#3f9150'), watch=[(5, 58), (96, 64)], wcol=SEA[0],
           rays=[(.58, .05, .2), (.8, .03, .14), (1.02, .05, .16)], ray=hx('#e4ffd0'), vig=hx('#081418'),
           orbit=(70, 36, 5, 5, (SEA[0], MOSS[0], CREAM)),
           fg=FGT, fgw=FGT, fgc=ramp('#e06a5a', '#a83a44', '#6a2238', '#3a1428'), fgs=ramp('#c9c0b8', '#8f8698', '#5a5270', '#322c48'), fge=ORB,
           near=[('leaf', -8, 2, .55, 30, 8, .4, .1), ('leaf', -4, 30, .1, 16, 5, .3, .4), ('leaf', 108, 4, 2.6, 28, 7, -.4, .7),
                 ('eye', 94, 34, 4, .15), ('mush', 3, 98, 14, 7, .5), ('mush', 97, 100, 10, 6, .2)],
           mote=hx('#d8ffe8'))
TH3 = dict(pal=[hx(c) for c in ('#2b1c26', '#51302b', '#6e2038', '#51302b', '#8f4a1f', '#51302b')], kind='rays',
           bga=dict(arms=2, ring=0, warp=2.5), hz=82, yp=93, fog=hx('#7a4a5a'),
           sky=[hx('#2a1a2c'), hx('#3a2034'), hx('#4c2a40'), hx('#663a4a')], skyfog=.6,
           far=[('tree', 8, 82, 20, 14), ('tree', 26, 83, 14, 10), ('tree', 76, 83, 16, 11), ('tree', 94, 82, 22, 14), ('hill', 50, 88, 50, 9)],
           farc=hx('#5a3448'), farhi=hx('#7a4a5a'), floor=(hx('#6e4632'), hx('#4a2c26')), ringp=7, spokes=8,
           pc=(50, 44), pr=40, pfog=hx('#24162e'), pfk=.38, prim=GOLD[0],
           mid=[('dead', 4, 88, 50, 10), ('dead', 96, 88, 44, 9), ('mush', 13, 89, 8, 5)],
           midc=hx('#24141c'), midlo=hx('#180c14'), midhi=hx('#b8642a'), watch=[(5, 58), (95, 64)], wcol=GOLD[0],
           rays=[(.6, .05, .22), (.84, .035, .15), (1.08, .05, .17)], ray=hx('#ffd08a'), vig=hx('#140a10'),
           orbit=None,
           fg=FGE, fgw=FGE, fgc=ramp('#d8a060', '#a0643f', '#6a3a2a', '#3a1e1e'), fgs=ramp('#d8c8b0', '#a08c80', '#6a5a5a', '#3a2c34'), fge=ORB,
           near=[('root', [(-4, 84, 4), (8, 92, 3), (14, 104, 2.5)], .2), ('root', [(104, 80, 4), (94, 90, 3), (90, 104, 2.4)], .6),
                 ('leaf', -6, 6, .5, 22, 6, .3, .3), ('leaf', 106, 3, 2.7, 20, 6, -.3, .8), ('mush', 4, 98, 9, 5, .4)],
           mote=hx('#ffd8a0'))
TH4 = dict(pal=[hx(c) for c in ('#120d24', '#1d1638', '#120d24', '#2a2060', '#120d24', '#1f3a6a')], kind='tunnel',
           bga=dict(arms=1), hz=82, yp=93, fog=hx('#2e3a6e'),
           sky=[hx('#0e0a1e'), hx('#141030'), hx('#1c1a40'), hx('#2a2a5a')], skyfog=.55,
           far=[('spire', 10, 82, 22, 5), ('spire', 20, 82, 14, 4), ('spire', 82, 82, 18, 4), ('spire', 92, 82, 26, 6), ('hill', 50, 88, 56, 8)],
           farc=hx('#262a5a'), farhi=hx('#3a4a80'), floor=(hx('#2c3268'), hx('#1a1c46')), ringp=6, spokes=14,
           pc=(50, 46), pr=37, pfog=hx('#120d24'), pfk=.06, prim=SEA[0],
           mid=[('pine', 3, 86, 34, 7), ('pine', 98, 86, 30, 6), ('spire', 12, 86, 18, 3)],
           midc=hx('#0c0a1c'), midlo=hx('#07060f'), midhi=hx('#3a5aa0'), watch=[(4, 70), (96, 72)], wcol=SEA[0],
           rays=[(.6, .04, .16), (.82, .03, .1), (1.02, .045, .13)], ray=hx('#b6f0ff'), vig=hx('#06040e'),
           orbit=(74, 36, 5, 5, (SEA[0], GOLD[0], CREAM)),
           fg=FGN, fgw=FGN, fgc=ramp('#7af0e0', '#3aa8b0', '#2a6080', '#1a2c50'), fgs=ramp('#9aa8c8', '#5a6890', '#34406a', '#1c2240'), fge=ORB,
           near=[('leaf', -6, 99, -.75, 24, 6, .4, .2), ('leaf', -4, 94, -.25, 18, 5, .3, .5), ('leaf', 2, 102, -1.2, 18, 5, .3, .8), ('mush', 96, 99, 12, 6, .3),
                 ('loop', 104, -6, 14, 18, 1.6, 3.0, 1.2, .4)],
           mote=hx('#c8f8ff'))
TH5 = dict(pal=[hx(c) for c in ('#35295f', '#7d2c5e', '#f5809f', '#8f4a1f', '#f5b82e', '#3f9150', '#3a86b0', '#5a459e')], kind='kaleido',
           bga=dict(arms=0, ring=6), hz=80, yp=90, fog=hx('#5a4a8a'),
           sky=[hx('#2a2050'), hx('#32265c'), hx('#3c2c68'), hx('#4a3474')], skyfog=.7,
           far=[('hill', 12, 86, 26, 10), ('hill', 88, 86, 26, 11), ('spire', 26, 80, 12, 3), ('spire', 74, 80, 14, 3), ('arch', 50, 81, 14, 34)],
           farc=hx('#4a3a7a'), farhi=hx('#6a5a9a'), floor=(hx('#5a3a6a'), hx('#46305a')), ringp=6, spokes=16,
           pc=(50, 42), pr=34, pfog=hx('#35295f'), pfk=.05, prim=PETAL[0],
           mid=[('pot', 5, 88, 16, 7), ('pot', 14, 87, 9, 4), ('pot', 95, 88, 20, 7), ('pot', 86, 87, 8, 4), ('spire', 3, 80, 26, 3), ('spire', 97, 78, 30, 3)],
           midc=hx('#22183e'), midlo=hx('#160f2a'), midhi=hx('#8a5ab0'), watch=[(5, 79), (95, 78)], wcol=GOLD[0],
           rays=[(.64, .05, .18), (.88, .03, .12), (1.1, .05, .14)], ray=hx('#fff0c0'), vig=hx('#120c22'),
           orbit=(76, 40, 5, 6, (GOLD[0], PETAL[0], SEA[0])),
           fg=FGV, fgt=ramp('#e8b982', '#b97a4a', '#864c33', '#51302b'), fgw=FGV, fge=ORB,
           near=[('loop', 8, -3, 13, 15, .25, 2.75, 1.4, .2), ('loop', 93, -2, 12, 13, .4, 2.8, 1.4, .7),
                 ('eye', 7, 60, 4, .1), ('eye', 93, 64, 3.6, .6), ('leaf', -6, 100, -.5, 20, 5, .4, .3), ('leaf', 106, 100, -2.6, 20, 5, -.4, .9)],
           mote=hx('#fff0f8'))

# ====================== 1. THE MOTH-WEAVER ======================
def m1_by(t):
    """body height: eased hover + a lift that follows each wing downstroke (the wings carry the body)."""
    return .9 + 1.5 * hover(t) - 1.0 * (1 - flap(t - .07, 2))
def m1(t):
    B = scene_bg(t, TH1)
    motes(B, t, 16, (hx('#5a459e'), hx('#7d2c5e'), hx('#8a6fd0')), seed=1, mode='orbit', r=2.5)      # far plane: slow
    motes(B, t, 9, (hx('#c9b2f0'), hx('#f5809f')), seed=2, mode='rise', k=1)                           # mid plane
    mid, L = Layer(), Layer()
    # ---- pass 3 motion rig: hover + flap lift, breathing, weight shift, lagged copies for drag ----
    by, byl, byl2 = m1_by(t), m1_by(t - .07), m1_by(t - .14)
    sq = squash(m1_by, t)
    br = breath(t, .05)
    bx, bxl, bxl2 = .9 * h2(t, 1, .3), .9 * h2(t - .08, 1, .3), .9 * h2(t - .16, 1, .3)
    hy = by - br * .9                                                    # head rides the chest on the inhale
    cxb = 50 + bx
    fA, fB = flap(t, 2), flap(t - .05, 2)                                # lower wing trails the upper one
    f, f2 = .44 + .56 * fA, .44 + .56 * fB
    wm, spots = np.zeros((S, S), bool), []
    for sgn in (-1, 1):
        wm |= wing(L, cxb + sgn * 3, 46 + by, sgn, -.5 - .12 * (1 - fA), 44, 17, PETAL, f, scales=True)
        wm |= wing(L, cxb + sgn * 3, 50 + byl, sgn, .45 + .1 * (1 - fB), 30, 11, PETAL, f2, scales=True)
        ex, ey = cxb + sgn * 27 * f, 33 + by + 3 * (1 - fA); spots.append((ex, ey))
        L.ell(ex, ey, 5 * f + 1, 5, DUSK[3]); L.emitting = True
        L.ell(ex, ey, 3.5 * f + .5, 3.5, GOLD[1]); L.ell(ex, ey, 1.5, 1.5, INK); L.px(ex - 1, ey - 1, CREAM); L.emitting = False
        darken(L, mask_ell(ex + 1, ey + 1, 3.5 * f + .5, 3.5) & ~mask_ell(ex - .5, ey - .5, 3.5 * f, 3.5), only=GOLD)
    # robe: flared cone with planar fold facets. Shoulders rise + widen on the inhale, hem drags behind the hover
    sh_w, sh_y = 10 + br * .9, 58 + by - br * 1.2
    hem_w, hem_y, hcx = 18 + (byl2 - by) * .9, 90 + byl2, 50 + bxl2
    robe = [(cxb - sh_w, sh_y), (cxb + sh_w, sh_y), (hcx + hem_w, hem_y), (hcx - hem_w, hem_y)]
    rm, rn = shaded_cone(L, robe, DUSK, tilt=.22, folds=3, fold_amp=.5, cast=2)
    # pass 6 cloth: twill weave ticks riding the robe, a stitched seam down one fold, and the one gold dashed hem stitch
    U, V = lc(cxb, sh_y); inner = edge_dist(rm, 2) > 1
    grain(L, rm & p_weave(U, V) & inner, DUSK, dark=(2,), light=(3,))
    grain(L, mask_lines([(cxb + sh_w * .5, sh_y + 3, hcx + hem_w * .52, hem_y - 4)]) & rm & (V % 3 != 2), DUSK, dark=(0, 1, 2), light=(3, 4))
    overlay(L, rm & inner & (YY == round(hem_y) - 2) & (lc(hcx, 0)[0] % 4 < 2), DUSK, GOLD)
    for i in range(5): L.px(40 + bxl + i * 5 + (t * 25) % 5, 70 + byl + (i * 7) % 15, GOLD[0])
    bly = 66 + (by + byl) / 2
    bm = mask_poly([(cxb - 13, bly), (cxb + 13, bly), (cxb + 13, bly + 2), (cxb - 13, bly + 2)]) & rm
    shade_field(L, bm, *cone_n(bm), GOLD, cast=1)
    shaded_sphere(L, cxb, bly + 1, 3, 2, GOLD, cast=1)
    # beard of threads: root rides the chin, each thread lower down lags further behind (drag), then lit as one cylinder
    T = Layer()
    for i in range(8):
        x0 = 42 + bx + i * 2.3
        prev = None
        for y in range(48, 72 + (i % 3) * 5):
            s = (y - 46) / 26
            dy = hy + (byl2 - hy) * s
            x = x0 + 2.2 * h2(t - s * .25, 1, i * .14 + y * .02) * (y - 46) / 20 + (bxl2 - bx) * s * 2.5
            p = (round(x), round(y + dy))
            if prev is None: prev = (p[0], p[1] - 1)
            c1, c2 = (CREAM if (i + y // 3) % 2 else GOLD[0]), (DUSK[0] if i % 2 else GOLD[1])
            T.line(prev[0], prev[1] + 1, p[0], p[1], c1); T.line(prev[0] + 1, prev[1] + 1, p[0] + 1, p[1], c2)   # no gaps when the drag stretches a thread
            prev = p
    tm = T.arr()[..., 3] > 0
    tn = cone_n(tm, tilt=.15); relight(T, tm, tn); T.N[tm] = np.stack(tn, -1)[tm]; e = emarr(T); e[tm] = 0; emput(T, e)
    paste(L, T, cast=2)
    # hat: cone; its tip lags the head (sideways sway + vertical drag -> squash on the way up, stretch on the way down)
    hb = 36 + hy
    sw = 2.6 * h2(t - .12, 1, .3) + (bxl2 - bx) * 2.2
    d = (byl2 - hy) * 1.4
    hat = [(cxb - 14, hb), (cxb + 14, hb), (cxb + 6 + sw * .3, hb - 16 + d * .35), (cxb + 2 + sw * .8, hb - 30 + d * .8),
           (cxb - 6 + sw, hb - 33 + d), (cxb - 8 + sw, hb - 28 + d * .9), (cxb - 6, hb - 16 + d * .3)]
    hatm, _ = shaded_cone(L, hat, DUSK, tilt=-.15)
    # pass 6 felt: sparse flecks sheared with the swaying tip, stray fibres on the silhouette
    U = (XX - np.round(cxb + sw * np.clip((hb - YY) / 33, 0, 1))).astype(np.int64); V = lc(0, hb)[1]
    grain(L, hatm & (hsh(U, V, 11) < .09) & ((U + V) % 2 == 0) & (edge_dist(hatm, 2) > 1), DUSK)
    fuzz(L, hat, [(1, .35), (1, .72), (2, .5), (5, .45), (6, .3), (6, .7)], hatm)
    darken(L, mask_lines([(cxb - 6 + sw * .6, hb - 22 + d * .6, cxb + 3 + sw * .5, hb - 20 + d * .55)]) & mask_poly(hat))   # crumple fold
    hat_brim(L, cxb, hb, 17, 3, DUSK); brim = mask_ell(cxb, hb, 17, 3) | mask_ell(cxb, hb + 1, 17, 3)
    hex_, hey = cxb + sw * .3, hb - 12 + d * .3
    shaded_sphere(L, hex_, hey, 6, 5, DUSK, concave=True, spec=False, rim=False)
    hl, hd = lid(t, [(.52, .07, .05, .2)]), dart(t, [(0, 2, 0), (.2, -2, 0), (.36, -2, 1), (.7, 1, -1), (.86, 2, 0)])
    L.eye(hex_, hey, DUSK[3], lx=hd[0], ly=hd[1], iris=GOLD[1], lid=hl, lidc=DUSK[2])
    # face (pass 4): bigger head (chibi), 3/4 turn toward the light, gnome ears, feathery moth brows (quirk),
    # warm lit-tip nose, mouth that animates with the weave. Squash at the bottom of the bob, stretch going up.
    hrx, hry = 11 + .9 * sq, 9 - .9 * sq
    fcy = 44 + hy
    for sgn in (-1, 1): round_ear(L, cxb + sgn * 10.5 - .8, fcy + 2, sgn, SKA, 2.4, 3.4)
    headm, _ = shaded_sphere(L, cxb, fcy, hrx, hry, SKA, cast=2)
    darken(L, mask_ell(cxb + 1, hb + .5, 15, 2.4), only=SKA)
    el = lid(t, [(.28, .035, .03, .075), (.79, .03, 0, .04), (.86, .035, .03, .08)])      # single blink + a double-blink
    ed = dart(t, [(0, 0, 0), (.14, 1, 0), (.42, -1, 0), (.6, -1, 1), (.74, 0, 0), (.94, 1, -1)])
    # expression track: content smile -> delighted grin when the threads snap taut -> smile -> 'ooh' at the double blink
    mk = fr(t); mshape = 'grin' if .44 < mk < .62 else ('o' if .8 < mk < .9 else 'smile')
    blift = 1 if mshape != 'smile' else 0
    ea, eb = eye_pair(L, cxb, fcy + .6, 5.2, SKA[1], rx=hrx, lx=ed[0], ly=ed[1], lid=el)
    for sgn, ex in ((-1, ea), (1, eb)):    # moth-feather brows: cream tufts that flick up at the outer end
        brow(L, ex, fcy - 3.4, sgn, DUSK[3], tilt=-1 if blift else 0, lift=blift, w=4, thick=2, lit=DUSK[1])
        L.px(ex + sgn * 3, fcy - 4.4 - blift, DUSK[1]); L.px(ex + sgn * 4, fcy - 5.4 - blift, DUSK[0])
    nosem = nose(L, tx(cxb, hrx, 1.5), fcy + 4.2, 2.6, NOSEA)
    cheeks(L, ea - 3, eb + 2, fcy + 4.4)
    mouth(L, tx(cxb, hrx, 1.1) + .5, fcy + 6.8, mshape, SKA)
    # hands + travelling thread: little sleeve arms; 4-finger hands pinch the thread (it leaves from the fingertips).
    # Hands follow the body late (overlap) and weave on their own compound rhythm; fingers flex with the thread wave.
    hands = []
    for sgn in (-1, 1):
        hx0, hy0 = 50 + bxl * .6 + sgn * 20, 69 + byl + 2 * h2(t, 1, .25 * sgn + .1)
        shaded_tube(L, [(cxb + sgn * 9, 61 + by, 2.6), (cxb + sgn * 14, 66 + byl, 2.2), (hx0 - sgn * 3, hy0, 1.9)], DUSK, cast=2)
        flex = .25 * wave(t, 2, .25 * sgn)
        _, tips = hand(L, hx0, hy0, SKA, 0 if sgn > 0 else math.pi, n=4, spread=1.1, ln=4.2, curl=sgn * (-.5 + flex), thumb=-sgn * 1.3, palm=(3.2, 2.8))
        for xx in range(0, 30):
            x = hx0 + sgn * (xx + 5); y = hy0 - 1 + 4 * math.sin(xx * .35 - TAU * t * 2 + (0 if sgn < 0 else 1)) * min(1, xx / 6)
            if 0 <= x < S: mid.px(x, y, GOLD[0] if xx % 4 else CREAM); mid.px(x, y + 1, GOLD[2])
        hands.append((hx0, hy0, sgn))
    for i in range(6):   # near plane: big sparks orbit fastest
        a = TAU * (t + i / 6); mid.spark(50 + 44 * math.cos(a), 46 + 38 * math.sin(a) + 2 * h2(t, 2, i * .2), (GOLD[0], CREAM, SEA[0])[i % 3], big=i % 2 == 0)
    # ---- light rig: key UL + gold thread-glow at the hands + eyespot/hat-eye glow + orchid moon rim ----
    body = rm | headm | nosem | tm | hatm | brim
    self_shadow(L, brim, headm | nosem, near=1, far=3, deep=1)                 # hat brim on the face
    self_shadow(L, tm, rm, near=1, far=3)                              # beard on the chest
    self_shadow(L, body, wm & ~body, near=2, far=5)                    # body onto the far wing
    for hx0, hy0, sgn in hands:                                        # thread glow, pulses with the thread wave
        point_light(L, hx0 + sgn * 6, hy0 + 1, GOLD[1], 16 + 3 * wave(t, 2, .1 * sgn), h=4, k=(.42, .22))
    for ex, ey in spots: point_light(L, ex, ey, GOLD[1], 9 + 2 * f, h=2, mask=wm, cut=(.5, .2), k=(.38, .18))
    point_light(L, hex_, hey, GOLD[1], 10 * (1 - hl * .7), h=3, mask=hatm, k=(.35, .16))
    rim_light(L, hx('#ff8ae6'), k=.8, k2=.4)
    return scene_front(compose_lit(B, mid, L, grounds=[(55, 92, 21 + 1.6 * by, 3)], mid_glow=(GOLD[0], .3, .14)), t, TH1)

# ====================== 2. THE SPORE-SAGE ======================
def m2_hy(t):
    """head height: rides the inhale (eased, with holds) plus a slow compound nod."""
    return -1.6 * breath(t, .0) + .7 * h2(t, 1, .55)
def m2(t):
    B = scene_bg(t, TH2)
    motes(B, t, 18, (hx('#3f9150'), hx('#3a86b0'), hx('#5a459e')), seed=3, mode='orbit', r=2.)        # far plane: slowest
    mid, L = Layer(), Layer()
    # ---- pass 3 motion rig ----
    br = breath(t, .0)
    hy, hyl, hyl2 = m2_hy(t), m2_hy(t - .07), m2_hy(t - .15)
    sq = squash(m2_hy, t, k=5.)
    bx, bxl = .8 * h2(t, 1, .2), .8 * h2(t - .1, 1, .2)                   # seated weight shift (side to side)
    for i in range(16):   # spores: small ones drift up 1 screen per loop (mid plane), big ones 2 (near plane)
        kk = 2 if i % 5 == 0 else 1
        y = 100 - ((t * kk + i / 16) * 112) % 112; x = 50 + (14 + (i * 7) % 28) * h2(t, 1, i * .37) * (1 if i % 2 else -1)
        mid.spark(x, y, (MOSS[0], SEA[0], CREAM, GOLD[0])[i % 4], big=i % 5 == 0)
    # mossy mound (a big dome) with toadstools that bob on their own eased, overlapping rhythms
    moundm, _ = shaded_sphere(L, 50, 99, 47, 15, MOSS, spec=False)
    # pass 6 moss: little 2px tufts all over the mound (the mound never moves, so plain pixel coords), grass blades
    # poking 1px out of its silhouette
    U, V = lc(0, 0); anc = (hsh(U // 2, V // 2, 21) < .2) & (U % 2 == 0) & (V % 2 == 0)
    grain(L, moundm & (anc | shift(anc, 1, -1)) & (edge_dist(moundm, 2) > 1), MOSS)
    a_ = L.arr()
    for x in range(3, 97):
        if hsh(x, 0, 23) < .3:
            ys = np.flatnonzero(moundm[:, x])
            if len(ys) and ys[0] > 1: a_[ys[0] - 1, x] = a_[ys[0], x]
    L.put(a_)
    stools = np.zeros((S, S), bool); tcaps = []
    for i, (x, y, r) in enumerate([(12, 86, 5), (88, 84, 6), (24, 92, 3), (76, 92, 4), (6, 94, 3)]):
        b = 1.3 * hover(t, i * .23); bl = 1.3 * hover(t - .08, i * .23)
        stm, _ = shaded_cylinder(L, [(x - 1, y - 2 + b * .5), (x + 1, y - 2 + b * .5), (x + 1, y + 6), (x - 1, y + 6)], BEARD, spec=False, cast=1)
        cy_ = y - 2 + bl; csq = .5 * squash(lambda q: hover(q - .08, i * .23), t)
        tcm, _ = shaded_sphere(L, x, cy_, r + csq, r * .7 - csq * .6, EMBER, clip=YY <= cy_ + 1, cast=1)
        # pass 6: each little toadstool gets its warts (cream speckle, band-matched) and a 1px wax glint
        cxr, cyr = round(x), round(cy_)
        wart = np.zeros((S, S), bool)
        for qx, qy in ((-r * .45, -r * .2), (r * .5, -r * .35), (0, -r * .55))[:2 if r < 4 else 3]:
            if 0 <= cyr + round(qy) < S and 0 <= cxr + round(qx) < S: wart[cyr + round(qy), cxr + round(qx)] = True
        overlay(L, wart & tcm, EMBER, BEARD, -1)
        stools |= stm | tcm; tcaps.append((tcm, stm))
    # body: ball that fills on the inhale (taller + a touch narrower) and settles wide on the exhale
    bcx, bry, brx = 50 + bx * .5, 13 + br * 1.2, 13 + (1 - br) * .5
    bm, bn = shaded_sphere(L, bcx, 77 - bry + 13 - .5, brx, bry, MOSS, cast=0)
    bcy = 77 - bry + 13 - .5
    U, V = lc(bcx, 77); grain(L, bm & p_weave(U, V) & (edge_dist(bm, 2) > 1), MOSS)     # pass 6: woollen twill, anchored at the seat
    belt = bm & (YY >= bcy + 2) & (YY <= bcy + 4)
    shade_field(L, belt, *bn, GOLD)
    shaded_sphere(L, bcx, bcy + 3, 3, 2, GOLD, cast=1)
    # held glowing spore (emissive): swells on the exhale - the sage breathes into it
    pulse = sm(1 - br) * .8 + .2 * (1 + wave(t, 4)) / 2
    sr = 3.4 + 1.6 * pulse; oy = 84 + hyl2 * .4
    mid.ell(50, oy + 2, sr + 3, sr + 3, SEA[2]); L.emitting = True; L.ell(50, oy, sr, sr, SEA[0]); L.ell(50, oy, sr - 1.5, sr - 1.5, CREAM); L.emitting = False
    lighten(L, mask_ell(50, oy - 4, 9, 4) & bm & ~mask_ell(50, oy, sr, sr))      # spore light on the belly
    # pass 4: stubby sleeve arms come round the belly and two 4-finger hands cup the spore from below
    handm = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        hxp, hyp = 50 + sgn * (sr * .7 + 3), oy + sr * .75 + 2.6 + .6 * h2(t, 1, .25 * sgn + .4)
        slv = shaded_tube(L, [(bcx + sgn * 12, bcy - 3, 3.4), (bcx + sgn * 14.5, bcy + 4, 3.2), (hxp + sgn * 5, hyp + 1, 2.8)], MOSS, cast=2)[0]
        ink_ring(L, slv & (YY > bcy - 1)); handm |= slv
        handm |= hand(L, hxp, hyp, SKB, -math.pi / 2 + sgn * .15, n=3, spread=.9, ln=4.6, curl=-sgn * .45, thumb=sgn * 1.5, palm=(3.4, 3), w=1.)[0]
    # face (squash/stretch from the nod curve): bigger, 3/4 turned toward the light, gnome ears, bushy spore-white
    # brows that lift on the inhale, warm lit nose, clumpy moustache; the mouth 'ooh's as it blows into the spore
    fcx = 50 + bx; fcy = 53 + hy; frx = 11 + .7 * sq
    for sgn in (-1, 1): round_ear(L, fcx + sgn * 10.5 - .8, fcy + 1, sgn, SKB, 2.6, 3.8)
    facem, _ = shaded_sphere(L, fcx, fcy, frx, 9 - .7 * sq, SKB, cast=2)
    el = lid(t, [(.6, .035, .03, .09), (.16, .03, .0, .05)])
    ed = dart(t, [(0, 0, 1), (.2, 1, 1), (.4, -1, 1), (.66, 0, 0), (.82, 1, 0)])
    ea, eb = eye_pair(L, fcx, fcy - 1, 5.4, SKB[1], rx=frx, lx=ed[0], ly=ed[1], lid=max(el, .3 * (1 - br)))
    for sgn, ex in ((-1, ea), (1, eb)):
        brow(L, ex + sgn * .5, fcy - 5, sgn, BEARD[2], tilt=-1, lift=round(br * 1.2), w=5, thick=2, lit=CREAM)
        L.px(ex + sgn * 3, fcy - 4 - round(br * 1.2) + 1, BEARD[2])                     # droopy outer tuft
    cheeks(L, ea - 3, eb + 2, fcy + 3)
    # beard: clumps; tip lags the chin (follow-through) and swings late
    bw = (hyl2 - hy) * 1.3 + .8 * h2(t - .15, 1, .2)
    bsw = (bxl - bx) * 2
    nx_ = tx(fcx, frx, 1.4)
    beardm = beard_clumps(L, nx_ + .5, fcy + 6, 8, 12 + bw, BEARD, n=5, sway=bsw, drag=bw * .3, t=t, cast=2)
    blow = pulse > .55
    mouth(L, nx_ + .5, fcy + 6.5, 'o' if blow else 'smile', SKB)
    beardm |= mustache(L, nx_ + .3, fcy + 5, BEARD, w=5.5, droop=2.2 - (1 if blow else 0), curl=.4)
    nosem = nose(L, nx_, fcy + 2.6, 3, NOSEB)
    # quirk: a tiny pink flower is braided into the beard tip; it nods late, after the beard
    stx_, sty_ = round(nx_ + .5 + bsw * 1.1 + .7 * h2(t - .2, 1, .3)), round(fcy + 16 + bw * 1.1)
    for ddx, ddy in ((-1, 0), (1, 0), (0, -1), (0, 1)): L.px(stx_ + ddx, sty_ + ddy, PETAL[1] if ddx + ddy < 0 else PETAL[2])
    L.px(stx_, sty_, GOLD[0]); L.px(stx_ - 1, sty_ - 1, PETAL[0]); L.px(stx_ + 2, sty_ + 1, MOSS[1])
    # cap: lags the head (drag), squashes when it lands and stretches when it lifts
    cy0 = hyl
    dv = (hyl - hy)
    p = 1 + .035 * dv; pv = 1 - .05 * dv
    gm, _ = shaded_sphere(L, fcx, 40 + cy0, 27 * p, 4, BEARD, lift=.85, spec=False, rim=False)
    darken(L, mask_lines([(fcx, 37 + cy0, fcx + 27 * p * math.cos(a), 40 + cy0 + 4 * math.sin(a)) for a in np.linspace(.15, math.pi - .15, 9)]) & gm & (YY > 39 + cy0))
    darken(L, mask_ell(fcx, 45 + cy0, 9, 1.5), only=SKB)
    ccx, ccy = fcx + (bxl - bx) * .8, 30 + cy0 + 19 * (1 - pv)
    cm = (mask_ell(ccx, ccy, 31 * p, 19 * pv) & (YY <= 36 + cy0 + 3 * np.sqrt(np.clip(1 - ((XX - ccx) / (31 * p)) ** 2, 0, 1))))
    cn = sphere_n(ccx, ccy, 31 * p, 19 * pv)
    spots = np.zeros((S, S), bool)
    for i, (x, y, r) in enumerate([(24, 28, 4), (76, 27, 5), (33, 15, 3), (66, 15, 4), (82, 33, 2)]):
        x, y = ccx + (x - 50) * p, ccy + (y - 30) * pv
        uu, vv = (x - ccx) / (31 * p), (y - ccy) / (19 * pv)
        fx, fy = max(.45, math.sqrt(max(0, 1 - uu * uu))), max(.55, math.sqrt(max(0, 1 - vv * vv)))
        spots |= mask_ell(x, y, (r + .9 * h2(t, 1, i * .2)) * fx, (r * .7 + .5) * fy)
    shade_field(L, cm, *cn, EMBER, cast=2)
    shade_field(L, cm & spots, *cn, BEARD, spec=False, off=np.where(spots, -1, 0))
    # pass 6 toadstool skin: fine warts between the big spots (cream, band-matched), pores in the lit red, and a waxy
    # rim sheen: a broken 1px highlight riding just inside the upper-left edge, plus a small detached glint
    U, V = lc(ccx, ccy); skin = cm & ~dilate(spots, 1) & ~mask_ell(ccx, ccy - 6 * pv, 10, 8); ed_ = edge_dist(cm, 4)
    overlay(L, skin & (hsh(U, V, 31) < .05) & ((U + V) % 2 == 0) & (ed_ > 2), EMBER, BEARD, -1)
    grain(L, skin & (hsh(U, V, 37) < .05) & ((U + V) % 2 == 1) & (ed_ > 2), EMBER, dark=(0, 1), light=())
    sheen = skin & (ed_ == 3) & (cn[0] < -.25) & (cn[1] < -.2) & (U % 11 != 0)
    grain(L, sheen, EMBER, dark=(), light=(1, 2, 3))
    grain(L, skin & mask_ell(ccx + 17, ccy - 9, 1.2, .6), EMBER, dark=(), light=(1, 2))
    # third eye in a carved socket: a slow, heavy eldritch lid and its own saccades
    tex, tey = ccx, ccy - 6 * pv
    o = 1 - lid(t, [(.36, .09, .1, .22)])
    tl = dart(t, [(0, 0, 0), (.12, 2, 0), (.26, -2, 0), (.7, 2, 0), (.84, 0, 0)])[0]
    shaded_sphere(L, tex, tey, 8, 6, EMBER, concave=True, spec=False, rim=False)
    if o > .2:
        L.emitting = True; L.ell(tex, tey, 7, 5 * o + 1, CREAM); L.ell(tex + tl, tey, 3, 3 * o + .5, GOLD[1]); L.ell(tex + tl, tey, 1, 1, INK); L.px(tex - 2, tey - 2, CREAM)
        darken(L, mask_ell(tex + 1, tey + 1.5, 7, 5 * o + 1) & ~mask_ell(tex, tey - .5, 7, 5 * o + 1) & np.all(L.arr()[..., :3] == CREAM, -1))
        L.emitting = False
        if o < .85: L.line(tex - 6, round(tey - 5 * o), tex + 6, round(tey - 5 * o), INK)     # lid edge while it opens
    else: L.line(tex - 7, tey, tex + 7, tey, INK)
    # ---- light rig: key UL + cyan spore-orb light from below + gold third-eye light + teal moon rim ----
    capm = cm | gm; head = facem | nosem | beardm
    self_shadow(L, capm, head | bm, near=2, far=4, deep=1)            # cap shadow over face/beard
    self_shadow(L, beardm, bm, near=2, far=3)                          # beard on the belly
    self_shadow(L, bm | handm | head, moundm & ~stools, near=2, far=5) # sage onto the mound
    for tcm, stm in tcaps: self_shadow(L, tcm, stm, near=2, far=2, deep=1)
    point_light(L, 50, oy, SEA[0], 21 + 6 * pulse, h=5, k=(.5, .26), wrap=.15)
    if o > .25: point_light(L, tex, tey, GOLD[1], 6 + 9 * o, h=3, mask=cm, k=(.45, .22))
    rim_light(L, SEA[1], k=.7, k2=.35)
    halo = [(disc(50, oy, sr + 4 + 2 * pulse) & ~moundm, SEA[0], .35), (disc(tex, tey, 12 * o) & ~capm, GOLD[1], .3)]
    return scene_front(compose_lit(B, mid, L, halos=halo, mid_glow=(MOSS[0], .3, .14)), t, TH2)

# ====================== 3. THE HOLLOW ELDER ======================
GLYPHS = ['10101,01110,11111,01110,10101', '11100,00100,11111,00100,00111', '01110,10001,10101,10001,01110', '10001,01010,00100,01010,10001', '11110,10001,11110,10000,10000', '00100,01110,00100,01110,00100']
def m3_fy(t):
    """old-tree breath: the face lifts slowly on the inhale and creaks down (eased holds) + a slow sway."""
    return -1.5 * breath(t, .1, rise=.42, hold=.14, fall=.34) + .4 * h2(t, 1, .6)
def m3(t):
    B = scene_bg(t, TH3)
    motes(B, t, 16, (hx('#6e2038'), hx('#8f4a1f'), hx('#d98322')), seed=5, mode='orbit', r=2.)          # far plane
    mid, L = Layer(), Layer()
    # ---- pass 3 motion rig ----
    br = breath(t, .1, rise=.42, hold=.14, fall=.34)
    fy, fyl, fyl2 = m3_fy(t), m3_fy(t - .08), m3_fy(t - .17)
    lean, leanl = .9 * h2(t, 1, .15), .9 * h2(t - .12, 1, .15)          # crown leans a little, trunk base stays rooted
    fx = 50 + lean
    runes = []
    for i in range(8):   # runes orbit half a turn per loop; glyph/visibility keyed so slot i == slot i+4 (seamless)
        a = TAU * (t / 2 + i / 8)
        gx, gy = 50 + 43 * math.cos(a), 50 + 42 * math.sin(a) + 1.5 * h2(t, 2, i * .25)
        if 2 < gx < 96 and 2 < gy < 96 and (i + int(t * 8)) % 4:
            runes.append((gx, gy))
            g = GLYPHS[(0, 4, 2, 5)[i % 4]].split(',')
            for yy, row in enumerate(g):
                for xx, ch in enumerate(row):
                    if ch == '1': mid.px(gx - 2 + xx, gy - 2 + yy, GOLD[0] if (i + int(t * 6)) % 2 else CREAM)
    # roots
    rootm = np.zeros((S, S), bool)
    for i, (x, a) in enumerate([(30, -1.3), (38, -.8), (62, .8), (70, 1.3)]):
        rootm |= tentacle(L, x, 88, a, 20, t, i * .25, WOOD, 3, None, 4, 1, cast=1, rings=6, moss=((.28, .52),) if i % 2 == 0 else ((.5, .78),))
    # trunk: cylinder with planar bark ridges; the shoulders swell with the breath, the base stays planted
    sw_ = br * 1.2
    trunk = [(32, 88), (36 - sw_ + lean * .5, 40 + fy * .6), (44 + lean, 32 + fy), (56 + lean, 32 + fy), (64 + sw_ + lean * .5, 40 + fy * .6), (68, 88)]
    tm, tn = shaded_cylinder(L, trunk, BARK, folds=5, fold_amp=.3, cast=0)
    grooves = mask_lines([(x + lean * (86 - y) / 50, y + fy * (86 - y) / 50, x + lean * (86 - y) / 50, y + 3 + fy * (86 - y) / 50)
                          for x in (36, 41, 58, 62, 65) for y in range(46 + x % 5, 86, 6)])
    darken(L, grooves & tm)
    # pass 6 bark, in trunk space (Ux, Vy lean and breathe with the trunk; the base stays planted):
    #   broken vertical grain streaks, forked cracks with a lit right wall, ring-barked knots, moss creeping up the base
    Ux = (XX - np.round(lean * (86 - YY) / 50)).astype(np.int64); Vy = (YY - np.round(fy * (86 - YY) / 50)).astype(np.int64)
    cph = (hsh(Ux, 0 * Vy, 41) * 9).astype(np.int64); tin = edge_dist(tm, 2) > 1
    streak = (hsh(Ux, (Vy + cph) // 9, 43) < .5) & ((Vy + cph) % 9 < 5) & (Ux % 2 == 0)
    grain(L, tm & tin & streak, BARK, dark=(1, 2, 3), light=(4,))
    def tp(x, y): return (x + lean * (86 - y) / 50, y + fy * (86 - y) / 50)
    crk = []
    for pl in ([(37, 55), (36, 61), (38, 66), (37, 73), (38, 78)], [(38, 66), (40, 70)], [(64, 57), (63, 63), (65, 69), (64, 77), (65, 82)],
               [(63, 63), (61, 67)], [(45, 78), (46, 84)], [(54, 80), (53, 85)]):
        for (xa, ya), (xb, yb) in zip(pl, pl[1:]): crk.append(tp(xa, ya) + tp(xb, yb))
    crm = mask_lines(crk) & tm
    grain(L, shift(crm, 1, 0) & tm & ~crm, BARK, dark=(), light=(2, 3, 4)); darken(L, crm, 2)
    kx, ky2 = tp(39, 79); kn = mask_ell(kx, ky2, 2.2, 2.6)                                # small ring-barked knot, lit pith
    darken(L, kn & ~mask_ell(kx, ky2, 1.1, 1.5) & tm); lighten(L, mask_ell(kx, ky2, .4, .9) & tm)
    mossy = tm & (hsh(Ux // 2, Vy // 2, 47) < np.clip((Vy - 70) / 22, 0, .8)) & (hsh(Ux, Vy, 49) < .85)
    overlay(L, mossy, BARK, MOSS, 1); lighten(L, mossy & ~shift(mossy, 0, 1) & (Ux % 2 == 0))
    darken(L, tm & (YY >= 86))                                    # AO where trunk meets the ground
    # snapped branch stub on the right flank: bark tube, pale end grain facing out with a growth ring + pith
    stub = shaded_tube(L, [(66, 77, 2.3), (71.5, 74, 2.1)], BARK, cast=1)[0]
    endg = mask_ell(72.4, 73.4, 1.4, 2.2)
    L.ell(72.4, 73.4, 1.4, 2.2, KNOB[0]); L.px(72, 73, KNOB[2]); L.px(73, 75, KNOB[1]); L.px(72, 75, KNOB[1])
    ink_ring(L, (stub | endg) & ~tm)
    ky = 70 + fy * .3
    shaded_sphere(L, 60 + lean * .3, ky, 4, 6, WOOD, concave=True, spec=False, rim=False)   # knot hole
    shaded_sphere(L, 60 + lean * .3, ky + 1, 2, 4, MOSS, concave=True, spec=False, rim=False)
    darken(L, mask_ell(60 + lean * .3, ky, 6, 8) & ~mask_ell(60 + lean * .3, ky, 5, 7) & tm & (Vy % 4 != 0))     # pass 6: bark swirls round the knot hole
    # face bulge, brow ridge (casts onto the eyes), nose (nose trails the face a hair: soft wood)
    facem, _ = shaded_sphere(L, fx, 46 + fy, 15, 11, WOOD, cast=2)
    # pass 6: the face is carved wood - grain lines wrap its lower cheeks, following the bulge
    U, V = lc(fx, 46 + fy); wr_ = []
    for a0, a1, rr_ in ((1.95, 2.8, .82), (.4, 1.15, .82), (2.2, 2.7, .62), (.5, .95, .62)):
        an_ = np.linspace(a0, a1, 7)
        wr_ += [(fx + 15 * rr_ * math.cos(p0), 46 + fy + 11 * rr_ * math.sin(p0), fx + 15 * rr_ * math.cos(p1), 46 + fy + 11 * rr_ * math.sin(p1)) for p0, p1 in zip(an_, an_[1:])]
    grain(L, mask_lines(wr_) & facem & (U % 6 != 0), WOOD, dark=(0, 1, 2), light=(3, 4))
    browm, _ = shaded_sphere(L, fx, 37 + fy - br * .5, 14, 3, WOOD, cast=2)
    fc = tx(fx, 15, .9)                                             # pass 4: 3/4 turn toward the key light
    nosem, _ = shaded_sphere(L, fc - 1 + (leanl - lean) * .6, 51 + fyl, 4, 5, KNOB, cast=3)
    darken(L, nosem & ~shift(nosem, 0, -1)); L.px(fc - 3, 55 + fyl, WOOD[3]); L.px(fc + 1, 55 + fyl, WOOD[3])
    # three glowing eyes in carved sockets: slow heavy lids (the brow eye lags the pair - eldritch), shared saccades
    glow = .5 + .5 * h2(t, 2)
    ed = dart(t, [(0, 0, 0), (.18, 1, 0), (.46, -1, 0), (.78, 0, 0)])
    ed3 = dart(t - .05, [(0, 0, 0), (.18, 1, 0), (.46, -1, 0), (.78, 0, 0)])
    eyes = ((fc - 8, 43 + fy), (fc + 9.6, 43 + fy), (fc + .6, 36 + fy - br * .5))
    for j, (ex, ey) in enumerate(eyes):
        ex, ey = round(ex), round(ey)
        lv = lid(t, [(.56 + (.06 if j == 2 else 0), .09, .07, .2)])
        shaded_sphere(L, ex, ey, 4, 3, WOOD, concave=True, spec=False, rim=False)
        if lv > .8:
            L.line(ex - 3, ey, ex + 3, ey, INK); continue
        L.emitting = True; L.ell(ex, ey, 3, 2, GOLD[1] if glow > .5 else GOLD[0])
        dx_ = (ed3 if j == 2 else ed)[0]
        L.px(ex + dx_, ey, INK)
        if j < 2: L.px(ex + dx_, ey + 1, INK)
        L.emitting = False
        if lv > .25:   # bark eyelid slides down over the glow, ink lash edge
            rows = 1 if lv < .6 else 2
            L.rect(ex - 2, ey - 2, ex + 2, ey - 2 + rows - 1, WOOD[2]); L.line(ex - 3, ey - 2 + rows, ex + 3, ey - 2 + rows, INK)
    # mossy brows: clumps of moss on the brow ridge, they lift on the inhale and knit (inner ends drop) as the lids close
    for j, sgn in ((0, -1), (1, 1)):
        ex, ey = eyes[j]; lv = lid(t, [(.56, .09, .07, .2)]); up = br * 1.4; knit = lv * 1.6
        bm_ = shaded_tube(L, [(ex + sgn * 5, ey - 4 - up * .6, 1.2), (ex + sgn * 1, ey - 5.6 - up, 1.7), (ex - sgn * 4, ey - 4.4 - up + knit, 1.2)], MOSS, cast=2)[0]
        L.px(ex + sgn * 6, ey - 3 - round(up * .6), MOSS[2])
    for sgn in (-1, 1): cheeks(L, fc + sgn * 11 - .5, fc + sgn * 11 - .5, 50 + fy, PETAL[2])
    # acorn-cap hat: dome with carved scale pattern riding the form; lags the head (drag) and settles late
    hdy = fyl + (fyl - fy) * .6 - 1; hcx = 50 + leanl
    hm = mask_ell(hcx, 28 + hdy, 19, 8); hn = sphere_n(hcx, 28 + hdy, 19, 8)
    pat = np.zeros((S, S), int)
    for yy in range(21, 34, 2):
        for xx in range(34 + (yy // 2) % 2, 67, 2):
            px_, py_ = round(xx + leanl), round(yy + hdy)
            if 0 <= px_ < S and 0 <= py_ < S and abs(xx - 50) < 17 - abs(yy - 27) * .6: pat[py_, px_] = 1
    shade_field(L, hm, *hn, WOOD, off=pat, cast=2)
    darken(L, hm & (YY >= 34 + hdy))
    # pass 6: a moss cushion has settled on the far shoulder of the acorn cap (band-matched, lit top fringe)
    U, V = lc(hcx, 28 + hdy); cush = hm & mask_ell(hcx + 10, 24.5 + hdy, 5, 2.4) & (hsh(U, V, 53) < .82)
    overlay(L, cush, WOOD, MOSS); lighten(L, cush & ~shift(cush, 0, 1) & (U % 2 == 0))
    self_shadow(L, hm, facem | browm | tm, near=2, far=4, deep=1)   # acorn cap over the brow and trunk
    sty = fyl2 + (fyl2 - fy) * .5; stx = 50 + leanl + (leanl - lean) * 1.5
    shaded_cylinder(L, [(stx - 2, 12 + sty), (stx + 2, 12 + sty), (stx + 2, 22 + hdy), (stx - 2, 22 + hdy)], WOOD, cast=1)
    darken(L, mask_lines([(stx - 2, 13 + sty, stx + 2, 13 + sty)]))
    L.line(stx - 2, 12 + sty, stx + 2, 12 + sty, KNOB[0]); L.px(stx, 12 + sty, KNOB[2])     # pass 6: sawn stem = paler end grain + pith
    # moss tuft on the stem: the last thing in the chain, swings furthest and latest
    shaded_sphere(L, stx + 5 + 3 * h2(t - .2, 1, .1), 11 + sty + .8 * h2(t - .25, 2), 3, 2, MOSS, cast=1)
    # root-tentacle beard (tips trail the roots: see tentacle); roots ride the chin
    for i, (x, a, w) in enumerate([(40, -.35, 3), (45, -.1, 4), (50, .05, 4), (55, .15, 4), (60, .4, 3)]):
        tentacle(L, x + lean, 63 + fy, a, 21 + (i % 2) * 6, t, i * .21, WOOD, w, MOSS[0] if i % 2 else GOLD[0], 9, 1, cast=2)
    # mouth: a carved hollow that hums open on the exhale; a firefly lives inside (quirk) and glows when it opens
    my = 58 + fyl; mxx = fc - .5; op = sm(1 - br) * .85 + .15 * (1 + wave(t, 2, .2)) / 2
    shaded_sphere(L, mxx, my, 5, 1.2 + 1.8 * op, BARK, concave=True, spec=False, rim=False)
    L.ell(mxx, my + .4, 3.4, max(.5, 1.6 * op - .2), INK)
    lighten(L, mask_lines([(mxx - 4, my + 2 + 2 * op, mxx + 4, my + 2 + 2 * op)]) & facem, only=WOOD)      # lit lower lip
    if op > .45:
        L.emitting = True; L.px(mxx + round(1.5 * wave(t, 3)), my + 1, GOLD[0]); L.emitting = False
    # pass 4: twig arms with 3-finger hands. Left palm-up carries a snail (quirk); right hand grips a glowing acorn.
    armm = np.zeros((S, S), bool); acorn = None
    for sgn in (-1, 1):
        sway = 1.4 * h2(t - .1, 1, .3 + .2 * sgn) + (leanl - lean) * 1.2
        ax, ay = 50 + sgn * 31 + leanl * .6, (56 if sgn < 0 else 60) + fyl * .6 + sway
        ab = shaded_tube(L, [(50 + sgn * 15 + lean * .5, 64 + fy * .4, 2.4), (50 + sgn * 24, 64 + fyl * .5 + sway * .4, 1.8), (ax + sgn * 2.5, ay + 2, 1.5)], WOOD, cast=2)[0]
        L.px(50 + sgn * 25, 62 + fyl * .5 + sway * .4, MOSS[1])                                   # a moss bud on the elbow
        armm |= ab
        if sgn > 0:
            armm |= hand(L, ax, ay, KNOB, -math.pi / 2 + .3, n=3, spread=1.5, ln=4.4, curl=-.35, thumb=-1.7, w=.7, palm=(2.6, 2.4))[0]
            acorn = (ax + 1, ay - 6.5 + .6 * h2(t - .15, 2, .1))
            L.emitting = True; L.ell(acorn[0], acorn[1] + 1, 2.6, 2.8, GOLD[1]); L.ell(acorn[0] - .6, acorn[1] + .6, 1.2, 1.4, GOLD[0])
            L.px(acorn[0] - 1, acorn[1], CREAM); L.px(acorn[0], acorn[1] + 4, GOLD[2]); L.emitting = False
            cap_ = shaded_sphere(L, acorn[0], acorn[1] - 1.5, 3.2, 1.6, BARK, spec=False, cast=1)[0]
            L.px(acorn[0] + 1, acorn[1] - 4, BARK[2]); L.px(acorn[0] + 1, acorn[1] - 5, BARK[3])
            armm |= cap_ | mask_ell(acorn[0], acorn[1] + 1, 2.6, 2.8) | mask_lines([(acorn[0] + 1, acorn[1] - 5, acorn[0] + 1, acorn[1] - 4)])
        else:
            armm |= hand(L, ax, ay, KNOB, -math.pi / 2 - .5, n=3, spread=1.3, ln=4.2, curl=.25, thumb=1.8, w=.7, palm=(2.6, 2.4))[0]
            snx, sny = round(ax), round(ay - 5)
            sb = SKMINT; stretch = round(1 * tri(t * 2))                          # the snail inches forward and back
            L.line(snx - 4 - stretch, sny + 2, snx + 3, sny + 2, sb[2]); L.line(snx - 4 - stretch, sny + 1, snx - 1, sny + 1, sb[1])
            L.px(snx - 4 - stretch, sny, sb[1]); L.px(snx - 5 - stretch, sny - 1, sb[1]); L.px(snx - 5 - stretch, sny - 2, INK)
            L.px(snx - 3 - stretch, sny - 1, sb[1]); L.px(snx - 3 - stretch, sny - 2, INK)
            shaded_sphere(L, snx + 1, sny - 1, 3, 2.8, PETAL, cast=1)                            # shell
            for qx, qy in ((1, -1), (2, 0), (1, 1), (0, 0), (0, -1), (1, -3), (3, -1)):
                L.px(snx + qx, sny + qy - 1, PETAL[3])                                      # spiral
            L.px(snx, sny - 3, CREAM)
            armm |= solid(L) & (np.abs(XX - snx) <= 6) & (np.abs(YY - sny) <= 4) & (XX < 30)
    ink_ring(L, armm & (np.abs(XX - 50) > 20))
    for i in range(6):   # near plane: rising sparks at two speeds
        kk = 2 if i % 3 == 0 else 1
        mid.spark(10 + (i * 17 + t * 80) % 80, 100 - ((t * kk + i / 6) * 100) % 100, MOSS[0] if i % 2 else GOLD[0])
    # ---- light rig: key UL + gold eye-glow inside the sockets + orbiting rune lights + ember moon rim ----
    self_shadow(L, browm, facem, near=1, far=2, deep=1)
    self_shadow(L, nosem, facem, near=2, far=3)
    self_shadow(L, facem | browm, tm & ~facem, near=2, far=3, deep=1)
    for j, (ex, ey) in enumerate(eyes):                              # eyes breathe with `glow`, dim under the lid
        lv = lid(t, [(.56 + (.06 if j == 2 else 0), .09, .07, .2)])
        point_light(L, ex, ey, GOLD[1], (6 + 3 * glow) * (1 - .7 * lv), h=2, k=(.45, .22), cut=(.4, .15), mask=facem | browm)
    for gx, gy in runes:                                             # runes sweep light over the bark as they orbit
        point_light(L, gx, gy, GOLD[1], 15, h=3, k=(.42, .2), cut=(.4, .16))
    rim_light(L, hx('#ff9440'), k=.6, k2=.28)
    gm = mid.arr()[..., 3] > 0
    halo = [(dilate(gm, 1) & ~gm, GOLD[1], .4), (dilate(gm, 2) & ~dilate(gm, 1), GOLD[1], .18)]
    return scene_front(compose_lit(B, mid, L, halos=halo, grounds=[(54, 95, 36, 5)]), t, TH3)

# ====================== 4. THE LANTERN-FEY ======================
def m4_by(t):
    """fey hover: eased float (soft holds) + a small kick from every pair of wingbeats."""
    return .6 + 1.8 * hover(t, .05) - .5 * (1 - flap(t - .04, 4))
def m4(t):
    B = scene_bg(t, TH4)
    motes(B, t, 20, (hx('#2a2060'), hx('#1f3a6a'), hx('#3a86b0')), seed=7, mode='orbit', r=1.5)          # far plane
    mid, L = Layer(), Layer()
    # ---- pass 3 motion rig ----
    by, byl, byl2 = m4_by(t), m4_by(t - .08), m4_by(t - .16)
    sq = squash(m4_by, t, k=3.)
    br = breath(t, .3)
    bx, bxl, bxl2 = 1.0 * h2(t, 1, .7), 1.0 * h2(t - .09, 1, .7), 1.0 * h2(t - .18, 1, .7)
    hy = by - br * .8
    cx = 50 + bx
    # watching eyes in the dark: each opens/closes on a slow eased lid and darts on its own schedule
    for i, (x, y, s) in enumerate([(12, 14, 1), (86, 12, 1.2), (8, 52, .9), (92, 48, 1), (14, 86, 1.1), (86, 86, 1)]):
        o = 1 - lid(t, [(i * .17 + .05, .1, .12 + .02 * i, .24)])
        w, h = int(9 * s), max(1, int(5 * s * o))
        pdx = dart(t, [(fr(i * .13), -3, 0), (fr(i * .13 + .3), 3, 0), (fr(i * .13 + .62), 0, 0)])[0]
        if o > .08:
            mid.ell(x, y, w, h + 1, SEA[3]); mid.ell(x, y, w - 1, h, CREAM if o > .5 else SEA[0])
            mid.ell(x + pdx, y, 2, h, INK) if h > 1 else None
            mid.px(x - 2, y - 1, CREAM)
        else: mid.line(x - w, y, x + w, y, SEA[2])
    # lantern: hangs from the staff head and swings like a pendulum, lagging the body (follow-through)
    stx, sty = 72 + bxl * .8, 46 + byl                     # staff head (the hand carries the staff late)
    swing = 2.4 * h2(t - .14, 1, .7) + (bxl2 - bx) * 1.5
    lx, ly = 74 + bxl * .8 + swing, 52 + byl2
    for k in range(3):
        r = ((t * 1 + k / 3) % 1) * 30 + 6
        for a in range(0, 360, 7):
            mid.px(lx + r * math.cos(math.radians(a)), ly + r * math.sin(math.radians(a)), GOLD[0] if k % 2 else SEA[0])
    fA, fB = flap(t, 4), flap(t - .035, 4)                     # hind pair trails the fore pair
    fl, fl2 = .55 + .45 * fA, .55 + .45 * fB
    wm = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        wm |= wing(L, cx + sgn * 3, 50 + by, sgn, -.3 - .25 * (1 - fA), 40, 9, SEA, fl, True)
        wm |= wing(L, cx + sgn * 3, 54 + byl, sgn, .25 + .25 * (1 - fB), 32, 7, SEA, fl2, True)
    # cloak: flared cone with fold planes; shoulders breathe, hem drags behind the hover and the sway
    shw, shy = 8 + br * .8, 50 + hy - br * .4
    hemw, hemy, hcx = 16 + (byl2 - by) * 1.1, 92 + byl2 * .7, 50 + bxl2 * 1.3
    cm, cn = shaded_cone(L, [(cx - shw, shy), (cx + shw, shy), (hcx + hemw, hemy), (hcx - hemw, hemy)], DUSK, tilt=.2, folds=3, fold_amp=.5, cast=2)
    # pass 6 cloth: twill weave riding the cloak, a stitched seam down the left fold, the one gold dashed hem stitch
    U, V = lc(cx, shy); inner = edge_dist(cm, 2) > 1
    grain(L, cm & p_weave(U, V) & inner, DUSK, dark=(2,), light=(3,))
    grain(L, mask_lines([(cx - shw * .5, shy + 3, hcx - hemw * .52, hemy - 4)]) & cm & (V % 3 != 2), DUSK, dark=(0, 1, 2), light=(3, 4))
    overlay(L, cm & inner & (YY == round(hemy) - 2) & (lc(hcx, 0)[0] % 4 < 2), DUSK, GOLD)
    for i in range(7): L.px(38 + bxl + (i * 5) % 22, 62 + byl + (i * 9) % 26, CREAM if (i + int(t * 6)) % 3 else GOLD[0])
    bly = 66 + (by + byl) / 2
    bm = mask_poly([(cx - 11, bly), (cx + 11, bly), (cx + 11, bly + 1), (cx - 11, bly + 1)]) & cm
    shade_field(L, bm, *cone_n(bm), GOLD, cast=1)
    # staff + lantern (metal caps are cylinders, glass is lit from inside)
    stfm, _, stfs = shaded_tube(L, [(66 + bxl2 * .5, 94 + byl2 * .5, .9), (stx, sty, .9)], WOOD, cast=1)
    darken(L, stfm & (np.floor(stfs * 52) % 9 == 4))                                     # pass 6: growth nodes down the staff
    shaded_cylinder(L, [(stx - 2, sty - 2), (stx + 6, sty - 2), (stx + 6, sty), (stx - 2, sty)], STONE, cast=1)
    L.line(stx + 2, sty + 1, lx, ly - 4, STONE[3])                                       # hanger wire
    lcap = shaded_cylinder(L, [(lx - 4, ly + 4), (lx + 4, ly + 4), (lx + 4, ly + 6), (lx - 4, ly + 6)], STONE, cast=1)[0]
    glm, _ = shaded_cylinder(L, [(lx - 4, ly - 2), (lx + 4, ly - 2), (lx + 4, ly + 4), (lx - 4, ly + 4)], SEA)
    # pass 6 glass lantern: stone corner posts + a little roof frame the glass; the lit glass is cut into facets
    # (bright front pane, cool facet edge, warmer side pane); a hard glint star on the corner pulses with the flame
    lxi, lyi = round(lx), round(ly); flk = wave(t, 2) * .5 + wave(t, 4, .3) * .5
    overlay(L, glm & ((XX == lxi - 4) | (XX == lxi + 4)), SEA, IRON, 1); overlay(L, lcap, STONE, IRON)
    lroof = shaded_cone(L, [(lx - 4, ly - 3), (lx + 4, ly - 3), (lx + 1, ly - 5), (lx - 1, ly - 5)], IRON, tilt=-.3, cast=1)[0]
    darken(L, mask_lines([(lx - 3, ly + 5, lx - 3, ly + 5), (lx + 3, ly + 5, lx + 3, ly + 5)]))      # rivets on the base cap
    L.emitting = True; L.rect(lx - 3, ly, lx + 3, ly + 3, CREAM)
    L.rect(lx + 2, ly, lx + 3, ly + 3, GOLD[0]); L.line(lx + 2, ly - 1, lx + 2, ly + 3, SEA[1]); L.line(lx - 3, ly + 3, lx + 1, ly + 3, GOLD[0])
    L.px(lx - 2, ly - 2, CREAM); L.px(lx - 3, ly - 1, CREAM)                             # diagonal reflection on the top pane
    fxx = lx + round(wave(t, 2) - swing * .3); L.poly([(fxx, ly), (fxx + 2, ly + 2), (fxx - 2, ly + 2)], GOLD[1]); L.px(fxx, ly + 1, GOLD[0])
    L.px(lx - 3, ly, SEA[0])
    if flk > .15: L.px(lxi - 3, lyi - 2, CREAM); L.px(lxi - 4, lyi - 1, CREAM); L.px(lxi - 2, lyi - 1, CREAM); L.px(lxi - 3, lyi, CREAM)   # glint star
    L.emitting = False
    ink_ring(L, glm | lcap | lroof)                                                     # the lantern hangs in front of the lit wing: selout
    # caustics: the faceted glass throws two hard little arcs of light onto the cloak; they swap with the flame flicker
    ca = ((-8, 4), (-9, 5), (-9, 6), (-8, 7)) if flk > 0 else ((-10, 6), (-11, 7), (-11, 8), (-7, 3), (-8, 2))
    cau = np.zeros((S, S), bool)
    for qx, qy in ca:
        if 0 <= lyi + qy < S and 0 <= lxi + qx < S: cau[lyi + qy, lxi + qx] = True
    grain(L, cau & cm, DUSK, dark=(), light=(1, 2, 3, 4)); grain(L, cau & cm, DUSK, dark=(), light=(2, 3, 4))
    # hood + antlers (rigid with the head); the hood's floppy tip lags and bounces
    sw = 2 * h2(t - .12, 1, .4) + (bxl2 - bx) * 2.2
    dv = (byl2 - hy) * 1.2
    for sgn in (-1, 1):
        shaded_tube(L, [(cx + sgn * 6, 26 + hy, 1), (cx + sgn * 14, 14 + hy, .9), (cx + sgn * 16, 6 + hy, .7)], WOOD, cast=1)
        shaded_tube(L, [(cx + sgn * 11, 19 + hy, .8), (cx + sgn * 19, 18 + hy, .7)], WOOD, cast=1)
        L.px(cx + sgn * 19, 17 + hy, GOLD[0] if int(t * 4) % 2 else CREAM); L.px(cx + sgn * 16, 5 + hy, GOLD[0] if int(t * 4) % 2 == 0 else CREAM)
    hoodm, _ = shaded_cone(L, [(cx - 12, 38 + hy), (cx + 12, 38 + hy), (cx + 10, 27 + hy), (cx + sw * .5, 14 + hy + dv * .3), (cx - 10, 27 + hy)], DUSK, tilt=-.1, cast=1)
    tipx, tipy = cx + 16 + sw * 2, 20 + hy + sw * .5 + dv
    hoodm |= shaded_cone(L, [(cx + sw * .5, 14 + hy + dv * .3), (cx + 8 + sw * 1.4, 12 + hy + dv * .6), (tipx, tipy), (cx + 8 + sw * 1.4, 17 + hy + dv * .6)], DUSK, tilt=.25, axis='h', cast=1)[0]
    # pass 6 felt hood: sparse flecks sheared with the floppy tip, stray fibres on the silhouette
    U = (XX - np.round(cx + sw * .5 * np.clip((38 + hy - YY) / 24, 0, 1))).astype(np.int64); V = lc(0, 38 + hy)[1]
    grain(L, hoodm & (hsh(U, V, 71) < .09) & ((U + V) % 2 == 0) & (edge_dist(hoodm, 2) > 1), DUSK)
    fuzz(L, [(cx - 12, 38 + hy), (cx + 12, 38 + hy), (cx + 10, 27 + hy), (cx + sw * .5, 14 + hy + dv * .3), (cx - 10, 27 + hy)], [(3, .35), (3, .7), (4, .55), (1, .5)], hoodm)
    L.px(tipx, tipy, GOLD[0])
    # face (pass 4): bigger chibi head, 3/4 turn toward the light, long fey ears poking out of the hood (the left
    # one twitches: quirk, + a gold earring), arched teal brows, freckles, a warm button nose and an impish fanged grin
    # that 'ooh's when the eyes slide to the lantern. Squash on the low turn of the hover, stretch when rising fast.
    frx, fry, fcy = 9.5 + .6 * sq, 8.5 - .6 * sq, 42 + hy
    tw = keys(t, [(0, 0.), (.3, 0.), (.33, 2.2), (.36, -.6), (.39, 1.6), (.43, 0.), (.9, 0.), (.92, 1.2), (.95, 0.), (1, 0.)])
    earm = np.zeros((S, S), bool)
    for sgn in (-1, 1):
        droop = -tw if sgn < 0 else .4 * h2(t - .1, 1, .2)
        earm |= pointy_ear(L, cx + sgn * 7.5, fcy + 1, sgn, 13 if sgn < 0 else 12, 6, SKMINT, w=2.6, droop=droop)
        L.px(cx + sgn * 9, fcy + 4, GOLD[0]); L.px(cx + sgn * 9, fcy + 5, GOLD[1])                 # earrings
    facem, _ = shaded_sphere(L, cx, fcy, frx, fry, SKMINT, cast=2)
    ink_ring(L, (facem | earm) & ~shift(hoodm, 0, 1))                 # mint head on mint wings: selout the head + ears
    darken(L, mask_ell(cx + 1, 34.5 + hy, 10, 1.8), only=SKMINT)
    el = lid(t, [(.8, .035, .03, .09), (.33, .03, .0, .05)])
    ed = dart(t, [(0, 2, 0), (.24, 2, 1), (.4, -1, 0), (.58, 0, 0), (.9, 2, 0)])          # keeps glancing at the lantern
    look = ed[1] == 1
    ea, eb = eye_pair(L, cx, fcy - 1, 4.6, SKMINT[1], rx=frx, lx=ed[0], ly=ed[1], iris=SEA[2], lid=el)
    for sgn, ex in ((-1, ea), (1, eb)): brow(L, ex, fcy - 5, sgn, SEA[3], tilt=0 if look else 1, lift=1 if look else 0, w=4)
    L.px(ea - 3, fcy + 3, PETAL[1]); L.px(ea - 2, fcy + 3, PETAL[1]); L.px(eb + 2, fcy + 3, PETAL[1]); L.px(eb + 3, fcy + 3, PETAL[1])
    for fx_, fy_ in ((ea - 2, fcy + 2), (ea - 1, fcy + 4), (eb + 3, fcy + 2), (eb + 2, fcy + 4)): L.px(fx_, fy_, SKMINT[3])   # freckles
    nosem = nose(L, tx(cx, frx, 1.6), fcy + 2.8, 1.9, NOSEM, cast=1)
    mshape = 'o' if look else ('grin' if .58 < fr(t) < .72 else 'fang')
    mouth(L, tx(cx, frx, 1.1) + .5, fcy + 5, mshape, SKMINT, tongue=PETAL[1])
    # hands: the right grips the staff (4 fingers wrap across it, thumb over the top), the left gives a little wave
    sbx, sby = 66 + bxl2 * .5, 94 + byl2 * .5; hyh = sty + 14
    gx = stx + (sbx - stx) * (hyh - sty) / (sby - sty)
    handm = np.zeros((S, S), bool)
    handm |= shaded_tube(L, [(cx + 7, shy + 3, 2.6), (cx + 11, shy + 9, 2.2), (gx + 3.5, hyh + 1, 2)], DUSK, cast=2)[0]
    handm |= hand(L, gx + 1.6, hyh, SKMINT, math.pi, n=4, spread=2.0, ln=3.6, curl=-.9, thumb=1.9, w=.75, palm=(2.6, 3))[0]
    wv = h2(t, 2, .15)
    wx, wy = cx - 17 + bxl * .4, 56 + byl
    handm |= shaded_tube(L, [(cx - 7, shy + 3, 2.6), (cx - 12, shy + 8, 2.2), (wx + 1.5, wy + 3, 1.9)], DUSK, cast=2)[0]
    handm |= hand(L, wx, wy, SKMINT, -math.pi / 2 - .25 + .35 * wv, n=4, spread=1.1, ln=4.2, curl=.1, thumb=-1.5, w=.75, palm=(2.6, 2.6))[0]
    for i in range(7):   # near plane: fast orbiting sparks
        a = TAU * (t + i / 7); mid.spark(50 + 42 * math.cos(a), 50 + 38 * math.sin(a), GOLD[0] if i % 2 else SEA[0])
    # ---- light rig: key UL + warm lantern (flickers with the flame, swings with the lantern) + cyan moon rim ----
    hoodtop = mask_poly([(cx - 14, 39 + hy), (cx + 14, 39 + hy), (cx + 10, 27 + hy), (cx + sw * .5, 14 + hy), (cx - 10, 27 + hy)])
    self_shadow(L, hoodtop & ~facem, facem | nosem, near=2, far=3, deep=1)   # hood lip over the brow
    self_shadow(L, facem | nosem | hoodm, cm, near=2, far=3)                 # head on the cloak
    self_shadow(L, cm | facem | hoodm, wm & ~cm, near=2, far=5)              # body onto the far wings
    flick = wave(t, 2) * .5 + wave(t, 4, .3) * .5                             # same clock as the flame wobble
    point_light(L, lx, ly + 1, hx('#ffb347'), 30 + 4 * flick, h=6, k=(.55, .3), cut=(.36, .1))
    point_light(L, lx, ly + 1, EMBER[0], 12 + 2 * flick, h=4, k=(.35, .0), cut=(.45, 9))
    rim_light(L, SEA[0], k=.55, k2=.28)
    lr = 7 + 1.5 * flick
    halo = [(disc(lx, ly + 1, lr), hx('#ffb347'), .62, 'mix'), (disc(lx, ly + 1, lr + 5) & ~disc(lx, ly + 1, lr), hx('#b5457a'), .45, 'mix')]
    return scene_front(compose_lit(B, mid, L, halos=halo, grounds=[(55, 93, 19 + 1.5 * by, 3)], mid_glow=(SEA[1], .25, .1)), t, TH4)

# ====================== 5. THE MANY-FACED POTTER ======================
STAGES = [dict(sk=SKA, ear=3, eyes=2, nose=3, beard=7, hat='cone', hc=EMBER),
          dict(sk=SKMINT, ear=11, eyes=2, nose=1.4, beard=0, hat='crown', hc=PETAL),
          dict(sk=DUSK, ear=6, eyes=4, nose=0, beard=0, hat='tent', hc=MOSS)]
def lerp(a, b, f): return a + (b - a) * f
# pass 3: every face change is acted: settle -> anticipation (squash down, hands pull in) -> stretch through the
# morph -> overshoot squash on landing -> damped wobble back to rest. Keys over one stage (1/3 loop); sq>1 = squash.
M5_SQ = [(0, 1.), (.12, 1.), (.3, 1.13), (.38, 1.11), (.58, .86), (.78, 1.07), (.88, .97), (.95, 1.01), (1, 1.)]
M5_DY = [(0, 0.), (.12, 0.), (.3, 1.6), (.38, 1.5), (.58, -2.6), (.78, .8), (.88, -.3), (1, 0.)]
M5_HX = [(0, 0.), (.14, 0.), (.32, -3.), (.4, -3.), (.56, 2.5), (.75, -.6), (.9, .2), (1, 0.)]
M5_BLINK = [(.168, .025, .035, .06), (.501, .025, .035, .06), (.834, .025, .035, .06)]   # blink hides each face swap
def m5_cy(t): return 44 + keys(t * 3, M5_DY) + .8 * h2(t, 3, .1)
def m5(t):
    B = scene_bg(t, TH5)
    motes(B, t, 14, (hx('#5a459e'), hx('#7d2c5e'), hx('#3a86b0')), seed=9, mode='orbit', r=2.)           # far plane
    mid, L = Layer(), Layer()
    u = t * 3; k = int(u) % 3; f = sm((u % 1 - .35) / .5)
    A, Bn = STAGES[k], STAGES[(k + 1) % 3]
    cur = Bn if f > .5 else A
    sk = cur['sk']
    sq = keys(u, M5_SQ); sq2 = 1 / sq
    ear, nsz, beard = lerp(A['ear'], Bn['ear'], f), lerp(A['nose'], Bn['nose'], f), lerp(A['beard'], Bn['beard'], f)
    cy, cyl, cyl2 = m5_cy(t), m5_cy(t - .03), m5_cy(t - .06)
    cx = 50
    br = breath(t * 3 % 1, .5, rise=.3, hold=.2, fall=.3)
    # wheel: cylinder side + up-facing disc top
    side = mask_ell(50, 90, 30, 7) | (mask_poly([(20, 87), (80, 87), (80, 90), (20, 90)]) & (np.abs(XX - 50) <= 30.4))
    shade_field(L, side, *cone_n(side, tilt=.15), STONE, spec=False)
    wtop, _ = shaded_sphere(L, 50, 87, 28, 5, STONE, flat=.35, lift=-.6, rim=False)
    for i in range(5):
        a = TAU * (t * 3 + i / 5); L.px(50 + 24 * math.cos(a), 87 + 4 * math.sin(a), STONE[2])
    # pass 6 wheel (deliberately animated: it is spinning). Throwing grooves are concentric so they stay put, but their
    # breaks, the wet slip smears and the notches on the rim all turn with the wheel, one turn per loop.
    wu, wv = (XX - 50) / 28.5, (YY - 87) / 5.5; wr = np.hypot(wu, wv); wa = np.arctan2(wv, wu); spin = TAU * t
    for r0, nb in ((.5, 3), (.8, 5)):
        ins = wr < r0; ringm = ins & ~(shift(ins, 1, 0) & shift(ins, -1, 0) & shift(ins, 0, 1) & shift(ins, 0, -1))
        grain(L, wtop & ringm & ((((wa - spin) * nb / TAU) % 1) < .7), STONE, dark=(0, 1, 2), light=(3, 4))
    for i, (da, rr_) in enumerate(((0., .66), (2.2, .64), (4.3, .68))):
        a = spin + da; overlay(L, wtop & mask_ell(50 + 28.5 * rr_ * math.cos(a), 87 + 5.5 * rr_ * math.sin(a), 2.2 + (i == 1), .7), STONE, SLIP)
    for i in range(10):
        a = spin + i * TAU / 10
        if math.sin(a) > .1: darken(L, side & ~wtop & (XX == round(50 + 30 * math.cos(a))) & (YY >= 88 + round(6 * math.sin(a))))
    # clay: squat base + thrown column that follows the head (the neck stretches and squashes with it)
    basem, _ = shaded_sphere(L, 50, 82 - (1 - sq) * 2, 14 * (1 + (sq - 1) * .5), 6 * (1 - (sq - 1) * .5), sk, cast=2)
    # pass 6 clay: finger-drawn throwing rings round the base, a thumbprint in its shoulder
    bu, bv = (XX - 50) / (14 * (1 + (sq - 1) * .5) + .5), (YY - 82 + (1 - sq) * 2) / (6 * (1 - (sq - 1) * .5) + .5); U, V = lc(50, 82)
    for r0 in (.62, .86):
        ins = np.hypot(bu, bv) < r0; ringm = ins & ~(shift(ins, 1, 0) & shift(ins, -1, 0) & shift(ins, 0, 1) & shift(ins, 0, -1))
        grain(L, basem & ringm & (bv > -.05) & (U % 6 != 0), sk, dark=(0, 1, 2), light=(3, 4))
    thumbprint(L, 40, 81 - (1 - sq) * 2, sk, basem)
    ctop = cy + 12 * sq2 - 2; cw = 5 * (1 + (sq - 1) * .6) + br * .4
    colm, _ = shaded_cylinder(L, [(cx - cw, ctop), (cx + cw, ctop), (cx + cw, 78), (cx - cw, 78)], sk)
    V2 = (YY - 78 - np.round(1.4 * (1 - np.clip((XX - cx) / (cw + .5), -1, 1) ** 2))).astype(np.int64); U = lc(cx, 0)[0]     # rings sag round the column
    grain(L, colm & (V2 % 3 == 0) & (hsh(U // 3, V2, 63) < .78) & (edge_dist(colm, 1) > 0), sk, dark=(1, 2), light=(3, 4))
    darken(L, mask_ell(51, 79, 7, 1.6) & ~mask_poly([(cx - cw, ctop), (cx + cw, ctop), (cx + cw, 78), (cx - cw, 78)]), only=sk)
    # ears: soft cartilage, they lag the head and flop on the landing
    for sgn in (-1, 1):
        e = ear + 1.2 * h2(t, 3, .2) + (cyl2 - cy) * .8
        ey0 = cyl
        # pass 4: chunky tapered ears (stub gnome ear -> long fey blade -> eldritch fin), outlined so they read on the bg
        pe = pointy_ear(L, cx + sgn * 11.5, ey0 + 1, sgn, e + 4.5, e * .5 + 1.5, sk, w=3.4, droop=(cyl2 - cy) * .7 + (1.5 if e < 5 else 0))
        ink_ring(L, pe & (np.abs(XX - cx) > 12))
    # head
    rx, ry = 14 * sq, 12 * sq2
    headm, _ = shaded_sphere(L, cx, cy, rx, ry, sk, cast=2)
    # pass 6 clay head: grog roughness kept off the face (jaw, temples, crown), and the potter's thumbprints pressed
    # into the cheeks / temple - each dent shadowed upper-left and lit lower-right like every other form here
    U, V = lc(cx, cy); facez = mask_ell(cx - 1, cy + 1, 9.5 * sq, 7.5 * sq2)
    grain(L, headm & ~facez & (hsh(U, V, 61) < .13) & ((U + V) % 2 == 0) & (edge_dist(headm, 2) > 1), sk)
    for qx, qy in ((10.5, 5), (-11.5, 5.5), (8, -8)): thumbprint(L, cx + qx * sq, cy + qy * sq2, sk, headm)
    # pass 4 faces: three clearly different characters on one head, all turned 3/4 toward the light.
    #   gnome  = bushy cream brows, big warm lit-tip nose, clumpy beard + moustache, rosy cheeks, smile
    #   fey    = arched teal brows, button nose, freckles, fanged grin (and the long ears)
    #   eldrit = 4 gold eyes in a crescent, nostril slits instead of a nose, wide zig-zag toothy grin
    # Every morph is acted on the face too: 'o' of surprise on the anticipation, brows shoot up, then a grin on landing.
    n = cur['eyes']; st = STAGES.index(cur); ph = u % 1
    expr = 'o' if .14 < ph < .4 else ('grin' if .58 < ph < .8 else 'rest')
    lift = 1 if expr == 'o' else 0
    el = lid(t, M5_BLINK)   # the morph blinks
    ed = dart(t, [(0, 0, 0), (.2, 1, 0), (.26, -1, 0), (.53, 0, 0), (.62, 1, 1), (.86, -1, 0)])
    fc = tx(cx, rx, 1.); beardm = np.zeros((S, S), bool)
    if n == 2:
        ea, eb = eye_pair(L, cx, cy - 3 * sq2, 5.4, sk[1], rx=rx, lx=ed[0], ly=ed[1], lid=el, iris=SEA[2] if st == 1 else None)
    else:
        ea, eb = None, None
        for j, (ex, ey) in enumerate([(-6, -5), (6, -5), (-10, 0), (9, 0)]):
            lj = el if j < 2 else lid(t - .03, M5_BLINK)
            L.eye(fc + ex * sq, cy + ey * sq2, sk[1], lx=ed[0], ly=ed[1] if j < 2 else 0, lid=lj, iris=GOLD[1])
    if st == 0:     # gnome
        for sgn, ex in ((-1, ea), (1, eb)):
            brow(L, ex, cy - 6.6 * sq2, sgn, BEARD[2], tilt=-1, lift=lift * 2, w=5, thick=2, lit=CREAM)
        cheeks(L, ea - 4, eb + 3, cy + 2)
        if beard > 1:   # beard tip trails the chin
            bt = (cyl2 - cy) * 1.2
            beardm = beard_clumps(L, tx(cx, rx, 1.3) + .5, cy + 6, 10, beard + 6 + bt, BEARD, n=5, drag=bt * .4, t=t, cast=2)
        mouth(L, tx(cx, rx, 1.2) + .5, cy + 7, {'o': 'o', 'grin': 'grin'}.get(expr, 'smile'), BEARD)        # mouth in the beard
        beardm |= mustache(L, tx(cx, rx, 1.3) + .3, cy + 5, BEARD, w=6.5, droop=1.6 - lift, curl=.6)
        nose(L, tx(cx, rx, 1.7), cy + 1.5, 3.6 * min(1, max(nsz, 1.5) / 3), NOSEA)
    elif st == 1:   # fey
        for sgn, ex in ((-1, ea), (1, eb)): brow(L, ex, cy - 7.5 * sq2, sgn, SEA[3], tilt=1 - lift, lift=lift * 2, w=4)
        cheeks(L, ea - 4, eb + 3, cy + 2)
        for fx_, fy_ in ((ea - 3, cy + 1), (ea - 2, cy + 3), (eb + 4, cy + 1), (eb + 3, cy + 3)): L.px(fx_, fy_, SKMINT[3])
        nose(L, tx(cx, rx, 1.7), cy + 1.5, 2, NOSEM, cast=1)
        mouth(L, tx(cx, rx, 1.2) + .5, cy + 5, {'o': 'o', 'grin': 'grin'}.get(expr, 'fang'), sk)
    else:           # eldritch
        L.px(round(fc) - 1, round(cy + 1), INK); L.px(round(fc) + 1, round(cy + 1), INK)
        L.px(round(fc), round(cy), sk[0]); L.px(round(fc) - 1, round(cy + 2), sk[0])                          # lit slit ridge
        mouth(L, fc + .5, cy + 4.5, 'o' if expr == 'o' else 'toothy', sk, tongue=EMBER[1])
    # hat: rides the head late; the cone tip whips behind (follow-through), crown jewels bounce in sequence
    h = cur['hat']; hc = cur['hc']; ty = cyl - ry; hatm = np.zeros((S, S), bool)
    drag = (cyl2 - cy)
    if h == 'cone':
        tip = (cx + 6 + 2 * h2(t - .05, 3) + drag * .8, ty - 22 + drag * 1.6)
        hpts = [(cx - 11, ty + 3), (cx + 11, ty + 3), (cx + 3 + drag * .3, ty - 14 + drag * .7), tip]
        hcm = shaded_cone(L, hpts, hc, tilt=-.15)[0]; hatm |= hcm
        # pass 6 felt hat: flecks, stray fibres, and the one gold dashed stitch above the brim
        U, V = lc(cx, ty)
        grain(L, hcm & (hsh(U, V, 67) < .09) & ((U + V) % 2 == 0) & (edge_dist(hcm, 2) > 1), hc)
        fuzz(L, hpts, [(1, .45), (2, .5), (3, .3), (3, .62)], hcm)
        overlay(L, hcm & (V == 0) & (U % 4 < 2) & (edge_dist(hcm, 2) > 1), hc, GOLD)
        hat_brim(L, cx, ty + 3, 13, 2, hc); hatm |= mask_ell(cx, ty + 3, 13, 2) | mask_ell(cx, ty + 4, 13, 2)
        darken(L, mask_ell(cx + 1, ty + 5.5, 12, 1.6), only=sk)
    elif h == 'crown':
        hatm |= shaded_cylinder(L, [(cx - 10, ty + 2), (cx + 10, ty + 2), (cx + 10, ty + 4), (cx - 10, ty + 4)], MOSS, cast=1)[0]
        for i in range(7):
            a = math.pi + i * math.pi / 6; px_, py_ = cx + 12 * math.cos(a), ty + 4 + 9 * math.sin(a)
            jb = (m5_cy(t - .02 * abs(i - 3) - .02) - cy) * .9                                  # outer jewels lag most
            hatm |= shaded_sphere(L, px_, py_ - 1 + jb, 3.2, 3.2, PETAL if i % 2 else GOLD, cast=1)[0]
    else:
        for i in range(5):
            hatm |= tentacle(L, cx - 8 + i * 4, ty + 3, math.pi + (i - 2) * .5 + drag * .03 * (i - 2), 15 - drag * .6, t, i * .2, MOSS, 2.4, GOLD[0], 6, 3, cast=1)
    hands = []
    hxa = keys(u, M5_HX)
    for sgn in (-1, 1):   # hands: pull in on the anticipation, fling out through the morph, settle (left leads, right follows)
        hxk = keys(u - (.03 if sgn > 0 else 0), M5_HX)
        hxp = cx + sgn * (31 + hxk) + 1.5 * h2(t, 3, .25)
        hyp = cy + 6 + 2.5 * h2(t, 3, .5 * (sgn > 0) + .1) + (cyl - cy) * .5
        shape_ = .35 * wave(t, 3, .5 * (sgn > 0))                                                   # fingers knead the air
        hand(L, hxp, hyp, GOLD, 0 if sgn < 0 else math.pi, n=4, spread=1.25, ln=5.6, curl=sgn * (.55 + shape_), thumb=sgn * 1.4, w=1., palm=(4, 3.6))
        hands.append((hxp, hyp, sgn))
        for q in range(4): mid.px(hxp - sgn * (8 + q * 2), hyp + 2 * math.sin(q + TAU * t * 3 - q * .5), CREAM)
    for i in range(5):   # near plane: big sparks counter-orbit, fastest
        a = TAU * (-t * 2 + i / 5); mid.spark(50 + 44 * math.cos(a), 46 + 36 * math.sin(a), (CREAM, GOLD[0], PETAL[0], SEA[0], MOSS[0])[i], big=True)
    for i in range(8):   # mid plane: small motes drift up one screen per loop
        y = 100 - ((t + i / 8) * 100) % 100; x = 8 + (i * 37) % 84 + 2 * h2(t, 1, i * .3)
        mid.px(x, y, (PETAL[0], GOLD[0], SEA[0])[i % 3])
    # ---- light rig: key UL + gold glow of the shaping hands (bob with the throw) + stage-coloured moon rim ----
    clay = basem | colm
    self_shadow(L, hatm, headm, near=2, far=3, deep=1)                 # hat / crown / tendrils over the brow
    self_shadow(L, beardm, colm, near=2, far=3)                        # beard on the clay column
    self_shadow(L, headm | beardm, clay & ~headm, near=2, far=4)       # head on its thrown neck
    self_shadow(L, clay, wtop & ~clay, near=2, far=4, slope=1.4)       # clay onto the wheel top (long, low)
    for hxp, hyp, sgn in hands:
        point_light(L, hxp - sgn * 3, hyp, GOLD[0], 17 + 2 * wave(t, 3, .5 * (sgn > 0)) - hxa * .8, h=4, k=(.5, .26), mask=~mask_ell(hxp, hyp, 5.5, 5.5))
    rim_light(L, hc[0], k=.75, k2=.35)
    halo = [(dilate(mask_ell(hx_, hy_, 5, 5), 2) & ~mask_ell(hx_, hy_, 5.5, 5.5), GOLD[0], .3) for hx_, hy_, _ in hands]
    return scene_front(compose_lit(B, mid, L, halos=halo, grounds=[(54, 96, 32, 3)]), t, TH5)

MOCKS = [('1-moth-weaver', m1, 'The Moth-Weaver: threads, hat-eye, eyespot wings'),
         ('2-spore-sage', m2, 'The Spore-Sage: toadstool cap, third eye, rising spores'),
         ('3-hollow-elder', m3, 'The Hollow Elder: bark face, three eyes, root beard, rune ring'),
         ('4-lantern-fey', m4, 'The Lantern-Fey: antlers, dragonfly wings, watching dark'),
         ('5-many-faced-potter', m5, 'The Many-Faced Potter: shapes gnome, fey, eldritch faces')]

def save(name, fn, out):
    # pass 5: ONE global palette for the whole loop so nothing shimmers between frames. Colours stay exact: the two
    # nearest colours are merged into the more common one until 256 remain (lone glints / specs survive, near-twin
    # fog shades merge first). No dither.
    raw = np.stack([np.array(fn(i / N).convert('RGB')) for i in range(N)])
    cols, inv, cnt = np.unique(raw.reshape(-1, 3), axis=0, return_inverse=True, return_counts=True)
    rep = np.arange(len(cols)); alive = np.ones(len(cols), bool); C = cols.astype(float)
    D = ((C[:, None] - C[None]) ** 2 * (.3, .59, .11)).sum(-1); D[np.diag_indices(len(C))] = 1e9
    w = cnt.astype(float)
    while alive.sum() > 256:
        i, j = np.unravel_index(D.argmin(), D.shape)
        if w[i] < w[j]: i, j = j, i
        rep[rep == j] = i; w[i] += w[j]; alive[j] = False; D[j, :] = 1e9; D[:, j] = 1e9
    keep = np.flatnonzero(alive); lut = np.zeros(len(cols), int); lut[keep] = np.arange(len(keep)); idx = lut[rep][inv.ravel()]
    pal = cols[keep].astype(np.uint8).ravel().tolist(); pal += [0] * (768 - len(pal))
    fs = []
    for k in range(N):
        im = Image.fromarray(idx[k * S * S:(k + 1) * S * S].reshape(S, S).astype(np.uint8), 'P'); im.putpalette(pal)
        fs.append(im.resize((S * SC, S * SC), Image.NEAREST))
    p = os.path.join(out, f'creator-guide-{name}.gif')
    fs[0].save(p, save_all=True, append_images=fs[1:], duration=frame_ms(N), loop=0, disposal=1, optimize=False)
    return p

if __name__ == '__main__':
    out = sys.argv[1] if len(sys.argv) > 1 else 'art-creator-guide'
    os.makedirs(out, exist_ok=True)
    for name, fn, _ in MOCKS: print(save(name, fn, out))
    rows = ''.join(f'<figure><img src="creator-guide-{n}.gif" width="300" height="300" style="image-rendering:pixelated"><figcaption>{d}</figcaption></figure>' for n, _, d in MOCKS)
    open(os.path.join(out, 'index.html'), 'w').write(f'<!doctype html><meta charset=utf-8><title>Creator guide mockups</title><body style="background:#2a1a10;color:#f2e4c0;font:14px sans-serif;display:flex;flex-wrap:wrap;gap:16px;padding:16px">{rows}')
