/* 2.9.90 rebuild the area: act animations (claude/plan-rebuild-final.md section 8). window.gvActFx(fx, anchorEl) plays a short emoji effect for what an
   act did: fx = {k: kind or act slug, r: win|near|miss|done, i: icon, latch: ''|repairs|larder|cheer, ms: 0|15|34|50|75|100, crate: 0|1}
   (includes/act_fx.php). Called by assets/hubscene.js (the Do here and place card replies), assets/dock.js (a reply with fx), and here on load / after an
   in-place page swap for a flash or message line that carries data-fx (the full-page path; never on a back-forward restore).
   Rules: one effect per act (cap 0.8 s); a second only for a full bar (latch, cap 1.2 s) or a Rebuild milestone (ms, a banner under the header), starting
   0.25 s before the first ends; everything is gone by 2.0 s. The result text is already on screen: nothing waits for this. A tap anywhere (pointerdown)
   removes it. Reduced motion, or a slow device (window.__pftSlow, sessionStorage pftslow, or this file's own 10-frame check): one still icon that fades.
   CSP-safe: classes of assets/actfx.css only; the box is placed with el.animate() (left / top), so no style attribute is ever written.
   Art (claude/art-wiring-contract.md 1, 2): the drawn sprites come in the script tag's data-afx-art manifest ({name: [1x, 2x]}, built server-side from
   the files that exist); an icon whose sprite is there shows an <img> in its span, any other keeps its emoji (no request for a missing file). */
