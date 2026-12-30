/* Placing things in the garden scene (garden5.js, includes/garden_scene.php).
 * Something new: pick it in the drawer, a ghost lands on the nearest free spot; drag or tap to move it, the tick sets it down.
 * Something that stands: drag it and let go, or tap it for its little menu. Paths, fences and hedges: draw them with a finger.
 * The server decides (g5_fits() in garden5.php); fits() here is its twin, for the green and red cells. */
(function () {
  'use strict';
  if (document.getElementById('g5')) document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();

  function start() {
    var G = window.G5;
    if (!G) return;
    var D = G.data, S = G.state, tiles = G.tiles, esc = G.esc, img = G.img;
    var root = document.getElementById('g5'), scene = root.querySelector('.scene'), world = root.querySelector('.world');
    var LINED = ['path', 'fence', 'hedge'], tab = '', held = null, drag = null, busy = false;
    /** The four small things that come as a group or alone (FAM_LOOKS in yard.php): what the Shape button goes through. */
    var FORMS = [['', 'm-1'], ['1-b', 'b-1'], ['1-s', 's-1'], ['pc-b', 'b-pc'], ['pc-s', 's-pc']], FAMS = ['steps', 'logs', 'toads', 'pots'];

    var layer = add('div', 'placing', scene), bar = add('div', 'buildbar', root), menu = add('div', 'held-menu', root);
    layer.innerHTML = '<div class="ring"></div><div class="cells"></div><div class="ghost"></div>';
    var ring = layer.children[0], cells = layer.children[1], ghost = layer.children[2];
    layer.hidden = menu.hidden = true;
    function add(tag, cls, to) { var n = document.createElement(tag); n.className = cls; to.appendChild(n); return n; }
    function n0(n) { return Number(n).toLocaleString('en'); }

    // ---------- what fits where ----------
    function plotOf(x) { return Math.floor(x / 6); }
    function small(p) { return p.w * p.h === 1 && (p.type === 'light' || p.type === 'ornament'); }
    function typeOf(o) { return o.kind === 'building' ? 'building' : (D.decor[o.ref] || { type: 'ornament' }).type; }
    /** '' = it fits, else why not. */
    function clash(p, x, y) {
      if (x < 0 || y < 0 || y + p.h > 6 || x + p.w > S.plots.open * 6 || plotOf(x) !== plotOf(x + p.w - 1)) return 'Not all of it fits here.';
      for (var j = 0; j < p.h; j++) for (var i = 0; i < p.w; i++) {
        var t = tiles[(x + i) + '-' + (y + j)];
        if (t && !(p.kind === 'bed' && (p.id === t.x + '-' + t.y || t.state !== 'rubble'))) return t.state === 'rubble' ? 'Rubble in the way.' : 'A bed is in the way.';
        var o = S.objs.filter(function (q) { return q.id !== p.id && x + i >= q.x && x + i < q.x + q.w && y + j >= q.y && y + j < q.y + q.h; });
        for (var n = 0; n < o.length; n++) if (!((small(p) && o[n].kind === 'path') || (p.type === 'path' && small({ w: o[n].w, h: o[n].h, type: typeOf(o[n]) })))) return 'Something stands here.';
      }
      if (p.kind === 'bed' && !tiles[x + '-' + y] && plotOf(x) !== plotOf(+p.id.split('-')[0]) && Object.keys(tiles).filter(function (k) { return plotOf(tiles[k].x) === plotOf(x); }).length >= 12) return 'Twelve beds here already.';
      return '';
    }
    /** The free spot nearest to a cell on the page in view; the top row only when all else is taken. */
    function nearest(p, cx, cy) {
      var best = null, d = 1e9, from = G.page() * 12, tall = tallView();
      for (var x = from; x < from + 12; x++) for (var y = 0; y < 6; y++) {
        if (clash(p, x, y)) continue;
        var dx = x + p.w / 2 - cx, dy = y + p.h / 2 - cy;
        if (tall && plotOf(x) !== plotOf(cx)) { dx = x % 6 + p.w / 2 - cx % 6; dy += (plotOf(x) - plotOf(cx)) * 6; }
        var n = dx * dx + dy * dy + (y ? 0 : 60);
        if (n < d) { d = n; best = { x: x, y: y }; }
      }
      return best;
    }
    /** A thing that helps beds starts out where it reaches the most of them. */
    function best(p) {
      var to = D.reach[p.bonus], from = G.page() * 12, top = 0, out = null;
      if (to) for (var x = from; x < from + 12; x++) for (var y = 1; y < 6; y++) {
        if (clash(p, x, y)) continue;
        var n = Object.keys(tiles).filter(function (k) { var t = tiles[k]; return t.state !== 'rubble' && plotOf(t.x) === plotOf(x) && t.x >= x - to[0] && t.x < x + p.w + to[0] && t.y >= y - to[0] && t.y < y + p.h + to[0]; }).length;
        if (n > top) { top = n; out = { x: x, y: y }; }
      }
      return out;
    }
    function tallView() { var a = world.querySelectorAll('.g5plot'); return a[1].getBoundingClientRect().top > a[0].getBoundingClientRect().top + 9; }
    function thing(cx, cy) {   // what stands on a cell: the small one before the path under it
      var o = S.objs.filter(function (q) { return cx >= q.x && cx < q.x + q.w && cy >= q.y && cy < q.y + q.h; });
      return o.filter(function (q) { return q.kind !== 'path'; })[0] || o[0] || null;
    }

    // ---------- holding a thing ----------
    function fromShop(b) { return { kind: 'building', ref: b.ref, name: b.name, type: 'building', w: b.w, h: b.h, rot: 0, img: b.img, cost: b.cost, bonus: D.bonus[b.ref] || '' }; }
    function fromDecor(ref) {
      var d = D.decor[ref];
      return { kind: d.type === 'path' ? 'path' : 'decor', ref: ref, name: d.name, type: d.type, w: d.w, h: d.h, rot: 0, img: d.img, fam: d.fam, bonus: d.bonus, form: 0, line: LINED.indexOf(d.type) >= 0 };
    }
    function fromObj(o) {
      var d = o.kind === 'building' ? null : D.decor[o.ref] || {}, el = world.querySelector('.obj[data-id="' + o.id + '"]'), pic = el && el.querySelector('img:not(.pet)');
      return { id: o.id, kind: o.kind, ref: o.ref, name: el ? el.getAttribute('title') || (el.getAttribute('aria-label') || '').split(',')[0] : '', type: typeOf(o), w: o.w, h: o.h, rot: o.rot, x: o.x, y: o.y, from: { x: o.x, y: o.y, rot: o.rot },
        img: pic ? pic.src : (d ? d.img : ''), fam: d ? d.fam : '', bonus: d ? d.bonus : D.bonus[o.ref] || '' };
    }
    function fromBed(k) { var t = tiles[k]; return { id: k, kind: 'bed', type: 'bed', name: t.crop ? D.crops[t.crop].name : 'Empty bed', w: 1, h: 1, rot: 0, x: t.x, y: t.y, from: { x: t.x, y: t.y, rot: 0 }, crop: t.crop }; }
    /** The pieces the satchel lacks are bought: how many of n, and what that costs. */
    function price(p, n) { return p.id ? 0 : (p.kind === 'building' ? p.cost : Math.max(0, n - D.decor[p.ref].own) * D.decor[p.ref].price); }
    function most(p) { var d = D.decor[p.ref]; return d.own + (d.sold && S.glevel[0] >= D.decorlv ? Math.floor(S.petals / d.price) : 0); }

    function hold(p, still) {
      drop();
      held = p;
      if (G.openDrawer()) G.drawer(null);
      root.classList.add('holding');
      if (p.id) { var o = orig(p); if (o) o.classList.add('lifted'); }
      if (!p.line && p.x === undefined) {
        var at = best(p) || nearest(p, G.page() * 12 + (tallView() ? 3 : 6), tallView() ? 5 : 3);
        if (!at) G.say('No free spot in view. Move something first.', 'err');
        p.x = at ? at.x : G.page() * 12 + 1; p.y = at ? at.y : 2;
      }
      layer.hidden = p.line;
      if (!p.line) dress();
      if (!still) paint();
    }
    function orig(p) { return p.kind === 'bed' ? G.el(p.id) : world.querySelector('.obj[data-id="' + p.id + '"]'); }
    function drop() {
      held = null; drag = null;
      world.querySelectorAll('.lifted').forEach(function (n) { n.classList.remove('lifted'); });
      layer.hidden = menu.hidden = ring.hidden = true;
      ghost.innerHTML = cells.innerHTML = '';   // a path drawn next shows this layer again
      root.classList.remove('holding', 'dragging');
      paint();
    }
    /** The ghost's own look: a copy of what stands, or the picture from the drawer. */
    function dress() {
      var p = held, o = p.id && orig(p), n;
      if (o) { n = o.cloneNode(true); n.classList.remove('lifted', 'can', 'ready'); n.querySelectorAll('.bang').forEach(function (b) { b.remove(); }); }
      else {
        n = document.createElement('span');
        n.className = 'obj ' + (p.kind === 'building' ? 'building b-' + p.ref : 'decor');
        n.innerHTML = img(p.fam && FAMS.indexOf(p.fam) >= 0 ? D.img + 'fam/' + p.fam + '-' + FORMS[p.form][1] + '.png' : p.img);
      }
      n.className = n.className.replace(/\b(c[xywh]\d|flip|ra\d+)\b/g, '');
      if (!joins(p) && p.rot === 180) n.classList.add('flip');
      if (joins(p) && p.rot % 180 && !p.id) n.classList.add('ra90');
      ghost.innerHTML = ''; ghost.appendChild(n);
      n.style.setProperty('--cw', p.w); n.style.setProperty('--ch', p.h);
    }
    /** Fences and hedges look at their neighbours; the rest can only face the other way. */
    function joins(p) { return ['fence', 'wall', 'hedge', 'gate'].indexOf(p.fam) >= 0; }

    // ---------- showing it ----------
    function rectOf(x, y) {   // a cell in pixels of the scene
      var r = world.querySelector('.g5plot[data-plot="' + (plotOf(Math.max(0, x)) + 1) + '"]').getBoundingClientRect(), s = scene.getBoundingClientRect(), c = r.width / 6;
      return { x: r.left - s.left + (x - plotOf(Math.max(0, x)) * 6) * c, y: r.top - s.top + y * c, c: c };
    }
    function box(n, x, y, w, h) { var r = rectOf(x, y); n.style.transform = 'translate(' + r.x + 'px,' + r.y + 'px)'; n.style.width = w * r.c + 'px'; n.style.height = h * r.c + 'px'; }
    function paint() {
      world.querySelectorAll('.bed.reached').forEach(function (b) { b.classList.remove('reached'); });
      if (held && !held.line) {
        var p = held, why = clash(p, p.x, p.y), h = '', i, j, r = rectOf(p.x, p.y), to = D.reach[p.bonus];
        layer.classList.toggle('bad', !!why);
        box(ghost, p.x, p.y, p.w, p.h);
        for (j = 0; j < p.h; j++) for (i = 0; i < p.w; i++) h += '<i></i>';
        cells.innerHTML = h;
        Array.prototype.forEach.call(cells.children, function (c, n) { box(c, p.x + n % p.w, p.y + Math.floor(n / p.w), 1, 1); });
        var beds = 0;
        if (to) {
          var x0 = Math.max(plotOf(p.x) * 6, p.x - to[0]), x1 = Math.min(plotOf(p.x) * 6 + 6, p.x + p.w + to[0]), y0 = Math.max(0, p.y - to[0]), y1 = Math.min(6, p.y + p.h + to[0]);
          box(ring, x0, y0, x1 - x0, y1 - y0);
          Object.keys(tiles).forEach(function (k) { var t = tiles[k]; if (t.state !== 'rubble' && t.x >= x0 && t.x < x1 && t.y >= y0 && t.y < y1) { beds++; var b = G.el(k); if (b) b.classList.add('reached'); } });
        }
        ring.hidden = !to;
        if (!drag) showMenu(why, to, beds, x0, x1, y0); else menu.hidden = true;
      }
      paintBar();
    }
    function ico(name) { return img(D.img + 'ico/ico-' + name + '.png'); }
    function key(act, icon, label, cls) { return '<button type="button" class="mk ' + (cls || '') + '" data-b="' + act + '" aria-label="' + label + '">' + ico(icon) + '</button>'; }
    function showMenu(why, to, beds, x0, x1, y0) {
      var p = held, cost = price(p, 1), r = rectOf(p.x, p.y), poor = cost > S.petals;
      var line = why || (poor ? 'You need ' + n0(cost - S.petals) + ' more Petals.' : (to ? to[1] + (beds ? ': ' + beds + (beds === 1 ? ' bed' : ' beds') : '. No bed near enough') + '.' : (p.id && p.x === p.from.x && p.y === p.from.y ? 'Tap its new place.' : (p.kind !== 'bed' ? '' : (tiles[p.x + '-' + p.y] ? 'They swap places.' : (p.crop ? 'Crop and all.' : ''))))));
      menu.innerHTML = '<p><b>' + esc(p.name) + '</b>' + (line ? ' <span' + (why || poor ? ' class="no"' : '') + '>' + esc(line) + '</span>' : '') + '</p><div class="keys">'
        + (p.kind !== 'bed' && p.fam !== 'pave' && !(p.id && FAMS.indexOf(p.fam) >= 0) && p.ref !== 'well' ? key('turn', 'refresh', 'Turn') : '')
        + (!p.id && FAMS.indexOf(p.fam) >= 0 ? key('form', 'shuffle', 'Shape') : '')
        + (p.id && p.kind !== 'bed' && p.kind !== 'building' ? key('away', 'satchel', 'Back to the satchel') : '')
        + key('no', 'cross', 'Cancel')
        + '<button type="button" class="mk yes" data-b="yes"' + (why || poor ? ' disabled' : '') + ' aria-label="Set it here">' + ico('check') + (cost ? '<b>' + n0(cost) + '</b>' + img(D.img + 'ico/ico-petal.png') : '') + '</button></div>';
      menu.hidden = false;
      // under the thing, over it, or beside it: never on it
      var W = scene.clientWidth, H = scene.clientHeight, w = menu.offsetWidth, m = menu.offsetHeight, bottom = r.y + p.h * r.c + 10, roof = 0, pic = ghost.querySelector('img:not(.pet)');
      if (pic && !joins(p)) roof = Math.max(0, r.y - (pic.getBoundingClientRect().top - scene.getBoundingClientRect().top));
      var x = Math.max(6, Math.min(W - w - 6, r.x + p.w * r.c / 2 - w / 2)), y = bottom;
      if (bottom + m > H - 4) y = r.y - roof - m - 10;
      if (y < 4) { y = Math.max(4, Math.min(H - m - 4, r.y + p.h * r.c / 2 - m / 2)); x = r.x + p.w * r.c + 12 + w < W ? r.x + p.w * r.c + 12 : Math.max(4, r.x - w - 12); }
      if (to && !tallView()) {   // the beds it reaches stay in sight
        var a = rectOf(x0, y0), z = a.x + (x1 - x0) * r.c + 8;
        if (z + w < W) x = z; else if (a.x - w - 8 > 0) x = a.x - w - 8;
        if (z + w < W || a.x - w - 8 > 0) y = Math.max(56, Math.min(H - m - 4, r.y + p.h * r.c / 2 - m / 2));
      }
      menu.style.left = x + 'px'; menu.style.top = y + 'px';
    }
    /** The strip at the top while the Build tool is held: Petals, what to do, Undo. */
    function paintBar() {
      var on = root.dataset.tool === 'build', p = held, h = '';
      bar.hidden = !on || !!(G.openDrawer() && root.clientWidth < 700);
      if (!on) return;
      h = '<span class="purse">' + img(D.img + 'ico/ico-petal.png') + n0(S.petals) + '</span>';
      if (p && p.line) {
        var d = D.decor[p.ref], n = drag && drag.list ? drag.list.length : 0, cost = price(p, n);
        h += '<span class="tell">' + img(d.img) + '<b>' + esc(d.name) + '</b> ' + (n ? 'x' + n + (cost ? ', ' + n0(cost) + ' Petals' : '') : (d.own ? 'x' + d.own + '. ' : n0(d.price) + ' each. ') + 'Draw it.') + '</span>'
          + (joins(p) ? key('turn', 'refresh', 'Turn', p.rot ? 'down' : '') : '') + key('no', 'check', 'Done');
      } else if (!p && !G.openDrawer()) h += '<span class="tell">' + (root.clientWidth < 500 ? 'Drag it, or tap it.' : 'Drag to move. Tap for more.') + '</span>';
      if (!p && !G.openDrawer()) h += '<button type="button" class="mk word" data-b="more">Add</button>';
      if (S.undo && !(p && !p.line)) h += '<button type="button" class="mk word" data-b="undo" aria-label="Undo">' + ico('undo') + (root.clientWidth < 500 ? '' : 'Undo') + '</button>';
      bar.innerHTML = h;
    }

    // ---------- doing it ----------
    function ask(what, data, url, then) {
      if (busy) return;
      busy = true; menu.hidden = true;
      root.classList.add('waits');
      G.api(what, data, url).then(function (r) {
        return (r.drawn || Promise.resolve()).then(function () {
          busy = false; root.classList.remove('waits');
          then(r);
          if (r.ok) G.more().then(function () { paint(); if (!root.querySelector('#g5-build').hidden) G.build(); });
        });
      });
    }
    /** It lands: a hop and some dust. */
    function land(r, bed) {
      var list = bed ? [G.el(bed)] : (r.objs || []).map(function (o) { return world.querySelector('.obj[data-id="' + o.id + '"]'); });
      list.slice(0, 12).forEach(function (n) { if (n) { n.classList.add('lands'); G.puff(G.spot(n), 7); } });
    }
    function set() {
      var p = held, was = p.id;
      if (!p || clash(p, p.x, p.y)) return;
      if (was && p.x === p.from.x && p.y === p.from.y && p.rot === p.from.rot) return drop();
      if (was) return ask('move', { obj: p.id, x: p.x, y: p.y, rot: p.rot }, '', function (r) { drop(); if (r.ok) land(r, p.kind === 'bed' ? p.x + '-' + p.y : ''); });
      if (p.kind === 'building') return ask('place', { kind: 'building', ref: p.ref, x: p.x, y: p.y, rot: p.rot }, '', function (r) { if (r.ok) { drop(); land(r); } else paint(); });
      setMany(p, [p.x + '-' + p.y], function (r) {
        land(r);
        var d = D.decor[p.ref];
        if (d.own > 0) { var q = fromDecor(p.ref), at; q.rot = p.rot; q.form = p.form; at = nearest(q, p.x + p.w * 1.5, p.y + p.h / 2); if (at) { q.x = at.x; q.y = at.y; hold(q); return; } }   // the next one of the pile
        drop();
      });
    }
    function setMany(p, list, then) {
      var d = D.decor[p.ref];
      ask('g5_set', { ref: p.ref, sq: list, rot: p.rot, shape: p.form ? FORMS[p.form][0] : '', buy: 1 }, D.page, function (r) {
        list.forEach(unpaint);
        if (r.ok) { d.own = Math.max(0, d.own - list.length); then(r); } else paint();
      });
    }
    function act(what) {
      var p = held;
      if (busy) return;
      if (what === 'no') return drop();
      if (what === 'yes') return set();
      if (what === 'more') return G.drawer('build');
      if (what === 'undo') { if (held && !held.line) drop(); return ask('undo', {}, '', function () { paint(); }); }
      if (!p) return;
      if (what === 'turn') { p.rot = joins(p) ? (p.rot % 180 ? 0 : 90) : (p.rot === 180 ? 0 : 180); if (!p.line) dress(); return paint(); }
      if (what === 'form') { p.form = (p.form + 1) % FORMS.length; dress(); return paint(); }
      if (what === 'away') return ask('away', { obj: p.id }, '', function () { drop(); });
    }

    // ---------- fingers ----------
    function at(ev) { var c = G.cellAt(ev.clientX, ev.clientY); return c; }
    function under(ev) {   // the thing or the bed below the finger
      var b = ev.target.closest && ev.target.closest('.obj'), c = at(ev), o = b && S.objs.filter(function (q) { return q.id === +b.dataset.id; })[0] || c && thing(c.x, c.y);
      if (o) return fromObj(o);
      var k = c && c.x + '-' + c.y;
      return k && tiles[k] ? (tiles[k].state === 'rubble' ? { rubble: k } : fromBed(k)) : null;
    }
    function lay(ev) {   // one more piece of the path under the finger
      var c = at(ev), k = c && c.x + '-' + c.y;
      if (!k || drag.done[k] || clash(held, c.x, c.y)) return;
      if (drag.list.length >= Math.min(48, most(held))) { if (!drag.out) G.say(D.decor[held.ref].sold ? 'No more Petals for it.' : 'That was the last one.'); drag.out = true; return; }
      drag.done[k] = true; drag.list.push(k);
      var r = rectOf(c.x, c.y), n = add('span', 'laid', layer);
      n.dataset.k = k; n.innerHTML = img(held.img); if (joins(held) && held.rot) n.classList.add('ra90');
      box(n, c.x, c.y, 1, 1); layer.hidden = false;
      paintBar();
    }
    function unpaint(k) { layer.querySelectorAll('.laid').forEach(function (n) { if (!k || n.dataset.k === k) n.remove(); }); if (held && held.line) layer.hidden = !layer.querySelector('.laid'); }

    G.hand = function (ev) {
      if (busy && ev.type === 'pointerdown') return;
      if (ev.type === 'pointerdown') {
        G.closeBubble();
        var p = held && !held.line ? null : under(ev), c = at(ev);
        drag = { x: ev.clientX, y: ev.clientY, moved: false, open: !!G.openDrawer() };
        if (held && held.line && !drag.open) { drag.list = []; drag.done = {}; lay(ev); }
        else if (held && !held.line) {
          var g = c && c.x >= held.x && c.x < held.x + held.w && c.y >= held.y && c.y < held.y + held.h;
          if (!g) { g = ghost.contains(document.elementFromPoint(ev.clientX, ev.clientY)); p = under(ev); }
          drag.off = g && c ? { x: held.x - c.x, y: held.y - c.y } : { x: -Math.floor((held.w - 1) / 2), y: -(held.h - 1) };
          drag.other = !g && held.id && p && !p.rubble && p.id !== held.id ? p : null;   // another thing: that one instead
        } else if (p && !p.rubble) { drag.item = p; drag.off = c ? { x: p.x - c.x, y: p.y - c.y } : { x: 0, y: 0 }; }
        else if (p) drag.rubble = p.rubble;
        try { scene.setPointerCapture(ev.pointerId); } catch (e) {}
        return;
      }
      if (!drag) return;
      if (ev.type === 'pointermove') {
        if (Math.abs(ev.clientX - drag.x) + Math.abs(ev.clientY - drag.y) > 10) drag.moved = true;
        if (drag.list) { (ev.getCoalescedEvents ? ev.getCoalescedEvents() : []).concat(ev).forEach(lay); return; }
        if (!drag.moved) return;
        if (drag.other) { drag.item = drag.other; drag.other = null; var q = at(ev); drag.off = q ? { x: drag.item.x - q.x, y: drag.item.y - q.y } : { x: 0, y: 0 }; }
        if (drag.item) { var d = drag; d.lone = true; hold(d.item, true); drag = d; d.item = null; }
        if (held) { root.classList.add('dragging'); follow(ev); }
        return;
      }
      var was = drag; drag = null;
      root.classList.remove('dragging');
      if (ev.type === 'pointercancel') { if (was.list) unpaint(); if (was.lone) drop(); else paint(); return; }
      if (was.list) {
        if (was.list.length) setMany(held, was.list, function (r) { land(r); if (held && most(held) < 1) drop(); else paint(); });
        else if (!was.moved && !was.out && at(ev)) G.say(most(held) < 1 ? 'You have none left.' : clash(held, at(ev).x, at(ev).y));
        return;
      }
      if (was.moved) {
        if (!held) { if (was.open) G.drawer(null); return; }
        if (!was.lone) return paint();
        if (!clash(held, held.x, held.y)) return set();   // dragged and let go: it stays there
        G.say(clash(held, held.x, held.y), 'err');
        return drop();
      }
      if (was.other && !(held.kind === 'bed' && was.other.kind === 'bed')) return hold(was.other);   // a bed on a bed: they swap
      if (held) { drag = was; follow(ev); drag = null; return paint(); }
      if (was.open) { G.drawer(null); if (!was.item) return; }
      if (was.item) return hold(was.item);
      if (was.rubble) return G.bedBubble(was.rubble);
    };
    function follow(ev) {
      var c = at(ev);
      if (!c) return;
      var x = c.x + drag.off.x, y = Math.max(0, Math.min(6 - held.h, c.y + drag.off.y)), left = plotOf(c.x) * 6;
      x = Math.max(left, Math.min(left + 6 - held.w, x));
      if (x === held.x && y === held.y) return;
      held.x = x; held.y = y; paint();
    }
    /** From the keyboard: the bed or building that has the focus is picked up. */
    G.tap = function (b) { var o = b.dataset.id && S.objs.filter(function (q) { return q.id === +b.dataset.id; })[0]; hold(o ? fromObj(o) : fromBed(b.dataset.sq)); };
    /** Another pair of plots came into view, or the screen turned. */
    G.turned = function () {
      if (!held || held.line) return;
      setTimeout(function () {
        if (!held || held.line) return;
        var from = G.page() * 12;
        if (held.x < from || held.x >= from + 12) { var a = nearest(held, from + 6, 3); if (a) { held.x = a.x; held.y = a.y; } else return drop(); }
        paint();
      }, 480);
    };
    new MutationObserver(function () { if (root.dataset.tool !== 'build' && held) drop(); else paintBar(); }).observe(root, { attributes: true, attributeFilter: ['data-tool'] });
    document.addEventListener('gv:garden', function () { if (!busy) paintBar(); });
    root.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-b], [data-tab], [data-take], [data-card], [data-close]');
      if (!b) return;
      if (b.dataset.b) return act(b.dataset.b);
      if (b.dataset.tab) { tab = b.dataset.tab; return G.build(); }
      if (b.dataset.card) { G.setTool('hand'); return G.card(b.dataset.card); }
      if (b.dataset.take) return take(b.dataset.take);
      paintBar();
    });

    // ---------- the drawer ----------
    function take(ref) {
      if (ref.charAt(0) === '#') { G.drawer(null); return G.bedBubble(ref.slice(1)); }
      var b = D.shop.filter(function (q) { return q.ref === ref; })[0];
      if (b) {
        if (S.glevel[0] < b.need) return G.say(b.name + ' opens at garden level ' + b.need + ', ' + G.harvests(b.xp) + '.', 'err');
        if (S.petals < b.cost) return G.say('You need ' + n0(b.cost - S.petals) + ' more Petals for that.', 'err');
        return hold(fromShop(b));
      }
      var p = fromDecor(ref), d = D.decor[ref];
      if (most(p) < 1) return G.say(d.sold ? (S.glevel[0] < D.decorlv ? 'Hedge & Hearth delivers from garden level ' + D.decorlv + ', ' + G.harvests(D.decorxp) + '.' : 'You need ' + n0(d.price - S.petals) + ' more Petals for that.') : 'This one is made, not bought. See the Workshop.', 'err');
      hold(p);
    }
    function row(b) {
      var no = S.glevel[0] < b.need, poor = S.petals < b.cost;
      return '<button type="button" class="line shopline' + (no ? ' off' : '') + '" data-take="' + b.ref + '">' + img(b.img) + '<span><b>' + esc(b.name) + '</b><small>' + (no ? '<b class="far">' + G.harvests(b.xp) + '.</b> ' : '') + esc(b.what) + '</small></span><em class="' + (poor && !no ? 'poor' : '') + '">' + (no ? '<small>Level ' + b.need + '</small>' : n0(b.cost)) + '</em></button>';
    }
    function shelf(types, lone) {
      var own = [], sold = [], open = S.glevel[0] >= D.decorlv;
      Object.keys(D.decor).forEach(function (ref) {
        var d = D.decor[ref];
        if ((types.indexOf(d.type) >= 0) === lone) return;
        if (d.own) own.push(ref); else if (d.sold) sold.push(ref);
      });
      var tile = function (ref) {
        var d = D.decor[ref];
        return '<button type="button" class="seed piece' + (!d.own && !open ? ' off' : '') + '" data-take="' + ref + '">' + img(d.img) + (d.own ? '<i class="q">x' + d.own + '</i>' : '') + (d.bonus ? '<i class="z">' + ico('sprout') + '</i>' : '') + '<b>' + esc(d.name) + '</b>' + (d.own ? '' : '<em' + (open && d.price > S.petals ? ' class="poor"' : '') + '>' + n0(d.price) + '</em>') + '</button>';
      };
      return (own.length ? '<h3>In your satchel</h3><div class="pieces">' + own.map(tile).join('') + '</div>' : '')
        + '<h3>' + (open ? 'Hedge &amp; Hearth delivers' : 'Hedge &amp; Hearth delivers from garden level ' + D.decorlv + ': ' + G.harvests(D.decorxp)) + '</h3><div class="pieces">' + sold.map(tile).join('') + '</div>';
    }
    /** The buildings that stand here: a tap opens the card. */
    function standing() {
      var l = S.objs.filter(function (o) { return o.kind === 'building' && document.getElementById('gypop-' + o.ref); });
      return l.length ? '<h3>In your garden</h3>' + l.map(function (o) {
        var p = fromObj(o);
        return '<button type="button" class="line" data-card="' + o.ref + '">' + img(p.img) + '<span><b>' + esc(p.name) + '</b></span><em>' + (o.ready ? 'Ready' : 'Level ' + o.lvl) + '</em></button>';
      }).join('') : '';
    }
    G.build = function () {
      var rub = Object.keys(tiles).filter(function (k) { return tiles[k].state === 'rubble'; }), c = S.plots.clear, h = '', well = D.shop.filter(function (b) { return b.ref === 'well'; });
      if (!tab) tab = rub.length ? 'beds' : 'house';
      if (tab === 'beds') {
        if (rub.length) h += '<button type="button" class="line shopline" data-take="#' + rub[0] + '">' + img(D.img + 'trail/obj/x-boulder-0-1.png') + '<span><b>Clear two beds</b><small>' + rub.length + ' lie under rubble.</small></span><em>' + (c && !c.free ? n0(c.petals) + '<small>+ ' + c.planks + (c.planks === 1 ? ' plank' : ' planks') + '</small>' : 'Free') + '</em></button>';
        h += well.map(row).join('');
        if (S.plots.next) h += '<div class="line shopline off">' + img(D.img + 'ico/ico-lantern.png') + '<span><b>Another plot</b><small>' + esc(S.plots.next.needs) + '.</small></span></div>';
        h += '<p class="note">Any bed can move, crop and all. Drag it. Drop it on another bed and they swap.</p>';
      } else if (tab === 'house') h = D.shop.filter(function (b) { return b.ref !== 'well'; }).sort(function (a, b) { return a.need - b.need || a.cost - b.cost; }).map(row).join('') + standing();
      else if (tab === 'decor') h = '<p class="note">Charm brings visitors: five different pieces, a path or fence of four, three kinds of flower, water, a light.</p>' + shelf(LINED, true);
      else h = '<p class="note">Pick one, then draw it over the grass.</p>' + shelf(LINED, false);
      var box = root.querySelector('#g5-build'), top = box.dataset.shows === tab && box.querySelector('.dbody') ? box.querySelector('.dbody').scrollTop : 0;
      box.dataset.shows = tab;
      box.innerHTML = '<header class="tabs">' + [['beds', 'Beds'], ['house', 'Houses'], ['decor', 'Decor'], ['paths', 'Paths']].map(function (t) { return '<button type="button" data-tab="' + t[0] + '"' + (t[0] === tab ? ' class="on" aria-current="true"' : '') + '>' + t[1] + '</button>'; }).join('')
        + '<button type="button" class="x" data-close aria-label="Close">×</button></header><div class="dbody">' + h + '</div>';
      box.querySelector('.dbody').scrollTop = top;
      if (held) drop();
      paintBar();
    };
    paintBar();
    if (root.dataset.tool === 'build') G.build();
  }
})();
