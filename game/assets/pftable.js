/* pftable: the isometric puzzle table (opt-in with pftable.css; setting pfight_table).
   It does not touch a rule or the v1 board script. It adds a stage around the board (backdrop, gnome, creature), then watches the v1 DOM:
   - a piece you pick (aria-pressed) flies into the gnome's hand and floats while you decide; Undo / picking nothing sends it back to the hand;
   - a piece that appears on the board (yours or the creature's) is hidden while a copy is thrown from its owner's hand, spins over the spot and lands (squash, hop, dust, a shake of the board);
   - resolving / leaving / struck pieces mirror the v1 cell classes (pfb-scoring, pfb-leaving, pfv-used, pfv-struck);
   - when the creature's turn shows no piece, the piece it lifted drops, it is stunned for a moment and holds nothing until its next turn.
   The actors are the fight engine's rigs (#pft-cfg or window.PFT_FE: gnome sheet, art base, engine scripts); without them the gnome picture comes from window.PFT_ART.gnome or the status bar head. Reduced motion: no flights, pieces just appear.
   Any failure while building leaves the plain v1 board (pf-table is removed). */
(function () {
  'use strict';
  if (window.__pft) return; window.__pft = 1;
  var reduce = false; try { reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
  function scan() { var r = document.getElementById('pfight'); if (r && r.dataset.mode === 'board' && r.classList.contains('pf-v1') && !r.dataset.pft) init(r); }

  /* the settings: a JSON block from the game (#pft-cfg; the Content-Security-Policy runs no inline script), or window.PFT_FE (the demo) */
  function cfgOf() { var c = {}; try { var n = document.getElementById('pft-cfg'); if (n) c = JSON.parse(n.textContent) || {}; } catch (e) {} var w = window.PFT_FE || {}; for (var k in w) c[k] = w[k]; return c; }
  /* the fight engine scripts: adventure.php loads them with the page when fight_scene is on; otherwise (and for a fight that arrived by an in-place swap, whose script tags do not run)
     they are loaded here once, in order. A failure only means no rigged actors (the old gnome picture stays). */
  var engQ = null;
  function needEngine(cb) {
    if (window.FightEngine && window.FightEngine.create) return cb();
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { needEngine(cb); }); return; }   // the page's own deferred copies run first
    if (engQ) { engQ.push(cb); return; }
    var js = (cfgOf().js || []).slice(); if (!js.length) return cb();
    engQ = [cb];
    var done = function () { var q = engQ || []; engQ = null; q.forEach(function (f) { try { f(); } catch (e) {} }); };
    var t = setTimeout(done, 8000);
    (function next() {
      if (!js.length) { clearTimeout(t); return done(); }
      var sc = document.createElement('script'); sc.src = js.shift(); sc.async = false; sc.onload = next; sc.onerror = function () { clearTimeout(t); done(); }; document.head.appendChild(sc);
    })();
  }
  function init(root) {
    root.dataset.pft = '1'; root.classList.add('pf-table');
    var tries = 0;
    needEngine(function wait() {
      if (!root.isConnected) return;
      if (!root.querySelector('.pfv-bwrap') || !root.querySelector('.pfb-world') || !root.querySelector('.pfc-top')) { if (tries++ < 100) setTimeout(wait, 50); return; }
      try { build(root); } catch (e) { root.classList.remove('pf-table'); try { console.warn('pftable: off for this fight', e); } catch (x) {} }
    });
  }
  function el(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }
  function T(x, y, sc, rx, rz, w, h) { return 'translate(' + (x - w / 2) + 'px,' + (y - h / 2) + 'px) scale(' + sc + ') rotateX(' + rx + 'deg) rotateZ(' + rz + 'deg)'; }

  var S0 = null;
  function watch(root, target, opts, fn) { var mo = new MutationObserver(function () { if (!root.isConnected) return mo.disconnect(); fn(); }); mo.observe(target, opts); return mo; }
  function build(root) {
    var wrap = root.querySelector('.pfv-bwrap'), board = root.querySelector('.pfb-board'), world = root.querySelector('.pfb-world'), top = root.querySelector('.pfc-top'), hand = root.querySelector('#pf-hand');
    var pd = {}; try { var dj = JSON.parse(document.getElementById('pf-data').textContent); (dj.pcs || []).concat(dj.gone || []).forEach(function (p) { pd[p.id] = p; }); S0 = dj; } catch (e) {}
    var S = { pd: pd, dj: S0, root: root, wrap: wrap, board: board, world: world, top: top, hand: hand, k: 1, fl: null, known: {}, waits: {}, ifl: null, foeTurn: false, stunTimer: 0 };
    wrap.classList.add('pft-stage');
    wrap.insertBefore(el('div', 'pft-bg'), wrap.firstChild);
    var g = el('div', 'pft-gnome'), gi = el('img'), art = window.PFT_ART && window.PFT_ART.gnome, head = top.querySelector('.pfc-meav .pfc-av img');
    if (!art && head && head.closest('.pfc-g25')) g.classList.add('pft-strip');   // the status bar's gnome is a strip of 8 side frames: show the first one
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
    watch(root, board, { childList: true, subtree: true }, function () { sweep(S, false); });   // the v1 script may rebuild .pfb-world: watch the board
    watch(root, root, { attributes: true, attributeFilter: ['aria-pressed', 'class'], subtree: true }, function () { syncHand(S); });
    watch(root, root.querySelector('.pfv-row') || root, { childList: true, subtree: true, characterData: true }, function () { stepWatch(S); });
    watch(root, board, { attributes: true, attributeFilter: ['class'], subtree: true }, function () { mirrorFx(S); });
    var go = root.querySelector('#pf-go'); if (go) go.addEventListener('click', function () { if (S.fl) S.fl.committed = true; }, true);
  }

  /* the proper 2.5D actors: the fight engine (fightengine.js + fightrigs.js + fightarch.js) in flat mode over the stage, the gnome and the creature as rigged puppets.
     Pictures: window.PFT_FE = { gnome: url, foe: function (slug) { return url; } } (the game: assets/img/fight/rig-<slug>.png, the gnome from gnome_parts.php); without the engine or a rig the old pictures stay. */
  function slugOf(S) { var c = cfgOf(); if (c.slug) return c.slug; var n = S.top.querySelector('.pfc-fname b'); return n ? n.textContent.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') : ''; }
  function mountEngine(S) {
    var FE = window.FightEngine; if (!FE || !FE.DATA || !FE.create) return;
    var slug = slugOf(S), cfg = cfgOf(), rigs = FE.DATA.rigs || {}, foeRig = !!rigs[slug];   // a creature with no rig keeps its still picture on the stage; the gnome is rigged either way
    var w = S.wrap.clientWidth, h = S.wrap.clientHeight; if (!w || !h) return;
    if (S.eng) { try { S.eng.destroy(); } catch (e) {} if (S.feHost) S.feHost.remove(); }
    var host = el('div', 'pft-fe'); S.wrap.appendChild(host); S.feHost = host;
    var cols = Math.max(6, Math.round(w / 68)), c = w / cols - 1, rows = Math.ceil(h / (c + 1)) + 1, sc = Math.max(.5, Math.min(2.4, .56 * h / (2.5 * c)));
    var eng; try { eng = FE.create(host, { flat: true, cols: cols, rows: rows, scale: sc, speed: 1, terrain: function () { return ''; } }); } catch (e) { host.remove(); S.feHost = null; S.eng = null; return; }
    var av = S.top.querySelector('.pfc-foe .pfc-av'), ar = av ? rel(S, av.getBoundingClientRect()) : { x: w * .85, y: h * .2, h: h * .28 };
    function colOf(x) { return (x - c / 2) / (c + 1); } function rowOf(y) { return (y - c * .86) / (c + 1); }
    try {
    eng.add('me', { rig: 'gnome', sheet: cfg.gnome || (cfg.base || 'assets/img/fight/') + 'rig-gnome.png', col: colOf(w * .13), row: rowOf(h * .97), side: 'me', name: 'You', hp: 20 });
    if (foeRig) eng.add('foe', { rig: slug, sheet: cfg.foe ? cfg.foe(slug) : (cfg.base || 'assets/img/fight/') + 'rig-' + slug + '.png', col: colOf(ar.x), row: rowOf(ar.t + ar.h * .96), flip: true, side: 'foe', name: slug, hp: 12 });
    } catch (e) { try { eng.destroy(); } catch (x) {} host.remove(); S.feHost = null; S.eng = null; return; }
    S.eng = eng; S.feW = w; S.feH = h; S.wrap.classList.add('pft-fe-on'); S.wrap.classList.toggle('pft-fe-foe', foeRig); if (S.gnome) S.gnome.style.display = 'none';
  }
  function pose(S, id, names) { if (!S.eng) return; for (var i = 0; i < names.length; i++) { try { var r = S.eng.pose(id, names[i]); if (r && r.length) return; } catch (e) {} } }
  function actRect(S, id) { var a = S.eng && S.eng.acts && S.eng.acts[id]; return a && a.body ? rel(S, a.body.getBoundingClientRect()) : null; }

  /* size and place the tilted board, and the creature, to the stage */
  function fit(S) {
    if (S.eng && (Math.abs(S.wrap.clientWidth - S.feW) > 4 || Math.abs(S.wrap.clientHeight - S.feH) > 4)) { clearTimeout(S.feT); S.feT = setTimeout(function () { if (S.root.isConnected) mountEngine(S); }, 120); }
    var w = S.wrap.clientWidth, h = S.wrap.clientHeight, b = S.board, bw = b.offsetWidth, bh = b.offsetHeight; if (!w || !h || !bw || !bh) return;
    S.k = Math.max(.2, Math.min(w * .62 / bw, h * .46 / (bh * Math.cos(38 * Math.PI / 180))));   // a straight grid, tilted back 38 degrees: the faces of the pieces stay readable
    S.root.style.setProperty('--pft-k', S.k.toFixed(3));
    S.root.style.setProperty('--pft-dy', Math.round(h * .08) + 'px'); S.root.style.setProperty('--pft-dx', '0px');
    S.root.style.setProperty('--pft-fs', Math.round(Math.min(h * .3, w * .24)) + 'px');
    var br = b.getBoundingClientRect(), sr = S.wrap.getBoundingClientRect(), hw = Math.floor(br.left - sr.left - w * .015 - 10);   // the Played list fits left of the board (the pieces stand over the board's edge)
    S.root.style.setProperty('--pft-histw', Math.max(0, hw) + 'px'); S.root.classList.toggle('pft-nohist', hw < 120);
    if (S.world) syncPieces(S);
  }
  function rel(S, r) { var s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width / 2, y: r.top - s.top + r.height / 2, w: r.width, h: r.height, l: r.left - s.left, t: r.top - s.top }; }
  function handPt(S) { var q = actRect(S, 'me'); if (q) return { x: q.l + q.w * .5, y: Math.max(34, q.t - 18) }; /* above the head: a held piece never covers the board */ var r = S.gnome.getBoundingClientRect(), s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width * .7, y: r.top - s.top + r.height * .36 }; }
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
    if (picked) { var i = picked.dataset.i; if (!S.fl || S.fl.i !== i) { if (S.fl) retire(S, false); lift(S, picked); } else if (picked.classList.contains('pfv-flipping')) reface(S, picked); }
    else if (S.fl && !planned && !S.fl.committed) retire(S, true);
  }
  /* where a picked piece floats: over the gnome's head, inside the stage, and moved off the board when the stage is small (a phone): left of it, else above it */
  function heldPt(S, w, h) {
    var p = handPt(S), b = rel(S, S.board.getBoundingClientRect()), W = S.wrap.clientWidth, hw = w * .48 + 4, hh = h * .48 + 4;
    p = { x: Math.max(hw, Math.min(W - hw, p.x)), y: Math.max(hh + 8, p.y - 6) };
    var over = function (q) { return q.x + hw > b.l && q.x - hw < b.l + b.w && q.y + hh + 6 > b.t && q.y - hh - 6 < b.t + b.h; };
    if (over(p)) { if (b.l - hw >= hw) p.x = b.l - hw; else if (b.t - hh - 6 >= hh + 8) p.y = b.t - hh - 6; }
    return p;
  }
  /* Flip redraws the hand piece (pfboardv1.js redrawTile, then pfv-flipping): the held copy takes the new face */
  function reface(S, tile) {
    var o = S.fl; if (!o || o.flipT) return;
    function draw() { var src = tile.querySelector('canvas'), dst = S.fl === o && o.el.querySelector('canvas'); if (!src || !dst || !src.width) return; dst.width = src.width; dst.height = src.height; try { dst.getContext('2d').drawImage(src, 0, 0); } catch (e) {} return dst; }
    var d = draw(); if (d && !reduce && d.animate) d.animate([{ transform: 'scaleX(1)' }, { transform: 'scaleX(0)', offset: .5 }, { transform: 'scaleX(1)' }], { duration: 360, easing: 'ease-in-out' });
    o.flipT = setTimeout(function () { o.flipT = 0; draw(); }, 520);   // and once more when the hand piece has settled
  }
  function lift(S, tile) {
    var cv = tile.querySelector('canvas'), r = tile.getBoundingClientRect(), a = rel(S, r), w = Math.max(40, r.width), h = Math.max(30, r.height), hp = heldPt(S, w, h);
    var f = mkFl(S, cv, w, h); tile.classList.add('pft-away'); S.fl = { i: tile.dataset.i, el: f, tile: tile, w: w, h: h, hp: hp };
    S.wrap.classList.add('pft-holding');
    f.style.transform = T(a.x, a.y, 1, 0, 0, w, h);
    fly(f, [{ transform: T(a.x, a.y, 1, 0, 0, w, h) }, { transform: T(hp.x, hp.y, .95, 0, 0, w, h) }], 520, null, function () { f.classList.add('pft-held'); });
  }
  function retire(S, back) {
    var o = S.fl; S.fl = null; S.wrap.classList.remove('pft-holding'); if (!o) return;
    o.el.classList.remove('pft-held');
    if (!back) { o.el.remove(); o.tile.classList.remove('pft-away'); return; }
    var a = rel(S, o.tile.getBoundingClientRect()), hp = o.hp || heldPt(S, o.w, o.h);
    fly(o.el, [{ transform: T(hp.x, hp.y, .95, 0, 0, o.w, o.h) }, { transform: T(a.x, a.y, 1, 0, 0, o.w, o.h) }], 480, null, function () { o.el.remove(); o.tile.classList.remove('pft-away'); });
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
    syncPieces(S);
  }
  /* readability (three reviews agreed): pieces are drawn upright and face-on, projected from the cell centres of the tilted plane. The plane keeps the felt, the grid and the hit-testing;
     its cells are invisible. Each piece: the real art at hand size with thickness, its number inside its corner, and for the two newest plays an outline and a 1/2 tag. */
  var TYC = { hurt: '#c2412f', guard: '#3d7fb0', heal: '#58a043', charm: '#d4689a', soothe: '#7d67c0', trick: '#8a6ad0', item: '#d09a2c' };
  function realCv(S, c, who) {   // the real piece, drawn again at hand size from the board's own data (pfparts.js), so the face is sharp
    var P = window.PFParts, p = S.pd && S.pd[c.dataset.id], d = S.dj || {};
    if (!P || !P.ok || !P.piece || !p || (who !== 'me' && who !== 'foe')) return null;
    var rar = p.m && d.mods && d.mods[p.m] ? d.mods[p.m][2] : null;
    try { return P.piece({ size: 'hand', owner: who, ik: p.ik, st: p.st, ws: p.ws, type: p.t, tag: p.tag, m: p.m, rar: rar, edges: p.e, num: p.v, tint: d.tint }); } catch (e) { return null; }
  }
  function fxOf(c) { var l = c.classList; return l.contains('pfv-used') ? 'used' : (l.contains('pfb-leaving') || l.contains('pfb-gone')) ? 'leave' : l.contains('pfb-scoring') ? 'score' : l.contains('pfv-struck') ? 'struck' : ''; }
  function applyFx(S, n, i) {   // resolving / leaving, mirrored from the v1 cell; a rebuilt node continues the same animation instead of restarting it
    var key = (i.id || '') + ':' + i.fx; S.fxT = S.fxT || {}; if (!i.fx || !i.id) return;
    var first = !S.fxT[key]; if (first) S.fxT[key] = Date.now(); var late = Date.now() - S.fxT[key];
    n.el.classList.add('pft-' + i.fx); n.el.style.setProperty('--pft-late', (-late) + 'ms');
    if (first && (i.fx === 'leave' || i.fx === 'used') && !reduce) dust(S, i.cx, i.cy - i.pw * .1, Math.max(40, i.pw));
  }
  function pcInfo(S, c) {
    var cv = c.querySelector('canvas'); if (!cv || !cv.width) return null;
    var r = rel(S, c.getBoundingClientRect()), lab = c.getAttribute('aria-label') || '', m = /, ([a-z]+) (\d+)\./.exec(lab), who = ownerOf(c) || (c.classList.contains('pfb-env') ? 'env' : 'none');
    var real = realCv(S, c, who);
    return { c: c, cv: real || cv, cx: r.x, cy: r.y + r.h * .16, pw: r.w * .9, who: who, ghost: c.classList.contains('pfb-planned'), gone: c.classList.contains('pfb-gone'), fx: fxOf(c), type: m ? m[1] : '', val: m ? m[2] : '', id: c.dataset.id };
  }
  /* the number is part of the picture of the piece (bottom left corner, inside it), so it flies, spins, shrinks and leaves with the piece and can never come off it */
  function numberOn(cx, W, H, val, col) {
    var s = Math.max(18, W * .17), t = String(val), x = W * .16, y = H * .82 - s, ctx = cx;   // inside the body of the piece, clear of the knobs
    ctx.save(); ctx.font = '900 ' + Math.round(s * .78) + 'px system-ui, sans-serif'; var w = Math.max(s, ctx.measureText(t).width + s * .5);
    ctx.fillStyle = col; ctx.fillRect(x, y, w, s); ctx.lineWidth = Math.max(2, s * .12); ctx.strokeStyle = '#1a0f08'; ctx.strokeRect(x + ctx.lineWidth / 2, y + ctx.lineWidth / 2, w - ctx.lineWidth, s - ctx.lineWidth);
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.lineWidth = Math.max(2, s * .16); ctx.strokeStyle = '#1a0f08'; ctx.strokeText(t, x + w / 2, y + s / 2 + s * .04); ctx.fillStyle = '#fff'; ctx.fillText(t, x + w / 2, y + s / 2 + s * .04); ctx.restore();
  }
  /* the thickness (amber side = yours, violet = the creature's, a dark foot) and the white ring of a newest play are drawn into the piece's own canvas, once: a stack of CSS
     drop-shadows on every piece was re-filtered on every frame the stage moved (2-3 frames a second on a software-drawn page) */
  function tint(cv, col) { var t = el('canvas'); t.width = cv.width; t.height = cv.height; var x = t.getContext('2d'); x.drawImage(cv, 0, 0); x.globalCompositeOperation = 'source-in'; x.fillStyle = col; x.fillRect(0, 0, t.width, t.height); return t; }
  function slab(cv, sc, th, side, ring) {
    var rp = ring ? Math.round(2 * sc) : 0, n = Math.round(th), st = sc, o = el('canvas'); o.width = cv.width + 2 * rp; o.height = cv.height + rp + Math.ceil(n * st);
    var x = o.getContext('2d'), top = cv;
    if (ring) { var w = tint(cv, '#fff'), r = el('canvas'); r.width = cv.width + 2 * rp; r.height = cv.height + rp; var rx = r.getContext('2d'); [[0, 0], [2 * rp, 0], [0, rp], [rp, 0], [2 * rp, rp]].forEach(function (d) { rx.drawImage(w, d[0], d[1]); }); rx.drawImage(cv, rp, rp); top = r; }
    var a = tint(top, side), d = tint(top, '#1a0f08'), ox = ring ? 0 : rp, oy = ring ? 0 : rp;
    for (var k = n; k >= 1; k--) x.drawImage(k > n - 2 ? d : a, ox, oy + Math.round(k * st));
    x.drawImage(top, ox, oy); return { cv: o, rp: rp };
  }
  function buildPc(S, i, fly, plain) {
    var cv = i.cv, aw = Math.max(40, i.pw), ah = cv.width ? aw * cv.height / cv.width : aw * .8, th = Math.max(6, aw * .085);
    var side = i.who === 'foe' ? '#4e3a8a' : i.who === 'me' ? '#9a6414' : '#4a2c1a';
    var e = el('div', 'pft-pc' + (i.ghost ? ' ghost' : '') + (i.gone ? ' gone' : '') + (i.rank ? ' last' : '')); e.style.width = aw + 'px'; e.style.height = (ah + th) + 'px'; if (i.id) e.dataset.pid = i.id;
    var gs = el('div', 'pft-gsh'); gs.style.cssText = 'left:' + (aw * .1) + 'px;top:' + (ah - aw * .05) + 'px;width:' + (aw * .8) + 'px;height:' + (aw * .16) + 'px'; e.appendChild(gs);
    var c2 = el('canvas'); c2.width = cv.width; c2.height = cv.height; try { var cx2 = c2.getContext('2d'); cx2.drawImage(cv, 0, 0); if (i.val && !i.ghost && (i.who === 'me' || i.who === 'foe')) numberOn(cx2, c2.width, c2.height, i.val, TYC[i.type] || '#6b4f35'); } catch (x) {}
    var out = c2, pad = 0, sc = cv.width ? cv.width / aw : 1;
    if (!plain && cv.width) { try { var b = slab(c2, sc, th, side, !!i.rank); out = b.cv; pad = b.rp / sc; } catch (x) { out = c2; pad = 0; } }
    out.style.cssText = 'left:' + (-pad) + 'px;top:' + (-pad) + 'px;width:' + (aw + 2 * pad) + 'px;height:' + (out.height / sc) + 'px'; e.appendChild(out);
    if (!fly && i.rank) { var tg = el('div', 'pft-tag ' + (i.who === 'foe' ? 'foe' : 'me')); tg.textContent = String(i.rank); tg.title = (i.who === 'foe' ? 'Creature' : 'You') + ' played this' + (i.rank === 2 ? ' (latest)' : ''); e.appendChild(tg); }
    e.style.transformOrigin = (aw / 2) + 'px ' + ah + 'px';
    return { el: e, cvs: out, ax: aw / 2, ay: ah };
  }
  function mirrorFx(S) {
    if (!S.pcl) return;
    Array.prototype.forEach.call(S.board.querySelectorAll('.pfb-cell[data-id]'), function (c) {
      var n = S.pcl.querySelector('.pft-pc[data-pid="' + c.dataset.id + '"]'); if (!n) return;
      var fx = fxOf(c), cur = /pft-(leave|used|score|struck)/.exec(n.className);
      if ((cur && cur[1]) === fx) return;
      n.classList.remove('pft-leave', 'pft-used', 'pft-score', 'pft-struck'); void n.offsetWidth;
      if (fx) { var i = pcInfo(S, c); if (i) { i.fx = fx; applyFx(S, { el: n }, i); } }
    });
  }
  function syncPieces(S) {
    if (!S.board || !S.board.isConnected) return;
    var L = S.pcl; if (!L) { L = S.pcl = el('div', 'pft-pcs'); L.setAttribute('aria-hidden', 'true'); S.wrap.insertBefore(L, S.top); }
    var keep = Array.prototype.filter.call(L.children, function (n) { return n.classList.contains('pft-flying'); }); L.innerHTML = ''; keep.forEach(function (n) { L.appendChild(n); });
    var cells = Array.prototype.slice.call(S.board.querySelectorAll('.pfb-cell')).filter(function (c) { return !c.classList.contains('pfb-lit') && !(c.dataset.id && S.waits[c.dataset.id]); });
    var list = cells.map(function (c) { return pcInfo(S, c); }).filter(Boolean);
    var play = list.filter(function (i) { return (i.who === 'me' || i.who === 'foe') && !i.gone && !i.ghost && i.id; }).sort(function (a, b) { return (+a.id) - (+b.id); }), last = play.slice(-2);
    if (!S.root.classList.contains('pf-opening')) last.forEach(function (i, k) { i.rank = k + 1; });   // no 'newest' marks while the opening is being set
    list.sort(function (a, b) { return a.cy - b.cy; }).forEach(function (i) { var n = buildPc(S, i); n.el.style.transform = 'translate(' + (i.cx - n.ax) + 'px,' + (i.cy - n.ay) + 'px)'; n.el.dataset.t = n.el.style.transform; applyFx(S, n, i); n.el.style.zIndex = String(Math.round(i.cy)); L.appendChild(n.el); });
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
    var info = pcInfo(S, c); if (!info) return;
    S.waits[id] = 1; c.classList.add('pft-wait'); syncPieces(S);
    pose(S, who === 'me' ? 'me' : 'foe', who === 'me' ? ['pluck', 'attack'] : ['attack', 'slam', 'charge', 'pounce', 'hop', 'peck', 'strike', 'smash']);   // the wind-up: the piece is thrown a beat later
    setTimeout(function () { if (S.root.isConnected) launch(); else delete S.waits[id]; }, 170);
    function launch() {
      var from = who === 'me' ? ((S.fl && S.fl.hp) || handPt(S)) : foePt(S), sgn = who === 'me' ? 1 : -1, h = S.wrap.clientHeight, ap = Math.max(h * .12, Math.min(from.y, info.cy) - h * .3), mx = (from.x + info.cx) / 2, DUR = 1000;
      if (S.fl && who === 'me') { S.fl.el.remove(); S.fl.tile.classList.remove('pft-away'); S.fl = null; S.wrap.classList.remove('pft-holding'); }
      if (who === 'foe' && S.ifl) { S.ifl.remove(); S.ifl = null; S.foeSeen = true; }
      var n = buildPc(S, info, true), trail = [];
      function T2(x, y, sc) { return 'translate(' + (x - n.ax) + 'px,' + (y - n.ay) + 'px) scale(' + sc + ')'; }
      var frames = [{ transform: T2(from.x, from.y, .7), offset: 0 }, { transform: T2(from.x + (mx - from.x) * .05, from.y - 16, .8), offset: .12, easing: 'cubic-bezier(.2,.7,.3,1)' },
        { transform: T2(mx, ap, 1.15), offset: .52, easing: 'cubic-bezier(.55,0,.9,.45)' }, { transform: T2(info.cx - (info.cx - mx) * .1, info.cy - 30, 1.04), offset: .9, easing: 'ease-in' }, { transform: T2(info.cx, info.cy, 1), offset: 1 }];
      function go(node, delay, op) {
        node.el.classList.add('pft-flying'); node.el.style.zIndex = '9999'; node.el.style.opacity = op; S.pcl.appendChild(node.el);
        if (reduce || !node.el.animate) { node.el.style.transform = frames[4].transform; return null; }
        node.cvs.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(' + (540 * sgn) + 'deg)', offset: .7 }, { transform: 'rotate(' + (720 * sgn) + 'deg)' }], { duration: DUR, delay: delay, easing: 'cubic-bezier(.3,.5,.3,1)', fill: 'both' });
        return node.el.animate(frames, { duration: DUR, delay: delay, easing: 'linear', fill: 'both' });
      }
      for (var k = 3; k >= 1; k--) { var g = buildPc(S, info, true, true); g.el.querySelector('.pft-gsh').remove(); g.cvs.style.opacity = .32 - k * .08; trail.push(g.el); go(g, k * 55, 1); }
      var sh = el('div', 'pft-shadow'); sh.style.left = (info.cx - info.pw * .45) + 'px'; sh.style.top = (info.cy - info.pw * .08) + 'px'; sh.style.width = (info.pw * .9) + 'px'; sh.style.height = (info.pw * .22) + 'px'; S.pcl.appendChild(sh);
      if (sh.animate) sh.animate([{ opacity: 0, transform: 'scale(.3)' }, { opacity: .55, transform: 'scale(1)' }], { duration: DUR, easing: 'ease-in', fill: 'forwards' });
      var a = go(n, 0, 1);
      function land() {
        sh.remove(); trail.forEach(function (t) { t.remove(); }); n.el.remove(); delete S.waits[id];
        var live = S.board.querySelector('.pfb-cell[data-id="' + id + '"]'); if (live) live.classList.remove('pft-wait');
        syncPieces(S);
        var pn = S.pcl.querySelector('.pft-pc[data-pid="' + id + '"]');
        if (pn && pn.animate) {   // landing: squash, a small hop, the board shakes, dust and a ring
          var cvs = pn.querySelector('canvas'), base = pn.dataset.t || '';
          if (cvs) { cvs.style.transformOrigin = '50% 100%'; cvs.animate([{ transform: 'scale(1.14,.7)' }, { transform: 'scale(.95,1.08)', offset: .5 }, { transform: 'scale(1,1)' }], { duration: 340, easing: 'ease-out' }); }
          pn.animate([{ transform: base }, { transform: base + ' translateY(-16px)', offset: .45, easing: 'ease-out' }, { transform: base, easing: 'ease-in' }], { duration: 300, delay: 60 });
        }
        dust(S, info.cx, info.cy + info.pw * .1, Math.max(40, info.pw));
        [S.board, S.pcl].forEach(function (b) { b.classList.remove('pft-shake'); void b.offsetWidth; b.classList.add('pft-shake'); });
      }
      if (a) a.onfinish = land; else land();
    }
  }

  /* 3. the creature's turn: it lifts a piece from its card; no piece lands, the piece drops and it is stunned */
  function stepWatch(S) {
    var fn = S.root.querySelector('.pfv-row .step .fn'), on = !!fn;
    if (on && !S.foeTurn) {
      S.foeTurn = true; S.foeSeen = false; if (reduce) return;
      var bub = S.top.querySelector('.pf-intent-bubble'), bubble = bub && bub.querySelector('img'), fp = foePt(S), w = 64, h = 48, ty = /: ([a-z]+)/.exec((bub && bub.getAttribute('aria-label')) || '');
      var f = el('div', 'pft-fl'); f.style.width = w + 'px'; f.style.height = h + 'px';
      var sl = el('div', 'pft-slab'); if (ty && TYC[ty[1]]) sl.style.background = TYC[ty[1]]; sl.style.boxShadow = '0 6px 0 #1a0f08'; if (bubble && bubble.src) { var im = el('img'); im.src = bubble.src; im.alt = ''; sl.appendChild(im); } f.appendChild(sl);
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
    var sr = S.wrap.querySelector('.pft-stars'), fq = actRect(S, 'foe'), fav = S.top.querySelector('.pfc-foe .pfc-av'); if (!fq && fav) fq = rel(S, fav.getBoundingClientRect());
    if (sr && fq) { sr.style.right = 'auto'; sr.style.left = Math.round(fq.x - 24) + 'px'; sr.style.top = Math.round(Math.max(4, fq.t - 20)) + 'px'; }   // the stars over the creature's head, not on its card
    var b = el('div', 'pft-bubble'), card = S.top.querySelector('.pf-bars') || S.top.querySelector('.pfc-fname'), cr = card ? rel(S, card.getBoundingClientRect()) : null; b.textContent = 'Move lost: stunned until next turn'; b.style.right = '2cqw'; b.style.top = cr ? Math.round(cr.t + cr.h + 6) + 'px' : '1cqh'; b.style.maxWidth = '60cqw'; b.style.whiteSpace = 'normal'; S.wrap.appendChild(b);   // under the creature's card, not over its name
    fly(f, [{ transform: T(fp.x - 6, fp.y - 8, 1, 0, 0, w, h) }, { transform: T(fp.x - 20, gy, .9, 0, 28, w, h) }, { transform: T(fp.x - 28, gy - 16, .9, 0, 40, w, h) }, { transform: T(fp.x - 34, gy, .9, 0, 55, w, h) }], 700, 'cubic-bezier(.5,0,1,.6)', function () { f.style.opacity = '.5'; });
    setTimeout(function () { S.wrap.classList.remove('pft-stun'); b.remove(); f.remove(); }, 2600);
  }
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true }); scan();   // last: every var above is set before the first fight is met
})();
