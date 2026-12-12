// 2.9.89: the dock's status sheet in portrait: a tap on the header's pill row (clock, energy, petals) opens the same four tabs as the landscape popover,
// as a bottom sheet (assets/dock-sheet.js, loaded on the first tap; assets/dock.js builds the tabs).
//   node tests/dock_sheet_portrait.js BASE GAMEDIR [SHOTDIR]   (tests/dock_sheet_portrait.sh sets it up; SHOTDIR: screenshots, light and dark)
// Each check: arrange (a logged-in portrait phone), act (tap, switch tabs, close), assert (what the sheet and the page show).
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const SHEET = '#dockpsheet .dk-sheet';
async function login(b, w, h, touch, opt) {
  const c = await b.newContext(Object.assign({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch }, opt || {}));
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
async function load(p, url) {
  await p.goto(base + url, { waitUntil: 'networkidle' });
  await p.waitForFunction(() => document.readyState === 'complete' && !!window.gvDockSheet, null, { timeout: 20000 }).catch(() => {});
}
const isOpen = () => { const s = document.querySelector('#dockpsheet'); return !!s && !s.hidden && !!document.querySelector('#dockpsheet .dk-sheet .dk-stab'); };
const loaded = () => { const s = document.querySelector('#dockpsheet'); return !!s && !s.hidden && !document.querySelector('#dockpsheet .dk-skel'); };
async function geo(p) {
  return p.evaluate((SHEET) => {
    const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, w: q.width, h: q.height }; };
    const s = document.querySelector(SHEET); if (!s) return null;
    const body = s.querySelector('.dk-sbody');
    const vis = e => e.offsetParent !== null && getComputedStyle(e).visibility !== 'hidden';
    const tap = [...s.querySelectorAll('.dk-stab, .dk-srow.dk-go, .dk-sbtn, .dk-sdev .thb, .dk-sdev form button')].filter(vis).map(e => ({ cls: e.className, txt: e.textContent.trim().slice(0, 30), ...box(e) }));
    const outside = [...s.querySelectorAll('*')].filter(vis).filter(e => { const q = e.getBoundingClientRect(); const sb = s.getBoundingClientRect(); return q.width > 0 && (q.left < sb.left - 1 || q.right > sb.right + 1); }).map(e => e.className || e.tagName);
    return { vw: innerWidth, vh: innerHeight, sheet: box(s), role: s.getAttribute('role'), label: s.getAttribute('aria-label'), tabs: [...s.querySelectorAll('.dk-stab[role="tab"]')].map(e => ({ id: e.getAttribute('data-poptab'), sel: e.getAttribute('aria-selected'), ...box(e) })),
      x: box(s.querySelector('[data-popx]')), tap, outside, pageW: document.documentElement.scrollWidth, bodyOver: body ? body.scrollWidth - body.clientWidth : 0, scrolls: body ? getComputedStyle(body).overflowY : '',
      text: body ? body.innerText : '', cols: body ? [...body.querySelectorAll('.dk-cols')].map(c => getComputedStyle(c).gridTemplateColumns.split(' ').length) : [], anim: getComputedStyle(s).animationName,
      skelAnim: (() => { const i = s.querySelector('.dk-skel i'); return i ? getComputedStyle(i).animationName : null; })() };
  }, SHEET);
}
// the 'You' column of the Now tab: its cards' numbers (energy, health, level)
const youText = (sel) => { const h = [...document.querySelectorAll(sel + ' .dk-sbody .dk-cols > div')].find(d => (d.querySelector('h4') || {}).textContent === 'You'); return h ? h.innerText.replace(/\s+/g, ' ').trim() : ''; };
const nums = t => (t.match(/\d[\d,]*/g) || []).join(' ');
async function tapPill(p, which) { await p.locator('.userbar .hdr-pill.hdr-' + which).first().tap(); }
async function shot(p, name) { if (shots) await p.screenshot({ path: path.join(shots, name + '.png') }); }

