#!/usr/bin/env python3
"""Packs the game for the app: every tracked file under game/, with smaller art, plus the app's server files, into one zip.
Usage: pack_game.py <repo folder> <out.zip> [fresh save.sqlite]
With a fresh save (fresh_save.sh) the trail pictures of roads that are not in it stay out: see keep_art.py and keep_regions.txt. Without one all are packed.
Art keeps its .png name (pages and PHP code ask for it by name) but holds WebP: the same pixels for sprites, a half-size softer picture for the
big trail grounds. The admin's style guide PDF stays out. The website's files are not touched."""
import io, os, re, subprocess, sys, zipfile
from concurrent.futures import ProcessPoolExecutor
from PIL import Image
import keep_art

GROUND = 'game/assets/img/trail/ground/'
SKIP = re.compile(r'^game/(data|uploads)/|(^|/)config\.php$|^game/assets/guides/.*\.pdf$|\.(sqlite|log|sql)')

def one(a):
    root, rel = a
    raw = open(os.path.join(root, rel), 'rb').read()
    if not rel.endswith('.png'):
        return rel, raw, zipfile.ZIP_DEFLATED
    try:
        im = Image.open(io.BytesIO(raw)); im.load()
        if getattr(im, 'n_frames', 1) > 1:
            return rel, raw, zipfile.ZIP_STORED
        o = io.BytesIO()
        if rel.startswith(GROUND):
            im = im.convert('RGB').resize((im.width // 2, im.height // 2), Image.LANCZOS)
            im.save(o, 'WEBP', quality=45, method=6)
        else:
            alpha = im.mode in ('RGBA', 'LA', 'PA') or 'transparency' in im.info
            im.convert('RGBA' if alpha else 'RGB').save(o, 'WEBP', lossless=True, quality=90, method=5, exact=True)
        b = o.getvalue()
        return rel, (b if len(b) < len(raw) else raw), zipfile.ZIP_STORED
    except Exception as e:
        print('kept as it is:', rel, e, file=sys.stderr)
        return rel, raw, zipfile.ZIP_STORED

def main():
    root, out = os.path.abspath(sys.argv[1]), sys.argv[2]
    files = subprocess.run(['git', '-C', root, 'ls-files', '-z', 'game'], check=True, capture_output=True, text=True).stdout.split('\0')
    files = [f for f in files if f and not SKIP.search(f)]
    new = subprocess.run(['git', '-C', root, 'ls-files', '-o', '--exclude-standard', 'game'], check=True, capture_output=True, text=True).stdout.split('\n')[:-1]
    if new: sys.exit(f'STOP: {len(new)} files under game/ are not in git, so they would be missing in the app: {new[:20]}')
    if len(sys.argv) > 3:
        try:
            drop, say = keep_art.left_out(root, files, sys.argv[3], keep_art.region_codes(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'keep_regions.txt')))
        except keep_art.Stop as e:
            sys.exit(f'STOP: {e}')
        print(*say, f'left out: {len(drop)} pictures, {sum(os.path.getsize(os.path.join(root, f)) for f in drop) / 1e6:.1f} MB in the repo', sep='\n')
        files = [f for f in files if f not in drop]
    before = sum(os.path.getsize(os.path.join(root, f)) for f in files)
    with ProcessPoolExecutor(int(os.environ.get('WORKERS') or 0) or None) as ex, zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        n = 0
        for rel, b, how in ex.map(one, [(root, f) for f in files], chunksize=32):
            z.writestr(zipfile.ZipInfo(rel, (2026, 1, 1, 0, 0, 0)), b, how); n += 1
        for f in ('prepend.php', 'router.php', 'first_run.php', 'import_live.php', 'save_tool.php', 'php.ini'):
            z.write(os.path.join(root, 'android/server', f), 'server/' + f)
    print(f'{n} files, {before / 1e6:.1f} MB in the repo, {os.path.getsize(out) / 1e6:.1f} MB packed')

if __name__ == '__main__':
    main()
