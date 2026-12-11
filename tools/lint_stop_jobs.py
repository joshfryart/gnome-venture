#!/usr/bin/env python3
"""Lint the stop-job data: stop_menu.txt, stop_jobs.txt and stop_acts_sig.txt (claude/plan-stop-jobs.md section 2).

Usage: tools/lint_stop_jobs.py STOPS.json ITEM_SLUGS.txt [--data DIR] [--quiet]
  STOPS.json     = the stops in scope, by region code: {"NA": [{"slug":, "name":, "kind":, "type":, "ruined":}, ...], ...}
                   (dump of a fresh install: villages and havens that are stops, each with its stop type).
  ITEM_SLUGS.txt = "slug|category|name" lines (dump of the items table), as tools/lint_stop_acts.py takes it.
  --data DIR     = folder with the data files (default game/includes/data).

Checks
  menu   one row per stop, none for anything else, 3 columns.
         signature: an act that exists, kind check (2 or 3 approaches, none at difficulty 0) / pick / power / contest, when "-", tier 0,
           types include the stop's type, region blank or including the stop's region, not an answer act, used by ONE stop in the whole game.
         special: same kinds, when holds a dp / se / we condition with known values, tier 0, type and region fit, at most 2 stops per region,
           not the same act as a signature.
  jobs   one row per stop, 6 columns. thing starts with "the ", at most 40 characters, not twice in one region.
         3 stages "title ~ stat:label ; stat:label": 2 or 3 approaches, known stats, no stat twice in a stage, title 1-40, label 1-28.
         done line: one sentence, at most 120 characters with {place} filled in, no other {token}.
  sg_    stop_acts_sig.txt passes tools/lint_stop_acts.py (15 columns, spec per kind, real item slugs, no slug shipped in another act file),
         slug is sg_<region code>_..., every row is used by a menu row, its one type and its region are those of the stop(s) that use it,
         a contest blurb that says "A beats B" with the exact move names says it the way stop_do() plays it (each move beats the one before it).
  text   no em or en dashes, no straight apostrophes or quotes in player text, no "|" in text (= the column counts above).
Prints the problems and a count summary; exit 1 if there is any problem."""
import json, os, re, subprocess, sys
from collections import Counter, defaultdict

HERE = os.path.dirname(os.path.abspath(__file__))
STATS = {'grit', 'nimble', 'hardiness', 'lore', 'sense', 'charm', 'luck'}
KINDS = {'check', 'pick', 'power', 'contest'}
ANSWER = {'mend_board', 'tidy_yard', 'fill_shelf', 'hang_lanterns', 'host_table'}
COND = {'dp': {'dawn', 'day', 'dusk', 'night'}, 'se': {'spring', 'summer', 'autumn', 'winter'},
        'we': {'sun', 'cloud', 'rain', 'storm', 'snow', 'frost', 'fog', 'wind', 'heat'}}
ACT_FILES = ('stop_acts.txt', 'stop_acts_regional.txt', 'stop_acts_waves.txt', 'stop_acts_living.txt')
SIG_FILE = 'stop_acts_sig.txt'
BAD_CHARS = {'—': 'em dash', '–': 'en dash', "'": 'straight apostrophe', '"': 'straight quote'}


def rows(path):
    out = []
    if not os.path.exists(path): return out
    for n, l in enumerate(open(path, encoding='utf-8'), 1):
        l = l.strip()
        if l and not l.startswith('#'): out.append((n, [x.strip() for x in l.split('|')]))
    return out


def text_ok(t):
    return [name for ch, name in BAD_CHARS.items() if ch in t]


def cond_problem(when):
    """None when `when` is a dp / se / we condition with known values."""
    if when in ('', '-'): return 'has no condition'
    for part in when.split('/'):
        k, _, v = part.partition('=')
        if k not in COND: return f'condition key {k!r}'
        vals = [x for x in v.split(',') if x]
        if not vals or any(x not in COND[k] for x in vals): return f'condition value in {part!r}'
    return None


