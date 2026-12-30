#!/usr/bin/env python3
"""Cuts the 203 crops and 168 flowers of fourteen regions to the 109 crops, 43 flowers and 7 hybrids of the five.
Usage: crop_cut.py <audit/crops.tsv>     (from the repo root; run it again and nothing changes)

Writes includes/data/crops5.txt and region_crops.txt from the tables below; drops cut rows from crops, crop_seasons, flowers, flower_looks and hybrids;
writes the G rows of seed_ladder.txt (what opens each plant); takes cut slugs out of the lists in catalog.php, climate.php and nutrients.php.
All other data files are cut by ref_cut.py with the same rule."""
import csv
import re
import sys

INC = 'game/includes/'
DATA = INC + 'data/'
CROPS = {   # home: start on the shelf, repair and late in the order they open
    'ALL': ('radish lettuce carrot tomato onion potato pea mint strawberry sunflower white-clover wheat',
            'beet cucumber spinach green-bean garlic basil dill pumpkin cabbage thyme', ''),
    'NA': ('oats lentil kale wild-rice apple', 'raspberry bell-pepper plum buckwheat sorrel cherry pear elderberry grape', 'blueberry cranberry pecan'),
    'NWE': ('leek rye barley rhubarb fava-bean', 'brussels-sprouts lingonberry blackcurrant oregano fig olive lemon apricot chestnut', 'cloudberry hazelnut walnut'),
    'CA': ('corn black-bean chili-pepper chickpea amaranth', 'peanut eggplant cumin okra sesame nopal papaya date pomegranate', 'cacao vanilla saffron almond pistachio'),
    'CB': ('sweet-potato taro coconut lime warrigal-greens', 'pineapple yam banana pandanus sugarcane breadfruit mango kiwi rambutan', 'macadamia kava finger-lime'),
    'SA': ('quinoa rice kangkong lemongrass mung-bean', 'ginger passion-fruit turmeric daikon napa-cabbage bamboo-shoot dragon-fruit persimmon tea', 'coffee cinnamon durian'),
}
OPENS = ('start', 'repair', 'late')
SLEEPS = {'kale': 1, 'taro': 1, 'coconut': 3, 'kangkong': 1, 'leek': 1, 'lime': 2}   # two quick crops in every start set
ANNUAL = {'mint', 'strawberry', 'thyme', 'oregano', 'lemongrass'}   # ready after 1 sleep: replanting beats waiting 3 sleeps for a regrowth
WINTER = {'rye', 'barley', 'lentil', 'kale'}
ROOT = set('radish carrot onion beet garlic leek daikon potato sweet-potato taro yam ginger turmeric kava'.split())
LEAF = set('lettuce spinach cabbage kale rhubarb brussels-sprouts amaranth warrigal-greens kangkong napa-cabbage bamboo-shoot'.split())
FLOWER_FIRST = {'NA': 'goldenrod', 'NWE': 'heather', 'CA': 'marigold', 'CB': 'frangipani', 'SA': 'passionflower'}   # the story asks for these first
FLOWER_MOVED = ['lavender', 'damask-rose', 'chamomile']   # to Mistmoor
HYBRIDS = {'pluot', 'nessberry', 'pomato', 'kalette', 'raphanobrassica', 'triticale', 'tritordeum'}
CLIMB = {'NA': 0, 'NWE': 1, 'CA': 2, 'CB': 3, 'SA': 4}


def read(name):
    with open(name, encoding='utf-8') as f:
        return f.read().split('\n')


def write(name, lines):
    with open(name, 'w', encoding='utf-8') as f:
        f.write('\n'.join(lines).rstrip('\n') + '\n')


def is_row(line):
    return line.strip() != '' and line[0] != '#' and '|' in line


def keep_rows(name, keep, change=lambda c: c):
    write(name, ['|'.join(change(l.split('|'))) if is_row(l) else l for l in read(name) if not is_row(l) or l.split('|')[0] in keep])


