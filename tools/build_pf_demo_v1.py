#!/usr/bin/env python3
"""Builds the playable v1 DEMO (one HTML file, art inlined): the shipped puzzle-combat v1 (2.6.78) as a page you can play.
Nothing is re-implemented: the fight rules are tools/pfengine.js (the JS port of game/includes/pfboard.php, checked against it by tests/pfengine_js.sh), the pieces / creature decks / classes are the game's own
data files (dumped by tools/pfdemo_v1/dump_data.php), the stylesheets (style.css, pfight.css, pfv1.css) and the page scripts (pfparts.js, pfv1box.js, pfboardv1.js) are the game's own files.
tools/pfdemo_v1/ holds only the glue that plays the server: pfd.js (the deck model, port of pfdeck.php), views.js (the page markup, port of pfdeck_view.php + pfight_board_html), glue.js (requests, screens).
The game files are read from a git ref (default 51645514b = the 2.6.78 release merge) so the demo shows the shipped game even while the working copy is being changed: PFDEMO_GAME_REF=HEAD to use the latest commit.
Usage: python3 tools/build_pf_demo_v1.py [OUT.html] [DATA_OUT.json]   (run from anywhere; php needed for the data dump)"""
import atexit, base64, json, os, re, shutil, subprocess, sys, tempfile
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); os.chdir(R)
REF = os.environ.get('PFDEMO_GAME_REF', '51645514b')
TMP = tempfile.mkdtemp(prefix='pfdemo_'); atexit.register(shutil.rmtree, TMP, True)
NEED = ['game/includes', 'game/assets/style.css', 'game/assets/pfight.css', 'game/assets/pfv1.css', 'game/assets/pfx.js', 'game/assets/pfparts.js', 'game/assets/pfv1box.js', 'game/assets/pfboardv1.js',
        'game/assets/img/pfight/parts', 'game/assets/img/mini', 'game/assets/img/gnome', 'game/assets/img/ico', 'game/assets/img/ui', 'tools/pfengine.js']
subprocess.check_call('git archive %s %s | tar -x -C %s --exclude="*/img/pfight/edge-*" --exclude="*/img/pfight/piece-*"' % (REF, ' '.join(NEED), TMP), shell=True)
for f in subprocess.check_output(['git', 'ls-tree', '--name-only', REF, 'game/assets/img/pfight/']).decode().split():   # the small icons and the chip picture only
    if re.match(r'game/assets/img/pfight/(ico-[a-z]+(-s)?|chip-gnome|crown-boss)\.png$', f):
        os.makedirs(os.path.dirname(os.path.join(TMP, f)), exist_ok=True); open(os.path.join(TMP, f), 'wb').write(subprocess.check_output(['git', 'show', '%s:%s' % (REF, f)]))
OUT = sys.argv[1] if len(sys.argv) > 1 else 'claude/mockups/pf-demo-v1.html'
DATA_OUT = sys.argv[2] if len(sys.argv) > 2 else None
G = TMP + '/game/assets/'; IMG = G + 'img/'; P = IMG + 'pfight/'; PT = P + 'parts/'; D = 'tools/pfdemo_v1/'
def uri(path, mime='image/png'): return 'data:%s;base64,%s' % (mime, base64.b64encode(open(path, 'rb').read()).decode())
def js(o): return json.dumps(o, ensure_ascii=False, separators=(',', ':')).replace('</', '<\\/').replace('<!--', '<\\!--')
def rd(p): return open(p, encoding='utf-8').read()
esc = lambda t: t.replace('</script', '<\\/script')

data_json = subprocess.check_output(['php', D + 'dump_data.php', TMP]).decode()
if DATA_OUT: open(DATA_OUT, 'w').write(data_json)
data = json.loads(data_json)

# ---- art: the parts kit, the small icons, the creatures' mini pictures, the gnome's head
art = {}
for f in sorted(os.listdir(PT)):
    if f.endswith('.png'): art['parts/' + f] = uri(PT + f)
for f in sorted(os.listdir(PT + 'marks')):
    if f.endswith('.png') and re.match(r'(tag|rarity|mod)-', f): art['parts/marks/' + f] = uri(PT + 'marks/' + f)
