/* The Puzzle box page of the five regions (includes/pbox5.php): Box, Collection and Jeff's stall drawn from one state. Every change is one post that answers with the new state. */
(function () {
  'use strict';
  var root = document.getElementById('pb5'), dataEl = document.getElementById('pb5data');
  if (!root || !dataEl || root._on) return;
  root._on = true;
  var D = JSON.parse(dataEl.textContent), S = D.S, body = root.querySelector('.body'), says = root.querySelector('.says');
  var tab = root.dataset.tab, ROM = ['', 'I', 'II', 'III', 'IV'], TYPES = ['hurt', 'guard', 'heal', 'charm', 'soothe', 'trick', 'item'];
  var filter = '', sel = '', swap = '', panel = '', group = '', csel = '', psel = '', busy = false, loaded = {};

  // ---------- small helpers ----------
  function el(tag, cls, kids) {
    var n = document.createElement(tag); if (cls) n.className = cls;
    [].concat(kids == null ? [] : kids).forEach(function (k) { if (k != null && k !== false) n.append(k); });
    return n;
  }
  function img(rel, cls, alt) { var i = el('img', cls); i.src = /^(\/|http)/.test(rel) ? rel : D.img + rel; i.alt = alt || ''; i.decoding = 'async'; return i; }
  function btn(cls, kids, fn, label) { var b = el('button', cls, kids); b.type = 'button'; if (fn) b.addEventListener('click', fn); else b.disabled = true; if (label) b.setAttribute('aria-label', label); return b; }
  function say(text, bad) {
    if (!text) return;
    var p = el('p', bad ? 'bad' : '', text); says.replaceChildren(p);
    setTimeout(function () { p.remove(); }, 2200 + text.length * 30);
  }
  function meter(p, cls) { var m = el('span', 'pmeter ' + (cls || ''), el('i')); m.firstChild.style.width = Math.max(3, Math.min(100, 100 * p[0] / Math.max(1, p[1]))) + '%'; return m; }
  function rank(r) { return el('span', 'prank r' + r, ROM[r]); }
  function keys(fn) { return Object.keys(S.P).filter(function (k) { return fn(S.P[k], k); }); }
  function isNew(k) { return S.fresh.indexOf(k) >= 0; }

  // ---------- the server ----------
  function post(what, data, then) {
    if (busy) return;
    busy = true; root.classList.add('busy');
    var f = new FormData(); f.append('csrf', D.csrf); f.append('do', what);
    Object.keys(data || {}).forEach(function (k) { [].concat(data[k]).forEach(function (v) { f.append(Array.isArray(data[k]) ? k + '[]' : k, v); }); });
    fetch(D.api, { method: 'POST', body: f, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, msg: 'That did not go through. Try once more.' }; })
      .then(function (r) {
        busy = false; root.classList.remove('busy');
        if (r.S) S = r.S;
        if (then) then(r);
        if (!r.ok) say(r.msg, true);
        draw();
      });
  }

  // ---------- a piece ----------
  function art(k, big) {
    var p = S.P[k], P = window.PFParts, box = el('i', 'art' + (big ? ' big' : ''));
    if (!P || !P.ok || !P.atlas) return box;
    var size = big ? 'hand' : 'strip';
    if (p.ik && !loaded[p.ik + size] && P.cicoLoad) { loaded[p.ik + size] = 1; P.cicoLoad(P.picoBase, [p.ik], size, later); }
    box.append(P.piece({ size: size, owner: 'me', type: p.t, edges: p.e, tag: p.tag, ik: p.ik || '', st: p.st || '', num: p.own ? p.v : '', m: p.m || '', rar: p.m ? p.mr : null }));
    return box;
  }
  var timer = 0;
  function later() { clearTimeout(timer); timer = setTimeout(draw, 60); }

  /** A piece as a button. o: fn, on (chosen), cls. */
  function cell(k, o) {
    var p = S.P[k], kids = [art(k)];
    if (p.own && p.rk > 1) kids.push(rank(p.rk));
    if (p.pic) kids.push(img(p.pic, 'perch'));
    if (isNew(k)) kids.push(el('b', 'new', 'New'));
    if (p.why) kids.push(img('ico/ico-lock.png', 'lk'));
    if (o.done) kids.push(img('ico/ico-check.png', 'lk'));
    var b = btn('pc' + (p.own ? '' : ' no') + (o.on ? ' sel' : '') + (o.cls ? ' ' + o.cls : ''), kids, o.fn, p.n + ', ' + D.types[p.t] + ' ' + p.v + (p.own ? (p.rk ? ', rank ' + ROM[p.rk] : '') : ', not yours yet'));
    b.dataset.k = k;
    return b;
  }

  /** What a piece is and does, and where it is from. */
  function facts(k) {
    var p = S.P[k], out = [el('p', 'does', p.tx + '.')];
    if (p.tt && !(p.st && p.bl)) out.push(el('p', 'ptag', p.tt.replace(/^([^:]+): /, '$1: ') + '.'));
    if (p.m) out.push(el('p', 'fin', [img('ico/ico-sparkle.png'), D.fin[p.m][0] + ': ' + D.fin[p.m][1]]));
    if (p.held) out.push(el('p', 'ptag', 'It is rank ' + ROM[p.held] + ', but plays at ' + ROM[p.rk] + ': a deck has room for ' + (p.held === 4 ? 'one piece of rank IV.' : 'three of rank III.')));
    return out;
  }
  function from(k) {
    var p = S.P[k], s = D.src[p.g], w = el('div', 'from', [img(s[1]), el('div', '', [el('p', '', p.w)])]);
    if (p.p && p.p[1] > 0) { w.lastChild.append(meter(p.p), el('p', 'cnt', p.p[2])); }
    return w;
  }
  function head(k, close) {
    var p = S.P[k];
    return el('div', 'phead', [art(k, true), el('div', '', [el('h2', '', p.n), el('p', 'kind', [el('span', 'ty t-' + p.t, D.types[p.t]), p.own ? rank(p.rk) : el('span', 'nope', 'Not yet')])]), close ? btn('x', '×', close, 'Close') : null]);
  }

  // ---------- 1. the box ----------
  function inBox() {   // the gnome's own pieces in the tray (tools and pals have their own places)
    return keys(function (p) { return p.own && p.on && !p.out && p.g !== 'tool' && p.g !== 'pal'; });
  }
  function drawBox() {
    var c = S.c, kit = inBox(), room = Math.max(kit.length, S.max - c.belt - c.pals), full = c.n >= S.max;
    var tray = el('div', 'tray' + (swap ? ' swap' : ''));
    kit.forEach(function (k) { tray.append(cell(k, { on: k === sel, fn: function () { if (swap) return doSwap(k); pick(k); } })); });
    for (var i = kit.length; i < room; i++) tray.append(btn('slot', el('i'), function () { sel = ''; panel = ''; filter = ''; draw(); say('Tap a spare piece to pack it.'); }, 'Empty place'));
    var lim = el('div', 'lims', [lim1('ico/ico-sword.png', c.hurt, 0, 'Hurt pieces'), lim1('ico/ico-jar.png', c.larder, c.larder_max, 'Larder: crop pieces'), lim1('ico/ico-gem.png', c.keeps, c.keeps_max, 'Keepsakes: clothes')]);
    var bar = el('div', 'boxhead', [el('b', 'count' + (full ? ' full' : ''), [String(c.n), el('small', '', ' of ' + S.max + ' pieces')]), lim, btn('gear' + (panel === 'set' ? ' on' : ''), img('ico/ico-cog.png'), function () { panel = panel === 'set' ? '' : 'set'; sel = swap = ''; draw(); }, 'Settings')]);
    var strap = el('div', 'strap');
    S.belt.forEach(function (b) { strap.append(loop(b)); });
    for (i = S.belt.length; i < S.slots; i++) strap.append(btn('loop empty', img('ico/ico-tools.png'), function () { panel = 'tools'; sel = ''; draw(); }, 'Free belt loop'));
    keys(function (p) { return p.g === 'pal'; }).forEach(function (k) { strap.append(el('span', 'loop pal', cell(k, { on: k === sel, fn: function () { pick(k); } }))); });
    var left = el('section', 'chest' + (S.locked ? ' shut' : ''), [bar, tray, strap]);
    body.replaceChildren(left, el('section', 'pside', swap ? sideSwap() : sel ? sideSheet(sel) : panel === 'set' ? sideSet() : panel === 'tools' ? sideTools() : sideShelf()));
    body.className = 'body b-box' + (sel || swap || panel ? ' open' : '');
  }
  function lim1(ic, n, max, label) { return btn('lim' + (max && n >= max ? ' full' : ''), [img(ic), el('b', '', max ? n + '/' + max : String(n))], function () { say(label + (max ? ': ' + n + ' of ' + max + '.' : ': ' + n + '.') + (max ? '' : ' Three or more makes for a shorter fight.')); }, label + ' ' + n + (max ? ' of ' + max : '')); }
  function loop(b) {
    var k = 't:' + b.tool, dead = b.st !== 'ok' || !(S.P[k] || {}).on || b.out;
    return el('span', 'loop' + (dead ? ' dead' : ''), [cell(k, { on: k === sel, fn: function () { pick(k); } }), meter([b.left, b.max], b.left * 4 <= b.max ? 'low' : '')]);
  }
  function pick(k) { sel = sel === k ? '' : k; panel = ''; draw(); if (isNew(k)) look([k]); }

  /** The sign of a sort of piece, cut from the piece sheet so it is the same drawing as on the pieces. */
  function glyph(t) {
    var P = window.PFParts, c = el('canvas', 't-' + t); c.width = c.height = 32;
    if (P && P.ok && P.imgs['strip-glyphs']) c.getContext('2d').drawImage(P.imgs['strip-glyphs'], P.atlas.order.types.indexOf(t) * 82 + 25, 20, 32, 32, 0, 0, 32, 32);
    return c;
  }
  function chips() {
    var row = el('div', 'pchips', btn('pchip' + (filter ? '' : ' on'), 'All', function () { filter = ''; draw(); }));
    TYPES.forEach(function (t) {
      if (!keys(function (p) { return p.t === t && spare(p); }).length && filter !== t) return;
      row.append(btn('pchip' + (filter === t ? ' on' : ''), glyph(t), function () { filter = filter === t ? '' : t; draw(); }, D.types[t] + ' pieces'));
    });
    return row;
  }
  function spare(p) { return p.own && (!p.on || p.out) && p.g !== 'tool' && p.g !== 'pal'; }
  function sideShelf() {
    var out = [], list = keys(function (p) { return spare(p) && (!filter || p.t === filter); });
    list.sort(function (a, b) { return isNew(b) - isNew(a) || TYPES.indexOf(S.P[a].t) - TYPES.indexOf(S.P[b].t) || S.P[b].v - S.P[a].v; });
    var wait = S.notes.filter(function (n) { return n.indexOf(' waits beside the box') > 0; });
    S.notes.forEach(function (n) { if (wait.length < 2 || wait.indexOf(n) < 0) out.push(el('p', 'pnote', n)); });
    if (wait.length > 1) out.push(el('p', 'pnote', wait.length + ' pieces wait beside the box. It is full.'));
    if (S.locked) out.push(el('p', 'pnote', 'You are in a fight. The lid stays shut until it is over.'));
    var g = el('div', 'grid');
    list.forEach(function (k) { g.append(cell(k, { fn: function () { pick(k); } })); });
    out.push(chips());
    var scroll = el('div', 'scroll', list.length ? g : el('p', 'hush', filter ? 'No spare ones of this sort.' : 'Everything you own is in the box.'));
    var soon = S.soon.filter(function (k) { return !filter || S.P[k].t === filter; });
    if (soon.length) {
      var rows = el('div', 'soon');
      soon.forEach(function (k) { var p = S.P[k]; rows.append(btn('srow', [cellArt(k), el('span', '', [el('b', '', p.n), el('span', '', p.w)])], function () { group = p.g; csel = k; go('all'); })); });
      scroll.append(el('h2', 'next', 'Next to find'), rows);
    }
    out.push(scroll);
    return out;
  }
  function cellArt(k) { var a = art(k); a.classList.add('no'); return a; }

  function sideSheet(k) {
    var p = S.P[k]; if (!p) { sel = ''; return sideShelf(); }
    var acts = el('div', 'acts'), b = p.tool ? S.belt.filter(function (x) { return x.tool === p.tool; })[0] : null, out = [head(k, function () { sel = ''; draw(); })];
    var mid = el('div', 'scroll', facts(k));
    if (b) mid.append(el('div', 'dur', [el('p', '', b.st === 'none' ? 'The tool is gone.' : b.left <= 0 ? 'Worn out. A Tool Repair Kit fixes it.' : b.left + ' of ' + b.max + ' wear left. Each play costs 2.'), meter([b.left, b.max], b.left * 4 <= b.max ? 'low' : '')]));
    if (b && b.st === 'ok' && !p.on) mid.append(el('p', 'pnote', 'The box is full, so this one stays on the belt. Take a piece out and it plays.'));
    mid.append(from(k));
    out.push(mid);
    if (S.locked) acts.append(el('p', 'pnote', 'Locked until the fight is over.'));
    else if (b) {
      if (b.left < b.max && b.st !== 'none') acts.append(btn('go' + (b.st === 'broken' ? ' main' : ''), S.kits ? 'Fix it (' + S.kits + ' kit' + (S.kits === 1 ? '' : 's') + ')' : 'No repair kit', S.kits ? function () { post('pfd_fix', { tool: p.tool }, ok('Good as new.')); } : null));
      acts.append(btn('go' + (b.st === 'broken' ? '' : ' main'), 'Take off the belt', function () { sel = ''; post(b.st === 'broken' || b.st === 'none' ? 'pfd_remove' : 'pfd_unequip', { tool: p.tool }); }));
    } else if (p.g === 'pal') acts.append(el('a', 'go', 'My pals')), acts.lastChild.href = D.api.replace('puzzlebox', 'puzzlepals');
    else {
      if (p.pol && tab === 'box' && S.pol.n) acts.append(btn('go', 'Polish it', function () { psel = k; go('stall'); }));
      if (p.on && !p.out) acts.append(btn('go main', 'Take it out', function () { sel = ''; post('pfd_toggle', { key: k, on: 0 }); }));
      else if (p.why || S.c.n - S.c.belt >= S.max) acts.append(btn('go main', 'Swap it in', function () { swap = k; sel = ''; draw(); }));
      else acts.append(btn('go main', 'Pack it', function () { sel = ''; post('pfd_toggle', { key: k, on: 1 }); }));
    }
    out.push(acts);
    return out;
  }
  function ok(t) { return function (r) { if (r.ok) say(t); }; }
  function sideSwap() {
    var p = S.P[swap], w = p.why;
    return [head(swap, function () { swap = ''; draw(); }), el('div', 'scroll', el('p', 'does', w === 'larder' ? 'The Larder is full. Tap a crop piece that comes out.' : w === 'keeps' ? 'Your Keepsakes are full. Tap the one that comes out.' : 'The box is full. Tap the piece that comes out.')),
      el('div', 'acts', btn('go', 'Never mind', function () { swap = ''; draw(); }))];
  }
  function doSwap(k) { var i = swap; swap = ''; post('pfd_swap', { out: k, in: i }, ok(S.P[i].n + ' is in.')); }

  function sideSet() {
    var tog = function (what, key, title, line) {
      return btn('switch' + (S[key] ? ' on' : ''), [el('i', 'knob'), el('span', '', [el('b', '', title), el('span', '', line)])], function () { post(what, { on: S[key] ? 0 : 1 }); });
    };
    return [el('div', 'shead', [el('h2', '', 'Settings'), btn('x', '×', function () { panel = ''; draw(); }, 'Close')]), el('div', 'scroll', [
      tog('pfd_auto', 'auto', 'Straight into fights', 'Skip the look at your box before a fight.'), tog('pfd_quick', 'quick', 'Quick turns', 'Moves play faster.'),
      S.nextDeck ? el('p', 'hush', 'The box holds 2 more at level ' + S.nextDeck + '.') : null])];
  }
  function sideTools() {
    var list = el('div', 'soon'), full = S.belt.length >= S.slots;
    S.tools.forEach(function (t) {
      var k = 't:' + t.tool, p = S.P[k]; if (!p) return;
      list.append(el('div', 'srow', [art(k), el('span', '', [el('b', '', p.n), el('span', '', D.tools[t.tool] + ' tool. ' + (t.left ? p.tx + '.' : 'Worn out.'))]),
        t.left ? btn('go', 'Hang it', full ? null : function () { panel = ''; post('pfd_equip', { tool: t.tool }); }) : btn('go', 'Fix', S.kits ? function () { post('pfd_fix', { tool: t.tool }, ok('Good as new.')); } : null)]));
    });
    return [el('div', 'shead', [el('h2', '', 'Your tools'), btn('x', '×', function () { panel = ''; draw(); }, 'Close')]),
      el('div', 'scroll', S.tools.length ? list : el('p', 'hush', 'No other tools yet. Twigg sells them in Mossbottom.'))];
  }

  // ---------- 2. the collection ----------
  function drawAll() {
    var tot = 0, got = 0, side = el('nav', 'groups');
    var by = {}; keys(function () { return true; }).forEach(function (k) { (by[S.P[k].g] = by[S.P[k].g] || []).push(k); });
    if (!group) { group = 'start'; if (S.fresh.length && S.P[S.fresh[0]]) group = S.P[S.fresh[0]].g; }
    Object.keys(D.src).forEach(function (g) {
      var l = by[g] || [], n = l.filter(function (k) { return S.P[k].own; }).length, open = g !== 'wear' && g !== 'pal', all = g === 'call' ? 2 : l.length;
      if (open) { tot += all; got += n; }
      if (!open && !l.length) return;
      side.append(btn('gr' + (g === group ? ' on' : '') + (open && n === all ? ' done' : ''), [img(D.src[g][1]), el('span', '', D.src[g][0]), el('b', '', open ? n + '/' + all : String(n))], function () { group = g; csel = ''; draw(); }));
    });
    side.prepend(el('div', 'total', [el('b', '', String(got)), ' of ' + tot, meter([got, tot])]));
    var list = by[group] || [], mid = el('div', 'scroll');
    if (!csel || !S.P[csel] || S.P[csel].g !== group) csel = list.filter(isNew)[0] || list.filter(function (k) { return !S.P[k].own; })[0] || list[0] || '';
    mid.append(el('p', 'how', D.src[group][2]));
    var subs = {};
    list.forEach(function (k) { var s = S.P[k].sub || ''; (subs[s] = subs[s] || []).push(k); });
    (group === 'place' || group === 'region' ? Object.keys(D.reg) : Object.keys(subs)).forEach(function (s) {
      var l = subs[s] || [], g = el('div', 'grid'), f = group === 'trophy' ? S.fam[s] : null;
      if (s) mid.append(el('h3', '', [el('span', '', f ? f.n : D.reg[s]), el('b', '', f ? f.c.filter(function (x) { return x[1]; }).length + ' of ' + f.c.length + (s === 'boss' ? ' won over' : ' calmed') : l.filter(function (k) { return S.P[k].own; }).length + ' of ' + l.length)]));
      if (f) { var z = el('div', 'zoo'); f.c.forEach(function (x) { z.append(x[0] ? img(x[0], x[1] ? '' : 'sil') : el('i', x[1] ? 'got' : '')); }); mid.append(z); }
      l.forEach(function (k) { g.append(cell(k, { on: k === csel, fn: function () { csel = k; draw(); if (isNew(k)) look([k]); } })); });
      mid.append(g);
    });
    var det = el('section', 'detail', csel ? [head(csel), el('div', 'scroll', facts(csel).concat([S.P[csel].bl ? el('p', 'blurb', S.P[csel].bl) : null, from(csel)]))] : []);
    if (csel && S.P[csel].own) det.append(el('div', 'acts', S.P[csel].on ? el('p', 'inbox', [img('ico/ico-check.png'), 'In your box']) : btn('go main', S.P[csel].tool ? 'To the belt' : 'To the box', function () { var k = csel; if (S.P[k].tool) { panel = 'tools'; sel = ''; } else { sel = k; panel = ''; } go('box'); })));
    else if (csel && D.go[group]) { var a = el('a', 'go', D.go[group][0]); a.href = D.go[group][1]; det.append(el('div', 'acts', a)); }
    body.className = 'body b-all';
    keep(function () { body.replaceChildren(side, el('section', 'mid', mid), det); });
  }
  /** Redraw without losing the scroll place. */
  function keep(fn) {
    var q = ['.groups', '.mid > .scroll', '.pick > .scroll'].map(function (s) { var n = body.querySelector(s); return [s, n ? n.scrollTop : 0, n ? n.scrollLeft : 0]; }), g0 = body.dataset.g;
    fn(); if (tab === 'all' && g0 !== tab + group) { var s = body.querySelector('.mid .sel'); if (s) s.scrollIntoView({ block: 'nearest' }); s = body.querySelector('.gr.on'); if (s) s.scrollIntoView({ block: 'nearest', inline: 'center' }); }
    body.dataset.g = tab + group;
    q.forEach(function (x) { var n = body.querySelector(x[0]); if (n && (x[0] !== '.mid > .scroll' || g0 === body.dataset.g)) { n.scrollTop = x[1]; n.scrollLeft = x[2]; } });
  }

  // ---------- 3. Jeff's stall ----------
  function drawStall() {
    var L = S.pol, list = keys(function (p) { return p.pol; }), k = '';
    list.sort(function (a, b) { return !!S.P[b].on - !!S.P[a].on || TYPES.indexOf(S.P[a].t) - TYPES.indexOf(S.P[b].t); });
    k = psel && S.P[psel] && S.P[psel].pol ? psel : list[0] || '';
    var bub = L.n ? (psel ? 'Which cut?' : 'Which piece shall we do?') : L.sold ? L.today < L.cap ? 'All out for today. Finish a jigsaw and I will do one more.' : 'All out for today. Back tomorrow.' : 'One polish a day, fresh off the bench.';
    var buy = btn('go' + (L.n ? '' : ' main') + ' buy', L.sold ? 'Sold out today' : [el('span', '', 'Buy a polish'), el('b', '', [String(L.price), img('ico/ico-petal.png')])], L.why ? null : function () { post('pb_buy', {}, function (r) { if (r.ok) { say(r.msg); pop(); } }); });
    var stall = el('section', 'pstall', [el('div', 'awning'), el('p', 'bub', bub), img('puzzles/cast/jeff-' + (L.n ? 'point' : L.sold ? 'sleep' : 'host') + '.png', 'jeff'), el('div', 'counter', [
      el('p', 'have', [el('span', 'stones', Array.apply(null, Array(L.bank)).map(function (_, i) { return el('i', i < L.n ? 'on' : ''); })), el('b', '', L.n + ' to use')]),
      buy, L.why && !L.sold ? el('p', 'whyb', L.why) : el('p', 'whyb', L.today < L.cap ? 'A finished jigsaw earns one too.' : 'Today’s jigsaw one is earned.')])]);
    var g = el('div', 'grid');
    list.forEach(function (q) { g.append(cell(q, { on: q === k, fn: function () { psel = q; draw(); } })); });
    var mid = el('section', 'mid pick', [el('div', 'scroll', [L.tok ? el('p', 'how tok', [img('ico/ico-medal-gold.png'), L.tok + ' rank-up token' + (L.tok === 1 ? '' : 's') + ' for a starter piece or a knack']) : null, g])]);
    body.className = 'body b-stall' + (psel ? ' open' : '');
    keep(function () { body.replaceChildren(stall, mid, el('section', 'cuts', k ? cuts(k) : [])); });
  }
  /** A polish is spent for good, so the first tap only asks. */
  function twice(fn) {
    return function (e) {
      var b = e.currentTarget; if (b.classList.contains('sure')) return fn();
      root.querySelectorAll('.cut.sure').forEach(function (o) { o.classList.remove('sure'); o.querySelector('.ask').remove(); });
      b.classList.add('sure'); b.append(el('b', 'ask', 'Tap again'));
    };
  }
  function cuts(k) {
    var p = S.P[k], L = S.pol, out = [head(k)], list = el('div', 'scroll');
    var c = L.n ? L.cuts[k] || [] : [];
    c.forEach(function (m) {
      var cut = m === 'cut', f = cut ? ['Finer cut', 'From rank I to rank II. A third stronger.'] : D.fin[m];
      list.append(btn('cut' + (cut ? ' fine' : ''), [cut ? rank(2) : img('pfight/parts/marks/mod-' + m + '.png'), el('span', '', [el('b', '', f[0]), el('span', '', f[1])])], twice(function () { post('pb_polish', { offer: L.id, key: k, cut: m }, function (r) { if (r.ok) { say(r.msg); pop(k); } }); })));
    });
    if (L.n && !c.length) list.append(el('p', 'hush', 'Nothing left to do on this one. It is perfect.'));
    if (!L.n) {   // nothing to use yet: what one could do for this piece
      if (p.m) list.append(facts(k).filter(function (n) { return n.className === 'fin'; })[0]);
      list.append(el('p', 'does', 'A polish could give it:'));
      if (p.rk < 2 && !p.held) list.append(el('p', 'could', [rank(2), el('span', '', [el('b', '', 'Finer cut. '), 'From rank I to rank II.'])]));
      Object.keys(D.fin).forEach(function (m) { if (m !== p.m && D.fin[m][2].indexOf(p.t) >= 0) list.append(el('p', 'could', [img('pfight/parts/marks/mod-' + m + '.png'), el('span', '', [el('b', '', D.fin[m][0] + '. '), D.fin[m][1]])])); });
    }
    if (L.tok && p.tok) list.append(btn('cut token', [img('ico/ico-medal-gold.png'), el('span', '', [el('b', '', 'Rank-up token'), el('span', '', 'Rank ' + ROM[p.held || p.rk] + ' becomes rank ' + ROM[(p.held || p.rk) + 1] + '.')])], twice(function () { post('pb_token', { key: k }, function (r) { if (r.ok) { say(r.msg); pop(k); } }); })));
    out.push(list);
    return out;
  }
  /** A happy little jump after a polish. */
  function pop(k) { setTimeout(function () { var n = k ? root.querySelector('.cuts .phead .art') : root.querySelector('.stones'); if (n) { n.classList.remove('pop'); void n.offsetWidth; n.classList.add('pop'); } }, 30); }

  // ---------- new pieces ----------
  function look(list) { S.fresh = S.fresh.filter(function (k) { return list.indexOf(k) < 0; }); var f = new FormData(); f.append('csrf', D.csrf); f.append('do', 'pb_look'); list.forEach(function (k) { f.append('keys[]', k); }); fetch(D.api, { method: 'POST', body: f, credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(function () {}); }
  function reveal() {
    var list = S.fresh.filter(function (k) { return S.P[k]; }); if (!list.length) return;
    var show = list.slice(0, 4), row = el('div', 'cards');
    show.forEach(function (k, i) {
      var p = S.P[k], c = el('div', 'card', [art(k, true), el('b', '', p.n), el('p', '', p.w)]); c.style.setProperty('--i', i); row.append(c);
    });
    var done = function (seen) { look(list); box.remove(); draw(); if (seen) { group = S.P[show[0]].g; csel = show[0]; go('all'); } };
    var box = el('div', 'reveal', el('div', 'rbox', [el('h2', '', list.length === 1 ? 'A new piece' : list.length + ' new pieces'), row, list.length > show.length ? el('p', 'more', 'and ' + (list.length - show.length) + ' more in the Collection') : null, el('div', 'acts', [list.length > show.length ? btn('go', 'See them all', function () { done(true); }) : null, btn('go main', 'Lovely', function () { done(false); })])]));
    box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'New pieces');
    root.append(box); box.querySelector('.main').focus({ preventScroll: true });
  }

  // ---------- tabs ----------
  function go(t) {
    tab = t; root.dataset.tab = t;
    root.querySelectorAll('.ptabs a').forEach(function (a) { var on = a.dataset.tab === t; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
    history.replaceState(null, '', D.api + (t === 'box' ? '' : '?t=' + t));
    draw();
  }
  root.querySelector('.ptabs').addEventListener('click', function (ev) {
    var a = ev.target.closest('a'); if (!a || ['box', 'all', 'stall'].indexOf(a.dataset.tab) < 0) return;
    ev.preventDefault(); ev.stopPropagation(); sel = swap = panel = ''; go(a.dataset.tab);
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape' || !root.isConnected) return;
    var r = root.querySelector('.reveal .main'); if (r) return r.click();
    sel = swap = panel = psel = ''; draw();
  });
  function draw() {
    if (!root.isConnected) return;
    var n = root.querySelector('.ptabs [data-tab=stall] .n'); n.hidden = !(S.pol.n + S.pol.tok); n.textContent = S.pol.n + S.pol.tok;
    n = root.querySelector('.ptabs [data-tab=all] .n'); n.hidden = !S.fresh.length; n.textContent = S.fresh.length;
    if (tab === 'all') drawAll(); else if (tab === 'stall') drawStall(); else keep(drawBox);
  }
  var first = true;
  function start() { draw(); if (first && window.PFParts && window.PFParts.ok && window.PFParts.atlas) { first = false; reveal(); } }
  document.addEventListener('pfparts-ready', start);
  start();
})();
