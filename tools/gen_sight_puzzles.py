#!/usr/bin/env python3
"""Generate game/includes/data/sight_puzzles.txt: the one-move puzzle layouts of the puzzle Sights (2.9.89, Sights v2 slice 9,
claude/proposal-sights-rework.md "Puzzle board").

A layout is a 3x3 board of puzzle-combat pieces with ONE gap and a hand of one winning piece and two decoys. The player plays one move:
the piece that goes in the gap. Pieces use the v1 authored edges of the fight board (pfb_author_edges in game/includes/pfboard.php):
left = a hole of the type's family (PF_HOLE), right = a knob of the piece's 'r' family, top / bottom = a knob and a hole of the column family
(hurt, charm, trick: knob on top; guard, heal, soothe, item: knob below).

This script only PROPOSES boards (it knows enough of the rules to build legal ones). Every candidate is then PROVEN by the game's own move
validator: a small PHP program requires game/includes/pfboard.php and, with pfb_check() and pfb_has_link():
  1. every board piece fits where it stands (taken off and checked back in, so every joint of the board is a legal one),
  2. the winning piece fits the gap and links (a knob in a hole),
  3. no decoy fits the gap, as it is or flipped (pfb_flip swaps top and bottom), so exactly one move wins.
Only proven layouts are written. tests/sights_puzzle.php proves the written file again, the same way.

Usage: python3 tools/gen_sight_puzzles.py [N=40] [OUT=game/includes/data/sight_puzzles.txt]   (deterministic: the same seed writes the same file)
"""
import json, os, random, subprocess, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'game', 'includes', 'data', 'sight_puzzles.txt')
FAM = ['body', 'mind', 'craft']
HOLE = {'hurt': 'body', 'guard': 'body', 'heal': 'mind', 'charm': 'mind', 'soothe': 'mind', 'trick': 'craft', 'item': 'craft'}   # PF_HOLE
UP = {'hurt', 'charm', 'trick'}   # PFB_UP
TYPES_UP = sorted(t for t in HOLE if t in UP)
TYPES_DOWN = sorted(t for t in HOLE if t not in UP)

PHP_PROVE = r'''
require $argv[1] . '/includes/pfboard.php';
$in = json_decode(file_get_contents('php://stdin'), true);
$tile = function (array $p): array { $t = ['k' => 'sz', 't' => $p[0], 'r' => $p[1], 'v' => 1]; $t['ed'] = pfb_author_edges($t, $p[2]); return $t; };
$out = [];
foreach ($in as $L) {
    $s = ['w' => 3, 'h' => 3, 'pcs' => [], 'cell' => [], 'ter' => []]; $id = 0;
    foreach ($L['cells'] as $xy => $p) { [$x, $y] = array_map('intval', explode(',', $xy)); $s['pcs'][$id] = ['id' => $id, 'tile' => $tile($p), 'by' => 'me', 'x' => $x, 'y' => $y]; $s['cell']["$x,$y"] = $id; $id++; }
    $why = '';
    foreach ($s['pcs'] as $pid => $pc) { $t = $s; unset($t['pcs'][$pid], $t['cell'][$pc['x'] . ',' . $pc['y']]); if (pfb_check($t, $pc['tile'], $pc['x'], $pc['y']) === null) { $why = 'board piece at ' . $pc['x'] . ',' . $pc['y'] . ' does not fit'; break; } }
    [$gx, $gy] = $L['gap'];
    if ($why === '' && !pfb_has_link(pfb_check($s, $tile($L['win']), $gx, $gy))) $why = 'the winning piece does not fit and link';
    if ($why === '') foreach ($L['dec'] as $d) { $dt = $tile($d); $fl = $dt; $fl['flip'] = true; if (pfb_check($s, $dt, $gx, $gy) !== null || pfb_check($s, $fl, $gx, $gy) !== null) { $why = 'a decoy fits'; break; } }
    $out[] = $why;
}
echo json_encode($out);
'''


def piece(rng, up, col, r=None, t=None):
    t = t or rng.choice(TYPES_UP if up else TYPES_DOWN)
    return [t, r or rng.choice(FAM), col]


