// 2.9.89: Admin > Settings, Export / import settings in a real Chromium: the fold, the download, preview, apply and undo, at a landscape phone,
// a portrait phone and a desktop. node tests/settings_transfer.js BASE GAMEDIR SHOTDIR   (tests/settings_transfer.sh sets it up)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const php = (...a) => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'settings_transfer.php'), game, ...a]).toString().trim();
const layout = p => p.evaluate(() => {
  const f = document.querySelector('#xfer');
  const ctl = [...f.querySelectorAll('summary, button, label.check, input[type=file]')].filter(e => e.offsetParent !== null).map(e => ({ t: (e.textContent || e.name || '').trim().slice(0, 30), h: Math.round(e.getBoundingClientRect().height) }));
  return { hscroll: document.documentElement.scrollWidth > window.innerWidth + 1, open: f.open, small: ctl.filter(c => c.h < 44) };
});
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  for (const [w, h, touch] of [[915, 412, true], [430, 900, true], [1280, 800, false]]) {
    const tag = `[${w}x${h}]`;
    php('prep');
    const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch, acceptDownloads: true });
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'admin'); await p.fill('input[name=password]', 'TestPassword123');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    await p.goto(base + '/admin/settings.php');
    ck(`${tag} the fold is there, closed`, await p.locator('#xfer').count() === 1 && !(await p.locator('#xfer').evaluate(d => d.open)));
    await p.locator('#xfer > summary').click();
    await p.locator('#xfer').scrollIntoViewIfNeeded();
    let L = await layout(p);
    ck(`${tag} open: no sideways scroll, controls 44 px or taller`, L.open && !L.hscroll && !L.small.length, L);
    await p.screenshot({ path: path.join(shots, `xfer-${w}x${h}-1-fold.png`) });
    // export (box ticked = only the changed ones)
    const [dl] = await Promise.all([p.waitForEvent('download'), p.locator('#xfer button', { hasText: 'Export settings' }).click()]);
    const fn = dl.suggestedFilename(); const body = fs.readFileSync(await dl.path(), 'utf8'); let j = null; try { j = JSON.parse(body); } catch (e) {}
    ck(`${tag} export downloads gv-settings-gnome-venture-<date>.json`, /^gv-settings-gnome-venture-\d{4}-\d\d-\d\d\.json$/.test(fn), fn);
    ck(`${tag} the file is JSON with the changed setting and no secrets`, j && j.format === 'gnome-venture-settings' && j.only_changed === true && j.settings.starting_coins === '777' && !('site_name' in j.settings) && !('sso_secret' in j.settings), j && j.settings);
    // import: one valid change, one same, one unknown, one excluded, one out of range
    j.settings = { starting_coins: '901', currency_name: 'Petals', no_such_key: '1', site_name: 'Hijacked', stop_core: '99' };
    await p.setInputFiles('#xfer input[name=gvfile]', { name: 'from-test-site.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(j)) });
    await Promise.all([p.waitForNavigation(), p.locator('#xfer button', { hasText: 'Preview import' }).click()]);
    const rows = await p.$$eval('#xfer table.xfer-tbl tbody tr', trs => trs.map(t => [t.querySelector('code').textContent, t.className, t.lastElementChild.textContent.trim()]));
    const status = k => (rows.find(r => r[0] === k) || [])[1];
    ck(`${tag} preview: change / same / unknown / excluded / invalid`, status('starting_coins') === 'xs-change' && status('currency_name') === 'xs-same' && status('no_such_key') === 'xs-unknown' && status('site_name') === 'xs-excluded' && status('stop_core') === 'xs-invalid', rows);
    ck(`${tag} preview wrote nothing`, php('get', 'starting_coins') === '777');
    L = await layout(p);
    ck(`${tag} preview: no sideways scroll, controls 44 px or taller`, L.open && !L.hscroll && !L.small.length, L);
    await p.locator('#xfer .xfer-h').scrollIntoViewIfNeeded();
    await p.screenshot({ path: path.join(shots, `xfer-${w}x${h}-2-preview.png`) });
    const apply = p.locator('#xfer button', { hasText: /^Apply these 1 change$/ });
    ck(`${tag} the button says Apply these 1 change`, await apply.count() === 1);
    await Promise.all([p.waitForNavigation(), apply.click()]);
    ck(`${tag} applied: flash and the value`, (await p.locator('.flash.ok', { hasText: 'Imported 1 setting from from-test-site.json' }).count()) === 1 && php('get', 'starting_coins') === '901' && php('get', 'site_name') !== 'Hijacked' && php('get', 'stop_core') !== '99');
    await p.locator('#xfer').scrollIntoViewIfNeeded();
    await p.screenshot({ path: path.join(shots, `xfer-${w}x${h}-3-applied.png`) });
    const undo = p.locator('#xfer button', { hasText: 'Undo this import' });
    ck(`${tag} Undo is offered`, await undo.count() === 1);
    await Promise.all([p.waitForNavigation(), undo.click()]);
    ck(`${tag} undone: flash, the old value, no Undo left`, (await p.locator('.flash.ok', { hasText: 'Undone: 1 setting put back' }).count()) === 1 && php('get', 'starting_coins') === '777' && await p.locator('#xfer button', { hasText: 'Undo this import' }).count() === 0);
    await p.locator('#xfer').scrollIntoViewIfNeeded();
    await p.screenshot({ path: path.join(shots, `xfer-${w}x${h}-4-undone.png`) });
    ck(`${tag} no page errors`, !errs.length, errs);
    await c.close();
  }
  php('reset');
  await b.close();
  console.log('settings_transfer: done');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL crashed: ' + e); process.exit(1); });
