// 2.9.90 rebuild the area: act animations in a real Chromium (claude/plan-rebuild-final.md sections 8, 10; assets/actfx.js, assets/actfx.css).
//   node tests/actfx.js BASE GAMEDIR [SHOTDIR]   (tests/actfx.sh sets it up; tests/actfx.php arrange puts "sprout" at a rest stop, effects on)
// At 915 x 412 (landscape dock), 1280 x 800 (desktop), 390 x 844 and 430 x 900 (portrait): the overlay is inside the view (above the dock), no style
// attribute in its DOM, 3-8 emoji, a tap (pointerdown) removes it, everything gone by 2.1 s; reduced motion = one still icon; pftslow = one still icon.
// A real act in its card (JSON path: the reply has fx, the effect plays by the result) and the full-page path (flash data-fx, plays once on load, not again).
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const arrange = () => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'actfx.php'), game, 'arrange']).toString().trim();
async function login(b, w, h, touch, extra) {
  const c = await b.newContext(Object.assign({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch }, extra || {}));
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
// the overlay as it is now: box, items, style attributes, the room it must stay in
const probe = (p) => p.evaluate(() => {
  const ov = document.querySelector('.afx'), ban = document.querySelector('.afx-ban');
  const plate = document.body.classList.contains('dock-on') ? document.querySelector('.dockroot #dockplate') : null, pr = plate && plate.getBoundingClientRect();
  const floor = pr && pr.height > 0 && pr.top > 40 ? pr.top : window.innerHeight;
  if (!ov) return { ov: false, ban: !!ban };
  const r = ov.getBoundingClientRect();
  const styled = [ov, ...ov.querySelectorAll('*')].concat(ban ? [ban, ...ban.querySelectorAll('*')] : []).filter(e => e.hasAttribute('style')).length;
  return { ov: true, ban: !!ban, l: r.left, t: r.top, r: r.right, b: r.bottom, w: r.width, h: r.height, vw: document.documentElement.clientWidth, floor,
    n: ov.querySelectorAll('.afx-i').length, still: ov.querySelectorAll('.afx-still').length, styled, hidden: ov.getAttribute('aria-hidden'), pe: getComputedStyle(ov).pointerEvents,
    inDlg: !!ov.closest('dialog'), fs: parseFloat(getComputedStyle(ov).fontSize) };
});
const play = (p, fx, sel) => p.evaluate(([fx, sel]) => window.gvActFx(fx, sel ? document.querySelector(sel) : null), [fx, sel]);
const gone = async (p) => p.evaluate(() => !document.querySelector('.afx, .afx-ban'));
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const sizes = [[915, 412, true], [1280, 800, false], [390, 844, true], [430, 900, true]].filter(s => !process.env.ONLY || process.env.ONLY === s[0] + 'x' + s[1]);
  for (const [w, h, touch] of sizes) {
    const tag = `[${w}x${h}]`;
    const ready = arrange(); ck(`${tag} arranged: ${ready}`, /^ready \d+$/.test(ready), ready);
    const { c, p, errs } = await login(b, w, h, touch);
    await p.goto(base + '/here.php', { waitUntil: 'networkidle' }); await p.waitForTimeout(300);
    ck(`${tag} actfx.js and actfx.css are on the page`, await p.evaluate(() => typeof window.gvActFx === 'function' && !!document.querySelector('link[href*="assets/actfx.css"]')));
    // the plain act effect, anchored on the picture
    await play(p, { k: 'check', r: 'win', i: '🔨', latch: '', ms: 0, crate: 0 }, '.hubscene');
    await p.waitForTimeout(250);
    let s = await probe(p);
    ck(`${tag} check win: one overlay, 3-8 emoji (${s.n})`, s.ov && s.n >= 3 && s.n <= 8, s);
    ck(`${tag} the overlay is 160 x 96, inside the view and above the dock`, s.ov && Math.round(s.w) === 160 && Math.round(s.h) === 96 && s.l >= 0 && s.r <= s.vw && s.t >= 0 && s.b <= s.floor + 1, s);
    ck(`${tag} no style attribute in its DOM; aria-hidden; no pointer events`, s.ov && s.styled === 0 && s.hidden === 'true' && s.pe === 'none', s);
    ck(`${tag} emoji ${h < 420 ? 16 : 20} px`, s.fs === (h < 420 ? 16 : 20), s.fs);
    if (shots) await p.screenshot({ path: path.join(shots, `actfx-${w}-check.png`) });
    await p.waitForTimeout(1000);
    ck(`${tag} gone after its 0.8 s`, await gone(p));
    // latch + milestone: the second effect and the banner, all gone by 2.1 s
    const t0 = Date.now();
    await play(p, { k: 'tend', r: 'win', i: '🌿', latch: 'repairs', ms: 34, crate: 0 }, '.hubscene');
    await p.waitForTimeout(800);
    s = await probe(p);
    const word = await p.evaluate(() => { const e = document.querySelector('.afx .afx-word'); return e ? (e.textContent || e.getAttribute('data-word') || '') : ''; });   // 2.9.90: a drawn stamp sprite keeps its word in data-word
    const banTxt = await p.evaluate(() => (document.querySelector('.afx-ban') || {}).textContent || '');
    ck(`${tag} latch: the stamp word "${word}" and the 🌟 burst`, word === 'Mended' && s.n >= 3 && s.n <= 12, s);
    ck(`${tag} milestone: the banner "${banTxt.replace(/🌸/g, '').trim()}" under the header, in the view`, /Scaffolds up/.test(banTxt) && await p.evaluate(() => { const r = document.querySelector('.afx-ban').getBoundingClientRect(); return r.top >= 0 && r.left >= 0 && r.right <= document.documentElement.clientWidth && r.width > 0; }));
    ck(`${tag} no style attribute (banner and overlay)`, s.styled === 0, s);
    if (shots) await p.screenshot({ path: path.join(shots, `actfx-${w}-latch.png`) });
    await p.waitForTimeout(Math.max(0, 2100 - (Date.now() - t0)));
    ck(`${tag} everything gone by 2.1 s`, await gone(p));
    // a tap removes it at once
    await play(p, { k: 'contest', r: 'win', i: '🏆' }, '.hubscene'); await p.waitForTimeout(100);
    ck(`${tag} playing`, (await probe(p)).ov);
    await p.mouse.move(5, 5); await p.mouse.down(); await p.mouse.up();
    ck(`${tag} pointerdown removes it`, await gone(p));
    // every kind plays something, none throws
    const kinds = ['check', 'craft', 'tend', 'contest', 'pick', 'power', 'collect', 'lore', 'rest', 'buy', 'snack', 'swap', 'seedswap', 'gossip', 'thread', 'mend_board', 'tidy_yard', 'fill_shelf', 'hang_lanterns', 'town', 'read', 'quiz', 'crate', 'job'];   // job: a work session on a stop job (repair, larder, help)
    const counts = await p.evaluate((kinds) => kinds.flatMap(k => ['win', 'miss'].map(r => { window.gvActFx({ k, r, i: '🔨', crate: k === 'crate' ? 1 : 0 }, document.querySelector('.hubscene')); const n = document.querySelectorAll('.afx .afx-i').length; return [k + '/' + r, n]; })), kinds);
    ck(`${tag} each act kind (and town square act, crate) plays 1-8 emoji`, counts.every(([, n]) => n >= 1 && n <= 8), counts.filter(([, n]) => n < 1 || n > 8));
    await p.mouse.down(); await p.mouse.up();
    // 3.0.05: a job's day of work plays the job's own icon (🥫 Stock the larder, 💛 Help a local, 🔎 a search), not always the repair hammer
    const jobIc = await p.evaluate(() => {   // the main emoji as drawn (its text, or its sprite where the icon has pixel art): a job's is the same as a check's with that icon
      const main = (k, r, i) => { window.gvActFx({ k, r, i }, document.querySelector('.hubscene')); const m = document.querySelector('.afx .afx-m'); const im = m && m.querySelector('img'); return m ? m.textContent + (im ? im.getAttribute('src') : '') : ''; };
      return ['🥫', '💛', '🔎', '🔨'].flatMap(i => ['win', 'miss'].map(r => [i + '/' + r, main('job', r, i), main('check', r, i)]));
    });
    ck(`${tag} job: the main emoji is the job's icon`, jobIc.every(([, j, c]) => j !== '' && j === c) && jobIc.filter(([ir]) => !ir.startsWith('🔨')).every(([ir, j]) => j === ir.split('/')[0]), jobIc);
    await p.mouse.down(); await p.mouse.up();
    // a real act in its card: the JSON reply has fx and the effect plays by the result
    const hs = await p.evaluate(() => { const a = document.querySelector('.hubscene a.hs[id^="hs-s-do"]'); return a ? a.id : ''; });
    ck(`${tag} the picture has a Do spot`, !!hs);
    let replyFx = null;
    p.on('response', async (r) => { if (/town\.php/.test(r.url()) && r.request().method() === 'POST') { try { const j = await r.json(); if (j && 'html' in j) replyFx = j.fx || false; } catch (e) {} } });
    let played = false;
    const btns = await p.evaluate((hs) => { const d = document.getElementById('hubpop-' + hs.slice(3)); return d ? d.querySelectorAll('.doacts button:not([disabled])').length : 0; }, hs);
    if (hs && btns) {
      await p.locator('#' + hs).click({ force: true }); await p.waitForTimeout(400);
      await p.evaluate(() => { window.__afxSeen = 0; new MutationObserver(() => { if (document.querySelector('.afx')) window.__afxSeen = 1; }).observe(document.documentElement, { childList: true, subtree: true }); });
      await p.locator('dialog[open] .doacts button:not([disabled])').first().click();
      await p.waitForFunction(() => window.__afxSeen === 1, null, { timeout: 8000 }).catch(() => {});
      played = await p.evaluate(() => window.__afxSeen === 1);
      const res = await p.evaluate(() => { const d = document.querySelector('dialog[open]'); const r = d && d.querySelector('.doresult'); return r ? r.textContent.trim() : ''; });
      ck(`${tag} a real act in its card: the reply has fx ${JSON.stringify(replyFx)}`, replyFx && typeof replyFx.k === 'string' && replyFx.k !== '', replyFx);
      ck(`${tag} the effect played, the result text is on screen (${res.slice(0, 50)})`, played && res.length > 0);
      s = await probe(p);
      if (s.ov) ck(`${tag} in the open card (top layer), inside the view`, s.inDlg && s.l >= 0 && s.r <= s.vw && s.t >= 0 && s.b <= s.floor + 1, s);
      if (shots) await p.screenshot({ path: path.join(shots, `actfx-${w}-card.png`) });
      await p.keyboard.press('Escape'); await p.waitForTimeout(300);
    } else ck(`${tag} the Do spot has a button to press`, false, btns);
    // the full-page path: a post without script (flash + redirect), the next page plays it once
    await p.waitForTimeout(2100);
    const posted = await p.evaluate(async () => {
      const f = [...document.querySelectorAll('dialog .doblock form')].find(x => x.querySelector('button:not([disabled])'));
      if (!f) return 'no form';
      const fd = new FormData(f); const bt = f.querySelector('button:not([disabled])'); if (bt.name && !fd.has(bt.name)) fd.append(bt.name, bt.value);
      fd.set('back', 'here.php');
      const r = await fetch(f.getAttribute('action') || 'town.php', { method: 'POST', body: fd, credentials: 'same-origin', redirect: 'manual' });   // the flash waits for the next page
      return r.type === 'opaqueredirect' || r.ok ? 'ok' : 'http ' + r.status;
    });
    ck(`${tag} a plain post of another act (${posted})`, posted === 'ok');
    await p.goto(base + '/here.php', { waitUntil: 'domcontentloaded' });
    await p.waitForTimeout(250);
    const fp = await p.evaluate(() => ({ dfx: document.querySelectorAll('.flash[data-fx], .msglog li[data-fx]').length, done: document.querySelectorAll('.flash[data-fxdone], .msglog li[data-fxdone]').length, ov: !!document.querySelector('.afx') }));
    ck(`${tag} full page: the flash line carries data-fx and plays once on load`, fp.dfx >= 1 && fp.done === fp.dfx && fp.ov, fp);
    if (shots) await p.screenshot({ path: path.join(shots, `actfx-${w}-page.png`) });
    await p.waitForTimeout(2100);
    await p.goto(base + '/here.php', { waitUntil: 'domcontentloaded' }); await p.waitForTimeout(250);
    const fp2 = await p.evaluate(() => ({ dfx: document.querySelectorAll('.flash[data-fx], .msglog li[data-fx]').length, ov: !!document.querySelector('.afx') }));
    ck(`${tag} the next page: no data-fx, nothing plays again`, fp2.dfx === 0 && !fp2.ov, fp2);
    // sessionStorage pftslow = a still icon
    await p.evaluate(() => sessionStorage.setItem('pftslow', '1'));
    await play(p, { k: 'contest', r: 'win', i: '🏆', latch: 'cheer' }, '.hubscene'); await p.waitForTimeout(100);
    s = await probe(p);
    ck(`${tag} pftslow: one still icon`, s.ov && s.n === 1 && s.still === 1 && s.styled === 0, s);
    await p.waitForTimeout(1300);
    ck(`${tag} pftslow: gone after its fade`, await gone(p));
    await p.evaluate(() => sessionStorage.removeItem('pftslow'));
    ck(`${tag} no script errors`, errs.length === 0, errs);
    await c.close();
    // reduced motion: one still icon (also for a latch and a milestone)
    const R = await login(b, w, h, touch, { reducedMotion: 'reduce' });
    await R.p.goto(base + '/here.php', { waitUntil: 'networkidle' });
    await play(R.p, { k: 'check', r: 'win', i: '🔨', latch: 'repairs', ms: 50 }, '.hubscene'); await R.p.waitForTimeout(150);
    s = await probe(R.p);
    ck(`${tag} reduced motion: one still icon, no style attribute`, s.ov && s.n === 1 && s.still === 1 && s.styled === 0, s);
    ck(`${tag} reduced motion: the still icon does not move`, await R.p.evaluate(() => getComputedStyle(document.querySelector('.afx-still')).animationName === 'none'));
    if (shots) await R.p.screenshot({ path: path.join(shots, `actfx-${w}-still.png`) });
    await R.p.waitForTimeout(1300);
    ck(`${tag} reduced motion: faded and gone`, await gone(R.p));
    ck(`${tag} reduced motion: no script errors`, R.errs.length === 0, R.errs);
    await R.c.close();
  }
  await b.close();
  console.log('actfx: done');
  console.log(fails ? fails + ' FAILED' : 'all ok');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL crashed: ' + (e && e.stack || e)); process.exit(1); });
