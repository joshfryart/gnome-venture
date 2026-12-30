/* v2.4.97: Wren's tour as a speech bubble. The server prints #wrentour (the card, plus data-targets: [[CSS selector, hint], ...] most specific first).
   This turns the card into a bubble above the bottom bar and rings the first target that is on screen. Nothing is blocked: the player's own tap does the job,
   the page (or the in-place swap) reloads, the server has moved the step on, and the bubble aims at the next thing. No script: the card stays as a plain card. */
(function () {
  var lastKey = '', hl = null, busy = false;
  function visible(el) {
    if (!el || !el.getClientRects().length) return false;
    var r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0 && r.right > 0 && r.left < window.innerWidth;   // a closed side menu sits off to the side
  }
  function pick(list) {
    for (var i = 0; i < list.length; i++) {
      var el = null;
      try { el = document.querySelector(list[i][0]); } catch (e) { el = null; }   // :has() on an old browser: skip it
      if (!el) continue;
      if (el.closest && el.closest('#sidenav') && !visible(el)) {   // the tile is in the closed menu: point at More first
        var more = document.querySelector('.bottombar .menubtn.more');
        if (visible(more)) return [more, 'Tap More, then ' + (list[i][1] || 'the glowing tile').charAt(0).toLowerCase() + (list[i][1] || '').slice(1)];
        continue;
      }
      if (visible(el)) return [el, list[i][1] || ''];
    }
    return null;
  }
  function minGet() { try { return sessionStorage.getItem('tourmin') === '1'; } catch (e) { return false; } }
  function minSet(on) { try { sessionStorage.setItem('tourmin', on ? '1' : '0'); } catch (e) {} }
  function openGet() { try { return sessionStorage.getItem('tourawayopen') === '1'; } catch (e) { return false; } }
  function openSet(on) { try { sessionStorage.setItem('tourawayopen', on ? '1' : '0'); } catch (e) {} }
  function dodge(box) {   // landscape dock: the bubble must not sit on the thing it points at
    var land = document.body.classList.contains('dock-on') && window.innerWidth > window.innerHeight;
    box.classList.toggle('tour-away', land && (!hl || !!(hl.closest && hl.closest('#dockroot'))));   // nothing on the page to point at: a small chip, out of the page's buttons
    if (box.classList.contains('tour-away')) box.classList.toggle('tour-open', openGet());
    if (!land || !hl || (hl.closest && hl.closest('#dockroot'))) return;
    var r = hl.getBoundingClientRect(), b;
    box.classList.toggle('tour-l', (r.left + r.right) / 2 > window.innerWidth / 2);
    box.classList.toggle('tour-min', minGet());
    b = box.getBoundingClientRect();
    if (r.width && b.left < r.right && b.right > r.left && b.top < r.bottom && b.bottom > r.top) box.classList.add('tour-min');
  }
  function clear() { if (hl) { hl.classList.remove('tourhl'); hl = null; } }
  function aim() {
    if (busy) return; busy = true;
    try {
      clear();
      var box = document.getElementById('wrentour');
      document.body.classList.toggle('tourbub', !!box);
      if (!box) return;
      box.classList.add('tour-on');
      var arr = box.querySelector('.tourarr'), cur = box.querySelector('.tourcur'), hint = box.querySelector('.tourhint');
      if (arr && !arr.getAttribute('data-done')) {   // a visit step's words first, then the next step
        if (cur) cur.hidden = true;
        if (!arr.querySelector('.tourgot')) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'btn small tourgot'; b.textContent = 'Next ›';
          b.addEventListener('click', function () { arr.setAttribute('data-done', '1'); arr.hidden = true; if (cur) cur.hidden = false; aim(); });
          arr.lastElementChild.appendChild(b);
        }
        return;
      }
      if (arr) arr.hidden = true;
      if (cur) cur.hidden = false;
      var t = []; try { t = JSON.parse(box.getAttribute('data-targets') || '[]'); } catch (e) { t = []; }
      var m = pick(t);
      if (hint && hint.textContent !== (m ? m[1] : '')) hint.textContent = m ? m[1] : '';   // only when it changed: a same-text write is a DOM mutation, and the dock redraws on those
      if (!m) { dodge(box); return; }
      hl = m[0]; hl.classList.add('tourhl');
      box.classList.toggle('tour-min', minGet());
      dodge(box);
      var key = (box.getAttribute('data-step') || '') + '|' + (hl.id || hl.className || hl.tagName) + '|' + location.pathname + location.search;
      if (key !== lastKey) {   // scroll once per target so the player's own scrolling is not fought
        lastKey = key;
        var r = hl.getBoundingClientRect(), bub = box.getBoundingClientRect();
        var top = 60, bottom = (bub.height ? window.innerHeight - bub.height - 70 : window.innerHeight - 120);
        if (r.top < top || r.bottom > bottom) {
          try { hl.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); } catch (e) { hl.scrollIntoView(); }
          setTimeout(function () { if (hl && box.isConnected) dodge(box); }, 400);
        }
      }
    } finally { busy = false; }
  }
  document.addEventListener('click', function (e) {   // the title bar folds the bubble down to a strip and back
    var h = e.target.closest && e.target.closest('#wrentour .tourcur h3, #wrentour .tourask h3'), box = document.getElementById('wrentour');
    if (!h || !box) return;
    if (box.classList.contains('tour-away')) { var o = !box.classList.contains('tour-open'); box.classList.toggle('tour-open', o); openSet(o); return; }
    var on = !box.classList.contains('tour-min'); box.classList.toggle('tour-min', on); minSet(on);
  });
  function soon() { clearTimeout(soon.t); soon.t = setTimeout(aim, 60); }
  document.addEventListener('gv:swapped', soon);
  document.addEventListener('gv:dockdrawn', soon);
  window.addEventListener('resize', soon);
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.menubtn, #dockroot')) setTimeout(aim, 350); });   // the menu opened or closed
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', soon); else soon();
})();

