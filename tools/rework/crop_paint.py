"""A small pixel painter for growing plants (used by crop_stage.py). Everything is a 64 x 64 RGBA array; each part gets its own dark outline before it is
laid on the canvas, which is how the hand-drawn pictures in assets/img/ph are built up. Light comes from the top left."""
import math, os
import numpy as np
from PIL import Image

N = 64
INK = (0x2b, 0x1c, 0x26)
YY, XX = np.mgrid[0:N, 0:N].astype(float)


def rgb(h): return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))
def ramp(s): return [rgb(h) for h in s.split()]


# dark to light; the first five are taken from the drawn pictures
GREEN = ramp('14352f 1e5a38 2e7c40 46a04c 6cc258 a0e070')
LEAF = ramp('1b5534 28743a 3f963c 66b844 9edb64 cdf08e')
BLUE = ramp('17383c 22585a 337a6c 559a7c 86bf90 bfe2b0')
OLIVE = ramp('26382c 3c5636 5a7644 7c945a 9eb074 c6d09c')
DARK = ramp('10302a 16463a 1f6040 2f7d4a 55a058 8cc870')
YELLOW = ramp('35531f 527a26 7a9f30 a4c23e cfe05c eef59a')
RED = ramp('4a1a24 74242e 9c3a34 b85c3c d88850 f0b878')
WOOD = ramp('4a2c26 6b4030 8a5a3a aa7548 c99a64')
PALE = ramp('5c5048 7e7064 a09282 c2b6a4 e2dac8')
STALK = ramp('2e6a34 4a8e3c 7ab44c b0d868')
CANE = ramp('4a5a24 7a8a34 aab84c d8dc7c')
STRAW = ramp('6a4a1e 9a7230 c89c44 ecc868 fbe8a0')


def blank(): return np.zeros((N, N, 4), np.uint8)


def noise(seed):
    """Fixed 0..1 grain: the same picture on every run."""
    r = np.random.RandomState(seed % (2 ** 31))
    return r.rand(N, N)


def shade(mask, val, pal):
    """val 0..1 picks the tone."""
    im = blank()
    k = np.clip((val * len(pal)).astype(int), 0, len(pal) - 1)
    im[..., :3] = np.array(pal, np.uint8)[k]
    im[..., 3] = np.where(mask, 255, 0)
    im[~mask] = 0
    return im


def rim(im, ink=INK):
    """The part with a 1 px dark line round it."""
    a = im[..., 3] > 0
    g = a.copy()
    g[1:] |= a[:-1]; g[:-1] |= a[1:]; g[:, 1:] |= a[:, :-1]; g[:, :-1] |= a[:, 1:]
    out = im.copy()
    e = g & ~a
    out[e] = (*ink, 255)
    return out


def lay(cv, im, line=True, ink=INK):
    if line: im = rim(im, ink)
    m = im[..., 3] > 0
    cv[m] = im[m]
    return cv


def curve(p, n=48):
    """Points of a line through 2 to 4 control points."""
    p = [np.array(q, float) for q in p]
    t = np.linspace(0, 1, n)[:, None]
    while len(p) > 1: p = [a * (1 - t) + b * t for a, b in zip(p, p[1:])]
    return p[0]


def near(pts):
    """For every pixel: how far along the line (0..1), and the signed distance to it."""
    d = (XX[..., None] - pts[:, 0]) ** 2 + (YY[..., None] - pts[:, 1]) ** 2
    k = d.argmin(-1)
    tan = np.gradient(pts, axis=0)
    dx, dy = XX - pts[k, 0], YY - pts[k, 1]
    s = np.where(tan[k, 0] * dy - tan[k, 1] * dx < 0, -1, 1) * np.sqrt(d.min(-1))
    return k / (len(pts) - 1), s, tan[k]


