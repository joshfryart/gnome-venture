// The Red Fox puzzle fight (5x5) measured on phones. node tests/pffox.js BASE GAME [SHOTDIR]   (tests/pffox.sh installs, makes the player and deals the fight; nothing is posted here). ONLY=text runs only the cases whose name holds it, such as ONLY=390x844; DPR=phone draws at each phone's own pixel ratio (sharp pictures, far slower without a graphics card), otherwise 1: every size here is in CSS px
//  rig     the fox as the game draws it: the fight engine's rig
//  still   no rig for the fox (its entry taken out of fightrigs.js on the way to the page): the still picture, the gnome still rigged
//  upload  uploads/creatures/red-fox.png is there (1536x1024) and the actors are parked, as pftable.js does on a slow phone (sessionStorage pftslow): the uploaded picture is what shows
//  upload+rig (one size)  the same picture with the rig running: the rig is what shows, the picture lies hidden behind it
//  rig404 (one size)  the fox has a rig but its sheet answers 404: the still picture must show (3.0.10; before, an invisible fox), the gnome still rigged
//  rig404me (one size)  the gnome's sheet answers 404: his still picture shows, the fox still rigged
//  off     pfight_table 0 (one size): the old v1 board
//  turned  (412x915) the phone is turned sideways and back in the middle of the fight
//  tap     (412x915) a hand piece is picked and a lit cell tapped by touch at its visual centre: the piece must lie in that cell. No move is posted (checked), so the shared fight stays as dealt
// Layout: a tall upright phone (ABOVE) has the gnome and the fox standing above the board (root class pft-above) and a board at least 80% of the stage wide; the BESIDE sizes keep them beside it.
//  412x780 is in neither list: it is held to whichever of the two layouts its class says.
// Each case prints its boxes as x,y wxh in CSS px, then checks (1 px): board, fox and gnome inside the screen, the board inside its stage, no sideways scroll, no page error.
// "fox" and "gnome" are what is DRAWN (the opaque part of the picture or of the rig's sheet at rest, laid on the element as placed); a missing or empty box is a FAIL.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const [base, game, shots] = process.argv.slice(2);
const setv = (k, v) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1]); $p->prepare("INSERT OR REPLACE INTO settings (name,value) VALUES (?,?)")->execute([$argv[2],$argv[3]]);', path.join(game, 'data/game.sqlite'), k, v]);
const VIEWS = [[320, 568, 2], [360, 640, 3], [390, 664, 3], [412, 915, 2.625], [740, 360, 3]], MID = [[390, 664, 3]], TALL = [390, 844, 3], EDGE = [412, 780, 2.625];
const ABOVE = ['412x915', '390x844'], BESIDE = ['320x568', '360x640', '390x664', '740x360'];
const T0 = Date.now(); let fails = 0;
const say = (ok, what, more) => { if (!ok) fails++; console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}${more ? ' ' + more : ''}`); };

// ---- in the page
const measure = async () => {
  const R = (b) => ({ l: b.left, t: b.top, r: b.right, b: b.bottom, w: b.width, h: b.height });
  const box = (e) => e && e.getClientRects().length ? R(e.getBoundingClientRect()) : null;
  const load = (src) => new Promise((ok) => { const i = new Image(); i.onload = () => ok(i); i.onerror = () => ok(null); i.src = src; });
  // the opaque part of a picture of cols x rows frames laid over each other (first: the first frame alone), as fractions of a frame
  const opaque = async (src, cols, rows, first) => {
    const im = await load(src); if (!im || !im.naturalWidth) return null;
    const W = im.naturalWidth, H = im.naturalHeight, fw = W / cols, fh = H / rows, cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    const x = cv.getContext('2d'); x.drawImage(im, 0, 0); const d = x.getImageData(0, 0, W, H).data; let l = 1e9, t = 1e9, r = -1, b = -1;
    for (let j = 0; j < H; j++) for (let i = 0; i < (first ? fw : W); i++) if (d[(j * W + i) * 4 + 3] > 24) { const a = i % fw, c = j % fh; if (a < l) l = a; if (a > r) r = a; if (c < t) t = c; if (c > b) b = c; }
    return r < 0 ? null : { l: l / fw, t: t / fh, r: (r + 1) / fw, b: (b + 1) / fh, ratio: fw / fh };
  };
  const lay = (q, o, flip) => { const l = flip ? 1 - o.r : o.l, r = flip ? 1 - o.l : o.r; return R(new DOMRect(q.left + l * q.width, q.top + o.t * q.height, (r - l) * q.width, (o.b - o.t) * q.height)); };
  const visible = (e) => { for (let a = e; a; a = a.parentElement) if (+getComputedStyle(a).opacity === 0) return false; const c = getComputedStyle(e); return c.visibility !== 'hidden' && c.display !== 'none'; };
  const rig = async (sel) => {
    const act = document.querySelector(sel), body = act && act.querySelector('.fe-body'), spr = act && act.querySelector('.fe-spr'); if (!body || !spr || !visible(body)) return null;
    const pt = [...act.querySelectorAll('.fe-part')].find(e => e.style.backgroundImage); if (!pt) return null;
    const o = await opaque(pt.style.backgroundImage.replace(/^url\(["']?|["']?\)$/g, ''), Math.round(parseFloat(pt.style.backgroundSize) / 100), 2);
    return o && { how: 'rig', r: lay(body.getBoundingClientRect(), o, /scaleX\(-1\)/.test(spr.style.transform)) };
  };
  const still = async (holder, strip) => {
    const im = holder && holder.querySelector('img'); if (!im || !visible(im) || !im.complete || !im.naturalWidth) return null;
    const n = strip ? 8 : 1, o = await opaque(im.currentSrc || im.src, n, 1, n > 1); if (!o) return null;
    let q = im.getBoundingClientRect(); q = new DOMRect(q.left, q.top, q.width / n, q.height);
    if (!strip && /contain/.test(getComputedStyle(im).objectFit)) {   // letterboxed in its box (pictures sit on the bottom edge on the stage, in the middle in the old look)
      const s = Math.min(q.width / o.ratio, q.height), w = s * o.ratio, py = parseFloat(getComputedStyle(im).objectPosition.split(' ')[1]) / 100;
      q = new DOMRect(q.left + (q.width - w) / 2, q.top + (q.height - s) * (py >= 0 ? py : .5), w, s);
    }
    return { how: 'still', src: im.src, r: lay(q, o, false) };
  };
  const avF = document.querySelector('.pfc-top .pfc-foe .pfc-av'), avM = document.querySelector('.pfc-top .pfc-me .pfc-av'), stand = document.querySelector('.pft-gnome'), table = !!document.querySelector('#pfight.pf-table.pft-built');
  const foe = await rig('.pft-act-foe') || await still(avF, false);
  const me = await rig('.pft-act-me') || (table ? await still(stand, stand && stand.classList.contains('pft-strip')) : await still(avM, avM && avM.classList.contains('pfc-g25')));
  const cfg = document.getElementById('pft-cfg'), root = document.getElementById('pfight'), dj = JSON.parse(document.getElementById('pf-data').textContent), pic = avF && avF.querySelector('img');
  const cards = [...document.querySelectorAll('.pfc-top .pfc-me, .pfc-top .pfc-foe .pfc-fname, .pfc-top .pf-bars')].map(box).filter(Boolean);   // the two top cards: his, and the creature's name over its health bar
  return { above: !!root && root.classList.contains('pft-above'), cards, table, track: !!root && root.classList.contains('pf-track'), slug: cfg ? JSON.parse(cfg.textContent).slug : null, name: (document.querySelector('.pfc-top .pfc-fname b') || {}).textContent, grid: dj.w + 'x' + dj.h,
    pic: pic ? pic.src : '', board: box(document.querySelector('#pfight .pfb-board')), stage: box(document.querySelector('#pfight .pfv-bwrap')), foe, me,
    iw: innerWidth, ih: innerHeight, sw: document.documentElement.scrollWidth, sy: Math.round(scrollY) };
};
// Waits until the stage has settled. pftable.js reads a standing rig 350, 1300 and 2600 ms after its sheet is in and may fit again each time (the board only for a first reading or one over 4% off),
// so with a rig: the same places for 700 ms, and 1700 ms after both the rigs and the pictures were there; without one: the same places for 500 ms. The idle breath is left out (the placing is read, not the boxes).
const settled = (wantRig) => new Promise((ok) => {
  const t00 = performance.now(), root = document.getElementById('pfight'); let key = null, since = 0, up = 0, frames = 0;
  const num = (v) => Math.round((parseFloat(v) || 0));
  const look = () => {
    const now = performance.now(), b = document.querySelector('#pfight .pfb-board'), s = document.querySelector('#pfight .pfv-bwrap'), fe = document.querySelector('.pft-fe'), im = [...document.querySelectorAll('.pfc-top .pfc-av img, .pft-gnome img')];
    const rig = !!document.querySelector('.pft-act-foe, .pft-act-me'), ready = (!wantRig || rig) && im.every(i => i.complete) && !root.classList.contains('pf-playing') && !document.querySelector('.pft-flying, .pfb-cell.pft-wait') && (!root.classList.contains('pft-built') || !!document.querySelector('.pft-pcs .pft-pc'));   // the creature's opening piece lies on the board: before that the board can still be standing low
    const q = [b, s, ...im].map(e => { if (!e) return '-'; const r = e.getBoundingClientRect(); return [r.left, r.top, r.width, r.height].map(Math.round).join(); });
    if (fe) for (const id of ['me', 'foe']) q.push(['tx', 'ty'].map(k => num(fe.style.getPropertyValue(`--pft-${k}-${id}`))).join() + ',' + num(100 * parseFloat(fe.style.getPropertyValue(`--pft-s-${id}`))));
    const k = q.join('|'); if (!ready) up = 0; else if (!up) up = now;
    // on a busy machine a transition can stand still between two frames: counted in drawn frames too, and nothing on the board (or around it) may still be on its way
    const moving = b && document.getAnimations().some(a => { const e = a.effect && a.effect.target; return e && (e === b || e.contains(b)) && (a.playState === 'running' || a.pending) && a.effect.getComputedTiming().endTime < Infinity; });
    if (k !== key || !ready || moving) { key = k; since = now; frames = 0; } else frames++;
    if (up && frames >= 10 && now - since >= (rig ? 700 : 500) && now - up >= (rig ? 1700 : 500)) return ok(Math.round(now - t00));
    if (now - t00 > 15000) return ok(-1);
    requestAnimationFrame(look);
  };
  look();
});
const clear = (a, b) => a.r <= b.l + 1 || a.l >= b.r - 1 || a.b <= b.t + 1 || a.t >= b.b - 1;
const f1 = (n) => Math.round(n * 10) / 10;
const bx = (r) => r ? `${f1(r.l)},${f1(r.t)} ${f1(r.w)}x${f1(r.h)}` : 'none';
const some = (r) => !!r && r.w > 1 && r.h > 1;
const inside = (a, s) => some(a) && some(s) && a.l >= s.l - 1 && a.t >= s.t - 1 && a.r <= s.r + 1 && a.b <= s.b + 1;

(async () => {
  const br = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  // one sign-in for every case
  const c0 = await br.newContext(), p0 = await c0.newPage(); await p0.goto(base + '/login.php'); await p0.fill('input[name=username]', 'sprout'); await p0.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p0.waitForNavigation(), p0.press('input[name=password]', 'Enter')]); const signed = await c0.storageState(); await c0.close();
  const rigs = fs.readFileSync(path.join(game, 'assets/fightrigs.js'), 'utf8'), noFox = rigs.replace(/"red-fox":/g, '"no-red-fox":');
  say(noFox !== rigs, 'fightrigs.js has a red-fox rig to take out (the still cases)');

  // a pick and a tap, both by touch, on the first and on the last lit cell (opposite ends of the board), Undo in between
  const tapTest = async (p, tag) => {
    const posts = []; p.on('request', r => { if (r.method() === 'GET') return;   // the two questions a pick asks (what a cell is worth, what the plan does) only read
      const d = (/name="do"\s+(\w+)/.exec((r.postDataBuffer() || '').toString()) || [])[1]; if (d !== 'pfb_preview' && d !== 'pfb_cells') posts.push(`${r.method()} ${r.url().replace(base, '')} ${d || '?'}`); });
    const mid = async (sel, n = 0) => { const b = await p.locator(sel).nth(n).boundingBox(); if (!b) throw new Error('nothing to tap: ' + sel); await p.touchscreen.tap(b.x + b.width / 2, b.y + b.height / 2); return [b.x + b.width / 2, b.y + b.height / 2]; };
    const lits = () => p.evaluate(() => [...document.querySelectorAll('#pfb-board .pfb-lit')].map(c => ({ x: +c.dataset.x, y: +c.dataset.y, l: c.offsetLeft, t: c.offsetTop, w: c.getBoundingClientRect().width })));
    const pick = async (n) => { await mid('#pf-hand .pf-tile', n); await p.waitForFunction(() => document.querySelector('#pfb-board .pfb-lit'), null, { timeout: 2500 }).catch(() => {}); return lits(); };
    let n = 0, lit = []; const tiles = await p.locator('#pf-hand .pf-tile').count();
    for (; n < tiles; n++) { lit = await pick(n); if (lit.length) break; }
    say(lit.length > 1, `${tag}: a picked hand piece lights cells on the board`, `(piece ${n + 1} of ${tiles}, ${lit.length} cells)`); if (!lit.length) return;
    for (const end of ['first', 'last']) {
      if (end === 'last') { await mid('#pf-undo'); await p.waitForFunction(() => !document.querySelector('#pfb-board .pfb-planned')); lit = await pick(n); }
      await p.evaluate(settled, true);
      const i = end === 'first' ? 0 : lit.length - 1, c = lit[i], at = await mid('#pfb-board .pfb-lit', i);
      await p.waitForFunction(() => document.querySelector('#pfb-board .pfb-planned') && document.querySelector('.pft-pcs .pft-pc.ghost:not(.pft-flying)'), null, { timeout: 5000 }).catch(() => {});
      await p.evaluate(settled, true);
      // the planned cell has no column and row of its own: its place on the untilted plane is matched to the lit cells', which have; the piece as drawn must also stand where the tap was
      const g = await p.evaluate(() => { const a = [...document.querySelectorAll('#pfb-board .pfb-planned')], d = document.querySelector('.pft-pcs .pft-pc.ghost'), r = d && d.getBoundingClientRect(); return { n: a.length, l: a[0] && a[0].offsetLeft, t: a[0] && a[0].offsetTop, d: r && [r.left + r.width / 2, r.top + r.height / 2] }; });
      const hit = g.n === 1 && lit.find(q => Math.abs(q.l - g.l) <= 1 && Math.abs(q.t - g.t) <= 1), off = g.d ? Math.hypot(g.d[0] - at[0], g.d[1] - at[1]) : 1e9;
      say(!!hit && hit.x === c.x && hit.y === c.y, `${tag}: the ${end} lit cell tapped at its centre, the piece lies in it`, `(tapped column ${c.x + 1} row ${c.y + 1} at ${at.map(f1)}, the piece is in ${hit ? `column ${hit.x + 1} row ${hit.y + 1}` : g.n ? 'another cell' : 'no cell'})`);
      say(off <= c.w / 2, `${tag}: the piece is drawn where the tap was`, g.d ? `(${f1(off)} px off, a cell is ${f1(c.w)} wide)` : '(no piece drawn)');
      if (shots) await p.screenshot({ path: path.join(shots, `fox-${tag.replace(/ /g, '-')}-${end}.png`) }).catch(() => {});
    }
    say(!posts.length, `${tag}: only read-only previews were asked for, no move was posted`, posts.join('; '));
  };

  const one = async (state, [w, h, dpr], tapIt) => {
    let n404 = 0; const size = `${w}x${h}`, tag = `${w}x${h} ${tapIt ? 'tap' : state}`, errs = [], table = state !== 'off';
    const c = await br.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: process.env.DPR === 'phone' ? dpr : 1, isMobile: true, hasTouch: true, storageState: signed, serviceWorkers: 'block' });
    try {
      const p = await c.newPage(); p.setDefaultTimeout(20000);
      p.on('pageerror', e => { if (!/Transition was aborted/.test(String(e))) errs.push(String(e).slice(0, 160)); });   // a view transition cut short by an emulated phone: site-wide
      if (state === 'still') await p.route(/\/fightrigs\.js/, r => r.fulfill({ contentType: 'application/javascript', body: noFox }));
      const lost = { rig404: /\/rig-red-fox\.png/, rig404me: /\/(gnome_parts\.php|rig-gnome\.png)/ }[state];
      if (lost) await p.route(lost, r => { n404++; return r.fulfill({ status: 404, contentType: 'text/plain', body: 'gone' }); });
      if (state === 'upload') await p.addInitScript(() => { try { sessionStorage.setItem('pftslow', '1'); } catch (e) {} });
      await p.goto(base + '/adventure.php', { waitUntil: 'load' });
      await p.waitForFunction((t) => { const f = document.getElementById('pfight'); return f && f.dataset.mode === 'board' && !f.classList.contains('pf-playing') && (!t || document.querySelector('#pfight.pft-built .pft-stage .pft-pcs')); }, table).catch(() => errs.push(table ? 'the table never built' : 'the fight never showed'));
      if (state === 'rig' || state === 'upload+rig') await p.waitForSelector('.pft-act-foe', { state: 'attached' }).catch(() => {});   // no rig: caught below
      if (await p.evaluate(settled, table && state !== 'upload') < 0) errs.push('the layout did not settle in 15 s');
      if (tapIt) { await tapTest(p, tag); return; }
      const m = await p.evaluate(measure);
      if (shots) await p.screenshot({ path: path.join(shots, `fox-${w}x${h}-${state}.png`) }).catch(() => {});
      const V = { l: 0, t: 0, r: w, b: h, w, h }, foe = m.foe && m.foe.r, me = m.me && m.me.r, pct = (r) => r ? `${Math.round(r.w / w * 100)}%x${Math.round(r.h / h * 100)}%` : '-';
      console.log(`size ${tag}: board ${bx(m.board)} | fox(${m.foe ? m.foe.how : '-'}) ${bx(foe)} | gnome(${m.me ? m.me.how : '-'}) ${bx(me)} | stage ${bx(m.stage)} | of the screen: board ${pct(m.board)}, fox ${pct(foe)} | page ${m.sw}/${w} scrollY ${m.sy}${table ? ` | actors ${m.above ? 'above' : 'beside'}, board ${m.board && m.stage ? Math.round(m.board.w / m.stage.w * 100) : '-'}% of the stage` : ''}`);
      const bad = [];
      if (table && m.slug !== 'red-fox') bad.push('creature ' + m.slug); if (!/red fox/i.test(m.name || '')) bad.push('name ' + m.name); if (m.grid !== '5x5') bad.push('grid ' + m.grid);
      if (m.table !== table || m.track !== table) bad.push(`table ${m.table} track ${m.track}`);
      const want = { rig: 'rig rig', still: 'still rig', upload: 'still still', 'upload+rig': 'rig rig', rig404: 'still rig', rig404me: 'rig still', off: 'still still' }[state], got = `${m.foe ? m.foe.how : 'none'} ${m.me ? m.me.how : 'none'}`;
      if (got !== want) bad.push(`fox and gnome drawn as ${got}, want ${want}`);
      if (lost && !n404) bad.push('the sheet was never asked for: nothing was tested');
      if (/uploads\/creatures\/red-fox\.png/.test(m.pic) !== /^upload/.test(state)) bad.push('picture ' + m.pic);
      say(!bad.length, `${tag}: a 5x5 Red Fox fight in this state`, bad.join('; '));
      const out = [];
      for (const [n, r] of [['board', m.board], ['fox', foe], ['gnome', me]]) { if (!some(r)) out.push(n + ' missing or empty'); else if (!inside(r, V)) out.push(`${n} off the screen (${bx(r)})`); }
      if (!some(m.stage)) out.push('stage missing or empty'); else if (some(m.board) && !inside(m.board, m.stage)) out.push(`board out of its stage (board ${bx(m.board)}, stage ${bx(m.stage)})`);
      if (m.sw > w || m.iw !== w) out.push(`sideways scroll: page ${m.sw}, window ${m.iw}, screen ${w}`);   // against the screen asked for: a phone widens innerWidth for a page that is too wide
      say(!out.length, `${tag}: board, fox and gnome on the screen, the board in its stage, no sideways scroll`, out.join('; '));
      const have = some(m.board) && some(m.stage) && some(foe) && some(me);
      if (ABOVE.includes(size) && (state === 'rig' || state === 'still')) say(m.above, `${tag}: tall upright phone, the root has pft-above`);
      if (table && BESIDE.includes(size)) say(!m.above, `${tag}: the root does not have pft-above`);
      if (table && have && (ABOVE.includes(size) ? state === 'rig' || state === 'still' : !BESIDE.includes(size) && m.above)) {
        say(m.board.w >= m.stage.w * .8, `${tag}: the board is at least 80% of the stage wide`, `(${f1(m.board.w)} of ${f1(m.stage.w)}, ${Math.round(m.board.w / m.stage.w * 100)}%)`);
        const no = [], cb = Math.max(...m.cards.map(c => c.b)); if (!m.cards.length) no.push('no top cards found');
        for (const [n, r] of [['fox', foe], ['gnome', me]]) { if (!clear(r, m.board)) no.push(`${n} over the board (${bx(r)}, board ${bx(m.board)})`); if (!inside(r, m.stage)) no.push(`${n} out of the stage (${bx(r)}, stage ${bx(m.stage)})`); if (r.h < 48) no.push(`${n} ${f1(r.h)} px high`); if (r.t < cb - 1) no.push(`${n} under the top cards (top ${f1(r.t)}, cards end ${f1(cb)})`); }
        if (Math.abs(foe.b - me.b) > 2) no.push(`feet not on one line (fox ${f1(foe.b)}, gnome ${f1(me.b)})`);
        if (m.above) for (const [n, r] of [['fox', foe], ['gnome', me]]) if (r.b > m.board.t + 1) no.push(`${n} not above the board (feet ${f1(r.b)}, board top ${f1(m.board.t)})`);
        say(!no.length, `${tag}: fox and gnome clear of the board and the top cards, in the stage, on one line, 48 px or more high`, no.join('; '));
      } else if (table && have && !ABOVE.includes(size)) {
        const no = []; if (me.r > m.board.l + 1) no.push(`gnome ${bx(me)}`); if (foe.l < m.board.r - 1) no.push(`fox ${bx(foe)}`); for (const [n, r] of [['gnome', me], ['fox', foe]]) if (r.b <= m.board.t || r.t >= m.board.b) no.push(`${n} not level with the board`);
        say(!no.length, `${tag}: the gnome stands left of the board, the fox right of it`, no.length ? no.join('; ') + `; board ${bx(m.board)}` : '');
      }
    } catch (e) { say(false, `${tag}: could not be measured`, String(e).split('\n')[0].slice(0, 200)); }
    finally { say(!errs.length, `${tag}: no page error`, errs.join(' | ')); await c.close(); }
  };
  // the phone is turned sideways in the middle of a fight and back: sideways everything stands where it does on a page opened sideways, upright again the actors are above the board
  const turnTest = async () => {
    const c = await br.newContext({ viewport: { width: 412, height: 915 }, isMobile: true, hasTouch: true, storageState: signed, serviceWorkers: 'block' }), errs = [];
    try {
      const p = await c.newPage(); p.setDefaultTimeout(20000); p.on('pageerror', e => { if (!/Transition was aborted/.test(String(e))) errs.push(String(e).slice(0, 160)); });
      const ready = async () => { await p.waitForSelector('.pft-act-foe', { state: 'attached' }); if (await p.evaluate(settled, true) < 0) errs.push('the layout did not settle in 15 s'); };
      const see = async (name) => { const m = await p.evaluate(measure); m.actb = await p.evaluate(() => document.getElementById('pfight').style.getPropertyValue('--pft-actb')); if (shots) await p.screenshot({ path: path.join(shots, `fox-turned-${name}.png`) }).catch(() => {}); return m; };
      const boxes = (m) => `board ${bx(m.board)} | fox ${bx(m.foe && m.foe.r)} | gnome ${bx(m.me && m.me.r)}`;
      await p.goto(base + '/adventure.php', { waitUntil: 'load' }); await ready(); const up = await see('1-upright');
      await p.setViewportSize({ width: 915, height: 412 }); await p.waitForTimeout(600); await ready(); const side = await see('2-sideways');
      await p.reload({ waitUntil: 'load' }); await ready(); const fresh = await see('3-sideways-fresh');
      await p.setViewportSize({ width: 412, height: 915 }); await p.waitForTimeout(600); await ready(); const back = await see('4-upright-again');
      console.log(`size turned: upright ${boxes(up)}\nsize turned: sideways ${boxes(side)}\nsize turned: opened sideways ${boxes(fresh)}\nsize turned: upright again ${boxes(back)}`);
      say(up.above && back.above && !!up.actb && !!back.actb, 'turned: upright before and after, the actors are above the board');
      say(!side.above && !side.actb && !fresh.above, 'turned: sideways, nothing of the tall layout is left', `(class ${side.above}, --pft-actb "${side.actb}")`);
      const far = (a, b, t) => !some(a) || !some(b) || ['l', 't', 'r', 'b'].some(k => Math.abs(a[k] - b[k]) > t), no = [];   // the actors breathe: 4 px
      for (const [when, a, b] of [['sideways', side, fresh], ['upright again', back, up]]) { if (far(a.board, b.board, 1.5)) no.push(`${when}: board`); if (far(a.foe && a.foe.r, b.foe && b.foe.r, 4)) no.push(`${when}: fox`); if (far(a.me && a.me.r, b.me && b.me.r, 4)) no.push(`${when}: gnome`); }
      say(!no.length, 'turned: board, fox and gnome stand where a freshly opened page has them', no.join('; '));
    } catch (e) { say(false, 'turned: could not be measured', String(e).split('\n')[0].slice(0, 200)); }
    finally { say(!errs.length, 'turned: no page error', errs.join(' | ')); await c.close(); }
  };
  const ONLY = process.env.ONLY || '', on = (s, [w, h]) => `${w}x${h} ${s}`.includes(ONLY);
  const run = async (jobs) => { const q = jobs.filter(j => on(...j)); await Promise.all([0, 1, 2].map(async () => { while (q.length) await one(...q.shift()); })); };

  await run([...[...VIEWS, TALL, EDGE].map(v => ['rig', v]), ...[...VIEWS, TALL].map(v => ['still', v]), ...MID.map(v => ['rig404', v]), ...MID.map(v => ['rig404me', v])]);
  fs.mkdirSync(path.join(game, 'uploads/creatures'), { recursive: true }); fs.copyFileSync(path.join(game, 'data/red-fox-upload.png'), path.join(game, 'uploads/creatures/red-fox.png'));
  await run([...VIEWS.map(v => ['upload', v]), ...MID.map(v => ['upload+rig', v])]);
  fs.unlinkSync(path.join(game, 'uploads/creatures/red-fox.png')); 
  if (on('tap', [412, 915])) await one('rig', [412, 915, 2.625], true);
  if (on('turned', [412, 915])) await turnTest();
  setv('pfight_table', '0');
  await run(MID.map(v => ['off', v]));
  await br.close();
  console.log(`pffox: done, ${fails} failed, ${Math.round((Date.now() - T0) / 1000)} s`);
})().catch(e => { console.log('FAIL pffox stopped: ' + String(e).split('\n')[0]); process.exit(1); });
