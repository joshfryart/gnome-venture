// 2.9.82: the dock's Trail strip is always open on a Trail walk (landscape), and the Sneak / Hunt tiles show when they are in use.
// 2.9.94: "the map clear of it" = the map's bottom reaches at most half of the strip's height under the strip's top (it was: not under it at all).
//   node tests/dock_trail_strip.js BASE GAMEDIR   (tests/dock_trail_strip.sh sets it up; tests/dock_trail_strip.php walk|fight arranges the walk)
// Each check: arrange (a fresh walk, a logged-in phone or desktop), act (load, tap), assert (what the dock and the page show).
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const arrange = (mode) => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'dock_trail_strip.php'), game, mode]).toString().trim();
const TILE = '.dockroot .dockslip:not(.dk-ghost) .dk-tile';
async function state(p) {
  return p.evaluate((TILE) => {
    const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, w: q.width, h: q.height }; };
    const tiles = [...document.querySelectorAll(TILE)].map(e => ({ label: e.getAttribute('aria-label'), pressed: e.getAttribute('aria-pressed'), on: e.classList.contains('dk-pressed'), mark: !!e.querySelector('.dk-onmark'), dis: e.getAttribute('aria-disabled') === 'true', ...box(e) }));
    const gname = document.querySelector('.dockroot .dockslip:not(.dk-ghost) .dk-gname');
    const view = document.querySelector('.tmwrap .tmview') || document.querySelector('.tmwrap');
    const pageBtn = m => { const b = document.querySelector('.trailfoot form:has(input[name="mode"][value="' + m + '"]) button'); return b ? { pressed: b.getAttribute('aria-pressed'), text: b.textContent.replace(/\s+/g, ' ').trim(), on: b.classList.contains('stanceon') } : null; };
    const trail = document.querySelector('.dockroot button[data-act="R"]');
    return { tiles, name: gname ? gname.textContent : '', top: Math.min(...tiles.map(t => t.t), gname ? box(gname).t : 1e9), map: view ? box(view) : null,
      stripH: parseFloat(document.body.style.getPropertyValue('--dock-strip-h')) || 0, pin: document.body.classList.contains('dock-pinstrip'),
      sneak: pageBtn('sneak'), hunt: pageBtn('hunt'), trailExpanded: trail ? trail.getAttribute('aria-expanded') : null, trailLabel: trail ? trail.getAttribute('aria-label') : null, swaps: window.__sw || 0 };
  }, TILE);
}
const tile = (s, l) => s.tiles.find(t => t.label === l);
async function login(b, w, h, touch) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.addInitScript(() => { window.__sw = 0; document.addEventListener('gv:swapped', () => { window.__sw++; }); });
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
// waits on what the tap should lead to (a busy CI runner can take seconds for an in-place swap), never on a fixed time alone
async function settle(p, cond, arg) {
  await p.waitForLoadState('networkidle').catch(() => {});
  await p.waitForFunction(cond || (() => document.readyState === 'complete' && document.body.classList.contains('dock-ready')), arg, { timeout: 20000 }).catch(() => {});
  await p.waitForTimeout(300);
}
const stanceIs = ([m, on]) => { const b = document.querySelector('.trailfoot form:has(input[name="mode"][value="' + m + '"]) button'), t = document.querySelector('.dockroot .dockslip:not(.dk-ghost) .dk-tile[aria-label="' + (on ? (m === 'sneak' ? 'Sneaking' : 'Hunting') : (m === 'sneak' ? 'Sneak' : 'Hunt')) + '"]');
  return document.readyState === 'complete' && document.body.classList.contains('dock-ready') && !!b && b.getAttribute('aria-pressed') === String(on) && !!t && t.getAttribute('aria-pressed') === String(on); };