def leaf(cv, pts, w, pal=GREEN, shape='lance', vein=True, seed=1, line=True):
    """A leaf along a line. shape: lance, oval, heart, blade, frond, lobe."""
    p = curve(pts)
    t, s, tan = near(p)
    prof = {'lance': np.sin(np.pi * np.clip(t, 0, 1) ** .8) ** .8, 'oval': np.sqrt(np.clip(1 - (2 * t - 1) ** 2, 0, 1)), 'heart': np.sqrt(np.clip(t, 0, 1)) ** .5 * np.clip(1 - t, 0, 1) ** .55 * 1.25,
            'blade': np.clip(1 - t, 0, 1) ** .6 * (.6 + .4 * np.clip(t * 5, 0, 1)), 'frond': np.sin(np.pi * np.clip(t, .02, 1) ** .7) ** .6 * (.72 + .28 * np.sin(t * 40)),
            'lobe': np.sin(np.pi * np.clip(t, 0, 1) ** 1.2) ** .7 * (.72 + .3 * np.abs(np.sin(t * 11)))}[shape]
    mask = np.abs(s) < w * prof
    L = math.hypot(*(p[-1] - p[0])) + 1e-6
    up = -tan[..., 0]   # which side looks at the light
    side = np.where(np.abs(tan[..., 0]) > np.abs(tan[..., 1]) * .4, np.sign(s) * np.sign(up), -np.sign(s) * np.sign(-tan[..., 1]))
    v = .5 + .2 * side + .16 * (t - .4) + (noise(seed) - .5) * .16 - .14 * (np.abs(s) / (w + .01)) * (side < 0)
    im = shade(mask, v, pal)
    if vein and w > 2.2 and L > 8:
        m = mask & (np.abs(s) < .55) & (t < .86)
        im[m, :3] = pal[-1]
    return lay(cv, im, line)


def stem(cv, pts, w=1.3, pal=STALK, line=True, taper=0):
    p = curve(pts)
    t, s, tan = near(p)
    ww = w * (1 - taper * t)
    mask = np.abs(s) <= ww
    # left / upper side is lit
    lit = np.where(np.abs(tan[..., 1]) >= np.abs(tan[..., 0]), (p[(t * (len(p) - 1)).astype(int), 0] - XX), (p[(t * (len(p) - 1)).astype(int), 1] - YY))
    return lay(cv, shade(mask, .5 + .42 * lit / (w + .4), pal), line)


def crown(cv, blobs, pal=GREEN, seed=3, line=True, tuft=1.0):
    """Foliage: a cloud of round clumps [(x, y, r)], the back ones first, lit from the top left, with leaf specks."""
    mask = np.zeros((N, N), bool)
    val = np.zeros((N, N))
    top = min(b[1] - b[2] for b in blobs)
    low = max(b[1] + b[2] for b in blobs)
    g = noise(seed)
    for x, y, r in blobs:
        dx, dy = (XX - x) / r, (YY - y) / r
        wob = 1 + .10 * np.sin(np.arctan2(dy, dx) * 7 + x) * tuft
        m = dx * dx + dy * dy < wob ** 2
        v = .56 - .30 * dx * .6 - .42 * dy
        v -= .30 * (YY - top) / (low - top + 1) - .10
        val = np.where(m, v, val)
        # dark crease where a front clump lies on a back one
        edge = m & (dx * dx + dy * dy > (wob - 1.25 / r) ** 2) & mask & (dy > -.1)
        val[edge] -= .2
        mask |= m
    val += (g - .5) * .14
    im = shade(mask, np.clip(val, 0, .999), pal)
    # little leaf strokes, two pixels each
    r = np.random.RandomState(seed)
    for _ in range(int(mask.sum() / 26 * tuft)):
        y, x = r.randint(1, N - 1), r.randint(1, N - 2)
        if not (mask[y, x] and mask[y, x + 1]): continue
        k = int(np.clip(val[y, x] * len(pal), 0, len(pal) - 1)) + (1 if r.rand() > .4 else -1)
        c = pal[int(np.clip(k, 0, len(pal) - 1))]
        im[y, x, :3] = c; im[y - (r.rand() > .5), x + 1, :3] = c if mask[y - 1, x + 1] else im[y - 1, x + 1, :3]
    im[~mask] = 0
    return lay(cv, im, line)


