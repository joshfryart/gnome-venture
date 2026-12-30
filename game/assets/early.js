/* v0.9.6: marks the page as script-capable before it is drawn, so the wide-screen layout can settle without a jump. */
document.documentElement.className += ' js';
/* v1.6.5: dark/light. The server writes data-theme (what to show) and data-pref (dark, light or auto). 'auto' follows the phone; this runs before the first paint.
   The switch buttons (form.themeform) flip the page at once and save in the background; without JS they post to theme.php and reload. */
(function () {
  var d = document.documentElement;
  var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;
  function show() {
    var p = d.getAttribute('data-pref');
    var t = p === 'auto' ? (mq && mq.matches ? 'light' : 'dark') : (p === 'light' ? 'light' : 'dark');
    d.setAttribute('data-theme', t);
    var m = document.querySelector('meta[name="color-scheme"]');
    if (m) m.setAttribute('content', t);
  }
  show();
  if (mq) { if (mq.addEventListener) mq.addEventListener('change', show); else if (mq.addListener) mq.addListener(show); }
  document.addEventListener('submit', function (ev) {
    var f = ev.target, s = ev.submitter;
    if (!f || !f.classList || !f.classList.contains('themeform') || !s || s.name !== 'theme' || !window.fetch || !window.FormData || !window.URLSearchParams) return;
    ev.preventDefault();
    d.setAttribute('data-pref', s.value);
    show();
    document.querySelectorAll('.themechoice button[name="theme"]').forEach(function (b) { b.setAttribute('aria-pressed', b.value === s.value ? 'true' : 'false'); });
    var fd = new FormData(f);
    fd.set('theme', s.value);
    fd.set('ajax', '1');
    fetch(f.action, { method: 'POST', body: new URLSearchParams(fd), credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) location.reload(); })
      .catch(function () {});
  });
})();

/* v2.3.94: a form that was just sent cannot be sent again for 2 seconds (double taps on Buy, Sell, Harvest...).
   v2.3.96: it is only counted as "sent" once nothing cancelled the submit. The confirm dialog (site.js) stops its first submit and re-submits on OK,
   which the first version of this guard swallowed (Back up and install did nothing). */
document.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (!f || !f.tagName) return;
  if (f.getAttribute('data-sent') && Date.now() - Number(f.getAttribute('data-sent')) < 2000) { ev.preventDefault(); ev.stopImmediatePropagation(); return; }
  /* the page is swapped in place after a sleep, with a new Sleep button under the same finger: a double tap must not cost a second day */
  var b = ev.submitter;
  if (b && b.name === 'do' && /_sleep$/.test(b.value) && (f.dataset.gvOk || !(f.dataset.confirm || b.dataset.confirm))) {
    if (Date.now() - gvSlept < 2500) { ev.preventDefault(); ev.stopImmediatePropagation(); return; }
    gvSlept = Date.now();
  }
}, true);
var gvSlept = 0;
window.addEventListener('submit', function (ev) {
  var f = ev.target;
  if (!f || !f.tagName || ev.defaultPrevented) return;
  f.setAttribute('data-sent', String(Date.now()));
});

/* Fast taps: a page or a card that comes up under a finger that is still tapping must not take that tap (Walk on, Walk on: a creature steps out and the second tap shoos it).
   Only a different button at the very same spot within half a second is held back; the same button, and another place, always work. */
(function () {
  var K = 'gvtap', last = null, D = document;
  try { last = JSON.parse(sessionStorage.getItem(K)); sessionStorage.removeItem(K); } catch (e) { /* no store: only this page counts */ }
  function hit(ev) { return ev.target && ev.target.closest ? ev.target.closest('a,button,summary,label,input') : null; }
  function words(b) { return b ? b.textContent.replace(/[\d\s]+/g, '') : ''; }   // Water 6, Water 5: the same button
  D.addEventListener('click', function (ev) {
    if (!ev.isTrusted || !ev.detail) return;   // a script or the keyboard
    var b = hit(ev), t = Date.now();
    if (b && last && last.b && b.labels && [].indexOf.call(b.labels, last.b) >= 0) return;   // a tap on a label: the browser taps its box by itself right after
    if (b && b.closest('#pfight, #g5')) { last = null; return; }   // the puzzle table and the garden count their own taps
    if (last && b && b !== last.b && words(b) !== last.w && t - last.t < 500 && Math.abs(ev.clientX - last.x) < 24 && Math.abs(ev.clientY - last.y) < 24) {
      ev.preventDefault(); ev.stopImmediatePropagation(); last.t = t; return;
    }
    last = { b: b, w: words(b), t: t, x: ev.clientX, y: ev.clientY };
  }, true);
  window.addEventListener('pagehide', function () { try { if (last) sessionStorage.setItem(K, JSON.stringify({ w: last.w, t: last.t, x: last.x, y: last.y })); } catch (e) { /* as above */ } });
})();