def act_problems(a, stop, code, special):
    """Why act row `a` (15 columns, padded) may not be this stop's signature / special."""
    bad = []
    slug, types, when, tier, kind, spec, region = a[0], a[3], a[4], a[5], a[6], a[8], a[14]
    if slug in ANSWER: bad.append('is an answer act')
    if kind not in KINDS: bad.append(f'kind {kind} is retired at job places')
    if kind == 'check':
        opts = [o.split(':', 2) for o in spec.split(';') if o.strip()]
        if not 2 <= len(opts) <= 3: bad.append(f'check with {len(opts)} approaches (needs 2 or 3)')
        if any(len(o) != 3 or not o[1].isdigit() or int(o[1]) <= 0 for o in opts): bad.append('check approach at difficulty 0 or malformed')
        if any(len(o) == 3 and o[0] not in STATS for o in opts): bad.append('check stat unknown')
    if tier != '0': bad.append(f'tier {tier} (must be 0)')
    ts = [t.strip() for t in types.split(',')]
    if stop['type'] not in ts and 'any' not in ts: bad.append(f'types {types} do not include {stop["type"]}')
    rg = [x.strip() for x in region.split(',') if x.strip()]
    if rg and code not in rg: bad.append(f'region {region} does not include {code}')
    if special:
        p = cond_problem(when)
        if p: bad.append(p)
    elif when != '-': bad.append(f'when {when} (a signature must be "-")')
    return bad