for f in sorted(os.listdir(P)):
    if re.match(r'ico-[a-z]+(-s)?\.png$', f) or f in ('chip-gnome.png', 'crown-boss.png'): art[f] = uri(P + f)
for c in data['creatures']: art['mini-%s.png' % c['slug']] = uri(IMG + 'mini/mini-%s.png' % c['slug'])
from PIL import Image
import io
L = [Image.open(IMG + 'gnome/gnome-%s.png' % n).convert('RGBA') for n in ['body', 'face', 'beard', 'hat']]
im = Image.new('RGBA', L[0].size)
for l in L: im = Image.alpha_composite(im, l)
full = im.crop(im.getbbox()); fs = max(full.size); fq = Image.new('RGBA', (fs, fs)); fq.paste(full, ((fs - full.size[0]) // 2, 0))
b = io.BytesIO(); fq.resize((60, 60), Image.LANCZOS).save(b, 'PNG'); art['gnome.png'] = 'data:image/png;base64,' + base64.b64encode(b.getvalue()).decode()
# emoji -> the game's own SVG icons (emoji_icons.php swaps them on every page): only the emoji the demo's own text uses
texts = ''.join(rd(f) for f in [D + 'views.js', D + 'glue.js', D + 'page.html'])
ico = {}
for em, r in data['ico'].items():
    f = G + 'img/ico/%s.svg' % r[0]
    if em in texts and os.path.isfile(f): ico[em] = r; art['ico/%s.svg' % r[0]] = uri(f, 'image/svg+xml')
data['ico'] = ico
atlas = json.load(open(PT + 'atlas.json')); rim = json.load(open(PT + 'rim.json'))

# ---- css: the game's own files; images become data: URIs (the ones the pages use) or nothing
def css_urls(css, base):
    def sub(m):
        u = m.group(1).strip('\'"'); p = os.path.normpath(os.path.join(base, u))
        return 'url(%s)' % uri(p) if os.path.isfile(p) and (p.endswith('felt-umber.png') or p.endswith('button.png') or p.startswith(PT.rstrip('/'))) else 'url(data:,)'
    return re.sub(r'url\(([^)]*)\)', sub, css)
css = '\n'.join(css_urls(rd(G + f), G) for f in ['style.css', 'pfight.css', 'pfv1.css'])

# ---- css: keep only the rules the demo can use. style.css is the whole game's stylesheet (650 KB); every turn of the replay measures the board (pfboardv1.js fitBoard), and each of those
# forced style passes ran through all of it: at phone speed a turn's page took about 2x as long with the full sheet. A selector stays when every class and id in it is a word that appears
# in the demo's markup or scripts (or starts with a 'prefix-' those scripts build class names from); rules with no class or id (tags, :root, attributes) always stay.
def prune_css(css, used, prefixes):
    def sel_ok(sel):   # only the classes and ids outside brackets count (:is(.a, .b), :where(), :has(), :not() and [attr] lists keep the rule)
        sel = re.sub(r'\[[^\]]*\]|"[^"]*"|\'[^\']*\'', ' ', sel)
        while '(' in sel: sel2 = re.sub(r'\([^()]*\)', ' ', sel); sel = sel2 if sel2 != sel else sel.replace('(', ' ')
        for tok in re.findall(r'[.#](-?[A-Za-z_][\w-]*)', sel):
            if tok not in used and not any(tok.startswith(p) for p in prefixes): return False
        return True
    css = re.sub(r'/\*.*?\*/', '', css, flags=re.S)   # comments first (their words and braces are not selectors; base64 has no '*')
    out, i, n = [], 0, len(css)
    while i < n:
        j = css.find('{', i)
        if j < 0: break
        head = css[i:j].strip(); depth, k = 1, j + 1
        while k < n and depth:
            depth += {'{': 1, '}': -1}.get(css[k], 0); k += 1
        body = css[j + 1:k - 1]
        if head.startswith('@media') or head.startswith('@supports') or head.startswith('@layer'):
            inner = prune_css(body, used, prefixes)
            if inner.strip(): out.append(head + '{' + inner + '}')
        elif head.startswith('@'): out.append(head + '{' + body + '}')   # @keyframes, @font-face
        else:
            parts, dep, cur = [], 0, ''
            for ch in head:   # split the selector list on the commas outside brackets (.chips:has(> a, > button) is one selector)
                dep += {'(': 1, '[': 1, ')': -1, ']': -1}.get(ch, 0)
                if ch == ',' and dep == 0: parts.append(cur); cur = ''
                else: cur += ch
            sels = [x for x in (y.strip() for y in parts + [cur]) if x and sel_ok(x)]
            if sels: out.append(','.join(sels) + '{' + body.strip() + '}')
        i = k
    return '\n'.join(out)

src = {'pfx': rd(G + 'pfx.js'), 'pfparts': rd(G + 'pfparts.js'), 'pfv1box': rd(G + 'pfv1box.js'), 'pfboardv1': rd(G + 'pfboardv1.js')}
page = rd(D + 'page.html')
def put(mark, text):
    global page
    assert page.count(mark) == 1, mark; page = page.replace(mark, lambda m: text) if False else page.replace(mark, text)
put('/*DATA*/{}', js(data)); put('/*ART*/{}', js(art)); put('/*ATLAS*/{}', js(atlas)); put('/*RIM*/{}', js(rim))
for k, v in src.items(): put('/*SRC_%s*/' % k, esc(v))

put('/*ENGINE*/', esc(rd(TMP + '/tools/pfengine.js'))); put('/*PFD*/', esc(rd(D + 'pfd.js'))); put('/*VIEWS*/', esc(rd(D + 'views.js'))); put('/*GLUE*/', esc(rd(D + 'glue.js')))
scripts = ''.join(src.values()) + rd(D + 'pfd.js') + rd(D + 'views.js') + rd(D + 'glue.js') + rd(D + 'page.html') + rd(TMP + '/tools/pfengine.js')
used = set(re.findall(r'[A-Za-z_][\w-]*', scripts)) | {'game', 'dark'}
prefixes = tuple(sorted(set(re.findall(r'[\'"\s.]([A-Za-z][\w-]*)[\'"]\s*\+', scripts)) | set(re.findall(r'[\'"\s]([A-Za-z][\w]*(?:-[\w]+)*-)[\'"]', scripts))))   # 'L-' + layer, ' r' + rank: a class built by joining
css0 = len(css)
if not os.environ.get('PFDEMO_FULLCSS'): css = prune_css(css, used, prefixes)   # PFDEMO_FULLCSS=1: keep every rule (to compare the look)
print('css', css0 // 1024, '->', len(css) // 1024, 'KB')
put('/*CSS*/', css)
# the isometric table layer (game/assets/pftable.css + pftable.js, read from the working copy: it is opt-in in the game, always on in the demo; PFDEMO_NOTABLE=1 leaves it out)
notable = bool(os.environ.get('PFDEMO_NOTABLE'))
put('/*PFTCSS*/', '' if notable else rd('game/assets/pftable.css'))
gb = io.BytesIO(); full.resize((full.size[0] * 3, full.size[1] * 3), Image.NEAREST).save(gb, 'PNG')
fqq = Image.new('RGBA', (max(full.size) * 3,) * 2); fz = full.resize((full.size[0] * 3, full.size[1] * 3), Image.NEAREST); fqq.paste(fz, ((fqq.size[0] - fz.size[0]) // 2, fqq.size[1] - fz.size[1])); gb = io.BytesIO(); fqq.save(gb, 'PNG')
put('/*PFTART*/{}', js({'gnome': 'data:image/png;base64,' + base64.b64encode(gb.getvalue()).decode()}))
# the fight engine (rigged 2.5D gnome and creature): its scripts and the rig sheets for the demo's creatures
eng_js = ''.join(rd('game/assets/' + f) for f in ['fightrigs.js', 'fightarch.js', 'fightengine.js'])
sheets = {'gnome': uri('game/assets/img/fight/rig-gnome.png')}
for c in data['creatures']:
    f = 'game/assets/img/fight/rig-%s.png' % c['slug']
    if os.path.isfile(f): sheets[c['slug']] = uri(f)
put('/*PFTFE*/{}', js(sheets))
put('/*PFTENG*/', '' if notable else esc(eng_js))
put('/*PFTENGCSS*/', '' if notable else rd('game/assets/fightengine.css'))
put('/*PFT*/', '' if notable else esc(rd('game/assets/pftable.js')))
open(OUT, 'w', encoding='utf-8').write(page); print(OUT, len(page) // 1024, 'KB')
