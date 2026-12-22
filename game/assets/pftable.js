/* pftable: the isometric puzzle table (opt-in with pftable.css; setting pfight_table).
   It does not touch a rule or the v1 board script. It adds a stage around the board (backdrop, gnome, creature), then watches the v1 DOM:
   - a piece you pick (aria-pressed) flies into the gnome's hand and floats while you decide; Undo / picking nothing sends it back to the hand;
   - a piece that appears on the board (yours or the creature's) is hidden while a copy is thrown from its owner's hand, spins over the spot and lands (squash, hop, dust, a shake of the board);
   - resolving / leaving / struck pieces mirror the v1 cell classes (pfb-scoring, pfb-leaving, pfv-used, pfv-struck);
   - when the creature's turn shows no piece, the piece it lifted drops, it loses its turn (the game's own words) and holds nothing until its next one.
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
  /* 3.0.07: the v1 board waits for the stage before it starts a replay (pfboardv1.js tableWait): tell it when the stage is up, or will not come */
  function tell(root, name) { try { root.dispatchEvent(new CustomEvent(name)); } catch (e) {} }
  function init(root) {
    root.dataset.pft = '1'; root.classList.add('pf-table');
    var tries = 0;
    needEngine(function wait() {
      if (!root.isConnected) return;
      if (!root.querySelector('.pfv-bwrap') || !root.querySelector('.pfb-world') || !root.querySelector('.pfc-top')) { if (tries++ < 100) setTimeout(wait, 50); else { root.classList.remove('pf-table'); tell(root, 'pft-off'); } return; }   // never leave the fight hidden: after 5 s the plain v1 board stays
      try { build(root); tell(root, 'pft-built'); } catch (e) { root.classList.remove('pf-table'); tell(root, 'pft-off'); try { console.warn('pftable: off for this fight', e); } catch (x) {} }
    });
  }
  function el(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }
  function T(x, y, sc, rx, rz, w, h) { return 'translate(' + (x - w / 2) + 'px,' + (y - h / 2) + 'px) scale(' + sc + ') rotateX(' + rx + 'deg) rotateZ(' + rz + 'deg)'; }

  var S0 = null;
  function watch(root, target, opts, fn) { var mo = new MutationObserver(function () { if (!root.isConnected) return mo.disconnect(); fn(); }); mo.observe(target, opts); return mo; }
  function build(root) {
    var wrap = root.querySelector('.pfv-bwrap'), board = root.querySelector('.pfb-board'), world = root.querySelector('.pfb-world'), top = root.querySelector('.pfc-top'), hand = root.querySelector('#pf-hand');
    var pd = {}; try { var dj = JSON.parse(document.getElementById('pf-data').textContent); (dj.pcs || []).concat(dj.gone || []).forEach(function (p) { pd[p.id] = p; }); S0 = dj; } catch (e) {}
    var S = { pd: pd, dj: S0, root: root, wrap: wrap, board: board, world: world, top: top, hand: hand, k: 1, fl: null, known: {}, waits: {}, thr: {}, quiet: false, ifl: null, foeTurn: false, stunTimer: 0 };
    wrap.classList.add('pft-stage');
    wrap.insertBefore(el('div', 'pft-bg'), wrap.firstChild);
    var g = el('div', 'pft-gnome'), gi = el('img'), art = window.PFT_ART && window.PFT_ART.gnome, head = top.querySelector('.pfc-meav .pfc-av img');
    if (!art && head && head.closest('.pfc-g25')) g.classList.add('pft-strip');   // the status bar's gnome is a strip of 8 side frames: show the first one
    gi.src = art || (head && head.src) || ''; gi.alt = ''; gi.setAttribute('aria-hidden', 'true'); g.appendChild(gi); wrap.appendChild(g); S.gnome = g;
    var st = el('div', 'pft-stars'); st.textContent = '✦✦✦'; st.setAttribute('aria-hidden', 'true'); wrap.appendChild(st);
    wrap.appendChild(top);   // the status row becomes an overlay of the stage (pftable.css)
    var hr = root.querySelector('.pfc-histrow'); if (hr) { S.hist = hr; S.histHome = { p: hr.parentNode, n: hr.nextSibling }; wrap.appendChild(hr); }   // the played list too (a landscape phone keeps it in v1's rail: placeHist)
    var rw = root.querySelector('#pfv-row'); if (rw && !root.classList.contains('pf-track')) {   // 3.0.09: the Turn track keeps its row in place (no sky)
    S.row = rw; S.rowHome = { p: rw.parentNode, n: rw.nextSibling }; S.sky = el('div', 'pft-sky'); wrap.appendChild(S.sky); }   // 2.9.96: the sky above the board holds the Played list (left half) and the turn chips and aim (right half), when there is room (placeSky)
    ['pft-seat', 'pft-spot pft-spot-me', 'pft-spot pft-spot-foe'].forEach(function (c) { var z = el('div', c); z.setAttribute('aria-hidden', 'true'); wrap.appendChild(z); });   // the portrait zones (pftable.css): empty boxes the script measures
    S.seat = wrap.querySelector('.pft-seat'); S.spotMe = wrap.querySelector('.pft-spot-me'); S.spotFoe = wrap.querySelector('.pft-spot-foe');
    var hint = root.querySelector('.pf-buttons > #pf-hint'); if (hint && hint.nextElementSibling) hint.parentNode.appendChild(hint);   // the chain reads Box, Undo, End turn, Flip, Run, Hint: Hint goes last in the markup too, so the Tab key walks the pieces in the order they are seen
    root.classList.add('pft-built');
    fit(S); mountEngine(S); fpsWatch(S);
    var ro = window.ResizeObserver ? new ResizeObserver(function () { if (!root.isConnected) return ro.disconnect(); fit(S); }) : null;
    if (ro) { ro.observe(wrap); ro.observe(board); [S.seat, S.spotMe, S.spotFoe].forEach(function (z) { if (z) ro.observe(z); }); } else window.addEventListener('resize', function () { fit(S); });   // the seat and the spots too: they follow the hand strip and the cards (CSS), and a fit made while those were still settling (a ratio just measured, the hand being dealt) must not be the last one
    /* the board is seated again when a replay ends (played out or skipped): a fit made in the middle of one (the window resized, an actor just measured) can catch the board
       where v1 holds it for a moment (a bump, a height being set), and no size changes afterwards to correct it */
    watch(root, root, { attributes: true, attributeFilter: ['class'] }, function () {
      var pl = root.classList.contains('pf-playing'); if (S.wasPl && !pl) [80, 600].forEach(function (ms) { setTimeout(function () { if (root.isConnected) fit(S); }, ms); });
      S.wasPl = pl;
    });
    var nonce = (root.querySelector('[name=nonce]') || {}).value, prev = window.__pftK, carried = !!(prev && prev.n === nonce && prev.k);   // the next turn of the same fight: pieces new since the last page slam in
    if (carried) S.known = prev.k; window.__pftK = { n: nonce, k: S.known };
    /* 2.9.98: the piece you placed already stood in its cell on the page before (the preview, the frozen copy): on the new page it stands there from the first frame. It was thrown
       again from the gnome (in the flank layout: from the stage's corner) and landed about a second after its effect showed. The creature's pieces are still thrown: the v1 script
       reveals each one at its step. */
    var rp = (S0 && S0.replay) || [];
    rp.forEach(function (ev) { var id = ev && ev.cs && ev.rid != null ? ev.rid : null, p = id != null && pd[id]; if (p && p.by === 'me') S.known[id] = 1; });
    S.lost = rp.some(function (ev) { return ev && ev.note === 'slow'; });   // the creature loses its turn only when the server says so
    sweep(S, !carried); syncHand(S);
    watch(root, board, { childList: true, subtree: true }, function () { sweep(S, false); });   // the v1 script may rebuild .pfb-world: watch the board
    watch(root, root, { attributes: true, attributeFilter: ['aria-pressed', 'class'], subtree: true }, function () { syncHand(S); });
    watch(root, root.querySelector('.pfv-row') || root, { childList: true, subtree: true, characterData: true }, function () { stepWatch(S); });
    watch(root, board, { attributes: true, attributeFilter: ['class'], subtree: true }, function () { mirrorFx(S); });
    /* 2.9.98: each step of the replay writes its line into the hint: a new step = pulses start fresh (a piece that fires in two steps running kept the class, so the second pulse never showed) */
    var pv = root.querySelector('#pf-preview'); if (pv) watch(root, pv, { childList: true, characterData: true, subtree: true }, function () {
      if (!S.pcl || !root.classList.contains('pf-playing')) return;
      Object.keys(S.fxT || {}).forEach(function (k) { if (/:(score|struck)$/.test(k)) delete S.fxT[k]; });
      Array.prototype.forEach.call(S.pcl.querySelectorAll('.pft-pc.pft-score, .pft-pc.pft-struck'), function (n) { n.classList.remove('pft-score', 'pft-struck'); });
      mirrorFx(S);
    });
    var go = root.querySelector('#pf-go'); if (go) go.addEventListener('click', function () { if (S.fl) S.fl.committed = true; }, true);
    root.addEventListener('pfv-skip', function () { skipAll(S); });   // 2.9.89: the player skipped the replay (pfboardv1.js skipNow)
    noZoom(S);
  }

  /* 2.9.89: zoom is off with the table look, on purpose (its buttons are hidden in pftable.css). The stage already fits the whole board, and zooming the tilted plane would pull its
     cells (the lit spots, the taps) away from the upright pieces drawn over them. So a wheel or a two-finger pinch over the board is not passed on to the v1 zoom (pfboardv1.js);
     the wheel scrolls the page as anywhere else. A single tap, a pick and a drop are untouched. */
  function noZoom(S) {
    var on = {}, n = 0, b = S.board;
    S.wrap.addEventListener('wheel', function (e) { if (b.contains(e.target)) e.stopPropagation(); }, { capture: true, passive: true });
    S.wrap.addEventListener('pointerdown', function (e) { if (!on[e.pointerId]) { on[e.pointerId] = 1; n++; } }, true);
    var up = function (e) { if (on[e.pointerId]) { delete on[e.pointerId]; n--; } };
    S.wrap.addEventListener('pointerup', up, true); S.wrap.addEventListener('pointercancel', up, true);
    S.wrap.addEventListener('pointermove', function (e) { if (n > 1 && b.contains(e.target)) e.stopPropagation(); }, true);
  }
  /* the proper 2.5D actors: the fight engine (fightengine.js + fightrigs.js + fightarch.js) in flat mode over the stage, the gnome and the creature as rigged puppets.
     Pictures: window.PFT_FE = { gnome: url, foe: function (slug) { return url; } } (the game: assets/img/fight/rig-<slug>.png, the gnome from gnome_parts.php); without the engine or a rig the old pictures stay. */
  function slugOf(S) { var c = cfgOf(); if (c.slug) return c.slug; var n = S.top.querySelector('.pfc-fname b'); return n ? n.textContent.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') : ''; }
  /* 3.0.10: a rig whose sheet does not load (a 404, a dropped connection) would be an invisible actor with its still picture hidden behind it. Each sheet is tried once per page
     load; when one fails the stage is mounted again without that actor, and the still picture stands there as for a creature with no rig. Not the slow-device park: the other rig stays. */
  var SHEET = {};   // url: 1 loaded, 0 failed (until the page is loaded again)
  function probe(S, eng, url) {
    if (SHEET[url] === 1) return;
    var im = new Image();
    im.onload = function () { SHEET[url] = 1; };
    im.onerror = function () { SHEET[url] = 0; if (S.root.isConnected && S.eng === eng) { S.feW = 0; mountEngine(S); } };   // a replaced engine: the newer one has its own probe; feW 0: a stage hidden right now is mounted again by the next fit
    im.src = url;
  }
  function mountEngine(S) {
    var FE = window.FightEngine; if (!FE || !FE.DATA || !FE.create || isSlow()) return;
    var slug = slugOf(S), cfg = cfgOf(), rigs = FE.DATA.rigs || {}, foeRig = !!rigs[slug];   // a creature with no rig keeps its still picture on the stage; the gnome is rigged either way
    var w = S.wrap.clientWidth, h = S.wrap.clientHeight; if (!w || !h) return;
    var sheets = { me: cfg.gnome || (cfg.base || 'assets/img/fight/') + 'rig-gnome.png', foe: cfg.foe ? cfg.foe(slug) : (cfg.base || 'assets/img/fight/') + 'rig-' + slug + '.png' };
    var meRig = SHEET[sheets.me] !== 0; if (SHEET[sheets.foe] === 0) foeRig = false;
    if (S.eng) { try { S.eng.destroy(); } catch (e) {} if (S.feHost) S.feHost.remove(); }
    if (!meRig && !foeRig) { S.eng = null; S.feHost = null; standIns(S, false, false); return; }
    var host = el('div', 'pft-fe'); S.wrap.appendChild(host); S.feHost = host;
    var cols = Math.max(6, Math.round(w / 68)), c = w / cols - 1, rows = Math.ceil(h / (c + 1)) + 1, sc = Math.max(.5, Math.min(2.4, .56 * h / (2.5 * c)));
    if (zones(S)) sc = .5;   // portrait: each actor is scaled to its spot afterwards (sizeActs); the engine's own size only has to be sharp enough
    var eng; try { eng = FE.create(host, { flat: true, cols: cols, rows: rows, scale: sc, speed: 1, terrain: function () { return ''; } }); } catch (e) { host.remove(); S.feHost = null; S.eng = null; standIns(S, false, false); return; }
    var av = S.top.querySelector('.pfc-foe .pfc-av'), ar = av ? rel(S, av.getBoundingClientRect()) : { x: w * .85, y: h * .2, h: h * .28 };
    function colOf(x) { return (x - c / 2) / (c + 1); } function rowOf(y) { return (y - c * .86) / (c + 1); }
    var Z = zones(S), fm = Z ? { x: Z.me.x, y: Z.me.t + Z.me.h } : { x: w * .13, y: h * .97 }, ff = Z ? { x: Z.foe.x, y: Z.foe.t + Z.foe.h } : { x: ar.x, y: ar.t + ar.h * .96 };   // portrait: the feet stand on the spots (pftable.css)
    try {
    if (meRig) eng.add('me', { rig: 'gnome', sheet: sheets.me, col: colOf(fm.x), row: rowOf(fm.y), side: 'me', name: 'You', hp: 20 });
    if (foeRig) eng.add('foe', { rig: slug, sheet: sheets.foe, col: colOf(ff.x), row: rowOf(ff.y), flip: true, side: 'foe', name: slug, hp: 12 });
    if (Z) sizeActs(S, eng, host, Z, sheets);
    plant(eng);
    } catch (e) { try { eng.destroy(); } catch (x) {} host.remove(); S.feHost = null; S.eng = null; standIns(S, false, false); return; }
    S.eng = eng; S.feW = w; S.feH = h; standIns(S, meRig, foeRig);
    if (meRig) probe(S, eng, sheets.me); if (foeRig) probe(S, eng, sheets.foe);
  }
  /* which actors are rigs: a rig hides its still picture, the other one's still picture shows and is fitted to its box */
  function standIns(S, me, foe) {
    S.wrap.classList.toggle('pft-fe-on', me); S.wrap.classList.toggle('pft-fe-foe', foe); if (S.gnome) S.gnome.style.display = me ? 'none' : '';
    if (!(me && foe) && zones(S)) fitStills(S);
  }
  /* the engine's idle breath lifts the whole body 4% of a cell (6 to 9 px here) every 1.6 s: on the table the feet then leave the ground line and the actor stands taller
     than the other one for half of the time. Here the breath is a small squash from the feet (1.2% of the height: under 2 px on the tallest actor) (the body's transform origin is its bottom centre): the boots stay on the line. */
  function plant(eng) {
    ['me', 'foe'].forEach(function (id) {
      var a = eng.acts && eng.acts[id]; if (!a || !a.idle || !a.body || !a.body.animate) return;
      try { a.idle.cancel(); a.idle = a.body.animate([{ transform: 'scale(1, 1)' }, { transform: 'scale(.993, 1.012)' }, { transform: 'scale(1, 1)' }], { duration: 1600, iterations: reduce ? 1 : Infinity, easing: 'ease-in-out', delay: reduce ? 0 : -Math.random() * 1600 }); if (reduce) a.idle.finish(); } catch (e) {}
    });
  }
  /* 2.9.89 (slow devices): the rigged actors cost the most per frame (on a desktop CPU slowed 4x they halved the frame rate of a turn). When a turn's replay runs under 20 frames
     a second, the actors are parked for the rest of this tab: the still gnome and creature pictures stand in, the pieces are thrown as before. */
  function isSlow() { if (window.__pftSlow) return true; try { return window.sessionStorage.getItem('pftslow') === '1'; } catch (e) { return false; } }
  function fpsWatch(S) {
    var on = false, t0 = 0, n = 0, raf = window.requestAnimationFrame; if (!raf) return;
    raf(function frame(t) {
      if (!S.root.isConnected) return;
      if (S.root.classList.contains('pf-playing')) { if (!on) { on = true; t0 = t; n = 0; } else n++; }
      else if (on) { on = false; var secs = (t - t0) / 1000; if (S.eng && secs > 1.5 && n / secs < 20) park(S); }
      if (S.eng) raf(frame);
    });
  }
  function park(S) {
    window.__pftSlow = 1; try { window.sessionStorage.setItem('pftslow', '1'); } catch (e) {}
    try { S.eng.destroy(); } catch (e) {} if (S.feHost) S.feHost.remove(); S.eng = null; S.feHost = null;
    S.wrap.classList.remove('pft-fe-on', 'pft-fe-foe'); if (S.gnome) S.gnome.style.display = '';
    if (zones(S)) fitStills(S);
  }
  /* phones (pftable.css): the gnome and the creature are ONE size, the spot's height. A rig's frame and a still picture are mostly empty (the gnome's 64x80 frame has 16 px
     under his boots), so the drawn pixels are measured (opaque) and those are fitted: the full height of the spot, or its width for a wide creature, feet on the spot's
     bottom edge, at its outer edge. A rig: a CSS scale and translate on the actor, from its feet (the engine keeps placing it); a still picture: its size and place in its
     box (fitStill). Until a picture is measured its whole frame is fitted. Each fit reports the drawn width / height (setRat); fit() centres the board and sizes the two boxes from it. */
  var OPQ = {}, FLOOR = 64, RC_MAX = 1.2, FLOOR_WIDE = 48, RC_WIDE = 2;   // a creature wider than RC_MAX: the board makes room for it (and so the gnome) at FLOOR_WIDE px high, up to RC_WIDE x as wide as tall   // phones: the smallest actor height the board makes room for; the widest creature (drawn width / height) that still gets it
  function opaque(src, cols, rows, cb, first) {   // the drawn part of one frame (fractions), the frames of a sheet laid over each other (a rig's parts each sit at their rest place), or the first frame only; null if unreadable
    var key = src + '|' + cols + '|' + rows + '|' + (first ? 1 : 0), o = OPQ[key];
    if (o && o.q) { o.q.push(cb); return; }
    if (o) { cb(o.box); return; }
    o = OPQ[key] = { q: [cb] };
    var done = function (box) { var q = o.q; o.box = box; o.q = null; q.forEach(function (f) { try { f(box); } catch (e) {} }); };
    var im = new Image();
    im.onload = function () {
      try {
        var W = im.naturalWidth, H = im.naturalHeight, fw = Math.floor(W / cols), fh = Math.floor(H / rows); if (!fw || !fh) return done(null);
        var cv = document.createElement('canvas'); cv.width = W; cv.height = H; var x = cv.getContext('2d'); x.drawImage(im, 0, 0);
        var d = x.getImageData(0, 0, W, H).data, l = fw, t = fh, r = -1, b = -1, i, y, fx, fy, mw = first ? fw : W, mh = first ? fh : H, per = [], q;
        for (y = 0; y < mh; y++) for (fy = y % fh, i = 0; i < mw; i++) if (d[(y * W + i) * 4 + 3] > 24) {
          fx = i % fw; if (fx < l) l = fx; if (fx > r) r = fx; if (fy < t) t = fy; if (fy > b) b = fy;
          q = per[(i - fx) / fw] || (per[(i - fx) / fw] = { l: fw, t: fh, r: -1, b: -1 }); if (fx < q.l) q.l = fx; if (fx > q.r) q.r = fx; if (fy < q.t) q.t = fy; if (fy > q.b) q.b = fy;
        }
        /* each frame's own drawn part (a rig: one part per column), as the corners of its outline's convex hull: a part that a pose turns is then read point by point
           (posedBox), exactly, not as one big turned rectangle */
        var c, pts, lo, hi, hull, cross = function (o, a, b) { return (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]); };
        if (!first && cols > 1) for (c = 0; c < per.length; c++) {
          q = per[c]; if (!q) continue; pts = [];
          for (fy = q.t; fy <= q.b; fy++) { lo = -1; hi = -1; for (y = fy; y < H; y += fh) for (fx = q.l; fx <= q.r; fx++) if (d[(y * W + c * fw + fx) * 4 + 3] > 24) { if (lo < 0 || fx < lo) lo = fx; if (fx > hi) hi = fx; }
            if (lo >= 0) pts.push([lo, fy], [lo, fy + 1], [hi + 1, fy], [hi + 1, fy + 1]); }
          pts.sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; }); hull = [];
          for (i = 0; i < pts.length; i++) { while (hull.length >= 2 && cross(hull[hull.length - 2], hull[hull.length - 1], pts[i]) <= 0) hull.pop(); hull.push(pts[i]); }
          for (i = pts.length - 2, lo = hull.length + 1; i >= 0; i--) { while (hull.length >= lo && cross(hull[hull.length - 2], hull[hull.length - 1], pts[i]) <= 0) hull.pop(); hull.push(pts[i]); }
          q.hull = hull.map(function (v) { return [v[0] / fw, v[1] / fh]; });
        }
        for (i = 0; i < per.length; i++) if (per[i]) per[i] = { l: per[i].l / fw, t: per[i].t / fh, r: (per[i].r + 1) / fw, b: (per[i].b + 1) / fh, hull: per[i].hull };
        done(r < 0 ? null : { l: l / fw, t: t / fh, r: (r + 1) / fw, b: (b + 1) / fh, per: per });
      } catch (e) { done(null); }
    };
    im.onerror = function () { done(null); };
    im.src = src;
  }
  /* a rig's drawn width / height as the board is fitted to it. The figure read from the standing rig (posedBox) differs a little from load to load (its springs, a breath), and the
     board must not: the first reading is kept (this browser, per sheet) and only replaced when a later one is over 4% off, so two fights with one creature seat the board the same
     to the pixel, and from the second fight on the board does not re-fit 350 ms after the page is drawn. */
  var RAT = {};
  function steady(key, r, posed) {
    var k = 'pft-rat:' + key, c = RAT[k]; if (!(c > 0)) { try { c = parseFloat(window.localStorage.getItem(k)); } catch (e) {} }
    if (posed && (!(c > 0) || Math.abs(r / c - 1) > .04)) { c = r; try { window.localStorage.setItem(k, r.toFixed(4)); } catch (e) {} }
    if (c > 0) RAT[k] = c;
    return c > 0 ? c : r;
  }
  function setRat(S, side, r) {   // an actor's drawn width / height; the actor boxes are sized from it (fit), so a change fits again
    S.rat = S.rat || {}; if (!(r > 0)) return; if (S.rat[side] && Math.abs(S.rat[side] / r - 1) < .01) return;
    S.rat[side] = r; if (!S.exQ) S.exQ = (window.requestAnimationFrame || setTimeout)(function () { S.exQ = 0; if (S.root.isConnected) fit(S); });
  }
  /* A rig as it STANDS: its sheet shows every part at its rest place, but the idle pose lifts a neck, tips a hat or tucks a tail, so the standing figure is a few percent taller or
     shorter than the sheet says (a heron 3% taller, the gnome 2%). The corners of each shown part's outline (opaque: per[].hull) are laid into its own element for a moment as empty points and read
     back through all the joints' transforms; their bounds, as fractions of the body's box, is the figure to fit. null when the rig cannot be read (the sheet's own box is used then). */
  function rest(a) {   // the actor at the first beat of its idle pose, not wherever its breath, nod or fidget happens to be; returns the way back (call it within the same frame: nothing is drawn in between)
    var held = []; try { (a.el.getAnimations ? a.el.getAnimations({ subtree: true }) : []).forEach(function (an) { try { held.push([an, an.currentTime]); an.currentTime = 0; } catch (x) {} }); } catch (x) {}
    return function () { held.forEach(function (h) { try { h[0].currentTime = h[1]; } catch (x) {} }); };
  }
  function posedBox(a, per) {
    try {
      var pics = a.spr.querySelectorAll('.fe-part'), n = a.rig.cols.length, l = 1e9, t = 1e9, r = -1e9, b = -1e9, i, k, e, hid, probes = [];
      var back = rest(a), bq = a.body.getBoundingClientRect();
      if (!bq.width || !bq.height || !per) { back(); return null; }
      for (i = 0; i < pics.length; i++) {
        e = pics[i]; if (!e.style.backgroundImage) continue;
        var col = n > 1 ? Math.round(parseFloat(e.style.backgroundPosition) / 100 * (n - 1)) : 0, pb = per[col]; if (!pb) continue;
        for (hid = false, k = e; k && k !== a.spr; k = k.parentNode) if (k.style.opacity === '0' || getComputedStyle(k).opacity === '0') { hid = true; break; }   // a part a pose has not shown (an eyelid, a quirk)
        if (hid) continue;
        if (parseFloat(e.style.backgroundPosition.split(' ')[1]) < 50 && a.rig.parts.length > 1) continue;   // the ink copy (row 1) alone: it is the paint plus the outline
        (pb.hull || [[pb.l, pb.t], [pb.r, pb.t], [pb.l, pb.b], [pb.r, pb.b]]).forEach(function (v) { var pr = el('i', 'pft-probe'); pr.style.left = (v[0] * 100) + '%'; pr.style.top = (v[1] * 100) + '%'; e.appendChild(pr); probes.push(pr); });
      }
      probes.forEach(function (pr) { var q = pr.getBoundingClientRect(); if (q.left < l) l = q.left; if (q.top < t) t = q.top; if (q.right > r) r = q.right; if (q.bottom > b) b = q.bottom; });
      probes.forEach(function (pr) { pr.remove(); }); back();
      if (r <= l || b <= t) return null;
      return { l: (l - bq.left) / bq.width, t: (t - bq.top) / bq.height, r: (r - bq.left) / bq.width, b: (b - bq.top) / bq.height, posed: true };
    } catch (x) { return null; }
  }
  function sizeActs(S, eng, host, Z, sheets) {
    S.puts = {};
    ['me', 'foe'].forEach(function (id) {
      var a = eng.acts[id]; if (!a || !a.rig) return;
      a.el.classList.add('pft-act-' + id);
      var base = rel(S, a.el.getBoundingClientRect()), ax = base.x, ay = base.t + base.h;   // read before any scale: the actor's feet, as the engine placed it
      var put = function (box) {
        if (!S.root.isConnected || !host.isConnected) return;
        var bw = a.body.offsetWidth, bh = a.body.offsetHeight; if (!bw || !bh) return;
        box = put.box = box || put.box || { l: 0, t: 0, r: 1, b: 1 };
        var z = (S.box && S.box[id]) || Z[id];   // the actor's box (fit), else its spot
        var l = a.flip && !box.posed ? 1 - box.r : box.l, r = a.flip && !box.posed ? 1 - box.l : box.r;   // a flipped sprite (the creature) is drawn mirrored; a posed box was read as drawn
        var rr = (r - l) * bw / ((box.b - box.t) * bh); setRat(S, id, sheets[id] && rr > 0 ? steady(sheets[id], rr, !!box.posed) : rr);
        var f = Math.min(z.h / ((box.b - box.t) * bh), (z.w - 4) / ((r - l) * bw)), pad = S.above ? 10 : 4;   // behind the board there is room: a nodding hat or a wagging tail stays on the stage
        var tx = (S.mid ? z.l + z.w / 2 - ((l + r) / 2 - .5) * bw * f : id === 'me' ? z.l + pad - (l - .5) * bw * f : z.l + z.w - pad - (r - .5) * bw * f) - ax;   // at the box's outer edge (the desktop: in its middle)
        var ty = z.t + z.h + (1 - box.b) * bh * f - ay;
        host.style.setProperty('--pft-s-' + id, f.toFixed(3)); host.style.setProperty('--pft-tx-' + id, Math.round(tx) + 'px'); host.style.setProperty('--pft-ty-' + id, ty.toFixed(2) + 'px');
        /* the feet as placed: the body's own box is read back and the last pixel or two taken up (the actor's origin is the engine's, and the stage may start on a fraction of a pixel),
           so the rig's boots and a still picture's feet stand on the very same line */
        var back = rest(a), bq = a.body.getBoundingClientRect(), sq = S.wrap.getBoundingClientRect(), err = (z.t + z.h) - (bq.top - sq.top + box.b * bq.height); back();
        if (bq.height && Math.abs(err) > .2 && Math.abs(err) < 12) { ty += err; host.style.setProperty('--pft-ty-' + id, ty.toFixed(2) + 'px'); }
        var av = id === 'foe' && S.top.querySelector('.pfc-foe .pfc-av');   // the intent bubble sits at the creature as drawn
        if (av) { S.top.style.setProperty('--pft-fvt', Math.max(0, Math.round(z.h - (box.b - box.t) * bh * f)) + 'px'); av.style.setProperty('--pft-vl', Math.round(ax + tx + (l - .5) * bw * f - z.l) + 'px'); av.style.setProperty('--pft-vt', Math.round(z.h - (box.b - box.t) * bh * f) + 'px'); av.style.setProperty('--pft-vw', Math.round((r - l) * bw * f) + 'px'); }
      };
      S.puts[id] = put; put(null);
      if (a.rig.kind === 'parts' && a.rig.cols && sheets[id]) opaque(sheets[id], a.rig.cols.length, 2, function (box) {
        if (!host.isConnected) return; put(box);   // the sheet's box at once; the standing figure when the engine has drawn a few frames (its springs start from nowhere), and once more when they have settled
        [350, 1300, 2600].forEach(function (ms) { setTimeout(function () { if (!S.root.isConnected || !host.isConnected || S.eng !== eng) return; var pb = box && posedBox(a, box.per), k = pb ? (pb.b - pb.t) / (box.b - box.t) : 0, cur = put.box; if (k > .92 && k < 1.08 && (!cur || !cur.posed || pb.b - pb.t >= cur.b - cur.t)) put(pb); }, ms); });   /* the TALLEST of the three readings stays: a rig read in a dip (a nod, the hat's spring down) would be drawn too big and stand taller than the other actor when it straightens */   // within 8% of the sheet's figure, or it was caught in a fidget (a stretch, a hat off): the last good box stays
      });
    });
  }
  /* a still picture (the creature with no rig, the gnome when the actors are parked) in its box: its drawn pixels fill the box's height (or width), whole pixels when that
     stays within 15% (nearest neighbour either way), feet on the bottom edge. The box's custom properties place the img (pftable.css). */
  function fitStill(S, holder, side) {
    var img = holder && holder.querySelector('img'); if (!img) return;
    var n = holder.classList.contains('pft-strip') ? 8 : 1;   // the status bar's gnome: a strip of 8 side frames, the first one shown (clipped)
    var go = function (box) {
      var nw = img.naturalWidth, nh = img.naturalHeight, H = holder.clientHeight, W = holder.clientWidth, fw = nw / n; if (!nw || !nh || !H || !W) return;
      box = box || { l: 0, t: 0, r: 1, b: 1 };
      var pd = S.above ? 10 : 4;
      var sn = parseFloat(getComputedStyle(S.root).getPropertyValue('--pft-snap')) || .97;   // whole pixels only when they cost almost nothing (under 3%): the creature stays as tall as the gnome
      var s = Math.min(H / ((box.b - box.t) * nh), (W - 4) / ((box.r - box.l) * fw)), si = Math.floor(s); if (si >= 1 && si / s >= sn) s = si;
      var iw = Math.round(nw * s), ih = Math.round(nh * s); s = ih / nh; var iy = H - box.b * ih, ix = S.mid ? (W - (box.l + box.r) * fw * s) / 2 : side === 'me' ? pd - box.l * fw * s : W - pd - box.r * fw * s;   // at the box's outer edge (the desktop: in its middle), feet on its bottom
      [['--pft-iw', iw], ['--pft-ih', ih], ['--pft-ix', Math.round(ix)], ['--pft-iy', iy.toFixed(2)], ['--pft-icr', Math.round(iw - fw * s)]].forEach(function (v) { holder.style.setProperty(v[0], v[1] + 'px'); });   // whole-pixel size; the feet exactly on the box's bottom (the ground line)
      iw = fw * s;
      if (side === 'me' ? S.wrap.classList.contains('pft-fe-on') : S.wrap.classList.contains('pft-fe-foe')) return;   // the rig stands in for it
      setRat(S, side, (box.r - box.l) * fw / ((box.b - box.t) * nh));
      if (side === 'foe') { S.top.style.setProperty('--pft-fvt', Math.max(0, Math.round(iy + box.t * ih)) + 'px'); holder.style.setProperty('--pft-vl', Math.round(ix + box.l * iw) + 'px'); holder.style.setProperty('--pft-vt', Math.round(iy + box.t * ih) + 'px'); holder.style.setProperty('--pft-vw', Math.round((box.r - box.l) * iw) + 'px'); }
    };
    var run = function () { opaque(img.currentSrc || img.src, n, 1, go, n > 1); };
    if (img.complete && img.naturalWidth) run(); else img.addEventListener('load', run, { once: true });
  }
  function fitStills(S) { fitStill(S, S.top.querySelector('.pfc-foe .pfc-av'), 'foe'); fitStill(S, S.gnome, 'me'); }
  /* the zones (portrait and landscape phones, the desktop), measured in the stage; null when the layout has none (a window that is neither: the old fractions stay) */
  function zones(S) {
    if (!S.seat || !S.seat.offsetWidth || !S.spotMe || !S.spotMe.offsetWidth) return null;
    return { seat: rel(S, S.seat.getBoundingClientRect()), me: rel(S, S.spotMe.getBoundingClientRect()), foe: rel(S, S.spotFoe.getBoundingClientRect()) };
  }
  function pose(S, id, names) { if (!S.eng) return; for (var i = 0; i < names.length; i++) { try { var r = S.eng.pose(id, names[i]); if (r && r.length) return; } catch (e) {} } }
  function actRect(S, id) { var a = S.eng && S.eng.acts && S.eng.acts[id]; return a && a.body ? rel(S, a.body.getBoundingClientRect()) : null; }

  /* the Played list: on the stage, or (pftable.css sets --pft-hist: rail, the landscape phone and the desktop) back where v1 put it, in the right rail. Checked on every fit (a turn of the phone). */
  function placeSky(S, on) {
    if (!S.sky || !S.hist || !S.row || !S.histHome || !S.histHome.p || !S.rowHome.p) return;
    if (on === !!S.skyOn) return;
    S.skyOn = on; S.root.classList.toggle('pft-sky-on', on);
    if (on) { S.sky.appendChild(S.hist); S.sky.appendChild(S.row); return; }
    S.rowHome.p.insertBefore(S.row, S.rowHome.n && S.rowHome.n.parentNode === S.rowHome.p ? S.rowHome.n : null);
    S.wrap.appendChild(S.hist); placeHist(S);
  }
  function placeHist(S) {
    var hr = S.hist, home = S.histHome; if (!hr || !home || !home.p || S.skyOn) return;
    var rail = getComputedStyle(S.root).getPropertyValue('--pft-hist').trim() === 'rail';
    if (rail && hr.parentNode === S.wrap) home.p.insertBefore(hr, home.n && home.n.parentNode === home.p ? home.n : null);
    else if (!rail && hr.parentNode !== S.wrap) S.wrap.appendChild(hr);
  }
  /* leave the tall phone's layout (the actors above the board) for one that does not know it: the spots go back to their place and the rigs are mounted there */
  function dropAbove(S) {
    if (!S.above) return false;
    S.above = false; S.root.classList.remove('pft-above'); S.root.style.removeProperty('--pft-actb');
    if (S.eng) { S.feW = 0; clearTimeout(S.feT); S.feT = setTimeout(function () { if (S.root.isConnected) mountEngine(S); }, 120); }
    return true;
  }
  /* size and place the tilted board, and the creature, to the stage */
  function fit(S) {
    placeHist(S);
    if (S.fl && !S.reQ) S.reQ = setTimeout(function () { S.reQ = 0; if (S.root.isConnected) rehold(S); }, 160);   // after the actors have been placed again (mountEngine, 120 ms)
    if (S.eng && (Math.abs(S.wrap.clientWidth - S.feW) > 4 || Math.abs(S.wrap.clientHeight - S.feH) > 4)) { clearTimeout(S.feT); S.feT = setTimeout(function () { if (S.root.isConnected) mountEngine(S); }, 120); }
    var w = S.wrap.clientWidth, h = S.wrap.clientHeight, b = S.board, bw = b.offsetWidth, bh = b.offsetHeight; if (!w || !h || !bw || !bh) return;
    var Z = zones(S);
    if (Z) {   // phones and the desktop: the board fills its seat (between the cards and the apron, inside the gutters), always centred on the stage; the actors stand in the side gutters it leaves
      var zs = getComputedStyle(S.root), info = zs.getPropertyValue('--pft-info').trim() === 'actors';   // the desktop: health and name stand over the actors, the seat's top is all CSS (pftable.css)
      S.flank = zs.getPropertyValue('--pft-flank').trim() === '1';
      S.deskA = !S.flank && zs.getPropertyValue('--pft-desk').trim() === 'A';   // the desktop's versus bar (pftable.css, deskA): the cards are in the bar, the seat's top is all CSS
      if (S.flank) {   // a landscape phone, 700 px and up (pftable.css, the two flanks): the board fills its seat in the middle column, the gnome and the creature are portraits in the flanks (each in its own spot), no sky
        if (dropAbove(S)) Z = zones(S) || Z;   // turned sideways in the middle of a fight
        placeSky(S, false); S.info = false; S.mid = true;
        var cf = Math.cos(38 * Math.PI / 180), bx0 = S.wrap.clientLeft + b.offsetLeft + bw / 2, by0 = S.wrap.clientTop + b.offsetTop + bh / 2, zb = function (z) { return { l: z.l, t: z.t, w: z.w, h: z.h, x: z.l + z.w / 2 }; };
        S.k = Math.max(.2, Math.min(Z.seat.w / bw, Z.seat.h / (bh * cf)));
        S.root.style.setProperty('--pft-k', S.k.toFixed(3));
        S.box = { me: zb(Z.me), foe: zb(Z.foe) };
        fitStills(S); if (S.puts) { if (S.puts.me) S.puts.me(); if (S.puts.foe) S.puts.foe(); }
        S.root.style.setProperty('--pft-dx', Math.round(Z.seat.x - bx0) + 'px'); S.root.style.setProperty('--pft-dy', Math.round(Z.seat.y - by0) + 'px'); S.root.style.setProperty('--pft-btnshift', '0px');
        S.root.classList.add('pft-nohist');
        if (S.world) queueSync(S);
        return;
      }
      var cb = 0; if (!info && !S.deskA) [S.top.querySelector('.pfc-me'), S.top.querySelector('.pf-bars')].forEach(function (n) { if (n && n.offsetHeight) cb = Math.max(cb, rel(S, n.getBoundingClientRect()).t + n.offsetHeight); });
      S.info = info; S.mid = info || S.deskA;   // there the actors stand in the middle of their boxes, the info centred over them
      var st = cb + Z.seat.t, sb = Z.seat.t + Z.seat.h, sh = Math.max(20, sb - st), cos = Math.cos(38 * Math.PI / 180);   // seat top: under the cards, plus the rise of the top row's pieces (--pft-rise)
      /* the actors: one box height H for both, feet on the spots' ground line; each box is the side gutter the centred board leaves (12 px clear: the pieces' tabs stand over
         the board's edge). H is the spots' height (--pft-act), lowered until both drawn actors fit their gutter's width; the board only gives up width so that the gnome
         and an ordinary creature (drawn up to RC_MAX x as wide as tall) keep FLOOR px. A wider creature (a boar, an otter) is held to its gutter's width and the gnome
         comes down to the same height: the board gives up a little more so that both keep FLOOR_WIDE px. */
      /* the floor and the widest ordinary creature can be set in CSS (--pft-floor in px, --pft-rcmax): the desktop sets the floor to the full height, so the actors never shrink
         for the board there and a wide creature never makes the gnome smaller (it is held to its gutter alone) */
      var fl = parseFloat(zs.getPropertyValue('--pft-floor')), rm = parseFloat(zs.getPropertyValue('--pft-rcmax')), gm = parseFloat(zs.getPropertyValue('--pft-gmax')), rise = parseFloat(zs.getPropertyValue('--pft-rise')) || 0;
      var rat = S.rat || {}, rg = rat.me || .8, rc = rat.foe || 1, A = Z.me.h, RC = rm > 0 ? rm : RC_MAX, cx = S.wrap.clientLeft + w / 2, gt = Z.me.t + Z.me.h, F, need;
      var gw = function (half) { return Math.floor(Math.min(cx - half - 12 - Z.me.l, Z.foe.l + Z.foe.w - (cx + half) - 12)); };   // a gutter box's width beside a board half that wide
      var scale = function () {
        F = Math.min(A, fl > 0 ? fl : FLOOR);
        need = Math.ceil(Math.max(F * Math.max(rg, Math.min(rc, RC)), Math.min(F, FLOOR_WIDE) * Math.min(rc, RC_WIDE))) + 5;   // the drawn floor-size actor (a wide creature: at its own, lower floor), plus its 4 px off the stage's edge (and 1 for rounding)
        var k = Math.max(.2, Math.min(Z.seat.w / bw, sh / (bh * cos)));
        if (S.deskA) { var gc = b.querySelector('.gc'), cm = parseFloat(zs.getPropertyValue('--pft-cellmax')); if (gc && gc.offsetWidth && cm > 0) k = Math.min(k, Math.max(120, Math.min(200, cm * w)) / gc.offsetWidth); }   // a cell is never larger than a share of the panel (a 3x3 or 4x4 board would fill the seat with huge cells)
        return Math.max(.2, Math.min(k, 2 * (Math.min(cx - 12 - Z.me.l, Z.foe.l + Z.foe.w - cx - 12) - need) / bw));
      };
      S.k = scale();
      if (info) {   // the info over an actor ends under the action pieces (which sit on the board's far edge): a short seat lowers the actors' height, never the info onto the board
        var ih = 0, im = S.top.querySelector('.pfc-me'), fnm = S.top.querySelector('.pfc-fname'), fb = S.top.querySelector('.pf-bars');
        if (im) ih = im.offsetHeight; ih = Math.max(ih, (fnm ? fnm.offsetHeight : 0) + (fb ? fb.offsetHeight : 0));
        var hm = Math.floor(gt - sb + bh * cos * S.k + rise - ih - 12);
        if (A > hm) { A = Math.max(40, hm); S.k = scale(); }
      }
      /* a tall upright phone (--pft-above): the actors stand behind the board's back edge, at the stage's two sides, and the board takes the stage's width, when that makes it
         clearly bigger (15%). Only the stage, the cards and the hand decide, never what this sets, so it cannot swing; once on it stays until the board would be smaller for it
         (the chips leaving the top row change the stage's height by a line). A cell stays under --pft-cellmaxp px: a 3x3 board does not become three huge squares. */
      var above = false, kA = 0, Ha = Math.max(48, Math.min(72, A)), gap = Math.max(6, rise), wasAb = !!S.above;
      if (!info && !S.deskA && w <= 600 && zs.getPropertyValue('--pft-above').trim() === '1') {   // phones: a tablet's board is big enough beside them
        var cel = b.querySelector('.gc, .pfb-cell'), cmx = parseFloat(zs.getPropertyValue('--pft-cellmaxp'));
        kA = Math.min(Z.seat.w / bw, .94 * w / bw, (sh - Ha - gap - 6) / (bh * cos)); if (cel && cel.offsetWidth && cmx > 0) kA = Math.min(kA, cmx / cel.offsetWidth);
        above = kA >= (wasAb && Math.abs(w - S.aboveW) < 5 ? 1 : 1.15) * S.k;
      }
      S.above = above; S.aboveW = w; if (above) S.k = kA;
      S.root.classList.toggle('pft-above', above);
      if (above) { gt = Math.round(sb - bh * cos * S.k - gap); S.root.style.setProperty('--pft-actb', (S.wrap.clientTop + h - gt) + 'px'); }
      else if (wasAb) S.root.style.removeProperty('--pft-actb');
      if (above !== wasAb) {   // the feet line moved: the spots are read again, and the rigs are mounted at their new place
        Z = zones(S) || Z; gt = above ? gt : Z.me.t + Z.me.h;
        if (S.eng) { S.feW = 0; clearTimeout(S.feT); S.feT = setTimeout(function () { if (S.root.isConnected) mountEngine(S); }, 120); }
      }
      S.root.style.setProperty('--pft-k', S.k.toFixed(3));
      var G = Math.max(8, gw(bw * S.k / 2)), H = Math.round(Math.max(Math.min(F, 40), Math.min(A, (G - 4) / rg, (G - 4) / rc))), ax = 0;   // ONE height: the gnome comes down with a wide creature (owner: the same size), never under 40 px
      if (above) { var gx = Math.floor(w / 2 - 8), rw = Math.max(rg, rc); H = Math.round(Math.min(Ha, (gx - 11) / rw)); G = Math.min(gx, Math.ceil(H * rw) + 11); }   // half the stage each: a wide creature keeps the full height too
      if (gm > 0 && !above) { var gc = Math.max(need, Math.ceil(gm * H)); if (gc < G) { ax = G - gc; G = gc; } }   // a wide stage: the actors' boxes stay beside the board (--pft-gmax heights wide at most)
      S.box = { me: { l: Z.me.l + ax, t: gt - H, w: G, h: H, x: Z.me.l + ax + G / 2 }, foe: { l: Z.foe.l + Z.foe.w - G - ax, t: gt - H, w: G, h: H, x: Z.foe.l + Z.foe.w - ax - G / 2 } };
      S.root.style.setProperty('--pft-acth', H + 'px'); S.root.style.setProperty('--pft-actg', G + 'px'); S.root.style.setProperty('--pft-actx', ax + 'px');
      S.root.style.setProperty('--pft-infow', Math.max(96, Math.min(G - 8, 250)) + 'px');
      fitStills(S); if (S.puts) { if (S.puts.me) S.puts.me(); if (S.puts.foe) S.puts.foe(); }
      var bx = S.wrap.clientLeft + b.offsetLeft + bw / 2, by = S.wrap.clientTop + b.offsetTop + bh / 2;   // the plane's untransformed centre, in the same box as rel()
      var dh = bh * cos * S.k, cy = above ? sb - dh / 2 : Math.max((st + sb) / 2, sb - dh / 2);   // a board held to the width (the actors beside it) stands on the front of its seat, by the actors' feet
      S.root.style.setProperty('--pft-dx', Math.round(cx - bx) + 'px'); S.root.style.setProperty('--pft-dy', Math.round(cy - by) + 'px');
      S.root.style.setProperty('--pft-btnshift', (info ? Math.max(0, Math.round(cy - dh / 2 - st)) : 0) + 'px');   // the action pieces stay right above the board when it does not fill its seat
      var skyT = cb + 4, skyB = above ? gt - H - 2 : cy - dh / 2 - Math.min(rise, 10) - 2, skyH = Math.min(170, Math.floor(skyB - skyT));   // flat pieces lie on the board: only a thrown or held one rises above it
      if (info || S.deskA || !S.sky) placeSky(S, false);
      else {
        placeSky(S, S.skyOn ? skyH >= 36 : skyH >= 48);   // a little hysteresis: moving the chips out of the top row changes the stage's height
        if (S.skyOn) { S.root.style.setProperty('--pft-skyt', Math.round(skyT) + 'px'); S.root.style.setProperty('--pft-skyh', Math.max(0, skyH) + 'px'); }
      }
      S.root.classList.add('pft-nohist'); tileFit(S); bubFit(S);
      if (S.world) queueSync(S);
      return;
    }
    dropAbove(S);
    S.k = Math.max(.2, Math.min(w * .62 / bw, h * .46 / (bh * Math.cos(38 * Math.PI / 180))));   // a straight grid, tilted back 38 degrees: the faces of the pieces stay readable
    S.root.style.setProperty('--pft-k', S.k.toFixed(3));
    S.root.style.setProperty('--pft-dy', Math.round(h * .08) + 'px'); S.root.style.setProperty('--pft-dx', '0px');
    S.root.style.setProperty('--pft-fs', Math.round(Math.min(h * .3, w * .24)) + 'px');
    var br = b.getBoundingClientRect(), sr = S.wrap.getBoundingClientRect(), hw = Math.floor(br.left - sr.left - w * .015 - 10);   // the Played list fits left of the board (the pieces stand over the board's edge)
    S.root.style.setProperty('--pft-histw', Math.max(0, hw) + 'px'); S.root.classList.toggle('pft-nohist', hw < 120);
    if (S.world) queueSync(S);
  }
  function rel(S, r) { var s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width / 2, y: r.top - s.top + r.height / 2, w: r.width, h: r.height, l: r.left - s.left, t: r.top - s.top }; }
  function handPt(S) { var q = actRect(S, 'me'); if (q) return { x: q.l + q.w * .5, y: Math.max(34, q.t - 18) }; /* above the head: a held piece never covers the board */ var r = S.gnome.getBoundingClientRect(), s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width * .7, y: r.top - s.top + r.height * .36 }; }
  function foePt(S) { var q = actRect(S, 'foe'); if (q && S.flank) return { x: q.l + q.w * .2, y: q.t + q.h * .72 }; if (q) return { x: q.l + q.w * .12, y: q.t + q.h * .5 }; var a = S.top.querySelector('.pfc-foe .pfc-av'); if (!a) return { x: S.wrap.clientWidth * .8, y: S.wrap.clientHeight * .2 }; var r = a.getBoundingClientRect(), s = S.wrap.getBoundingClientRect(); return { x: r.left - s.left + r.width * .12, y: r.top - s.top + r.height * .5 }; }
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
  /* the desktop's versus bar: the hand lies between the piece card and the action pieces; every piece one size, as large as the row takes (a placed piece keeps its slot: nothing resizes on a pick) */
  function bubFit(S) {   // the versus bar: the creature's thought bubble gives way when "its next move" reaches down to it (the chip says the same in words)
    var a = S.root.querySelector('.pfv-row .tg.aim'), av = S.top.querySelector('.pfc-foe .pfc-av'), q = S.deskA && (actRect(S, 'foe') || (av && rel(S, av.getBoundingClientRect()))), ar = a && a.offsetWidth ? rel(S, a.getBoundingClientRect()) : null;
    S.root.classList.toggle('pft-nobub', !!(q && ar && q.t - 34 < ar.t + ar.h + 2));
  }
  function tileFit(S) {
    if (!S.deskA || !S.hand) return; var tr = S.hand.parentNode, n = S.hand.querySelectorAll('.pf-tile').length || 1, w = tr.clientWidth, h = tr.clientHeight; if (!w || !h) return;
    var t = Math.max(50, Math.floor(Math.min(Math.max(96, Math.min(.09 * S.root.clientWidth, 168)), (w - 6 * (n - 1) - 8) / n, (h - 22) * 168 / 150)));
    S.tn = n; if (S.tw !== t) { S.tw = t; S.root.style.setProperty('--pfa-tile', t + 'px'); }
  }
  function syncHand(S) {
    if (S.deskA && S.hand.querySelectorAll('.pf-tile').length !== S.tn) tileFit(S);
    var picked = S.hand.querySelector('.pf-tile[aria-pressed="true"]'), planned = S.board.querySelector('.pfb-planned');
    if (picked) { var i = picked.dataset.i; if (!S.fl || S.fl.i !== i) { if (S.fl) retire(S, false); lift(S, picked); } else if (picked.classList.contains('pfv-flipping')) reface(S, picked); }
    else if (S.fl && !planned && !S.fl.committed) retire(S, true);
  }
  /* where a picked piece floats: over the gnome's head, inside the stage, and moved off the board when the stage is small (a phone): left of it, else above it */
  function heldPt(S, w, h) {
    var Z = zones(S);
    if (Z && S.flank) {   // the two flanks: the hand lies right under the board, so a picked piece only rises a little out of its own slot (it never covers the board)
      var pt = S.hand.querySelector('.pf-tile[aria-pressed="true"]'), pr = pt && rel(S, pt.getBoundingClientRect());
      S.hs = 1; if (pr) return { x: pr.x, y: pr.y - 5 };
    }
    if (Z) return heldAtHand(S, Z, w, h);
    S.hs = .95; var p = handPt(S), b = rel(S, S.board.getBoundingClientRect()), W = S.wrap.clientWidth, hw = w * .48 + 4, hh = h * .48 + 4;
    p = { x: Math.max(hw, Math.min(W - hw, p.x)), y: Math.max(hh + 8, p.y - 6) };
    var over = function (q) { return q.x + hw > b.l && q.x - hw < b.l + b.w && q.y + hh + 6 > b.t && q.y - hh - 6 < b.t + b.h; };
    if (over(p)) { if (b.l - hw >= hw) p.x = b.l - hw; else if (b.t - hh - 6 >= hh + 8) p.y = b.t - hh - 6; }
    return p;
  }
  /* portrait: the piece is held at the gnome's hand (the rig's own box, or its spot), touching it, at --pft-hold-scale; if that would cover the board it goes down into the apron
     under the board's front edge. Read once per pick. */
  function holdK(S) { var v = parseFloat(getComputedStyle(S.root).getPropertyValue('--pft-hold-scale')); return v > 0 && v < 2 ? v : .95; }
  function heldAtHand(S, Z, w, h) {
    var q = actRect(S, 'me') || (S.box && S.box.me) || Z.me, k = S.hs = holdK(S), hw = w * k / 2, hh = h * k / 2, W = S.wrap.clientWidth, b = rel(S, S.board.getBoundingClientRect());
    var over = function (p) { return p.x + hw + 3 > b.l && p.x - hw - 3 < b.l + b.w && p.y + hh > b.t && p.y - hh < b.t + b.h; };   // 3 px clear of the board's sides
    var fix = function (p) { p.y = Math.max(hh + 2, Math.min(p.y, Z.me.t + Z.me.h - hh - 2)); p.x = Math.max(hw + 2, Math.min(W - hw - 2, p.x)); return p; };   // never into the hand strip, never out of the stage
    var p = { x: q.l + q.w * .72 + hw - 6, y: q.t + q.h * .5 };
    if (S.above) { p = fix(p); p.y = Math.min(p.y, b.t - hh - 2); return p; }   // he stands behind the board: the piece beside him, over the board's back edge
    if (over(p)) { var g = fix({ x: Math.max(hw + 2, b.l - hw - 4), y: p.y }); if (!over(g)) return g; }   // the board is centred: the gnome's gutter, the piece held closer in (over his front)
    if (over(p)) p.y = b.t + b.h + hh + 3;   // off the board: just under its front edge
    p = fix(p); if (!over(p)) return p;
    var up = fix({ x: q.l + q.w * .4, y: q.t - hh + 4 });   // a short stage: no room under the board, so the gnome holds it up over his hat
    return over(up) ? p : up;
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
    fly(f, [{ transform: T(a.x, a.y, 1, 0, 0, w, h) }, { transform: T(hp.x, hp.y, S.hs || .95, 0, 0, w, h) }], 520, null, function () { f.classList.add('pft-held'); });
  }
  /* the stage changed size or shape under a held piece (the phone was turned, the window resized): the copy takes the hand piece's new size and goes to the gnome's hand as it now
     stands, at once. Without this it stayed where the old layout had it: over the board, or outside the stage. */
  function rehold(S) {
    var o = S.fl; if (!o || o.committed || !o.tile.isConnected) return;
    var r = o.tile.getBoundingClientRect(), w = Math.max(40, r.width), h = Math.max(30, r.height), hp = heldPt(S, w, h);
    if (o.hp && Math.abs(hp.x - o.hp.x) < 1 && Math.abs(hp.y - o.hp.y) < 1 && Math.abs(w - o.w) < 1) return;
    try { (o.el.getAnimations ? o.el.getAnimations() : []).forEach(function (a) { a.cancel(); }); } catch (e) {}
    o.w = w; o.h = h; o.hp = hp; o.el.style.width = w + 'px'; o.el.style.height = h + 'px'; o.el.style.transform = T(hp.x, hp.y, S.hs || .95, 0, 0, w, h); o.el.classList.add('pft-held');
  }
  function retire(S, back) {
    var o = S.fl; S.fl = null; S.wrap.classList.remove('pft-holding'); if (!o) return;
    o.el.classList.remove('pft-held');
    if (!back) { o.el.remove(); o.tile.classList.remove('pft-away'); return; }
    var a = rel(S, o.tile.getBoundingClientRect()), hp = o.hp || heldPt(S, o.w, o.h);
    fly(o.el, [{ transform: T(hp.x, hp.y, S.hs || .95, 0, 0, o.w, o.h) }, { transform: T(a.x, a.y, 1, 0, 0, o.w, o.h) }], 480, null, function () { o.el.remove(); o.tile.classList.remove('pft-away'); });
  }

  /* 2. a piece that appears on the board slams down from its owner's hand */
  function ownerOf(c, S) { var l = c.getAttribute('aria-label') || ''; if (/^Your piece/.test(l)) return 'me'; if (/^Creature piece/.test(l)) return 'foe'; var p = S && S.pd && S.pd[c.dataset.id]; return p && (p.by === 'me' || p.by === 'foe') ? p.by : ''; }   // 2.9.98: a piece that leaves this turn (pfb-gone) has no label: its owner is in the page data, so it is thrown and coloured like any other
  function sweep(S, first) {
    S.world = S.board.querySelector('.pfb-world') || S.world;
    var cells = S.world.querySelectorAll('.pfb-cell'), i, c, id;
    for (i = 0; i < cells.length; i++) {
      c = cells[i]; id = c.dataset.id; if (!id || c.classList.contains('pfb-planned') || c.classList.contains('pfb-lit')) continue;
      if (S.waits[id]) { c.classList.add('pft-wait'); continue; }
      if (S.known[id]) continue; S.known[id] = 1;
      var who = ownerOf(c, S); if (first || S.quiet || !who || reduce) continue;   // a skipped replay: its pieces just appear
      slam(S, c, id, who);
    }
    if (first) syncPieces(S); else queueSync(S);
  }
  /* 2.9.89 (slow phones, CPU 4-6x: 3-5 frames a second with the table): the board observers, the resize observer and the v1 redraws asked for a full redraw of the pieces several times
     a frame, each one forcing a layout. They now ask for one at the next frame; a throw, a landing and a skip still redraw at once. */
  function queueSync(S) { if (S.syncQ) return; S.syncQ = (window.requestAnimationFrame || setTimeout)(function () { S.syncQ = 0; if (S.root.isConnected) syncPieces(S); }); }
  /* readability (three reviews agreed): pieces are drawn upright and face-on, projected from the cell centres of the tilted plane. The plane keeps the felt, the grid and the hit-testing;
     its cells are invisible. Each piece: the real art at hand size with thickness, its number once (the art's own, top left), and for the two newest plays an outline and a 1/2 tag. */
  var TYC = { hurt: '#c2412f', guard: '#3d7fb0', heal: '#58a043', charm: '#d4689a', soothe: '#7d67c0', trick: '#8a6ad0', item: '#d09a2c' };
  function realCv(S, c, who) {   // the real piece, drawn again at hand size from the board's own data (pfparts.js), so the face is sharp
    var P = window.PFParts, p = S.pd && S.pd[c.dataset.id], d = S.dj || {};
    if (!P || !P.ok || !P.piece || !p || (who !== 'me' && who !== 'foe')) return null;
    var key = c.dataset.id + who; S.rc = S.rc || {}; if (S.rc[key]) return S.rc[key];   // 2.9.89 (slow phones): drawn once per piece and page, not on every board change
    var rar = p.m && d.mods && d.mods[p.m] ? d.mods[p.m][2] : null;
    try { return S.rc[key] = P.piece({ size: 'hand', owner: who, ik: p.ik, st: p.st, ws: p.ws, type: p.t, tag: p.tag, m: p.m, rar: rar, edges: p.e, num: p.v, tint: d.tint }); } catch (e) { return null; }
  }
  var FXS = ['leave', 'used', 'fades', 'score', 'struck', 'envin'], FXC = FXS.map(function (f) { return 'pft-' + f; }), FXR = /pft-(leave|used|fades|score|struck|envin)\b/;
  /* 2.9.98: pfb-gone alone means "leaves later this turn, still standing" (pfboardv1.js keeps such a piece on the board until its step). It was read as leaving, so every such piece
     faded out at the first frame of the replay and came back at its use-up step. Leaving is pfv-used (used up at its step), pfv-fades (an environment piece's rounds are up) and
     pfb-leaving (the end of the replay). An environment piece that arrives (pfv-envin) grows in. */
  function fxOf(c) { var l = c.classList; return l.contains('pfv-used') ? 'used' : l.contains('pfb-leaving') ? 'leave' : l.contains('pfv-fades') ? 'fades' : l.contains('pfv-struck') ? 'struck' : l.contains('pfb-scoring') ? 'score' : l.contains('pfv-envin') ? 'envin' : ''; }
  function fxFor(S, c) {   // a piece that has faded stays faded until its cell goes (the v1 board redraws the cell without the class at the next step: it came back)
    var id = c.dataset.id, f = fxOf(c); S.faded = S.faded || {};
    if (id && (f === 'fades' || f === 'used')) S.faded[id] = f; else if (id && S.faded[id]) f = S.faded[id];
    return f;
  }
  function applyFx(S, n, i) {   // resolving / leaving, mirrored from the v1 cell; a rebuilt node continues the same animation instead of restarting it
    var key = (i.id || '') + ':' + i.fx; S.fxT = S.fxT || {}; if (!i.fx || !i.id) return;
    var first = !S.fxT[key]; if (first) S.fxT[key] = Date.now(); var late = Date.now() - S.fxT[key];
    n.el.classList.add('pft-' + i.fx); n.el.style.setProperty('--pft-late', (-late) + 'ms');
    if (first && (i.fx === 'leave' || i.fx === 'used' || i.fx === 'fades') && !reduce) dust(S, i.cx, i.cy - i.pw * .1, Math.max(40, i.pw));
  }
  function pcInfo(S, c) {
    var cv = c.querySelector('canvas'); if (!cv || !cv.width) return null;
    var r = rel(S, c.getBoundingClientRect()), lab = c.getAttribute('aria-label') || '', m = /, ([a-z]+) (\d+)\./.exec(lab), who = ownerOf(c, S) || (c.classList.contains('pfb-env') ? 'env' : 'none'), pp = S.pd && S.pd[c.dataset.id];
    var real = realCv(S, c, who);
    return { c: c, cv: real || cv, cx: r.x, cy: r.y, pw: r.w * .8, who: who, ghost: c.classList.contains('pfb-planned'), gone: c.classList.contains('pfb-gone'), fx: fxFor(S, c), slide: /pfv-slide-/.test(c.className), type: m ? m[1] : (pp && pp.t) || '', val: m ? m[2] : (pp && pp.v != null ? String(pp.v) : ''), id: c.dataset.id };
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
    var cv = i.cv, aw = Math.max(40, i.pw), ah = cv.width ? aw * cv.height / cv.width : aw * .8, th = Math.max(3, aw * .045);
    var side = i.who === 'foe' ? '#4e3a8a' : i.who === 'me' ? '#9a6414' : '#4a2c1a';
    var e = el('div', 'pft-pc' + (i.ghost ? ' ghost' : '') + (i.gone ? ' gone' : '') + (i.rank ? ' last' : '')); e.style.width = aw + 'px'; e.style.height = ((ah + th) * .788) + 'px'; if (i.id) e.dataset.pid = i.id;
    var gs = el('div', 'pft-gsh'); gs.style.cssText = 'left:' + (aw * .1) + 'px;top:' + (ah - aw * .05) + 'px;width:' + (aw * .8) + 'px;height:' + (aw * .16) + 'px'; e.appendChild(gs); gs.hidden = true;
    var out, pad = 0, sc = cv.width ? cv.width / aw : 1, key = i.id && cv.width ? [i.id, i.who, i.rank || 0, Math.round(aw), plain ? 1 : 0, cv.width].join('|') : '', hit = key && S.sc && S.sc[key];
    if (hit) { out = el('canvas'); out.width = hit.cv.width; out.height = hit.cv.height; try { out.getContext('2d').drawImage(hit.cv, 0, 0); } catch (x) {} pad = hit.pad; }   // 2.9.89 (slow phones): the slab is drawn once per piece, size and mark, then copied
    else {
      var c2 = el('canvas'); c2.width = cv.width; c2.height = cv.height; try { c2.getContext('2d').drawImage(cv, 0, 0); } catch (x) {}   // the number is the piece art's own (top left, pfparts num): one number per piece
      out = c2;
      if (!plain && cv.width) { try { var b = slab(c2, sc, th, side, !!i.rank); out = b.cv; pad = b.rp / sc; } catch (x) { out = c2; pad = 0; } }
      if (key) { S.sc = S.sc || {}; var keep = el('canvas'); keep.width = out.width; keep.height = out.height; try { keep.getContext('2d').drawImage(out, 0, 0); } catch (x) {} S.sc[key] = { cv: keep, pad: pad }; }
    }
    out.style.cssText = 'left:' + (-pad) + 'px;top:' + ((ah + th) * .394 - out.height / sc / 2) + 'px;width:' + (aw + 2 * pad) + 'px;height:' + (out.height / sc) + 'px'; e.appendChild(out);
    if (!fly && i.rank) { var tg = el('div', 'pft-tag ' + (i.who === 'foe' ? 'foe' : 'me')); tg.textContent = String(i.rank); tg.title = (i.who === 'foe' ? 'Creature' : 'You') + ' played this' + (i.rank === 2 ? ' (latest)' : ''); e.appendChild(tg); }
    e.style.transformOrigin = (aw / 2) + 'px ' + ((ah + th) * .394) + 'px';
    return { el: e, cvs: out, ax: aw / 2, ay: (ah + th) * .394 };
  }
  function mirrorFx(S) {
    if (!S.pcl) return;
    Array.prototype.forEach.call(S.board.querySelectorAll('.pfb-cell[data-id]'), function (c) {
      var n = S.pcl.querySelector('.pft-pc[data-pid="' + c.dataset.id + '"]'); if (!n) return;
      var fx = fxFor(S, c), cur = FXR.exec(n.className);
      if (((cur && cur[1]) || '') === fx) return;
      if (cur && S.fxT && cur[1] !== 'used' && cur[1] !== 'fades' && cur[1] !== 'leave') delete S.fxT[c.dataset.id + ':' + cur[1]];   // 2.9.98: a pulse that ended starts fresh the next time (a piece that fires twice in one replay pulsed once)
      n.classList.remove.apply(n.classList, FXC); void n.offsetWidth;
      if (fx) { var i = pcInfo(S, c); if (i) { i.fx = fx; applyFx(S, { el: n }, i); } }
    });
  }
  function syncPieces(S) {
    if (S.syncQ) { (window.cancelAnimationFrame || clearTimeout)(S.syncQ); S.syncQ = 0; }
    if (!S.board || !S.board.isConnected) return;
    var L = S.pcl; if (!L) { L = S.pcl = el('div', 'pft-pcs'); L.setAttribute('aria-hidden', 'true'); S.wrap.insertBefore(L, S.top); }
    // 2.9.89 (slow phones): the pieces that did not change keep their nodes (moved if they moved); only new ones are built and gone ones removed. Rebuilding the whole layer on every
    // board change re-styled the whole page each time (the site's :has() rules watch for nodes coming and going) and cut a landing's hop short.
    var old = {}; Array.prototype.forEach.call(L.children, function (n) { if (n.dataset.k && !n.classList.contains('pft-flying')) old[n.dataset.k] = n; });
    var cells = Array.prototype.slice.call(S.board.querySelectorAll('.pfb-cell')).filter(function (c) { return !c.classList.contains('pfb-lit') && !(c.dataset.id && S.waits[c.dataset.id]); });
    var list = cells.map(function (c) { return pcInfo(S, c); }).filter(Boolean);
    var play = list.filter(function (i) { return (i.who === 'me' || i.who === 'foe') && !i.gone && !i.ghost && i.id; }).sort(function (a, b) { return (+a.id) - (+b.id); }), last = play.slice(-2);
    if (!S.root.classList.contains('pf-opening')) last.forEach(function (i, k) { i.rank = k + 1; });   // no 'newest' marks while the opening is being set
    var used = {}, n0 = 0;
    list.forEach(function (i) {
      var k = [i.id || ('n' + (n0++)), i.who, i.ghost ? 1 : 0, i.rank || 0, Math.round(i.pw), i.cv.width, i.cv.height].join('|'), e = old[k], t, z = String(Math.round(i.cy));
      if (e && !used[k]) {
        t = 'translate(' + (i.cx - +e.dataset.ax) + 'px,' + (i.cy - +e.dataset.ay) + 'px)'; if (e.dataset.t !== t) { e.style.transform = t; e.dataset.t = t; }
        if (e.classList.contains('gone') !== !!i.gone) e.classList.toggle('gone', !!i.gone);
        var cur = FXR.exec(e.className); if (((cur && cur[1]) || '') !== i.fx) { if (cur && S.fxT && cur[1] !== 'used' && cur[1] !== 'fades' && cur[1] !== 'leave') delete S.fxT[i.id + ':' + cur[1]]; e.classList.remove.apply(e.classList, FXC); if (i.fx) { void e.offsetWidth; applyFx(S, { el: e }, i); } }
        if (i.slide && !e.classList.contains('pft-slide')) { e.classList.add('pft-slide'); (function (e) { setTimeout(function () { e.classList.remove('pft-slide'); }, 650); })(e); }   // 2.9.98: a pushed piece (Wind, a current) slides to its new cell
      } else {
        var nb = buildPc(S, i); e = nb.el; e.dataset.k = k; e.dataset.ax = nb.ax; e.dataset.ay = nb.ay;
        e.style.transform = 'translate(' + (i.cx - nb.ax) + 'px,' + (i.cy - nb.ay) + 'px)'; e.dataset.t = e.style.transform; applyFx(S, nb, i); L.appendChild(e);
      }
      used[k] = 1; if (e.style.zIndex !== z) e.style.zIndex = z;
    });
    var live = {}; list.forEach(function (i) { if (i.id) live[i.id] = 1; });
    Array.prototype.slice.call(L.children).forEach(function (n) {
      if (n.classList.contains('pft-flying') || n.classList.contains('pft-shadow') || n.classList.contains('pft-exit')) return; if (n.dataset.k && used[n.dataset.k]) return;
      var pid = n.dataset.pid, p = pid && S.pd && S.pd[pid];
      /* 2.9.98: a piece taken off the board in the middle of a replay with no step of its own (its cell goes to a newer piece) leaves with the used-up animation instead of blinking out */
      if (pid && !live[pid] && !S.waits[pid] && !S.quiet && !reduce && S.root.classList.contains('pf-playing') && !n.classList.contains('ghost') && !FXR.test(n.className.replace(/pft-(score|struck|envin)/g, '')) && p) {
        n.classList.remove.apply(n.classList, FXC); n.classList.add('pft-exit', 'pft-used'); n.style.setProperty('--pft-late', '0ms'); delete n.dataset.k; setTimeout(function () { n.remove(); }, 800); return;
      }
      n.remove();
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
    var info = pcInfo(S, c); if (!info) return;
    S.waits[id] = 1; c.classList.add('pft-wait'); syncPieces(S);
    pose(S, who === 'me' ? 'me' : 'foe', who === 'me' ? ['pluck', 'attack'] : ['attack', 'slam', 'charge', 'pounce', 'hop', 'peck', 'strike', 'smash']);   // the wind-up: the piece is thrown a beat later
    var th = S.thr[id] = { t: 0, nodes: [], anims: [], dead: false };   // the throw, so a skip can drop it (skipAll)
    var inRep = S.root.classList.contains('pf-playing');   // 2.9.98: inside a replay the throw is short (the same step shows the piece's effect: a 1.17 s throw landed after it, into the next step)
    th.t = setTimeout(function () { th.t = 0; if (th.dead) return; if (S.root.isConnected) launch(); else { delete S.waits[id]; delete S.thr[id]; } }, inRep ? 0 : 170);
    function launch() {
      var from = who === 'me' ? ((S.fl && S.fl.hp) || handPt(S)) : foePt(S), sgn = who === 'me' ? 1 : -1, h = S.wrap.clientHeight, ap = Math.max(h * .12, Math.min(from.y, info.cy) - h * .3), mx = (from.x + info.cx) / 2, DUR = inRep ? 380 : 1000, TR = inRep ? 18 : 55;
      if (S.fl && who === 'me') { S.fl.el.remove(); S.fl.tile.classList.remove('pft-away'); S.fl = null; S.wrap.classList.remove('pft-holding'); }
      if (who === 'foe' && S.ifl) { S.ifl.remove(); S.ifl = null; S.foeSeen = true; }
      var n = buildPc(S, info, true), trail = [];
      function T2(x, y, sc) { return 'translate(' + (x - n.ax) + 'px,' + (y - n.ay) + 'px) scale(' + sc + ')'; }
      var frames = [{ transform: T2(from.x, from.y, .7), offset: 0 }, { transform: T2(from.x + (mx - from.x) * .05, from.y - 16, .8), offset: .12, easing: 'cubic-bezier(.2,.7,.3,1)' },
        { transform: T2(mx, ap, 1.15), offset: .52, easing: 'cubic-bezier(.55,0,.9,.45)' }, { transform: T2(info.cx - (info.cx - mx) * .1, info.cy - 30, 1.04), offset: .9, easing: 'ease-in' }, { transform: T2(info.cx, info.cy, 1), offset: 1 }];
      function go(node, delay, op) {
        node.el.classList.add('pft-flying'); node.el.style.zIndex = '9999'; node.el.style.opacity = op; S.pcl.appendChild(node.el); th.nodes.push(node.el);
        if (reduce || !node.el.animate) { node.el.style.transform = frames[4].transform; return null; }
        th.anims.push(node.cvs.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(' + (540 * sgn) + 'deg)', offset: .7 }, { transform: 'rotate(' + (720 * sgn) + 'deg)' }], { duration: DUR, delay: delay, easing: 'cubic-bezier(.3,.5,.3,1)', fill: 'both' }));
        var an = node.el.animate(frames, { duration: DUR, delay: delay, easing: 'linear', fill: 'both' }); th.anims.push(an); return an;
      }
      for (var k = 3; k >= 1; k--) { var g = buildPc(S, info, true, true); g.el.querySelector('.pft-gsh').remove(); g.cvs.style.opacity = .32 - k * .08; trail.push(g.el); go(g, k * TR, 1); }
      var sh = el('div', 'pft-shadow'); sh.style.left = (info.cx - info.pw * .45) + 'px'; sh.style.top = (info.cy - info.pw * .1) + 'px'; sh.style.width = (info.pw * .9) + 'px'; sh.style.height = (info.pw * .2) + 'px'; S.pcl.appendChild(sh); th.nodes.push(sh);
      if (sh.animate) th.anims.push(sh.animate([{ opacity: 0, transform: 'scale(.3)' }, { opacity: .55, transform: 'scale(1)' }], { duration: DUR, easing: 'ease-in', fill: 'forwards' }));
      var a = go(n, 0, 1);
      function land() {
        if (th.dead) return; if (S.thr[id] === th) delete S.thr[id];
        sh.remove(); trail.forEach(function (t) { t.remove(); }); n.el.remove(); delete S.waits[id];
        var live = S.board.querySelector('.pfb-cell[data-id="' + id + '"]'); if (live) live.classList.remove('pft-wait');
        syncPieces(S);
        var pn = S.pcl.querySelector('.pft-pc[data-pid="' + id + '"]');
        if (pn && pn.animate) {   // landing: squash, a small hop, the board shakes, dust and a ring
          var cvs = pn.querySelector('canvas'), base = pn.dataset.t || '';
          if (cvs) { cvs.style.transformOrigin = '50% 50%'; cvs.animate([{ transform: 'scale(1.14,.55)' }, { transform: 'scale(.95,.85)', offset: .5 }, { transform: 'scale(1,.788)' }], { duration: 340, easing: 'ease-out' }); }
          pn.animate([{ transform: base }, { transform: base + ' translateY(-16px)', offset: .45, easing: 'ease-out' }, { transform: base, easing: 'ease-in' }], { duration: 300, delay: 60 });
        }
        dust(S, info.cx, info.cy + info.pw * .1, Math.max(40, info.pw));
        [S.board, S.pcl].forEach(function (b) { b.classList.remove('pft-shake'); void b.offsetWidth; b.classList.add('pft-shake'); });
      }
      if (a) a.onfinish = land; else land();
    }
  }

  /* 2.9.89: the player skipped the replay (a tap on the fight, Skip): every throw under way or waiting ends now, the thrown pieces simply stand in their cells, the creature's lifted piece,
     its stun and the dust go; the pieces the skip reveals appear without a throw (S.quiet, for the board redraw the skip makes at once). Nothing else changes. */
  function skipAll(S) {
    S.quiet = true; clearTimeout(S.quietT); S.quietT = setTimeout(function () { S.quiet = false; }, 80);
    Object.keys(S.thr).forEach(function (id) { var th = S.thr[id]; th.dead = true; clearTimeout(th.t); th.anims.forEach(function (a) { try { a.cancel(); } catch (e) {} }); th.nodes.forEach(function (n) { n.remove(); }); });
    S.thr = {}; S.waits = {};
    Array.prototype.forEach.call(S.root.querySelectorAll('.pfb-cell.pft-wait'), function (c) { c.classList.remove('pft-wait'); });
    if (S.fl && S.fl.committed) { S.fl.el.remove(); S.fl.tile.classList.remove('pft-away'); S.fl = null; S.wrap.classList.remove('pft-holding'); }
    if (S.ifl) { S.ifl.remove(); S.ifl = null; }
    S.foeTurn = false; S.foeSeen = true; clearTimeout(S.stunTimer); S.wrap.classList.remove('pft-stun');
    Array.prototype.forEach.call(S.wrap.querySelectorAll('.pft-bubble, .pft-dust, .pft-ring, .pft-shadow, .pft-fl, .pft-flying, .pft-exit'), function (n) { if (!S.fl || n !== S.fl.el) n.remove(); });
    syncPieces(S);
  }

  /* 3. the creature's turn: it lifts a piece from its card; no piece lands, the piece drops and it is stunned */
  function stepWatch(S) {
    var fn = S.root.querySelector('.pfv-row .step .fn'), on = !!fn;
    if (on && !S.foeTurn) {
      S.foeTurn = true; S.foeSeen = false; if (reduce) return;
      var bub = S.top.querySelector('.pf-intent-bubble'), bubble = bub && bub.querySelector('img'), fp = foePt(S), w = 64, h = 48, ty = /: ([a-z]+)/.exec((bub && bub.getAttribute('aria-label')) || '');
      var f = el('div', 'pft-fl'); f.style.width = w + 'px'; f.style.height = h + 'px';
      var sl = el('div', 'pft-slab'); if (ty && TYC[ty[1]]) sl.style.background = TYC[ty[1]]; sl.style.boxShadow = '0 6px 0 #1a0f08'; if (bubble && bubble.src) { var im = el('img'); im.src = bubble.src; im.alt = ''; sl.appendChild(im); } f.appendChild(sl);
      S.wrap.appendChild(f); S.ifl = f; f.style.transform = T(fp.x, fp.y + 10, S.flank ? .33 : .6, 0, 0, w, h);
      var fk = S.fk = S.flank ? .55 : 1;
      fly(f, [{ transform: T(fp.x, fp.y + 10, .6 * fk, 0, 0, w, h) }, { transform: T(fp.x - 6 * fk, fp.y - 8 * fk, fk, 0, 0, w, h) }], 420, null, function () { f.classList.add('pft-held'); });
      clearTimeout(S.stunTimer); if (S.lost) S.stunTimer = setTimeout(function () { if (S.ifl && S.foeTurn && !S.foeSeen) stun(S); }, 900);   // 2.9.98: only when the server says the turn is lost (it showed whenever no creature piece had been thrown within 2.2 s, also while the creature was playing)
    } else if (!on && S.foeTurn) {
      S.foeTurn = false; clearTimeout(S.stunTimer);
      if (S.ifl && !S.foeSeen && S.lost) stun(S); else if (S.ifl) { S.ifl.remove(); S.ifl = null; }
    }
  }
  function stun(S) {
    var f = S.ifl; if (!f) return; S.ifl = null; f.classList.remove('pft-held');
    var fp = foePt(S), w = parseFloat(f.style.width), h = parseFloat(f.style.height), gy = fp.y + (S.flank ? 12 : S.above && S.box ? Math.max(12, Math.min(S.wrap.clientHeight * .16, S.box.foe.t + S.box.foe.h - fp.y - h / 2)) : S.wrap.clientHeight * .16), fk = S.fk || 1;
    S.wrap.classList.add('pft-stun'); pose(S, 'foe', ['hit']);
    var sr = S.wrap.querySelector('.pft-stars'), fq = actRect(S, 'foe'), fav = S.top.querySelector('.pfc-foe .pfc-av'); if (!fq && fav) fq = rel(S, fav.getBoundingClientRect());
    if (sr && fq) { sr.style.right = 'auto'; sr.style.left = Math.round(fq.x - 24) + 'px'; sr.style.top = Math.round(Math.max(4, fq.t - 20)) + 'px'; }   // the stars over the creature's head, not on its card
    var b = el('div', 'pft-bubble'), card = S.top.querySelector('.pf-bars') || S.top.querySelector('.pfc-fname'), cr = card ? rel(S, card.getBoundingClientRect()) : null; b.textContent = 'Loses its turn'; b.style.right = '2cqw'; b.style.top = cr ? Math.round(cr.t + cr.h + 6) + 'px' : '1cqh'; b.style.maxWidth = '60cqw'; b.style.whiteSpace = 'normal'; S.wrap.appendChild(b);
    if (S.deskA && fq) { b.style.right = '14px'; b.style.top = Math.round(Math.max(60, fq.t - 34)) + 'px'; b.style.maxWidth = '30cqw'; }   // the versus bar: over the creature's head, in its own gutter (the bar's edge is no place for it)   // under the creature's card, not over its name
    fly(f, [{ transform: T(fp.x - 6 * fk, fp.y - 8 * fk, fk, 0, 0, w, h) }, { transform: T(fp.x - 20 * fk, gy, .9 * fk, 0, 28, w, h) }, { transform: T(fp.x - 28 * fk, gy - 16 * fk, .9 * fk, 0, 40, w, h) }, { transform: T(fp.x - 34 * fk, gy, .9 * fk, 0, 55, w, h) }], 700, 'cubic-bezier(.5,0,1,.6)', function () { f.style.opacity = '.5'; });
    setTimeout(function () { S.wrap.classList.remove('pft-stun'); b.remove(); f.remove(); }, 2600);
  }
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true }); scan();   // last: every var above is set before the first fight is met
})();
