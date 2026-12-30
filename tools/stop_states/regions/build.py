#!/usr/bin/env python3
"""The villages of each region in their own colours and country.

    python3 tools/stop_states/regions/build.py [--src REPO] [--out DIR] [--looks grassland_mistmoor,..] [--kinds inn,mill,..] [--fixed-only]

Runs the stop scene scripts of aseprite-source/v3 in plain Lua 5.4 (liblua5.4 through ctypes, shim.lua stands in for the drawing program), with a region's
colours, sky, far country, roofs, walls and flags put in (regions.lua, patch.lua). Then the ruined and mending twins come from ../stops_recipe.py.
Same input, same pictures. Writes here-stop-<kind>-<look>[-ruin|-work].png. SRC = the repo that holds aseprite-source and the shipped pictures.
"""
import argparse, ctypes, os, sys, tempfile
import numpy as np
from PIL import Image

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.dirname(HERE))
# new look: (the look it is painted from, the kinds of village drawn). A village of another kind shows the look it is painted from; add the kind here and run this again.
LOOKS = {
    'grassland_mistmoor': ('grassland_maplewold', 'inn mill tower herb workshop market'),
    'grassland_maizehollow': ('grassland_maplewold', 'inn mill market herb workshop tower'),
    'grassland_rainroot': ('grassland_maplewold', 'inn mill shrine camp herb workshop'),
    'coast_mistmoor': ('coast_driftwood', 'ferry jetty'),
    'forest_mistmoor': ('forest_pinewood', 'camp orchard shrine workshop'),
    'tundra_mistmoor': ('tundra_frost', 'tower workshop'),
    'coast_sunsprinkle': ('coast_driftwood', 'jetty market tower workshop'),
    'wetland_sunsprinkle': ('wetland_reed', 'herb mill'),
    'rainforest_sunsprinkle': ('rainforest_canopy', 'shrine spring'),
    'rainforest_rainroot': ('rainforest_canopy', 'herb jetty orchard'),
    'mountain_rainroot': ('mountain_granite', 'camp spring tower inn workshop'),
}


def script_of(base, kind):
    if base == 'grassland_maplewold':
        if kind == 'market':
            return 'here-gate/pilot-market.lua'
        return ('art-2701-batch4' if kind in ('inn', 'ferry', 'spring') else 'art-2701-batch3') + f'/stops/opus3/{kind}.lua'
    return f'art-{base.split("_")[0]}-stops/{kind}.lua'


def lua(code):
    L = ctypes.CDLL('liblua5.4.so.0')
    L.luaL_newstate.restype = ctypes.c_void_p
    L.lua_tolstring.restype = ctypes.c_char_p
    s = ctypes.c_void_p(L.luaL_newstate())
    L.luaL_openlibs(s)
    if L.luaL_loadstring(s, code.encode()) or L.lua_pcallk(s, 0, 0, 0, ctypes.c_ssize_t(0), None):
        sys.exit('Lua: ' + L.lua_tolstring(s, -1, None).decode())
    L.lua_close(s)


def read(f):
    with open(os.path.join(HERE, f)) as h:
        return h.read()


def paint(src, look, kind):
    """The finished scene of a kind in a look, as an RGB array. look None = as shipped."""
    with tempfile.TemporaryDirectory() as d:
        region = f'REGION = (function() {read("regions.lua")} end)()["{look}"]\n{read("patch.lua")}' if look else ''
        base = LOOKS[look][0] if look else 'grassland_maplewold'
        lua(f'SRC = "{src}" OUT = "{d}"\n{read("shim.lua")}\n{region}\ndofile(SRC .. "/aseprite-source/v3/{script_of(base, kind)}")')
        with open(os.path.join(d, [f for f in os.listdir(d) if f.endswith('.png.raw')][0]), 'rb') as h:
            b = h.read()
    return np.frombuffer(b[8:], np.uint8).reshape(270, 480, 4)[..., :3].copy()


def save(a, path):
    im = Image.fromarray(a)
    if len(np.unique(a.reshape(-1, 3), axis=0)) <= 256:
        im = im.convert('P', palette=Image.ADAPTIVE, colors=256)
        assert (np.array(im.convert('RGB')) == a).all()
    im.save(path, optimize=True)


def main():
    ap = argparse.ArgumentParser()
    root = os.path.abspath(os.path.join(HERE, '..', '..', '..'))
    ap.add_argument('--src', default=root)
    ap.add_argument('--out', default=os.path.join(root, 'game/assets/img/scenes'))
    ap.add_argument('--looks', default=','.join(LOOKS))
    ap.add_argument('--kinds', default='', help='instead of the list in LOOKS')
    ap.add_argument('--fixed-only', action='store_true')
    o = ap.parse_args()
    import stops_recipe as R
    os.makedirs(o.out, exist_ok=True)
    for look in o.looks.split(','):
        for kind in (o.kinds.split(',') if o.kinds else LOOKS[look][1].split()):
            f = f'here-stop-{kind}-{look}.png'
            save(paint(o.src, look, kind), os.path.join(o.out, f))
            if o.fixed_only:
                continue
            R.IMG = os.path.dirname(os.path.dirname(os.path.join(o.out, 'x')))   # stops_recipe reads the fixed picture we just made
            _, ruin, work, fam = R.make_scene(f'stop-{kind}-{LOOKS[look][0]}', f)
            for a, st in ((ruin, 'ruin'), (work, 'work')):
                R.write(a, os.path.join(o.out, f[:-4] + f'-{st}.png'), fam)
        print(look, 'done', flush=True)


if __name__ == '__main__':
    main()
