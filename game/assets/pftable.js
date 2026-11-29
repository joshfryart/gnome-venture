/* pftable: the isometric puzzle table (opt-in with pftable.css; setting pfight_table).
   It does not touch a rule or the v1 board script. It adds a stage around the board (backdrop, gnome, creature), then watches the v1 DOM:
   - a piece you pick (aria-pressed) flies into the gnome's hand and floats while you decide; Undo / picking nothing sends it back to the hand;
   - a piece that appears on the board (yours or the creature's) is hidden while a copy flies from its owner's hand, arcs over the spot and SLAMS down (dust, a shake of the board);
   - when the creature's turn shows no piece, the piece it lifted drops, it is stunned for a moment and holds nothing until its next turn.
   The gnome picture comes from window.PFT_ART.gnome when a page gives one, else the head picture of the status bar. Reduced motion: no flights, pieces just appear. */
(function () {
  'use strict';
  if (window.__pft) return; window.__pft = 1;
  var reduce = false; try { reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
  function scan() { var r = document.getElementById('pfight'); if (r && r.dataset.mode === 'board' && r.classList.contains('pf-v1') && !r.dataset.pft) init(r); }
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true }); scan();

  function init(root) {
    root.dataset.pft = '1'; root.classList.add('pf-table');
    var tries = 0;
    (function wait() {
      if (!root.isConnected) return;
      if (!root.querySelector('.pfv-bwrap') || !root.querySelector('.pfb-world') || !root.querySelector('.pfc-top')) { if (tries++ < 100) setTimeout(wait, 50); return; }
      build(root);
    })();
  }
  function el(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }
  function T(x, y, sc, rx, rz, w, h) { return 'translate(' + (x - w / 2) + 'px,' + (y - h / 2) + 'px) scale(' + sc + ') rotateX(' + rx + 'deg) rotateZ(' + rz + 'deg)'; }

  function build(root) {
    var wrap = root.querySelector('.pfv-bwrap'), board = root.querySelector('.pfb-board'), world = root.querySelector('.pfb-world'), top = root.querySelector('.pfc-top'), hand = root.querySelector('#pf-hand');
    var S = { root: root, wrap: wrap, board: board, world: world, top: top, hand: hand, k: 1, fl: null, known: {}, waits: {}, ifl: null, foeTurn: false, stunTimer: 0 };
    wrap.classList.add('pft-stage');
    wrap.insertBefore(el('div', 'pft-bg'), wrap.firstChild);
    var g = el('div', 'pft-gnome'), gi = el('img'), art = window.PFT_ART && window.PFT_ART.gnome, head = top.querySelector('.pfc-meav .pfc-av img');
    gi.src = art || (head && head.src) || ''; gi.alt = ''; gi.setAttribute('aria-hidden', 'true'); g.appendChild(gi); wrap.appendChild(g); S.gnome = g;
    var st = el('div', 'pft-stars'); st.textContent = '✦✦✦'; st.setAttribute('aria-hidden', 'true'); wrap.appendChild(st);
    wrap.appendChild(top);   // the status row becomes an overlay of the stage (pftable.css)
    var hr = root.querySelector('.pfc-histrow'); if (hr) wrap.appendChild(hr);   // the played list too
    fit(S); mountEngine(S);
    var ro = window.ResizeObserver ? new ResizeObserver(function () { if (!root.isConnected) return ro.disconnect(); fit(S); }) : null;
    if (ro) { ro.observe(wrap); ro.observe(board); } else window.addEventListener('resize', function () { fit(S); });
    var nonce = (root.querySelector('[name=nonce]') || {}).value, prev = window.__pftK, carried = !!(prev && prev.n === nonce && prev.k);   // the next turn of the same fight: pieces new since the last page slam in
    if (carried) S.known = prev.k; window.__pftK = { n: nonce, k: S.known };
    sweep(S, !carried); syncHand(S);
    new MutationObserver(function () { if (!root.isConnected) return; sweep(S, false); }).observe(board, { childList: true, subtree: true });   // the v1 script may rebuild .pfb-world: watch the board
    new MutationObserver(function () { if (!root.isConnected) return; syncHand(S); }).observe(root, { attributes: true, attributeFilter: ['aria-pressed', 'class'], subtree: true, childList: false });
    new MutationObserver(function () { if (!root.isConnected) return; stepWatch(S); }).observe(root.querySelector('.pfv-row') || root, { childList: true, subtree: true, characterData: true });
    var go = root.querySelector('#pf-go'); if (go) go.addEventListener('click', function () { if (S.fl) S.fl.committed = true; }, true);
  }

  /* the proper 2.5D actors: the fight engine (fightengine.js + fightrigs.js + fightarch.js) in flat mode over the stage, the gnome and the creature as rigged puppets.
     Pictures: window.PFT_FE = { gnome: url, foe: function (slug) { return url; } } (the game: assets/img/fight/rig-<slug>.png, the gnome from gnome_parts.php); without the engine or a rig the old pictures stay. */
  function slugOf(S) { var n = S.top.querySelector('.pfc-fname b'); return n ? n.textContent.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') : ''; }
  function mountEngine(S) {
    var FE = window.FightEngine; if (!FE || !FE.DATA || reduce && false) return;
    var slug = slugOf(S), cfg = window.PFT_FE || {}, rigs = FE.DATA.rigs || {}; if (!rigs[slug]) return;
    var w = S.wrap.clientWidth, h = S.wrap.clientHeight; if (!w || !h) return;
    if (S.eng) { try { S.eng.destroy(); } catch (e) {} if (S.feHost) S.feHost.remove(); }
    var host = el('div', 'pft-fe'); S.wrap.appendChild(host); S.feHost = host;
    var cols = Math.max(6, Math.round(w / 68)), c = w / cols - 1, rows = Math.ceil(h / (c + 1)) + 1, sc = Math.max(.5, Math.min(2.4, .56 * h / (2.5 * c)));
    var eng = FE.create(host, { flat: true, cols: cols, rows: rows, scale: sc, speed: 1, terrain: function () { return ''; } });
    var av = S.top.querySelector('.pfc-foe .pfc-av'), ar = av ? rel(S, av.getBoundingClientRect()) : { x: w * .85, y: h * .2, h: h * .28 };
    function colOf(x) { return (x - c / 2) / (c + 1); } function rowOf(y) { return (y - c * .86) / (c + 1); }
    eng.add('me', { rig: 'gnome', sheet: cfg.gnome || 'assets/img/fight/rig-gnome.png', col: colOf(w * .14), row: rowOf(h * .985), side: 'me', name: 'You', hp: 20 });
    eng.add('foe', { rig: slug, sheet: cfg.foe ? cfg.foe(slug) : 'assets/img/fight/rig-' + slug + '.png', col: colOf(ar.x), row: rowOf(ar.t + ar.h * .96), flip: true, side: 'foe', name: slug, hp: 12 });
    S.eng = eng; S.feW = w; S.feH = h; S.wrap.classList.add('pft-fe-on'); if (S.gnome) S.gnome.style.display = 'none';
  }
  function pose(S, id, names) { if (!S.eng) return; for (var i = 0; i < names.length; i++) { try { var r = S.eng.pose(id, names[i]); if (r && r.length) return; } catch (e) {} } }
  function actRect(S, id) { var a = S.eng && S.eng.acts && S.eng.acts[id]; return a && a.body ? rel(S, a.body.getBoundingClientRect()) : null; }

  /* size and place the tilted board, and the creature, to the stage */
  function fit(S) {
    if (S.eng && (Math.abs(S.wrap.clientWidth - S.feW) > 4 || Math.abs(S.wrap.clientHeight - S.feH) > 4)) { clearTimeout(S.feT); S.feT = setTimeout(function () { if (S.root.isConnected) mountEngine(S); }, 120); }
    var w = S.wrap.clientWidth, h = S.wrap.clientHeight, b = S.board, bw = b.offsetWidth, bh = b.offsetHeight; if (!w || !h || !bw || !bh) return;
    var bb = (bw + bh) / Math.SQRT2;   // width of the diamond the board makes; its height is half of that (tilt 60 deg)
    S.k = Math.max(.2, Math.min(w * .72 / bb, h * .56 / (bb * .5)));
    S.root.style.setProperty('--pft-k', S.k.toFixed(3));
    S.root.style.setProperty('--pft-dy', Math.round(h * .06) + 'px'); S.root.style.setProperty('--pft-dx', Math.round(w * .05) + 'px');
    S.root.style.setProperty('--pft-fs', Math.round(Math.min(h * .3, w * .24)) + 'px');
    if (S.world) marks(S);
  }
  function rel(S, r) { var s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width / 2, y: r.top - s.top + r.height / 2, w: r.width, h: r.height, l: r.left - s.left, t: r.top - s.top }; }
  function handPt(S) { var q = actRect(S, 'me'); if (q) return { x: q.l + q.w * .74, y: q.t + q.h * .4 }; var r = S.gnome.getBoundingClientRect(), s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width * .7, y: r.top - s.top + r.height * .36 }; }
  function foePt(S) { var q = actRect(S, 'foe'); if (q) return { x: q.l + q.w * .12, y: q.t + q.h * .5 }; var a = S.top.querySelector('.pfc-foe .pfc-av'); if (!a) return { x: S.wrap.clientWidth * .8, y: S.wrap.clientHeight * .2 }; var r = a.getBoundingClientRect(), s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width * .12, y: r.top - s.top + r.height * .5 }; }
  function mkFl(S, canvas, w, h) {
    var f = el('div', 'pft-fl'); f.style.width = w + 'px'; f.style.height = h + 'px';
    if (canvas && canvas.width) { var c = el('canvas'); c.width = canvas.width; c.height = canvas.height; try { c.getContext('2d').drawImage(canvas, 0, 0); } catch (e) {} f.appendChild(c); } else f.appendChild(el('div', 'pft-slab'));
    S.wrap.appendChild(f); return f;
  }
  function fly(f, frames, ms, ease, done) {
    if (reduce || !f.animate) { f.style.transform = frames[frames.length - 1].transform; if (done) done(); return; }
    var a = f.animate(frames, { duration: ms, easing: ease || 'cubic-bezier(.25,1,.4,1)', fill: 'forwards' });
    a.onfinish = function () { f.style.transform = frames[frames.length - 1].transform; try { a.cancel(); } catch (e) {} if (done) done(); };
  }

  /* 1. pick: the piece flies into the gnome's hand and floats; put back: it returns */
  function syncHand(S) {
    var picked = S.hand.querySelector('.pf-tile[aria-pressed="true"]'), planned = S.board.querySelector('.pfb-planned');
    if (picked) { var i = picked.dataset.i; if (!S.fl || S.fl.i !== i) { if (S.fl) retire(S, false); lift(S, picked); } }
    else if (S.fl && !planned && !S.fl.committed) retire(S, true);
  }
  function lift(S, tile) {
    var cv = tile.querySelector('canvas'), r = tile.getBoundingClientRect(), a = rel(S, r), w = Math.max(40, r.width), h = Math.max(30, r.height), hp = handPt(S);
    var f = mkFl(S, cv, w, h); tile.classList.add('pft-away'); S.fl = { i: tile.dataset.i, el: f, tile: tile, w: w, h: h };
    S.wrap.classList.add('pft-holding');
    f.style.transform = T(a.x, a.y, 1, 0, 0, w, h);
    fly(f, [{ transform: T(a.x, a.y, 1, 0, 0, w, h) }, { transform: T(hp.x, hp.y - 6, 1.15, 0, 0, w, h) }], 520, null, function () { f.classList.add('pft-held'); });
  }
  function retire(S, back) {
    var o = S.fl; S.fl = null; S.wrap.classList.remove('pft-holding'); if (!o) return;
    o.el.classList.remove('pft-held');
    if (!back) { o.el.remove(); o.tile.classList.remove('pft-away'); return; }
    var a = rel(S, o.tile.getBoundingClientRect()), hp = handPt(S);
    fly(o.el, [{ transform: T(hp.x, hp.y - 6, 1.15, 0, 0, o.w, o.h) }, { transform: T(a.x, a.y, 1, 0, 0, o.w, o.h) }], 480, null, function () { o.el.remove(); o.tile.classList.remove('pft-away'); });
  }

  /* 2. a piece that appears on the board slams down from its owner's hand */
  function ownerOf(c) { var l = c.getAttribute('aria-label') || ''; return /^Your piece/.test(l) ? 'me' : /^Creature piece/.test(l) ? 'foe' : ''; }
  function sweep(S, first) {
    S.world = S.board.querySelector('.pfb-world') || S.world;
    var cells = S.world.querySelectorAll('.pfb-cell'), i, c, id;
    for (i = 0; i < cells.length; i++) {
      c = cells[i]; id = c.dataset.id; if (!id || c.classList.contains('pfb-planned') || c.classList.contains('pfb-lit')) continue;
      if (S.waits[id]) { c.classList.add('pft-wait'); continue; }
      if (S.known[id]) continue; S.known[id] = 1;
      var who = ownerOf(c); if (first || !who || reduce) continue;
      slam(S, c, id, who);
    }
    marks(S);
  }
  /* readability: the two newest plays (highest piece ids) get a ring in the owner's colour and a number tag, 1 then 2 */
  function marks(S) {
    var cells = Array.prototype.slice.call(S.world.querySelectorAll('.pfb-cell[data-id]')).filter(function (c) { return ownerOf(c) && !c.classList.contains('pfb-gone') && !c.classList.contains('pfb-planned'); });
    cells.sort(function (a, b) { return (+a.dataset.id) - (+b.dataset.id); });
    var last = cells.slice(-2), old = S.tags || []; old.forEach(function (t) { t.remove(); }); S.tags = [];
    cells.forEach(function (c) { c.classList.remove('pft-last', 'pft-lme', 'pft-lfoe'); });
    last.forEach(function (c, k) {
      c.classList.add('pft-last', ownerOf(c) === 'me' ? 'pft-lme' : 'pft-lfoe'); if (c.classList.contains('pft-wait')) return;
      var r = rel(S, c.getBoundingClientRect()), t = el('div', 'pft-tag ' + (ownerOf(c) === 'me' ? 'me' : 'foe')); t.textContent = String(k + 1 + (2 - last.length)); t.style.left = r.x + 'px'; t.style.top = (r.t + r.h * .3) + 'px'; t.title = (ownerOf(c) === 'me' ? 'You' : 'Creature') + ' played this' + (k + 1 === last.length ? ' (latest)' : ''); S.wrap.appendChild(t); S.tags.push(t);
    });
  }
  function dust(S, x, y, size) {
    for (var i = 0; i < 8; i++) {
      (function (i) { var d = el('div', 'pft-dust'); d.style.left = (x - 3) + 'px'; d.style.top = (y - 3) + 'px'; S.wrap.appendChild(d);
        var an = i / 8 * Math.PI * 2, dx = Math.cos(an) * size * .6, dy = Math.sin(an) * size * .3;
        if (d.animate) { var a = d.animate([{ transform: 'translate(0,0) scale(.8)', opacity: .95 }, { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(1.8)', opacity: 0 }], { duration: 520, easing: 'ease-out' }); a.onfinish = function () { d.remove(); }; } else d.remove(); })(i);
    }
    var r = el('div', 'pft-ring'); r.style.left = (x - size / 2) + 'px'; r.style.top = (y - size / 2) + 'px'; r.style.width = size + 'px'; r.style.height = size + 'px'; S.wrap.appendChild(r);
    if (r.animate) { var ra = r.animate([{ transform: 'scaleY(.5) scale(.4)', opacity: .8 }, { transform: 'scaleY(.5) scale(1.4)', opacity: 0 }], { duration: 450, easing: 'ease-out' }); ra.onfinish = function () { r.remove(); }; } else r.remove();
  }
  function slam(S, c, id, who) {
    var cv = c.querySelector('canvas'), r = c.getBoundingClientRect(), t = rel(S, r), lw = c.offsetWidth || 60, lh = c.offsetHeight || 60, k = S.k;
    S.waits[id] = 1; c.classList.add('pft-wait');
    var from = who === 'me' ? handPt(S) : foePt(S), f = mkFl(S, cv, lw, lh), up = Math.max(60, S.wrap.clientHeight * .28);
    if (S.fl && who === 'me') { S.fl.el.remove(); S.fl.tile.classList.remove('pft-away'); S.fl = null; S.wrap.classList.remove('pft-holding'); }
    if (who === 'foe' && S.ifl) { S.ifl.remove(); S.ifl = null; S.foeSeen = true; }
    pose(S, who === 'me' ? 'me' : 'foe', who === 'me' ? ['pluck', 'attack'] : ['attack', 'slam', 'charge', 'pounce', 'hop', 'peck', 'strike', 'smash']);
    var hs = Math.min(1.2, Math.max(.5, 64 / Math.max(lw, 1) * 1.6));
    var f0 = T(from.x, from.y, hs, 0, 0, lw, lh), f1 = T((from.x + t.x) / 2, Math.min(from.y, t.y) - up, k * 1.25, 30, 20, lw, lh), f2 = T(t.x, t.y - up * .35, k * 1.1, 60, 45, lw, lh), f3 = T(t.x, t.y, k, 60, 45, lw, lh);
    f.style.transform = f0;
    fly(f, [{ transform: f0, offset: 0 }, { transform: f1, offset: .5, easing: 'ease-out' }, { transform: f2, offset: .78 }, { transform: f3, offset: 1, easing: 'cubic-bezier(.7,0,1,.7)' }], 760, 'linear', function () {
      delete S.waits[id]; f.remove();
      var live = S.board.querySelector('.pfb-cell[data-id="' + id + '"]'); if (live) live.classList.remove('pft-wait'); marks(S);
      dust(S, t.x, t.y, Math.max(40, Math.abs(r.width)));
      S.board.classList.remove('pft-shake'); void S.board.offsetWidth; S.board.classList.add('pft-shake');
    });
  }

  /* 3. the creature's turn: it lifts a piece from its card; no piece lands, the piece drops and it is stunned */
  function stepWatch(S) {
    var fn = S.root.querySelector('.pfv-row .step .fn'), on = !!fn;
    if (on && !S.foeTurn) {
      S.foeTurn = true; S.foeSeen = false; if (reduce) return;
      var bubble = S.top.querySelector('.pf-intent-bubble img'), fp = foePt(S), w = 64, h = 48;
      var f = el('div', 'pft-fl'); f.style.width = w + 'px'; f.style.height = h + 'px';
      var sl = el('div', 'pft-slab'); if (bubble && bubble.src) { var im = el('img'); im.src = bubble.src; im.alt = ''; sl.appendChild(im); } f.appendChild(sl);
      S.wrap.appendChild(f); S.ifl = f; f.style.transform = T(fp.x, fp.y + 10, .6, 0, 0, w, h);
      fly(f, [{ transform: T(fp.x, fp.y + 10, .6, 0, 0, w, h) }, { transform: T(fp.x - 6, fp.y - 8, 1, 0, 0, w, h) }], 420, null, function () { f.classList.add('pft-held'); });
      clearTimeout(S.stunTimer); S.stunTimer = setTimeout(function () { if (S.ifl && S.foeTurn && !S.foeSeen) stun(S); }, 2200);
    } else if (!on && S.foeTurn) {
      S.foeTurn = false; clearTimeout(S.stunTimer);
      if (S.ifl && !S.foeSeen) stun(S); else if (S.ifl) { S.ifl.remove(); S.ifl = null; }
    }
  }
  function stun(S) {
    var f = S.ifl; if (!f) return; S.ifl = null; f.classList.remove('pft-held');
    var fp = foePt(S), w = parseFloat(f.style.width), h = parseFloat(f.style.height), gy = fp.y + S.wrap.clientHeight * .16;
    S.wrap.classList.add('pft-stun'); pose(S, 'foe', ['hit']);
    var b = el('div', 'pft-bubble'); b.textContent = 'Move lost: stunned until next turn'; b.style.right = '2cqw'; b.style.top = '1cqh'; b.style.maxWidth = '60cqw'; b.style.whiteSpace = 'normal'; S.wrap.appendChild(b);
    fly(f, [{ transform: T(fp.x - 6, fp.y - 8, 1, 0, 0, w, h) }, { transform: T(fp.x - 20, gy, .9, 0, 28, w, h) }, { transform: T(fp.x - 28, gy - 16, .9, 0, 40, w, h) }, { transform: T(fp.x - 34, gy, .9, 0, 55, w, h) }], 700, 'cubic-bezier(.5,0,1,.6)', function () { f.style.opacity = '.5'; });
    setTimeout(function () { S.wrap.classList.remove('pft-stun'); b.remove(); f.remove(); }, 2600);
  }
})();