def sleeps(slug, minutes):
    if slug in SLEEPS:
        return SLEEPS[slug]
    return 1 if minutes <= 20 else 2 if minutes <= 45 else 3 if minutes <= 90 else 4 if minutes <= 180 else 6


def family(slug, kind):
    if kind in ('legume', 'cover'):
        return 'healer'
    if slug in ROOT:
        return 'root'
    return 'leaf' if slug in LEAF or kind == 'herb' else 'fruit'


def flowers(tsv):
    """{region: its flowers in opening order}: the 8 most used of its 12 (a tie keeps the order of the table), the story's own first."""
    out = {}
    for code in CLIMB:
        rows = [r for r in tsv.values() if r['kind'] == 'flower' and r['regions'] == code + ':flower']
        slugs = [r['slug'] for r in sorted(rows, key=lambda r: -int(r['uses']))[:8]]
        slugs.remove(FLOWER_FIRST[code])
        out[code] = [FLOWER_FIRST[code]] + (FLOWER_MOVED if code == 'NWE' else []) + slugs
    return out


def gate(home, opens, order):
    """What opens a crop (the place key) and how many different plants harvested open it as well (0 = only the place)."""
    if home == 'ALL':
        if opens == 'start':
            return '', 0
        rubble = {7: 1, 10: 1, 8: 2, 9: 3}
        return ('garden:clear:%d' % rubble[order] if order in rubble else 'NA:clear:%d' % order), 10 + 2 * order
    if opens == 'start':
        return home + ':arrive', 0
    if opens == 'repair':
        key = 'stock:%d' % order if order <= 6 else 'beat:%d' % {7: 25, 8: 50, 9: 75}[order]
    else:
        key, order = ('great' if order <= 2 else 'beat:100'), order + 9
    return home + ':' + key, 14 + 20 * CLIMB[home] + 3 * order


def flower_gate(home, order, total):
    if order <= 2:
        return home + ':arrive', 0
    beat = (order - 3) // ((total - 2) // 3)
    return '%s:beat:%d' % (home, (25, 50, 75)[beat]), 14 + 20 * CLIMB[home] + 3 * (7 + beat)


def trim_php(name, cut):
    """Take cut slugs out of quoted lists, 'slug' => value pairs and space-separated constants."""
    s = '\n'.join(read(name))
    any_cut = '(?:' + '|'.join(sorted(map(re.escape, cut), key=len, reverse=True)) + ')'
    val = r"(?:'(?:[^'\\]|\\.)*'|\"[^\"]*\"|\d+)"
    s = re.sub(r"'" + any_cut + r"' => " + val + r",[ ]?", '', s)

    def lists(m):
        body = re.sub(r"'" + any_cut + r"'(?:,[ ]?|(?=\]))", '', m.group(0))
        return re.sub(r",\s*\]", ']', body)
    s = re.sub(r"(?:const [A-Z_]+|\$notRaw) = \['[^\]=]*\];", lists, s)

    def words(m):
        return re.sub(r'(?<![\w-])' + any_cut + r'(?![\w-]) ?', '', m.group(0))
    s = re.sub(r"const CLIMATE_[A-Z]+_CROPS = [^;]*;", words, s)
    write(name, [l.rstrip() for l in s.split('\n') if l.strip() != "''" and l.strip() != ". ''"])


