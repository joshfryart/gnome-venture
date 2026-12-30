/* Graphical navigation: the picture pages (includes/hub_scene.php). A tap on a hotspot opens its card as a <dialog>; without this script
   the hotspot is still a link (?o=<id>) and the card shows under the picture. Hover or focus on a hotspot lights its legend chip and back.
   Esc, the X and a tap outside close the card; focus goes back to the hotspot. No inline styles or scripts (CSP), no body scroll lock. */
(function () {
  'use strict';
  var back = null;
  function plain(ev) { return !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && ev.button === 0; }
  document.addEventListener('click', function (ev) {
    var t = ev.target;
    if (!t.closest) return;
    var hs = t.closest('[data-pop]');
    if (hs && hs.closest('.hubscene, .gnavtools, .trailui, .tmgrid, .wscroll') && plain(ev)) {
      var d = document.getElementById(hs.getAttribute('data-pop'));
      if (d && d.classList.contains('sginline') && sgWide()) {   /* 2.8.99: on a computer the Sights panel opens in the page, under the Trail buttons, not as a pop-up */
        ev.preventDefault();
        document.querySelectorAll('dialog.hubpop[open]').forEach(function (o) { if (o !== d) { if (o.close) o.close(); else o.removeAttribute('open'); } });
        if (d.open && d.matches && d.matches(':modal')) d.close();
        if (!d.open) { if (d.show) d.show(); else d.setAttribute('open', ''); }
        back = hs; lazyLoad(d);
        try { d.scrollIntoView({ block: 'nearest' }); } catch (e) {}
        return;
      }
      if (d && window.gvOpenDlg) {
        ev.preventDefault();
        document.querySelectorAll('dialog.hubpop[open]').forEach(function (o) { if (o !== d) { if (o.close) o.close(); else o.removeAttribute('open'); } });   // one card at a time
        if (d.hasAttribute('open') && !d.matches(':modal')) d.removeAttribute('open');   // a no-JS card shown inline: reopen it as a real modal
        document.querySelectorAll('.hubscene .on').forEach(function (o) { o.classList.remove('on'); });
        hs.classList.add('on');   // tapped state: gold brackets + lit tag (chrome pictures)
        back = hs; gvOpenDlg(d); lazyLoad(d);
        if (ev.detail > 0) { d.tabIndex = -1; try { d.focus({ preventScroll: true }); } catch (e) {} }   // opened by a tap or click: focus the box, so the ✕ does not wear a keyboard focus frame that looks like a second button
      }
      return;
    }
    var dlg = t.closest('dialog.hubpop');
    if (!dlg) return;
    if (t.closest('[data-pop-close]')) { ev.preventDefault(); gvCloseDlg(dlg); return; }
    if (t === dlg) gvCloseDlg(dlg);   // the dimmed area around the box
  });
  function link(ev, on) {
    var t = ev.target;
    if (!t.closest) return;
    var a = t.closest('a.hs, a.hubchip');
    if (!a) return;
    var id = a.classList.contains('hs') ? a.id : a.getAttribute('data-for');
    var other = a.classList.contains('hs') ? document.querySelector('a.hubchip[data-for="' + id + '"]') : document.getElementById(id);
    if (other && other.classList) other.classList.toggle('lit', on);
  }
  document.addEventListener('mouseover', function (ev) { link(ev, true); });
  document.addEventListener('mouseout', function (ev) { link(ev, false); });
  document.addEventListener('focusin', function (ev) { link(ev, true); });
  document.addEventListener('focusout', function (ev) { link(ev, false); });
  document.addEventListener('close', function (ev) {   // 'close' does not bubble: capture phase
    if (ev.target.classList && ev.target.classList.contains('hubpop') && back) { back.classList.remove('on'); try { back.focus(); } catch (e) {} back = null; }
  }, true);
  /* The rework's road fills the screen (.tr5): there the panel is always a pop-up, sideways too, or it would lie unseen under the picture. */
  /* 2.8.99 Sights v2: the Sights panel and the result card arrive open in the page (?sg=1, after a use). On a computer they stay there, under the Trail buttons;
     on a phone they become a real pop-up (modal), after the gnome's walk has played. Without this script they still show, as before. */
  function sgWide() { return !document.querySelector('.tr5-acts, .tr5-main') && !!(window.matchMedia && window.matchMedia('(min-width: 721px)').matches); }
  function sgPromote() {
    if (sgWide()) return;
    if (document.querySelector('.tilemap.tmplay, .tilemap[data-walk]:not([data-played])')) return;   /* the walk is playing: gv:walked comes back here */
    var d = document.querySelector('dialog.sgpromote[open]');
    if (!d || !d.showModal || d.matches(':modal') || document.querySelector('dialog:modal')) return;
    /* "Picnic, walk there" was tapped and the gnome is there now: a thing with nothing to choose (the button named its energy) is done at once, not asked twice */
    var f = d.querySelectorAll('form.sgv2do'), one = f.length === 1 && f[0].querySelectorAll('button').length === 1 && f[0].querySelector('[name="do"][value="sight"]');
    if (one && /[?&]then=1/.test(location.search) && !f[0].getAttribute('data-went') && f[0].requestSubmit) {
      f[0].setAttribute('data-went', '1'); try { history.replaceState(history.state, '', location.pathname); } catch (e) {} d.removeAttribute('open'); f[0].requestSubmit(); return;
    }
    try { d.removeAttribute('open'); d.showModal(); d.tabIndex = -1; d.focus({ preventScroll: true }); } catch (e) { d.setAttribute('open', ''); }
  }
  document.addEventListener('DOMContentLoaded', sgPromote);
  /* the rework's Here page: a card that arrives open (here.php?o=...) would lie half under the card beside the picture, so it opens as a real pop-up */
  /* The same for the pages whose picture fills the screen: the road (.tr5) and off the path (.wscroll). A box that arrives open there (adventure.php?g=1, or right
     after a gather) would lie under the map, seen but not to be tapped. */
  function popPromote() {
    var d = document.querySelector('.heremend dialog.hubpop[open]');
    if (!d && document.querySelector('.tr5, .wscroll')) d = document.querySelector('dialog.hubpop[open]:not(.trailpop):not(.sgpromote)');
    if (d && d.showModal && !d.matches(':modal') && !document.querySelector('dialog:modal')) { d.removeAttribute('open'); d.showModal(); d.tabIndex = -1; try { d.focus({ preventScroll: true }); } catch (e) {} lazyLoad(d); }
  }
  document.addEventListener('DOMContentLoaded', popPromote);
  document.addEventListener('gv:swapped', popPromote);
  document.addEventListener('gv:swapped', sgPromote);
  document.addEventListener('gv:walked', sgPromote);
  /* The encounter on a Trail walk is a popover that cannot be dismissed until it is settled: open it as a real modal on load and after an in-place page swap. */
  function trailPops() {
    document.querySelectorAll('dialog.trailpop').forEach(function (d) {
      if (d.getAttribute('data-up')) return;
      d.setAttribute('data-up', '1');
      d.addEventListener('cancel', function (ev) { ev.preventDefault(); });   // Esc does nothing
      /* 2.6.96: Chrome closes a modal anyway on a second Esc (or Android back) with no tap in between, cancel or not. A puzzle fight in it would vanish (the map, no way back but a reload): show it again. */
      d.addEventListener('close', function () {
        if (!d.isConnected || !d.querySelector('#pfight, #pfv-pre')) return;
        setTimeout(function () { if (d.isConnected && !d.open && d.showModal) { try { d.showModal(); d.focus({ preventScroll: true }); } catch (e) {} } }, 0);
      });
      if (d.showModal && !d.matches(':modal')) { try { d.removeAttribute('open'); d.showModal(); } catch (e) {} }
      d.setAttribute('tabindex', '-1'); try { d.focus({ preventScroll: true }); } catch (e) {}   // no stray focus ring on the first fold
    });
  }
  // the Trail map is the page: centre it on screen after a load or an in-place swap
  function centreMap() {
    var t = document.querySelector('.trailstrip');
    if (!t || !document.querySelector('.tmwrap')) return;
    var r = t.getBoundingClientRect(), m = document.querySelector('.tmwrap').getBoundingClientRect();
    if (r.top < 0 || r.top > 120 || m.bottom > window.innerHeight - 70) t.scrollIntoView({ block: 'start' });   // strip + map in view (scroll-margin-top clears the header)
  }
  document.addEventListener('DOMContentLoaded', centreMap);
  document.addEventListener('gv:swapped', centreMap);
  window.addEventListener('load', function () { centreMap(); setTimeout(centreMap, 250); });
  document.addEventListener('DOMContentLoaded', trailPops);
  document.addEventListener('gv:swapped', trailPops);
  trailPops();

  /* A villager's popover: the villager panel (chat, gift picker, trade) loads into the card when it opens; its forms post in place (same JSON as villagers.php). */
  function ask(url, init) {
    return fetch(url, init).then(function (r) { return r.json(); }).catch(function () { return { ok: false, msg: 'Could not reach the server. Check your connection and try again.', html: '' }; });
  }
  function gvToastsFrom(res) {   // v2.6.01: other messages the action queued (items found, level-ups, prizes) show as toasts
    if (!res || !res.toasts || !res.toasts.length || !window.gvShowToasts) return;
    gvShowToasts(res.toasts.map(function (t) { var d = document.createElement('div'); d.className = 'flash ' + (t.type === 'err' ? 'err' : 'ok'); d.textContent = t.msg; return d; }));
  }
  function fill(box, res) {
    box.innerHTML = res.html || '';
    gvToastsFrom(res);
    if (!res.html) { var p = document.createElement('p'); p.className = 'vmsg err'; p.textContent = res.msg || 'Could not load.'; box.appendChild(p); }
  }
  /* A shop's popover: the shop page (counter, Buy / Sell, volunteer) is fetched and its main is shown in the card; its links and forms stay in place. */
  function pageFill(box, html, url) {
    var doc = new DOMParser().parseFromString(html, 'text/html'), m = doc.querySelector('main#main');
    if (!m) { box.innerHTML = '<p class="vmsg err">Could not load.</p>'; return; }
    m.querySelectorAll('.crumbs, header.ph, h1, script, .newpages').forEach(function (n) { n.remove(); });
    box.setAttribute('data-cur', url);
    box.innerHTML = m.innerHTML;
    if (box.hasAttribute('data-list') || box._list) {
      var p = document.createElement('p'); p.className = 'vmore';
      p.innerHTML = '<a href="#" data-shback>\u2039 All shops</a>';
      box.insertBefore(p, box.firstChild);
    }
  }
  function loadPage(box, url, init) {
    init = init || { credentials: 'same-origin' }; init.headers = { 'X-GV-Shop': '1' };   // led to another page, its messages wait for the real visit (fetched_from_away)
    fetch(url, init).then(function (r) {
      if (!/\/shop\.php/.test(r.url)) { window.location.href = r.url; return null; }
      return r.text().then(function (t) { pageFill(box, t, r.url); });
    }).catch(function () { box.innerHTML = '<p class="vmsg err">Could not reach the server. Check your connection and try again.</p>'; });
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest ? ev.target.closest('.shpage a[href], .shpage a[data-shback]') : null;
    if (!a || ev.button !== 0 || ev.ctrlKey || ev.metaKey) return;
    var box = a.closest('.shpage');
    if (a.hasAttribute('data-shback')) { ev.preventDefault(); ev.stopPropagation(); if (box._list != null) { box.innerHTML = box._list; box._list = null; } return; }
    if (!/\/shop\.php(\?|$)/.test(a.getAttribute('href'))) return;   // other links leave the card as normal
    ev.preventDefault(); ev.stopPropagation();
    if (box.hasAttribute('data-list') && box._list == null) box._list = box.innerHTML;
    loadPage(box, a.href);
  }, true);
  function lazyLoad(d) {
    var pg = d && d.querySelector ? d.querySelector('.vlazy[data-page]') : null;
    if (pg && !pg.getAttribute('data-ready')) { pg.setAttribute('data-ready', '1'); loadPage(pg, pg.getAttribute('data-page')); return; }
    var box = d && d.querySelector ? d.querySelector('.vlazy[data-get]') : null;
    if (!box || box.getAttribute('data-ready')) return;
    box.setAttribute('data-ready', '1');
    ask(box.getAttribute('data-get'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (res) { fill(box, res); });
  }
  document.addEventListener('submit', function (ev) {
    var sf = ev.target.closest ? ev.target.closest('.shpage form') : null;
    if (sf) {
      ev.preventDefault(); ev.stopPropagation();
      var sb = sf.closest('.shpage'), sbtn = sf.querySelector('button'); if (sbtn) sbtn.disabled = true;
      var fd2 = new FormData(sf);
      loadPage(sb, sf.getAttribute('action') || sb.getAttribute('data-cur') || window.location.href, { method: 'POST', body: fd2, credentials: 'same-origin' });
      return;
    }
    var f = ev.target.closest ? ev.target.closest('.vlazy [data-vform], .vlazy [data-sform]') : null;
    if (!f) return;
    ev.preventDefault(); ev.stopPropagation();   // capture phase, after the seed/food picker handler: nothing else swaps the page
    var box = f.closest('.vlazy');
    var fd = new FormData(f); fd.set('csrf', box.getAttribute('data-csrf'));
    var sub = ev.submitter; if (sub && sub.name && !fd.has(sub.name)) fd.append(sub.name, sub.value);   // the button that was pressed (an answer, a pick, a power) goes with the form
    f.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
    ask(f.hasAttribute('data-sform') ? f.getAttribute('action') : box.getAttribute('data-url'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (res) {
      fill(box, res);
      if (res && window.gvActFx) { var rfx = res.fx || ((res.toasts || []).filter(function (t) { return t && t.fx; })[0] || {}).fx; if (rfx) window.gvActFx(rfx, box.querySelector('.vmsg') || box); }   // 2.9.90: the act effect (assets/actfx.js), after the result is on screen
      if (res && res.sart && window.gvSartTake) window.gvSartTake(res.sart);   // 2.9.81: the stop-state card follows (a Rest stop card action)
      xdoSync();   // 2.9.89: what was done may change the place's list of things to do (the dock's Do here strip)
      var qz = box.querySelector('.quizbox') || (fd.get('do') === 'answer' ? box.querySelector('.vmsg') : null);   // 2.8.59: the Library's question (or its answer) comes back at the top of the card: bring it into view
      if (qz && qz.scrollIntoView) qz.scrollIntoView({ block: 'nearest' });
    });
  }, true);
  /* 2.9.89: the hidden "Do here" cards (includes/here_view.php here_extra_do, in a .hxdo box) are fetched again after an activity done in place (here.php?xdo=1)
     and swapped in: new ones appear, ones the stop no longer offers go, done ones are marked. The card that is open stays where it is (moving an open modal
     would close it); only its data-* marks are brought up to date. The dock redraws from them (its observer on main). */
  var xdoT = 0, xdoN = 0;
  function xdoSync() {
    var w = document.querySelector('main .hxdo[data-xdo]');
    if (!w || !window.fetch) return;
    clearTimeout(xdoT);
    xdoT = setTimeout(function () {
      var n = ++xdoN;
      fetch(w.getAttribute('data-xdo'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (html) {
        if (n !== xdoN || !html || !w.isConnected) return;
        var t = document.createElement('template'); t.innerHTML = html.trim();
        var nw = t.content.querySelector('.hxdo'); if (!nw) return;
        var open = w.querySelector('dialog[open]'), before = !!open;
        [].slice.call(w.children).forEach(function (d) { if (d !== open) w.removeChild(d); });
        [].slice.call(nw.children).forEach(function (d) {
          if (open && d.id === open.id) {
            ['data-done', 'data-energy', 'data-xname', 'data-xicon', 'data-late', 'data-why'].forEach(function (a) { if (d.hasAttribute(a)) open.setAttribute(a, d.getAttribute(a)); else open.removeAttribute(a); });
            before = false; return;
          }
          if (open && before) w.insertBefore(d, open); else w.appendChild(d);
        });
        document.dispatchEvent(new Event('gv:xdo'));
      }).catch(function () {});
    }, 250);
  }
  window.gvXdoSync = xdoSync;
  /* stop jobs: "Open the job" on a card (the stop-state card, the Rest stop popover: includes/local.php local_job_line_html) opens the repair job's card when
     this page holds one (a Do front of the picture, or the dock's hidden card); else the link goes to the stop page's panel. */
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest ? ev.target.closest('a[data-jobopen]') : null;
    if (!a || ev.defaultPrevented || ev.button || ev.metaKey || ev.ctrlKey) return;
    var jb = document.querySelector('main dialog .jobblock'), dlg = jb ? jb.closest('dialog') : null;
    if (!dlg) return;
    ev.preventDefault(); ev.stopPropagation();
    document.querySelectorAll('dialog.hubpop[open]').forEach(function (o) { if (o !== dlg && o.close) o.close(); });
    if (window.gvOpenDlg) window.gvOpenDlg(dlg); else if (dlg.showModal && !dlg.open) dlg.showModal();
  }, true);
  /* v2.5.67: a Do here / Stall popover posts in place: the activity comes back with what happened at the top (instead of the page reloading and the result landing
     in a banner behind the popover). Without script the form posts as before and the result is flashed. */
  document.addEventListener('submit', function (ev) {
    var f = ev.target.closest ? ev.target.closest('.doblock form, .stallrow form') : null;
    if (!f || ev.defaultPrevented) return;
    var box = f.closest('.doblock, .stallrow');
    if (!box || !box.getAttribute('data-post') || !window.fetch) return;
    ev.preventDefault(); ev.stopPropagation();
    var fd = new FormData(f); fd.set('card', 'do');
    var sub = ev.submitter; if (sub && sub.name && !fd.has(sub.name)) fd.append(sub.name, sub.value);
    f.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
    ask(box.getAttribute('data-post'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (res) {
      if (res.html) {
        box.innerHTML = res.html; var r = box.querySelector('.doresult'); if (r && r.scrollIntoView) r.scrollIntoView({ block: 'nearest' });
        if (res.fx && window.gvActFx) window.gvActFx(res.fx, r || box);   // 2.9.90: the act effect (assets/actfx.js) by the result line, which is already shown
        if (res.job) {   /* stop jobs: the repair job's card came back (a hand-over or a day of work): the stop page's panel head and bars follow, and a card on the picture loses "done" when a new stage opened */
          var jp = box.closest('.jobpanel'), jd = box.closest('dialog');
          if (jp) jp.setAttribute('data-job', res.job.state);
          var jb = document.querySelector('main .jobbars'); if (jb && typeof res.bars === 'string') jb.innerHTML = res.bars;
          if (jd && !box.querySelector('.dodone')) jd.removeAttribute('data-done');
        }
        var dlg = box.closest('dialog');   /* 2.8.64: done today (each activity once a game day): its spot dims and the dock's Do here strip shows it as done */
        if (dlg && box.querySelector('.dodone')) {
          dlg.setAttribute('data-done', '1');
          var hid = (dlg.id || '').replace(/^hubpop-/, '');
          var hs = hid ? document.getElementById('hs-' + hid) : null, chip = hid ? document.querySelector('a.hubchip[data-for="hs-' + hid + '"]') : null;
          if (hs) hs.classList.add('dim', 'is-done');
          if (chip) { chip.classList.add('is-done'); var cc = chip.querySelector('.hubchip-c'); if (cc) cc.textContent = 'Done'; }
        }
      }
      else { fill(box, res); }
      gvToastsFrom(res);
      xdoSync();   // 2.9.89: the other hidden cards follow (an act that answered a meter moves the stop's list on): the dock's Do here strip is current without a reload
      if (res && res.sart && window.gvSartTake) window.gvSartTake(res.sart);   // 2.9.81: the stop-state card's bars follow what the activity did
      if (res.perks) {   // the Perks card follows what the activity did to the meters (keeps the meter tab you were on)
        var pk = document.querySelector('#hubpop-perks .hubcard');
        if (pk) {
          var on = pk.querySelector('.pkr:checked'), onId = on ? on.id : '';
          pk.innerHTML = res.perks;
          var back2 = onId ? pk.querySelector('#' + onId) : null; if (back2) back2.checked = true;
        }
      }
      var h = res.hdr;   // the header's energy and coin pills follow what the activity cost or paid
      if (h) {
        var en = document.querySelector('.hdr-energy'), co = document.querySelector('.hdr-coins');
        var setTxt = function (el, t) { var n = el.lastChild; if (n && n.nodeType === 3) n.nodeValue = ' ' + t; else el.appendChild(document.createTextNode(' ' + t)); };   /* keep the icon the server drew; swap only the number */
        if (en) { setTxt(en, h.energy + '/' + h.max); en.setAttribute('aria-label', 'Energy ' + h.energy + ' of ' + h.max); en.setAttribute('title', h.title); en.classList.toggle('empty', h.energy <= 0); }
        if (co) { setTxt(co, h.coins_text); co.setAttribute('aria-label', h.coins_label); }
        var st = document.querySelector('.st.energy');   /* the status strip's energy chip: bar, number, regen note */
        if (st) {
          var pg = st.querySelector('progress'), nb = st.querySelector('b'), sm = st.querySelector('small');
          if (pg) { pg.max = h.max; pg.value = h.energy; }
          if (nb) nb.textContent = h.energy;
          if (nb && nb.nextSibling && nb.nextSibling.nodeType === 3) nb.nextSibling.nodeValue = '/' + h.max + ' ';
          if (sm) sm.textContent = h.next || '';
          st.setAttribute('title', 'Energy' + (h.title ? ': ' + h.title : ''));
        }
      }
    });
  }, true);
  /* "Villagers" on a picture: light up the villagers standing under it (and bring them into view) instead of leaving the page. No one drawn: the link works as normal. */
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest ? ev.target.closest('[data-hl="street"]') : null;
    if (!a || ev.button !== 0 || ev.ctrlKey || ev.metaKey) return;
    var sc = a.closest('.hubscene'), st = sc && sc.querySelector('.hubstreet');
    if (!st || !st.children.length) return;
    ev.preventDefault(); ev.stopPropagation();
    var d = a.closest('dialog'); if (d && window.gvCloseDlg) gvCloseDlg(d);
    st.scrollIntoView({ block: 'center', behavior: 'smooth' });
    st.classList.remove('hlall'); void st.offsetWidth; st.classList.add('hlall');
    setTimeout(function () { st.classList.remove('hlall'); }, 2600);
  }, true);
  /* a face in a place card opens that villager's popover when they are standing in the street line, else their page */
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest ? ev.target.closest('a.sface[data-nid]') : null;
    if (!a || !(ev.button === 0) || ev.ctrlKey || ev.metaKey) return;
    var link = document.getElementById('sp-n' + a.getAttribute('data-nid'));
    if (link && link.click) { ev.preventDefault(); var dlg = a.closest('dialog.hubpop'); if (dlg && window.gvCloseDlg) gvCloseDlg(dlg); link.click(); }
  });
  document.addEventListener('DOMContentLoaded', function () { document.querySelectorAll('dialog.hubpop[open]').forEach(lazyLoad); });
  window.gvHubLazy = lazyLoad;   // 2.9.89: the dock's Do here strip opens a hidden card (a town place) without a tap on the picture: its content loads the same way

  /* Routes card: a pin on the little map picks that route's row (opens it, closes the others); the first row starts open */
  document.addEventListener('click', function (ev) {
    var pin = ev.target.closest ? ev.target.closest('a.rmpin[data-route]') : null;
    if (!pin) return;
    ev.preventDefault();
    var card = pin.closest('.hubcard');
    var row = card && card.querySelector('#hroute-' + pin.getAttribute('data-route'));
    if (!row) return;
    card.querySelectorAll('details.hroute[open]').forEach(function (d) { if (d !== row) d.removeAttribute('open'); });
    row.setAttribute('open', '');
    card.querySelectorAll('a.rmpin.sel').forEach(function (a) { a.classList.remove('sel'); });
    pin.classList.add('sel');
    if (row.scrollIntoView) row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });
  document.addEventListener('toggle', function (ev) {   // opening a row by hand moves the ring to its pin
    var d = ev.target;
    if (!d.classList || !d.classList.contains('hroute') || !d.open) return;
    var card = d.closest('.hubcard'); if (!card) return;
    var id = (d.id || '').replace('hroute-', '');
    card.querySelectorAll('a.rmpin').forEach(function (a) { a.classList.toggle('sel', a.getAttribute('data-route') === id); });
  }, true);
})();

