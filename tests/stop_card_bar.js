// Browser check for the 2.9.81 stop-state card (run by stop_card_bar.sh). Prints "BAR OK" or "BAR FAIL: ...".
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
(async () => {
  const base = process.env.BASE, lid = process.env.LID, slug = process.env.SLUG, bad = [];
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 915, height: 412 }, hasTouch: true, isMobile: true });
  const page = await ctx.newPage();
  page.on('pageerror', e => bad.push('pageerror ' + e.message));
  await page.goto(base + '/login.php');
  await page.fill('input[name=username]', 'sprout'); await page.fill('input[name=password]', 'TestPass123!');
  await page.press('input[name=password]', 'Enter'); await page.waitForLoadState('load');
  await page.goto(base + '/here.php');
  const card = '.sartcard[data-sart-lid="' + lid + '"]';
  if (!(await page.locator(card).count())) { console.log('BAR FAIL: no card for stop ' + lid); await b.close(); return; }
  const read = () => page.evaluate(sel => { const c = document.querySelector(sel), f = c && c.querySelector('.sartc-fill'), bar = c && c.querySelector('.sartc-bar');
    return c ? { now: +c.getAttribute('data-sart-now'), w: f.getBoundingClientRect().width, full: bar.getBoundingClientRect().width, aria: bar.getAttribute('aria-valuenow'), num: (c.querySelector('.sartc-num') || {}).textContent } : null; }, card);
  await page.waitForTimeout(1000);   // the first sight fills from empty: let it settle
  const r0 = await read();
  if (r0.now !== 20 || Math.abs(r0.w - r0.full * 0.2) > 2) bad.push('start: want Repairs 20 = 20% wide, got ' + JSON.stringify(r0));
  if (process.env.SHOTS) await page.screenshot({ path: process.env.SHOTS + '/test-before.png' });
  // 1) a Do here activity posted in place (no page swap): the card comes back in the reply and the fill slides
  const dlgId = await page.evaluate(s => { const d = document.querySelector('.doblock[data-slug="' + s + '"]'); const g = d && d.closest('dialog'); return g ? g.id : ''; }, slug);
  if (!dlgId) { console.log('BAR FAIL: no Do here card for ' + slug); await b.close(); return; }
  const url0 = page.url();
  await page.locator('[data-pop="' + dlgId + '"]').first().click();
  await page.waitForSelector('dialog#' + dlgId + '[open]');
  await page.locator('dialog#' + dlgId + ' .doblock[data-slug="' + slug + '"] .doacts button').first().click();
  const samples = [];
  const t0 = Date.now();
  while (Date.now() - t0 < 2500) { const r = await read(); samples.push(r); const pr = samples[samples.length - 2]; if (pr && r.now > r0.now && pr.now === r.now && Math.abs(r.w - pr.w) < 0.01 && r.w > r0.w + 1) break; await page.waitForTimeout(60); }
  const r1 = samples[samples.length - 1];
  const mids = samples.filter(s => s.now > r0.now && s.w > r0.w + 0.5 && s.w < r1.w - 0.5);
  console.log('after the activity: Repairs ' + r0.now + ' -> ' + r1.now + ', fill ' + r0.w.toFixed(1) + ' -> ' + r1.w.toFixed(1) + ' px, ' + mids.length + ' samples in between');
  if (page.url() !== url0) bad.push('the page navigated');
  if (!(r1.now > r0.now)) bad.push('Repairs did not rise on the card');
  if (!(r1.w > r0.w + 1)) bad.push('the fill did not grow');
  if (Math.abs(r1.w - r1.full * r1.now / 100) > 2) bad.push('the fill is not at its value: ' + JSON.stringify(r1));
  if (String(r1.aria) !== String(r1.now) || !(r1.num || '').includes('Repairs ' + r1.now + ' of 100')) bad.push('aria / text not updated: ' + JSON.stringify(r1));
  if (!mids.length) bad.push('no in-between width seen (no transition)');
  if (process.env.SHOTS) await page.screenshot({ path: process.env.SHOTS + '/test-after-do.png' });
  await page.keyboard.press('Escape');
  // 2) an in-place page swap (gv:swapped) after the server's Repairs rose: the bar slides from where it was
  execFileSync('php', ['-d', 'session.save_path=/tmp', process.env.HELPER, process.env.GAME, 'set', lid, '70']);
  await page.evaluate(() => window.gvRefresh && window.gvRefresh());
  const s2 = []; const t1 = Date.now();
  while (Date.now() - t1 < 3000) { const r = await read(); if (r) s2.push(r); const pr = s2[s2.length - 2]; if (r && r.now === 70 && pr && pr.now === 70 && r.w > r1.w + 1 && Math.abs(r.w - pr.w) < 0.01) break; await page.waitForTimeout(60); }
  const r2 = s2[s2.length - 1];
  const mids2 = s2.filter(s => s.now === 70 && s.w > r1.w + 0.5 && s.w < r2.w - 0.5);
  console.log('after a page swap: Repairs ' + r1.now + ' -> ' + (r2 && r2.now) + ', fill ' + r1.w.toFixed(1) + ' -> ' + (r2 ? r2.w.toFixed(1) : '?') + ' px, ' + mids2.length + ' samples in between');
  if (!r2 || r2.now !== 70 || Math.abs(r2.w - r2.full * 0.7) > 2) bad.push('swap: want Repairs 70 = 70% wide, got ' + JSON.stringify(r2));
  if (!mids2.length) bad.push('swap: no in-between width (no transition)');
  if (!(await page.locator(card + '[data-sart-state="work"]').count())) bad.push('swap: the card did not turn to "work" at 70');
  // 3) a plain reload: nothing changed, so the fill stands still at its value (no replay from empty)
  await page.reload(); await page.waitForTimeout(120);
  const r3 = await read();
  if (Math.abs(r3.w - r3.full * 0.7) > 2) bad.push('reload: the fill replayed or is off: ' + JSON.stringify(r3));
  await b.close();
  console.log(bad.length ? 'BAR FAIL: ' + bad.join('; ') : 'BAR OK');
})().catch(e => { console.log('BAR FAIL: ' + e.message); process.exit(0); });