/* The phone's Back button (MainActivity asks this first): true = something was open on this page and Back put it away; false = Back goes a page back. */
window.gvBack = function () {
  var table = document.querySelector('#pfight.pf-flat'), st = table && window.PFFlat && window.PFFlat.state();
  if (st && st.busy) return true;   // a turn is playing
  var tops = document.querySelectorAll('dialog:modal'), top = tops[tops.length - 1];
  var open = [].filter.call((top || document).querySelectorAll('button[aria-label^="Close"],a[aria-label^="Close"]'), function (x) {
    var r = x.getBoundingClientRect(), on = r.width && document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return on && x.contains(on);
  });
  if (open.length) { open[open.length - 1].click(); return true; }
  if (top && !(table && top.contains(table))) { if (top.dispatchEvent(new Event('cancel', { cancelable: true }))) top.close(); return true; }
  var tray = function () { return !top && document.querySelector('.dockroot [aria-expanded="true"]'); };   // a menu of the rail or the dock; the strip that is pinned open stays
  if (tray()) { document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })); if (!tray()) return true; }
  if (st && st.D && !st.D.over) { table.querySelector('[data-act="menu"]').click(); return true; }   // the fight waits; its menu has the way out
  return false;
};

/* Helpers the small game scripts share (memory, mushroom, worms, marrow, race). Non-deferred, so window.gvFx exists before any of them run. */
window.gvFx = {
  rmq: window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false },
  centre: function (el) { var r = el.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; },
  seenGet: function (key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } },
  seenSet: function (key, v) { try { window.localStorage.setItem(key, v); } catch (e) { /* private mode: replay next time */ } },
  burst: function (x, y, kind, n) {
    if (window.gvFx.rmq.matches) return;
    for (var i = 0; i < n; i++) {
      var p = document.createElement('span');
      p.className = 'dirtbit ' + kind;
      var a = Math.random() * Math.PI * 2, d = 16 + Math.random() * 24;
      p.style.left = x + 'px'; p.style.top = y + 'px';
      p.style.setProperty('--dx', Math.round(Math.cos(a) * d) + 'px');
      p.style.setProperty('--dy', Math.round(Math.sin(a) * d - 14) + 'px');
      p.style.setProperty('--sz', (4 + Math.random() * 4).toFixed(1) + 'px');
      document.body.appendChild(p);
      setTimeout(function (q) { return function () { if (q.parentNode) q.parentNode.removeChild(q); }; }(p), 800);
    }
  },
  petals: function () {
    if (window.gvFx.rmq.matches) return;
    for (var i = 0; i < 34; i++) {
      var p = document.createElement('span');
      p.className = 'petal p' + (i % 4);
      p.style.setProperty('--x', Math.round(Math.random() * 100) + 'vw');
      p.style.setProperty('--dx', Math.round(Math.random() * 120 - 60) + 'px');
      p.style.setProperty('--r', Math.round(240 + Math.random() * 420) + 'deg');
      p.style.setProperty('--t', (2.2 + Math.random() * 1.6).toFixed(2) + 's');
      p.style.setProperty('--dl', (Math.random() * 0.7).toFixed(2) + 's');
      document.body.appendChild(p);
      setTimeout(function (q) { return function () { if (q.parentNode) q.parentNode.removeChild(q); }; }(p), 4600);
    }
  }
};
/* The soft fade between pages (style.css @view-transition): when the browser gives one up (the window changed size on the way, a phone was turned), the
   transition's promise rejects. Nothing is wrong (the page shows without the fade), so the rejection is taken here instead of counting as a script error. */
['pageswap', 'pagereveal'].forEach(function (n) {
  window.addEventListener(n, function (ev) {
    var t = ev.viewTransition;
    if (t) [t.ready, t.finished].forEach(function (p) { if (p && p.catch) p.catch(function () {}); });
  });
});

/* Rework: the level-up card lets taps through to the page under it. The first tap beside its button puts the card away, so the next tap cannot land on "Spend them" by mistake. */
document.addEventListener('pointerdown', function (ev) {
  var card = document.querySelector('.lvlup');
  if (card && performance.now() > 900 && !(ev.target.closest && ev.target.closest('.lvlup-go'))) card.remove();
}, true);
