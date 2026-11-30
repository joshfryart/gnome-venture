/* 2.9.89: the status sheet in portrait (and any window where the dock is not drawn). assets/dock.js loads this on the first tap on the header's pill row
   (clock, energy, petals); it opens the landscape popover's four tabs (Creature in a fight, Now, Pots/boosts/tasks, More) as a bottom sheet, built by the
   same functions (window.gvDockSheet). It never draws the dock. Now and Pots come fresh from dockstate.php?pop=1 (with Wren's row); a skeleton shows until
   they arrive (the page's own copy is used if the call fails). Escape, a tap outside or the X close it; the focus goes back to the pill that opened it. */
(function () {
  'use strict';
  var API = window.gvDockSheet;
  if (!API || window.gvPSheet) return;
  var wrap = null, sheet = null, from = null, tab = 'now', key = '', fresh = false, busy = false, waitT = 0;
  var SKEL = '<div class="dk-skel" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div><p class="dk-vh" role="status">Loading…</p>';

  function isOpen() { return !!(wrap && !wrap.hidden); }
  function build() {
    if (wrap && wrap.isConnected) return;
    wrap = document.createElement('div'); wrap.className = 'dockroot dk-pwrap'; wrap.id = 'dockpsheet'; wrap.hidden = true;
    var scrim = document.createElement('div'); scrim.className = 'dk-pscrim'; scrim.setAttribute('data-popx', '');
    sheet = document.createElement('div'); sheet.className = 'dk-sheet'; sheet.setAttribute('role', 'dialog'); sheet.setAttribute('aria-label', 'Status'); sheet.setAttribute('aria-modal', 'true');
    wrap.appendChild(scrim); wrap.appendChild(sheet); document.body.appendChild(wrap);
    wrap.addEventListener('click', function (e) {
      var pt = e.target.closest('[data-poptab]');
      if (pt) { show(pt.getAttribute('data-poptab'), true); return; }
      if (e.target.closest('[data-popx]')) close();
    });
    wrap.addEventListener('keydown', function (e) {
      var t = e.target.closest && e.target.closest('.dk-stab[role="tab"]'), tabs, i, n;
      if (e.key === 'Tab') { trap(e); return; }
      if (!t) return;
      tabs = API.tabs(); n = tabs.length; i = tabs.indexOf(tab);
      if (e.key === 'ArrowRight') i = (i + 1) % n; else if (e.key === 'ArrowLeft') i = (i + n - 1) % n; else if (e.key === 'Home') i = 0; else if (e.key === 'End') i = n - 1; else return;
      e.preventDefault(); show(tabs[i], true);
    });
  }
  function trap(e) {   // the sheet is modal: Tab goes round inside it
    var f = [].filter.call(sheet.querySelectorAll('a[href], button:not([disabled]), [tabindex="0"]'), function (x) { return x.offsetParent !== null; });
    if (!f.length) return;
    var a = f[0], z = f[f.length - 1];
    if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
    else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
  }
  function needsData(t) { return t === 'now' || t === 'rail'; }
  function show(t, focusTab) {
    var tabs = API.tabs();
    if (!tabs.length) { close(); return; }
    tab = tabs.indexOf(t) >= 0 ? t : 'now';
    var html = API.html(tab), skel = !fresh && needsData(tab), k = html + (skel ? '#skel' : '');
    if (k === key && isOpen()) return;   // nothing changed: keep the scroll and the focus
    var b0 = sheet.querySelector('.dk-sbody'), keepTop = b0 && b0.getAttribute('aria-labelledby') === 'dkst-' + tab ? b0.scrollTop : 0, ft = sheet.contains(document.activeElement) && document.activeElement.getAttribute('data-poptab');
    sheet.innerHTML = html; key = k;
    var b1 = sheet.querySelector('.dk-sbody');
    if (b1) { if (skel) { b1.innerHTML = SKEL; b1.setAttribute('aria-busy', 'true'); } else if (keepTop) b1.scrollTop = keepTop; }
    if (focusTab || ft) { var tb = sheet.querySelector('.dk-stab[aria-selected="true"]'); if (tb) try { tb.focus({ preventScroll: true }); } catch (x) {} }
  }
  function ask() {   // fresh numbers each time the sheet opens; a failure (or 8 s without an answer) falls back to the page's own copy
    if (busy) return;
    var u = API.url();
    if (!u || !window.fetch) { fresh = true; return; }
    busy = true; clearTimeout(waitT);
    waitT = setTimeout(function () { if (!fresh) { fresh = true; if (isOpen()) show(tab); } }, 8000);
    fetch(u, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
      busy = false; clearTimeout(waitT); if (j) API.take(j); fresh = true; if (isOpen()) show(tab);
    }).catch(function () { busy = false; clearTimeout(waitT); fresh = true; if (isOpen()) show(tab); });
  }
  function open(pill) {
    if (!API.on()) return;
    build();
    from = pill || null;
    var was = isOpen();
    wrap.hidden = false;
    show(was ? tab : 'now', true);
    if (!was) { sheet.classList.remove('dk-rise'); void sheet.offsetWidth; sheet.classList.add('dk-rise'); ask(); }
  }
  function close() {
    if (!isOpen()) return;
    var had = wrap.contains(document.activeElement) || document.activeElement === document.body;
    wrap.hidden = true; sheet.innerHTML = ''; key = '';
    if (had) {
      var to = from && from.isConnected && from.offsetParent !== null ? from : document.querySelector('.userbar .hdr-pill');
      if (to) try { to.focus({ preventScroll: true }); } catch (x) {}
    }
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && isOpen()) { e.preventDefault(); close(); } });
  document.addEventListener('gv:swapped', function () { fresh = false; if (isOpen()) close(); });   // a link in the sheet loaded a page in place
  function check() { if (isOpen() && !API.on()) close(); }   // turned to landscape: the dock's own popover takes over
  window.addEventListener('resize', check);
  window.addEventListener('orientationchange', check);

  window.gvPSheet = { open: open, close: close, isOpen: isOpen };
  var want = window.gvPSheetWant; window.gvPSheetWant = null;
  if (want) open(want);
})();
