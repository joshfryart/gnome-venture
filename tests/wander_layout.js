// 2.9.81: Wander off the road, landscape phone with the dock: the status chip never sits over the choice column, every wander control can be reached
// above the dock, the place just found ("Visit <place> now") is not hidden under the other choices, and the dock's Wander menu has a Found place entry.
//   node tests/wander_layout.js BASE GAMEDIR   (tests/wander_layout.sh sets it up; tests/wander_layout.php starts the wander for each browser session)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const sizes = [[915, 412, true], [844, 390, true], [667, 375, true], [1280, 800, false]];
  for (let i = 0; i < sizes.length; i++) {
    const [w, h, touch] = sizes[i]; const tag = `[${w}x${h}]`; const phone = touch;
    // Arrange: log in, then wander 5 steps out with a place just found (offered in this browser's session)
    const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    const sid = (await c.cookies()).find(k => k.name.startsWith('garden_sess')).value;
    const place = execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'wander_layout.php'), game, sid]).toString().trim().replace(/^found /, '');
    // Act: open the wander page
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await p.waitForTimeout(600);
    // Assert: the layout
    const r = await p.evaluate((place) => {
      const ih = innerHeight, dh = parseFloat(getComputedStyle(document.body).getPropertyValue('--dock-h')) || 0, floor = ih - dh;
      const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, h: q.height }; };
      const ov = (a, c) => a.l < c.r - 0.5 && a.r > c.l + 0.5 && a.t < c.b - 0.5 && a.b > c.t + 0.5;
      const onTop = e => { const q = box(e); const hit = document.elementFromPoint((q.l + q.r) / 2, (q.t + q.b) / 2); return !!hit && (hit === e || e.contains(hit)); };
      const chip = document.querySelector('main > p.status'); const cb = chip && getComputedStyle(chip).display !== 'none' ? box(chip) : null;
      const list = [...document.querySelectorAll('.advgrid.wander .choicelist .choice')];
      const visit = list.find(e => e.textContent.includes('Visit ' + place));
      const choices = list.map(e => ({ name: e.querySelector('.choice-title') ? e.querySelector('.choice-title').textContent.trim() : e.textContent.trim().slice(0, 30), ...box(e), top: onTop(e), chipOver: !!cb && ov(cb, box(e)) }));
      const lists = [...document.querySelectorAll('.advgrid.wander .choicelist')].map(box);
      const listOverlap = lists.some((a, i) => lists.some((c, j) => j > i && ov(a, c)));
      const chipOverList = !!cb && lists.some(a => ov(cb, a));
      const others = [];
      for (const e of document.querySelectorAll('.advgrid.wander summary')) {   // More, Gather here: may need a scroll, but must then sit above the dock, uncovered
        e.scrollIntoView({ block: 'center' }); const q = box(e);
        others.push({ name: e.textContent.trim().slice(0, 20), b: q.b, floor, top: onTop(e) });
      }
      scrollTo(0, 0);
      return { floor, visit: !!visit, firstIsVisit: list[0] === visit, choices, listOverlap, chipOverList, others };
    }, place);
    ck(`${tag} the place just found has a Visit button (${place})`, r.visit);
    ck(`${tag} Visit is the first choice`, r.firstIsVisit);
    ck(`${tag} no choice list lies over another`, !r.listOverlap);
    ck(`${tag} the status chip is not over the choices`, !r.chipOverList && r.choices.every(x => !x.chipOver), r.choices.filter(x => x.chipOver).map(x => x.name));
    for (const x of r.choices) {
      ck(`${tag} ${x.name}: on screen above the dock without scrolling, nothing over it`, x.t >= 0 && x.b <= r.floor + 1 && x.top, { t: x.t, b: x.b, floor: r.floor, top: x.top });
      if (phone) ck(`${tag} ${x.name}: a 44 px finger target`, x.h >= 43.5, x.h);
    }
    for (const x of r.others) ck(`${tag} ${x.name}: reachable above the dock`, x.b <= x.floor + 1 && x.top, x);
    if (phone && i === 1) {   // the dock's Wander menu: Found place, lit, takes the gnome to the place
      await p.locator('.dockroot button.dk-pc[aria-label="Wander"]').click(); await p.waitForTimeout(400);
      const fp = p.locator('.dockroot .dk-tile[aria-label="Found place"]');
      ck(`${tag} the dock's Wander menu has Found place`, await fp.count() === 1);
      ck(`${tag} Found place is lit (there is a place to visit)`, (await fp.count()) === 1 && !(await fp.first().getAttribute('aria-disabled')));
      if (await fp.count() === 1 && !(await fp.first().getAttribute('aria-disabled'))) {
        await Promise.all([p.waitForLoadState('networkidle'), fp.first().click()]); await p.waitForTimeout(800);
        const body = await p.textContent('main');
        ck(`${tag} Found place visits ${place}`, body.includes(place) && /found this place while exploring/.test(body), p.url());
      }
    }
    ck(`${tag} no page errors`, errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log('wander_layout: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
