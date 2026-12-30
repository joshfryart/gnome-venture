"""Puts the screenshots of a run on small sheets and prints them as base64 WebP, so the job log alone shows how the game looks.
The four main pictures (garden, here, a fight, the world: folder four/) come first and large, then the sideways ones, then the upright ones. Usage: sheet.py <folder>"""
import base64, io, pathlib, sys
from PIL import Image

def sheet(name, shots, across, wide, quality):
    rows = [shots[n:n + across] for n in range(0, len(shots), across)]
    high = [max(s.height * wide // s.width for s in r) for r in rows]
    im = Image.new('RGB', ((wide + 10) * min(across, len(shots)), sum(high) + 10 * len(rows)), 'white')
    y = 0
    for r, h in zip(rows, high):
        for i, s in enumerate(r):
            im.paste(s.resize((wide, s.height * wide // s.width)), ((wide + 10) * i, y))
        y += h + 10
    b = io.BytesIO()
    im.save(b, 'WEBP', quality=quality)
    print(f'SHEET {name} ' + base64.b64encode(b.getvalue()).decode())

four, wide, tall = [], [], []
for p in sorted(pathlib.Path(sys.argv[1]).rglob('*.png')):
    try:
        im = Image.open(p).convert('RGB')
    except OSError:
        continue   # a picture that was cut off
    (four if p.parent.name == 'four' else wide if im.width > im.height else tall).append(im)
if four: sheet('four', four, 2, 844, 70)
for n in range(0, len(wide), 9): sheet(f'sideways-{n // 9}', wide[n:n + 9], 3, 400, 60)
for n in range(0, len(tall), 5): sheet(f'upright-{n // 5}', tall[n:n + 5], 5, 300, 60)