/* 2.9.81 the stop-state card under the Here picture (includes/stop_art.php, stop_art_card_html): its bars "load" as the gnome works. Each fill
   ([data-sfill] = "<stop id>:<bar>", data-v of data-m) is set to its value and, when the value differs from the last one seen at this stop
   (sessionStorage, else this page's memory), it starts there and slides to the new one (the CSS transition, off under prefers-reduced-motion).
   Runs on load, after an in-place page swap (gv:swapped) and when a background reply brings a fresh card (window.gvSartTake: the Do here
   popover's town.php reply, and the dock's dockstate.php refresh after any background post). */
(function () {
  'use strict';
  var mem = {};
  function read(k) { try { var v = sessionStorage.getItem('gvSart:' + k); if (v !== null) return parseInt(v, 10); } catch (e) {} return mem.hasOwnProperty(k) ? mem[k] : null; }
  function keep(k, v) { mem[k] = v; try { sessionStorage.setItem('gvSart:' + k, String(v)); } catch (e) {} }
  function pct(v, m) { return m > 0 ? Math.max(0, Math.min(100, 100 * v / m)) : 0; }
  function bars(root) {
    (root || document).querySelectorAll('.sartcard [data-sfill]').forEach(function (el) {
      var k = el.getAttribute('data-sfill'), v = parseInt(el.getAttribute('data-v'), 10) || 0, m = parseInt(el.getAttribute('data-m'), 10) || 0;
      var was = read(k), to = pct(v, m) + '%';
      if (was === null) was = 0;   // first time at this stop: it fills from empty
      if (was !== v && !el.hasAttribute('data-sdone')) {
        el.style.transition = 'none'; el.style.width = pct(was, m) + '%';
        void el.offsetWidth;
        el.style.transition = '';
        if (/:main$/.test(k) && v > was && read(k) !== null) {   // a rise seen at this stop: "+10" by the number for a moment
          var num = el.closest('.sartcard').querySelector('.sartc-num');
          if (num && !num.querySelector('.sartc-gain')) { var g = document.createElement('span'); g.className = 'sartc-gain'; g.textContent = '+' + (v - was); num.appendChild(g); }
        }
      }
      el.style.width = to;
      el.setAttribute('data-sdone', '1');
      keep(k, v);
    });
  }
  window.gvSartBars = bars;
  window.gvSartTake = function (html) {
    if (!html || typeof html !== 'string') return;
    var t = document.createElement('template'); t.innerHTML = html.trim();
    var nc = t.content.querySelector('.sartcard'); if (!nc) return;
    var oc = document.querySelector('.sartcard[data-sart-lid="' + nc.getAttribute('data-sart-lid') + '"]');
    if (!oc) return;
    oc.parentNode.replaceChild(nc, oc);   // unchanged numbers: the fills stay where they are (the last value seen is the same)
    bars(nc.parentNode);
  };
  document.addEventListener('DOMContentLoaded', function () { bars(); });
  document.addEventListener('gv:swapped', function () { bars(); });
})();