def candidate(rng, gap):
    ups = [rng.random() < 0.5 for _ in range(3)]
    cols = [rng.choice(FAM) for _ in range(3)]
    grid = {}
    for y in range(3):
        row = [piece(rng, ups[x], cols[x]) for x in range(3)]
        for x in range(2):
            row[x][1] = HOLE[row[x + 1][0]]   # a right knob goes into the right neighbour's hole
        for x in range(3):
            grid[(x, y)] = row[x]
    gx, gy = gap
    win = list(grid.pop((gx, gy)))
    if gx == 2:
        win[1] = rng.choice(FAM)   # nothing on its right: the knob is free
    if gx == 0:
        win[0] = rng.choice(TYPES_UP if ups[0] else TYPES_DOWN)   # nothing on its left: any type of the column's way up
    decs, seen = [], {tuple(win)}
    tries = 0
    while len(decs) < 2 and tries < 200:
        tries += 1
        d = list(win)
        kind = rng.choice(['type', 'knob', 'col', 'col', 'flipcol'])
        if kind == 'type':
            same_way = TYPES_UP if win[0] in UP else TYPES_DOWN
            d[0] = rng.choice([t for t in same_way if HOLE[t] != HOLE[win[0]]] or same_way)
        elif kind == 'knob':
            d[1] = rng.choice([f for f in FAM if f != win[1]])
        elif kind == 'col':
            d[2] = rng.choice([f for f in FAM if f != win[2]])
        else:   # the other way up, another column family: flipping it does not help
            d[0] = rng.choice(TYPES_DOWN if win[0] in UP else TYPES_UP)
            d[2] = rng.choice([f for f in FAM if f != win[2]])
        if tuple(d) in seen:
            continue
        seen.add(tuple(d)); decs.append(d)
    return {'gap': [gx, gy], 'cells': {'%d,%d' % k: v for k, v in sorted(grid.items(), key=lambda kv: (kv[0][1], kv[0][0]))}, 'win': win, 'dec': decs}


def prove(cands):
    r = subprocess.run(['php', '-d', 'error_reporting=-1', '-r', PHP_PROVE, os.path.join(ROOT, 'game')], input=json.dumps(cands), capture_output=True, text=True)
    if r.returncode != 0:
        sys.exit('PHP prover failed: ' + r.stderr + r.stdout)
    return json.loads(r.stdout)


def code(p):
    return '/'.join(p)


def main():
    n = int(sys.argv[1]) if len(sys.argv) > 1 else 40
    out = sys.argv[2] if len(sys.argv) > 2 else OUT
    rng = random.Random(20261130)
    gaps = [(1, 1)] * 2 + [(1, 0), (0, 1), (2, 1), (1, 2)] * 2 + [(0, 0), (2, 0), (0, 2), (2, 2)] * 2
    keep, keys, rounds = [], set(), 0
    while len(keep) < n and rounds < 50:
        rounds += 1
        cands = [candidate(rng, gaps[(len(keep) + i) % len(gaps)]) for i in range(n * 2)]
        cands = [c for c in cands if len(c['dec']) == 2]
        for c, why in zip(cands, prove(cands)):
            if why:
                continue
            k = json.dumps([c['gap'], c['cells'], c['win']])
            if k in keys:
                continue
            keys.add(k); keep.append(c)
            if len(keep) >= n:
                break
    if len(keep) < n:
        sys.exit('only %d layouts proven' % len(keep))
    lines = ['# Sight puzzles (2.9.89, Sights v2 slice 9): one-move puzzles for the pick Sights. Written by tools/gen_sight_puzzles.py; every row is proven there',
             '# (and again by tests/sights_puzzle.php) with the fight board\'s own pfb_check(): the board is legal, the winning piece fits the gap and links, no decoy fits as it is or flipped.',
             '# id | gap x,y | the 3x3 board, rows top to bottom joined by " ; ", cells left to right joined by " " ("_" = the gap) | the winning piece | decoy | decoy',
             '# a piece = type/knob family/column family: its edges are pfb_author_edges() (left = hole of the type\'s family, right = knob, top and bottom = the column family; hurt, charm, trick knob on top)']
    for i, c in enumerate(keep, 1):
        rows = []
        for y in range(3):
            rows.append(' '.join('_' if [x, y] == c['gap'] else code(c['cells']['%d,%d' % (x, y)]) for x in range(3)))
        lines.append('sz%02d|%d,%d|%s|%s|%s|%s' % (i, c['gap'][0], c['gap'][1], ' ; '.join(rows), code(c['win']), code(c['dec'][0]), code(c['dec'][1])))
    with open(out, 'w') as f:
        f.write('\n'.join(lines) + '\n')
    print('wrote %d proven layouts to %s' % (len(keep), out))


if __name__ == '__main__':
    main()
