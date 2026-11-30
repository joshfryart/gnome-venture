// 2.9.89: the delve redo (delve_v2, on by default) played in a real Chromium, end to end, at 915x412 (landscape phone, dock), 1280x800 (desktop, dock)
// and 430x900 (portrait phone): enter from the Here page, the route menu, floors walked with the torch burning, a fight, leave the page mid-delve and come
// back to the same spot, the guardian's hall and the chest, then a second run knocked out by a creature: the gnome wakes at the entrance, the run is over.
//   node tests/delve_v2_play.js BASE GAMEDIR SHOTDIR   (tests/delve_v2_play.sh sets it up; tests/delve_v2_play.php arranges and reads the state)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const fs = require('fs');
const [base, game, shots] = process.argv.slice(2);
fs.mkdirSync(shots, { recursive: true });
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const helper = (...a) => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'delve_v2_play.php'), game, ...a]).toString().trim();
const state = () => JSON.parse(helper('state'));
const LM = helper('lm');   // Beaverdam Tunnels: an authored floor pool and its hazard
async function settle(p) { await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(350); }
async function shot(p, name) { await p.waitForTimeout(150); await p.screenshot({ path: path.join(shots, name + '.png') }); }
// boxes of the things that must stay above the dock (landscape) and inside the screen
async function boxes(p) {
  return p.evaluate(() => {
    const b = s => { const e = document.querySelector(s); if (!e) return null; const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, w: q.width, h: q.height }; };
    const dock = document.querySelector('.dockroot .dockslip:not(.dk-ghost)') || document.querySelector('.dockroot');
    const dt = dock && document.body.classList.contains('dock-on') ? Math.min(...[...document.querySelectorAll('.dockroot .dockslip:not(.dk-ghost) .dk-tile')].map(e => e.getBoundingClientRect().top).filter(n => n > 0), window.innerHeight) : window.innerHeight;
    return { dock: dt, vw: window.innerWidth, vh: window.innerHeight, sw: document.documentElement.scrollWidth, map: b('.dv2wrap .tmview'), route: b('.dv2route'), strip: b('.dv2strip'), leave: b('.dv2leave button'), stage: b('#advstage'), stageShown: !!document.querySelector('#advstage') && getComputedStyle(document.querySelector('#advstage')).display !== 'none' };
  });
}
async function login(b, w, h, touch) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}
async function enter(p) {
  await p.goto(base + '/here.php'); await settle(p);
  const btn = p.locator('form:has(input[name=do][value=delve]) button');
  if (!(await btn.first().isVisible().catch(() => false))) { await p.locator('[data-pop="hubpop-s-mouth"]:visible').first().click({ timeout: 5000 }).catch(() => {}); await p.waitForTimeout(500); }
  const vis = await btn.first().isVisible().catch(() => false);
  if (vis) await Promise.all([p.waitForNavigation({ timeout: 15000 }).catch(() => {}), btn.first().click()]);
  else await p.evaluate(() => document.querySelector('form:has(input[name=do][value=delve])').submit());
  await settle(p);
  return vis;
}
// one step the way a player would: the button on the page when it is there, else the same form posted with that value
// the chest animation (assets/chest.js) is a dialog over the page; a tap skips it, as a player would
async function dismiss(p) {
  for (let k = 0; k < 6 && await p.locator('dialog.chestov[open]').count(); k++) { await p.locator('dialog.chestov[open]').first().click({ force: true }).catch(() => {}); await p.waitForTimeout(350); }
  if (await p.locator('dialog.chestov[open]').count()) await p.evaluate(() => document.querySelectorAll('dialog.chestov[open]').forEach(d => d.close()));
}
async function press(p, sel, name, value) {
  await dismiss(p);
  const el = p.locator(sel);
  if (await el.count() && await el.first().isVisible().catch(() => false) && await el.first().isEnabled().catch(() => false)) { await el.first().click(); await settle(p); return 'tap'; }
  await p.evaluate(([name, value]) => {
    const f = document.querySelector(name === 'go' ? 'form.tmform' : 'form.dv2routeform') || document.forms[0];
    const bt = document.createElement('button'); bt.type = 'submit'; bt.name = name; bt.value = value; bt.hidden = true; f.appendChild(bt); bt.click();
  }, [name, value]);
  await settle(p); return 'post';
}
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const sizes = [[915, 412, true], [1280, 800, false], [430, 900, true]];
  for (const [w, h, touch] of sizes) {
    const tag = `${w}x${h}`;
    helper('setup', LM);
    const { c, p, errs } = await login(b, w, h, touch);
    // Act: enter from the Here page
    const viaPop = await enter(p);
    let s = state();
    ck(`[${tag}] entered from the Here page (${viaPop ? 'its popover button' : 'the form'}): a v2 delve at the route menu`, s.status === 'active' && s.v2 && !s.floor && p.url().includes('adventure.php'), s);
    const rb = await boxes(p);
    ck(`[${tag}] the route menu shows its choices`, (await p.locator('button.dv2node.go').count()) >= 2 && !!rb.route);
    ck(`[${tag}] no sideways scroll`, rb.sw <= rb.vw + 1, rb);
    if (w > h) ck(`[${tag}] landscape: the whole route sits above the dock, no scene picture over it`, rb.route && rb.route.b <= rb.dock + 2 && !rb.stageShown, rb);
    await shot(p, `${tag}-01-route`);
    let fought = 0, floors = 0, walks = 0, posted = 0, resumed = false, torchSeen = false, layoutOk = null, stuck = '';
    for (let i = 0; i < 260; i++) {
      s = state();
      if (s.status !== 'active') break;
      if (s.enc) {
        if (!fought) { await p.goto(base + '/adventure.php'); await settle(p); await shot(p, `${tag}-03-${s.enc === 'creature' ? 'fight' : 'trap'}`); }
        fought++; helper('win'); await p.goto(base + '/adventure.php'); await settle(p); continue;
      }
      await dismiss(p);
      if (await p.locator('form:has(input[name=do][value=chest]) button').count()) { await p.locator('form:has(input[name=do][value=chest]) button').first().click(); await settle(p); continue; }
      const t = helper('tap').split('\n').pop();
      if (t === 'none') break;
      if (t === 'stuck') { stuck = JSON.stringify(s); break; }
      if (t.startsWith('menu')) {
        const id = t.slice(5).split(',')[0];
        const how = await press(p, `button.dv2node.go[value="${id}"]`, 'pick', id); if (how === 'post') posted++;
        const s2 = state();
        if (s2.floor) {
          floors++;
          await p.goto(base + '/adventure.php'); await settle(p);
          if (floors === 1) {
            const fb = await boxes(p);
            layoutOk = !!fb.map && fb.map.w > 150 && fb.sw <= fb.vw + 1 && !fb.stageShown && (w < h || (fb.map.b <= fb.dock + 30 && fb.strip && fb.strip.t < fb.dock && fb.leave && fb.leave.b <= fb.dock + 2));
            ck(`[${tag}] a floor: the tile map is the picture (no scene picture), ${w > h ? 'map left of the strip, both above the dock' : 'map then the strip'}`, layoutOk, fb);
            await shot(p, `${tag}-02-floor`);
          }
        }
        continue;
      }
      if (t === 'quick') { await press(p, '.dv2quick button', 'x', 'x'); continue; }
      const [xy] = t.split(' ');
      const before = state();
      const how = await press(p, `button[name="go"][value="${xy}"]:not([disabled])`, 'go', xy); if (how === 'post') posted++;
      walks++;
      const after = state();
      if (!torchSeen && before.floor && after.floor && after.torch < before.torch) torchSeen = true;
      if (!resumed && after.status === 'active' && after.floor && !after.enc) {
        // leave the page mid-delve (the Here page, the world) and come back: the same floor, the same tile, the same torch
        await p.goto(base + '/here.php'); await settle(p); await shot(p, `${tag}-04-away`);
        await p.goto(base + '/world.php'); await settle(p);
        await p.goto(base + '/adventure.php'); await settle(p);
        const back = state();
        resumed = back.status === 'active' && back.x === after.x && back.y === after.y && back.torch === after.torch && back.at === after.at;
        ck(`[${tag}] left the page mid-delve and came back: same floor, tile and torch`, resumed && (await p.locator('.dv2wrap').count()) === 1, [after, back]);
        await shot(p, `${tag}-05-back`);
      }
      if (after.floor && after.torch !== null && after.torch <= 0) { await shot(p, `${tag}-06-torch-out`); }
    }
    s = state();
    ck(`[${tag}] the torch burns as the gnome walks`, torchSeen);
    ck(`[${tag}] played to the end: every stage, the guardian and the chest (${floors} floors, ${walks} walks, ${fought} fights or traps, ${posted} posted off-screen)`, s.status === 'done' && s.depth === s.steps && s.log.join(' ').includes('Delve cleared'), stuck || s);
    ck(`[${tag}] the scene is gone`, s.scenes === 0);
    await p.goto(base + '/adventure.php'); await settle(p); await shot(p, `${tag}-07-cleared`);
    ck(`[${tag}] after the delve the gnome is at the entrance again`, s.loc === s.from, s);
    // a second run: knocked out on a floor
    helper('setup', LM);
    await enter(p);
    const id = helper('tap').split('\n').pop().slice(5).split(',')[0];
    await press(p, `button.dv2node.go[value="${id}"]`, 'pick', id);
    if (state().q) { await press(p, '.dv2quick button', 'x', 'x'); const id2 = helper('tap').split('\n').pop().slice(5).split(',')[0]; await press(p, `button.dv2node.go[value="${id2}"]`, 'pick', id2); }
    helper('fight'); await p.goto(base + '/adventure.php'); await settle(p); await shot(p, `${tag}-08-ko-fight`);
    ck(`[${tag}] a creature jumps out on the floor`, state().enc === 'creature');
    helper('ko'); await p.goto(base + '/adventure.php'); await settle(p);
    s = state();
    ck(`[${tag}] knocked out: the run is over, the gnome wakes at the delve's entrance with health left`, s.status === 'ko' && s.loc === s.from && s.hp >= 1 && s.scenes === 0, s);
    ck(`[${tag}] ... and the page is not stuck in the delve`, !p.url().includes('adventure.php') || (await p.locator('.dv2wrap, .dv2route').count()) === 0, p.url());
    await shot(p, `${tag}-09-woke`);
    ck(`[${tag}] no page errors`, errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log(fails ? fails + ' FAILED' : 'delve_v2_play: done');
  process.exit(fails ? 1 : 0);
})();
