#!/usr/bin/env python3
"""Finds something on the phone's screen by its text, in what "uiautomator dump" prints. Usage: ui.py <dump file> [text]
With a text: prints the middle of the smallest match (exact first, then the start, then anywhere) and exits 0, or exits 1. Without: lists every text."""
import re, sys
from xml.etree import ElementTree as E
s = open(sys.argv[1], encoding='utf-8', errors='replace').read()
i, j = s.find('<?xml'), s.rfind('</hierarchy>')
if i < 0 or j < 0: sys.exit(1)
n = [(x.get('text') or x.get('content-desc') or '', [int(v) for v in re.findall(r'\d+', x.get('bounds'))]) for x in E.fromstring(s[i:j + 12]).iter('node')]
if len(sys.argv) < 3:
    print(' | '.join(t for t, _ in n if t)); sys.exit()
w = sys.argv[2].lower()
for test in (lambda t: t == w, lambda t: t.startswith(w), lambda t: w in t):
    m = [b for t, b in n if test(t.lower().replace('\n', ' '))]
    if m:
        b = min(m, key=lambda b: (b[2] - b[0]) * (b[3] - b[1])); print((b[0] + b[2]) // 2, (b[1] + b[3]) // 2); sys.exit()
sys.exit(1)
