// Browser check for the repair lead line (run by repair_leads.sh): the stop's mender says the lead line in the villager overlay, and the
// line fits the card at 915 x 412 (dock), 1280 x 800 and 390 x 844: no horizontal overflow, text at least 12 px, the card inside the view.
// The longest line the data files allow (140 characters plus a crate) is put in the same element and must fit too. Prints "LEADS OK" or what went wrong.
const { chromium } = require('playwright');
(async () => {
  const base = process.env.BASE, fid = process.env.FID, want = process.env.WANT || '', shot = process.env.SHOT || '';
  const [w, h] = (process.env.VIEW || '915x412').split('x').map(Number);
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: w, height: h }, hasTouch: w < 1000, isMobile: w < 1000 });
  const page = await ctx.newPage();
  const bad = [];
  page.on('pageerror', e => bad.push('pageerror ' + e.message));
  await page.goto(base + '/login.php');
  await page.fill('input[name=username]', 'sprout'); await page.fill('input[name=password]', 'TestPass123!');
  await page.click('button:has-text("Log in")'); await page.waitForLoadState('load');
  await page.goto(base + '/town.php?t=folk');
  await page.click('[data-folk-stop="' + fid + '"]');
  await page.waitForSelector('dialog.folkdlg[open] .vpanel');
  await page.click('dialog.folkdlg[open] button:has-text("Say hello")');
  await page.waitForSelector('dialog.folkdlg[open] .vmsg.ok');
  const msg = (await page.locator('dialog.folkdlg[open] .vmsg.ok').innerText()).trim();
  if (want && !msg.includes(want)) bad.push('chat line is not the lead line: ' + msg);
  const fit = () => page.evaluate(() => {
    const d = document.querySelector('dialog.folkdlg[open]'), m = d && d.querySelector('.vmsg');
    if (!d || !m) return 'no dialog';
    const r = d.getBoundingClientRect(), mr = m.getBoundingClientRect(), fs = parseFloat(getComputedStyle(m).fontSize);
    const out = [];
    if (m.scrollWidth > m.clientWidth + 1) out.push('message overflows sideways');
    if (mr.left < r.left - 1 || mr.right > r.right + 1) out.push('message outside the card');
    if (r.left < -1 || r.right > innerWidth + 1) out.push('card wider than the view');
    if (document.documentElement.scrollWidth > innerWidth + 1) out.push('page scrolls sideways');
    if (fs < 12) out.push('text ' + fs + 'px');
    return out.join(', ');
  });
  let f = await fit(); if (f) bad.push('real line: ' + f);
  if (shot) await page.screenshot({ path: shot });
  await page.evaluate(() => {   // worst case: a 140 character line with a crate of three kinds (textContent only, no style)
    const m = document.querySelector('dialog.folkdlg[open] .vmsg');
    m.textContent = '🦔 Bramwick Thistledown: “' + 'We can go on once there’s 3 Birch Log, 2 Timber Plank, 1 Oak Gall. I’d fetch it, but I’d have to stop holding this up, see. Honestly.'.slice(0, 140) + '” (💛 +1)';
  });
  f = await fit(); if (f) bad.push('longest line: ' + f);
  if (shot) await page.screenshot({ path: shot.replace(/\.png$/, '-long.png') });
  await b.close();
  console.log(bad.length ? 'LEADS FAIL: ' + bad.join('; ') : 'LEADS OK ' + w + 'x' + h + ': ' + msg);
})().catch(e => { console.log('LEADS FAIL: ' + e.message); process.exit(0); });
