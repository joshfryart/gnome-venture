// The Red Fox puzzle fight (5x5) measured on phones. node tests/pffox.js BASE GAME [SHOTDIR]   (tests/pffox.sh installs, makes the player and deals the fight; nothing is posted here)
//  rig     the fox as the game draws it: the fight engine's rig
//  still   no rig for the fox (its entry taken out of fightrigs.js on the way to the page): the still picture, the gnome still rigged
//  upload  uploads/creatures/red-fox.png is there (1536x1024) and the actors are parked, as pftable.js does on a slow phone (sessionStorage pftslow): the uploaded picture is what shows
//  upload+rig (one size)  the same picture with the rig running: the rig is what shows, the picture lies hidden behind it
//  rig404 (one size)  the fox has a rig but its sheet answers 404: the still picture must show (3.0.10; before, an invisible fox), the gnome still rigged
//  rig404me (one size)  the gnome's sheet answers 404: his still picture shows, the fox still rigged
//  off     pfight_table 0 (one size): the old v1 board
// Each case prints its boxes as x,y wxh in CSS px, then checks (1 px): board, fox and gnome inside the screen, the board inside its stage, no sideways scroll, no page error.
// "fox" and "gnome" are what is DRAWN (the opaque part of the picture or of the rig's sheet at rest, laid on the element as placed); a missing or empty box is a FAIL.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs'), path = require('path');
const [base, game, shots] = process.argv.slice(2);
const setv = (k, v) => execFileSync('php', ['-r', '$p=new PDO("sqlite:".$argv[1]); $p->prepare("INSERT OR REPLACE INTO settings (name,value) VALUES (?,?)")->execute([$argv[2],$argv[3]]);', path.join(game, 'data/game.sqlite'), k, v]);
const VIEWS = [[320, 568, 2], [360, 640, 3], [390, 664, 3], [412, 915, 2.625], [740, 360, 3]], MID = [[390, 664, 3]];
let fails = 0;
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
  return { table, track: !!root && root.classList.contains('pf-track'), slug: cfg ? JSON.parse(cfg.textContent).slug : null, name: (document.querySelector('.pfc-top .pfc-fname b') || {}).textContent, grid: dj.w + 'x' + dj.h,
    pic: pic ? pic.src : '', board: box(document.querySelector('#pfight .pfb-board')), stage: box(document.querySelector('#pfight .pfv-bwrap')), foe, me,
    iw: innerWidth, ih: innerHeight, sw: document.documentElement.scrollWidth, sy: Math.round(scrollY) };
};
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

  const one = async (state, [w, h, dpr]) => {
    let n404 = 0; const tag = `${w}x${h} ${state}`, errs = [], table = state !== 'off';
    const c = await br.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: dpr, isMobile: true, hasTouch: true, storageState: signed, serviceWorkers: 'block' });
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
      await p.waitForTimeout(3000);   // pftable.js reads the standing rigs up to 2.6 s in and fits again
      const m = await p.evaluate(measure);
      if (shots) await p.screenshot({ path: path.join(shots, `fox-${w}x${h}-${state}.png`) }).catch(() => {});
      const V = { l: 0, t: 0, r: w, b: h, w, h }, foe = m.foe && m.foe.r, me = m.me && m.me.r, pct = (r) => r ? `${Math.round(r.w / w * 100)}%x${Math.round(r.h / h * 100)}%` : '-';
      console.log(`size ${tag}: board ${bx(m.board)} | fox(${m.foe ? m.foe.how : '-'}) ${bx(foe)} | gnome(${m.me ? m.me.how : '-'}) ${bx(me)} | stage ${bx(m.stage)} | of the screen: board ${pct(m.board)}, fox ${pct(foe)} | page ${m.sw}/${w} scrollY ${m.sy}`);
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
    } catch (e) { say(false, `${tag}: could not be measured`, String(e).split('\n')[0].slice(0, 200)); }
    say(!errs.length, `${tag}: no page error`, errs.join(' | '));
    await c.close();
  };
  const run = async (jobs) => { const q = jobs.slice(); await Promise.all([0, 1, 2].map(async () => { while (q.length) await one(...q.shift()); })); };

  await run([...VIEWS.map(v => ['rig', v]), ...VIEWS.map(v => ['still', v]), ...MID.map(v => ['rig404', v]), ...MID.map(v => ['rig404me', v])]);
  fs.mkdirSync(path.join(game, 'uploads/creatures'), { recursive: true }); fs.copyFileSync(path.join(game, 'data/red-fox-upload.png'), path.join(game, 'uploads/creatures/red-fox.png'));
  await run([...VIEWS.map(v => ['upload', v]), ...MID.map(v => ['upload+rig', v])]);
  fs.unlinkSync(path.join(game, 'uploads/creatures/red-fox.png')); setv('pfight_table', '0');
  await run(MID.map(v => ['off', v]));
  await br.close();
  console.log(`pffox: done, ${fails} failed`);
})().catch(e => { console.log('FAIL pffox stopped: ' + String(e).split('\n')[0]); process.exit(1); });
