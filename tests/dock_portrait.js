// 3.0.01: the portrait dock (corner stacks). node tests/dock_portrait.js BASE [SHOTDIR]   (tests/dock_portrait.sh sets it up)
// Each check: arrange (a logged-in phone on a page), act (tap a piece, turn the phone), assert (what the dock and the page show).
const { chromium } = require('playwright');
const path = require('path');
const [base, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
async function login(b, w, h) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: true, isMobile: true });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
async function load(p, url) {
  await p.goto(base + url, { waitUntil: 'networkidle' });
  await p.waitForFunction(() => document.readyState === 'complete', null, { timeout: 20000 }).catch(() => {});
  await p.waitForTimeout(300);
}
async function shot(p, name) { if (shots) await p.screenshot({ path: path.join(shots, name + '.png') }); }
// tap the centre of an element through the touchscreen (what a thumb does; an open tour box must not be under it)
async function tapEl(p, sel) { const r = await p.locator(sel).first().boundingBox(); await p.touchscreen.tap(r.x + r.width / 2, r.y + r.height / 2); await p.waitForTimeout(450); }
const state = () => {
  const box = e => { const q = e.getBoundingClientRect(); return { l: Math.round(q.left), t: Math.round(q.top), r: Math.round(q.right), b: Math.round(q.bottom), w: Math.round(q.width), h: Math.round(q.height) }; };
  const root = document.getElementById('dockroot');
  const shown = s => [...document.querySelectorAll(s)].filter(e => getComputedStyle(e).display !== 'none' && e.offsetParent !== null).length;
  const dock = [...document.querySelectorAll('#dockroot .dock .dk-pc:not(.dk-ghost)')].map(e => ({ m: e.getAttribute('data-m') || '', act: e.getAttribute('data-act') || '', plate: e.id === 'dockplate', ...box(e) }));
  const tiles = [...document.querySelectorAll('#dockroot .dockslip:not(.dk-ghost) .dk-pc')].map(e => ({ lb: e.textContent.trim().slice(0, 16), ...box(e) }));
  const tray = document.querySelector('#dockroot .dockslip:not(.dk-ghost) .dk-tray');
  const pop = document.getElementById('dockpop');
  // what a tap at each piece's centre lands on (nothing of the page may cover the dock)
  const hit = dock.map(d => { const el = document.elementFromPoint((d.l + d.r) / 2, (d.t + d.b) / 2); return !!el && !!el.closest('#dockroot'); });
  return { vw: innerWidth, vh: innerHeight, on: !!root && getComputedStyle(root).display !== 'none', port: !!root && root.classList.contains('dk-port'), ready: document.body.classList.contains('dock-ready'),
    chrome: shown('header.banner') + shown('.bottombar') + shown('.statusstrip'), dock, hit, tiles, tray: tray ? box(tray) : null, pop: pop && !pop.hidden ? box(pop) : null, pageW: document.documentElement.scrollWidth,
    dockH: parseFloat(getComputedStyle(document.body).getPropertyValue('--dock-h')) || 0 };
};
const overlap = (a, b) => a.l < b.r - 1 && b.l < a.r - 1 && a.t < b.b - 1 && b.t < a.b - 1;