def ball(cv, x, y, r, pal, line=True, shine=True):
    dx, dy = (XX - x) / r, (YY - y) / r
    im = shade(dx * dx + dy * dy <= 1, np.clip(.55 - .32 * dx - .36 * dy, 0, .999), pal)
    lay(cv, im, line)
    if shine and r >= 2: cv[int(y - r * .4), int(x - r * .4)] = (*[min(255, c + 60) for c in pal[-1]], 255)
    return cv


def dot(cv, x, y, c):
    if 0 <= x < N and 0 <= y < N: cv[int(y), int(x)] = (*c, 255)


# ---- the crop's own picture as a building stone ----

def icon(path):
    """The item picture without its ground shadow, cut to its edges."""
    im = np.array(Image.open(path).convert('RGBA'))
    sh = np.zeros(im.shape[:2], bool)
    for c in ('aaa9b8', '74758c', '8f8fa2', 'c4c3d0'): sh |= (im[..., :3] == rgb(c)).all(-1)
    sh[:40] = False
    im[sh] = 0
    return trim(im)


def trim(im):
    ys, xs = np.nonzero(im[..., 3] > 127)
    return im[ys.min():ys.max() + 1, xs.min():xs.max() + 1]


def turn(im, deg):
    i = Image.fromarray(im).resize((im.shape[1] * 4, im.shape[0] * 4), 0).rotate(deg, 0, expand=True)
    return trim(np.array(i)[2::4, 2::4])


def size(im, w=None, h=None):
    """Made smaller without mush: colours averaged without the dark outline, then a fresh outline (added when it is laid down)."""
    H, W = im.shape[:2]
    k = min((w or 999) / W, (h or 999) / H)
    if k >= .97: return im
    nw, nh = max(1, round(W * k)), max(1, round(H * k))
    a = im[..., 3].astype(float) / 255
    c = im[..., :3].astype(float)
    dark = (c.max(-1) < 70)
    wgt = a * np.where(dark, .22, 1.0)   # ink counts little, so small pictures stay bright
    big = lambda z: np.array(Image.fromarray(z.astype(np.float32)).resize((nw, nh), Image.BOX))
    A, Wt = big(a), big(wgt) + 1e-6
    out = np.zeros((nh, nw, 4), np.uint8)
    for i in range(3): out[..., i] = np.clip(big(c[..., i] * wgt) / Wt, 0, 255)
    out[..., 3] = np.where(A > .45, 255, 0)
    out[out[..., 3] == 0] = 0
    return out


def put(cv, im, x, y, anchor='mid', line=True):
    """Lay a cut picture down with its middle (or foot) at x, y."""
    h, w = im.shape[:2]
    x0 = int(round(x - w / 2)); y0 = int(round(y - h if anchor == 'foot' else y - h / 2))
    big = blank()
    for j in range(h):
        for i in range(w):
            if im[j, i, 3] and 0 <= y0 + j < N and 0 <= x0 + i < N: big[y0 + j, x0 + i] = im[j, i]
    return lay(cv, big, line)


def greener(im, k, pal=LEAF):
    """Unripe: everything that is not green yet leans to green by k (0..1); the light stays."""
    out = im.copy()
    c = im[..., :3].astype(float)
    lum = (c @ [.3, .55, .15]) / 255
    g = np.array(pal, float)[np.clip((lum * 1.15 * len(pal)).astype(int), 0, len(pal) - 1)]
    isg = (c[..., 1] > c[..., 0] * 1.05) & (c[..., 1] > c[..., 2])
    ink = c.max(-1) < 70
    kk = np.where(isg | ink, 0, k)[..., None]
    out[..., :3] = c * (1 - kk) + g * kk
    return out


def soilfoot(cv, xs, y=58, w=9):
    """Loose earth where a stalk goes into the bed, so nothing floats."""
    for n, x in enumerate(xs):
        for i in range(-w, w + 1):
            h = int(2.6 * math.sqrt(max(0, 1 - (i / w) ** 2)) + .5)
            for j in range(h + 1):
                c = ('6b4030', '4a2c26', '8a5a3a', '5a3428')[(i * 7 + j * 3 + n * 5) % 4] if j < h else '9a6a42'
                if (abs(i) + j) < w + 1: dot(cv, x + i, y - j + 1, rgb(c))
    return cv


def save(cv, path):
    Image.fromarray(cv).save(path, optimize=True)