def main():
    args = [a for a in sys.argv[1:] if not a.startswith('--')]
    if len(args) < 2 or '-h' in sys.argv or '--help' in sys.argv:
        print(__doc__); sys.exit(2)
    data = os.path.join(HERE, '..', 'game', 'includes', 'data')
    if '--data' in sys.argv:
        data = sys.argv[sys.argv.index('--data') + 1]
        args = [a for a in args if a != data]
    stops_path, items_path = args[0], args[1]
    by_region = json.load(open(stops_path, encoding='utf-8'))
    stops, region_of = {}, {}
    for code, lst in by_region.items():
        for s in lst:
            stops[s['slug']] = s; region_of[s['slug']] = code
    bad = []
    def err(where, m): bad.append(f'{where}: {m}')

    # every act row of the game, by slug
    acts, shipped_in = {}, {}
    for f in ACT_FILES + (SIG_FILE,):
        for n, r in rows(os.path.join(data, f)):
            if len(r) < 12: continue
            r = r + [''] * (15 - len(r))
            if f == SIG_FILE and r[0] in acts: err(f'{SIG_FILE}:{n} {r[0]}', f'slug already in {shipped_in[r[0]]}')
            acts.setdefault(r[0], r); shipped_in.setdefault(r[0], f)

    # ---- stop_menu.txt
    menu, sig_used, sp_used = {}, defaultdict(list), defaultdict(list)
    for n, r in rows(os.path.join(data, 'stop_menu.txt')):
        w = f'stop_menu.txt:{n} {r[0]}'
        if len(r) != 3: err(w, f'{len(r)} columns (needs 3)'); continue
        loc, sig, sp = r
        if loc not in stops: err(w, 'not a stop in scope'); continue
        if loc in menu: err(w, 'second menu row for this stop'); continue
        menu[loc] = (sig, sp)
        code = region_of[loc]
        if sig not in acts: err(w, f'signature {sig} is not an act')
        else:
            for p in act_problems(acts[sig], stops[loc], code, False): err(w, f'signature {sig}: {p}')
            sig_used[sig].append(loc)
        if sp in ('', '-'):
            if sp == '': err(w, 'special is empty (use "-")')
        elif sp not in acts: err(w, f'special {sp} is not an act')
        else:
            for p in act_problems(acts[sp], stops[loc], code, True): err(w, f'special {sp}: {p}')
            sp_used[sp].append(loc)
    for loc in stops:
        if loc not in menu: err(f'stop_menu.txt {loc}', 'stop has no menu row')
    for sig, locs in sig_used.items():
        if len(locs) > 1: err(f'stop_menu.txt {sig}', f'signature used by {len(locs)} stops: {", ".join(locs)}')
        if sig in sp_used: err(f'stop_menu.txt {sig}', 'used as a signature and as a special')
    for sp, locs in sp_used.items():
        for code, n in Counter(region_of[l] for l in locs).items():
            if n > 2: err(f'stop_menu.txt {sp}', f'special shared by {n} stops in {code} (at most 2)')

    # ---- stop_jobs.txt
    jobs, things = {}, defaultdict(list)
    for n, r in rows(os.path.join(data, 'stop_jobs.txt')):
        w = f'stop_jobs.txt:{n} {r[0]}'
        if len(r) != 6: err(w, f'{len(r)} columns (needs 6: a "|" in text?)'); continue
        loc, thing, done = r[0], r[1], r[5]
        if loc not in stops: err(w, 'not a stop in scope'); continue
        if loc in jobs: err(w, 'second job row for this stop'); continue
        jobs[loc] = r
        if not thing.startswith('the ') or len(thing) <= 4: err(w, f'thing must start with lower-case "the": {thing}')
        if len(thing) > 40: err(w, f'thing is {len(thing)} characters (at most 40)')
        things[(region_of[loc], thing.lower())].append(loc)
        for i, st in enumerate(r[2:5], 1):
            if st.count('~') != 1: err(w, f'stage {i}: needs one "~" between title and approaches'); continue
            title, _, aps = [x.strip() for x in st.partition('~')]
            if not 1 <= len(title) <= 40: err(w, f'stage {i}: title is {len(title)} characters (1 to 40)')
            aps = [a.strip() for a in aps.split(';')]
            if not 2 <= len(aps) <= 3: err(w, f'stage {i}: {len(aps)} approaches (needs 2 or 3)')
            seen = []
            for a in aps:
                stat, sep, label = a.partition(':')
                stat, label = stat.strip(), label.strip()
                if not sep or stat not in STATS: err(w, f'stage {i}: unknown stat in "{a}"'); continue
                if stat in seen: err(w, f'stage {i}: stat {stat} twice')
                seen.append(stat)
                if not 1 <= len(label) <= 28: err(w, f'stage {i}: label "{label}" is {len(label)} characters (1 to 28)')
                if ':' in label or '~' in label: err(w, f'stage {i}: ":" or "~" inside label "{label}"')
        filled = done.replace('{place}', stops[loc]['name'])
        if not done: err(w, 'no done line')
        if len(filled) > 120: err(w, f'done line is {len(filled)} characters with the place name (at most 120)')
        if re.search(r'[{}]', filled): err(w, 'done line has a token other than {place}')
        if done and done[-1] not in '.!?': err(w, 'done line does not end a sentence')
        if len(re.findall(r'[.!?](?=\s+\S)', filled)) > 0: err(w, 'done line is more than one sentence')
        for t in r[1:]:
            for name in text_ok(t): err(w, f'{name} in text')
    for loc in stops:
        if loc not in jobs: err(f'stop_jobs.txt {loc}', 'stop has no job row')
    for (code, thing), locs in things.items():
        if len(locs) > 1: err(f'stop_jobs.txt {code}', f'"{thing}" is the thing at {len(locs)} stops: {", ".join(locs)}')

    # ---- stop_acts_sig.txt
    sig_path = os.path.join(data, SIG_FILE)
    sig_rows = rows(sig_path)
    lint = os.path.join(HERE, 'lint_stop_acts.py')
    also = ','.join(os.path.join(data, f) for f in ('stop_acts_waves.txt', 'stop_acts_living.txt') if os.path.exists(os.path.join(data, f)))
    if sig_rows or os.path.exists(sig_path):
        cmd = [sys.executable, lint, sig_path, items_path, '--region', '--prefix', 'sg_'] + (['--also', also] if also else [])
        res = subprocess.run(cmd, capture_output=True, text=True)
        if res.returncode != 0:
            for l in (res.stdout + res.stderr).splitlines()[1:]: err('lint_stop_acts.py', l.strip())
    else: err(SIG_FILE, 'file missing')
    new_by_kind, new_special = Counter(), 0
    for n, r in sig_rows:
        w = f'{SIG_FILE}:{n} {r[0]}'
        if len(r) != 15: err(w, f'{len(r)} columns (needs 15: a "|" in text?)'); continue
        slug, name, types, when, kind, spec, blurb, region = r[0], r[1], r[3], r[4], r[6], r[8], r[11], r[14]
        if not re.fullmatch(r'sg_' + re.escape(region.lower()) + r'_[a-z0-9_]+', slug): err(w, f'slug must be sg_{region.lower()}_...')
        if kind not in KINDS: err(w, f'kind {kind}')
        if kind == 'check':
            opts = [o.split(':', 2) for o in spec.split(';') if o.strip()]
            if not 2 <= len(opts) <= 3 or any(len(o) != 3 or not o[1].isdigit() or int(o[1]) <= 0 for o in opts):
                err(w, 'check needs 2 or 3 approaches, none at difficulty 0')
        users = sig_used.get(slug, []) + sp_used.get(slug, [])
        if not users: err(w, 'no menu row uses this act')
        for loc in users:
            if types != stops[loc]['type']: err(w, f'types {types}: must be only {stops[loc]["type"]}, the type of {loc}')
            if region != region_of[loc]: err(w, f'region {region}: {loc} is in {region_of[loc]}')
        if when == '-' and slug in sp_used: err(w, 'used as a special but has no condition')
        if when != '-':
            new_special += 1
            p = cond_problem(when)
            if p: err(w, p)
        new_by_kind[kind] += 1
        for t in (name, blurb, r[12], r[13], spec):
            for nm in text_ok(t): err(w, f'{nm} in text')
        if kind == 'contest':
            m = re.search(r'moves=([^;]+)', spec)
            mv = [x.strip().lower() for x in (m.group(1) if m else '').split('/')]
            if len(mv) == 3:
                wins = {(mv[1], mv[0]), (mv[2], mv[1]), (mv[0], mv[2])}   # stop_do(): (mine - theirs) % 3 == 1 wins
                for clause in re.split(r'[.,;:!?]|\band\b', blurb.lower()):
                    at = sorted((m2.start(), x) for x in mv for m2 in [re.search(r'\b' + re.escape(x) + r'\b', clause)] if m2)
                    if len(at) == 2 and (at[0][1], at[1][1]) not in wins:
                        err(w, f'blurb says "{clause.strip()}" but the game plays {at[1][1]} beats {at[0][1]}')

    # ---- summary
    nsig_new = sum(1 for s in sig_used if s.startswith('sg_'))
    print(f'{len(stops)} stops in scope; menu rows {len(menu)}, job rows {len(jobs)}, sg_ rows {len(sig_rows)}')
    print(f'signatures: {len(sig_used)} ({nsig_new} new sg_, {len(sig_used) - nsig_new} reused); kinds: '
          + ', '.join(f'{k} {n}' for k, n in sorted(Counter(acts[s][6] for s in sig_used).items())))
    nsp = sum(len(v) for v in sp_used.values())
    print(f'specials: {nsp} stops have one, {len(sp_used)} different acts ({sum(1 for s in sp_used if s.startswith("sg_"))} new sg_); '
          f'new sg_ rows by kind: ' + ', '.join(f'{k} {n}' for k, n in sorted(new_by_kind.items())) + f' ({new_special} of them specials)')
    if '--quiet' not in sys.argv:
        for code in by_region:
            locs = [s['slug'] for s in by_region[code]]
            ks = Counter(acts[menu[l][0]][6] for l in locs if l in menu and menu[l][0] in acts)
            print(f'  {code:5} {len(locs):2} stops, specials {sum(1 for l in locs if l in menu and menu[l][1] not in ("", "-")):2}, signature kinds: '
                  + ', '.join(f'{k} {n}' for k, n in sorted(ks.items())))
    print(f'{len(bad)} problems')
    for b in bad: print('  ' + b)
    sys.exit(1 if bad else 0)


if __name__ == '__main__':
    main()
