// 2.9.89: the dock's "Do here" strip lists every doable thing the Here picture has no spot for, pages when long, and follows what you do without a reload.
//   node tests/dock_do_here.js BASE GAMEDIR [SHOTDIR]   (tests/dock_do_here.sh sets it up; tests/dock_do_here.php arrange puts "sprout" at a busy rest stop)
// Each check: arrange (a fresh stop, a logged-in phone or desktop), act (tap the dock, the card, its button), assert (what the dock and the page show, and that the page never loaded again).
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const arrange = () => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'dock_do_here.php'), game, 'arrange']).toString().trim();
const TILE = '.dockroot .dockslip:not(.dk-ghost) .dk-tile';
async function tiles(p) {
  return p.evaluate((TILE) => {
    const plate = document.querySelector('#dockplate'), pt = plate ? plate.getBoundingClientRect().top : 1e9;
    return { plateTop: pt, name: (document.querySelector('.dockroot .dockslip:not(.dk-ghost) .dk-gname') || {}).textContent || '',
      list: [...document.querySelectorAll(TILE)].map(e => { const r = e.getBoundingClientRect(); return { label: e.getAttribute('aria-label'), href: e.getAttribute('href'), dis: e.getAttribute('aria-disabled') === 'true', why: (e.querySelector('.dk-chip') || {}).textContent || '', w: r.width, h: r.height, t: r.top, b: r.bottom, l: r.left, r: r.right }; }) };
  }, TILE);
}
const isNav = t => /^(More|Back):/.test(t.label);
async function settle(p, ms) { await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(ms || 300); }
async function openDo(p) {   // the Do here strip, on its first page
  const s0 = await tiles(p);
  if (s0.name.indexOf('Do here') === 0) { await p.locator('.dockroot button[data-act="L"]').click(); await p.waitForTimeout(350); }
  await p.locator('.dockroot button[data-act="L"]').click(); await p.waitForTimeout(450);
}
async function allTiles(p) {   // every page of the strip: [{label, dis, why, ...}], and the pages seen
  await openDo(p);
  const out = [], pages = []; let guard = 0;
  for (;;) {
    const s = await tiles(p); pages.push(s);
    s.list.filter(t => !isNav(t)).forEach(t => out.push(t));
    const more = s.list.find(t => /^More:/.test(t.label));
    if (!more || ++guard > 10) break;
    await p.locator(TILE + '[aria-label^="More:"]').click(); await p.waitForTimeout(350);
  }
  return { tiles: out, pages };
}
async function tapTile(p, label) {   // opens the strip and pages until the tile is there, then taps it
  await openDo(p);
  for (let i = 0; i < 10; i++) {
    const loc = p.locator(TILE + '[aria-label="' + label.replace(/"/g, '\\"') + '"]');
    if (await loc.count()) { await loc.first().click(); await p.waitForTimeout(450); return true; }
    const more = p.locator(TILE + '[aria-label^="More:"]');
    if (!(await more.count())) return false;
    await more.click(); await p.waitForTimeout(300);
  }
  return false;
}
async function login(b, w, h, touch) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
// does the activity in the open card (its first enabled button); '' when it has none
async function actInOpenCard(p) {
  const btn = p.locator('dialog[open] .doacts button:not([disabled])');
  if (!(await btn.count())) return '';
  await btn.first().click();
  await p.waitForFunction(() => { const d = document.querySelector('dialog[open]'); return d && d.querySelector('.doresult, .vmsg'); }, null, { timeout: 15000 }).catch(() => {});
  await settle(p, 900);   // the hidden cards come again in the background (here.php?xdo=1) and the dock redraws from them
  return p.evaluate(() => { const d = document.querySelector('dialog[open]'); const r = d && d.querySelector('.doresult, .vmsg'); return r ? r.textContent.trim() : '?'; });
}
async function closeCards(p) { await p.keyboard.press('Escape'); await p.waitForTimeout(250); if (await p.locator('dialog[open]').count()) { await p.keyboard.press('Escape'); await p.waitForTimeout(250); } }
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const sizes = [[915, 412, true], [1280, 800, false]].filter(s => !process.env.ONLY || process.env.ONLY === s[0] + 'x' + s[1]);
  for (const [w, h, touch] of sizes) {
    const tag = `[${w}x${h}]`;
    const ready = arrange(); ck(`${tag} arranged: ${ready}`, /^ready \d+ \d+$/.test(ready), ready);
    const { c, p, errs } = await login(b, w, h, touch);
    await p.goto(base + '/here.php', { waitUntil: 'networkidle' }); await settle(p);
    let navs = 0; p.on('load', () => { navs++; });   // a full page load (framenavigated also fires for the in-place swap's history.replaceState)
    await p.evaluate(() => { window.__stay = 'same page'; });
    const nCards = await p.evaluate(() => document.querySelectorAll('main dialog[data-xname]').length);
    // Assert: the strip lists every hidden card (not the first three), finger-sized and above the dock, paged
    let A = await allTiles(p);   // (effects and Lasting marks are off here: the 2.9.90 part at the end turns them on)
    ck(`${tag} the stop has more than 7 things the picture has no spot for (arrange)`, nCards > 7, nCards);
    ck(`${tag} the Do here strip lists every one of them (${A.tiles.length} = ${nCards} cards, not capped at 3)`, A.tiles.length === nCards, A.tiles.map(t => t.label));
    ck(`${tag} the labels are the cards' names, each once`, new Set(A.tiles.map(t => t.label)).size === A.tiles.length);
    ck(`${tag} a long list pages (More / Back tiles, "Do here · 1/n")`, A.pages.length >= 2 && /1\/\d/.test(A.pages[0].name), A.pages.map(s => s.name));
    const every = A.pages.flatMap(s => s.list);
    ck(`${tag} every tile is a 44 px finger target`, every.every(t => t.w >= 44 && t.h >= 44), every.map(t => [t.label, Math.round(t.w), Math.round(t.h)]));
    ck(`${tag} no tile is clipped: on screen and above the dock's plate`, every.every(t => t.l >= 0 && t.r <= w && t.t >= 0 && t.b <= A.pages[0].plateTop + 2), every.map(t => [t.label, Math.round(t.l), Math.round(t.r), Math.round(t.b), Math.round(A.pages[0].plateTop)]));
    ck(`${tag} at most 7 tiles a page`, A.pages.every(s => s.list.length <= 7), A.pages.map(s => s.list.length));
    if (shots) await p.screenshot({ path: path.join(shots, `dodock-${w}-menu.png`) });
    // Act: four activities in a row from the strip, no reload between them
    const done = [];
    for (const t0 of A.tiles) {
      if (done.length >= 4) break;
      if (t0.dis) continue;
      if (!(await tapTile(p, t0.label))) { await closeCards(p); continue; }   // the stop no longer offers it (an act that answered a meter left today's list): the next one
      const open = await p.evaluate(() => { const d = document.querySelector('dialog[open]'); return d ? d.getAttribute('data-xname') : null; });
      if (open !== t0.label) { const now = (await allTiles(p)).tiles.find(x => x.label === t0.label); await closeCards(p); if (now && now.dis) continue; ck(`${tag} tapping "${t0.label}" opens its card`, false, { open, now }); continue; }   // greyed since the list was read (energy): the next one
        const res = await actInOpenCard(p);
      if (!res) { await closeCards(p); continue; }   // a card with nothing to press right now (it needs an item): the next one
      done.push(t0.label);
      ck(`${tag} activity ${done.length} "${t0.label}" was done in its card: ${res.slice(0, 60)}`, res !== '?' && res.length > 0);
      if (done.length === 1 && shots) await p.screenshot({ path: path.join(shots, `dodock-${w}-card.png`) });
      await closeCards(p);
      A = await allTiles(p);
      const tt = A.tiles.find(x => x.label === t0.label);
      ck(`${tag} after activity ${done.length} the strip shows "${t0.label}" greyed "done today" (no reload)`, !!tt && tt.dis && /done today/.test(tt.why), tt);
      ck(`${tag} after activity ${done.length} the strip still lists every card`, A.tiles.length === await p.evaluate(() => document.querySelectorAll('main dialog[data-xname]').length), A.tiles.length);
    }
    ck(`${tag} four activities done in a row from the strip`, done.length === 4, done);
    if (shots) { await openDo(p); await p.screenshot({ path: path.join(shots, `dodock-${w}-after4.png`) }); }
    // a hotspot on the picture (its Do front) works in between, and it is not in the strip
    const hs = await p.evaluate(() => { const a = document.querySelector('.hubscene a.hs[id^="hs-s-do"]'); return a ? { id: a.id, name: (document.querySelector('#hubpop-' + a.id.slice(3) + ' h3') || {}).textContent } : null; });
    if (hs) {
      await closeCards(p);
      A = await allTiles(p);
      ck(`${tag} the picture's own Do spot "${hs.name}" is not repeated in the strip`, !A.tiles.some(t => t.label === hs.name), hs.name);
      await closeCards(p); await p.keyboard.press('Escape');
      await p.locator('#' + hs.id).click({ force: true }); await p.waitForTimeout(500);
        const res = await actInOpenCard(p);
      ck(`${tag} the picture's Do spot works in place after the strip's activities (${res.slice(0, 40) || 'nothing to press'})`, (await p.locator('dialog[open]').count()) === 1);
      await closeCards(p);
      const t1 = A.tiles.find(t => !t.dis && !done.includes(t.label));
      if (t1) {   // and the strip's next one still works after it
        await tapTile(p, t1.label);
        const r2 = await actInOpenCard(p);
        ck(`${tag} the next strip activity works after the hotspot one (${r2.slice(0, 40) || 'nothing to press'})`, (await p.evaluate(() => (document.querySelector('dialog[open]') || {}).id || '')).indexOf('hubpop-x-') === 0);
        await closeCards(p);
      }
    } else ck(`${tag} the stop's picture has a Do spot`, false);
    ck(`${tag} the page never loaded again (no navigation, the page's own flag survives)`, navs === 0 && (await p.evaluate(() => window.__stay)) === 'same page', navs);
    ck(`${tag} no script errors`, errs.length === 0, errs);
    // town.php (the place's own list page): its Do here lists every activity card on the page; one done in place greys its tile
    await p.goto(base + '/town.php', { waitUntil: 'networkidle' }); await settle(p);
    const nDo = await p.evaluate(() => document.querySelectorAll('main button.docard').length);
    A = await allTiles(p);
    ck(`${tag} town.php: the Do here strip lists every activity card on the page (${nDo})`, nDo > 0 && A.tiles.length >= nDo, [A.tiles.length, nDo]);
    const listed = A.tiles.filter(t => done.includes(t.label));   // an act that answered a meter may have left today's list: the ones still listed
    ck(`${tag} town.php: the ones done today on the Here page are greyed "done today" here too`, listed.length > 0 && listed.every(t => /done today/.test(t.why)), A.tiles.map(t => [t.label, t.why]));
    navs = 0; await p.evaluate(() => { window.__stay = 'town'; });
    const t2 = A.tiles.find(t => !t.dis);
    if (t2) {
      await tapTile(p, t2.label);
      const sheet = p.locator('dialog.dosheet[open] .doacts button:not([disabled])');
      if (await sheet.count()) {
        await sheet.first().click(); await p.waitForFunction(() => window.__stay === 'town' && !document.querySelector('dialog.dosheet[open] .doacts button[disabled]'), null, { timeout: 15000 }).catch(() => {}); await settle(p, 900);
        A = await allTiles(p);
        const tt = A.tiles.find(x => x.label === t2.label);
        const cardNow = await p.evaluate((l) => [...document.querySelectorAll('main button.docard')].some(b => (b.querySelector('.gcard__label') || b).textContent.trim() === l), t2.label);
        ck(`${tag} town.php: after doing "${t2.label}" from the strip its tile says done today (or it left today's list with its card), in place`, (tt ? /done today/.test(tt.why) : !cardNow) && navs === 0 && (await p.evaluate(() => window.__stay)) === 'town', { tt, cardNow, navs });
      }
    }
    // Mossbottom's picture: a place it has no slot for is in the strip, and its card loads when the strip opens it
    await p.goto(base + '/here.php?hub=1', { waitUntil: 'networkidle' }); await settle(p);
    const hubCards = await p.evaluate(() => [...document.querySelectorAll('main dialog[data-xname]')].map(d => d.getAttribute('data-xname')));
    A = await allTiles(p);
    ck(`${tag} Mossbottom: the strip lists its places without a slot (${hubCards.join(', ')})`, hubCards.length > 0 && A.tiles.length === hubCards.length, A.tiles.map(t => t.label));
    if (hubCards.length) {
      await tapTile(p, hubCards[0]);
      await p.waitForFunction(() => { const d = document.querySelector('dialog[open]'); return d && d.querySelector('.vlazy[data-ready]') && !/Loading/.test(d.querySelector('.vlazy').textContent); }, null, { timeout: 15000 }).catch(() => {});
      const ld = await p.evaluate(() => { const d = document.querySelector('dialog[open]'); return d ? d.querySelector('.hubcard').textContent.replace(/\s+/g, ' ').trim().slice(0, 60) : ''; });
      ck(`${tag} Mossbottom: its card opens from the strip and loads (${ld})`, ld !== '' && !/Loading/.test(ld), ld);
      if (shots) await p.screenshot({ path: path.join(shots, `dodock-${w}-hub.png`) });
    }
    // 2.9.90 rebuild the area: with Lasting marks and act animations on, an act done from the strip's card answers with fx (and plays it); while a
    // repair gate holds, the 📦 tile is first in the strip and goes to the stop card's crate row
    arrange();
    const fxr = execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'dock_do_here.php'), game, 'fx']).toString().trim();
    try {
      await p.goto(base + '/here.php', { waitUntil: 'networkidle' }); await settle(p);
      A = await allTiles(p);
      if (/ 1$/.test(fxr)) {
        const first = A.pages[0].list[0] || {};
        ck(`${tag} a repair gate holds: the 📦 Crate tile is first in the Do here strip`, first.label === 'Crate' && !first.dis, A.pages[0].list.map(t => t.label));
        const href = first.href;   // read on the strip's first page
        ck(`${tag} the Crate tile links to the card's crate row (#crate)`, /here\.php#crate$/.test(href || ''), href);
      } else console.log('skip the 📦 tile (the real repair crates file is there: its own suite)');
      let fx = null;
      const onResp = async (r) => { if (/town\.php/.test(r.url()) && r.request().method() === 'POST') { try { const j = await r.json(); if (j && 'html' in j) fx = j.fx || false; } catch (e) {} } };
      p.on('response', onResp);
      const t0 = A.tiles.find(t => !t.dis && t.label === 'Stock the larder') || A.tiles.find(t => !t.dis && t.label !== 'Crate');   // 3.0.05: Do here is three jobs; the larder's hand-over (its goods are in the Satchel, dock_do_here.php fx) is the act with an effect
      if (t0 && await tapTile(p, t0.label)) {
        await p.evaluate(() => { window.__afx = 0; new MutationObserver(() => { if (document.querySelector('.afx')) window.__afx = 1; }).observe(document.documentElement, { childList: true, subtree: true }); });
        const res = await actInOpenCard(p);
        ck(`${tag} an act from the strip (${t0.label}): the reply has fx ${JSON.stringify(fx)}`, !!(fx && fx.k), { res, fx });
        ck(`${tag} and its effect played (assets/actfx.js)`, await p.evaluate(() => window.__afx === 1));
        await closeCards(p);
      } else ck(`${tag} a strip activity to do with effects on`, false, A.tiles.map(t => t.label));
      p.off('response', onResp);
      ck(`${tag} no script errors with effects on`, errs.length === 0, errs);
    } finally { execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'dock_do_here.php'), game, 'fxoff']); }
    await c.close();
  }
  await b.close();
  console.log('dock_do_here: done');
  console.log(fails ? fails + ' FAILED' : 'all ok');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL crashed: ' + (e && e.stack || e)); process.exit(1); });
