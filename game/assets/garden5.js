/* The garden scene of the rework: tools first, then tap or drag over the beds; one request when the finger lifts (garden_api.php).
 * The page and its first picture come from includes/garden_scene.php; bedHtml() here is the twin of g5_bed_html() there.
 * window.G5 is what garden5-build.js (placing things) hooks into; while the Build tool is held, fingers on the scene go to G5.hand(event). */
(function () {
  'use strict';
  var root = document.getElementById('g5');
  if (!root) { document.addEventListener('DOMContentLoaded', start); return; }
  start();

  function start() {
    root = document.getElementById('g5');
    if (!root) return;
    var D = JSON.parse(document.getElementById('g5data').textContent);
    var S = D.state;
    var $ = function (sel) { return root.querySelector(sel); };
    var world = $('.world'), scene = $('.scene'), fxBox = $('.fx'), hint = $('.hint'), bubble = $('.bubble'), says = $('.says'), sheet = $('.sheet');
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    var tiles = {}, tool = 'hand', seed = 0, compost = 0, careDo = 'compost', page = 0, busy = false, queue = [], stroke = null, wish = null;
    var RUB = 'rubble', fam = '';   // fam: the family the seed drawer shows, '' = all
    /** What the crops of a region get one more crop for (g5_trait() in garden5.php). */
    var TRAITS = { NA: '+1 beside a tree', NWE: '+1 after rain, or beside a barrel or pond', CA: '+1 with two other families beside it', CB: '+1 in a row of three', SA: '+1 beside a path or fence' };
    function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }

    // ---------- small helpers ----------
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function img(src, cls) { return '<img' + (cls ? ' class="' + cls + '"' : '') + ' src="' + esc(src) + '" alt="" draggable="false">'; }
    function key(t) { return t.x + '-' + t.y; }
    function el(sq) { return world.querySelector('.bed[data-sq="' + sq + '"]'); }
    function crop(t) { return t && t.crop ? D.crops[t.crop] || { name: t.crop, art: ['', '', '', ''], own: '' } : null; }
    function all(state) { return Object.keys(tiles).filter(function (k) { return tiles[k].state === state; }); }
    function sleeps(n) { return n + (n === 1 ? ' sleep' : ' sleeps'); }
    function hearts(n) { for (var h = '', i = 1; i <= 5; i++) h += '<i' + (i <= n ? ' class="on"' : '') + '></i>'; return '<span class="hearts" aria-label="Soil ' + n + ' of 5">' + h + '</span>'; }
    function say(text, kind) {
      if (kind === 'new' && says.querySelector('.new')) { news.push(text); return; }   // good news waits its turn, one at a time
      var last = says.querySelector('p.ok:last-of-type'), sum = last && !kind || last && kind === 'ok' ? join(last.textContent, text) : '';
      if (sum) { text = sum; last.remove(); }
      var p = document.createElement('p');
      p.className = kind || 'ok'; p.textContent = text;
      while (says.children.length > 1) says.querySelector('p:not(.new)') ? says.querySelector('p:not(.new)').remove() : says.firstChild.remove();
      says.appendChild(p);
      setTimeout(function () { p.remove(); if (news.length && kind === 'new') say(news.shift(), 'new'); }, kind === 'new' ? 2600 + text.length * 14 : 3000);
    }
    var news = [];
    /** The word for several of a crop, from the word for one or several. */
    function many(w) { var s = Object.keys(D.crops).filter(function (k) { return D.crops[k].name === w; })[0]; return s ? D.crops[s].many : w; }
    /** Bed after bed is one story: "Planted 2 Radishes." and "Planted 1 Radish." become "Planted 3 Radishes.". '' when the two have nothing in common. */
    function join(a, b) {
      var A = /^(Planted|Watered) (\d+) ([^,]+?)\.$/.exec(a), B = /^(Planted|Watered) (\d+) ([^,]+?)\.$/.exec(b);
      if (!A || !B || A[1] !== B[1] || / and /.test(A[3] + B[3])) return '';
      if (A[1] === 'Watered') return 'Watered ' + (+A[2] + +B[2]) + ' beds.';
      return many(A[3]) === many(B[3]) ? 'Planted ' + (+A[2] + +B[2]) + ' ' + many(A[3]) + '.' : '';
    }
    /** "about 12 more harvests", from now to a sum of garden XP. */
    function harvests(xp) { var n = Math.max(1, Math.ceil((xp - S.glevel[1]) / D.pickxp)); return n + ' more harvest' + (n === 1 ? '' : 's'); }

    // ---------- the server ----------
    function api(what, data, url) {
      return new Promise(function (done) { queue.push([what, data || {}, done, url]); next(); });
    }
    function next() {
      if (busy || !queue.length) return;
      busy = true;
      var job = queue.shift(), body = new FormData();
      body.append('csrf', D.csrf); body.append('do', job[0]);
      Object.keys(job[1]).forEach(function (k) { [].concat(job[1][k]).forEach(function (v) { body.append(Array.isArray(job[1][k]) ? k + '[]' : k, v); }); });
      fetch(job[3] || D.api, { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .catch(function () { return { ok: false, msgs: [{ t: 'err', text: 'That did not go through. Try once more.' }], tiles: [], lost: true }; })
        .then(function (r) { busy = false; r.quiet = job[0] === 'round' && r.ok && (r.harvest || r.replant); gone(job[0], job[1], r); take(r); job[2](r); next(); });
    }
    /** A changed row can't say that something is gone: a bed or a thing that moved, went away or was undone. */
    function gone(what, data, r) {
      if (!r.ok) return;
      if (what === 'undo') { S.objs = []; Object.keys(tiles).forEach(function (k) { delete tiles[k]; }); }
      if (what === 'move' && String(data.obj).indexOf('-') > 0) delete tiles[data.obj];
      if (what === 'away') S.objs = S.objs.filter(function (o) { return o.id !== +data.obj; });
      if (['undo', 'move', 'away', 'g5_set', 'friend'].indexOf(what) >= 0) r.ground = true;
    }
    /** Take over what a reply changed. */
    function take(r) {
      if (!r.quiet) (r.msgs || []).forEach(function (m) { if (!(m.t === 'ok' && r.harvest && r.harvest.length)) say(m.text, m.t); });
      if (r.lost) return;
      ['energy', 'petals', 'glevel', 'plots', 'charm', 'flags', 'wants', 'cellar', 'undo'].forEach(function (k) { if (r[k] !== undefined && r[k] !== null) S[k] = r[k]; });
      if (r.seeds && !Array.isArray(r.seeds)) S.seeds = r.seeds;
      var fresh = !!r.ground;
      (r.tiles || []).forEach(function (t) {
        var k = key(t), old = tiles[k];
        if (!old || (old.state === RUB) !== (t.state === RUB) || (t.crop && !D.crops[t.crop])) fresh = true;
        tiles[k] = t;
        draw(k);
      });
      (r.objs || []).forEach(function (o) {
        fresh = true;
        S.objs = S.objs.filter(function (q) { return q.id !== o.id; });
        if (o.x >= 0) S.objs.push(o);
      });
      r.drawn = fresh ? redraw() : Promise.resolve();
      tidy();
      document.dispatchEvent(new CustomEvent('gv:garden', { detail: r }));
    }
    /** The ground itself changed: let the server draw it again. */
    function redraw() {
      return fetch(D.page + '?part=scene', { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
        if (h.indexOf('class="g5plot') < 0) return;
        world.innerHTML = h; paintCan(); turn(page); glow();
      }).catch(function () {});
    }

    // ---------- drawing ----------
    function bedHtml(t) {   // twin of g5_bed_html()
      var c = crop(t), h = '', n = Math.max(1, Math.min(3, t.stage || 1));
      if (c && t.state === 'ripe') h = img(c.art[3], 'crop s4 ripe') + '<i class="glint"></i>';
      else if (c) h = img(c.art[n - 1], 'crop s' + n);
      if (t.state === 'dry') h += '<i class="mark dry"></i>';
      if (t.state === 'pest') h += '<i class="mark pest"></i>';
      if (t.gold) h += '<i class="goldglow"></i>';
      if (t.flag) h += flag(t.flag);
      return h;
    }
    /** A village's little flag, always in the same colour. */
    function flag(slug) { return '<i class="flag f' + String(slug).split('').reduce(function (n, ch) { return n + ch.charCodeAt(0); }, 0) % 5 + '"></i>'; }
    function draw(k) {
      var b = el(k), t = tiles[k];
      if (!b || t.state === RUB) return;
      b.className = b.className.replace(/\bis-\w+/, 'is-' + t.state).replace(/\bh\d\b/, 'h' + t.hearts);
      var soil = b.querySelector('.soil');
      while (soil.nextSibling) soil.nextSibling.remove();
      soil.insertAdjacentHTML('afterend', bedHtml(t));
      b.setAttribute('aria-label', (t.crop ? crop(t).name + ', ' : '') + ({ ready: 'empty bed', planted: 'growing, ' + sleeps(t.sleeps) + ' to go', dry: 'dry', ripe: 'ripe', pest: 'pests' }[t.state] || t.state));
    }
    /** Everything around the beds that depends on the state. */
    function tidy() {
      var ripe = all('ripe').length, dry = all('dry').length, pest = all('pest').length, waiting = (S.objs || []).filter(function (o) { return o.ready; }).length;
      var words = [];
      if (ripe) words.push(ripe + ' ripe' + (Object.keys(tiles).some(function (k) { return tiles[k].gold; }) ? ', one golden' : ''));
      if (dry) words.push(dry + ' dry');
      if (pest) words.push(pest + (pest === 1 ? ' pest' : ' pests'));
      if (!words.length) words.push(all('ready').length ? all('ready').length + ' empty' : 'All is well');
      $('.status').textContent = words.join(', ');
      $('.status').style.left = $('.chip.name').offsetLeft + $('.chip.name').offsetWidth + 6 + 'px';
      $('.round').hidden = tool !== 'hand' || !(ripe || dry || pest || waiting) || !sheet.hidden;
      badge('water', dry); badge('harvest', ripe);
      root.querySelectorAll('.charm s').forEach(function (n, i) { n.classList.toggle('on', i < ((S.charm || {}).flowers || 0)); });
      if (D.crew && !$('.tool[data-tool="hand"] .all')) $('.tool[data-tool="hand"]').insertAdjacentHTML('beforeend', '<i class="all">Crew</i>');
      paintCan(); showHint();
    }
    function badge(name, n) {
      var b = $('.tool[data-tool="' + name + '"]'), s = b.querySelector('.n');
      if (!s) { s = document.createElement('i'); s.className = 'n'; b.appendChild(s); }
      s.textContent = n; s.hidden = !n || tool === name;
    }

    // ---------- tools ----------
    /** Can the held tool do something on this bed? */
    function can(t) {
      if (!t) return false;
      if (tool === 'plant') return t.state === 'ready' && seed > 0;
      if (tool === 'water') return t.state === 'dry';
      if (tool === 'harvest') return t.state === 'ripe';
      if (tool === 'care') return careDo === 'compost' ? t.state !== RUB && t.hearts < 5 && compost > 0 : (careDo === 'pick' ? t.state === 'pest' : !!t.crop && t.state !== RUB);
      return false;
    }
    function paintCan() {
      Object.keys(tiles).forEach(function (k) {
        var b = el(k); if (!b) return;
        b.classList.toggle('can', tool !== 'hand' && tool !== 'build' && can(tiles[k]) && !(stroke && stroke.done[k]));
        var fx = tool === 'plant' && seed ? linkAt(tiles[k]) : '';
        var tires = tool === 'plant' && seed && tiles[k].state === 'ready' && tiring(tiles[k], seed);
        if (tires) fx = (fx ? fx + ', ' : '') + 'tires soil';
        b.classList.toggle('link', !!fx); b.classList.toggle('tires', !!tires);
        if (fx) b.dataset.fx = fx; else delete b.dataset.fx;
      });
    }
    /** The same family as the last crop here: the bed would tire. */
    function tiring(t, id) { var f = (D.seedinfo[id] || {}).fam; return !!f && f !== 'healer' && t.fam === f; }
    /** What the held seed would give or get on this empty bed from the crops beside it. */
    function linkAt(t) {
      if (t.state !== 'ready' || !D.seedinfo[seed]) return '';
      var me = D.seedinfo[seed].crop, got = [];
      [[0, -1], [1, 0], [0, 1], [-1, 0]].forEach(function (d) {
        var nx = t.x + d[0], o = tiles[nx + '-' + (t.y + d[1])];
        if (!o || !o.crop || Math.floor(nx / 6) !== Math.floor(t.x / 6)) return;
        var fx = D.pairs[o.crop + '|' + me] || D.pairs[me + '|' + o.crop] || D.pairs[me + '|*'] || D.pairs[o.crop + '|*'];
        if (fx) got.push(fx);
      });
      got = got.slice(0, 2);
      return got[1] && got[0] === got[1] ? got[0].replace(/^([+-])1 (.+)$/, function (m, a, w) { return a + '2 ' + w + (/^sleep/.test(w) ? 's' : ''); }) : got.join(', ');
    }
    function setTool(name) {
      tool = name; root.dataset.tool = name; wish = null;
      root.querySelectorAll('.tool').forEach(function (b) {
        var on = b.dataset.tool === name;
        b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
        var tag = name !== 'hand' && b.dataset.tool !== 'hand' ? b.querySelector('.all') : null;
        if (tag) tag.remove();
        if (on && (name === 'water' || name === 'harvest')) b.insertAdjacentHTML('beforeend', '<i class="all">All</i>');
      });
      closeBubble(); drawers(null); tidy();
    }
    function tapTool(name) {
      var again = tool === name, was = openDrawer();
      if (name === 'hand') { setTool('hand'); if (again && D.crew && !was) drawers('crew'); return; }
      if (again && (name === 'water' || name === 'harvest')) return doAll(name);
      if (again && !root.querySelector('#g5-' + name + '[hidden]')) return drawers(null);
      if (!again) setTool(name);
      if (name === 'plant' || name === 'care' || name === 'build') drawers(name);
    }
    function doAll(name) {
      var sq = all(name === 'water' ? 'dry' : 'ripe');
      if (!sq.length) return say(name === 'water' ? 'Nothing is dry.' : 'Nothing is ripe yet.');
      var s = newStroke();
      s.list = sq; busyScene(true);
      sweep(name, sq, function () { busyScene(false); stroke = s; send(); });
    }
    /** The same thing on many beds, one after the other, in at most 0.7 s; then `done`. */
    function sweep(what, sq, done) {
      var step = calm.matches ? 0 : Math.min(55, 700 / Math.max(1, sq.length));
      sq.forEach(function (k, i) { setTimeout(function () { touchFx(what, k); }, i * step); });
      setTimeout(done, sq.length * step);
    }
    function busyScene(on) { root.classList.toggle('sweeping', on); }

    // ---------- one stroke of the finger ----------
    function newStroke() { return { tool: tool, done: {}, list: [] }; }
    function cellAt(x, y) {
      var plots = world.querySelectorAll('.g5plot:not(.wild)');
      for (var i = 0; i < plots.length; i++) {
        var r = plots[i].getBoundingClientRect();
        if (x >= r.left && x < r.right && y >= r.top && y < r.bottom) return { x: (plots[i].dataset.plot - 1) * 6 + Math.floor((x - r.left) / r.width * 6), y: Math.floor((y - r.top) / r.height * 6) };
      }
      return null;
    }
    function brush(x, y) {
      var c = cellAt(x, y), k = c && c.x + '-' + c.y;
      if (!k || stroke.done[k] || !can(tiles[k])) return;
      if (tool === 'plant' && stroke.list.length >= (S.seeds[seed] || 0)) { if (!stroke.out) say('That was the last ' + name(seed) + ' seed.'); stroke.out = true; return; }
      if (tool === 'care' && careDo === 'compost' && stroke.list.length >= bag().qty) { stroke.out = true; return; }
      stroke.done[k] = true; stroke.list.push(k);
      touchFx(tool === 'care' ? careDo : tool, k);
      showHint();
    }
    function name(id) { var s = D.seedinfo[id]; return s ? D.crops[s.crop].name : ''; }
    function bag() { return D.compost.filter(function (c) { return c.id === compost; })[0] || { qty: 0 }; }
    /** Send the stroke, then show what came of it. */
    function send() {
      var s = stroke, sq = s.list; stroke = null;
      if (!sq.length) { paintCan(); return; }
      var what = s.tool === 'care' ? careDo : s.tool;
      api('tend', { tool: what, sq: sq, item_id: what === 'plant' ? seed : (what === 'compost' ? compost : 0) }).then(function (r) {
        if (what === 'compost' && r.ok) { bag().qty -= sq.length; if (tool === 'care') careDrawer(); }
        sq.forEach(function (k) { var b = el(k); if (b) b.classList.remove('busy', 'gone'); if (!r.ok) draw(k); });
        if (r.harvest) harvested(r.harvest, sq, r.msgs);
        if (what === 'plant' && !(S.seeds[seed] > 0)) { seed = 0; if (tool === 'plant') { tidy(); drawers('plant'); } }
      });
    }

    // ---------- things that fly ----------
    function spot(node) { var a = node.getBoundingClientRect(), b = scene.getBoundingClientRect(); return { x: a.left - b.left + a.width / 2, y: a.top - b.top + a.height / 2, w: a.width }; }
    function bit(cls, frames, ms, delay, html) {
      if (calm.matches || !fxBox.animate) return;
      var n = document.createElement('span');
      n.className = cls; if (html) n.innerHTML = html;
      fxBox.appendChild(n);
      var a = n.animate(frames, { duration: ms, delay: delay || 0, fill: 'both', easing: 'cubic-bezier(.3,.6,.5,1)' });
      a.onfinish = a.oncancel = function () { n.remove(); };
    }
    function at(x, y, more) { return 'translate(' + x + 'px,' + y + 'px)' + (more || ''); }
    function shake(b) { if (b.animate && !calm.matches) b.animate([{ transform: 'scale(1)' }, { transform: 'scale(.9)' }, { transform: 'scale(1.06)' }, { transform: 'scale(1)' }], { duration: 260 }); }
    /** What a bed does the moment the finger is on it. The truth comes with the reply. */
    function touchFx(what, k) {
      var b = el(k); if (!b) return;
      var p = spot(b), i, r = function (n) { return (Math.random() - .5) * n; };
      b.classList.add('busy'); b.classList.remove('can'); shake(b); walk(p);
      try { sessionStorage.setItem('g5at', k); } catch (e) {}
      if (what === 'plant') {
        for (i = 0; i < 5; i++) { var x = p.x + r(p.w * .6); bit('grain', [{ transform: at(x, p.y - p.w * .8 + r(12)), opacity: 1 }, { transform: at(x + r(6), p.y + r(p.w * .4)), opacity: 1, offset: .75 }, { transform: at(x, p.y + p.w * .2), opacity: 0 }], 420, i * 35); }
        var c = D.crops[D.seedinfo[seed].crop];
        while (b.querySelector('.soil').nextSibling) b.querySelector('.soil').nextSibling.remove();
        b.insertAdjacentHTML('beforeend', img(c.art[0], 'crop s1'));
        if (!calm.matches && b.animate) b.querySelector('.crop').animate([{ transform: 'scale(0)', opacity: 0 }, { transform: 'scale(0)', opacity: 1, offset: .45 }, { transform: 'scale(1.2)' , offset: .8 }, { transform: 'scale(1)' }], { duration: 620, easing: 'ease-out' });
      } else if (what === 'water') {
        for (i = 0; i < 9; i++) { var dx = p.x + r(p.w * .8); bit('drop', [{ transform: at(dx + 8, p.y - p.w * .7 + r(10)), opacity: 1 }, { transform: at(dx, p.y + r(p.w * .5)), opacity: 1, offset: .8 }, { transform: at(dx, p.y + p.w * .3, ' scale(1.8,.3)'), opacity: 0 }], 380, i * 28); }
        for (i = 0; i < 2; i++) bit('spark', [{ transform: at(p.x - 11 + r(p.w * .7), p.y - 11 + r(p.w * .5), ' scale(0)') }, { transform: at(p.x - 11 + r(p.w * .7), p.y - 16, ' scale(1)') }, { transform: at(p.x - 11, p.y - 26, ' scale(0)') }], 520, 280 + i * 120, img(D.img + 'ico/ico-sparkle.png'));
        b.classList.replace('is-dry', 'is-planted');
        var m = b.querySelector('.mark.dry'); if (m) m.remove();
      } else if (what === 'harvest') {
        flyHome(crop(tiles[k]).own, p); puff(p, 4);
        if (tiles[k].gold) for (i = 0; i < 8; i++) { var g = Math.PI * i / 4; bit('spark', [{ transform: at(p.x - 11, p.y - 11, ' scale(.4)') }, { transform: at(p.x - 11 + Math.cos(g) * p.w, p.y - 11 + Math.sin(g) * p.w, ' scale(1.3)') }, { transform: at(p.x - 11 + Math.cos(g) * p.w * 1.3, p.y - 11 + Math.sin(g) * p.w * 1.3, ' scale(0)') }], 700, i * 25, img(D.img + 'ico/ico-sparkle.png')); }
        b.querySelectorAll('.crop, .glint, .fruit, .goldglow').forEach(function (n) { n.remove(); });
      } else if (what === 'compost') { puff(p, 7); }
      else if (what === 'pick') { var s = b.querySelector('.mark.pest'); if (s) s.remove(); bit('bug', [{ transform: at(p.x - 14, p.y - 14) }, { transform: at(p.x + p.w, p.y - p.w * 1.2, ' rotate(220deg)'), offset: .6 }, { transform: at(p.x + p.w * 2, p.y - p.w * .2, ' rotate(400deg)'), opacity: 0 }], 620, 0, img(D.img + 'animals/snail.png')); }
      else puff(p, 6);
    }
    function puff(p, n) { for (var i = 0; i < n; i++) { var a = Math.PI * 2 * i / n; bit('dust', [{ transform: at(p.x - 5, p.y + 8), opacity: 1 }, { transform: at(p.x - 5 + Math.cos(a) * p.w * .6, p.y + 4 + Math.sin(a) * p.w * .3, ' scale(.3)'), opacity: 0 }], 420); } }
    /** A crop jumps out of its bed and into the basket on the tool rail. */
    function flyHome(src, p) {
      var to = spot($('.tool[data-tool="harvest"]')), w = Math.min(56, p.w);
      bit('gift', [{ transform: at(p.x - w / 2, p.y - w / 2), easing: 'cubic-bezier(.2,.8,.4,1)' }, { transform: at(p.x - w / 2, p.y - w * 1.5, ' scale(1.35) rotate(-10deg)'), offset: .35, easing: 'cubic-bezier(.6,0,.9,.6)' }, { transform: at(to.x - w / 2, to.y - w / 2, ' scale(.45) rotate(24deg)') }], 760, 0, img(src));
      setTimeout(function () { shake($('.tool[data-tool="harvest"]')); }, calm.matches ? 0 : 740);
    }
    /** Numbers over the beds and one line with the reasons. */
    function harvested(list, sq, msgs) {
      var p = sq.length && el(sq[sq.length - 1]) ? spot(el(sq[sq.length - 1])) : null;
      list.forEach(function (h, i) {
        var c = D.crops[h.crop] || { name: h.crop, own: '' };
        if (p) bit('plus', [{ transform: at(p.x - 20, p.y - 10 - i * 22), opacity: 0 }, { transform: at(p.x - 20, p.y - 34 - i * 22), opacity: 1, offset: .2 }, { transform: at(p.x - 20, p.y - 64 - i * 22), opacity: 0 }], 1500, 300, '+' + h.n + ' ' + esc(c.name));
      });
      var sum = tally(list), back = seedsBack(msgs);
      if (sum.length === 1) say((D.crops[sum[0].crop] || { name: sum[0].crop }).name + ' x' + sum[0].n + ': ' + why(sum[0].why) + (back ? '. ' + back : ''));
      else say(sum.map(function (h) { return ((D.crops[h.crop] || {}).name || h.crop) + ' x' + h.n; }).join(', ') + (back ? '. ' + back : ''));
    }
    /** One row a crop, with the reasons added up. */
    function tally(list) {
      var sum = [];
      (list || []).forEach(function (g) {
        var a = sum.filter(function (q) { return q.crop === g.crop; })[0];
        if (!a) sum.push(a = { crop: g.crop, n: 0, xp: 0, why: [] });
        a.n += g.n; a.xp += g.xp || 0;
        (g.why || []).forEach(function (w) { var o = a.why.filter(function (q) { return q[0] === w[0]; })[0]; if (o) o[1] += w[1]; else a.why.push([w[0], w[1]]); });
      });
      return sum;
    }
    function seedsBack(msgs) { var m = (msgs || []).map(function (q) { return q.text; }).join(' ').match(/Seeds back: ([^.]+)/); return m ? 'Seeds back: ' + m[1] : ''; }
    function why(rows) { return (rows || []).length === 1 && rows[0][0] === 'base' ? '' : (rows || []).map(function (w, i) { return (i && w[1] > 0 ? '+' : '') + w[1] + ' ' + w[0]; }).join(', '); }

    // ---------- the gnome ----------
    var gno = $('.gnomo'), here = null, resting = 0;
    /** Walk to the left side of a spot, never faster than the eye, never slower than the finger. */
    function walk(p, stroll) {
      if (!gno) return;
      var c = parseFloat(getComputedStyle(gno).width) || 50, x = Math.max(0, Math.min(scene.clientWidth - c, p.x - c * 1.05)), y = p.y - c * .85;
      if (p.x < c) x = p.x + c * .4;
      var far = here ? Math.hypot(x - here.x, y - here.y) : 0, t = calm.matches || !here ? 0 : Math.min(stroll ? 4 : .7, far / (stroll ? 45 : 420));
      gno.hidden = false;
      gno.style.setProperty('--walk', t + 's');
      gno.style.transform = at(x, y);
      gno.classList.toggle('left', !!here && x < here.x); gno.classList.toggle('walks', t > .05);
      here = { x: x, y: y };
      clearTimeout(resting);
      resting = setTimeout(function () { gno.classList.remove('walks'); clearTimeout(resting); resting = setTimeout(stroll ? wander : stepAside, stroll ? 8000 + Math.random() * 9000 : 1100); }, t * 1000);
    }
    /** The middles of the cells in view with nothing on them, paths included. */
    function freeSpots() {
      var used = {}, out = [];
      Object.keys(tiles).forEach(function (k) { used[k] = 1; });
      root.querySelectorAll('.obj:not(.flat)').forEach(function (o) { var r = o.getBoundingClientRect(), n = cellPx(), c = cellAt(r.left + 5, r.top + 5); if (c) for (var i = 0; i < Math.round(r.width / n); i++) for (var j = 0; j < Math.round(r.height / n); j++) used[(c.x + i) + '-' + (c.y + j)] = 1; });
      var pg = world.querySelectorAll('.g5page')[page];
      if (pg) pg.querySelectorAll('.g5plot:not(.wild)').forEach(function (pl) {
        var r = pl.getBoundingClientRect(), s0 = scene.getBoundingClientRect(), c = r.width / 6;
        for (var y = 0; y < 6; y++) for (var x = 0; x < 6; x++) if (!used[((pl.dataset.plot - 1) * 6 + x) + '-' + y]) out.push({ x: r.left - s0.left + (x + .5) * c, y: r.top - s0.top + (y + .5) * c });
      });
      return out;
    }
    function cellPx() { return parseFloat(getComputedStyle(root).getPropertyValue('--cell')) || 60; }
    /** Off the beds, to the nearest bit of grass, so nothing stays hidden behind the hat. */
    function stepAside() {
      var c = cellPx(), best = null, d = 1e9;
      freeSpots().forEach(function (q) { var n = Math.hypot(q.x - c / 2 - here.x, q.y - c * .7 - here.y); if (n < d) { d = n; best = q; } });
      if (best) walk({ x: best.x + c * .5, y: best.y + c * .1 }, true);
    }
    /** Nothing to do: a little stroll over the grass. */
    function wander() {
      var free = freeSpots(), c = cellPx();
      if (calm.matches || document.hidden || openDrawer() || !bubble.hidden || !free.length) { resting = setTimeout(wander, 9000); return; }
      var q = free[Math.floor(Math.random() * free.length)];
      walk({ x: q.x + c * .5, y: q.y + c * .1 }, true);
    }

    // ---------- the hint line ----------
    function showHint() {
      var n = stroke ? stroke.list.length : 0, h = '';
      if (tool === 'plant' && seed) {
        var s = D.seedinfo[seed], left = (S.seeds[seed] || 0) - n;
        h = '<button type="button" class="held" data-open="g5-plant">' + img(D.crops[s.crop].own) + esc(name(seed)) + ' x' + left + '</button><span>' + (n ? n + (n === 1 ? ' bed' : ' beds') + '. Let go to plant.' : (TRAITS[s.home] ? '' : 'Draw over the empty beds. ') + cap(s.fam) + ', ' + sleeps(s.sleeps) + '.' + (TRAITS[s.home] ? ' ' + TRAITS[s.home] + '.' : '')) + '</span>';
      } else if (tool === 'water') h = '<span>&nbsp;Draw over dry beds, or tap Water again for all.</span>';
      else if (tool === 'harvest') h = '<span>&nbsp;Draw over ripe crops, or tap Harvest again for all.</span>';
      else if (tool === 'care' && !openDrawer()) h = '<span>&nbsp;' + (careDo === 'compost' ? 'Feed beds with fewer than 5 hearts. ' + bag().qty + ' left.' : (careDo === 'pick' ? 'Tap the beds with pests.' : 'Tap a crop to dig it up. It is gone for good.')) + '</span>';
      hint.innerHTML = h; hint.hidden = !h || !!openDrawer();
    }

    // ---------- drawers ----------
    function openDrawer() { return root.querySelector('.drawer:not([hidden])'); }
    function drawers(which) {
      root.querySelectorAll('.drawer').forEach(function (d) { d.hidden = d.id !== 'g5-' + which; });
      closeBubble();
      if (which === 'plant') plantDrawer();
      if (which === 'care') careDrawer();
      if (which === 'build') window.G5 && window.G5.build && window.G5.build();
      if (which === 'crew') crewDrawer();
      if (which === 'spot') { charmList(); levelRow(); }
      showHint();
    }
    function shell(id, title, body) { $('#' + id).innerHTML = '<header><b>' + esc(title) + '</b><button type="button" class="x" data-close aria-label="Close">×</button></header><div class="dbody">' + body + '</div>'; }
    function plantDrawer() {
      var last = +(localStorage.getItem('g5seed') || 0);
      var ids = Object.keys(S.seeds).map(Number).filter(function (id) { return S.seeds[id] > 0 && D.seedinfo[id]; });
      ids.sort(function (a, b) { var A = D.seedinfo[a], B = D.seedinfo[b]; return (B.in - A.in) || ((b === last) - (a === last)) || (A.sleeps - B.sleeps) || name(a).localeCompare(name(b)); });
      var asks = ids.filter(function (id) { return wanted(D.seedinfo[id].crop); }).slice(0, 3).map(function (id) { var w = wanted(D.seedinfo[id].crop); return flag(w) + ' ' + esc((S.flags || {})[w] || D.places[w] || 'A village') + ' wants ' + esc(name(id).toLowerCase()) + '.'; }).join('<br>');
      var fams = ['root', 'leaf', 'fruit', 'healer', 'flower'].filter(function (f) { return ids.some(function (id) { return D.seedinfo[id].fam === f; }); }), chips = '', kept = (S.cellar || {}).in || [];
      if (ids.length > 10 && fams.length > 1) chips = '<div class="fams">' + [''].concat(fams).map(function (f) { return '<button type="button" class="' + (f === fam ? 'on' : '') + '" data-fam="' + f + '">' + (f ? cap(f) : 'All') + '</button>'; }).join('') + '</div>'; else fam = '';
      if (fam) ids = ids.filter(function (id) { return D.seedinfo[id].fam === fam; });
      if (kept.length) chips = '<div class="kept">' + kept.map(function (p) { var c = D.crops[p.crop]; return '<button type="button" class="line" data-cellar="' + p.id + '">' + img(c.own) + '<span><b>' + esc(c.name) + '</b><small>From the Root Cellar, as grown as it was.</small></span></button>'; }).join('') + '</div>' + chips;
      shell('g5-plant', wish ? 'What goes in here?' : 'Pick a seed', ids.length || kept.length ? chips + '<div class="seeds">' + ids.map(function (id) {
        var s = D.seedinfo[id];
        return '<button type="button" class="seed' + (id === seed ? ' on' : '') + (s.in ? '' : ' off') + '" data-seed="' + id + '" aria-label="' + esc(name(id) + ', ' + S.seeds[id] + ' seeds, ' + sleeps(s.sleeps) + (s.in ? '' : ', out of season')) + '">' + img(D.crops[s.crop].own) + '<i class="z">' + s.sleeps + 'z</i><i class="q">x' + S.seeds[id] + '</i><b>' + esc(name(id)) + '</b>' + '<em' + (wish && tiring(tiles[wish], id) ? ' class="no">tires soil' : '>' + s.fam) + '</em>' + (wanted(s.crop) ? flag(wanted(s.crop)) : '') + '</button>';
      }).join('') + '</div>' + (asks ? '<p class="note asks">' + asks + '</p>' : '') + '<p class="note">z = sleeps until it is ripe. Grey = out of season, one sleep longer. The same family twice tires a bed.</p>'
        : '<p>Your seed pouch is empty.</p><a class="gbtn" href="' + esc(D.shopUrl) + '">To the shops</a>');
    }
    function wanted(crop) { return (S.wants || {})[crop] || ''; }
    /** How far the garden is, and what its next levels bring. */
    function levelRow() {
      var g = S.glevel, h = '<b>Garden level ' + g[0] + '</b>';
      if (g[2] > 0) h += '<progress max="' + g[2] + '" value="' + g[1] + '"></progress>';
      Object.keys(D.gates).map(Number).filter(function (n) { return n > g[0]; }).slice(0, 2).forEach(function (n) { h += '<small>Level ' + n + ', ' + harvests(D.gatexp[n]) + ': ' + esc(D.gates[n].join(', ')) + '.</small>'; });
      root.querySelector('.glevel').innerHTML = h;
    }
    function careDrawer() {
      var h = '<p class="note">The hearts show how rich each bed is.</p>';
      D.compost.forEach(function (c) { h += '<button type="button" class="line' + (careDo === 'compost' && compost === c.id ? ' on' : '') + '" data-compost="' + c.id + '"' + (c.qty > 0 ? '' : ' disabled') + '>' + img(c.img) + '<span><b>' + esc(c.name) + '</b><small>Feeds a bed. One a day for each bed.</small></span><em>x' + c.qty + '</em></button>'; });
      if (!D.compost.length) h += '<p>No compost in your satchel. A compost bin makes some each day.</p>';
      var pests = all('pest').length;
      h += '<button type="button" class="line' + (careDo === 'pick' ? ' on' : '') + '" data-care="pick"' + (pests ? '' : ' disabled') + '>' + img(D.img + 'animals/snail.png') + '<span><b>Pick pests</b><small>' + (pests ? 'They hold a crop up until you do.' : 'None about today.') + '</small></span><em>' + (pests || '') + '</em></button>';
      h += '<button type="button" class="line' + (careDo === 'dig' ? ' on' : '') + '" data-care="dig">' + img(D.img + 'ph/worn-trowel.png') + '<span><b>Dig up</b><small>Takes a crop out for good.</small></span></button>';
      shell('g5-care', 'Care for the soil', h);
    }
    /** Five jobs, one pal each. `pick` = the job being filled. */
    function crewDrawer(pick) {
      var c = D.crew, h = '', who = '';
      if (!c) return drawers(null);
      if (pick) {
        var job = c.roles.filter(function (q) { return q.role === pick; })[0];
        c.pals.forEach(function (p) { who += '<button type="button" class="pal" data-crew="' + pick + '" data-pal="' + p.uid + '"' + (p.rest ? ' disabled' : '') + '>' + img(p.img) + '<b>' + esc(p.name) + '</b>' + (p.rest || p.party ? '<small>' + (p.rest ? 'resting' : 'with you') + '</small>' : '') + '</button>'; });
        h = '<p>' + esc(job.what) + '</p>' + (who ? '<div class="pals">' + who + '</div>' : '<p>' + (c.n ? 'Every pal is busy. Call one home first.' : 'No pal is free. Finish a puzzle and a new pal comes along.') + '</p>') + '<button type="button" class="gbtn alt" data-crewjob="">Back</button>';
        return shell('g5-crew', job.label + ': who?', h);
      }
      c.roles.forEach(function (q) {
        var full = !q.pal && c.n >= c.max;
        h += '<button type="button" class="line crewrow' + (q.pal ? ' on' : '') + '" ' + (q.pal ? 'data-crew="' + q.role + '" data-pal="0"' : 'data-crewjob="' + q.role + '"') + (full ? ' disabled' : '') + '>' + (q.pal ? img(q.pal.img) : '<i class="empty">' + (full ? '' : '+') + '</i>')
          + '<span><b>' + esc(q.label) + (q.pal ? ': ' + esc(q.pal.name) : '') + '</b><small>' + esc(q.pal && q.pal.tired ? 'Tired of it, and slow. A day at home helps.' : q.what) + '</small></span>' + (q.pal ? '<em>Home</em>' : '') + '</button>';
      });
      shell('g5-crew', 'Crew ' + c.n + ' of ' + c.max, h + '<p class="note">They start at six in the morning, before you are up.' + (c.more ? ' One more pal: ' + esc(c.more.replace(/^O/, 'o')) : '') + '</p>');
    }

    // ---------- the bubble by a bed ----------
    function closeBubble() { bubble.hidden = true; root.querySelectorAll('.bed.sel').forEach(function (b) { b.classList.remove('sel'); }); }
    function bubbleAt(k, html, also) {
      closeBubble();
      var b = el(k), p = spot(b), W = scene.clientWidth;
      b.classList.add('sel'); if (also && el(also)) el(also).classList.add('sel');
      bubble.innerHTML = html; bubble.hidden = false;
      var w = bubble.offsetWidth, h = bubble.offsetHeight, x = Math.max(6, Math.min(W - w - 6, p.x - w / 2)), under = p.y - p.w / 2 - h - 12 < 4;
      bubble.style.left = x + 'px';
      bubble.style.top = (under ? Math.min(scene.clientHeight - h - 4, p.y + p.w / 2 + 12) : p.y - p.w / 2 - h - 12) + 'px';
      bubble.style.setProperty('--tip', (p.x - x) + 'px'); bubble.classList.toggle('below', under);
    }
    function btn(act, label, k, alt) { return '<button type="button" class="gbtn' + (alt ? ' alt' : '') + '" data-act="' + act + '" data-k="' + k + '">' + label + '</button>'; }
    function bedBubble(k, more) {
      var t = tiles[k], c = crop(t), h;
      if (t.state === RUB) {
        var pal = mate(k), cost = S.plots && S.plots.clear;
        h = '<b>Under the rubble</b><p>' + (cost ? (cost.free ? 'Burdock lends a hand. Free.' : cost.petals + ' Petals and ' + cost.planks + (cost.planks === 1 ? ' plank' : ' planks') + ' for two beds.') : 'Good earth, two beds of it.') + '</p><div class="acts">' + btn('clear', 'Clear two', k) + '</div>';
        return bubbleAt(k, h, pal);
      }
      if (t.state === 'ready') h = '<b>Empty bed</b><p>' + hearts(t.hearts) + (t.fam ? '<br>Last crop: ' + t.fam + '. ' + (t.fam === 'healer' ? 'The soil liked it.' : 'Another family now.') : '') + '</p><div class="acts">' + btn('plant', 'Plant', k) + (D.compost.length && t.hearts < 5 ? btn('compost', 'Feed', k, 1) : '') + '</div>';
      else {
        h = '<b>' + esc(c.name) + '</b><p>' + (t.state === 'dry' ? 'Dry. It waits for water.' : (t.state === 'pest' ? esc(t.bug || 'Something') + ' on it. It waits.' : (t.state === 'ripe' ? 'Ripe.' : sleeps(t.sleeps) + ' to go.'))) + (t.gives > 0 ? ' Gives ' + t.gives + '.' : '') + '<br>' + hearts(t.hearts)
          + (t.links || []).slice(0, 2).map(function (l) { var o = crop(tiles[l.to]); return '<br>' + esc(l.fx) + (o ? ' from the ' + esc(o.name.toLowerCase()) : ''); }).join('')
          + (t.gold ? '<br><b class="au">Golden: 3 more by hand</b>' : '') + (t.flag ? '<br>Wanted in ' + esc((S.flags || {})[t.flag] || D.places[t.flag] || 'a village') : '') + '</p><div class="acts">'
          + (t.state === 'dry' ? btn('water', 'Water', k) : (t.state === 'pest' ? btn('pick', 'Pick it off', k) : (t.state === 'ripe' ? btn('harvest', 'Harvest', k) : (D.compost.length && t.hearts < 5 ? btn('compost', 'Feed', k) : btn('close', 'Good', k)))))
          + (more ? btn('dig', 'Dig up', k, 1) + (c.stays && S.cellar ? btn('store', 'To the cellar' + (S.cellar.cost ? '<small>' + S.cellar.cost + ' Petals</small>' : ''), k, 1) : '') : btn('more', 'More', k, 1)) + '</div>';
      }
      bubbleAt(k, h);
    }
    /** The second bed of a pair of rubble beds: the nearest one. */
    function mate(k) {
      var a = tiles[k], best = null, d = 99;
      all(RUB).forEach(function (o) { var t = tiles[o], n = Math.abs(t.x - a.x) + Math.abs(t.y - a.y); if (o !== k && n < d) { d = n; best = o; } });
      return best;
    }
    function clear(k) {
      var sq = [k, mate(k)].filter(Boolean);
      closeBubble();
      sq.forEach(function (q) { var b = el(q); if (b) { shake(b); puff(spot(b), 9); } });
      api('clear', { sq: sq }).then(function (r) { if (r.ok) sq.forEach(function (q) { setTimeout(function () { var b = el(q); if (b) puff(spot(b), 8); }, 250); }); });
    }
    /** One bed, one action, without holding a tool. */
    function once(what, k) {
      var was = tool; closeBubble();
      if (what === 'compost') compost = compost || (D.compost[0] || {}).id;
      tool = what === 'compost' || what === 'pick' || what === 'dig' ? 'care' : what;
      if (tool === 'care') careDo = what;
      stroke = newStroke(); stroke.list.push(k); stroke.done[k] = true;
      touchFx(what, k); send();
      tool = was; tidy();
    }

    // ---------- Morning round ----------
    function round(replant) {
      var ripe = all('ripe'), dry = all('dry');
      sheet.hidden = true; $('.round').hidden = true;
      if (replant) return askRound(replant);
      busyScene(true);
      sweep('water', dry, function () { sweep('pick', all('pest'), function () { sweep('harvest', ripe, function () { busyScene(false); askRound(0); }); }); });
    }
    function askRound(replant) {
      api('round', { replant: replant || 0 }).then(function (r) {
        Object.keys(tiles).forEach(function (k) { var b = el(k); if (b && b.classList.contains('busy')) { b.classList.remove('busy'); draw(k); } });
        if (r.ok && (r.harvest || r.replant)) setTimeout(function () { roundCard(r); }, calm.matches || replant ? 0 : 750);
        else tidy();
      });
    }
    /** One of the two answers, with its price in soil. */
    function chip(act, label, o, first, lit) { return o ? '<button type="button" class="gbtn alt chip2' + (lit ? ' lit' : '') + '" data-replant="' + act + '"><span>' + label + '<small>' + first + (o.hearts ? 'costs ' + o.hearts + (o.hearts === 1 ? ' soil heart' : ' soil hearts') : 'the soil can take it') + '</small></span></button>' : ''; }
    /** With a tired bed about, turning the beds is the better answer and looks it. */
    function tiredBeds() { return Object.keys(tiles).some(function (k) { return tiles[k].state !== RUB && tiles[k].hearts <= 2; }); }
    function roundCard(r) {
      var xp = 0, h = '<div class="card" role="dialog" aria-modal="true" aria-label="Morning round"><h2>Morning round</h2>';
      var sum = tally(r.harvest);
      if (sum.length) h += '<ul class="got">' + sum.map(function (g) { xp += g.xp || 0; var c = D.crops[g.crop] || { name: g.crop, own: '' }; return '<li>' + img(c.own) + '<span><b>' + esc(c.name) + ' x' + g.n + '</b><small>' + esc(why(g.why)) + '</small></span></li>'; }).join('') + '</ul>';
      if (xp) h = h.replace('</h2>', ' <small>+' + xp + ' XP</small></h2>');
      var back = seedsBack(r.msgs), tell = (back ? [{ text: back + '.' }] : []).concat((r.msgs || []).filter(function (m) { return !/^You picked/.test(m.text); }));
      var LV = /^You are level (\d+) now!$/, lv = 0;   // a new level stands first, with a hat
      tell = tell.filter(function (m) { var q = LV.exec(m.text); if (q) lv = Math.max(lv, +q[1]); return !q; });
      var pages = [], NEW = /^\W*New Almanac page: (.+?)!$/;   // eight new pages are one line
      tell = tell.filter(function (m) { var q = NEW.exec(m.text); if (q) pages.push(q[1]); return !q; });
      if (pages.length) tell.push({ text: (pages.length > 1 ? 'New Almanac pages: ' : 'New Almanac page: ') + pages.join(', ') + '.' });
      tell.sort(function (a, b) { return /^\ud83c\udfc6/.test(a.text) - /^\ud83c\udfc6/.test(b.text); });   // prizes after what the garden did
      if (lv) h = h.replace('</h2>', '</h2><p class="lvup">' + img(D.img + 'ph/hat-bloomcaller.png') + '<b>You are level ' + lv + ' now!</b></p>');
      if (tell.length) h += '<ul class="news">' + tell.map(function (m) { return '<li>' + esc(m.text) + '</li>'; }).join('') + '</ul>';
      if (r.replant) {
        h += '<div class="acts"><p class="also"><b>Plant the empty beds?</b> Same family twice tires the soil.</p>'
          + chip('same', 'Same again', r.replant.same, '') + chip('turn', 'Turn the beds', r.replant.turn, r.replant.turn && r.replant.turn.links ? (r.replant.turn.links > 0 ? '+' : '') + r.replant.turn.links + ' good neighbour' + (Math.abs(r.replant.turn.links) === 1 ? '' : 's') + ', ' : '', tiredBeds())
          + '<button type="button" class="later" data-done>Not now</button></div>';
      } else h += '<div class="acts"><button type="button" class="gbtn" data-done>Lovely</button></div>';
      sheet.innerHTML = h + '</div>'; sheet.hidden = false; tidy();
      var c = sheet.querySelector('.card'); c.tabIndex = -1; c.focus({ preventScroll: true });   // on the card: neither answer is chosen for them
    }

    // ---------- the visitor at the fence ----------
    /** Who came, what they say and the one thing to do: give scraps, give Percy seeds of a kind, or greet a creature that was calmed. */
    function friendCard() {
      var f = (S.charm || {}).friend, w = f && f.want, h, ids;
      if (!f) return;
      h = '<div class="card visit" role="dialog" aria-modal="true" aria-label="' + esc(f.name) + '"><div class="who">' + img(world.querySelector('.friend img').src) + '<div><h2>' + esc(f.name) + '</h2><p>' + esc(f.done ? 'You have met today. ' + f.name + ' stays until evening.' : f.line || 'Here for a visit.') + '</p></div></div>';
      if (f.done) h += '<div class="acts"><button type="button" class="gbtn" data-done>See you</button></div>';
      else if (w && w.kind === 'seeds') {
        ids = Object.keys(S.seeds).map(Number).filter(function (id) { return S.seeds[id] >= w.n && D.seedinfo[id]; });
        h += '<p class="also">' + (ids.length ? 'Give ' + w.n + ' seeds of one kind. A new kind comes back.' : esc(f.name) + ' swaps ' + w.n + ' seeds of one kind for a new kind. You have too few just now.') + '</p>'
          + (ids.length ? '<div class="seeds">' + ids.map(function (id) { return '<button type="button" class="seed" data-give="' + id + '">' + img(D.crops[D.seedinfo[id].crop].own) + '<i class="q">x' + S.seeds[id] + '</i><b>' + esc(name(id)) + '</b></button>'; }).join('') + '</div>' : '')
          + '<div class="acts"><button type="button" class="later" data-done>Not now</button></div>';
      } else h += '<div class="acts"><button type="button" class="gbtn" data-give="0">' + (w ? 'Give Food Scraps<small>' + (w.max > w.n ? w.n + ' to ' + w.max : w.n) + '</small>' : 'Say hello') + '</button><button type="button" class="later" data-done>Not now</button></div>';
      sheet.innerHTML = h + '</div>'; sheet.hidden = false; tidy();
      var c = sheet.querySelector('.card'); c.tabIndex = -1; c.focus({ preventScroll: true });
    }
    function charmList() {
      var l = (S.charm || {}).list || [];
      root.querySelector('.charmlist').innerHTML = l.map(function (f) { var ok = f[2] >= f[3]; return '<li class="' + (ok ? 'on' : '') + '"><s></s><span>' + esc(f[1].charAt(0).toUpperCase() + f[1].slice(1)) + '</span>' + (f[3] > 1 ? '<em>' + Math.min(f[2], f[3]) + ' of ' + f[3] + '</em>' : '') + '</li>'; }).join('');
    }

    // ---------- plots ----------
    function pages() { return world.querySelectorAll('.g5page').length; }
    function turn(n) {
      var was = page;
      page = Math.max(0, Math.min(pages() - 1, n));
      world.style.transform = $('.glows').style.transform = page ? 'translateX(' + -100 * page + '%)' : '';
      $('.prev').hidden = page < 1; $('.next').hidden = page >= pages() - 1;
      closeBubble();
      if (was !== page && window.G5 && window.G5.turned) window.G5.turned();
      if (gno && was !== page) {   // he comes along, unless there is only thicket
        gno.classList.add('gone');
        setTimeout(function () { var f = freeSpots(), q = f[Math.floor(f.length * .45)]; if (!q) return; here = null; walk({ x: q.x + cellPx() * .5, y: q.y + cellPx() * .1 }, true); gno.classList.remove('gone'); }, 380);
      }
    }

    /** After eight the lanterns are lit: pools of light over the dusk, one for each lamp and each kitchen. */
    function glow() {
      var box = $('.glows'), w = world.getBoundingClientRect(), h = '';
      if (!root.classList.contains('lit')) return;
      var lamps = world.querySelectorAll('.t-light, .b-kitchen, .b-hovel, [class*="b-lamp-"]');
      for (var i = 0; i < lamps.length; i++) h += '<i class="' + (/b-(lamp-\w+)/.exec(lamps[i].className) || ['', ''])[1] + '"></i>';
      box.innerHTML = h;
      lamps.forEach(function (o, n) { var q = o.getBoundingClientRect(); box.children[n].style.left = q.left - w.left + q.width / 2 + 'px'; box.children[n].style.top = q.top - w.top + q.height / 2 + 'px'; });
    }

    // ---------- fingers ----------
    var down = null;
    function build(ev) { down = null; if (ev.isPrimary && window.G5.hand) window.G5.hand(ev); }
    scene.addEventListener('pointerdown', function (ev) {
      if (tool === 'build') return build(ev);
      if (ev.button || !ev.isPrimary) return;
      due = '';
      down = { x: ev.clientX, y: ev.clientY, target: ev.target, moved: false };
      if (openDrawer()) { down.closing = true; return; }
      if (['plant', 'water', 'harvest', 'care'].indexOf(tool) >= 0 && ev.clientX - root.getBoundingClientRect().left >= (ev.pointerType === 'touch' ? 24 : 0)) {
        if (stroke) return;
        stroke = newStroke(); brush(ev.clientX, ev.clientY);
        try { scene.setPointerCapture(ev.pointerId); } catch (e) {}
      }
    });
    scene.addEventListener('pointermove', function (ev) {
      if (tool === 'build') return build(ev);
      if (!down || !ev.isPrimary) return;
      if (Math.abs(ev.clientX - down.x) + Math.abs(ev.clientY - down.y) > 12) down.moved = true;
      if (!stroke) return;
      (ev.getCoalescedEvents ? ev.getCoalescedEvents() : [ev]).concat(ev).forEach(function (e) { brush(e.clientX, e.clientY); });
    });
    scene.addEventListener('pointerup', function (ev) {
      if (tool === 'build') return build(ev);
      if (!down || !ev.isPrimary) return;
      var d = down, dx = ev.clientX - d.x; down = null;
      if (d.closing) return drawers(null);
      if (stroke) { var some = stroke.list.length; send(); if (!some && !d.moved) missed(d); tidy(); return; }
      if (tool === 'hand' && d.moved) { if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(ev.clientY - d.y)) turn(page + (dx < 0 ? 1 : -1)); return; }
      if (!d.moved) tap(d);
    });
    scene.addEventListener('pointercancel', function (ev) { if (tool === 'build') return build(ev); down = null; if (stroke) send(); });
    /** A tap with a tool on a bed it can do nothing for. */
    function missed(d) {
      var c = cellAt(d.x, d.y), t = c && tiles[c.x + '-' + c.y];
      if (!t) return;
      if (tool === 'plant' && !seed) return drawers('plant');
      if (t.state === 'ripe') return once('harvest', key(t));   // a ripe crop always comes when it is tapped
      if (t.state === RUB) return bedBubble(key(t));
      say({ plant: 'Something grows here already.', water: t.crop ? 'Still damp. No need.' : 'Nothing to water yet.', harvest: t.crop ? sleeps(t.sleeps) + ' to go.' : 'Nothing grows here yet.', care: careDo === 'compost' ? (compost ? 'This bed is as rich as it gets.' : 'Pick a compost first.') : 'Nothing to do here.' }[tool]);
    }
    var due = '';   // a card opens on the click that follows the tap; sooner, that click would land beside the card and close it
    function tap(d) {
      if (d.target.closest('[data-wild]')) return;
      if (d.target.closest('[data-friend]') && tool === 'hand') { if (d.key) friendCard(); else due = 'friend'; return; }
      var o = d.target.closest('.building');
      if (o && tool === 'hand') { if (d.key) card(o.dataset.ref); else due = o.dataset.ref; return; }
      var c = cellAt(d.x, d.y), k = c && c.x + '-' + c.y, t = tiles[k];
      if (!t) return closeBubble();
      if (t.state === 'ripe') return once('harvest', k);
      if (!bubble.hidden && el(k).classList.contains('sel')) return closeBubble();
      bedBubble(k);
    }
    function card(ref) {
      var d = document.getElementById('gypop-' + ref);
      if (ref === 'hovel') { location.href = D.home; return; }
      if (ref === 'barrow' && all(RUB).length) return bedBubble(all(RUB)[0]);
      if (!d) return ref === 'well' ? say('The well. Every bed stays wet for 2 sleeps.', 'ok') : (D.fixed[ref] ? say(D.fixed[ref], 'ok') : undefined);
      if (!d.open) {
        if (window.gvOpenDlg) window.gvOpenDlg(d); else d.showModal();
      }
    }
    document.addEventListener('click', function (ev) {
      var d = ev.target.closest && ev.target.closest('dialog.gycard');
      if (d && (ev.target === d || ev.target.closest('[data-pop-close]'))) { ev.preventDefault(); if (window.gvCloseDlg) window.gvCloseDlg(d); else d.close(); }
    });
    // keyboard: a bed that has the focus answers to Enter
    scene.addEventListener('click', function (ev) {
      if (ev.detail) return;
      var b = ev.target.closest('.bed, .building, .friend'); if (!b) return;
      var r = b.getBoundingClientRect(), p = { x: r.left + r.width / 2, y: r.top + r.height / 2, target: b, key: true };
      if (tool === 'build') { if (window.G5.tap) window.G5.tap(b); } else if (tool === 'hand') tap(p); else { stroke = newStroke(); brush(p.x, p.y); if (stroke.list.length) send(); else { stroke = null; missed(p); } }
    });

    var hold = null;
    $('.tools').addEventListener('pointerdown', function (ev) {   // a long press on Water or Harvest = all
      var b = ev.target.closest('.tool'), n = b && b.dataset.tool;
      if (n !== 'water' && n !== 'harvest') return;
      hold = { t: setTimeout(function () { hold = { did: true }; if (tool !== n) setTool(n); doAll(n); }, 550) };
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (n) { $('.tools').addEventListener(n, function () { if (hold && hold.t) { clearTimeout(hold.t); hold = null; } }); });
    root.addEventListener('contextmenu', function (ev) { ev.preventDefault(); });

    root.addEventListener('click', function (ev) {
      if (due) { var go = due; due = ''; return go === 'friend' ? friendCard() : card(go); }
      if (ev.detail && ev.target.closest('.chip.name') && ev.clientY > ev.target.closest('.chip.name').getBoundingClientRect().bottom + 2) {   // a finger just under the name means the building there
        var under = document.elementsFromPoint(ev.clientX, ev.clientY).filter(function (n) { return n.classList.contains('building'); })[0];
        if (under && tool === 'hand') return card(under.dataset.ref);
      }
      var t = ev.target, b;
      if ((b = t.closest('.tool'))) { if (hold && hold.did) { hold = null; return; } return tapTool(b.dataset.tool); }
      if (t.closest('[data-close]')) return drawers(null);
      if ((b = t.closest('[data-open]'))) return drawers(b.dataset.open.slice(3));
      if (t.closest('.prev')) return turn(page - 1);
      if (t.closest('.next')) return turn(page + 1);
      if (t.closest('.round')) return round();
      if ((b = t.closest('[data-give]'))) { sheet.hidden = true; tidy(); return api('friend', { give: b.dataset.give }).then(function () { more(); }); }
      if ((b = t.closest('[data-replant]'))) return round(b.dataset.replant);
      if (t.closest('[data-done]') || t === sheet) { sheet.hidden = true; return tidy(); }
      if ((b = t.closest('[data-fam]'))) { fam = b.dataset.fam; return plantDrawer(); }
      if ((b = t.closest('[data-cellar]'))) {
        var bed = wish || all('ready')[0];
        drawers(null); wish = null;
        return bed ? api('cellar', { sq: [bed], cellar_id: b.dataset.cellar }).then(function (r) { if (r.ok) puff(spot(el(bed)), 7); }) : say('Every bed is taken. Free one first.', 'err');
      }
      if ((b = t.closest('[data-seed]'))) {
        seed = +b.dataset.seed; try { localStorage.setItem('g5seed', seed); } catch (e) {}
        var to = wish; tool === 'plant' || setTool('plant'); drawers(null); tidy();
        if (to) { wish = null; stroke = newStroke(); stroke.list.push(to); stroke.done[to] = true; touchFx('plant', to); send(); tidy(); }
        return;
      }
      if ((b = t.closest('[data-compost]'))) { compost = +b.dataset.compost; careDo = 'compost'; drawers(null); return tidy(); }
      if ((b = t.closest('[data-care]'))) { careDo = b.dataset.care; drawers(null); return tidy(); }
      if ((b = t.closest('[data-crewjob]'))) return crewDrawer(b.dataset.crewjob);
      if ((b = t.closest('[data-crew]'))) {
        b.disabled = true;
        return api('crew', { role: b.dataset.crew, pal: b.dataset.pal }).then(function () { return more(); }).then(function () { if (!$('#g5-crew').hidden) crewDrawer(); });
      }
      if ((b = t.closest('[data-act]'))) {
        var k = b.dataset.k, a = b.dataset.act;
        if (a === 'close') return closeBubble();
        if (a === 'more') return bedBubble(k, true);
        if (a === 'clear') return clear(k);
        if (a === 'store') { closeBubble(); return api('cellar', { sq: [k] }).then(function (r) { if (r.ok) puff(spot(el(k)), 7); }); }
        if (a === 'plant') { setTool('plant'); wish = k; return drawers('plant'); }
        return once(a, k);
      }
    });
    /** Shelves, crew and building cards after something was placed, bought or handed out. */
    function more() {
      return fetch(D.page + '?part=build', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        D.shop = r.shop; D.decor = r.decor; D.crew = r.crew;
        document.getElementById('g5cards').innerHTML = r.html;
        tidy();
      }).catch(function () {});
    }

    // ---------- go ----------
    function fit() {   // whole pixels, for sharp soil lines
      var tall = matchMedia('(orientation: portrait)').matches, W = scene.clientWidth, H = scene.clientHeight;
      var c = tall ? Math.min(Math.floor(W / 6), Math.floor((H - 44) / 12), 64) : Math.min(Math.round(W / 12), Math.floor((H - 8) / 6), 64);
      if (c > 20) root.style.setProperty('--cell', c + 'px');
      closeBubble(); glow();
      if (window.G5 && window.G5.turned) window.G5.turned();
    }
    S.tiles.forEach(function (t) { tiles[key(t)] = t; });
    if (Array.isArray(S.seeds)) S.seeds = {};
    window.G5 = { harvests: harvests, data: D, state: S, tiles: tiles, api: api, redraw: redraw, more: more, say: say, setTool: setTool, card: card, drawer: drawers, openDrawer: openDrawer, shell: shell, cellAt: cellAt, cellPx: cellPx, puff: puff, spot: spot, el: el, img: img, esc: esc, bedBubble: bedBubble, closeBubble: closeBubble, linkAt: linkAt, page: function () { return page; } };
    addEventListener('resize', fit);
    fit(); turn(0); tidy();
    greet();
    /** The gnome stands where the last work was, else on the grass. */
    function greet() {
      var was = '', b, free = freeSpots(), q = free[Math.floor(free.length * .45)];
      try { was = sessionStorage.getItem('g5at') || ''; } catch (e) {}
      if (/^\d+-\d$/.test(was) && (b = el(was)) && b.getBoundingClientRect().left < scene.getBoundingClientRect().right) { walk(spot(b)); return; }
      if (q) walk({ x: q.x + cellPx() * .5, y: q.y + cellPx() * .1 }, true); else walk({ x: scene.clientWidth / 2, y: scene.clientHeight / 2 }, true);
    }
    if (D.card) card(D.card);
    if (D.build) tapTool('build');
    if (D.crewopen && D.crew) drawers('crew');
  }
})();
