// 2.9.81: the wander scroll in a real Chromium (tests/wander_scroll.sh sets it up; tests/wander_scroll_setup.php starts the wander for each browser session).
//   node tests/wander_scroll.js BASE GAMEDIR
// At 915x412 and 844x390 (landscape phones, the dock at 75%), 1280x800 and 430x900: every control is on screen above the dock, nothing overlaps,
// touch targets are 44 px, text is 11 px or more. Go deeper animates the scroll and it ends at the new depth; with reduced motion nothing animates;
// after a find the tag's number is the server's count.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra).slice(0, 400) : '')); fails++; } };
const setup = (sid, mode) => JSON.parse(execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'wander_scroll_setup.php'), game, sid, mode]).toString().trim().split('\n').pop());

async function login(b, w, h, touch, reduced) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch, reducedMotion: reduced ? 'reduce' : 'no-preference' });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  const sid = (await c.cookies()).find(k => k.name.startsWith('garden_sess')).value;
  return { c, p, errs, sid };
}

// the layout, measured in the page: the floor is the top of whatever is fixed along the bottom (the dock, or the tab bar)
const layout = () => {
  const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, h: q.height, w: q.width }; };
  const ov = (a, c) => a.l < c.r - 0.5 && a.r > c.l + 0.5 && a.t < c.b - 0.5 && a.b > c.t + 0.5;
  let floor = innerHeight;
  for (const e of document.querySelectorAll('body *')) {
    const cs = getComputedStyle(e); if (cs.position !== 'fixed' || cs.display === 'none' || cs.visibility === 'hidden' || e.closest('dialog, .toasts, .toast')) continue;
    const q = e.getBoundingClientRect(); if (q.height > 20 && q.width > innerWidth * 0.6 && q.bottom >= innerHeight - 2 && q.top > innerHeight * 0.5) floor = Math.min(floor, q.top);
  }
  const dock = document.querySelector('.dockroot .dock'); if (dock && getComputedStyle(document.querySelector('.dockroot')).display !== 'none') { const dh = parseFloat(getComputedStyle(document.body).getPropertyValue('--dock-h')) || 0; if (dh) floor = Math.min(floor, innerHeight - dh); }
  const onTop = e => { const q = box(e); const hit = document.elementFromPoint((q.l + q.r) / 2, (q.t + q.b) / 2); return !!hit && (hit === e || e.contains(hit)); };
  const sc = document.getElementById('wscroll');
  const ctl = [...sc.querySelectorAll('.ws-rail .ws-b, .ws-visit')].map(e => ({ name: (e.querySelector('b') || e).textContent.trim(), ...box(e), top: onTop(e) }));
  const parts = ['.ws-head', '.ws-tag', '.ws-slip', '.ws-card', '.ws-rail'].map(s => [s, sc.querySelector(s)]).filter(x => x[1]).map(([s, e]) => ({ s, ...box(e) }));
  const pairs = [];
  for (let i = 0; i < parts.length; i++) for (let j = i + 1; j < parts.length; j++) if (ov(parts[i], parts[j])) pairs.push(parts[i].s + ' / ' + parts[j].s);
  const btns = [...sc.querySelectorAll('.ws-rail .ws-b')].map(box);
  const railOv = btns.some((a, i) => btns.some((c, j) => j > i && ov(a, c)));
  const scr = box(sc.querySelector('.ws-scroll')), rail = box(sc.querySelector('.ws-rail'));
  let small = [];
  const walk = document.createTreeWalker(sc, NodeFilter.SHOW_TEXT);
  for (let n = walk.nextNode(); n; n = walk.nextNode()) {
    if (!n.textContent.trim()) continue; const el = n.parentElement; const cs = getComputedStyle(el);
    if (el.closest('svg, .ws-defs') || cs.display === 'none' || cs.visibility === 'hidden' || !el.getClientRects().length) continue;
    const fs = parseFloat(cs.fontSize); if (fs < 10.95) small.push(n.textContent.trim().slice(0, 20) + ' ' + fs);
  }
  return { floor, ctl, pairs, railOv, railUnderScroll: rail.t >= scr.b - 1, small, sw: parseFloat(getComputedStyle(sc).getPropertyValue('--sw')) };
};

