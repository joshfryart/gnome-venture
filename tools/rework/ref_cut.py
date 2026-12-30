#!/usr/bin/env python3
"""Rework, one run (its result is committed): cut the 9 closed regions and the cut crops out of every data file that names them.

    python3 tools/rework/ref_cut.py crops.tsv design.md [--write]      (crops.tsv = the crop audit: slug, name, kind, regions, substitute; design.md = section 7's table of kept crops)

Three steps: 1. rows of closed regions go; 2. in the rows left every cut crop slug becomes its substitute (ref_cut_words.py lists the rows that are dropped
or reworded because the plain swap would read badly); 3. what still names a cut crop or flower is printed, so nothing is missed.
The crop, flower, hybrid and ladder files belong to crop_cut.py. Files that seed places (landmarks, zones, world_v2_places) keep all 14 regions: ids must not move, world5_prune() removes those rows.
"""
import csv, re, sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
from ref_cut_words import DROP, ROWS, WORDS, PERKS, PERK_TEXT, NEW_RECIPES, NEW_TEAS, NEW_COMPANIONS, GOURMAND_NEW, KEEP_WORDS

DATA = Path(__file__).resolve().parents[2] / 'game/includes/data'
R5 = ('NA', 'NWE', 'CA', 'CB', 'SA')
FLOWERS = set("""goldenrod trillium bee-balm milkweed lupine coneflower black-eyed-susan blue-violet heather lavender damask-rose chamomile edelweiss bluebell dutch-tulip
lily-of-the-valley cornflower corn-poppy forget-me-not marigold cosmos chocolate-cosmos dahlia poinsettia guaria-morada monja-blanca zinnia frangipani red-hibiscus
pride-of-barbados lignum-vitae bayahibe-rose chaconia ixora allamanda passionflower nasturtium bougainvillea alstroemeria cantuta copihue heliconia fuchsia""".split())   # 8 a region + 3 re-homed


def kept_crops(design):
    """Section 7's table: home | start | repair | late."""
    keep, on = set(), False
    for line in design.splitlines():
        if line.startswith('| Home | Start (on the shelf'):
            on = True
        elif on and not line.startswith('|'):
            break
        elif on and not line.startswith('|---'):
            keep |= {c.strip() for cell in line.strip('|').split('|')[1:] for c in cell.split(',')} - {'-', ''}
    return keep


def load(tsv, design):
    """(cut crop slug => substitute, cut flowers and hybrids, slug => name)."""
    keep, sub, gone, names = kept_crops(design), {}, set(), {}
    hybrids = {'pluot', 'nessberry', 'pomato', 'kalette', 'raphanobrassica', 'triticale', 'tritordeum'}
    for r in csv.DictReader(open(tsv, encoding='utf-8'), delimiter='\t'):
        s, kind = r['slug'], r['kind']
        names[s] = r['name']
        if kind.startswith('gather') or s in keep or s in hybrids:
            continue
        if kind == 'flower':
            if s not in FLOWERS:
                gone.add(s)
        elif kind.startswith('hybrid'):
            gone.add(s)
        else:
            sub[s] = r['substitute']
    bad = [f'{s} > {t}' for s, t in sub.items() if t not in keep]
    assert len(keep) == 109 and not bad, (len(keep), bad)
    return sub, gone, names


def kept_code(codes):
    """'EA,NWE' => 'NWE'; '' when no region of the list is kept."""
    return ','.join(c for c in (x.strip() for x in codes.split(',')) if c in R5 or c in ('any', 'MB', '*'))


def loc_kept(slug):
    m = re.match(r'(?:v|lm|market)-([a-z]+)\b', slug.strip())
    return not m or m[1].upper() in R5


def rows(name):
    return (DATA / name).read_text(encoding='utf-8').split('\n')


def is_row(line):
    return line.strip() != '' and not line.startswith('#')


