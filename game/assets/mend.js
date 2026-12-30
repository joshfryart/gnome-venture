/* Here and mending (includes/mend_view.php, assets/mend.css): opens the mend sheet, posts its buttons in place and, when a step is done, plays the
   moment: the old picture, the work, light from the door outwards, the new picture, what the folk say, what it brought. Without this script the
   sheet's forms post the ordinary way. */
(function () {
  'use strict';
  var sheet = document.getElementById('mendsheet');
  var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var busy = false;

  /* ---- the sheet ---- */
  function openSheet() {
    if (!sheet || !sheet.showModal) return false;
    if (sheet.open && !sheet.matches(':modal')) sheet.removeAttribute('open');
    if (!sheet.open) { sheet.tabIndex = -1; sheet.showModal(); sheet.focus({ preventScroll: true }); }   // no frame round the X after a tap
    return true;
  }
  function tab(key) {
    sheet.querySelectorAll('[data-mtab]').forEach(function (b) { b.setAttribute('aria-selected', b.dataset.mtab === key ? 'true' : 'false'); });
    sheet.querySelectorAll('[data-mstep]').forEach(function (s) { s.hidden = s.dataset.mstep !== key; });
  }
  function curTab() { var b = sheet.querySelector('[data-mtab][aria-selected="true"]'); return b ? b.dataset.mtab : ''; }
  function say(msg, ok) {
    if (!msg) return;
    var body = sheet.querySelector('.ms-step:not([hidden]) .ms-body') || sheet.querySelector('.ms-body');
    if (!body) return;
    var old = sheet.querySelector('.ms-msg'); if (old) old.remove();
    var p = document.createElement('p'); p.className = 'ms-msg' + (ok ? '' : ' err'); p.setAttribute('role', 'status'); p.textContent = msg;
    body.prepend(p); body.scrollTop = 0;
  }
  function openWay(id) {   // a card of the picture, by its own button, so hubscene.js does it all
    var b = document.querySelector('.hubscene [data-pop="' + id + '"]');
    if (!b || !document.getElementById(id)) return false;
    b.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    return true;
  }

  document.addEventListener('click', function (ev) {
    if (!ev.target.closest || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button) return;
    var a = ev.target.closest('a[href]');
    if (a && !a.hasAttribute('data-pop') && /here\.php\?mend=1$/.test(a.getAttribute('href') || '') && sheet && !sheet.hasAttribute('data-away')) { if (openSheet()) ev.preventDefault(); return; }
    if (a && a.closest('.mcard') && a.hasAttribute('data-pop')) { if (openWay(a.getAttribute('data-pop'))) ev.preventDefault(); return; }
    if (!sheet || !sheet.contains(ev.target)) return;
    if (a && a.hasAttribute('data-mend-routes')) { sheet.close(); if (openWay('hubpop-routes')) ev.preventDefault(); return; }
    if (ev.target.closest('[data-mend-close]')) { sheet.close(); return; }
    var t = ev.target.closest('[data-mtab]'); if (t) tab(t.dataset.mtab);
  });

  if (sheet) {
    if (sheet.hasAttribute('data-auto')) openSheet();
    sheet.addEventListener('submit', function (ev) {
      if (!ev.target.classList.contains('msform')) return;   // the road ("On to ...") is a page of its own
      ev.preventDefault();
      if (busy) return;
      var data = new FormData(ev.target);
      if (ev.submitter && ev.submitter.name) data.append(ev.submitter.name, ev.submitter.value);
      busy = true; sheet.setAttribute('aria-busy', 'true');
      fetch(ev.target.action, { method: 'POST', body: data, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
        .then(function (r) { if (!r.ok) throw new Error('no'); return r.json(); })
        .then(function (r) {
          if (r.step) { moment(r); return; }
          if (r.go) { location.assign(r.go); return; }   // a fight or a puzzle first
          var was = curTab();
          sheet.innerHTML = r.html;
          if (was && sheet.querySelector('[data-mtab="' + was + '"]')) tab(was);
          if (!r.ok || data.get('mend_act') !== 'jar') say(r.msg, r.ok);   // a jar that fills says enough
        })
        .catch(function () { say('That did not go through. Try again.', false); })
        .then(function () { busy = false; sheet.removeAttribute('aria-busy'); });
    });
  }

  /* ---- the moment ---- */
  function el(cls, html) { var d = document.createElement('div'); d.className = cls; if (html) d.innerHTML = html; return d; }
  function preload(html, then) {
    var left = 1, done = false;
    function one() { if (--left <= 0 && !done) { done = true; then(); } }
    (html.match(/href="([^"]+\.png[^"]*)"/g) || []).forEach(function (m) { left++; var i = new Image(); i.onload = i.onerror = one; i.src = m.slice(6, -1).replace(/&amp;/g, '&'); });
    one(); setTimeout(function () { left = 0; one(); }, 2500);
  }

  function moment(r) {
    var d = document.createElement('dialog');
    d.className = 'mendfx' + (r.lamp ? ' is-lamp' : ''); d.tabIndex = -1; d.setAttribute('aria-label', r.title);
    var cam = el('mf-cam', r.from), fresh = el('mf-new', r.to);
    cam.append(fresh, el('mf-halo'));
    var title = el('mf-title', '<svg class="mlan is-on" viewBox="0 0 24 30" width="24" height="30" aria-hidden="true"><circle class="ml-glow" cx="12" cy="17" r="12"/><path class="ml-iron" d="M9 3h6v2h2v2h3v3H4V7h3V5h2zM5 24h14v3H5zM5 10h2v14H5zM17 10h2v14h-2z"/><path class="ml-glass" d="M7 10h10v14H7z"/><path class="ml-fire" d="M11 13h2v2h1v2h1v4h-1v1h-4v-1H9v-4h1v-2h1z"/></svg>');
    title.append(r.title);
    var canvas = document.createElement('canvas'); canvas.className = 'mf-dust';
    var panel = el('mf-panel'), inner = el('mf-in', r.html), foot = el('mf-foot', '<a class="mbtn"><span></span></a>');
    var go = foot.firstChild; go.href = r.go; go.firstChild.textContent = r.go_t;
    go.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); location.assign(r.go); });   // a whole new page, the moment stays up until it is there
    panel.append(inner, foot);
    d.append(cam, el('mf-rays'), canvas, title);
    if (r.door) { d.append(el('mf-door', r.door)); var tip = document.createElement('p'); tip.className = 'mf-tap'; tip.textContent = 'Tap to go on'; d.append(tip); }
    d.append(panel);
    inner.querySelectorAll('.mr-list li').forEach(function (li, i) { li.style.setProperty('--i', i); });
    var ring = inner.querySelector('.is-grow .mr-fg'); if (ring) ring.setAttribute('stroke-dasharray', r.ring[0] + ' 100');
    document.body.append(d);
    preload(r.from + r.to, function () {
      d.showModal(); d.focus({ preventScroll: true });
      if (sheet && sheet.open) sheet.close();
      var f = place(d, r.focus), dust = motes(canvas, f), timers = [], at = 0;
      window.addEventListener('resize', function () { place(d, r.focus); dust.size(); });
      function show() { d.classList.add('is-new', 'is-title'); dust.stop('work'); }
      var beats = [
        [0, function () { d.classList.add('is-work'); dust.start('work'); buzz(18); }],
        [900, function () { d.classList.remove('is-work'); dust.stop('work'); d.classList.add('is-new'); dust.start('light'); buzz(40); }],
        [2500, show],
        [r.big ? 5200 : 4300, function () { show(); if (r.door) d.classList.add('is-door'); else end(); }]
      ];
      function end() {
        show(); d.classList.remove('is-door'); d.classList.add('is-panel');
        if (ring) requestAnimationFrame(function () { ring.setAttribute('stroke-dasharray', r.ring[1] + ' 100'); });
        go.focus({ preventScroll: true });
      }
      if (calm) at = beats.length - 1;
      for (var i = at; i < beats.length; i++) timers.push(setTimeout(beats[i][1], calm ? 0 : beats[i][0]));
      function next(ev) {   // a tap goes on to the words, another to what it brought
        if (ev && ev.target.closest && ev.target.closest('.mf-panel')) return;
        if (d.classList.contains('is-panel')) return;
        if (d.classList.contains('is-door')) { end(); return; }
        if (!d.classList.contains('is-new')) return;   // the change itself is never skipped
        timers.forEach(clearTimeout); beats[3][1]();
      }
      d.addEventListener('click', next);
      d.addEventListener('keydown', function (ev) { if ((ev.key === 'Enter' || ev.key === ' ') && !ev.target.closest('.mf-panel')) { ev.preventDefault(); next(); } });
      d.addEventListener('cancel', function (ev) { ev.preventDefault(); if (d.classList.contains('is-panel')) location.href = r.go; else next(); });
    });
  }
  function buzz(ms) { try { if (!calm && navigator.vibrate) navigator.vibrate(ms); } catch (e) {} }

  /* where the change starts on this screen: the picture covers it all, cropped (viewBox 480 x 270, slice, kept to the side the house is on) */
  function place(d, focus) {
    var W = d.clientWidth, H = d.clientHeight, s = Math.max(W / 480, H / 270);
    var side = d.querySelector('.mpic').getAttribute('preserveAspectRatio').indexOf('xMin') === 0 ? 0 : .5;
    var x = (W - 480 * s) * side + focus[0] * 4.8 * s, y = H / 2 + (focus[1] * 2.7 - 135) * s;
    x = Math.max(40, Math.min(W - 40, x)); y = Math.max(40, Math.min(H - 40, y));
    d.style.setProperty('--fx', x + 'px'); d.style.setProperty('--fy', y + 'px');
    d.style.setProperty('--fr', Math.ceil(Math.hypot(Math.max(x, W - x), Math.max(y, H - y)) + 20) + 'px');
    return { x: x, y: y };
  }

  /* dust while they work, then sparks and petals on the warm air */
  function motes(c, f) {
    var g = c.getContext('2d'), P = [], on = {}, last = 0, born = 0, raf = 0;
    var warm = ['#ffd166', '#ffb347', '#fff1c4'], petal = ['#e88fb0', '#f6c1d0', '#ffe08a', '#9cc27a'];
    function size() { c.width = c.clientWidth; c.height = c.clientHeight; }
    function pick(a) { return a[Math.floor(Math.random() * a.length)]; }
    function add(kind) {
      var a = Math.random() * 6.283, r = Math.random();
      if (kind === 'work') P.push({ k: 'puff', x: f.x + Math.cos(a) * 130 * r, y: f.y + 40 + Math.sin(a) * 50 * r, vx: Math.cos(a) * 40, vy: -20 - 40 * r, s: 8 + 16 * r, l: .9, m: .9, c: pick(['#cbb796', '#a8937a', '#8a7863']) });
      else if (Math.random() < .6) P.push({ k: 'spark', x: f.x + Math.cos(a) * c.width * .45 * r, y: f.y + Math.sin(a) * c.height * .4 * r, vx: Math.cos(a) * 18, vy: -26 - 50 * Math.random(), s: 2 + Math.floor(Math.random() * 3), l: 2.6, m: 2.6, c: pick(warm) });
      else P.push({ k: 'petal', x: Math.random() * c.width, y: -10, vx: 14 + 26 * Math.random(), vy: 34 + 36 * Math.random(), s: 5, l: 7, m: 7, c: pick(petal), w: a });
    }
    function step(t) {
      var dt = Math.min(.05, (t - last) / 1000 || 0); last = t; born += dt;
      var rate = on.work ? .02 : .035;
      while (born > rate) { born -= rate; if (on.work) add('work'); else if (on.light) add('light'); else { born = 0; break; } }
      g.clearRect(0, 0, c.width, c.height);
      P = P.filter(function (p) { return (p.l -= dt) > 0 && p.y < c.height + 12; });
      P.forEach(function (p) {
        p.x += p.vx * dt + (p.k === 'petal' ? Math.sin(p.l * 2 + p.w) * .7 : 0); p.y += p.vy * dt;
        g.globalAlpha = Math.min(1, p.l / p.m * (p.k === 'puff' ? .3 : 1.6)); g.fillStyle = p.c || '#b9a588';
        if (p.k === 'puff') { var z = Math.round(p.s * (1.7 - p.l / p.m * .7) / 4) * 4, qx = Math.round(p.x / 4) * 4, qy = Math.round(p.y / 4) * 4; g.fillRect(qx - z, qy - z / 2, z * 2, z); g.fillRect(qx - z / 2, qy - z, z, z * 2); g.fillRect(qx - z * .75, qy - z * .75, z * 1.5, z * 1.5); }
        else if (p.k === 'spark') { g.fillRect(p.x, p.y, p.s, p.s); g.globalAlpha *= .3; g.fillRect(p.x - p.s, p.y - p.s, p.s * 3, p.s * 3); }
        else g.fillRect(p.x, p.y, p.s, 3 + 2 * Math.abs(Math.sin(p.l * 3 + p.w)));
      });
      raf = P.length || on.work || on.light ? requestAnimationFrame(step) : 0;
    }
    size();
    return {
      size: size,
      start: function (k) { if (calm) return; on[k] = true; if (k === 'light') setTimeout(function () { on.light = false; }, 9000); if (!raf) { last = performance.now(); raf = requestAnimationFrame(step); } },
      stop: function (k) { on[k] = false; }
    };
  }

  /* a step that a fight or a puzzle finished on another page: its moment plays here */
  var kept = document.getElementById('mendmoment');
  if (kept) { kept.remove(); try { moment(JSON.parse(kept.textContent)); } catch (e) {} }
}());