def main():
    tsv = {r['slug']: r for r in csv.DictReader(open(sys.argv[1], encoding='utf-8'), delimiter='\t')}
    crop = {}   # slug: (home, opens, order)
    for home, sets in CROPS.items():
        for opens, slugs in zip(OPENS, sets):
            for i, slug in enumerate(slugs.split()):
                assert slug not in crop and tsv[slug]['proposal'] == 'KEEP', slug
                crop[slug] = (home, opens, i + 1)
    blooms = flowers(tsv)
    flower_home = {s: code for code, l in blooms.items() for s in l}
    assert len(crop) == 109 and len(flower_home) == 43

    write(DATA + 'crops5.txt', [
        '# The 109 crops of the five regions (made by tools/rework/crop_cut.py). Read by includes/crops5.php.',
        '# slug | home (ALL = everywhere) | opens (start, repair, late) | order it opens in | sleeps until ripe | family (leaf, root, fruit, healer)',
    ] + ['|'.join((s, h, o, str(n), str(sleeps(s, int(tsv[s]['grow_min']))), family(s, tsv[s]['kind']))) for s, (h, o, n) in crop.items()])
    write(DATA + 'region_crops.txt', [
        '# Region | tier | crops   (made by tools/rework/crop_cut.py. staple = the start crops, on the shelf when you arrive; uncommon = opened by',
        '# repairs, in this order; treasure = the late crops: the Great Repair opens two, 100% the rest, and each gives a permanent stat bonus once)',
    ] + ['%s|%s|%s' % (h, t, ','.join(l.split())) for h, sets in CROPS.items() if h != 'ALL' for t, l in zip(('staple', 'uncommon', 'treasure'), sets)])

    keep_rows(DATA + 'crops.txt', crop, lambda c: c[:4] + ['0' if c[0] in ANNUAL else c[4]] + c[5:])
    keep_rows(DATA + 'crop_seasons.txt', crop,
              lambda c: [c[0], c[1] + ',winter' if c[0] in WINTER and c[1] and 'winter' not in c[1] else c[1]] + c[2:])
    keep_rows(DATA + 'flower_looks.txt', flower_home)
    keep_rows(DATA + 'hybrids.txt', HYBRIDS)
    rows = {l.split('|')[0]: l.split('|') for l in read(DATA + 'flowers.txt') if is_row(l)}
    write(DATA + 'flowers.txt', ['# slug | Name | Region code | tier | perennial | pollinator | flavour  (in the order they open: 2 when you arrive, the rest at 25, 50 and 75% mended)']
          + ['|'.join(rows[s][:2] + [code] + rows[s][3:]) for code, l in blooms.items() for s in l])

    gates = ['G|%s|%s|%d' % ((s,) + gate(*v)) for s, v in crop.items()] \
        + ['G|%s|%s|%d' % ((s,) + flower_gate(code, i + 1, len(l))) for code, l in blooms.items() for i, s in enumerate(l)]
    write(DATA + 'seed_ladder.txt', [
        '# What opens a seed. Made by tools/rework/crop_cut.py.',
        '#',
        '# G | plant | place key | harvests     read by includes/crops5.php (crop5_open, crop5_unlock_line)',
        "#   place key '' = always. <code>:arrive = the region is open; <code>:stock:N = its Nth Stock; <code>:beat:P = P% mended; <code>:great = its Great Repair;",
        '#   NA:clear:N = the Nth Clear in the Maplewold; garden:clear:N = the Nth rubble clear in the garden.',
        '#   harvests = the fallback: so many different plants harvested open it too (0 = no fallback). Nobody can get stuck.',
        '#',
        "# H | gate | plants     the shelf of Twigg's before the place keys are read (includes/seed_ladder.php); a seed not listed gets m4",
        '# F | area | plants     the first shelf of a region town',
        '',
        'H||' + ','.join(CROPS['ALL'][0].split() + CROPS['NA'][0].split() + blooms['NA'][:2]),
        'H|m1|beet,cucumber,spinach,green-bean,garlic,basil',
        'H|m2|dill,thyme,pumpkin,cabbage', '',
    ] + ['F|%s|%s' % (code, ','.join(CROPS[code][0].split() + blooms[code][:2])) for code in CLIMB] + [''] + gates)

    kept = set(crop) | set(flower_home)
    cut = {s for s, r in tsv.items() if s not in kept and r['kind'] != 'gatherable' and r['kind'] != 'hybrid' and r['proposal'] != 'KEEP'}
    for name in ('catalog.php', 'climate.php', 'nutrients.php'):
        trim_php(INC + name, cut)
    print('%d crops, %d flowers, %d hybrids; %d plants cut' % (len(crop), len(flower_home), len(HYBRIDS), len(cut)))


main()