def drop_closed():
    """Step 1. Returns file => lines."""
    out = {}

    def filt(name, test):
        out[name] = [l for l in rows(name) if not is_row(l) or test([c.strip() for c in l.split('|')])]

    region_of = {c[3]: c[0] for c in (l.split('|') for l in rows('landmarks.txt') if is_row(l))}
    filt('area_goods.txt', lambda c: c[0] in R5)
    filt('build_plans.txt', lambda c: region_of[c[1]] in R5)
    filt('region_locals.txt', lambda c: c[0] in R5)
    filt('repair_needs.txt', lambda c: c[0] != 'R' or c[1] in R5)
    filt('stop_jobs2.txt', lambda c: loc_kept(c[1]))
    filt('stop_menu.txt', lambda c: loc_kept(c[0]))
    filt('trail_sight_garden.txt', lambda c: c[0] in R5)
    filt('trail_sight_newfolk_shared.txt', lambda c: loc_kept(c[5]))
    filt('trail_sight_newfolk_end.txt', lambda c: loc_kept(c[5]))
    filt('road_lines.txt', lambda c: kept_code(c[2]) != '')
    closed_wear = {c[0] for c in (l.split('|') for l in rows('wear_items.txt') if is_row(l)) if c[1] not in R5}
    filt('wear_items.txt', lambda c: c[0] not in closed_wear)
    filt('wear_items_pieces.txt', lambda c: c[0].removeprefix('w:') not in closed_wear)
    filt('wear_fx.txt', lambda c: c[0] != 'rare' or c[1].split(':')[0] in R5)
    filt('gourmand.txt', lambda c: c[0] == 'B' or c[1] in R5 + ('MB',))

    perks = set()
    for l in rows('stop_perks.txt'):
        c = [x.strip() for x in l.split('|')]
        if is_row(l) and c[1] not in R5:
            perks.add(c[0])
    filt('stop_perks.txt', lambda c: c[0] not in perks)
    filt('stop_perks_jobs.txt', lambda c: c[0] not in perks)

    acts = set()
    for name in ('stop_acts_regional.txt', 'stop_acts_sig.txt', 'stop_acts_waves.txt'):
        res = []
        for l in rows(name):
            c = l.split('|')
            if is_row(l) and len(c) > 14 and c[14].strip():
                code = kept_code(c[14])
                if not code:
                    acts.add(c[0].strip())
                    continue
                c[14] = code
                l = '|'.join(c)
            res.append(l)
        out[name] = res
    filt('stop_act_bars.txt', lambda c: c[0] not in acts)
    filt('stop_act_state.txt', lambda c: c[0] not in acts)

    # a scene card (E) takes its options (O) along
    res, on = [], True
    for l in rows('road_events.txt'):
        c = l.split('|')
        if is_row(l):
            if c[0] in ('E', 'S'):
                code = kept_code(c[4])
                on = code != ''
                if on:
                    c[4] = code
                    l = '|'.join(c)
            if not on:
                continue
        res.append(l)
    out['road_events.txt'] = res

    pages, used = set(), set()   # what only a dropped errand gives: 'page:slug', 'recipe:slug', 'theme:slug' ...

    def gives(l):
        return {'page:' + p for p in re.findall(r'page=([a-z0-9-]+)', l)} | set(re.findall(r'unlock=([a-z]+:[a-z0-9-]+)', l))

    for name in ('journey_errands.txt', 'journey_errands_villages.txt'):
        ids = {c[1] for c in (l.split('|') for l in rows(name)) if c[0] == 'Q' and c[2] not in R5}
        for l in rows(name):
            c = l.split('|')
            if c[0] == 'Q':
                (pages if c[1] in ids else used).update(gives(l))
        filt(name, lambda c: c[0] not in ('Q', 'S') or c[1] not in ids)
    threads = []
    for l in rows('stop_threads_v2.txt'):
        c = l.split('|')
        if is_row(l):
            c[4] = kept_code(c[4])
            if not c[4]:
                pages.update(gives(l))
                continue
            l = '|'.join(c)
            used.update(gives(l))
        threads.append(l)
    out['stop_threads_v2.txt'] = threads
    pages -= used
    for name in ('journey_extras.txt', 'journey_extras_villages.txt'):
        filt(name, lambda c: not (c[0] in ('PLACE', 'SHOP') and c[2] not in R5) and not (c[0].lower() + ':' + c[1] in pages))
    return out


def names_of(slug):
    alias = {'oats': 'oat', 'brussels-sprouts': 'brussels sprout', 'corn': 'maize', 'nopal': 'prickly pear cactus', 'mamey': 'mamey sapote', 'tamarillo': 'tree tomato'}
    return alias.get(slug, slug.replace('-', ' '))


def perks(lines):
    out = []
    for l in lines:
        key = l.split('|')[0].strip()
        for old, new in PERK_TEXT.get(key, []):
            assert old in l, (key, old)
            l = l.replace(old, new)
        if key in PERKS and is_row(l):
            items, title = PERKS[key]
            old = re.search(r'items=([a-z,-]+)', l)[1]
            words = [names_of(s) for s in old.split(',')]
            first, last = words[0], words[-1]
            c = l.split('|')
            new = [names_of(s) for s in items.split(',')]
            joiner = ' or ' if re.search(r' or ' + re.escape(last), c[8]) else ' and '
            text = new[0] if len(new) == 1 else ', '.join(new[:-1]) + joiner + new[-1]
            pat = re.compile(re.escape(first) + ('' if len(words) == 1 else r'.*' + re.escape(last)), re.I)
            m = pat.search(c[8])
            assert m, (key, first, last, c[8])
            if m[0][0].isupper():
                text = text[0].upper() + text[1:]
            c[8] = c[8][:m.start()] + text + c[8][m.end():]
            if title:
                c[7] = ' ' + title + ' '
            l = '|'.join(c).replace('items=' + old, 'items=' + items)
        out.append(l)
    left = set(PERKS) - {l.split('|')[0].strip() for l in lines}
    assert not left, left
    return out