async function tap(p, label, stance) { await p.locator(TILE + '[aria-label="' + label + '"]').first().click(); await p.waitForTimeout(150); await settle(p, stance ? stanceIs : null, stance); }
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const sizes = [[915, 412, true], [844, 390, true], [667, 375, true], [1280, 800, false]];
  for (let i = 0; i < sizes.length; i++) {
    const [w, h, touch] = sizes[i]; const tag = `[${w}x${h}]`;
    arrange('walk');
    const { c, p, errs } = await login(b, w, h, touch);
    // Act: open the walk
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await settle(p, () => document.readyState === 'complete' && document.body.classList.contains('dock-ready') && document.querySelectorAll('.dockroot .dockslip .dk-tile').length > 0);
    let s = await state(p);
    // Assert: open on load, the map clear of it, finger-sized tiles, the stances off
    ck(`${tag} the Trail strip is open on load (On the Trail, 7 tiles)`, s.name === 'On the Trail' && s.tiles.length === 7 && s.trailExpanded === 'true', { name: s.name, n: s.tiles.length, ex: s.trailExpanded });
    ck(`${tag} the page makes room for it (--dock-strip-h)`, s.pin && s.stripH > 20, s.stripH);
    // 2.9.94 (owner): the map may run under the top of the pinned strip, at most half of the strip's height (dock.css --mapw); never further
    ck(`${tag} the map is not covered: its bottom is above the strip`, s.map && s.map.b <= s.top + s.stripH / 2 + 2, { map: s.map && s.map.b, strip: s.top, h: s.stripH });
    if (touch) ck(`${tag} every tile is a 44 px finger target`, s.tiles.every(t => t.w >= 44 && t.h >= 44), s.tiles.map(t => [t.label, Math.round(t.w), Math.round(t.h)]));
    ck(`${tag} Sneak and Hunt are off: aria-pressed false, no ON mark`, ['Sneak', 'Hunt'].every(l => tile(s, l) && tile(s, l).pressed === 'false' && !tile(s, l).on && !tile(s, l).mark), s.tiles.map(t => [t.label, t.pressed]));
    ck(`${tag} Turn back is not a toggle`, tile(s, 'Turn back') && tile(s, 'Turn back').pressed === null);
    if (i === 0) {
      // a tile that opens a box (Gather): the strip stays open; closing the box leaves it open too
      await tap(p, 'Gather');
      s = await state(p); ck(`${tag} after Gather the strip is still open`, s.name === 'On the Trail' && s.tiles.length === 7);
      await p.keyboard.press('Escape'); await p.waitForTimeout(400);
      s = await state(p); ck(`${tag} after closing the Gather box the strip is still open`, s.tiles.length === 7);
      if (tile(s, 'Sights') && !tile(s, 'Sights').dis) { await tap(p, 'Sights'); s = await state(p); ck(`${tag} after Sights the strip is still open`, s.tiles.length === 7); await p.keyboard.press('Escape'); await p.waitForTimeout(400); }
      else ck(`${tag} Sights with nothing to see stays visible, greyed`, !!tile(s, 'Sights') && tile(s, 'Sights').dis);
      // a tap on the page (the map) does not close it
      await p.mouse.click(Math.round(s.map.l + 10), Math.round(s.map.t + 10)); await p.waitForTimeout(500);
      s = await state(p); ck(`${tag} a tap on the page leaves it open`, s.tiles.length === 7);
      // another menu replaces it while open; closing that menu brings the Trail strip back
      await p.locator('.dockroot button[data-m="you"]').click(); await p.waitForTimeout(500);
      s = await state(p); ck(`${tag} the You menu replaces it`, s.name !== 'On the Trail' && s.tiles.length > 0, s.name);
      ck(`${tag} the page keeps the strip's room meanwhile`, s.stripH > 20, s.stripH);
      await p.locator('.dockroot button[data-m="you"]').click(); await p.waitForTimeout(500);
      s = await state(p); ck(`${tag} closing You brings the Trail strip back`, s.name === 'On the Trail' && s.tiles.length === 7, s.name);
      // the Trail piece folds it for this walk, and unfolds it
      await p.locator('.dockroot button[data-act="R"]').click(); await p.waitForTimeout(500);
      s = await state(p); ck(`${tag} a tap on Trail folds it`, s.tiles.length === 0 && s.trailExpanded === 'false' && s.stripH === 0, { n: s.tiles.length, h: s.stripH });
      await p.reload({ waitUntil: 'networkidle' }); await settle(p);
      s = await state(p); ck(`${tag} folded stays folded after a reload (this walk)`, s.tiles.length === 0, s.tiles.length);
      await p.locator('.dockroot button[data-act="R"]').click(); await p.waitForTimeout(500);
      s = await state(p); ck(`${tag} a second tap on Trail opens it again`, s.tiles.length === 7 && s.stripH > 20);
    }
    // Sneak: in use, then off again (the page's own form, an in-place swap)
    const sw0 = s.swaps;
    await tap(p, 'Sneak', ['sneak', true]); s = await state(p);
    ck(`${tag} the strip is still open after the in-place swap`, s.swaps > sw0 && s.tiles.length === 7, { swaps: s.swaps, n: s.tiles.length });
    let t = tile(s, 'Sneaking');
    ck(`${tag} Sneak in use: tile says Sneaking, aria-pressed true, lit, ✓ ON`, t && t.pressed === 'true' && t.on && t.mark, s.tiles.map(x => [x.label, x.pressed, x.on, x.mark]));
    ck(`${tag} Hunt stays off`, tile(s, 'Hunt') && tile(s, 'Hunt').pressed === 'false');
    ck(`${tag} the page's Sneak button is pressed and says Sneaking ✓ ON`, s.sneak && s.sneak.pressed === 'true' && s.sneak.on && /Sneaking/.test(s.sneak.text) && /ON/.test(s.sneak.text), s.sneak);
    await tap(p, 'Sneaking', ['sneak', false]); s = await state(p);
    ck(`${tag} tapping Sneaking again turns it off`, tile(s, 'Sneak') && tile(s, 'Sneak').pressed === 'false' && !tile(s, 'Sneak').on && s.sneak && s.sneak.pressed === 'false', s.tiles.map(x => [x.label, x.pressed]));
    // Hunt likewise
    await tap(p, 'Hunt', ['hunt', true]); s = await state(p); t = tile(s, 'Hunting');
    ck(`${tag} Hunt in use: tile says Hunting, aria-pressed true, lit, ✓ ON`, t && t.pressed === 'true' && t.on && t.mark, s.tiles.map(x => [x.label, x.pressed]));
    ck(`${tag} the page's Hunt button is pressed`, s.hunt && s.hunt.pressed === 'true' && /Hunting/.test(s.hunt.text), s.hunt);
    await tap(p, 'Hunting', ['hunt', false]); s = await state(p);
    ck(`${tag} tapping Hunting again turns it off`, tile(s, 'Hunt') && tile(s, 'Hunt').pressed === 'false' && s.hunt && s.hunt.pressed === 'false');
    await settle(p, (TILE) => { const v = document.querySelector('.tmwrap .tmview'), ts = [...document.querySelectorAll(TILE)]; return !!v && ts.length === 7 && v.getBoundingClientRect().bottom <= Math.min(...ts.map(t => t.getBoundingClientRect().top)) + (parseFloat(document.body.style.getPropertyValue('--dock-strip-h')) || 0) / 2 + 2; }, TILE);   // the page settles after the swap's messages
    s = await state(p);
    ck(`${tag} the strip is open after all that, the map clear of it`, s.tiles.length === 7 && s.map && s.map.b <= s.top + s.stripH / 2 + 2, { n: s.tiles.length, map: s.map && s.map.b, strip: s.top, h: s.stripH, pin: s.pin });
    if (i === 0) {
      // a fight: no Trail strip, the room goes
      arrange('fight');
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await settle(p);
      s = await state(p);
      ck(`${tag} a fight: no Trail strip open`, !s.tiles.some(x => x.label === 'Sneak' || x.label === 'Gather') && s.name !== 'On the Trail', { name: s.name, tiles: s.tiles.map(x => x.label) });
      ck(`${tag} a fight: no strip room`, !s.pin && s.stripH === 0, s.stripH);
      // 3.0.01: a portrait phone has the dock (corner stacks): the Trail strip is pinned as a tray above it and the page keeps room for it
      arrange('walk');
      await p.setViewportSize({ width: 412, height: 915 }); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await settle(p, () => document.readyState === 'complete');
      s = await state(p);
      ck('[412x915] portrait phone: the Trail strip is pinned as a tray, with room kept for it', s.tiles.length > 0 && s.pin && s.stripH > 0, { n: s.tiles.length, h: s.stripH, pin: s.pin });
      if (shots) await p.screenshot({ path: path.join(shots, 'trail-portrait-412.png') });
      // a portrait tablet keeps today's chrome: no dock, nothing pinned
      await p.setViewportSize({ width: 768, height: 1024 }); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await settle(p, () => document.readyState === 'complete');
      s = await state(p);
      ck('[768x1024] portrait tablet: no dock strip and no strip room', s.tiles.length === 0 && s.stripH === 0 && !s.pin, { n: s.tiles.length, h: s.stripH });
    }
    ck(`${tag} no page errors`, errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log('dock_trail_strip: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
