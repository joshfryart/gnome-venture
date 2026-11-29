#!/usr/bin/env python3
"""Transparent-background NPC world sprites (64x80 cell, stone shadow kept) as idle/walk GIFs + lineup.
usage: make_npc25_cutouts.py [outdir] [scale=5]"""
import os, sys
import numpy as np
sys.path.insert(0, os.path.dirname(__file__))
import make_npc25_sprites as M

out = sys.argv[1] if len(sys.argv) > 1 else 'art-creator-guide-v2/sprites/npc3/cutouts'
sc = int(sys.argv[2]) if len(sys.argv) > 2 else 5
os.makedirs(out, exist_ok=True)
o, i = M.shadow_mask()
def withshadow(c):
    c = c.copy(); free = c[..., 3] == 0
    s = np.zeros_like(c); s[o] = M.SHA + (255,); s[i] = M.SHB + (255,)
    c[free] = s[free]; return c
def up(c): return np.kron(c, np.ones((sc, sc, 1), np.uint8))
walk = {}
for name, label, fn in M.NPCS:
    idle = [up(withshadow(M.cell(fn(k / M.N_IDLE, 'idle'), shadow=False))) for k in range(M.N_IDLE)]
    wk = [withshadow(M.cell(fn(k / M.N_WALK, 'walk'), shadow=False)) for k in range(M.N_WALK)]
    walk[name] = wk
    M.save_rgba_gif(idle, os.path.join(out, f'{name}-idle-cutout.gif'), M.idle_ms(M.N_IDLE))
    M.save_rgba_gif([up(f) for f in wk], os.path.join(out, f'{name}-walk-cutout.gif'), M.walk_ms(M.N_WALK))
off = [0, 11, 21]
fr = [up(np.concatenate([walk[n][(k + off[j]) % M.N_WALK] for j, (n, _, _) in enumerate(M.NPCS)], 1)) for k in range(M.N_WALK)]
M.save_rgba_gif(fr, os.path.join(out, 'npc3-lineup-cutout.gif'), M.walk_ms(M.N_WALK))
print(sorted(os.listdir(out)))
