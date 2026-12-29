"""Puts the screenshots of a run on small sheets and prints them as base64 WebP, so the job log alone shows how the game looks.
Usage: sheet.py <folder>"""
import base64, io, pathlib, sys
from PIL import Image
shots = [Image.open(p).convert('RGB') for p in sorted(pathlib.Path(sys.argv[1]).rglob('*.png'))]
for n in range(0, len(shots), 4):
    row = [s.resize((400, s.height * 400 // s.width)) for s in shots[n:n + 4]]
    sheet = Image.new('RGB', (410 * len(row), max(s.height for s in row)), 'white')
    for i, s in enumerate(row):
        sheet.paste(s, (410 * i, 0))
    b = io.BytesIO()
    sheet.save(b, 'WEBP', quality=60)
    print(f'SHEET {n // 4} ' + base64.b64encode(b.getvalue()).decode())