/* The first 30 minutes (includes/tour5.php): the plank #w5strip. It rings the first thing of data-targets that can be tapped, finds a place on the page where it covers nothing,
   and asks the server for the next line when something happened without a new page (the garden, a card, a swap). */
(function () {
  var hl = null, t = 0, asking = false, again = false, seen = null, tapped = false, docked = false;   // tapped = look whether the ring can be seen, docked = the menu has come
  function strip() { return document.getElementById('w5strip'); }
  function shown(el) {
    if (!el || !el.getClientRects().length || el.disabled) return false;
    var open = document.querySelectorAll('dialog:modal'), top = open[open.length - 1];
    if (top && !top.contains(el)) return false;
    var r = el.getBoundingClientRect();
    return r.width > 4 && r.height > 4 && r.right > 0 && r.left < innerWidth && getComputedStyle(el).visibility !== 'hidden';
  }
  function enough(el, n) { var q = el.closest('form'); q = q && q.querySelector('.qin'); return !!q && +q.value >= n; }
  function clear(el) {   // nothing on top of it (the bubble of another bed)
    var r = el.getBoundingClientRect(), on = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return !!on && (el.contains(on) || on.contains(el));
  }
  var words = '';
  function find(list) {
    words = '';
    for (var i = 0; i < list.length; i++) {
      var all = [];
      var one = Array.isArray(list[i]) ? list[i] : [list[i], ''];   // [selector, its own words]
      try { all = document.querySelectorAll(one[0]); } catch (e) { continue; }
      var ok = [].filter.call(all, function (e) { return shown(e) && !(one[2] && enough(e, one[2])); });
      if (ok.length) { words = one[1]; return ok.filter(clear)[0] || ok[0]; }
      var tile = all[0] && all[0].closest('.stile.catoff[data-cat]'), shelf = tile && document.querySelector('.shopcats button[data-cat="' + tile.dataset.cat + '"]');
      if (shelf && shown(shelf)) { words = 'It’s on this shelf.'; return shelf; }   // the shop has it, one shelf over
    }
    return null;
  }
  /* something the player opened lies over it: that has to be shut first */
  var SHUT = ['dialog:modal.sgres .actrow .btn', 'dialog:modal [data-pop-close]', 'dialog:modal .sheetx', 'dialog:modal [data-mend-close]', 'dialog:modal [data-hdlg-close]', 'dialog:modal [aria-label="Close"], dialog:modal .pickclose, dialog:modal form[method=dialog] button', '#dockpop [data-popx]', '.pfv-dsheet .dx'], OVER = 'dialog, #dockpop, .pfv-dsheet';
  function under(el) {
    var r = el.getBoundingClientRect(), on = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return !!on && !el.contains(on) && !!on.closest(OVER) && !on.closest(OVER).contains(el);
  }
  /* how much is under the plank here: the ringed thing counts for everything, buttons for a lot */
  function cost(box) {
    var r = box.getBoundingClientRect(), n = 0, x, y, el, h;
    if (hl) { h = hl.getBoundingClientRect(); if (h.left < r.right + 8 && h.right > r.left - 8 && h.top < r.bottom + 8 && h.bottom > r.top - 8) n += 1000; }
    box.style.visibility = 'hidden';
    for (x = 0; x < 7; x++) for (y = 0; y < 3; y++) {
      el = document.elementFromPoint(r.left + 4 + (r.width - 8) * x / 6, r.top + 4 + (r.height - 8) * y / 2);
      if (el && el.closest('.tilemap')) { n -= 1; continue; }   // over the trail picture is best: taps go through the plank
      if (el && el.closest('a,button,input,select,textarea,label,[role=button],.bed')) n += 3;
      else if (el && !el.closest('canvas,svg,img') && el.childElementCount === 0 && el.textContent.trim()) n += 1;
    }
    box.style.visibility = '';
    return n;
  }
  function settle(box) {
    var best = '', low = 1e9;
    ['', 'w5-low', 'w5-r', 'w5-r w5-low', 'w5-l', 'w5-l w5-low'].forEach(function (c, i) {
      box.classList.remove('w5-low', 'w5-r', 'w5-l');
      if (c) c.split(' ').forEach(function (k) { box.classList.add(k); });
      var n = cost(box) + i * 0.1;
      if (n < low) { low = n; best = c; }
    });
    box.classList.remove('w5-low', 'w5-r', 'w5-l');
    if (best) best.split(' ').forEach(function (k) { box.classList.add(k); });
  }
  function aim() {
    var box = strip(), list = [], el;
    if (hl && !hl.isConnected) hl = null;
    if (!box) { if (hl) hl.classList.remove('w5hl'); hl = null; return; }
    var fight = document.querySelector('#pfight, .pfboard, .pfdlg[open], .mendfx');
    var card = document.querySelector('.acts [data-done]');   // the garden's Morning round is up: read it first
    box.classList.toggle('w5-hide', !!(fight && fight.getClientRects().length || card && shown(card)));
    try { list = JSON.parse(box.getAttribute('data-targets') || '[]'); } catch (e) { list = []; }
    el = card && shown(card) ? card : box.classList.contains('w5-here') ? find(list) : null;
    if (el ? under(el) : document.querySelector('dialog:modal') || under(box.querySelector('.w5-go'))) el = find(SHUT) || el;
    var line = box.querySelector('.w5-t');
    if (line && el) { if (!line.dataset.w) line.dataset.w = line.textContent; var say = words || line.dataset.w; if (line.textContent !== say) line.textContent = say; }
    if (el !== hl) { if (hl) hl.classList.remove('w5hl'); hl = el; if (hl) hl.classList.add('w5hl'); tapped = true; }
    else if (hl && !hl.classList.contains('w5hl')) hl.classList.add('w5hl');
    if (hl && tapped) { var r = hl.getBoundingClientRect(); if (r.top < 0 || r.bottom > innerHeight - 4 || !clear(hl)) hl.scrollIntoView({ block: 'center' }); }   // after a tap, never while the player scrolls
    tapped = false;
    box.classList.toggle('w5-lost', !hl && box.classList.contains('w5-here'));
    if (!hl && /strip=adventure/.test(box.getAttribute('data-src') || '')) box.classList.add('w5-hide');   // the road is asking something: 'Go' would only load it again
    settle(box);
  }
  function soon(ms) { clearTimeout(t); t = setTimeout(aim, ms || 80); }
  /* the next picture comes by itself, once what just happened has been seen */
  function turn() {
    setTimeout(function () {
      var b = strip();
      if (!b || !b.classList.contains('w5-scene') || document.hidden) return;
      if (document.querySelector('dialog:modal')) return;   // the page after this dialog leads on
      if (b.classList.contains('w5-hide')) { turn(); return; }   // the Morning round is still being read
      location.assign(b.querySelector('.w5-go').href);
    }, 1500);
  }
  function ask() {
    var box = strip();
    if (!box) return;
    if (asking) { again = true; return; }
    asking = true;
    fetch0(box.getAttribute('data-src'), { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : null; }).then(function (h) {
      asking = false;
      var now = strip(), d = document.createElement('div'), nu;
      if (h !== null && now) {
        d.innerHTML = h; nu = d.querySelector('#w5strip');
        if (!nu) now.remove();
        else if (nu.getAttribute('data-k') !== now.getAttribute('data-k')) { now.replaceWith(nu); if (nu.classList.contains('w5-scene')) turn(); }
      }
      if (again) { again = false; ask(); }
      soon(60);
    }, function () { asking = false; });
  }
  var fetch0 = window.fetch.bind(window), later = 0;
  window.fetch = function (a, o) {   /* anything the page sent may have finished the step */
    var p = fetch0(a, o);
    if (o && String(o.method || '').toUpperCase() === 'POST' && strip()) p.then(function () { clearTimeout(later); later = setTimeout(ask, 250); }, function () {});
    return p;
  };
  /* a menu tile that was not there before sparkles until it is tapped */
  function sparkle() {
    var root = document.getElementById('dockroot');
    if (!root) return;
    if (!seen) { try { seen = JSON.parse(localStorage.getItem('gvTiles') || 'null'); } catch (e) { seen = null; } }
    var first = !seen; if (first) seen = {};
    root.querySelectorAll('a[href]').forEach(function (a) {
      if (a.closest('#dockpop')) return;
      var k = a.getAttribute('href').split('/').pop();
      if (first) seen[k] = 1;
      else if (!seen[k]) { a.classList.add('w5new'); a.addEventListener('click', function () { seen[k] = 1; keep(); }, { once: true }); }
    });
    if (first) keep();
  }
  function keep() { try { localStorage.setItem('gvTiles', JSON.stringify(seen)); } catch (e) {} }
  ['gv:swapped', 'gv:garden', 'gv:dockdrawn', 'gv:mended'].forEach(function (n) { document.addEventListener(n, function () { soon(90); if (n === 'gv:dockdrawn') { if (!docked) tapped = docked = true; sparkle(); } }); });
  addEventListener('resize', function () { tapped = true; soon(150); });
  document.addEventListener('click', function () { soon(350); setTimeout(function () { tapped = true; aim(); }, 900); });
  document.addEventListener('scroll', function () { soon(200); }, true);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { soon(60); setTimeout(aim, 700); sparkle(); }); else { soon(60); setTimeout(aim, 700); sparkle(); }
})();