(function () {
  'use strict';
  if (window.gvActFx) return;
  var RM = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  var W = 160, H = 96, CAP1 = 800, CAP2 = 1200, LEAD = 250, CAPALL = 2000;
  var live = [], timers = [], lastTap = null, lastTapAt = 0, probed = false;
  var WORD = { repairs: 'Mended', larder: 'Stocked', cheer: 'Merry' };
  var MS = { 15: ['🛒', 'First cart'], 34: ['🪜', 'Scaffolds up'], 50: ['🧱', 'Half mended'], 75: ['🎪', 'Market day back'], 100: ['🏡', 'Rebuilt'] };
  var STAMP = { repairs: 'stamp-mended', larder: 'stamp-stocked', cheer: 'stamp-merry' }, MSART = { 15: 'cart', 34: 'scaffold' };
  var EMO = { '🔨': 'hammer', '📦': 'crate', '🏮': 'lanterns', '🎀': 'ribbon', '🎗️': 'ribbon', '⭕': 'ring', '🛒': 'cart', '🪜': 'scaffold', '🏗️': 'scaffold' };
  var ART = {};
  try { var tag = document.querySelector('script[data-afx-art]'); if (tag) ART = JSON.parse(tag.getAttribute('data-afx-art') || '{}') || {}; } catch (e) { ART = {}; }

  function slow() {
    if (window.__pftSlow || window.__afxSlow) return true;
    try { return sessionStorage.getItem('pftslow') === '1' || sessionStorage.getItem('afxslow') === '1'; } catch (e) { return false; }
  }
  /* own check, once a tab: the mean of 10 frames over 50 ms = a slow device; the still icon from then on for the rest of the tab */
  function probe() {
    if (probed || !window.requestAnimationFrame) return;
    probed = true;
    var n = 0, t0 = 0;
    requestAnimationFrame(function f(t) {
      if (n === 0) t0 = t;
      if (++n <= 10) { requestAnimationFrame(f); return; }
      if ((t - t0) / 10 > 50) { window.__afxSlow = 1; try { sessionStorage.setItem('afxslow', '1'); } catch (e) {} }
    });
  }
  function clear() {
    timers.forEach(clearTimeout); timers = [];
    live.forEach(function (el) { if (el.parentNode) el.parentNode.removeChild(el); });
    live = [];
  }
  function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
  function vis(el) {
    if (!el || !el.getBoundingClientRect || !el.isConnected) return null;
    var r = el.getBoundingClientRect();
    if (r.width < 1 && r.height < 1) return null;
    if (r.bottom < 0 || r.top > window.innerHeight || r.right < 0 || r.left > window.innerWidth) return null;
    return r;
  }
  /* the bottom of the room the box may use: above the dock when it is shown */
  function floorY() {
    var y = window.innerHeight;
    if (document.body.classList.contains('dock-on')) {
      var d = document.querySelector('.dockroot #dockplate') || document.querySelector('.dockroot .dock');
      var r = d && d.getBoundingClientRect();
      if (r && r.height > 0 && r.top > 40 && r.top < y) y = r.top;
    }
    return y;
  }
  function overlap(a, b) { return a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top; }
  /* where the 160 x 96 box goes: centred on the anchor, kept inside the view (above the dock; inside the picture's scene box when the anchor is in it),
     and moved off a toast box or the dock's note when it would sit on one */
  function place(anchor) {
    var vw = document.documentElement.clientWidth || window.innerWidth, top = 0, bot = floorY(), left = 0, right = vw;
    var r = vis(anchor);
    var cx = r ? r.left + r.width / 2 : vw / 2, cy = r ? r.top + r.height / 2 : (top + bot) / 2;
    var sc = anchor && !anchor.closest('dialog') && anchor.closest('.hubscene'), sr = sc && vis(sc);
    if (sr && sr.width >= W && sr.height >= H) { left = Math.max(left, sr.left); right = Math.min(right, sr.right); top = Math.max(top, sr.top); bot = Math.min(bot, sr.bottom); }
    function clamp(x, y) { return { x: Math.round(Math.max(left + 4, Math.min(right - W - 4, x))), y: Math.round(Math.max(top + 4, Math.min(bot - H - 4, y))) }; }
    var p = clamp(cx - W / 2, cy - H / 2);
    document.querySelectorAll('.toasts, .dockroot .dk-note').forEach(function (t) {
      var tr = vis(t); if (!tr) return;
      var box = { left: p.x, right: p.x + W, top: p.y, bottom: p.y + H };
      if (!overlap(box, tr)) return;
      var up = clamp(p.x, tr.top - H - 6), down = clamp(p.x, tr.bottom + 6);
      p = (up.y + H <= tr.top) ? up : (down.y >= tr.bottom ? down : p);
    });
    return p;
  }
  function moveTo(el, x, y) {   // CSSOM-free placement: a held Web Animation of left / top (no style attribute)
    if (!el.animate) return;
    try { el.animate([{ left: x + 'px', top: y + 'px' }, { left: x + 'px', top: y + 'px' }], { duration: CAPALL + 500, fill: 'both' }); } catch (e) {}
  }
  function hostFor(anchor) {   // inside the open modal card when there is one (the top layer), else the page
    var d = anchor && anchor.closest ? anchor.closest('dialog[open]') : null;
    if (!d) { var m = null; try { m = document.querySelector('dialog:modal'); } catch (e) {} d = m; }
    return d || document.body;
  }
  /* the picture of a sprite name (an <img>, no style attribute) or null when it is not drawn */
  function sprite(nm) {
    var a = nm && Object.prototype.hasOwnProperty.call(ART, nm) ? ART[nm] : null;
    if (!a || !a[0]) return null;
    var im = document.createElement('img');
    im.className = 'afx-img pix'; im.alt = ''; im.width = 32; im.height = 32; im.decoding = 'async';
    if (a[1]) im.srcset = a[0] + ' 1x, ' + a[1] + ' 2x';
    im.src = a[0];
    return im;
  }
  /* an icon: the sprite nm (else the one drawn for emoji e) when there is one, else the emoji */
  function span(e, cls, nm) {
    var s = document.createElement('span'); s.className = 'afx-i ' + cls;
    var im = sprite(nm || EMO[e]);
    if (im) { s.classList.add('afx-art'); s.appendChild(im); } else s.textContent = e;
    return s;
  }
  function many(e, n, cls, nm) { var a = []; for (var j = 1; j <= n; j++) a.push(span(e, cls + ' afx-n' + j, nm)); return a; }

  /* the act effect: [spans, ms] (section 8 table). Unknown kinds: the icon pops. */
  function recipe(fx) {
    var k = String(fx.k || ''), r = String(fx.r || 'win'), ic = String(fx.i || '') || '✨', miss = r === 'miss';
    if (fx.crate && (k === '' || k === 'crate')) k = 'crate';
    switch (k) {
      case 'check': return miss ? [[span(ic, 'afx-m afx-shake afx-t3 afx-x2'), span('💨', 'afx-s afx-n2 afx-rise afx-w2 afx-t4')], 600]
        : [[span(ic, 'afx-m afx-swing afx-t4 afx-x2')].concat(many('✨', 3, 'afx-b afx-burst afx-w3 afx-t5')), 800];
      case 'craft': return [[span('•', 'afx-dot afx-arc afx-t5'), span('•', 'afx-dot afx-arc afx-arcR afx-t5'), span(ic, 'afx-m afx-pop afx-w5 afx-t3')], 800];
      case 'tend': return [[span(ic, 'afx-m afx-drop afx-t4')].concat(many('🌱', 3, 'afx-s afx-rise afx-w4 afx-t4')), 800];
      case 'contest': return miss ? [[span('🎗️', 'afx-m afx-wig afx-t6')], 600] : [[span('🎀', 'afx-m afx-stamp afx-t4')].concat(many('🎊', 5, 'afx-b afx-burst afx-w3 afx-t4')), 800];
      case 'pick': return miss ? [[span(ic, 'afx-m afx-flip afx-t3'), span('💨', 'afx-s afx-n2 afx-rise afx-w2 afx-t3')], 500]
        : [[span(ic, 'afx-m afx-flip afx-t4'), span('🌟', 'afx-s afx-n5 afx-pop afx-w4 afx-t4')], 800];
      case 'power': return miss ? [[span('⭕', 'afx-m afx-arc afx-t4'), span(ic, 'afx-s afx-n2 afx-wig afx-w4 afx-t3')], 700]
        : [[span('⭕', 'afx-m afx-arc afx-t5'), span('🎯', 'afx-pop afx-w5 afx-t3')], 800];
      case 'collect': return [[span('🔍', 'afx-m afx-sweep afx-t5'), span('✔', 'afx-s afx-n5 afx-pop afx-w5 afx-t3')], 800];
      case 'lore': return [[span('📖', 'afx-m afx-pop afx-t3')].concat(many('…', 3, 'afx-s afx-rise afx-w3 afx-t4')), 800];
      case 'rest': return [many('💤', 3, 'afx-s afx-rise afx-t6'), 800];
      case 'buy': case 'snack': return [[span('🪙', 'afx-s afx-n3 afx-rise afx-t3'), span(ic, 'afx-m afx-drop afx-w2 afx-t4')], 600];
      case 'swap': case 'seedswap': return [[span(ic, 'afx-arc afx-n1 afx-t6'), span(ic, 'afx-arc afx-arcR afx-n2 afx-t6')], 700];
      case 'gossip': return [[span('💬', 'afx-s afx-n4 afx-pop afx-t3', 'bell'), span('💬', 'afx-s afx-n5 afx-pop afx-w3 afx-t4', 'bell')], 700];
      case 'thread': return [[span('📜', 'afx-m afx-flip afx-t8')], 800];
      case 'job': return miss ? [[span(ic, 'afx-m afx-shake afx-t3 afx-x2'), span('💨', 'afx-s afx-n2 afx-rise afx-w2 afx-t4')], 600]   /* stop jobs: a day of work on a job, the job's own icon (🔨 repair, 🥫 larder, 💛 help, 🔎 search; a slow day: the check's miss; a good day: the swing of mend_board) */
        : [[span(ic, 'afx-m afx-swing afx-t2 afx-x3'), span('✨', 'afx-b afx-n3 afx-burst afx-w6 afx-t2')], 800];
      case 'mend_board': return [[span('🔨', 'afx-m afx-swing afx-t2 afx-x3'), span('✨', 'afx-b afx-n3 afx-burst afx-w6 afx-t2')], 800];
      case 'tidy_yard': return [many('🪵', 3, 'afx-s afx-drop afx-t5'), 800];
      case 'fill_shelf': return [many('🧺', 3, 'afx-s afx-sweep afx-t5'), 800];
      case 'hang_lanterns': { var l = many('🏮', 4, 'afx-s afx-fadein'); l.push(span('🏮', 'afx-m afx-glow afx-w5 afx-t3')); return [l, 800]; }
      case 'town': return miss ? [[span(ic, 'afx-m afx-shake afx-t5')], 500] : [[span(ic, 'afx-m afx-pop afx-t3'), span('🪙', 'afx-s afx-n2 afx-rise afx-w3 afx-t4', 'wheel')], 700];
      case 'read': return [[span('📖', 'afx-m afx-flip afx-t6')], 600];
      case 'quiz': return miss ? [[span('✖', 'afx-m afx-no afx-t5')], 500] : [[span('✔', 'afx-m afx-stamp afx-t6', 'bell')], 600];
      case 'crate': { var it = ic === '📦' ? '🪵' : ic; return [[span(it, 'afx-arc afx-n1 afx-t4'), span(it, 'afx-arc afx-n3 afx-t4'), span(it, 'afx-arc afx-arcR afx-n2 afx-t4'), span('📦', 'afx-m afx-stamp afx-w5 afx-t3')], 800]; }
      default: return k === '' ? [[], 0] : [[span(ic, 'afx-m afx-pop afx-t4')], 500];
    }
  }
  function stillIcon(fx) {
    if (fx.latch) return '🌟';
    if (+fx.ms && MS[+fx.ms]) return MS[+fx.ms][0];
    if (fx.crate) return '📦';
    return String(fx.i || '') || '✨';
  }
  /* the sprite of a milestone: the cart (15), the scaffold (34), the area's keepsake (100, fx.a = the region code) */
  function msArt(fx) { return +fx.ms === 100 ? (/^[a-z]{2,4}$/.test(String(fx.a || '')) ? 'keep-' + fx.a : '') : (MSART[+fx.ms] || ''); }
  function stillArt(fx) { return fx.latch ? '' : (+fx.ms && MS[+fx.ms]) ? msArt(fx) : (fx.crate ? 'crate' : ''); }
  function anchorFor(a) {
    if (a && a.nodeType === 1 && vis(a)) {
      var d = a.querySelector ? a.querySelector('.doresult') : null;
      return (d && vis(d)) ? d : a;
    }
    var open = null; try { open = document.querySelector('dialog[open]'); } catch (e) {}
    var res = open && open.querySelector('.doresult, .vmsg');
    if (res && vis(res)) return res;
    var pic = open && open.querySelector('img');
    if (pic && vis(pic)) return pic;
    if (lastTap && Date.now() - lastTapAt < 15000 && vis(lastTap)) return lastTap;
    var c = document.querySelector('.sartcard');
    if (c && vis(c)) return c;
    var hs = document.querySelector('.hubscene');
    return hs && vis(hs) ? hs : null;
  }
  function banner(fx, still) {
    var m = MS[+fx.ms]; if (!m) return null;
    var b = document.createElement('div');
    b.className = 'afx-ban'; b.setAttribute('aria-hidden', 'true');
    var im = sprite(msArt(fx));
    if (im) { im.className = 'afx-banimg pix'; b.appendChild(im); b.appendChild(document.createTextNode(' ' + m[1])); } else b.textContent = m[0] + ' ' + m[1];
    if (!still) many('🌸', 5, 'afx-s afx-petal afx-t12').forEach(function (s) { b.appendChild(s); });
    var hdr = document.querySelector('body > header, header.top, .hdr'), hr = vis(hdr), y = hr && hr.bottom < window.innerHeight / 2 ? Math.round(hr.bottom + 6) : 8;
    return [b, y];
  }

  /** Play fx near anchorEl (optional). Returns true when something was shown. */
  window.gvActFx = function (fx, anchorEl) {
    if (!fx || typeof fx !== 'object') return false;
    clear();
    var anchor = anchorFor(anchorEl), host = hostFor(anchor), still = RM.matches || slow();
    var second = !!(WORD[fx.latch] || MS[+fx.ms]);
    var ov = document.createElement('div');
    ov.className = 'afx'; ov.setAttribute('aria-hidden', 'true');
    var p = place(anchor);
    host.appendChild(ov); live.push(ov);
    moveTo(ov, p.x, p.y);
    if (still) {   // one still icon, an opacity fade of 0.4 s
      var s = span(stillIcon(fx), 'afx-still', stillArt(fx));
      ov.appendChild(s);
      var bb = MS[+fx.ms] ? banner(fx, true) : null;
      if (bb) { host.appendChild(bb[0]); live.push(bb[0]); moveTo(bb[0], 0, bb[1]); }
      later(function () { s.classList.add('afx-out'); if (bb) bb[0].classList.add('afx-out'); }, 700);
      later(clear, 1150);
      return true;
    }
    probe();
    var pic = (anchor && anchor.closest && anchor.closest('dialog')) || null;
    var skip = !!(pic && pic.querySelector('img[data-animating]'));   // a drawn act strip is playing: the act effect stays out (latch / milestone still play)
    var r1 = skip ? [[], 0] : recipe(fx), d1 = Math.min(CAP1, r1[1]);
    r1[0].forEach(function (s) { ov.appendChild(s); });
    if (ov.querySelector('.afx-fadein')) requestAnimationFrame(function () { requestAnimationFrame(function () { ov.querySelectorAll('.afx-fadein').forEach(function (x) { x.classList.add('afx-on'); }); }); });
    var start2 = d1 > 0 ? Math.max(0, d1 - LEAD) : 0, end = d1;
    if (second) {
      later(function () {
        if (WORD[fx.latch]) {
          var st = sprite(STAMP[fx.latch]), w = span(WORD[fx.latch], 'afx-word afx-stamp afx-t6');
          if (st) { w.textContent = ''; w.classList.add('afx-art', 'afx-wordart'); w.appendChild(st); w.setAttribute('data-word', WORD[fx.latch]); }
          ov.appendChild(w);
          many('🌟', 6, 'afx-b afx-burst afx-w3 afx-t8').forEach(function (x) { ov.appendChild(x); });
        }
        var bb = banner(fx, false);
        if (bb) { host.appendChild(bb[0]); live.push(bb[0]); moveTo(bb[0], 0, bb[1]); }
      }, start2);
      end = start2 + CAP2;
    }
    later(clear, Math.min(CAPALL, end + 60));
    return true;
  };

  /* any tap removes it (and remembers the tile tapped: the anchor when a reply names none) */
  document.addEventListener('pointerdown', function (ev) {
    if (live.length) clear();
    var t = ev.target && ev.target.closest ? ev.target.closest('button, a, [role="button"], .dk-tile') : null;
    if (t) { lastTap = t; lastTapAt = Date.now(); }
  }, true);

  /* the full-page path: a flash (or the new line of the side message list) that carries data-fx plays once */
  function fromPage() {
    var els = [].slice.call(document.querySelectorAll('.flash[data-fx]:not([data-fxdone]), .msglog li[data-fx]:not([data-fxdone])')), fx = null;   /* (the dock's pieces use data-fx for something else) */
    els.forEach(function (el) {
      el.setAttribute('data-fxdone', '1');
      if (fx) return;
      try { fx = JSON.parse(el.getAttribute('data-fx') || 'null'); } catch (e) { fx = null; }
      if (!fx || typeof fx !== 'object') fx = null;
    });
    if (fx) window.gvActFx(fx, null);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fromPage); else fromPage();
  document.addEventListener('gv:swapped', fromPage);
  window.addEventListener('pageshow', function (ev) { if (ev.persisted) { clear(); [].forEach.call(document.querySelectorAll('.flash[data-fx], .msglog li[data-fx]'), function (el) { el.setAttribute('data-fxdone', '1'); }); } });
})();