(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  for (const [w, h, touch] of [[915, 412, true], [844, 390, true], [1280, 800, false], [430, 900, true]]) {
    const tag = `[${w}x${h}]`;
    // Arrange: 5 steps out from Cloverholt, one place just found
    const { c, p, errs, sid } = await login(b, w, h, touch, false);
    const st = setup(sid, 'start');
    // Act
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await p.waitForTimeout(1800);   // the first unroll (1.15 s) has played
    const r = await p.evaluate(layout);
    // Assert
    ck(`${tag} the scroll is drawn (no ring map)`, await p.locator('#wscroll').count() === 1 && await p.locator('.hoopmap, .advgrid.wander').count() === 0);
    ck(`${tag} six rail controls and Visit`, r.ctl.length === 7, r.ctl.map(x => x.name));
    for (const x of r.ctl) {
      ck(`${tag} ${x.name}: on screen above the floor (${Math.round(r.floor)}), nothing over it`, x.t >= 0 && x.b <= r.floor + 1 && x.top, { t: x.t, b: x.b, top: x.top });
      if (touch) ck(`${tag} ${x.name}: a 44 px finger target`, x.h >= 43.5 && x.w >= 43.5, [x.w, x.h]);
    }
    ck(`${tag} header, tag, Latest slip, found card and rail do not overlap`, r.pairs.length === 0, r.pairs);
    ck(`${tag} the rail buttons do not overlap and sit under the scroll`, !r.railOv && r.railUnderScroll);
    ck(`${tag} all text is 11 px or more`, r.small.length === 0, r.small);
    const tagTxt = await p.textContent('.ws-tag');
    ck(`${tag} the tag names the spot and the count (${st.total - st.found} of ${st.total} left)`, tagTxt.includes('Cloverholt') && tagTxt.includes(`${st.total - st.found} of ${st.total} place`), tagTxt);
    ck(`${tag} the found card offers ${st.place}`, (await p.getAttribute('.ws-visit', 'aria-label') || '').includes(st.place));

    if (w === 915) {
      // Go deeper: the strip is moving right after the click, and it ends at the new depth (an event card can come up instead: then try again)
      let got = null;
      for (let k = 0; k < 14 && !got; k++) {
        if (k) { setup(sid, 'start'); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await p.waitForTimeout(1600); }
        await p.click('.ws-f-deeper button');
        await p.waitForFunction(() => { const s = document.getElementById('wscroll'); return (s && s.getAttribute('data-depth') === '6') || document.querySelector('.advgrid.wmini'); }, null, { timeout: 8000 }).catch(() => {});
        if (await p.locator('#wscroll[data-depth="6"]').count()) {
          got = await p.evaluate(() => { const s = document.getElementById('wscroll'), strip = s.querySelector('.ws-strip');
            return { anim: s.getAttribute('data-anim'), running: strip.getAnimations().filter(a => a.playState === 'running').length, cls: s.className }; });
        }
      }
      ck(`${tag} after Go deeper the scroll animates (data-anim, a running transform on the strip)`, got && got.anim === 'deeper' && got.running > 0, got);
      await p.waitForTimeout(1300);
      const end = await p.evaluate(() => { const s = document.getElementById('wscroll'), strip = s.querySelector('.ws-strip'), sw = parseFloat(getComputedStyle(s).getPropertyValue('--sw'));
        const m = new DOMMatrix(getComputedStyle(strip).transform);
        return { x: m.m41, want: -(6.5 * sw), now: (s.querySelector('.ws-cell.now') || {}).textContent, running: document.getAnimations().filter(a => a.playState === 'running' && a.effect && a.effect.target && a.effect.target.matches && a.effect.target.matches('.ws-strip, .ws-ruler, .ws-cover')).length }; });
      ck(`${tag} the move ends at step 6 (strip at -6.5 steps, ruler on 6)`, got && Math.abs(end.x - end.want) < 1 && /^6 /.test(end.now || '') && end.running === 0, end);
      // a find: the tag's number is the server's count
      const f = setup(sid, 'find');
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await p.waitForTimeout(2200);
      const shown = await p.evaluate(() => ({ left: document.querySelector('.ws-left') ? document.querySelector('.ws-left').getAttribute('data-left') : 'all', num: (document.querySelector('.ws-left .nn') || {}).textContent, seals: document.querySelectorAll('.ws-slot.f').length, total: document.querySelectorAll('.ws-slot').length, data: document.getElementById('wscroll').getAttribute('data-left') }));
      const left = f.total - f.found;
      ck(`${tag} after a find the tag says ${left} left, the server's count (${f.found} of ${f.total} found)`, (left === 0 ? shown.left === 'all' : shown.num === String(left)) && shown.data === String(left) && shown.seals === f.found && shown.total === f.total, shown);
    }
    ck(`${tag} no page errors`, errs.length === 0, errs);
    await c.close();
  }
  // reduced motion: a move changes the page at once, nothing animates
  {
    const { c, p, errs, sid } = await login(b, 915, 412, true, true);
    setup(sid, 'start');
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' });
    let running = -1, moved = false;
    for (let k = 0; k < 14 && !moved; k++) {
      if (k) { setup(sid, 'start'); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); }
      await p.click('.ws-f-deeper button');
      await p.waitForFunction(() => { const s = document.getElementById('wscroll'); return (s && s.getAttribute('data-depth') === '6') || document.querySelector('.advgrid.wmini'); }, null, { timeout: 8000 }).catch(() => {});
      if (await p.locator('#wscroll[data-depth="6"]').count()) { moved = true; running = await p.evaluate(() => document.getAnimations().filter(a => a.playState === 'running' && a.effect && a.effect.target && a.effect.target.closest && a.effect.target.closest('#wscroll')).length); }
    }
    ck('[reduced motion] Go deeper: the scroll is at step 6 with no running animations', moved && running === 0, { moved, running });
    ck('[reduced motion] no page errors', errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  console.log('wander_scroll: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