(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  for (const [w, h] of [[390, 844], [360, 780]]) {
    const tag = `[${w}x${h}]`;
    // Arrange: a portrait phone on the Garden
    const { c, p, errs } = await login(b, w, h);
    await load(p, '/garden.php');
    await p.evaluate(() => { const t = document.getElementById('wrentour'); if (t) t.hidden = true; });   // Wren's first-visit box is not under test here
    let s = await p.evaluate(state);
    // Assert: the dock is drawn in its portrait layout and the old chrome is gone
    ck(`${tag} the dock is drawn, portrait layout`, s.on && s.port && s.ready, s);
    ck(`${tag} header, status strip and bottom bar hidden`, s.chrome === 0, s.chrome);
    ck(`${tag} the page clears a 134 px dock`, s.dockH === 134, s.dockH);
    ck(`${tag} seven pieces: four menus, two actions, the plate`, s.dock.filter(d => d.m).length === 4 && s.dock.filter(d => d.act).length === 2 && s.dock.filter(d => d.plate).length === 1, s.dock.map(d => d.m || d.act || (d.plate ? 'plate' : '?')));
    ck(`${tag} every piece on the screen, in the bottom 140 px`, s.dock.every(d => d.l >= 0 && d.r <= s.vw && d.b <= s.vh && d.t >= s.vh - 140), s.dock);
    ck(`${tag} every piece at least 44 px each way`, s.dock.every(d => d.w >= 44 && d.h >= 44), s.dock.filter(d => d.w < 44 || d.h < 44));
    ck(`${tag} no two pieces overlap`, s.dock.every((a, i) => s.dock.every((q, j) => j <= i || !overlap(a, q))), s.dock);
    const M = k => s.dock.find(d => d.m === k);
    ck(`${tag} corner stacks: You over Hobbies at the left, Out & about over Together at the right`, M('you').b <= M('hobby').t + 2 && M('out').b <= M('tog').t + 2 && M('hobby').r < s.vw / 3 && M('tog').l > s.vw * 2 / 3, s.dock.filter(d => d.m));
    const A = k => s.dock.find(d => d.act === k), P = s.dock.find(d => d.plate);
    ck(`${tag} the middle: left action, plate, right action`, A('L').r <= P.l + 2 && P.r <= A('R').l + 2 && Math.abs((P.l + P.r) / 2 - s.vw / 2) < 4, [A('L'), P, A('R')]);
    ck(`${tag} a tap on each piece reaches the dock`, s.hit.every(Boolean), s.hit);
    ck(`${tag} no sideways overflow`, s.pageW <= s.vw, s.pageW);
    await shot(p, `dock-portrait-${w}`);
    // Act: tap You
    await tapEl(p, '#dockroot .dk-menu[data-m="you"]');
    s = await p.evaluate(state);
    // Assert: a tray of the You tiles above the dock, on the screen, finger sized, in rows
    const top = Math.min(...s.dock.map(d => d.t));
    ck(`${tag} You opens a tray of its tiles`, !!s.tray && s.tiles.length >= 4, s.tiles.length);
    ck(`${tag} the tray sits above the dock, on the screen`, s.tray && s.tray.b <= top && s.tray.t >= 0 && s.tray.l >= 0 && s.tray.r <= s.vw, [s.tray, top]);
    ck(`${tag} every tile inside the tray, at least 44 px`, s.tiles.every(t => t.l >= s.tray.l && t.r <= s.tray.r && t.t >= s.tray.t && t.b <= s.tray.b && t.w >= 44 && t.h >= 44), s.tiles);
    ck(`${tag} ${w < 380 ? 3 : 4} tiles a row`, new Set(s.tiles.filter(t => t.t === s.tiles[0].t).map(t => t.l)).size === Math.min(s.tiles.length, w < 380 ? 3 : 4), s.tiles.map(t => t.t));
    ck(`${tag} the You piece says it is open`, await p.evaluate(() => document.querySelector('#dockroot .dk-menu[data-m="you"]').getAttribute('aria-expanded') === 'true'));
    await shot(p, `dock-portrait-${w}-you`);
    // Act: a tile is a link to its page
    const href = await p.evaluate(() => { const a = document.querySelector('#dockroot .dockslip:not(.dk-ghost) a.dk-pc[href]'); return a ? a.getAttribute('href') : ''; });
    ck(`${tag} the tiles are links`, /\.php/.test(href), href);
    // Act: Out & about replaces it; a second tap closes it
    await tapEl(p, '#dockroot .dk-menu[data-m="out"]');
    s = await p.evaluate(state);
    ck(`${tag} Out & about replaces the tray`, !!s.tray && s.tiles.some(t => /World/.test(t.lb)), s.tiles.map(t => t.lb));
    await tapEl(p, '#dockroot .dk-menu[data-m="out"]');
    await p.waitForTimeout(400);
    s = await p.evaluate(state);
    ck(`${tag} a second tap closes it`, !s.tray && s.tiles.length === 0, s.tiles.length);
    // Act: tap the plate
    await tapEl(p, '#dockplate');
    await p.waitForFunction(() => { const s = document.getElementById('dockpop'); return !!s && !s.hidden; }, null, { timeout: 10000 }).catch(() => {});
    await p.waitForTimeout(300);
    s = await p.evaluate(state);
    ck(`${tag} the plate opens the status sheet above the dock, inside the screen`, s.pop && s.pop.b <= top + 2 && s.pop.t >= 0 && s.pop.l >= 0 && s.pop.r <= s.vw, [s.pop, top]);
    ck(`${tag} the sheet is one column`, await p.evaluate(() => [...document.querySelectorAll('#dockpop .dk-cols')].every(c => getComputedStyle(c).gridTemplateColumns.split(' ').length === 1)));
    await shot(p, `dock-portrait-${w}-status`);
    await p.keyboard.press('Escape'); await p.locator('#dockpop [data-popx]').click().catch(() => {}); await p.waitForTimeout(300);
    // Act: turn the phone to landscape, then back
    await p.setViewportSize({ width: h, height: w }); await p.waitForTimeout(700);
    s = await p.evaluate(state);
    ck(`${tag} turned to landscape: the landscape dock`, s.on && !s.port && s.dock.every(d => d.b <= s.vh), { port: s.port });
    await p.setViewportSize({ width: w, height: h }); await p.waitForTimeout(700);
    s = await p.evaluate(state);
    ck(`${tag} turned back: the portrait dock again`, s.on && s.port && s.dock.length === 7, { port: s.port, n: s.dock.length });
    ck(`${tag} no script errors`, errs.length === 0, errs);
    await c.close();
  }
  // a portrait tablet keeps today's chrome (header pills open the status sheet: tests/dock_sheet_portrait.js)
  {
    const { c, p, errs } = await login(b, 768, 1024);
    await load(p, '/garden.php');
    const s = await p.evaluate(state);
    ck('[768x1024] portrait tablet: no dock, the header shows', !s.on && s.chrome >= 1, s);
    ck('[768x1024] no script errors', errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log('dock_portrait: done' + (fails ? ' (' + fails + ' failed)' : ''));
  process.exit(fails ? 1 : 0);
})();