(async () => {
  if (game) try { execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'dock_trail_strip.php'), game, 'walk']); } catch (e) { console.log('FAIL could not arrange the walk (no fight)'); fails++; }
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  let youPortrait = '';
  const sizes = [[768, 1024], [600, 960]];   // 3.0.01: a portrait phone (under 600 px wide) gets the dock itself (tests/dock_portrait.js); the pill sheet is for portrait tablets
  for (let i = 0; i < sizes.length; i++) {
    const [w, h] = sizes[i]; const tag = `[${w}x${h}]`;
    const { c, p, errs } = await login(b, w, h, true);
    let slowState = 0;
    if (i === 0) await p.route(/dockstate\.php/, async r => { slowState++; await new Promise(z => setTimeout(z, 900)); await r.continue(); });   // a slow answer: the skeleton shows meanwhile
    await load(p, '/garden.php');
    if (await p.evaluate(() => document.documentElement.getAttribute('data-theme') === 'light')) {   // a rerun on a copy left light: back to the default (dark) through the header switch's own form
      await p.evaluate(() => { const f = document.querySelector('form.themeform'); const bt = f.querySelector('.th-to-dark'); f.requestSubmit(bt); }); await p.waitForResponse(/theme\.php/, { timeout: 8000 }).catch(() => {}); await load(p, '/garden.php');
    }
    // Arrange: portrait keeps the old chrome; nothing of the sheet is loaded yet
    const pre = await p.evaluate(() => ({ dock: getComputedStyle(document.getElementById('dockroot') || document.body).display, pills: [...document.querySelectorAll('.userbar .hdr-pill')].filter(e => e.offsetParent !== null).length,
      shim: !!document.querySelector('script[src*="dock-sheet.js"]') || !!window.gvPSheet, energy: (document.querySelector('.userbar .hdr-energy') || {}).textContent || '',
      role: (document.querySelector('.userbar .hdr-energy') || { getAttribute: () => '' }).getAttribute('role'), pop: (document.querySelector('.userbar .hdr-energy') || { getAttribute: () => '' }).getAttribute('aria-haspopup') }));
    ck(`${tag} portrait: no dock, the header pills show`, pre.dock === 'none' && pre.pills >= 2, pre);
    ck(`${tag} the sheet's script is not loaded before a tap`, !pre.shim);
    ck(`${tag} the energy pill is a button that opens a dialog`, pre.role === 'button' && pre.pop === 'dialog', pre);
    // Act: tap the energy pill
    await tapPill(p, 'energy');
    await p.waitForFunction(isOpen, null, { timeout: 10000 }).catch(() => {});
    if (i === 0) {
      const sk = await p.evaluate(() => !!document.querySelector('#dockpsheet .dk-skel') && document.querySelector('#dockpsheet .dk-sbody').getAttribute('aria-busy') === 'true');
      ck(`${tag} a skeleton shows while the numbers load`, sk);
      await p.waitForTimeout(350); await shot(p, `portrait-${w}-skeleton-dark`);
    }
    await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {});
    await p.waitForTimeout(350);
    let g = await geo(p);
    ck(`${tag} the sheet opens: role=dialog, aria-label=Status`, g && g.role === 'dialog' && g.label === 'Status', g && [g.role, g.label]);
    if (i === 0) ck(`${tag} it asked dockstate.php for fresh numbers`, slowState >= 1, slowState);
    ck(`${tag} it opens on Now`, g.tabs.find(t => t.sel === 'true').id === 'now', g.tabs);
    ck(`${tag} four tabs out of a fight: Now, Pots, More (+ close)`, g.tabs.map(t => t.id).join(',') === 'now,rail,more', g.tabs.map(t => t.id));
    ck(`${tag} full width minus 16 px gutters`, Math.abs(g.sheet.l - 16) <= 1 && Math.abs(g.vw - 16 - g.sheet.r) <= 1, g.sheet);
    ck(`${tag} at most 80% of the height, on the screen`, g.sheet.h <= g.vh * 0.8 + 1 && g.sheet.b <= g.vh && g.sheet.t >= 0, [g.sheet, g.vh]);
    ck(`${tag} the body scrolls inside`, g.scrolls === 'auto', g.scrolls);
    ck(`${tag} no sideways overflow (page, sheet, body)`, g.pageW <= g.vw && g.outside.length === 0 && g.bodyOver <= 1, { pageW: g.pageW, out: g.outside.slice(0, 5), over: g.bodyOver });
    ck(`${tag} one column`, g.cols.every(n => n === 1), g.cols);
    ck(`${tag} tabs and rows are 44 px; the close is 44x44`, g.tap.every(t => t.h >= 44) && g.x.w >= 44 && g.x.h >= 44, g.tap.filter(t => t.h < 44).concat([g.x]));
    const you = await p.evaluate(youText, SHEET);
    const hdr = await p.evaluate(() => (document.querySelector('.userbar .hdr-energy').textContent.match(/(\d+)\s*\/\s*(\d+)/) || []).slice(1).join(' / '));
    ck(`${tag} Now: the You column's energy matches the header pill`, hdr && you.replace(/,/g, '').indexOf(hdr) >= 0, [you, hdr]);
    if (i === 0) youPortrait = you;
    await shot(p, `portrait-${w}-now-dark`);
    // each tab
    for (const id of ['rail', 'more', 'now']) {
      await p.locator(SHEET + ' .dk-stab[data-poptab="' + id + '"]').tap(); await p.waitForTimeout(200);
      g = await geo(p);
      ck(`${tag} tab ${id}: selected, has content, fits, 44 px rows`, g.tabs.find(t => t.id === id).sel === 'true' && g.text.trim().length > 0 && g.outside.length === 0 && g.bodyOver <= 1 && g.tap.every(t => t.h >= 44) && g.sheet.h <= g.vh * 0.8 + 1,
        { text: g.text.slice(0, 60), out: g.outside.slice(0, 3), small: g.tap.filter(t => t.h < 44) });
      const foc = await p.evaluate(id => document.activeElement && document.activeElement.getAttribute('data-poptab') === id, id);
      ck(`${tag} tab ${id}: the focus is on its tab`, foc);
      if (id !== 'now') await shot(p, `portrait-${w}-${id}-dark`);
    }
    // keyboard: arrows move between the tabs
    await p.keyboard.press('ArrowRight'); await p.waitForTimeout(100);
    ck(`${tag} ArrowRight moves to the next tab`, await p.evaluate(() => document.querySelector('#dockpsheet .dk-stab[aria-selected="true"]').getAttribute('data-poptab') === 'rail'));
    // close: the X, focus back on the pill
    await p.locator(SHEET + ' [data-popx]').tap(); await p.waitForTimeout(200);
    let st = await p.evaluate(() => ({ open: !document.querySelector('#dockpsheet').hidden, foc: document.activeElement && document.activeElement.classList.contains('hdr-energy') }));
    ck(`${tag} the X closes it; the focus goes back to the pill`, !st.open && st.foc, st);
    // Escape
    await tapPill(p, 'coins'); await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {});
    ck(`${tag} the petals pill opens it too`, await p.evaluate(isOpen));
    await p.keyboard.press('Escape'); await p.waitForTimeout(200);
    st = await p.evaluate(() => ({ open: !document.querySelector('#dockpsheet').hidden, foc: document.activeElement && document.activeElement.classList.contains('hdr-coins') }));
    ck(`${tag} Escape closes it; the focus goes back to that pill`, !st.open && st.foc, st);
    // a tap outside (the scrim above the sheet)
    await tapPill(p, 'energy'); await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {});
    g = await geo(p);
    await p.touchscreen.tap(Math.round(g.vw / 2), Math.max(4, Math.round(g.sheet.t / 2))); await p.waitForTimeout(200);
    ck(`${tag} a tap outside closes it`, await p.evaluate(() => document.querySelector('#dockpsheet').hidden));
    // the clock pill (a link): opens the sheet, does not leave the page
    const hasClock = await p.evaluate(() => { const e = document.querySelector('.userbar .hdr-clock'); return !!e && e.offsetParent !== null; });
    if (hasClock) {
      const u0 = p.url(); await tapPill(p, 'clock'); await p.waitForTimeout(600);
      ck(`${tag} the clock pill opens the sheet and stays on the page`, (await p.evaluate(isOpen)) && p.url() === u0, p.url());
      await p.keyboard.press('Escape');
    }
    // keyboard: Enter on the focused energy pill
    await p.focus('.userbar .hdr-energy'); await p.keyboard.press('Enter'); await p.waitForTimeout(300);
    ck(`${tag} Enter on the energy pill opens it`, await p.evaluate(isOpen));
    await p.keyboard.press('Escape');
    // the theme switch in the More tab works from the sheet (the page turns light at once); then the light look, and back to dark
    await tapPill(p, 'energy'); await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {});
    await p.locator(SHEET + ' .dk-stab[data-poptab="more"]').tap(); await p.waitForTimeout(200);
    await Promise.all([p.waitForResponse(/theme\.php/, { timeout: 8000 }).catch(() => {}), p.locator(SHEET + ' .dk-sdev .th-to-light').tap()]);
    ck(`${tag} More: the Light button switches the page to the light theme`, await p.evaluate(() => document.documentElement.getAttribute('data-theme') === 'light'));
    await load(p, '/garden.php');
    await tapPill(p, 'energy'); await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {}); await p.waitForTimeout(400);
    await shot(p, `portrait-${w}-now-light`);
    await p.locator(SHEET + ' .dk-stab[data-poptab="more"]').tap(); await p.waitForTimeout(300); await shot(p, `portrait-${w}-more-light`);
    await Promise.all([p.waitForResponse(/theme\.php/, { timeout: 8000 }).catch(() => {}), p.locator(SHEET + ' .dk-sdev .th-to-dark').tap()]);
    await p.keyboard.press('Escape');
    ck(`${tag} no script errors`, errs.length === 0, errs);
    await c.close();
  }

  // the same numbers as the landscape popover (the You column), and landscape is unchanged: the plate opens the dock's own popover, the portrait sheet never loads
  {
    const { c, p, errs } = await login(b, 844, 390, true);
    await load(p, '/garden.php');
    await p.waitForFunction(() => document.body.classList.contains('dock-ready'), null, { timeout: 20000 }).catch(() => {});
    await p.locator('#dockplate').first().click();
    await p.waitForFunction(() => { const s = document.getElementById('dockpop'); return !!s && !s.hidden; }, null, { timeout: 10000 }).catch(() => {});
    await p.waitForTimeout(800);
    const youL = await p.evaluate(youText, '#dockpop');
    ck('[844x390] landscape: the plate opens the dock popover', youL.length > 0);
    ck('the You column has the same numbers in portrait and landscape', nums(youL) === nums(youPortrait) || nums(youL).split(' ').slice(0, 2).join(' ') === nums(youPortrait).split(' ').slice(0, 2).join(' '), [youL, youPortrait]);
    const L = await p.evaluate(() => ({ psheet: !!document.getElementById('dockpsheet'), shim: !!document.querySelector('script[src*="dock-sheet.js"]'), hdr: getComputedStyle(document.querySelector('header.banner')).display }));
    ck('landscape: no portrait sheet, its script not loaded, the header hidden', !L.psheet && !L.shim && L.hdr === 'none', L);
    ck('landscape: no script errors', errs.length === 0, errs);
    await c.close();
  }

  // reduced motion: no rise, no skeleton pulse
  {
    const { c, p, errs } = await login(b, 600, 960, true, { reducedMotion: 'reduce' });
    await p.route(/dockstate\.php/, async r => { await new Promise(z => setTimeout(z, 700)); await r.continue(); });
    await load(p, '/garden.php');
    await tapPill(p, 'energy'); await p.waitForFunction(isOpen, null, { timeout: 10000 }).catch(() => {});
    const g = await geo(p);
    ck('[reduced motion] the sheet does not animate (no rise, no pulse)', g.anim === 'none' && (g.skelAnim === null || g.skelAnim === 'none'), [g.anim, g.skelAnim]);
    await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {});
    ck('[reduced motion] it opens and fills', (await geo(p)).text.length > 0);
    ck('[reduced motion] no script errors', errs.length === 0, errs);
    await c.close();
  }

  // a fight: the Creature tab comes first, as in landscape
  if (game) {
    let arranged = true;
    try { execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'dock_trail_strip.php'), game, 'fight']); } catch (e) { arranged = false; }
    ck('a fight is arranged', arranged);
    if (arranged) {
      const { c, p, errs } = await login(b, 600, 960, true);
      await load(p, '/adventure.php');
      const skip = p.locator('.pfi button:has-text("Skip"), [data-pfi-x] ~ * button:has-text("Skip")').first();   // the fight's first-time guide, if it shows
      if (await skip.count()) { await skip.click().catch(() => {}); await p.waitForTimeout(400); }
      // a fixed-fit fight screen may keep the header out of reach (the strip is not shown there): then the pill is clicked from script to check the tab itself
      const hit = await p.evaluate(() => { const e = document.querySelector('.userbar .hdr-energy'); if (!e || e.offsetParent === null) return false; const q = e.getBoundingClientRect(); if (q.bottom <= 0 || q.top >= innerHeight) return false; const t = document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2); return !!t && e.contains(t); });
      if (hit) await tapPill(p, 'energy');
      else { console.log('note [fight] the header pills are out of reach on this fight screen: opened from script'); await p.evaluate(() => document.querySelector('.userbar .hdr-energy').click()); }
      await p.waitForFunction(loaded, null, { timeout: 15000 }).catch(() => {}); await p.waitForTimeout(300);
      const g = await geo(p);
      ck('[fight] the Creature tab is there, first', g && g.tabs.map(t => t.id).join(',') === 'foe,now,rail,more', g && g.tabs.map(t => t.id));
      await p.evaluate(() => document.querySelector('#dockpsheet .dk-stab[data-poptab="foe"]').click()); await p.waitForTimeout(200);
      const g2 = await geo(p);
      ck('[fight] the Creature tab shows the creature, fits', g2 && /Creature/.test(g2.text) && g2.outside.length === 0 && g2.bodyOver <= 1 && g2.tap.every(t => t.h >= 44), g2 && g2.text.slice(0, 80));
      ck('[fight] no script errors', errs.length === 0, errs);
      await c.close();
    }
  }
  await b.close();
  console.log('dock_sheet_portrait: done, ' + fails + ' failed');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL crashed: ' + (e && e.stack || e)); process.exit(1); });