def reword(files):
    """Step 2: hand-written drops, rows and words; then the plain slug swap wherever a slug stands before a quantity."""
    for name in {**DROP, **ROWS, **WORDS}:
        files.setdefault(name, rows(name))
    for name, keys in DROP.items():
        have = {l.split('|')[0] for l in files[name]}
        assert not set(keys) - have or name == 'tea_ingredients.txt', (name, set(keys) - have)
        files[name] = [l for l in files[name] if not (is_row(l) and l.split('|')[0] in keys)]
    for name, new in ROWS.items():
        done = set()
        for i, l in enumerate(files[name]):
            for key, row in new.items():
                if is_row(l) and l.startswith(key + '|'):
                    files[name][i] = row
                    done.add(key)
        assert done == set(new), (name, set(new) - done)
    miss = []
    for name, edits in WORDS.items():
        for key, pairs in edits:
            at = [i for i, l in enumerate(files[name]) if l.startswith(key)]
            for old, new in pairs:
                hit = [i for i in at if old in files[name][i]]
                if not hit:
                    miss.append((name, key, old))
                for i in hit:
                    files[name][i] = files[name][i].replace(old, new)
    assert not miss, '\n'.join(map(str, miss))
    files['stop_perks.txt'] = perks(files['stop_perks.txt'])

    def add(name, new):
        while files[name] and files[name][-1].strip() == '':
            files[name].pop()
        files[name] += new + ['']
    add('recipes.txt', NEW_RECIPES)
    add('teas.txt', NEW_TEAS)
    add('companions.txt', NEW_COMPANIONS)
    at = max(i for i, l in enumerate(files['gourmand.txt']) if l.startswith('M|'))
    files['gourmand.txt'][at + 1:at + 1] = GOURMAND_NEW

    swap = re.compile(r'(?<![\w-])(' + '|'.join(sorted(map(re.escape, SUB), key=len, reverse=True)) + r')(?=(?:-seed)?:\d)')
    for name, lines in files.items():
        for i, l in enumerate(lines):
            if is_row(l) and swap.search(l):
                lines[i] = swap.sub(lambda m: SUB[m[1]], l)
                print(f'swap  {name}: {lines[i][:110]}')
    for l in files['recipes.txt']:
        if is_row(l):
            ing = [x.split(':')[0] for x in l.split('|')[2].split(',')]
            assert len(ing) == len(set(ing)), l


def tidy(lines):
    """Section heads of closed regions with no row under them go."""
    head, out = re.compile(r'^# ?(?:[-=]{3,} ?.*(?:\((?:SE|EE|MENA|WCA|ESA|CSA|EA|SEA|OC)\b|Band [45]\b)|(?:-{3,} )?(?:SE|EE|MENA|WCA|ESA|CSA|EA|SEA|OC|se|ee|mena|wca|esa|csa|ea|sea|oc)(?: \([^)]*\))?$)'), []
    for i, l in enumerate(lines):
        if head.match(l):
            nxt = next((x for x in lines[i + 1:] if x.strip() and not (x.startswith('#') and not re.match(r'^# ?[-=]{3,}|^# [a-z]{2,4}\b(?: \(|$)', x))), '#')
            if nxt.startswith('#'):
                continue
        out.append(l)
    return out


def leftovers(files):
    """Step 3: every data file but the ones of other slices."""
    skip = {'crops.txt', 'crop_seasons.txt', 'region_crops.txt', 'flowers.txt', 'flower_looks.txt', 'hybrids.txt', 'seed_ladder.txt', 'journey_chapters.txt', 'area_leads.txt',
            'repair_lines.txt', 'towns.txt', 'regions.txt', 'stop_jobs.txt', 'creatures_v2.txt', 'creatures_v2_lairs.txt', 'landmarks.txt', 'zones.txt', 'puzzle_pals.txt', 'puzzle_pal_boons.txt'}
    cut = set(SUB) | GONE
    words = {NAMES[s].lower() for s in cut} | {s.replace('-', ' ') for s in cut} | {'mate', 'hop', 'caper', 'sorrel petals'}
    pat = re.compile(r'(?<![\w-])(' + '|'.join(sorted(map(re.escape, words - KEEP_WORDS), key=len, reverse=True)) + r')(?:s|es)?(?![\w-])', re.I)
    slug = re.compile(r'(?<![\w-])(?:cut-|dried-)?(' + '|'.join(sorted(map(re.escape, cut), key=len, reverse=True)) + r')(?:-seed|-leaf)?(?=[:@,|;>]|$)')
    for p in sorted(DATA.glob('*.txt')):
        if p.name in skip or p.name.startswith(('pf_', 'trek_')):
            continue
        for l in files.get(p.name, rows(p.name)):
            hit = is_row(l) and (pat.search(l) or slug.search(l))
            if hit:
                print(f'LEFT  {p.name}: {hit[0]} << {l[:100]}')


if __name__ == '__main__':
    SUB, GONE, NAMES = load(sys.argv[1], Path(sys.argv[2]).read_text(encoding='utf-8'))
    files = drop_closed()
    files = {n: tidy(ls) for n, ls in files.items()}
    reword(files)
    leftovers(files)
    if '--write' in sys.argv:
        for name, lines in files.items():
            (DATA / name).write_text('\n'.join(lines), encoding='utf-8')
