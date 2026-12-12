// node trail_pop.js BASE : on a Trail tile page, what just happened floats over the map and joins the one toast box (no second box over the message bar)
const { chromium } = require('playwright');
(async () => {
  const base = process.argv[2];
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const p = await (await b.newContext({ viewport: { width: 390, height: 760 } })).newPage();
  let bad = 0; const fail = m => { console.log('FAIL ' + m); bad++; };
  const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  await p.evaluate(() => sessionStorage.clear());   // the login may have landed here already: a reload does not announce the same line again
  // every toast box the page shows is noted as it is added (a phone toast is gone again after 2.5 s: a slow runner must not miss it)
  // 3.0.01: where the dock is drawn (landscape, and now a portrait phone) a message goes to the bell: its newest line shows beside it (.dk-note.dk-in), as in landscape
  await p.addInitScript(() => { window.__toasts = []; new MutationObserver(ms => ms.forEach(m => { if (m.type === 'attributes') { const n = m.target; if (n.classList.contains('dk-note') && n.classList.contains('dk-in')) window.__toasts.push(n.textContent); return; } m.addedNodes.forEach(n => { if (n.nodeType === 1 && n.classList.contains('toasts')) window.__toasts.push(n.textContent); }); })).observe(document, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] }); });
  await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' });
  // 2.9.89: with the dock on the line shows once, as a message (the toast box), with no second bubble over the gnome (.tmpop); without the dock the bubble floats over the map as before
  const dockOn = await p.evaluate(() => document.body.classList.contains('dock-on'));
  if (dockOn) {
    await p.waitForFunction(() => window.__toasts.length > 0, null, { timeout: 3000 }).catch(() => fail('dock on: what just happened is not shown as a message'));
    if (await p.locator('.tilemap .tmpop').count()) fail('dock on: a second bubble floats over the gnome');
  } else await p.waitForSelector('.tilemap .tmpop', { timeout: 3000 }).catch(() => fail('nothing floats over the map'));
  const cam = await p.evaluate(() => { const m = document.querySelector('.tilemap[data-clamp]'); return m ? [+m.dataset.x0, +m.dataset.y0, +m.dataset.mw, +m.dataset.mh] : null; });
  if (!cam) fail('the Trail map has no camera clamp'); else if (cam[0] < -1 || cam[1] < -1 || cam[0] + 8 > cam[2] + 1 || cam[1] + 8 > cam[3] + 1) fail('the camera shows empty ground past the map edge: ' + cam);
  if (await p.locator('.trailtoast').count()) fail('the old fixed top box is back');
  if (await p.locator('.toasts').count() > 1) fail('two toast boxes at once');
  if (await p.locator('[data-gvtoast]').count()) fail('the hidden carrier was not consumed');
  const r = await p.evaluate(() => { const v = document.querySelector('.tilemap .tmview').getBoundingClientRect(), o = document.querySelector('.tilemap .tmpop'); if (!o) return null; const q = o.getBoundingClientRect(); return q.left >= v.left - 1 && q.right <= v.right + 1 && q.top >= v.top - 1; });
  if (r === false) fail('the pop-up spills outside the map');
  // walking swaps the page in place: whatever the reply says just happened must still show (toast + pop-up), not be left as a hidden carrier
  let carried = false; p.on('response', async r => { if (r.request().method() === 'POST' && /adventure\.php/.test(r.url())) { const t = await r.text().catch(() => ''); if (t.includes('data-gvtoast')) carried = true; } });
  const reach = p.locator('.tilemap .tmt.reach').first();
  if (await reach.count()) {
    await reach.click(); await p.waitForTimeout(1500);
    if (await p.locator('[data-gvtoast]').count()) fail('after walking, the carrier was left unread (no notification)');
    if (carried && !(await p.locator('.tilemap .tmpop, .toasts').count())) fail('walked: the reply had a message but nothing was shown');
    console.log('walk reply carried a message: ' + carried);
  } else fail('no tile to walk to');
  // the same journal line must not be announced twice (a step that adds none), a new one must
  await p.waitForTimeout(4500);
  const shown = async key => p.evaluate(([k, dockOn]) => { document.querySelectorAll('.tmpop, .toasts').forEach(x => x.remove()); const c = document.createElement('div'); c.hidden = true; c.setAttribute('data-gvtoast', k); c.textContent = 'You find a test clover.'; document.body.appendChild(c);
    const show = window.gvShowToasts; let n = 0; window.gvShowToasts = nodes => { n += [...nodes].filter(x => x.textContent.trim() === 'You find a test clover.').length; return show(nodes); };   // the line handed to the message stack (the box may fold it into "+1 more" behind an error)
    try { gvPageToasts(); } finally { window.gvShowToasts = show; }
    return dockOn ? n + document.querySelectorAll('.tmpop').length : document.querySelectorAll('.tmpop').length; }, [key, dockOn]);   // dock on: announced once, as a message, and no bubble
  const k1 = await shown('9:5:111'), k2 = await shown('9:5:111'), k3 = await shown('9:6:222');
  if (k1 !== 1) fail('a new journal line is not announced (' + k1 + ')');
  if (k2 !== 0) fail('the same journal line is announced again (' + k2 + ')');
  if (k3 !== 1) fail('the next new line is not announced (' + k3 + ')');
  // messages wait while a fight's end scene plays on the map, then show
  const msgSel = '.toasts, .dockroot .dk-note.dk-in';   // a pop-up, or the line beside the dock's bell
  await p.evaluate(() => { document.querySelectorAll('.toasts').forEach(x => x.remove()); document.querySelectorAll('.dk-note').forEach(x => x.classList.remove('dk-in')); document.body.classList.add('fs-hold'); const d = document.createElement('div'); d.className = 'flash ok'; d.textContent = 'You find a held clover.'; gvShowToasts([d]); });
  await p.waitForTimeout(300);
  if (await p.locator(msgSel).count()) fail('a message covered the end scene while it was playing');
  await p.evaluate(() => document.body.classList.remove('fs-hold'));
  await p.waitForSelector(msgSel, { timeout: 2000 }).catch(() => fail('the held message never showed after the end scene'));
  if (errs.length) fail('page errors: ' + errs.join(' | '));
  console.log(bad ? bad + ' FAILED' : 'trail pop ok'); await b.close(); process.exit(bad ? 1 : 0);
})();
