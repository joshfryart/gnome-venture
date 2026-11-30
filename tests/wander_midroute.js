// 2.9.88: Wander off from the middle of a route shows the wander scroll (not the old "Off the Trail" popover over the Trail map).
//   node tests/wander_midroute.js BASE GAMEDIR   (tests/wander_midroute.sh sets it up)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  for (const [w, h, touch] of [[915, 412, true], [1280, 800, false]]) {
    const tag = `[${w}x${h}]`;
    const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    const out = execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'wander_midroute.php'), game]).toString().trim();
    ck(tag + ' a tile walk is arranged', out === 'walk started', out);
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await p.waitForTimeout(800);
    // Act: Wander off from the middle of the route (the Trail page's own button: a form post)
    await p.evaluate(() => { const f = document.querySelector('form input[name=do][value=trail_wander]'); if (f) f.form.requestSubmit(); else { const a = document.querySelector('[data-pop="hubpop-twander"]'); if (a) a.click(); } });
    await p.waitForTimeout(500);
    if (!(await p.$('#wscroll'))) await p.evaluate(() => { const b = document.querySelector('#hubpop-twander form button'); if (b) b.click(); });
    await p.waitForLoadState('networkidle'); await p.waitForTimeout(1800);
    const r = await p.evaluate(() => ({ scroll: !!document.querySelector('#wscroll'), oldCard: !!document.querySelector('dialog.wanderpop, .wanderbehind'), rail: document.querySelectorAll('#wscroll .ws-rail button, #wscroll .ws-rail a').length }));
    ck(tag + ' the wander scroll is shown', r.scroll, r);
    ck(tag + ' the old Off the Trail popover and the Trail map behind it are not', !r.oldCard, r);
    ck(tag + ' the move rail is there', r.rail >= 4, r);
    ck(tag + ' no page errors', errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log('wander_midroute: done');
  process.exit(fails ? 1 : 0);
})();
