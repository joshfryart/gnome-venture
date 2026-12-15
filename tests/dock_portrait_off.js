// 3.0.03: the player's switch for the portrait phone dock. node tests/dock_portrait_off.js BASE [SHOTDIR]   (tests/dock_portrait_off.sh sets it up)
const { chromium } = require('playwright');
const path = require('path');
const [base, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
async function login(b, w, h) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: true, isMobile: true });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
async function load(p, url) {
  await p.goto(base + url, { waitUntil: 'networkidle' });
  await p.waitForFunction(() => document.readyState === 'complete', null, { timeout: 20000 }).catch(() => {});
  await p.waitForTimeout(400);
}
async function shot(p, name) { if (shots) await p.screenshot({ path: path.join(shots, name + '.png') }); }
const state = () => {
  const root = document.getElementById('dockroot');
  const shown = s => [...document.querySelectorAll(s)].filter(e => getComputedStyle(e).display !== 'none' && e.offsetParent !== null).length;
  const dockPieces = [...document.querySelectorAll('#dockroot .dock .dk-pc')].filter(e => e.getBoundingClientRect().height > 0).length;
  return { on: !!root && getComputedStyle(root).display !== 'none', pieces: dockPieces, ready: document.body.classList.contains('dock-ready'), noport: document.body.classList.contains('dock-noport'),
    header: shown('header.banner'), bottom: shown('.bottombar'), strip: shown('.statusstrip'), fb: shown('#dockroot .dockfb'), pageW: document.documentElement.scrollWidth, vw: innerWidth };
};
async function setSwitch(p, v) {
  await load(p, '/account.php');
  await p.selectOption('#dockport select[name=dock_port]', v);
  await Promise.all([p.waitForNavigation(), p.click('#dockport button')]);
  await p.waitForTimeout(300);
}
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  // the reference: what a portrait tablet shows (the old chrome, no dock)
  { const { c, p } = await login(b, 768, 1024); await load(p, '/garden.php'); var tab = await p.evaluate(state); await c.close(); }
  ck('[768x1024] portrait tablet: old chrome, no dock', !tab.on && tab.header + tab.bottom + tab.strip >= 1, tab);
  for (const [w, h] of [[412, 915], [360, 780]]) {
    const tag = `[${w}x${h}]`;
    const { c, p, errs } = await login(b, w, h);
    // default: on
    await load(p, '/garden.php');
    await p.evaluate(() => { const t = document.getElementById('wrentour'); if (t) t.hidden = true; });
    let s = await p.evaluate(state);
    ck(`${tag} default: the portrait dock is drawn, no old chrome`, s.on && s.ready && s.pieces >= 7 && !s.noport && s.header + s.bottom + s.strip === 0, s);
    await load(p, '/account.php');
    ck(`${tag} Account has the switch, set to On`, await p.evaluate(() => { const e = document.querySelector('#dockport select[name=dock_port]'); return !!e && e.value === 'on' && /Phone dock in portrait/.test(document.getElementById('dockport').textContent); }));
    await shot(p, `dock_port_on_${w}`);
    // off
    await setSwitch(p, 'off');
    ck(`${tag} saved: the page says so`, /phone dock is off in portrait/i.test(await p.evaluate(() => document.body.innerText)));
    await load(p, '/garden.php');
    s = await p.evaluate(state);
    ck(`${tag} off: no dock, no dock fallback list, no dock-ready`, !s.on && !s.ready && s.fb === 0 && s.pieces === 0 && s.noport, s);
    ck(`${tag} off: the old chrome shows exactly as on a portrait tablet`, s.header === tab.header && s.bottom === tab.bottom && s.strip === tab.strip && s.header + s.bottom + s.strip >= 1, { s, tab });
    ck(`${tag} off: no sideways scroll`, s.pageW <= s.vw + 1, s);
    await shot(p, `dock_port_off_${w}`);
    await load(p, '/adventure.php'); s = await p.evaluate(state);
    ck(`${tag} off: also on the adventure page`, !s.on && s.header + s.bottom + s.strip >= 1, s);
    await load(p, '/account.php');
    ck(`${tag} off: Account shows Off, and is reachable (old chrome)`, await p.evaluate(() => document.querySelector('#dockport select[name=dock_port]').value === 'off'));
    // landscape keeps the dock, and turning back redraws the old chrome
    await p.setViewportSize({ width: h, height: w }); await p.waitForTimeout(800);
    s = await p.evaluate(state);
    ck(`${tag} off, turned to landscape: the dock is there`, s.on && s.ready && s.pieces >= 7, s);
    await shot(p, `dock_port_off_land_${w}`);
    await p.setViewportSize({ width: w, height: h }); await p.waitForTimeout(800);
    s = await p.evaluate(state);
    ck(`${tag} off, back to portrait: no dock, old chrome`, !s.on && s.header + s.bottom + s.strip >= 1, s);
    // on again
    await setSwitch(p, 'on');
    await load(p, '/garden.php'); await p.evaluate(() => { const t = document.getElementById('wrentour'); if (t) t.hidden = true; });
    s = await p.evaluate(state);
    ck(`${tag} on again: the dock is back, old chrome gone`, s.on && s.ready && s.pieces >= 7 && !s.noport && s.header + s.bottom + s.strip === 0, s);
    ck(`${tag} no script errors`, errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log('dock_portrait_off: done' + (fails ? ` ${fails} failed` : ''));
  process.exit(fails ? 1 : 0);
})();
