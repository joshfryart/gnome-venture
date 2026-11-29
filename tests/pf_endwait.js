// 2.9.81 (owner: "Puzzle combat end screen will show before its done animating the end moves and won't let you move on until its done.")
// node tests/pf_endwait.js BASE GAME TESTSDIR   (sprout logged in by password; settings pfight_open, pfight_v1, pfight_mode=board, pfight_intro=0; see tests/pf_endwait.sh)
// On the served v1 fight page, for the turn that ends a fight (a charm win, and a defeat), at 1280x800, 915x412 and 430x900, at speed 1x and 2x:
//  - the result card (#pfv-res) is never visible while the last turn is being replayed (the 2.6.78 pfv-endwait hold), it comes after the replay;
//  - the moment it is visible its button (#pf-end) is enabled and is the element under its own centre (nothing laid over it);
//  - a tap on the fight (the board, or the bars at the top) during that replay skips it: the card and a working button within 0.6 s;
//  - the card's button then really ends the fight (a POST, no fight left on the page).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const [base, game, here] = process.argv.slice(2);
const seed = (...a) => execSync(`php -d display_errors=1 ${here}/pbox_v1_seed.php ${game} ${a.join(' ')}`).toString().trim();
let fails = 0;
const ck = (what, got, want) => { const g = JSON.stringify(got), w = JSON.stringify(want); if (g === w) console.log('ok   ' + what); else { console.log(`FAIL ${what} (got ${g}, want ${w})`); fails++; } };
const SAMPLER = () => {
  window.__tl = []; clearInterval(window.__iv);
  window.__iv = setInterval(() => {
    const f = document.getElementById('pfight'), r = document.getElementById('pfv-res'), b = document.getElementById('pf-end');
    let res = false, btn = false;
    if (r) { const cs = getComputedStyle(r), bx = r.getBoundingClientRect(); res = cs.display !== 'none' && cs.visibility !== 'hidden' && bx.height > 0 && +cs.opacity > 0.05; }
    if (res && b && !b.disabled) { const q = b.getBoundingClientRect(); if (q.width > 0 && q.height > 0) { const x = q.left + q.width / 2, y = q.top + q.height / 2; if (y >= 0 && y < innerHeight && x >= 0 && x < innerWidth) { const e = document.elementFromPoint(x, y); btn = !!e && (e === b || b.contains(e)); } else btn = 'offscreen'; } }
    window.__tl.push({ at: performance.now(), pl: !!f && f.classList.contains('pf-playing'), res, btn });
  }, 20);
};
(async () => {
  const br = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const VIEWS = (process.env.ENDWAIT_VIEWS || '1280x800,915x412,430x900').split(',');
  for (const vw of VIEWS) {
    const [w, h] = vw.split('x').map(Number);
    const c = await br.newContext({ viewport: { width: w, height: h }, hasTouch: w < 1000 }); const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    const start = async (variant, speed) => {
      seed('fight', 'small'); seed('charm', '7', variant);
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await p.evaluate(s => { try { localStorage.setItem('pfvspd', s); } catch (e) {} }, String(speed));
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && !f.classList.contains('pf-playing'); }, null, { timeout: 20000 }); await p.waitForTimeout(700);
      await p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first().click(); await p.waitForTimeout(250); await p.locator('#pfb-board .pfb-lit').first().click(); await p.waitForTimeout(300);
      await p.evaluate(SAMPLER);
    };
    const watch = async (tap) => {   // End turn, then sample until the card has a working button (or 25 s)
      const t0 = await p.evaluate(() => performance.now()); await p.click('#pf-go');
      let tapAt = null;
      if (tap) {
        await p.waitForFunction(() => window.__tl.some(s => s.pl), null, { timeout: 10000, polling: 20 }); await p.waitForTimeout(400);
        const bx = await p.locator(tap).first().boundingBox(); tapAt = await p.evaluate(() => performance.now());
        if (bx) await p.mouse.click(bx.x + bx.width / 2, bx.y + Math.min(bx.height / 2, 12));
      }
      for (let k = 0; k < 1200; k++) { await p.waitForTimeout(25); const tl = await p.evaluate(() => window.__tl); const l = tl[tl.length - 1]; if (l && l.btn === true && !l.pl && tl.filter(s => s.at > l.at - 300).every(s => s.btn === true)) break; }
      const tl = await p.evaluate(() => window.__tl), pl = tl.filter(s => s.pl), r0 = tl.find(s => s.res), b0 = tl.find(s => s.btn === true);
      const rel = x => x === null || x === undefined ? null : Math.round(x - t0);
      return { tl, pStart: pl.length ? rel(pl[0].at) : null, pEnd: pl.length ? rel(pl[pl.length - 1].at) : null, tRes: r0 ? rel(r0.at) : null, tBtn: b0 ? rel(b0.at) : null, tap: rel(tapAt),
        overPlay: tl.some(s => s.pl && s.res), deadCard: tl.filter(s => s.res && s.btn !== true).length * 20, n: await p.evaluate(() => (JSON.parse(document.getElementById('pf-data').textContent).replay || []).length) };
    };
    for (const [variant, label] of [['near', 'win'], ['defeat', 'defeat']]) {
      for (const speed of [1, 2]) {
        await start(variant, speed); const r = await watch(null);
        console.log(`${vw} ${label} ${speed}x: ${r.n} replay events, playing ${r.pStart}..${r.pEnd} ms, card visible at ${r.tRes} ms, button working at ${r.tBtn} ms (card up without a working button ${r.deadCard} ms)`);
        ck(`${vw} ${label} ${speed}x: the last turn is replayed (it plays)`, r.pStart !== null && r.pEnd - r.pStart >= 300, true);
        ck(`${vw} ${label} ${speed}x: the card is never shown over the replay`, r.overPlay, false);
        ck(`${vw} ${label} ${speed}x: the card comes after the replay, its button works the moment it shows (at most 100 ms)`, [r.tRes !== null && r.pEnd !== null && r.tRes >= r.pEnd, r.tBtn !== null && r.tBtn - r.tRes <= 100], [true, true]);
      }
      for (const tap of ['#pfb-board', '.pfc-top']) {
        await start(variant, 1); const r = await watch(tap);
        console.log(`${vw} ${label} tap ${tap}: tapped at ${r.tap} ms, card at ${r.tRes} ms, button working at ${r.tBtn} ms`);
        ck(`${vw} ${label}: a tap on ${tap} during the last replay skips it (card with a working button within 600 ms of the tap)`, r.tap !== null && r.tBtn !== null && r.tBtn - r.tap <= 600 && !r.overPlay, true);
      }
    }
    // the button ends the fight
    await start('near', 1); await watch(null);
    await Promise.all([p.waitForResponse(x => x.request().method() === 'POST', { timeout: 10000 }), p.click('#pf-end')]); await p.waitForTimeout(1500);
    ck(`${vw}: Collect ends the fight (no board fight on the page)`, await p.locator('#pfight[data-mode=board]').count(), 0);
    ck(`${vw}: no page error`, errs, []);
    await c.close();
  }
  await br.close(); console.log('endwait: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e.stack); process.exit(1); });
