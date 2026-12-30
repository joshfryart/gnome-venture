"""Which pictures the five-region game never shows, so that pack_game.py can leave them out.
Two kinds are looked at, nothing else is ever left out:
  trail grounds   assets/img/trail/ground/<route id>-<section>[-r].png, of roads that are not in a fresh save any more
  region jigsaws  assets/img/jigsaw/<name>.jpg and its thumb, once no shipped file names them any more
A picture that a shipped .php, .js, .css, .json or .txt file names in full stays, whatever region it belongs to.
Stops the build (Stop) when a road of the save would be without a picture that its map asks for, or when a region we promise is not in the save."""
import json, os, re, sqlite3

IMG = 'game/assets/img/'
GROUND = re.compile(r'^' + IMG + r'trail/ground/(\d+)-(\d+)(-r)?\.png$')
JIGSAW = re.compile(r'^' + IMG + r'jigsaw/([a-z]+)(?:-thumb)?\.jpg$')
TEXT = ('.php', '.js', '.css', '.json', '.txt')

class Stop(Exception):
    pass

def region_codes(path):
    """The codes in keep_regions.txt; empty when there is no such file."""
    if not os.path.exists(path):
        return set()
    return {w for line in open(path, encoding='utf-8') for w in line.split('#')[0].split()}

def trail_maps(root, files):
    """{route id: [ground picture names its sections ask for]}, read from the same files as trail_art.php."""
    out = {}
    names = ['game/includes/data/trail_maps.json'] + sorted(f for f in files if re.match(r'game/includes/data/trail_maps/[^/]+\.json$', f))
    for n in names:
        d = json.load(open(os.path.join(root, n), encoding='utf-8'))
        for rid, r in d.get('routes', d).items():
            if str(rid).isdigit():
                out[int(rid)] = [f"{rid}-{i + 1}{'-r' if s.get('pic') == 'r' else ''}" for i, s in enumerate(r['sections'])]
    return out

def left_out(root, files, save, regions):
    """The set of files to leave out, and a list of lines that say what was decided."""
    if not regions:
        return set(), ['no regions listed: every picture is packed']
    db = sqlite3.connect('file:' + os.path.abspath(save) + '?mode=ro', uri=True)
    have = {c for c, in db.execute('SELECT code FROM regions')}
    roads = {i for i, in db.execute('SELECT id FROM routes')}
    db.close()
    if regions - have:
        raise Stop(f'the save has no region {sorted(regions - have)}: wrong save, or a wrong code in keep_regions.txt')
    if not roads:
        raise Stop('the save has no roads')
    say = [f'{len(have)} regions and {len(roads)} roads in the save']
    if have - regions:
        say.append(f'NOTE: the save also has {sorted(have - regions)}; their roads are in it, so their pictures are packed too')

    there, maps = set(files), trail_maps(root, files)
    lost = [n for r in sorted(roads) for n in maps.get(r, []) if f'{IMG}trail/ground/{n}.png' not in there]
    if lost:
        raise Stop(f'{len(lost)} trail pictures that kept roads need are not in git: {lost[:20]}')
    plain = sorted(r for r in roads if r not in maps)
    if plain:
        say.append(f'NOTE: roads without a map of their own (drawn the simple way): {plain[:20]}')

    text = '\n'.join(open(os.path.join(root, f), encoding='utf-8', errors='replace').read() for f in files if f.endswith(TEXT) and not f.endswith('trail_maps.json'))
    named = set(re.findall(r'(?<![\d-])\d+-\d+(?=-r\b|\b(?!-))', text))   # '314-2' in PHP, 314-2-r in the CSS
    words = set(re.findall(r'[a-z]+(?:-thumb)?\.jpg', text))
    out, saved_by_name = set(), []
    for f in files:
        if m := GROUND.match(f):
            if int(m[1]) not in roads:
                if f'{m[1]}-{m[2]}' in named: saved_by_name.append(f'{m[1]}-{m[2]}')
                else: out.add(f)
        elif m := JIGSAW.match(f):
            if m[1] + '.jpg' not in words: out.add(f)
    say.append(f'kept because a shipped file names them: {saved_by_name}')
    return out, say
