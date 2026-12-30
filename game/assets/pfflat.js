/* pfflat: the flat puzzle table (rework, setting pf_flat). The server is the only scorer: this file draws #pfjson (pfight_flat_data in pfight_game.php), lets you place one piece,
   sends it, and plays the answer back in place (no page swap in a fight). The throw, the slam and the shake are those of pftable.js; the fit rules are copied from pfboardv1.js. */
(function () {
  'use strict';
  if (window.PFFlat) { window.PFFlat.boot(); return; }

  /* ---------------- small helpers ---------------- */
  const SIDE = { L: [-1, 0, 'R'], R: [1, 0, 'L'], T: [0, -1, 'B'], B: [0, 1, 'T'] };
  const reduce = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  const esc = x => String(x).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const el = (tag, cls, html) => { const e = document.createElement(tag); if (cls) e.className = cls; if (html !== undefined) e.innerHTML = html; return e; };
  const z = k => document.getElementById('pff-' + k);
  const plain = x => String(x || '').replace(/^[^\p{L}\p{N}]+/u, '').replace(/\p{Extended_Pictographic}\uFE0F?\s*/gu, '').replace(/^The environment places/, 'The sky drops').replace(/Thornburst/g, 'Thorns').replace('An environment piece fades', 'A sky piece fades').replace('environment piece', 'sky piece').replace(/^(.+) plays (.+) for 0 damage/, '$1 plays $2: no harm done').replace(/^The .{2,40}?[’']s chain fires its/, 'Its chain fires');   // a log line in the words of this page
  const signed = n => (n > 0 ? '+' : n < 0 ? '−' : '') + Math.abs(n);
  const store = { get: k => { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} } };

  let offered = false, root, form, D, ui, P = {}, cell = 60, nums = {}, busy = false, skip = false, wakers = [], log = [], speed = store.get('pfvspd') === '2' ? 2 : 1;
  const fresh = () => ({ held: null, plan: null, hint: null, note: '', peek: null });

  const CAP = 4700, pace = { on: false, end: 0, hold: 0, fly: 0 };   // a turn played back takes five seconds at most: the pauses give way, never the throws (end: when it must be over; hold, fly: ms of pauses and throws still to come)
  function wait(ms, keep) {   // a pause of the replay; a skip ends all of them at once
    if (skip) return Promise.resolve();
    let k = 1;
    if (pace.on && !keep) { k = Math.max(.16, Math.min(1, (pace.end - performance.now() - pace.fly / speed) / Math.max(1, pace.hold / speed))); pace.hold = Math.max(0, pace.hold - ms); }
    return new Promise(ok => { const t = setTimeout(ok, ms * k / speed); wakers.push(() => { clearTimeout(t); ok(); }); });
  }
  function setPace(ev, n, t0) {   // how long this turn would take at an easy pace
    let hold = 700, fly = 0;
    ev.forEach(e => { if (e.env === 'pass') return; if (e.env === 'place') { hold += 260; fly += 500; return; } if (e.cs && e.ta === 'foe') { hold += 340; fly += 620; } hold += e.id !== undefined && e.id !== null ? 700 : 190; });
    if (n.gone.some(g => g.used)) hold += 600;
    Object.assign(pace, { on: true, end: t0 + CAP / speed, hold: hold, fly: fly });
  }
  function skipNow() { if (!busy || skip) return; skip = true; const w = wakers; wakers = []; w.forEach(f => f()); }
  function anim(e, frames, opt) {
    if (reduce || skip || !e || !e.animate) return Promise.resolve();
    const a = e.animate(frames, Object.assign({}, opt, { duration: opt.duration / speed, delay: (opt.delay || 0) / speed }));
    wakers.push(() => { try { a.finish(); } catch (x) {} });
    return a.finished.catch(() => {});
  }

  /* ---------------- the pieces: the jigsaw kit of parts48, made square ---------------- */
  const A = { imgs: {}, done: null, sock: {}, base: {}, pics: new Map(), W: 140, H: 124, body: [96, 80] };
  const TYPES = ['hurt', 'guard', 'heal', 'charm', 'soothe', 'trick', 'item'], KINDS = ['sun', 'bramble', 'rain', 'wind', 'mud', 'thorn'], SOCKS = ['body-knob', 'body-hole', 'mind-knob', 'mind-hole', 'craft-knob', 'craft-hole'];
  const RECT = { T: [51, 0, 89, 46], R: [94, 43, 140, 81], B: [51, 78, 89, 124], L: [0, 43, 46, 81] };
  const TAGICON = { quick: 'jab', heavy: 'smash', pierce: 'pierce', poison: 'sting', trip: 'trip', bash: 'bash', hold: 'brace', evade: 'roll', thorns: 'thornhide', mend: 'mending', hum: 'hum', lull: 'lull', bond: 'bond', keep: 'brace', plenty: 'bond', simmer: 'mending', pluck: 'pluck' };
  const EDGE = { me: '#9a6414', foe: '#3a1320', env: '#6b5430', none: '#5a4a30' };

  function img(path) {   // each picture once; null when it is not there
    if (!A.imgs[path]) A.imgs[path] = new Promise(ok => { const i = new Image(); i.onload = () => { A.imgs[path].got = i; ok(i); }; i.onerror = () => ok(null); i.src = D.art + path; });
    return A.imgs[path];
  }
  const got = path => A.imgs[path] && A.imgs[path].got;
  const iconPath = o => o.ik ? 'pieces/ico-' + o.ik + '.png' : o.by !== 'foe' && TAGICON[o.tag] ? 'ico-' + TAGICON[o.tag] + '.png' : null;
  function loadArt() {
    const need = ['tiles', 'foetile', 'foeglyphs', 'glyphs', 'envtiles', 'envglyphs', 'socks'].map(f => img('parts48/' + f + '-hand.png'));
    ['stat/socks-any-hand.png', 'stat/envtile-spring-hand.png', 'stat/envglyph-spring-hand.png'].forEach(f => need.push(img(f)));
    return Promise.all(need.concat(loadIcons(D)));
  }
  function loadIcons(d) {
    const all = d.pcs.concat(d.gone, d.hand, d.aim ? [d.aim.piece, d.aim.alt ? d.aim.alt.piece : null] : []).filter(Boolean);
    return all.map(iconPath).filter(Boolean).map(img);
  }
  function canvas(w, h) { const c = document.createElement('canvas'); c.width = w; c.height = h; c.getContext('2d', { willReadFrequently: true }); return c; }   // small and still: kept in plain memory, not one graphics surface each
  function sock(name, any) {   // one edge of the kit as [picture of the knob, mask of the hole]
    const key = name + (any ? '*' : ''); if (A.sock[key]) return A.sock[key];
    const sheet = got(any ? 'stat/socks-any-hand.png' : 'parts48/socks-hand.png'), i = any ? (name === 'knob' ? 0 : 1) : SOCKS.indexOf(name);
    const c = canvas(A.W, A.H), g = c.getContext('2d'); if (!sheet || i < 0) return null;
    g.drawImage(sheet, i * A.W, 0, A.W, A.H, 0, 0, A.W, A.H);
    const d = g.getImageData(0, 0, A.W, A.H), hole = g.createImageData(A.W, A.H), p = d.data;
    for (let k = 0; k < p.length; k += 4) if (p[k + 3] && p[k] > 230 && p[k + 1] < 26 && p[k + 2] > 230) { p[k + 3] = 0; hole.data[k + 3] = 255; }   // magenta = cut out
    g.putImageData(d, 0, 0); const m = canvas(A.W, A.H); m.getContext('2d').putImageData(hole, 0, 0);
    return A.sock[key] = [c, m];
  }
  const edgeKey = o => ['L', 'R', 'T', 'B'].map(s => { const e = (o.e || {})[s] || ['flat']; return e[0] + (e[1] || ''); }).join();
  const faceOf = o => o.by === 'env' ? 'e:' + o.kind : o.by === 'foe' ? 'f' : o.by === 'none' ? 'n' : 'm:' + o.t;
  function basePic(o) {   // tile and edges at the size they were drawn
    const key = faceOf(o) + edgeKey(o); if (A.base[key]) return A.base[key];
    const c = canvas(A.W, A.H), g = c.getContext('2d'), cut = (n, i) => { const s = got(n); if (s) g.drawImage(s, i * A.W, 0, A.W, A.H, 0, 0, A.W, A.H); };
    if (o.by === 'none') { g.fillStyle = '#e9dcb8'; g.fillRect(24, 24, 92, 76); g.strokeStyle = '#8a744a'; g.lineWidth = 4; g.setLineDash([9, 6]); g.strokeRect(31, 31, 78, 62); }
    else if (o.by === 'env') o.kind === 'spring' ? cut('stat/envtile-spring-hand.png', 0) : cut('parts48/envtiles-hand.png', Math.max(0, KINDS.indexOf(o.kind === 'quake' ? 'mud' : o.kind)));
    else if (o.by === 'foe') cut('parts48/foetile-hand.png', 0);
    else cut('parts48/tiles-hand.png', Math.max(0, TYPES.indexOf(o.t)));
    for (const s in SIDE) {
      const e = (o.e || {})[s]; if (!e || e[0] === 'flat' || e[0] === 'wild') continue;
      const k = e[0] === 'any' ? sock(s === 'R' || s === 'B' ? 'knob' : 'hole', true) : sock(e[1] + '-' + e[0]), r = RECT[s]; if (!k) continue;
      g.globalCompositeOperation = 'destination-out'; g.drawImage(k[1], r[0], r[1], r[2] - r[0], r[3] - r[1], r[0], r[1], r[2] - r[0], r[3] - r[1]);
      g.globalCompositeOperation = 'source-over'; g.drawImage(k[0], r[0], r[1], r[2] - r[0], r[3] - r[1], r[0], r[1], r[2] - r[0], r[3] - r[1]);
    }
    return A.base[key] = c;
  }
  function scaled(src, sx, sy, sw, sh, w, h) {   // pixel art at any size: whole steps up without smoothing, then smooth down
    const n = Math.max(1, Math.ceil(Math.max(w / sw, h / sh))), up = canvas(sw * n, sh * n), g = up.getContext('2d'), c = canvas(w, h), x = c.getContext('2d');
    g.imageSmoothingEnabled = false; g.drawImage(src, sx, sy, sw, sh, 0, 0, up.width, up.height);
    x.imageSmoothingEnabled = true; x.imageSmoothingQuality = 'high'; x.drawImage(up, 0, 0, w, h); return c;
  }
  function tinted(c, col) { const t = canvas(c.width, c.height), g = t.getContext('2d'); g.drawImage(c, 0, 0); g.globalCompositeOperation = 'source-in'; g.fillStyle = col; g.fillRect(0, 0, t.width, t.height); return t; }
  const glyphAt = i => [i * A.W + 48, 40, 44, 44];
  function icon(g, o, cx, cy, s) {
    const own = iconPath(o) && got(iconPath(o)); let c = null;
    if (o.by === 'none') { g.fillStyle = '#8a744a'; g.font = '700 ' + s + 'px serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText('✦', cx, cy); return; }
    if (own) c = scaled(own, 0, 0, own.width, own.height, s, s);
    else {
      const env = o.by === 'env', sh = env ? (o.kind === 'spring' ? got('stat/envglyph-spring-hand.png') : got('parts48/envglyphs-hand.png')) : got('parts48/' + (o.by === 'foe' ? 'foe' : '') + 'glyphs-hand.png');
      const i = env ? (o.kind === 'spring' ? 0 : KINDS.indexOf(o.kind)) : TYPES.indexOf(o.t);
      if (!sh || i < 0) { g.fillStyle = '#4a2c1a'; g.font = '700 ' + s * .7 + 'px sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText('≋', cx, cy); return; }
      const r = glyphAt(i); c = scaled(sh, r[0], r[1], r[2], r[3], Math.round(s * 1.2), Math.round(s * 1.2));
    }
    g.drawImage(c, Math.round(cx - c.width / 2), Math.round(cy - c.height / 2));
  }
  function pic(o, body) {   // the piece as one canvas: shadow, slab, face, icon. body = the side of its square in CSS px. Drawn once, then copied
    const dpr = Math.min(3, window.devicePixelRatio || 1), W = Math.round(body * A.W / A.body[0] * dpr), H = Math.round(body * A.H / A.body[1] * dpr), th = Math.max(2, Math.round(body * .055 * dpr)), pad = Math.round(6 * dpr);
    const ip = iconPath(o), key = [faceOf(o), edgeKey(o), o.by === 'env' ? '' : o.t, ip && got(ip) ? ip : '', W, H].join('|'); let made = A.pics.get(key);
    if (!made) {
      const face = scaled(basePic(o), 0, 0, A.W, A.H, W, H), low = tinted(face, '#1a0f08'), side = tinted(face, EDGE[o.by || 'me']), g = (made = canvas(W, H + th + pad)).getContext('2d');
      g.shadowColor = '#0006'; g.shadowBlur = 4 * dpr; g.shadowOffsetY = 3 * dpr; g.drawImage(low, 0, th); g.shadowColor = 'transparent';
      for (let k = th; k >= 1; k--) g.drawImage(k > th - dpr ? low : side, 0, k);
      g.drawImage(face, 0, 0);
      icon(g, o, W / 2 + body * .05 * dpr, H / 2 + body * .05 * dpr, Math.round(body * .5 * dpr));
      if (A.pics.size > 60) A.pics.clear(); A.pics.set(key, made);
    }
    const c = canvas(made.width, made.height); c.getContext('2d').drawImage(made, 0, 0);
    c.style.width = W / dpr + 'px'; c.style.height = made.height / dpr + 'px'; c.style.left = (body - W / dpr) / 2 + 'px'; c.style.top = (body - H / dpr) / 2 + 'px'; c.style.transformOrigin = '50% ' + H / 2 / dpr + 'px';
    return c;
  }
  function pieceEl(o, body, cls) {
    const e = el('div', 'pp by-' + (o.by || 'me') + (cls ? ' ' + cls : '')); e.style.width = e.style.height = body + 'px';
    e.appendChild(pic(o, body));
    if (o.by !== 'env' && o.by !== 'none') e.appendChild(el('b', 'pp-n', String(o.v)));
    if (o.by === 'env' && body > 50) e.appendChild(el('b', 'pp-sky', esc(SKYK[o.kind] || o.n || '')));
    if (o.by === 'env' && o.kind === 'wind' && o.dir) e.appendChild(el('b', 'pp-dir d' + o.dir, '➜'));
    return e;
  }

  /* ---------------- the rules the page needs: where a piece fits (pfboardv1.js joint, fitInfo) ---------------- */
  function joint(a, b) {   // [fits, links]
    if (a[0] === 'wild' || b[0] === 'wild') return [true, true];
    if (a[0] === 'flat' || b[0] === 'flat') return [true, false];
    if (a[0] === 'any' || b[0] === 'any') return [true, true];
    const ok = a[0] !== b[0] && a[1] === b[1]; return [ok, ok];
  }
  const at = (x, y) => D.pcs.find(p => p.x === x && p.y === y) || null;
  function fits(e, x, y) {
    if (x < 0 || y < 0 || x >= D.w || y >= D.h || at(x, y)) return false;
    if (!D.pcs.length) return x === Math.floor(D.w / 2) && y === Math.floor(D.h / 2);
    let touch = false;
    for (const s in SIDE) { const n = at(x + SIDE[s][0], y + SIDE[s][1]); if (!n) continue; if (!joint(e[s], n.e[SIDE[s][2]])[0]) return false; touch = true; }
    return touch;
  }
  const turned = e => ({ L: e.L, R: e.R, T: e.B, B: e.T });
  function spots(e) {
    const o = [], only = D.guide && D.guide.cell;
    for (let y = 0; y < D.h; y++) for (let x = 0; x < D.w; x++) if (fits(e, x, y) && (!only || (only[0] === x && only[1] === y))) o.push([x, y]);
    return o;
  }
  const led = () => !!(D.guide && D.guide.cell);   // the scripted first fight: this turn has one piece and one cell
  const usable = t => !t.nouse && (spots(t.e).length > 0 || (t.canflip && spots(turned(t.e)).length > 0));

  /* ---------------- talking to the server ---------------- */
  function post(o, json) {
    const f = new URLSearchParams(new FormData(form)); f.delete('moves'); for (const k in o) f.set(k, o[k]);
    return fetch(form.getAttribute('action') || location.href, { method: 'POST', body: f, credentials: 'same-origin', headers: { 'X-Requested-With': o.do === 'pfb_flip' ? 'pfflip' : 'fetch' } }).then(r => { if (!r.ok) throw new Error(r.status); return json ? r.json() : r.text(); });
  }
  function turnPost(o) {   // a whole action: the answer is the next page, of which only the JSON is used
    return post(o).then(t => {
      const doc = new DOMParser().parseFromString(t, 'text/html'), n = doc.getElementById('pfjson'); if (!n) { location.reload(); return null; }
      const f = doc.getElementById('pf-form'); if (f) ['csrf', 'nonce', 'turn'].forEach(k => { const a = form.querySelector('[name=' + k + ']'), b = f.querySelector('[name=' + k + ']'); if (a && b) a.value = b.value; });
      const flash = doc.querySelector('main .flash.err'); return Object.assign(JSON.parse(n.textContent), { flash: flash ? flash.textContent.trim() : '' });
    });
  }
  function leave(act) { form.querySelector('[name=do]').value = act; if (form.requestSubmit) form.requestSubmit(); else form.submit(); }

  /* ---------------- drawing the zones ---------------- */
  const ico = (n, cls) => '<img class="' + (cls || 'i') + '" src="' + D.art + 'ico-' + n + '-s.png" alt="">';
  function drawYou() {
    const m = D.me;
    z('you').innerHTML = '<span class="who"><span class="pff-gn">' + (m.img ? '<img src="' + esc(m.img) + '" alt="">' : '🧙') + '</span></span><span class="col"><b class="nm">' + esc(m.name) + '</b><span class="bar mybar" role="img"><i></i><span></span></span><span class="line"></span></span>';
    setYou(m.hp, m.guard);
  }
  function setYou(hp, guard) {
    const b = z('you').querySelector('.mybar'), pct = Math.max(0, Math.min(100, 100 * hp / D.me.max)); D.me.hp = hp; D.me.guard = guard;
    b.firstChild.style.width = pct + '%'; b.classList.toggle('low', pct <= 30); b.lastChild.textContent = hp + '/' + D.me.max; b.setAttribute('aria-label', 'Your health ' + hp + ' of ' + D.me.max);
    z('you').querySelector('.line').innerHTML = (guard > 0 ? '<span class="gd">' + ico('guard') + guard + '</span>' : '') + (D.me.poison > 0 ? '<span class="gd bad">' + ico('sting') + 'poison</span>' : '') || '<span class="dim">no guard</span>';
  }
  function drawFoe() {
    const f = D.foe, B = D.boss, chips = (B && B.soon ? [{ name: 'Soon: ' + B.soon.name, soon: 1 }] : []).concat(f.dodge ? [{ name: 'Will dodge', soon: 1 }] : [], f.chips.filter(c => c.k !== 'phase' || !B || !B.soon  )).map(c => '<span class="chip' + (c.soon ? ' soon' : '') + '">' + esc(c.name) + '</span>').join('');
    z('foe').innerHTML = '<button type="button" class="tap" data-act="foe"><span class="who"><span class="pff-cr">' + (f.img ? '<img src="' + esc(f.img) + '" alt="">' : f.icon || '🐾') + '</span></span><span class="col"><b class="nm">' + esc(f.name) + ' <small>lv ' + f.level + '</small><span class="gd fg"></span></b>'
      + '<span class="bar temper" role="img"><i class="left"></i><i class="ch"></i><i class="hu"></i><span></span>' + (D.boss ? '<i class="tick t2"></i><i class="tick t3"></i>' : '') + '</span><span class="line"><span class="lean"></span>' + chips + '</span></span></button>';
    setFoe(f.temper[0], f.guard, f.lean);
  }
  function setFoe(left, guard, lean) {
    const f = D.foe, b = z('foe').querySelector('.temper'), max = Math.max(1, f.temper[1]), gone = 100 * (max - left) / max, sum = lean.charm + lean.hurt; f.temper[0] = left; f.guard = guard; f.lean = lean;
    b.children[0].style.width = 100 - gone + '%'; b.children[1].style.width = (sum > 0 ? gone * lean.charm / sum : 0) + '%'; b.children[2].style.width = (sum > 0 ? gone * lean.hurt / sum : 0) + '%';
    b.children[3].textContent = left + ' left'; b.setAttribute('aria-label', 'Its temper: ' + left + ' of ' + max + ' left. At 0 you win.');
    const l = z('foe').querySelector('.lean'); l.textContent = sum <= 0 ? '' : 'Leaning: ' + (lean.charm > lean.hurt ? 'Calmed' : 'Seen off'); l.className = 'lean ' + (lean.charm > lean.hurt ? 'c' : 'h');
    z('foe').querySelector('.fg').innerHTML = guard > 0 ? ico('guard') + guard : '';
    const n = l.parentNode, cs = [...n.querySelectorAll('.chip:not(.more)')]; let more = n.querySelector('.more'), cut = more ? +more.dataset.n : 0;   // one line of chips: what does not fit is behind the tap
    while (n.scrollWidth > n.clientWidth + 1 && cs.length) { cs.pop().remove(); more = more || n.appendChild(el('span', 'chip more')); more.dataset.n = ++cut; more.textContent = '+' + cut; }
    if (more && n.scrollWidth > n.clientWidth + 1) more.remove();
  }
  function drawTrack(live) {
    const t = z('track'), T = D.track, who = { you: 0, foe: 1, sky: 2 }[live || T.live] || 0, nx = D.aim && !blocked() ? T.foe : '';
    t.hidden = !D.track_on; root.classList.toggle('no-track', !D.track_on);
    const sky = T.sky, step = (i, cls, pic, words, say) => '<li class="' + cls + (i === who ? ' on' : i < who ? ' was' : '') + '" aria-label="' + esc(say) + (i === who ? ', now' : '') + '"><span class="tp">' + pic + '</span><b data-fit="' + esc(words.join('|')) + '"></b></li>';
    t.innerHTML = '<ol>' + step(0, 's1', D.me.img ? '<span class="pff-gn"><img src="' + esc(D.me.img) + '" alt=""></span>' : '', ['You'], 'You') + step(1, 's2', D.foe.img ? '<img src="' + esc(D.foe.img) + '" alt="">' : D.foe.icon || '', [nx, 'Its turn', 'It'].filter(Boolean), 'The ' + D.foe.name + (nx ? ', ' + nx : ''))
      + step(2, 's3', '<span class="skyp"></span>', [sky ? sky.name : 'Sky', 'Sky'], 'The sky' + (sky ? ', ' + sky.name : '')) + '</ol><p data-fit="' + (sky ? esc(sky.name + ': ' + sky.text + '|' + sky.text) : 'The sky is quiet.') + '"></p>';
    const k = sky && Object.keys(SKYK).find(n => SKYK[n] === sky.name); if (k) { const c = canvas(44, 44); icon(c.getContext('2d'), { by: 'env', kind: k }, 22, 22, 34); t.querySelector('.skyp').appendChild(c); }
    t.querySelectorAll('li').forEach((l, i) => stepShape(l, i, i === who)); fitWords(t);
  }
  function stepShape(l, i, on) {   // one jigsaw step: a hole on the left, a knob on the right, joined to its neighbours
    const w = l.clientWidth, h = l.clientHeight, y = root.classList.contains('up') ? h / 2 : 15, r = 6, x0 = 1, x1 = w - (i < 2 ? 0 : 1), s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('width', w + 12); s.setAttribute('height', h + 4);
    const d = 'M' + (x0 + 5) + ' 1H' + x1 + (i < 2 ? 'V' + (y - 4) + 'a' + r + ' ' + r + ' 0 1 1 0 8' : '') + 'V' + (h - 1) + 'H' + (x0 + 5) + 'Q' + x0 + ' ' + (h - 1) + ' ' + x0 + ' ' + (h - 6) + (i ? 'V' + (y + 4) + 'a' + r + ' ' + r + ' 0 1 0 0 -8' : '') + 'V6Q' + x0 + ' 1 ' + (x0 + 5) + ' 1Z';
    s.innerHTML = '<path class="u" transform="translate(0 3)" d="' + d + '"/><path class="f" d="' + d + '"/>'; l.prepend(s);
  }
  const SKYK = { sun: 'Sun', bramble: 'Bramble', rain: 'Rain', wind: 'Wind', mud: 'Mud', thorn: 'Thorns', quake: 'Tremor', spring: 'Spring' };
  function fitWords(box) {   // the longest wording that fits its place: nothing is ever cut
    box.querySelectorAll('[data-fit]').forEach(b => { for (const w of b.dataset.fit.split('|')) { b.textContent = w; if (b.scrollWidth <= b.clientWidth + 1) break; } });
  }
  const blocked = () => !!(ui.plan && D.aim && D.aim.cell[0] === ui.plan.x && D.aim.cell[1] === ui.plan.y);
  function aimNow() { if (!D.aim) return null; return blocked() ? D.aim.alt : D.aim; }
  function drawNext() {
    const n = z('next'), a = aimNow(), b = blocked(); n.innerHTML = '';
    const bt = el('button', 'tap'); bt.type = 'button'; bt.dataset.act = 'next'; n.appendChild(bt);
    if (!a) { bt.innerHTML = '<span class="qm">' + (b ? '✋' : '?') + '</span><span class="col"><small>Its next move</small><b>' + (b ? 'Blocked!' : 'No plan yet') + '</b><span>' + (b ? 'It picks another spot.' : 'It decides after you.') + '</span></span>'; return; }
    const p = Object.assign({ by: 'foe', t: a.piece.type, n: a.piece.name }, a.piece), hold = el('span', 'pc'); hold.appendChild(pieceEl(p, 42)); bt.appendChild(hold);
    const does = p.type === 'hurt' ? 'hits you for ' + (b ? p.v : D.aim.total || p.v) + (!b && D.aim.total > p.v ? ' in a chain' : '') : plain(p.text || '').replace(/\.$/, '').replace(/^./, c => c.toLowerCase());
    bt.appendChild(el('span', 'col', '<small>' + (b ? 'Blocked! So instead' : 'Its next move') + '</small><b>' + esc(p.name) + '</b><span>' + esc(does || 'a trick') + '</span>'));
    const c = bt.querySelector('.col'); if (c.scrollHeight > n.clientHeight - 8) c.firstChild.remove();   // a long line gets the room of the label
  }
  function drawAfter() {
    const a = ui.plan ? ui.plan.after : D.after, n = z('after'); n.classList.toggle('wait', !!ui.plan && !a);
    const num = (v, good) => '<b class="' + (v === 0 ? 'z' : (v > 0) === good ? 'good' : 'bad') + '">' + (v === 0 ? '0' : signed(v)) + '</b>';
    n.innerHTML = '<small>' + (busy ? 'This turn' : D.start ? 'If you start here' : 'If you end the turn now') + '</small><span class="two">' + (D.start && !ui.plan ? '<span>You <b class="z">0</b></span><span>It <b class="z">0</b></span>' : a ? (a.end ? '<span class="fin ' + a.end + '">' + (a.end === 'won' ? 'You win!' : 'You are out') + '</span>' : '<span>You ' + num(a.me, true) + '</span><span>It ' + num(a.foe, false) + '</span>') : '<span>…</span>') + '</span>';
  }
  function drawTools() {
    const h = ui.held !== null ? D.hand[ui.held] : null, b = (act, ic, w, off, cls) => '<button type="button" class="pff-b ' + (cls || '') + '" data-act="' + act + '"' + (off ? ' disabled' : '') + '><span class="g">' + ic + '</span>' + w + '</button>';
    const w = root.querySelector('.pff-2x'); if (w) w.remove(); if (D.fast && D.start && speed === 1 && !store.get('pfv2x') && !busy && ui.held === null && !ui.plan) { const c = el('button', 'pff-2x', 'Seen it all? <b>Play at 2×</b>'); c.type = 'button'; c.dataset.act = 'speed'; root.appendChild(c); }
    if (D.fast && speed === 1 && !D.over) offered = true;   // said in one fight only
    z('tools').innerHTML = b('flip', '⇅', 'Flip', !h || !h.canflip) + b('undo', '↶', 'Undo', !h && !ui.plan) + b('hint', '💡', 'Hint ' + D.hints, D.hints <= 0 || D.start);
    z('small').innerHTML = b('help', '?', 'Help') + b('speed', speed + '×', 'Speed', false, D.fast && speed === 1 && !store.get('pfv2x') ? 'offer' : '') + b('menu', '☰', 'Menu');
  }
  function drawGo() {
    const g = z('go'), p = ui.plan, cost = p && p.q ? p.q.hp : 0, st = busy ? 'busy' : led() && !p ? 'pass' : p ? (cost > 0 ? 'cost' : 'ready') : D.start || D.hand.some(usable) ? 'pass' : 'ready';
    g.innerHTML = '<button type="button" class="pff-go ' + st + (led() && p && !busy ? ' lead' : '') + '" data-act="' + (busy ? 'skip' : 'end') + '"' + ((D.start || led()) && !p && !busy ? ' disabled' : '') + '><b>' + (busy ? 'Tap to skip' : led() && !p ? 'Place ' + esc(D.hand[D.guide.i].n) : D.start ? (p ? 'Start here' : 'Place a piece') : p ? (cost > 0 ? 'End turn anyway' : 'End turn') : 'Pass') + '</b>'
      + (busy ? '' : !p && led() ? '' : !p && !D.start ? '<small>place nothing this turn</small>' : cost > 0 ? '<small>your chain costs you ' + cost + ' health</small>' : '') + '</button>';
  }
  function drawHand(deal) {
    const h = z('hand'); h.innerHTML = '';
    D.hand.forEach((t, i) => {
      const ok = usable(t), good = ok && (t.useful === null || t.useful === undefined ? useful(t) : t.useful), b = el('button', 'pff-h' + (ok ? '' : ' no') + (ui.held === i ? ' held' : '') + (ui.plan && ui.plan.i === i ? ' away' : '') + (ui.hint && ui.hint.i === i ? ' hinted' : '') + (led() && !ui.plan && ui.held === null && D.guide.i === i ? ' lead' : ''));
      b.type = 'button'; b.dataset.i = i; b.setAttribute('aria-pressed', ui.held === i); b.setAttribute('aria-label', t.n + ', ' + t.txt + (ok ? '' : ' Fits nowhere now.'));
      b.appendChild(pieceEl(t, handBody()));
      if (t.src && t.src.icon && t.src.kind !== 'basic') { const s = el('img', 'src'); s.src = D.root + t.src.icon; s.alt = ''; b.firstChild.appendChild(s); }
      if (good) b.appendChild(el('span', 'now', '')); b.appendChild(el('span', 'hn', '<b data-fit="' + esc([t.n, t.n.split(' ').pop(), t.n.split(' ')[0]].concat(TYPEN[t.t] || []).join('|')) + '"></b>')); h.appendChild(b);
      if (deal) anim(b, [{ transform: 'translateY(60px) rotate(8deg)', opacity: 0 }, { transform: 'translateY(-6px)', opacity: 1, offset: .7 }, { transform: 'none' }], { duration: 320, delay: i * 55, easing: 'ease-out', fill: 'backwards' });
    });
    fitWords(h);
  }
  const TYPEN = { hurt: 'Hurt', guard: 'Guard', heal: 'Heal', charm: 'Charm', soothe: 'Soothe', trick: 'Trick', item: 'Snack' };
  const handBody = () => Math.min(z('hand').clientHeight - 20, 58, Math.floor(z('hand').clientWidth / Math.max(5, D.hand.length) * .72));
  function useful(t) {   // it does something for you this turn
    if (t.t === 'hurt' || t.t === 'charm') return true;
    if (t.t === 'heal' || t.t === 'item') return D.me.hp < D.me.max;
    return (t.t === 'guard' || t.t === 'soothe') && !!D.aim && D.aim.total > 0;
  }

  const AOEFX = { break: 'Your pieces on the striped cells break when this round ends. Guard pieces hold.', hurt: 'Each of your pieces on the striped cells costs you health when this round ends.', drain: 'It feeds on each of your pieces on the striped cells when this round ends.' };
  /* one text at a time: the replay, a cost, the guide, the hint, a chain, the piece you hold, a tip */
  function banner(head, text) {   // a boss changes: said across the table, so nobody misses it
    if (skip) return; const b = el('div', 'pff-ban', '<b>' + esc(head) + '</b><span>' + esc(text) + '</span>'); z('board').appendChild(b);
    if (reduce) setTimeout(() => b.remove(), 1400); else anim(b, [{ opacity: 0, transform: 'scaleX(.2)' }, { opacity: 1, transform: 'scaleX(1.04)', offset: .14 }, { opacity: 1, transform: 'none', offset: .85 }, { opacity: 0, transform: 'none' }], { duration: 1200, easing: 'ease-out', fill: 'forwards' }).then(() => b.remove());
  }
  function coach(line, cls) {
    const c = z('coach'), p = ui.plan, h = ui.held !== null ? D.hand[ui.held] : null, say = (cls, head, text, more) => { c.className = 'pff-z ' + cls; c.innerHTML = '<button type="button" class="tap" data-act="log"><span class="in">' + (head ? '<b>' + esc(head) + '</b>' : '') + '<span class="tx">' + esc(text) + '</span></span></button>' + (more || ''); const t = c.querySelector('.in'); for (let f = 14; f > 11 && t.offsetHeight > c.clientHeight - 18 - (more || root.querySelector('.pff-2x') ? 42 : 0); f--) t.style.fontSize = f + 'px'; };
    if (line) return say('play ' + (cls || ''), '', line);
    if (ui.note) return say('warn', '', ui.note);
    if (p && p.q && p.q.hp > 0) return say('warn', 'This costs you ' + p.q.hp, 'Your chain runs through ' + (p.q.hw && p.q.hw[0] ? (p.q.hw[0][1] === 'foe' ? 'its ' : '') + plain(p.q.hw[0][0]) : 'something sharp') + ', and that hits you. ' + (p.q.lost ? 'You have no health left after that. ' : '') + 'Undo to look for a kinder spot.');
    if (ui.peek) return say('piece', ui.peek.n, ui.peek.txt + (ui.peek.left === 1 && ui.peek.by !== 'none' ? ' Leaves after this round.' : ''));
    if (D.guide && D.guide.text && (led() || !p && !h)) { const g = D.guide, pips = g.of ? '<i class="pips" aria-hidden="true">' + Array.from({ length: g.of }, (_, i) => '<i' + (i < g.step ? ' class="on"' : '') + '></i>').join('') + '</i>' : ''; say('tip guide', g.step ? '' : g.head || 'New', p ? g.put : g.text); if (pips) c.querySelector('.in').insertAdjacentHTML('beforeend', pips); return; }
    if (p && p.after && p.after.use) return say('chain', 'Chain of ' + p.after.chain.length + '!', 'All of them fire at once. Then they are used up and leave the board.');
    if (ui.hint) return say('tip', 'Try this', ui.hint.why);
    if (p) return say('tip', D.hand[p.i].n, p.after && p.after.chain.length === 2 ? 'Linked: both pieces fire.' : 'End the turn, or tap another piece to change your mind.');
    if (h) {
      const n = spots(h.e).length, f = h.canflip && spots(turned(h.e)).length;
      return say('piece', h.n, h.txt + ' ' + (ui.selfturn && n ? 'Flipped to fit.' : h.nouse ? 'You have no use for a snack now.' : n ? (f && D.turn < 4 ? 'Tap it again to flip it.' : '') : f ? 'Fits nowhere this way up: tap it again to flip it.' : 'It fits nowhere now.'), D.redraws > 0 ? '<button type="button" class="pff-b re" data-act="redraw">Swap it (' + D.redraws + ')</button>' : '');
    }
    if (D.boss && D.boss.soon && !h && !p) return say('boss', 'Next round: ' + D.boss.soon.name, D.boss.soon.text + '. You have this turn to get ready.');
    if (D.boss && D.boss.aoe && D.boss.aoe.cells.length && !h && !p) return say('boss', D.boss.aoe.name + '!', AOEFX[D.boss.aoe.fx] || 'It lands on the striped cells when this round ends.');
    if (D.start) return say('tip', 'You begin', 'Pick a piece, then a side of the star. It fires at once, and the creature only puts a piece down.');
    if (D.tripped) return say('tip', 'Tripped', 'You drew one piece fewer this turn.');
    if (!D.hand.some(usable)) return say('tip', 'Nothing fits', 'Pass this turn. You get new pieces next round.');
    if (D.aim && D.aim.piece.type === 'hurt' && D.turn % 2 === 0) return say('tip', 'See the ghost?', 'Its ' + D.aim.piece.name + ' lands there. Put a piece on that spot to block it.');
    say('tip', 'Your turn', D.turn < 4 ? 'Pick a piece. A knob clicks into a hole of the same shape, and linked pieces fire together.' : 'Pick a piece. Three or more in a chain hit harder, and then they are used up.');
  }

  /* ---------------- the board ---------------- */
  const xy = (e, x, y) => { e.style.left = x * cell + 'px'; e.style.top = y * cell + 'px'; };
  function drawBoard() {
    const b = z('board'), side = Math.min(b.clientWidth, b.clientHeight) - 12; cell = Math.floor(side / Math.max(D.w, D.h)); b.innerHTML = ''; P = {};
    const f = el('div', 'pff-felt'); f.style.width = D.w * cell + 'px'; f.style.height = D.h * cell + 'px'; b.appendChild(f);
    for (let y = 0; y < D.h; y++) for (let x = 0; x < D.w; x++) { const c = el('i', 'gc' + ((x + y) % 2 ? ' o' : '')); c.style.width = c.style.height = cell + 'px'; xy(c, x, y); f.appendChild(c); }
    (D.ven || []).forEach(q => mark(f, 'ven', q));
    if (D.boss && D.boss.aoe && D.boss.aoe.cells) D.boss.aoe.cells.forEach(q => { const m = mark(f, 'aoe', q); if (D.boss.aoe.in > 1) m.textContent = 'in ' + D.boss.aoe.in; });
    f.appendChild(el('div', 'pff-marks')); f.appendChild(el('div', 'pff-pcs')); f.appendChild(el('div', 'pff-over')); f.appendChild(el('div', 'pff-lits'));
    D.pcs.forEach(p => addPiece(p)); drawMarks();
  }
  function mark(f, cls, q) { const m = el('i', 'mk ' + cls); m.style.width = m.style.height = cell + 'px'; xy(m, q[0], q[1]); f.appendChild(m); return m; }
  const layer = k => z('board').querySelector('.pff-' + k);
  function addPiece(p) { const e = pieceEl(p, cell, p.left === 1 && p.by !== 'none' ? 'old' : ''); e.dataset.id = p.id; xy(e, p.x, p.y); layer('pcs').appendChild(e); P[p.id] = e; return e; }
  function drawMarks() {   // the ghosts of its move, the lit cells, the chain line
    const m = layer('marks'), l = layer('lits'), o = layer('over'); m.innerHTML = l.innerHTML = o.innerHTML = '';
    if (busy) return;
    if (D.aim) {
      const b = blocked(); if (!b) ghost(m, D.aim, 'aim');
      if (D.aim.alt && !at(D.aim.alt.cell[0], D.aim.alt.cell[1]) && !(ui.plan && ui.plan.x === D.aim.alt.cell[0] && ui.plan.y === D.aim.alt.cell[1])) ghost(m, D.aim.alt, b ? 'aim jump' : 'alt');
      if (D.aim.quick && D.aim.quick.cell) { const q = mark(m, 'quick', D.aim.quick.cell); q.textContent = 'then here'; }
    }
    if (ui.held !== null) lits(l);
    else if (led() && !ui.plan) { const q = D.guide.cell, b = mark(l, 'lit lead', q); b.dataset.x = q[0]; b.dataset.y = q[1]; }
    if (ui.plan) {
      if (!ui.plan.flying) { const e = pieceEl(D.hand[ui.plan.i], cell, 'mine new'); xy(e, ui.plan.x, ui.plan.y); e.id = 'pff-plan'; o.appendChild(e); }
      if (ui.plan.after && ui.plan.after.chain.length > 1 && !ui.plan.flying) o.appendChild(chainLine(ui.plan.after.chain, ui.plan.after.use));
    }
  }
  function ghost(m, a, cls) {
    const p = Object.assign({ by: 'foe', t: a.piece.type }, a.piece), e = el('div', 'gh ' + cls); e.style.width = e.style.height = cell + 'px'; xy(e, a.cell[0], a.cell[1]);
    e.appendChild(pieceEl(p, cell)); const alt = cls === 'alt', big = a === D.aim && p.type === 'hurt' && D.aim.total ? D.aim.total : p.v;   // what lands on you, its whole chain counted: the number of the card on the right
    const g = el('div', 'gh lab ' + (alt ? 'alt' : 'aim2')); g.style.width = g.style.height = cell + 'px'; xy(g, a.cell[0], a.cell[1]); g.appendChild(el('span', 'gl', '<b data-fit="' + esc(alt ? 'if you block|if blocked|2nd' : p.name + ' ' + big + '|' + p.name.split(' ').pop() + ' ' + big + '|' + big) + '"></b>')); m.appendChild(e); layer('over').appendChild(g); fitWords(g);   // the label lies on top, so no knob hides it
  }
  function lits(l) {
    const t = D.hand[ui.held], S = spots(t.e), n = nums[ui.held], q = n ? (n.flip === t.flip ? n.cells : n.flipped) || {} : {}, score = c => { const v = q[c.join()]; return v ? v.dmg + v.ch + v.n * .5 - v.hp * 1.2 + (v.lost ? -999 : v.end ? 999 : 0) + (D.aim && D.aim.piece.type === 'hurt' && D.aim.cell.join() === c.join() ? D.aim.total * .4 : 0) : -99; };
    let best = null; S.forEach(c => { if (best === null || score(c) > score(best)) best = c; });
    S.forEach(c => {
      const v = q[c.join()], first = !v && !t.turned && (t.lit || []).find(w => w.cell[0] === c[0] && w.cell[1] === c[1]), b = el('button', 'lit' + (ui.hint && ui.hint.i === ui.held ? (ui.hint.x === c[0] && ui.hint.y === c[1] ? ' best' : '') : v && c === best && S.length > 1 && score(c) > 1 ? ' best' : '')); b.type = 'button'; b.dataset.x = c[0]; b.dataset.y = c[1]; b.style.width = b.style.height = cell + 'px'; xy(b, c[0], c[1]);
      const own = '<b class="v ' + t.t + '">' + ico(t.t) + (t.t === 'trick' ? '+' : t.t === 'soothe' ? '−' : '') + t.v + '</b>';   // a piece that touches nobody's health or Temper: its own number
      let h = first && first.v > 0 && (t.t === 'hurt' || t.t === 'charm') ? '<b class="v ' + (t.t === 'charm' ? 'ch' : 'hu') + '">' + ico(t.t) + first.v + '</b>' : t.t === 'hurt' || t.t === 'charm' ? '' : own, say = 'Place it here';
      if (v) {
        if (v.lost) h = '<b class="v hu">You fall</b>'; else if (v.end) h = '<b class="v win">Win!</b>'; else if (v.ch > 0 && v.ch >= v.dmg) h = '<b class="v ch">' + ico('charm') + (v.ch + v.dmg) + '</b>'; else if (v.dmg > 0) h = '<b class="v hu">' + ico('hurt') + (v.dmg + v.ch) + '</b>';
        else h = own;
        if (v.miss) h += '<b class="v bad">dodged</b>'; else if (v.hp > 0) h += '<b class="v bad">you −' + v.hp + '</b>'; else if (v.n > 1) h += '<b class="v lk">' + (v.n > 2 ? 'chain ' : 'link ') + v.n + '</b>';
        say += ': ' + (v.dmg + v.ch) + ' off its temper' + (v.hp ? ', costs you ' + v.hp : '');
      }
      b.innerHTML = h; b.setAttribute('aria-label', say); l.appendChild(b);
    });
  }
  function chainLine(cells, use) {   // a gold thread through the pieces that will fire
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), has = c => cells.some(q => q[0] === c[0] && q[1] === c[1]), pt = c => (c[0] + .5) * cell + ' ' + (c[1] + .5) * cell, eOf = c => ui.plan && ui.plan.x === c[0] && ui.plan.y === c[1] ? D.hand[ui.plan.i].e : (at(c[0], c[1]) || {}).e;
    s.setAttribute('class', 'pff-chain' + (use ? ' use' : '')); s.setAttribute('width', D.w * cell); s.setAttribute('height', D.h * cell); let d = '';
    cells.forEach(c => ['R', 'B'].forEach(k => { const n = [c[0] + SIDE[k][0], c[1] + SIDE[k][1]], a = eOf(c), b = eOf(n); if (has(n) && a && b && joint(a[k], b[SIDE[k][2]])[1]) d += 'M' + pt(c) + 'L' + pt(n); }));
    s.innerHTML = '<path class="a" d="' + d + '"/><path class="b" d="' + d + '"/>' + cells.map(c => '<circle cx="' + (c[0] + .5) * cell + '" cy="' + (c[1] + .5) * cell + '" r="5"/>').join(''); return s;
  }
  function draw(deal) { drawYou(); drawFoe(); drawTrack(); drawNext(); drawAfter(); drawTools(); drawGo(); drawHand(deal); drawBoard(); coach(); }
  function redraw() { drawTrack(); drawNext(); drawAfter(); drawTools(); drawGo(); drawHand(); drawMarks(); coach(); }

  /* ---------------- motion: the throw, the slam, the bursts ---------------- */
  const mid = (e, s) => { const r = e.getBoundingClientRect(), b = root.getBoundingClientRect(); return { x: r.left - b.left + r.width / 2, y: r.top - b.top + r.height / 2, s: (s || r.width) }; };
  const cellMid = (x, y) => { const f = z('board').querySelector('.pff-felt').getBoundingClientRect(), b = root.getBoundingClientRect(); return { x: f.left - b.left + (x + .5) * cell, y: f.top - b.top + (y + .5) * cell }; };
  async function throwPiece(o, from, x, y, dur, spin) {   // pftable.js slam(): up in an arc, spinning, three fading copies behind it, then down hard
    if (pace.on) pace.fly = Math.max(0, pace.fly - dur - 80);
    const to = cellMid(x, y), nodes = [], top = Math.max(26, Math.min(from.y, to.y) - root.clientHeight * .24), mx = (from.x + to.x) / 2, T = (px, py, s) => 'translate(' + (px - cell / 2) + 'px,' + (py - cell / 2) + 'px) scale(' + s + ')';
    if (!reduce && !skip) {
      const sh = el('div', 'pff-sh'); sh.style.width = cell * .9 + 'px'; sh.style.height = cell * .3 + 'px'; sh.style.left = to.x - cell * .45 + 'px'; sh.style.top = to.y + cell * .2 + 'px'; root.appendChild(sh); nodes.push(sh);
      anim(sh, [{ opacity: 0, transform: 'scale(.3)' }, { opacity: .5, transform: 'scale(1)' }], { duration: dur, easing: 'ease-in', fill: 'forwards' });
      const all = []; for (let k = 3; k >= 0; k--) {
        const e = pieceEl(o, cell, 'fly'); e.style.opacity = k ? .34 - k * .08 : 1; root.appendChild(e); nodes.push(e);
        anim(e.firstChild, [{ transform: 'rotate(0)' }, { transform: 'rotate(' + 270 * spin + 'deg)', offset: .7 }, { transform: 'rotate(' + 360 * spin + 'deg)' }], { duration: dur, delay: k * 22, easing: 'cubic-bezier(.3,.5,.3,1)', fill: 'both' });
        all.push(anim(e, [{ transform: T(from.x, from.y, .7) }, { transform: T(from.x + (mx - from.x) * .05, from.y - 14, .8), offset: .12, easing: 'cubic-bezier(.2,.7,.3,1)' }, { transform: T(mx, top, 1.18), offset: .52, easing: 'cubic-bezier(.55,0,.9,.45)' }, { transform: T(to.x - (to.x - mx) * .1, to.y - 26, 1.05), offset: .9, easing: 'ease-in' }, { transform: T(to.x, to.y, 1) }], { duration: dur, delay: k * 22, fill: 'both' }));
      }
      await all[3];
    }
    nodes.forEach(n => n.remove()); return to;
  }
  function slam(e, to) {
    const c = e && e.querySelector('canvas'); if (reduce || skip) return;
    if (c) anim(c, [{ transform: 'scale(1.16,.7)' }, { transform: 'scale(.95,1.06)', offset: .5 }, { transform: 'none' }], { duration: 340, easing: 'ease-out' });
    if (e) anim(e, [{ transform: 'none' }, { transform: 'translateY(-12px)', offset: .45, easing: 'ease-out' }, { transform: 'none', easing: 'ease-in' }], { duration: 300, delay: 60 });
    anim(z('board'), [{ transform: 'none' }, { transform: 'translate(0,5px)' }, { transform: 'translate(-3px,-2px)' }, { transform: 'translate(2px,2px)' }, { transform: 'none' }], { duration: 260 });
    for (let i = 0; i < 8; i++) { const a = i / 8 * Math.PI * 2; puff('pff-dust', to.x, to.y + cell * .2, [{ transform: 'translate(0,0) scale(.8)', opacity: .95 }, { transform: 'translate(' + Math.cos(a) * cell * .7 + 'px,' + Math.sin(a) * cell * .4 + 'px) scale(1.8)', opacity: 0 }], 520); }
  }
  function puff(cls, x, y, frames, ms, text) { const d = el('div', cls); if (text !== undefined) d.innerHTML = text; d.style.left = x + 'px'; d.style.top = y + 'px'; root.appendChild(d); if (text !== undefined) d.style.left = Math.max(d.offsetWidth / 2 + 4, Math.min(root.clientWidth - d.offsetWidth / 2 - 4, x)) + 'px'; anim(d, frames, { duration: ms, easing: 'ease-out', fill: 'forwards' }).then(() => d.remove()); }
  function pop(zone, html, cls) { if (skip) return; const m = mid(zone.classList.contains('pff-z') ? zone.querySelector('.who') : zone); puff('pff-pop ' + cls, m.x, m.y, [{ transform: 'translate(-50%,-20%) scale(.5)', opacity: 0 }, { transform: 'translate(-50%,-70%) scale(1.25)', opacity: 1, offset: .2 }, { transform: 'translate(-50%,-90%) scale(1)', opacity: 1, offset: .75 }, { transform: 'translate(-50%,-140%) scale(1)', opacity: 0 }], 950, html); }
  function act(who, what) {   // the gnome and the creature react
    const e = z(who).querySelector('.who > span'), s = who === 'you' ? 1 : -1; if (!e) return;
    if (what === 'throw') anim(e, [{ transform: 'none' }, { transform: 'translate(' + -6 * s + 'px,2px) rotate(' + -10 * s + 'deg)', offset: .3 }, { transform: 'translate(' + 12 * s + 'px,-5px) rotate(' + 12 * s + 'deg)', offset: .6 }, { transform: 'none' }], { duration: 420, easing: 'ease-out' });
    else if (what === 'hit') anim(e, [{ transform: 'none', filter: 'brightness(2.2)' }, { transform: 'translateX(' + -9 * s + 'px) rotate(' + -8 * s + 'deg)' }, { transform: 'translateX(' + 6 * s + 'px)', filter: 'brightness(1.4)' }, { transform: 'translateX(' + -4 * s + 'px)' }, { transform: 'none', filter: 'none' }], { duration: 420 });
    else anim(e, [{ transform: 'none' }, { transform: 'translateY(-10px) scale(1.05)', offset: .4 }, { transform: 'none' }], { duration: 380, easing: 'ease-out' });
  }
  function bolt(from, zone, cls) { if (skip || reduce || !from) return; const a = mid(from), b = mid(zone.querySelector('.who')); puff('pff-bolt ' + cls, a.x, a.y, [{ transform: 'translate(-50%,-50%) scale(.6)', opacity: 1 }, { transform: 'translate(calc(-50% + ' + (b.x - a.x) + 'px),calc(-50% + ' + (b.y - a.y) + 'px)) scale(1.1)', opacity: 1 }], 260); }
  function burst(ids) {   // a used-up chain goes together, in gold
    const es = ids.map(i => P[i]).filter(Boolean); ids.forEach(i => delete P[i]);
    es.forEach(e => {
      const m = mid(e); if (!skip && !reduce) for (let i = 0; i < 6; i++) { const a = i / 6 * Math.PI * 2 + .4; puff('pff-shard', m.x, m.y, [{ transform: 'translate(-50%,-50%) rotate(0)', opacity: 1 }, { transform: 'translate(' + Math.cos(a) * cell * .8 + 'px,' + Math.sin(a) * cell * .8 + 'px) rotate(200deg)', opacity: 0 }], 620); }
      anim(e, [{ transform: 'none', filter: 'brightness(1)' }, { transform: 'scale(1.18)', filter: 'brightness(1.9)', offset: .35 }, { transform: 'scale(.2)', filter: 'brightness(2.4)', opacity: 0 }], { duration: 480, easing: 'ease-in', fill: 'forwards' }).then(() => e.remove());
    });
    return es.length;
  }

  /* ---------------- your turn ---------------- */
  function pick(i) {
    if (busy || D.over || !D.hand[i]) return;
    if (ui.plan && ui.plan.i === i) return undo();
    if (ui.held === i) { ui.selfturn = false; return flip(); }
    ui = Object.assign(fresh(), { held: i, hint: ui.hint && ui.hint.i === i ? ui.hint : null }); const t = D.hand[i];
    if (t.canflip && !t.nouse && !spots(t.e).length && spots(turned(t.e)).length) { ui.selfturn = true; flip(); } else redraw();
    askCells(i);
  }
  function askCells(i) {
    if (nums[i] || D.start) return; const turn = D.turn, was = D.hand[i].flip;
    (ui.sync || Promise.resolve()).then(() => post({ do: 'pfb_cells', i: i }, true)).then(j => { if (j.ok && D.turn === turn) { nums[i] = { cells: j.cells, flipped: j.flipped, flip: was }; if (ui.held === i) drawMarks(); } }).catch(() => {});
  }
  function flip() {
    const i = ui.held, t = D.hand[i]; if (i === null || !t.canflip) return;
    t.e = turned(t.e); t.flip = !t.flip; t.turned = !t.turned; redraw();   // shown at once; the server keeps it
    const b = z('hand').children[i]; if (b) anim(b.querySelector('canvas'), [{ transform: 'scaleY(-1)' }, { transform: 'scaleY(.1) scaleX(1.1)' }, { transform: 'none' }], { duration: 220, easing: 'ease-out' });
    ui.sync = post({ do: 'pfb_flip', hand: i }, true).then(j => { if (!j.ok) { ui.note = j.err; coach(); return; } j.hand.forEach((h, k) => { if (D.hand[k]) Object.assign(D.hand[k], { e: h.e, flip: h.flip, canflip: h.canflip }); }); if (!busy) redraw(); }).catch(() => { ui.note = 'The flip did not go through. Try again.'; coach(); });
  }
  async function place(x, y) {
    const i = ui.held, t = D.hand[i]; if (busy || i === null) return;
    const from = mid(z('hand').children[i], cell), n = nums[i], q = n ? ((n.flip === t.flip ? n.cells : n.flipped) || {})[x + ',' + y] : null, p = ui.plan = { i: i, x: x, y: y, q: q, after: null, flying: true };
    const sync = ui.sync; ui.held = null; ui.hint = null; redraw(); act('you', 'throw');
    (sync || Promise.resolve()).then(() => post({ do: 'pfb_preview', moves: i + ',' + x + ',' + y }, true)).then(j => { if (ui.plan !== p) return; if (j.ok) p.after = j.after; else ui.note = j.err; if (!busy) { drawAfter(); coach(); if (!p.flying) drawMarks(); } }).catch(() => {});
    if (!q && !D.start) post({ do: 'pfb_cells', i: i }, true).then(j => { if (ui.plan === p && j.ok) { p.q = j.cells[x + ',' + y]; if (!busy) { drawGo(); coach(); } } }).catch(() => {});
    const to = await throwPiece(t, from, x, y, 560, 1); p.flying = false; if (ui.plan !== p) return;
    if (busy) return; drawMarks(); slam(document.getElementById('pff-plan'), to);
  }
  function undo() { if (busy) return; const p = ui.plan; ui = fresh(); redraw(); if (p) { const b = z('hand').children[p.i]; if (b) anim(b, [{ transform: 'translateY(-40px)', opacity: .3 }, { transform: 'none', opacity: 1 }], { duration: 200, easing: 'ease-out' }); } }
  function hint() {
    if (busy || D.start) return; post({ do: 'pfb_hint' }, true).then(j => {
      if (!j.ok) { ui.note = j.err; coach(); return; }
      D.hints = j.left; ui = Object.assign(fresh(), { held: j.i, hint: j }); redraw(); askCells(j.i);
    }).catch(() => {});
  }
  async function end() {
    if (busy || D.over || ((D.start || led()) && !ui.plan)) return;
    const p = ui.plan, t0 = performance.now(); busy = true; skip = false; wakers = []; ui.held = null; ui.note = ''; ui.peek = null; root.classList.add('playing'); drawGo(); drawAfter(); drawTools(); coach(p ? D.hand[p.i].n + '!' : 'You pass.');
    if (p && p.flying) { p.flying = false; }
    let n = null; try { if (ui.sync) await ui.sync; n = await turnPost(p ? { do: 'pfb_play', moves: p.i + ',' + p.x + ',' + p.y } : { do: 'pfb_pass' }); } catch (e) {}
    if (!n) { busy = false; root.classList.remove('playing'); ui.note = 'That did not go through. Tap End turn again.'; redraw(); return; }
    if (n.flash && n.turn === D.turn && !n.over && n.start === D.start) { D = n; nums = {}; finish(n.flash); return; }
    await Promise.all(loadIcons(n));
    try { setPace(n.replay, n, t0); await replay(n, p); } catch (e) { if (window.console) console.warn('pfflat replay', e); }
    D = n; nums = {}; finish('');
  }
  function finish(note) {
    busy = pace.on = false; const was = skip; skip = false; wakers = []; root.classList.remove('playing'); root.querySelectorAll('.pff-pop,.pff-dust,.pff-shard,.pff-bolt,.fly,.pff-sh').forEach(e => e.remove());
    ui = fresh(); ui.note = note; root.dataset.turn = D.turn; log = D.log.map(plain); draw(!was); if (D.over) z('coach').innerHTML = ''; if (D.over) result();
  }

  /* ---------------- the turn, played back ---------------- */
  async function replay(n, p) {
    layer('marks').innerHTML = layer('lits').innerHTML = ''; const o = layer('over'), all = {}; n.pcs.concat(n.gone).forEach(q => { all[q.id] = q; });
    const ev = n.replay.slice(), cur = { hp: D.me.hp, g: D.me.guard, fg: D.foe.guard, y: D.foe.temper[1] - D.foe.temper[0] }; let turn = 'you', charm = D.foe.lean.charm, hurt = D.foe.lean.hurt;
    if (p) {   // your piece already stands on the table: it gets its number from the server
      const me = ev.find(e => e.ta === 'me' && e.cs), id = me ? me.rid : null, plan = document.getElementById('pff-plan'); if (plan) plan.remove();
      if (id !== null) { const q = Object.assign({}, D.hand[p.i], { id: id, by: 'me', x: p.x, y: p.y }); all[id] = all[id] || q; addPiece(q); }
    }
    const usedBy = w => n.gone.filter(g => g.used === w && P[g.id]).map(g => g.id);
    const turnTo = async w => {
      if (turn === w) return; const k = turn === 'you' ? 'me' : turn === 'foe' ? 'foe' : '', c = k ? usedBy(k) : [];
      if (c.length) { coach(c.length > 2 ? 'Chain of ' + c.length + '! Used up.' : 'Used up.'); o.innerHTML = ''; await wait(180); burst(c); await wait(420); }
      o.innerHTML = ''; turn = w; drawTrack(w); await wait(w === 'foe' ? 260 : 160);
    };
    drawTrack('you'); o.querySelectorAll('.lab').forEach(e => e.remove()); await wait(120);
    for (const e of ev) {
      const w = e.ta === 'foe' ? 'foe' : e.ta === 'env' ? 'sky' : 'you'; await turnTo(w); if (e.ln) log.push(plain(e.ln));
      if (e.note === 'phasenow' || e.note === 'phasenext') { if (n.over) continue; const now = e.note === 'phasenow'; coach((now ? e.n + '! ' : 'Next round: ' + e.n + '. ') + (e.txt || '') + '.', 'boss'); act('foe', 'hop'); banner(now ? e.n + '!' : 'It is changing', now ? e.txt : 'Next round: ' + e.n); pace.end += 700; await wait(1200, true); continue; }
      if (e.note === 'aoe') { D.boss && z('board').querySelectorAll('.mk.aoe').forEach(m => { m.classList.add('boom'); }); anim(z('board'), [{ transform: 'none' }, { transform: 'translate(-5px,4px)' }, { transform: 'translate(5px,-3px)' }, { transform: 'translate(-3px,2px)' }, { transform: 'none' }], { duration: 380 }); (e.hit || []).forEach(id => { const x = P[id]; if (!x) return; if (e.fx === 'break') { delete P[id]; anim(x, [{ transform: 'none', opacity: 1 }, { transform: 'rotate(-14deg) scale(1.1)', opacity: 1, offset: .4 }, { transform: 'rotate(20deg) scale(.4)', opacity: 0 }], { duration: 520, fill: 'forwards' }).then(() => x.remove()); } else anim(x, [{ filter: 'brightness(1)' }, { filter: 'brightness(2.2)', offset: .4 }, { filter: 'brightness(1)' }], { duration: 480 }); }); await wait(300); }
      if (e.env === 'pass') continue;   // the sky keeps its piece: nothing to see
      if (e.cs && w === 'foe' && !P[e.rid] && all[e.rid]) { const q = all[e.rid]; coach('The ' + D.foe.name + ' plays ' + q.n + '.'); act('foe', 'throw'); await wait(120); const to = await throwPiece(q, mid(z('foe').querySelector('.who'), cell), q.x, q.y, 540, -1); slam(addPiece(q), to); await wait(220); }
      if (e.env === 'place') { const q = all[e.id]; if (q && !P[e.id]) { coach(plain(e.ln)); const m = cellMid(e.x, e.y), to = await throwPiece(q, { x: m.x, y: -cell }, e.x, e.y, 420, 0); slam(addPiece(Object.assign({}, q, { x: e.x, y: e.y })), to); await wait(260); } continue; }
      const el0 = P[e.id], dy = e.fh === null || e.fh === undefined ? 0 : e.fh - cur.y, dh = e.hp === null || e.hp === undefined ? 0 : e.hp - cur.hp;
      const dg = e.g === null || e.g === undefined ? 0 : e.g - cur.g, df = e.fg === null || e.fg === undefined ? 0 : e.fg - cur.fg; let big = false;
      if (el0) anim(el0, [{ transform: 'none', filter: 'brightness(1)' }, { transform: 'scale(1.16)', filter: 'brightness(1.45)', offset: .4 }, { transform: 'none', filter: 'brightness(1)' }], { duration: 420, easing: 'ease-out' });
      if (e.moved && P[e.moved.id || e.moved]) { const q = all[e.moved.id || e.moved], m = P[e.moved.id || e.moved]; if (q && q.x !== undefined) { m.classList.add('slide'); xy(m, q.x, q.y); } }
      if (e.broke && e.used && P[e.used[0]]) anim(P[e.used[0]], [{ transform: 'none' }, { transform: 'rotate(-14deg)' }, { transform: 'rotate(10deg)' }, { transform: 'none' }], { duration: 300 });
      coach(tell(e, w, dy, dh, dg, df)); await wait(el0 ? 110 : 40);
      if (dy > 0.05) { const c = e.t === 'charm'; cur.y += dy; bolt(el0, z('foe'), c ? 'ch' : 'hu'); await wait(200); act('foe', c ? 'hop' : 'hit'); pop(z('foe'), ico(c ? 'charm' : 'hurt') + '−' + shown(dy), c ? 'ch' : 'hu'); big = true; }
      else if (dy < -0.05) { cur.y += dy; pop(z('foe'), ico('heal') + '+' + shown(-dy), 'he'); act('foe', 'hop'); big = true; }
      if (dh < 0) { bolt(el0, z('you'), 'hu'); await wait(200); act('you', 'hit'); pop(z('you'), '−' + -dh, 'hu'); anim(root, [{ transform: 'none' }, { transform: 'translate(-4px,2px)' }, { transform: 'translate(3px,-2px)' }, { transform: 'none' }], { duration: 220 }); big = true; }
      else if (dh > 0) { pop(z('you'), '+' + dh, 'he'); act('you', 'hop'); big = true; }
      if (dg > 0) { pop(z('you'), ico('guard') + '+' + dg, 'gu'); big = true; } else if (dg < 0 && dh >= 0 && w === 'foe') { pop(z('you'), ico('guard') + 'blocked ' + -dg, 'gu'); big = true; }
      if (df > 0) { pop(z('foe'), ico('guard') + '+' + df, 'gu'); big = true; }
      if (e.dodged) { const s = (e.by || w) === 'foe' ? 'you' : 'foe'; pop(z(s), 'Dodged', 'gu'); act(s, 'hop'); big = true; }
      if (e.note === 'slow') { pop(z('foe'), 'Loses its turn', 'gu'); act('foe', 'hit'); big = true; }
      cur.hp += dh; cur.g += dg; cur.fg += df;
      setYou(cur.hp, cur.g); if (e.bar !== null && e.bar !== undefined) charm = e.bar; hurt = Math.max(0, cur.y - charm); setFoe(Math.max(0, Math.ceil(D.foe.temper[1] - cur.y - .001)), cur.fg, { charm: charm, hurt: hurt });
      await wait(big ? 460 : el0 ? 220 : 150);
    }
    const end = usedBy(turn === 'foe' ? 'foe' : 'me').concat(n.gone.filter(g => g.used && P[g.id]).map(g => g.id)).filter((x, i, a) => a.indexOf(x) === i);
    if (end.length) { coach(end.length > 2 ? 'Chain of ' + end.length + '! Used up.' : 'Used up.'); await wait(150); burst(end); await wait(420); }
    if (D.start) for (const q of n.pcs.filter(q => !P[q.id])) { coach('The ' + D.foe.name + ' puts down ' + q.n + '.'); act('foe', 'throw'); const to = await throwPiece(q, mid(z('foe').querySelector('.who'), cell), q.x, q.y, 620, -1); slam(addPiece(q), to); await wait(300); }   // the opening: its first piece only lies there
    const old = n.gone.filter(g => P[g.id]); if (old.length) { old.forEach(g => { const x = P[g.id]; delete P[g.id]; anim(x, [{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateY(8px) scale(.9)' }], { duration: 320, fill: 'forwards' }).then(() => x.remove()); }); await wait(320); }
    if (n.over === 'charmed' || n.over === 'seen_off') await cheer(n.over === 'charmed'); else if (n.over) await wait(350);
  }
  function tell(e, w, dy, dh, dg, df) {   // one short line for one thing that happened
    if (e.dodged) return (e.by || e.ta) !== 'foe' ? 'It dodges your ' + e.n + '.' : 'You dodge its ' + e.n + '.';
    if (!e.n || e.env || e.note) return plain(e.ln);
    const who = (e.by === 'foe' ? 'Its ' : e.by === 'me' ? 'Your ' : 'The ') + e.n, o = [];
    if (dy > .05) o.push(e.t === 'charm' ? 'calms it by ' + shown(dy) : 'hits it for ' + shown(dy)); if (dy < -.05) o.push('winds it up again by ' + shown(-dy));
    if (dh < 0) o.push((w === 'you' ? 'costs you ' : 'hits you for ') + -dh); if (dh > 0) o.push('heals you ' + dh);
    if (dg > 0) o.push('guards you for ' + dg); if (dg < 0 && dh >= 0) o.push('meets your guard'); if (df > 0) o.push('guards it for ' + df); if (df < 0 && dy <= .05) o.push('meets its guard');
    return o.length ? who + ' ' + o.join(' and ') + '.' : plain(e.ln);
  }
  const shown = v => Math.max(1, Math.round(v));

  /* ---------------- sheets: help, menu, log, the creature, the result ---------------- */
  function sheet(title, body, cls) { closeSheet(); const s = el('div', 'pff-sheet ' + (cls || ''), '<div class="pff-card" role="dialog" aria-modal="true" aria-label="' + esc(title) + '"><header><b>' + esc(title) + '</b><button type="button" class="pff-b x" data-act="close" aria-label="Close">✕</button></header><div class="bd">' + body + '</div></div>'); s.id = 'pff-sheet'; root.appendChild(s); return s; }
  function closeSheet() { const s = document.getElementById('pff-sheet'); if (s) s.remove(); }
  function help() {
    const s = sheet('How the table works', '<ul class="how"><li><b>One piece a turn.</b> Tap a piece, then a lit spot. Tap the piece again to flip it.</li><li><b>Edges.</b> <span class="edges"></span> A knob clicks into a hole of the same shape and colour. Flat sides fit anything but never link.</li><li><b>Linked pieces fire together.</b> A chain of ' + D.useup + ' or more hits harder, then it is used up.</li><li><b>The ghost</b> is where its next piece lands. Fill that spot to block it.</li><li><b>Its Temper empties</b> with Hurt and with Charm. At 0 you win. More Charm than Hurt and it is Calmed, which pays better.</li><li><b>You, it, the sky.</b> That is the order, every round.</li></ul>');
    const box = s.querySelector('.edges'); ['body', 'mind', 'craft'].forEach((f, i) => { const k = pieceEl({ by: 'me', t: ['hurt', 'charm', 'item'][i], v: '', e: { L: ['hole', f], R: ['knob', f], T: ['flat'], B: ['flat'] } }, 30); box.appendChild(k); });
  }
  function menu() { sheet('Menu', '<div class="acts"><button type="button" class="pff-b" data-act="log">What happened so far</button><button type="button" class="pff-b" data-act="help">How the table works</button>' + (D.run ? '<button type="button" class="pff-b" data-act="run">Run away</button>' : '<p>' + (D.lesson ? 'It is only a snail. Stay a minute.' : 'You cannot run from this one.') + '</p>') + '</div>', 'small'); }
  function askRun() { sheet('Run away?', '<p>You keep your health as it is. The ' + esc(D.foe.name) + ' keeps the path, and you get nothing for the fight.</p><div class="acts two"><button type="button" class="pff-b" data-act="close">Stay</button><button type="button" class="pff-b red" data-act="runyes">Run away</button></div>', 'small'); }
  function showLog() { sheet('What happened', log.length ? '<ol class="log">' + log.slice().reverse().map(l => '<li>' + esc(l) + '</li>').join('') + '</ol>' : '<p>' + esc(D.note || 'Nothing yet. You go first.') + '</p>'); }
  function foeSheet() { const f = D.foe; sheet(f.name, '<p>Level ' + f.level + '. ' + (f.gentle ? 'Gentle: Charm works well on it, Hurt a little less.' : 'Rattled: Hurt works well on it, Charm a little less.') + '</p><ul class="how">' + (f.dodge ? '<li><b>Will dodge.</b> The first Hurt you fire this round does nothing. Let a small one go first.</li>' : '') + f.chips.map(c => '<li><b>' + esc(c.name) + '.</b> ' + esc(c.text) + '</li>').join('') + '</ul>' + (D.boss ? bossRows() : '')); }
  function bossRows() {   // its three parts and its big move
    const B = D.boss, a = B.aoe, row = (n, on, t) => '<li' + (on ? ' class="on"' : '') + '><b>' + n + '.</b> ' + t + '</li>';
    const often = (B.parts || []).find(p => a && p.name === a.name);
    return '<ul class="how parts">' + (B.parts || []).filter(p => p.name && !(a && p.name === a.name)).map(p => row(esc(p.name), B.phase >= p.phase, esc(p.text) + (B.phase >= p.phase ? '.' : ', from ' + p.at + ' Temper left.'))).join('') + (a && a.name ? row(esc(a.name), a.cells.length > 0, a.cells.length ? 'Lands on the striped cells this round.' : 'Its big move. Comes ' + (a.in > 1 ? 'in ' + a.in + ' rounds' : 'next round') + ', and the cells are striped a whole turn before.') + (often ? (B.phase >= often.phase ? ' It comes every 2 rounds now.' : ' Every 2 rounds once it has ' + often.at + ' Temper left.') : '') : '') + '</ul>';
  }
  /* the moment it is over: its Temper is empty, petals or leaves fly, it settles down or trots off */
  function confetti(box, x, y, calm, n) {
    if (reduce || skip) return; const w = box.clientWidth, col = calm ? ['#ffb3d3', '#ff8fbd', '#fff1f6', '#f5cf6a'] : ['#f5cf6a', '#a7e06b', '#ffe9a8', '#e8a317'];
    for (let i = 0; i < n; i++) {
      const a = Math.random() * Math.PI * 2, d = w * (.12 + Math.random() * .3), e = el('i', 'pff-pet'); e.style.background = col[i % col.length]; e.style.left = x + 'px'; e.style.top = y + 'px'; box.appendChild(e);
      const dx = Math.cos(a) * d, dy = Math.sin(a) * d * .6 - 50, t = Math.random() * 540 - 270;
      anim(e, [{ transform: 'translate(-50%,-50%) scale(.3)', opacity: 1 }, { transform: 'translate(' + dx + 'px,' + dy + 'px) rotate(' + t + 'deg)', opacity: 1, offset: .35, easing: 'ease-in' }, { transform: 'translate(' + dx * 1.1 + 'px,' + (dy + 120) + 'px) rotate(' + t * 1.9 + 'deg)', opacity: 1, offset: .8 }, { transform: 'translate(' + dx * 1.15 + 'px,' + (dy + 190) + 'px) rotate(' + t * 2.4 + 'deg)', opacity: 0 }], { duration: 1300 + Math.random() * 700, easing: 'cubic-bezier(.1,.8,.4,1)', fill: 'forwards' }).then(() => e.remove());
    }
  }
  async function cheer(calm) {
    const f = z('foe'), who = f.querySelector('.who > span'), m = mid(f.querySelector('.who')); coach(calm ? 'It calms right down!' : 'It has had enough!');
    f.classList.add('beaten'); anim(z('board'), [{ filter: 'brightness(1)' }, { filter: 'brightness(1.7)', offset: .25 }, { filter: 'brightness(1)' }], { duration: 600 }); confetti(root, m.x, m.y, calm, 34);
    anim(who, calm ? [{ transform: 'none' }, { transform: 'translateY(-16px) rotate(-7deg)', offset: .2 }, { transform: 'none', offset: .4 }, { transform: 'translateY(-11px) rotate(7deg)', offset: .6 }, { transform: 'none', offset: .8 }, { transform: 'translateY(-4px)', offset: .9 }, { transform: 'none' }]
      : [{ transform: 'none' }, { transform: 'translateX(-8px) rotate(-8deg)', offset: .2 }, { transform: 'translateX(6px) rotate(6deg)', offset: .35 }, { transform: 'translateX(60px)', opacity: .2, offset: .9 }, { transform: 'translateX(70px)', opacity: 0 }], { duration: 1100, easing: 'ease-in-out', fill: 'forwards' });
    await wait(1150); f.classList.remove('beaten');
  }

  /* the result card: what happened, then what you got, one row after another */
  function gains(R) {
    const row = (cls, pic, text) => '<li class="' + cls + '"><span class="gp">' + pic + '</span><span>' + text + '</span></li>', o = [];
    if (R.petals) o.push(row('pet', '<img src="' + D.root + 'assets/img/ico/ico-petal.png" alt="">', '<b>+<span data-up="' + R.petals + '">' + R.petals + '</span></b> Petals'));
    (R.drops || []).forEach(d => o.push(row('drop', d.pic || '', (d.qty > 1 ? '<b>' + d.qty + '</b> ' : '') + esc(d.name))));
    if (R.heal && !R.level) o.push(row('heal', ico('heal'), '<b>+' + R.heal + '</b> health'));
    (R.piece || []).forEach((p, i) => o.push(row('wide new', '<span class="np" data-np="' + i + '"></span>', '<small>New puzzle piece</small><b>' + esc(p.name) + '</b>')));
    const t = R.trophy; if (t) o.push(row('wide tro', '<span class="cup" aria-hidden="true">' + (t.new ? '✓' : '☆') + '</span>', '<b>' + esc(t.line) + '</b>' + (t.need <= 8 ? '<i class="pips">' + Array.from({ length: t.need }, (_, i) => '<i' + (i < t.have ? ' class="on"' : '') + '></i>').join('') + '</i>' : '') + (t.have < t.need ? '<small>' + (t.new ? 'Next piece: ' : D.over === 'charmed' ? 'Calm another kind for ' : 'Calm one for ') + esc(t.name) + '</small>' : '')));
    (R.need || []).forEach(n => o.push(row('wide need', '<span class="cup" aria-hidden="true">' + (n.have >= n.qty ? '✓' : '⚒') + '</span>', '<b>' + esc(n.name) + ' ' + n.have + ' of ' + n.qty + '</b><small>for ' + esc(n.where) + '</small>')));
    if ((R.wear || []).length) o.push(row('wear', '', R.wear.map(w => w.broke ? '<b class="bad">' + esc(w.name) + ' is worn out</b>' : esc(w.name) + ': ' + w.left + ' left').join(' · ')));
    return o.join('');
  }
  let resAt = 0;   // when the card came up: a finger that was still skipping the show must not press its button
  function result() {
    closeSheet(); if (offered) store.set('pfv2x', '1'); const f = D.foe, R = D.result || {}, k = D.over, win = k === 'charmed' || k === 'seen_off', B = R.bar;
    const T = { charmed: ['Calmed', 'The ' + f.name + ' settled down. You two are fine now.'], seen_off: ['Seen off', 'The ' + f.name + ' had enough and trotted off.'], defeat: ['Worn out', D.learn ? 'The ' + f.name + ' won this one and wandered off. You feel yourself again.' : 'You need a sit down. You wake up back where you set out, a bit sore, with all your things.'], stall: ['It wandered off', 'Nobody won. The ' + f.name + ' got bored first.'] }[k] || ['Over', ''];
    const xp = R.top ? '<p class="first"><b>Level ' + B[0] + ':</b> as high as a gnome can go</p>' : B ? '<div class="xp"><b class="lv">Level <span>' + B[0] + '</span></b><span class="xbar"><i></i></span><b class="gain">+<span data-up="' + R.xp + '">' + R.xp + '</span> XP</b></div>' + (R.first ? '<p class="first"><b>First calm:</b> twice the XP</p>' : '') + '<p class="up" hidden><b>Level ' + R.level + '!</b> ' + esc((R.unlocks || []).join(' · ')) + '</p>' : '';
    const go = win ? 'Walk on' : k === 'defeat' && !D.learn ? 'Go and rest' : 'Walk on';
    const s = el('div', 'pff-sheet res ' + (k === 'charmed' ? 'calm' : win ? 'win' : 'lose'), '<div class="pff-card" role="dialog" aria-modal="true" aria-label="' + T[0] + '"><div class="pic">' + (win ? '<i class="rays" aria-hidden="true"></i>' : '') + '<span class="cr">' + (f.img ? '<img src="' + esc(f.img) + '" alt="">' : '<span class="noart">' + (f.icon || '🐾') + '</span>') + '</span><h2>' + T[0] + (win ? '!' : '') + '</h2></div><div class="bd">' + (R.level ? '' : '<p>' + esc(T[1]) + '</p>') + (!win && D.recap ? '<p class="why">' + esc(D.recap.replace('the environment', 'the sky').replace('a Thornburst', 'Thorns')) + '</p>' : '') + xp + (win ? '<ul class="gain">' + gains(R) + '</ul>' : '')
      + '<div class="acts' + (D.retry ? ' two' : '') + '">' + (D.retry ? '<button type="button" class="pff-b" data-act="collect">' + go + '</button><button type="button" class="pff-go ready" data-act="retry"><b>Try again</b></button>' : '<button type="button" class="pff-go ready" data-act="collect"><b>' + go + '</b></button>') + '</div></div></div>');
    s.id = 'pff-sheet'; root.appendChild(s); resAt = Date.now(); s.querySelectorAll('[data-np]').forEach(n => { const p = R.piece[+n.dataset.np]; if (p.e) n.appendChild(pieceEl(p, 34)); });
    const card = s.firstChild; anim(card, [{ transform: 'translateY(40px) scale(.92)', opacity: 0 }, { transform: 'translateY(-4px) scale(1.02)', opacity: 1, offset: .7 }, { transform: 'none' }], { duration: 380, easing: 'ease-out' });
    if (win) { anim(s.querySelector('.cr'), [{ transform: 'scale(.5)' }, { transform: 'scale(1.14)', offset: .6 }, { transform: 'none' }], { duration: 520, delay: 160, easing: 'ease-out', fill: 'backwards' }); setTimeout(() => { if (s.isConnected) { const m = mid(s.querySelector('.cr')); confetti(s, m.x, m.y, k === 'charmed', 26); } }, 320); }
    if (B && !R.top) fillXp(s, B, R.level);
    s.querySelectorAll('.gain > li').forEach((l, i) => anim(l, [{ transform: 'translateX(26px)', opacity: 0 }, { transform: 'translateX(-3px)', opacity: 1, offset: .75 }, { transform: 'none' }], { duration: 300, delay: 420 + i * 130, easing: 'ease-out', fill: 'backwards' }));
    if (!reduce) s.querySelectorAll('[data-up]').forEach(e => { const to = +e.dataset.up, t0 = performance.now() + 380; (function step(t) { const q = Math.max(0, Math.min(1, (t - t0) / 700)); e.textContent = Math.round(to * (1 - Math.pow(1 - q, 3))); if (q < 1 && e.isConnected) requestAnimationFrame(step); })(performance.now()); });
  }
  async function fillXp(s, B, up) {   // the bar runs up; a new level fills it, flashes, and starts it again
    const i = s.querySelector('.xbar i'), set = (v, ms) => { i.style.transitionDuration = (reduce ? 0 : ms) + 'ms'; i.style.width = v + '%'; }, nap = ms => new Promise(ok => setTimeout(ok, reduce ? 0 : ms));
    set(B[1], 0); await nap(480); if (!up) return set(Math.max(B[2], B[1] + 1), 700);
    set(100, 600); await nap(640); const lv = s.querySelector('.lv'); lv.lastChild.textContent = B[3]; s.classList.add('levelled'); s.querySelector('.up').hidden = false; anim(lv, [{ transform: 'none' }, { transform: 'scale(1.5)', offset: .4 }, { transform: 'none' }], { duration: 460, easing: 'ease-out' });
    set(0, 0); i.getBoundingClientRect(); set(B[2], 500);
  }
  function collect() {   // paid already: this only closes the fight. A knock-out goes straight to the place you woke up in.
    if (busy) return; busy = true; root.querySelectorAll('.pff-sheet button').forEach(b => { b.disabled = true; });
    if (D.over !== 'defeat' || D.learn || !D.home) return leave('pf_finish');
    post({ do: 'pf_finish' }).then(() => { location.href = D.home; }).catch(() => leave('pf_finish'));
  }

  /* ---------------- taps and drags ---------------- */
  const ACT = {
    flip: flip, undo: undo, hint: hint, end: end, skip: skipNow, help: help, menu: menu, log: showLog, foe: foeSheet, close: closeSheet, run: askRun, runyes: () => leave('pf_run'), collect: collect, retry: () => leave('pf_retry'),
    speed: () => { speed = speed === 2 ? 1 : 2; store.set('pfvspd', String(speed)); store.set('pfv2x', '1'); drawTools(); },
    next: () => { const a = aimNow(); if (a) { ui.peek = { n: a.piece.name, txt: a.piece.text || '', by: 'foe' }; coach(); } },
    redraw: () => { const i = ui.held; if (i === null || busy) return; busy = true; turnPost({ do: 'pf_redraw', card: i }).then(n => { if (n) { D = n; nums = {}; loadIcons(n); } finish(''); }).catch(() => finish('That did not go through.')); }
  };
  function tap(ev) {
    const b = ev.target.closest('[data-act]'), h = ev.target.closest('.pff-h'), l = ev.target.closest('.lit'), pc = ev.target.closest('.pff-pcs .pp');
    if (ev.target.id === 'pff-sheet' && !ev.target.classList.contains('res')) return closeSheet();
    if (D.over && Date.now() - resAt < 500) return;
    if (busy) { if (b && b.dataset.act === 'speed') ACT.speed(); else skipNow(); return; }
    if (b) { if (ACT[b.dataset.act]) ACT[b.dataset.act](); return; }
    if (h) return dragged ? undefined : pick(+h.dataset.i);
    if (l) { if (ui.held === null && led()) ui.held = D.guide.i; return place(+l.dataset.x, +l.dataset.y); }
    if (pc) { const q = D.pcs.find(x => String(x.id) === pc.dataset.id); if (q) { ui.peek = q; coach(); } return; }
    if (ui.peek) { ui.peek = null; coach(); }
  }
  let drag = null, dragged = false;
  function down(ev) { const h = ev.target.closest('.pff-h'); dragged = false; if (!h || busy || D.over) return; drag = { i: +h.dataset.i, x: ev.clientX, y: ev.clientY, e: null }; }
  function move(ev) {
    if (!drag) return; if (!drag.e) {
      if (Math.hypot(ev.clientX - drag.x, ev.clientY - drag.y) < 12) return;
      dragged = true; if (ui.held !== drag.i) { if (ui.plan) ui = fresh(); ui.held = drag.i; ui.hint = null; redraw(); askCells(drag.i); }
      drag.e = pieceEl(D.hand[drag.i], cell, 'fly drag'); root.appendChild(drag.e);
    }
    const r = root.getBoundingClientRect(); drag.e.style.transform = 'translate(' + (ev.clientX - r.left - cell / 2) + 'px,' + (ev.clientY - r.top - cell * .9) + 'px)';
    const l = under(ev); root.querySelectorAll('.lit.over').forEach(x => x !== l && x.classList.remove('over')); if (l) l.classList.add('over');
  }
  const under = ev => { const e = document.elementFromPoint(ev.clientX, ev.clientY - cell * .4); return e && e.closest('.lit'); };
  function up(ev) {
    if (!drag) return; const g = drag; drag = null; if (!g.e) return; g.e.remove(); const l = ev.type === 'pointerup' ? under(ev) : null;
    if (l) place(+l.dataset.x, +l.dataset.y); setTimeout(() => { dragged = false; }, 60);
  }
  
  /* ---------------- start ---------------- */
  function boot() {
    const r = document.querySelector('#pfight.pf-flat'); if (!r || r.dataset.on) return; r.dataset.on = '1'; root = r; form = document.getElementById('pf-form');
    try { D = JSON.parse(document.getElementById('pfjson').textContent); } catch (e) { return; }
    ui = fresh(); nums = {}; busy = false; skip = false; drag = null; log = D.log.map(plain);
    r.addEventListener('click', tap); r.addEventListener('pointerdown', down); r.addEventListener('pointermove', move); r.addEventListener('pointerup', up); r.addEventListener('pointercancel', up);
    loadArt().then(() => {
      if (!r.isConnected) return; shape(); draw(true); r.classList.add('ready'); if (D.over) result();
      if (window.ResizeObserver) new ResizeObserver(turned).observe(r);
      function turned() { if (root !== r || !r.isConnected) return; if (busy) { if (last !== r.clientWidth + 'x' + r.clientHeight) skipNow(); return void setTimeout(turned, 200); } if (shape()) draw(); }   // turned while a turn plays: the rest of the turn is cut short
    });
  }
  let last = '';
  function shape() { const w = root.clientWidth, h = root.clientHeight, k = w + 'x' + h; root.classList.toggle('up', h > w); if (k === last) return false; last = k; return true; }
  window.PFFlat = { boot: boot, state: () => ({ D: D, ui: ui, busy: busy }) };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
