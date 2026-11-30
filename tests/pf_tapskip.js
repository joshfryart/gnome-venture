// 2.9.89 (owner: tap anywhere to skip must work on EVERY puzzle-fight turn, not only the last one; 2.9.82 did the last turn, tests/pf_endwait.js)
// node tests/pf_tapskip.js BASE GAME TESTSDIR   (sprout logged in by password; settings pfight_open, pfight_v1, pfight_mode=board, pfight_intro=0; see tests/pf_tapskip.sh)
// On the served v1 fight page, at 1280x800 (mouse) and 915x412 / 430x900 (touch only), speed 1x:
//  - a tap on the fight (not on a control) during the replay of a normal turn skips it: in your own chain, in the creature's turn and in the environment's step;
//    the replay is over within 200 ms of the tap and a hand piece can be picked at once; a finger dragged across the fight (a scroll) is not a skip;
//  - the board after a skip equals the board after letting the replay play (pieces and their places, health, guard, bar, hand, End turn, the played list, #pf-data);
//  - a tap during the replay never posts anything; the next turn posts the same moves as without the skip;
//  - a tap on End turn, a hand piece or Undo during the replay is not a skip (the replay goes on); more taps after a skip do no harm;
//  - the table look (pfight_table): its throws are finished or dropped on a skip (nothing in flight, no hidden cell, every piece drawn) and no throw starts after it;
//  - quick turns: the skip does not end another turn; reduced motion: no replay, a tap does nothing; the pre-fight screen is not skipped by a tap;
//  - a win and a defeat still show the result card after the replay (or a tap) with a working button that ends the fight.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const [base, game, here] = process.argv.slice(2);
const seed = (...a) => execSync(`php -d display_errors=1 ${here}/pbox_v1_seed.php ${game} ${a.join(' ')}`).toString().trim();
const sql = (q) => execSync(`php -r '$p=new PDO("sqlite:${game}/data/game.sqlite"); $p->exec($argv[1]);' ${JSON.stringify(q)}`);
const setv = (k, v) => sql(`INSERT OR REPLACE INTO settings (name,value) VALUES ('${k}','${v}')`);
let fails = 0;
const ck = (what, got, want) => { const g = JSON.stringify(got), w = JSON.stringify(want); if (g === w) console.log('ok   ' + what); else { console.log(`FAIL ${what} (got ${g.slice(0, 900)}, want ${w.slice(0, 900)})`); fails++; } };
const diff = (a, b) => { const o = {}; for (const k of Object.keys(Object.assign({}, a, b))) if (JSON.stringify(a[k]) !== JSON.stringify(b[k])) o[k] = k === 'data' ? (() => { try { const x = JSON.parse(a[k]), y = JSON.parse(b[k]); return 'differs in ' + Object.keys(x).filter(q => JSON.stringify(x[q]) !== JSON.stringify(y[q])).join(','); } catch (e) { return 'differs'; } })() : Array.isArray(a[k]) && Array.isArray(b[k]) ? a[k].map((x, i) => x === b[k][i] ? null : [x, b[k][i]]).filter(Boolean).concat(a[k].length !== b[k].length ? [['length', a[k].length, b[k].length]] : []) : [a[k], b[k]]; return o; };   // the keys of two board snapshots that differ
const CTRL = 'button, a, input, select, textarea, label, summary, [role="button"], [role="dialog"], #pf-hand, .pf-tray, .pf-tile, #pf-inspect, .pfv-pop, .pfb-zoom, #pf-skip';
(async () => {
  const br = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const open = async (w, h, opt = {}) => {
    const touch = w < 1000;
    const c = await br.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch, reducedMotion: opt.reduce ? 'reduce' : 'no-preference' });
    const p = await c.newPage(); const L = { errs: [], posts: [] };
    p.on('pageerror', e => { if (!/Transition was aborted/.test(String(e))) L.errs.push('page: ' + e); });
    p.on('console', m => { if (m.type() === 'error') L.errs.push('console: ' + m.text()); });
    p.on('request', r => { if (r.method() === 'POST') L.posts.push(r.postData() || ''); });
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    await p.evaluate(s => { try { if (s === null) localStorage.removeItem('pfvspd'); else localStorage.setItem('pfvspd', s); } catch (e) {} }, opt.reduce ? null : '1');
    // where a tap landed and when the replay ended (a MutationObserver on the class, so the time is exact)
    await p.addInitScript(() => {
      window.__sk = {};
      document.addEventListener('pointerdown', () => { if (window.__sk.armed) { window.__sk.tap = performance.now(); window.__sk.armed = false; } }, true);
      new MutationObserver(() => { const f = document.getElementById('pfight'); if (window.__sk.tap && !window.__sk.end && f && !f.classList.contains('pf-playing')) window.__sk.end = performance.now(); })
        .observe(document, { attributes: true, subtree: true, attributeFilter: ['class'] });
      window.__fly = 0; new MutationObserver(m => m.forEach(r => r.addedNodes.forEach(n => { if (n.classList && n.classList.contains('pft-flying') && window.__sk.end) window.__fly++; })))
        .observe(document, { childList: true, subtree: true });
    });
    return { c, p, L, touch, tag: `${w}x${h}${opt.reduce ? ' reduced' : ''}` };
  };
  const tapAt = async (X, x, y) => { if (X.touch) await X.p.touchscreen.tap(x, y); else await X.p.mouse.click(x, y); };
  const playing = (p) => p.evaluate(() => { const f = document.getElementById('pfight'); return !!f && f.classList.contains('pf-playing'); });
  const quiet = (p) => p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.dataset.mode === 'board' && !f.classList.contains('pf-playing'); }, null, { timeout: 25000 }).then(() => p.waitForTimeout(700)).catch(() => {});
  // a point on the fight that is not a control, inside the first of these elements that has one (not the board unless asked)
  const spot = (p, sels, board) => p.evaluate(([sels, CTRL, board]) => {
    const root = document.getElementById('pfight'), bd = document.getElementById('pfb-board');
    for (const sel of sels) { const host = document.querySelector(sel); if (!host) continue; const r = host.getBoundingClientRect(); if (!r.width || !r.height) continue;
      for (const fy of [.5, .3, .7, .15, .85]) for (const fx of [.5, .3, .7, .15, .85]) {
        const x = r.left + r.width * fx, y = r.top + r.height * fy; if (x < 2 || y < 2 || x >= innerWidth - 2 || y >= innerHeight - 2) continue;
        const e = document.elementFromPoint(x, y); if (!e || !host.contains(e) || !root.contains(e) || e.closest(CTRL)) continue;
        if (!board && bd && bd.contains(e)) continue;
        return { x, y, sel, what: e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (typeof e.className === 'string' && e.className ? '.' + e.className.trim().split(/\s+/)[0] : '') };
      } }
    return null;
  }, [sels, CTRL, !!board]);
  const snap = (p) => p.evaluate(() => {
    const T = s => { const e = document.querySelector(s); return e ? e.textContent.replace(/\s+/g, ' ').trim() : null; }, f = document.getElementById('pfight');
    return {
      data: (() => { try { const d = JSON.parse(document.getElementById('pf-data').textContent), o = {}; ['pcs', 'hand', 'hp', 'fh', 'bar', 'guard', 'fguard', 'round', 'won', 'replay'].forEach(k => { o[k] = d[k]; }); return JSON.stringify(o); } catch (e) { return ''; } })(),   // the fight in #pf-data (not its odds and ends, which can move with the clock)
      cells: [...document.querySelectorAll('#pfb-board .pfb-cell[data-id]')].filter(c => !c.classList.contains('pfb-gone') && !c.classList.contains('pfb-leaving')).map(c => { const r = c.getBoundingClientRect(); return [c.dataset.id, c.getAttribute('aria-label'), Math.round(r.left), Math.round(r.top)].join(' '); }).sort(),
      hp: T('.pfc-top .pf-hp'), fh: T('.pf-fhp b'), bar: T('.pf-charmn'), guard: T('.pf-guard b'), fguard: T('.pf-fguard b'), site: T('.statusstrip .st.hp'),
      hand: [...document.querySelectorAll('#pf-hand .pf-tile')].map(t => (t.getAttribute('aria-label') || '') + '|' + (t.getAttribute('aria-disabled') || '') + '|' + t.disabled),
      go: !!(document.getElementById('pf-go') || {}).disabled, chips: [...document.querySelectorAll('.pf-hist > *')].filter(c => !c.hidden).length, step: T('.pfv-row .step'),
      playing: !!f && f.classList.contains('pf-playing'), turn: f && f.dataset.turn,
      table: document.querySelectorAll('.pft-pcs .pft-pc:not(.pft-flying):not(.gone)').length,
    };
  });
  // a fight after its opening, a hand of Charm pieces (tests/pbox_v1_seed.php charm 7 plain: the same fight every time); pick the first piece, place it on the first lit spot
  const start = async (X, variant = 'plain') => {
    seed('fight', 'small'); seed('charm', '7', variant);
    await X.p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await quiet(X.p);
    if (await X.p.locator('#pfight.pf-table').count()) await X.p.waitForFunction(() => !!document.querySelector('.pft-stage .pft-pcs'), null, { timeout: 15000 }).catch(() => {});
  };
  const place = async (X) => { await X.p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first().click(); await X.p.waitForTimeout(300); await X.p.locator('#pfb-board .pfb-lit').first().click(); await X.p.waitForTimeout(300); };
  // End turn, then a timeline of the replay's steps (relative to the replay's start)
  const endTurn = async (X) => {
    await X.p.evaluate(() => { window.__steps = []; window.__sk = {}; window.__fly = 0; clearInterval(window.__stIv); window.__stIv = setInterval(() => { const f = document.getElementById('pfight'), st = document.querySelector('.pfv-row .step'); if (!f || !f.classList.contains('pf-playing')) return; const t = st ? st.textContent : ''; const l = window.__steps[window.__steps.length - 1]; if (!l || l[1] !== t) window.__steps.push([performance.now(), t]); }, 15); });
    await X.p.click('#pf-go');
    await X.p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.classList.contains('pf-playing'); }, null, { timeout: 10000, polling: 15 });
    return X.p.evaluate(() => performance.now());
  };
  const kind = (t, foe) => /Environment|Terrain/.test(t) ? 'env' : / You$/.test(t) ? 'me' : 'foe';
  const lastMoves = (L, n) => { const q = L.posts.slice(n).find(x => /pfb_play|moves=/.test(x)) || ''; return new URLSearchParams(q).get('moves'); };

  for (const [w, h] of (process.env.TAPSKIP_VIEWS || '1280x800,915x412,430x900').split(',').map(v => v.split('x').map(Number))) {   // TAPSKIP_VIEWS=1280x800 runs one size
    const X = await open(w, h), { p, L, tag } = X;
    // 1. let the replay play: the reference end state, and when each step starts
    await start(X); await place(X); let n0 = L.posts.length; const t0 = await endTurn(X); await quiet(p); await p.waitForTimeout(900);
    const steps = (await p.evaluate(() => window.__steps)).map(s => [s[0] - t0, kind(s[1])]), A = await snap(p);
    const at = {}; steps.forEach(s => { if (at[s[1]] === undefined) at[s[1]] = s[0]; });
    const dur = await p.evaluate(() => performance.now()) - t0;
    console.log(`${tag}: replay steps ${JSON.stringify(steps.map(s => [Math.round(s[0]), s[1]]))}`);
    ck(`${tag}: the normal turn's replay has your chain, the creature's turn and the environment's step`, [at.me !== undefined, at.foe !== undefined, at.env !== undefined], [true, true, true]);
    await place(X); n0 = L.posts.length; await endTurn(X); const movesA = lastMoves(L, n0); await quiet(p);
    // 2. a tap in each step skips the replay
    let skipped = null, lastB = null;
    for (const [step, sels, board] of [['me', ['#pf-preview', '.pfc-top', '.pfv-row'], false], ['foe', ['.pfc-top', '.pfv-row', '#pf-preview'], false], ['env', ['#pfb-board'], true]]) {
      if (at[step] === undefined) continue;
      await start(X); await place(X); n0 = L.posts.length; const s0 = await endTurn(X);
      const wait = at[step] + (step === 'env' ? 250 : 500) - (await p.evaluate(() => performance.now()) - s0); if (wait > 0) await p.waitForTimeout(wait);
      const sp = await spot(p, sels, board), stNow = await p.evaluate(() => { const s = document.querySelector('.pfv-row .step'); return s ? s.textContent : ''; });
      if (!sp) { ck(`${tag} ${step}: a spot on the fight that is not a control`, null, 'a spot'); continue; }
      await p.evaluate(() => { window.__sk = { armed: true }; });
      await tapAt(X, sp.x, sp.y);
      await p.waitForTimeout(220);
      const sk = await p.evaluate(() => window.__sk), mid = await snap(p);
      const ms = sk.tap && sk.end ? Math.round(sk.end - sk.tap) : null;
      console.log(`${tag} ${step}: tapped ${sp.what} (${sp.sel}) during step "${stNow}", replay over ${ms} ms after the tap`);
      ck(`${tag}: a tap on the fight during the ${step === 'me' ? "player's chain" : step === 'foe' ? "creature's turn" : "environment's step"} skips the replay within 200 ms`, ms !== null && ms <= 200 && !mid.playing, true);
      const pick = (o) => ({ hp: o.hp, fh: o.fh, bar: o.bar, guard: o.guard, fguard: o.fguard, site: o.site, hand: o.hand, go: o.go });
      ck(`${tag} ${step}: right after the skip the numbers are the turn's end state`, diff(pick(mid), pick(A)), {});
      // control is back at once: a hand piece can be picked (then put back)
      const t = p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first(); await t.click();
      const picked = await p.evaluate(() => !!document.querySelector('#pf-hand .pf-tile[aria-pressed="true"]') && document.querySelectorAll('#pfb-board .pfb-lit').length > 0);
      ck(`${tag} ${step}: after the skip a hand piece can be picked at once`, picked, true);
      await t.click(); await p.waitForTimeout(900);
      const B = await snap(p);
      ck(`${tag} ${step}: the board after the skip equals the board after the full replay`, diff(B, A), {});
      ck(`${tag} ${step}: the tap posted nothing (only the End turn)`, L.posts.slice(n0).filter(x => /moves=/.test(x)).length, 1);
      if (step === 'foe') { skipped = X; lastB = B; }
    }
    // the next turn posts what it posts without the skip; more taps after a skip do no harm
    if (skipped) {
      const sp = await spot(p, ['#pf-preview', '.pfc-top'], false); const nn = L.posts.length;
      if (sp) { await tapAt(X, sp.x, sp.y); await tapAt(X, sp.x, sp.y); await p.waitForTimeout(150); await tapAt(X, sp.x, sp.y); }
      await p.waitForTimeout(600); const C = await snap(p);
      ck(`${tag}: three more taps after a skip change nothing and post nothing`, [diff(C, lastB), L.posts.slice(nn).filter(x => /moves=|do=/.test(x)).length], [{}, 0]);
      await place(X); n0 = L.posts.length; await endTurn(X); const movesB = lastMoves(L, n0); await quiet(p);
      ck(`${tag}: the turn after a skipped replay posts the same moves as without the skip`, [movesB, !!movesA], [movesA, true]);
    }
    // 3. a tap on a control is not a skip (the reference again: a fight's numbers drift a little as the gnome's skills grow over the runs)
    await start(X); await place(X); await endTurn(X); await quiet(p); await p.waitForTimeout(1200); const A3 = await snap(p);
    for (const [what, sel] of [['End turn', '#pf-go'], ['a hand piece', '#pf-hand .pf-tile'], ['Undo', '#pf-undo']]) {   // (the v1 fight never shows its zoom buttons, pfv1.css; a tap on one would not skip: pfboardv1.js NOSKIP)
      await start(X); await place(X); n0 = L.posts.length; await endTurn(X); await p.waitForTimeout(700);
      const loc = p.locator(sel).first(); const bx = await loc.boundingBox().catch(() => null);
      if (!bx || !(await loc.isVisible())) { console.log(`note ${tag}: ${what} is not shown during the replay here; not tapped`); await quiet(p); continue; }
      await tapAt(X, bx.x + bx.width / 2, bx.y + bx.height / 2); await p.waitForTimeout(200);
      ck(`${tag}: a tap on ${what} during the replay is not a skip`, await playing(p), true);
      await quiet(p); await p.waitForTimeout(1200); const D = await snap(p);
      ck(`${tag}: after a tap on ${what} the replay ends as usual (same board, nothing posted)`, [diff(D, A3), L.posts.slice(n0).filter(x => /moves=/.test(x)).length], [{}, 1]);
    }
    // a finger dragged across the fight (a scroll) is not a tap: no skip
    if (X.touch) {
      await start(X); await place(X); await endTurn(X); await p.waitForTimeout(700);
      const sp = await spot(p, ['#pf-preview', '.pfc-top', '.pfv-row'], false), cdp = await X.c.newCDPSession(p);
      await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: sp.x, y: sp.y }] });
      for (let k = 1; k <= 6; k++) { await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: sp.x, y: sp.y - k * 12 }] }); await p.waitForTimeout(16); }
      await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] }); await p.waitForTimeout(200);
      ck(`${tag}: a finger dragged across the fight during the replay (a scroll) is not a skip`, await playing(p), true);
      await quiet(p);
    }
    ck(`${tag}: no page or console error`, L.errs, []);
    await X.c.close();
  }

  if (process.env.TAPSKIP_QUICK) { await br.close(); console.log('tapskip: done'); process.exit(fails ? 1 : 0); }   // TAPSKIP_QUICK=1: the plain fight only
  // 4. the table look: the throws end cleanly on a skip
  setv('pfight_table', '1');
  for (const [w, h] of [[1280, 800], [915, 412]]) {
    const X = await open(w, h), { p, L, tag } = X;
    await start(X); await place(X); const t0 = await endTurn(X); await quiet(p); await p.waitForTimeout(1600);
    const steps = (await p.evaluate(() => window.__steps)).map(s => [s[0] - t0, kind(s[1])]), A = await snap(p);
    const tFoe = (steps.find(s => s[1] === 'foe') || [1500])[0];
    for (const when of [400, tFoe + 300]) {
      await start(X); await place(X); const s0 = await endTurn(X);
      const wait = when - (await p.evaluate(() => performance.now()) - s0); if (wait > 0) await p.waitForTimeout(wait);
      const sp = await spot(p, ['.pft-stage', '#pf-preview'], false) || await spot(p, ['#pfb-board'], true);
      await p.evaluate(() => { window.__sk = { armed: true }; }); await tapAt(X, sp.x, sp.y); await p.waitForTimeout(250);
      const sk = await p.evaluate(() => window.__sk), ms = sk.tap && sk.end ? Math.round(sk.end - sk.tap) : null;
      const st = await p.evaluate(() => ({ flying: document.querySelectorAll('.pft-flying, .pft-shadow').length, wait: document.querySelectorAll('.pfb-cell.pft-wait').length, held: document.querySelectorAll('.pft-fl').length, bub: document.querySelectorAll('.pft-bubble').length,
        cells: [...document.querySelectorAll('#pfb-board .pfb-cell[data-id]')].filter(c => !c.classList.contains('pfb-gone') && !c.classList.contains('pfb-lit')).length, pcs: document.querySelectorAll('.pft-pcs .pft-pc:not(.pft-flying):not(.gone)').length }));
      console.log(`${tag} table, tap ${sp.what} at ${Math.round(when)} ms: replay over ${ms} ms after the tap; ${JSON.stringify(st)}`);
      ck(`${tag} table: a tap on the stage skips the replay within 200 ms`, ms !== null && ms <= 200, true);
      ck(`${tag} table: 250 ms after the skip nothing is in flight or hidden and every piece is drawn`, [st.flying, st.wait, st.held, st.bub, st.pcs], [0, 0, 0, 0, st.cells]);
      await p.waitForTimeout(1500); const B = await snap(p), fly = await p.evaluate(() => window.__fly);
      ck(`${tag} table: no throw starts after the skip; the board equals the full replay's`, [fly, diff(B, A)], [0, {}]);
    }
    ck(`${tag} table: no page or console error`, L.errs, []);
    await X.c.close();
  }
  setv('pfight_table', '0');

  // 5. quick turns: placing a piece ends the turn by itself; the skip does not end another one
  {
    sql(`UPDATE pf_decks SET quick_turns=1 WHERE user_id=(SELECT id FROM users WHERE username='sprout')`);
    const X = await open(915, 412), { p, L, tag } = X;
    await start(X); const n0 = L.posts.length;
    await p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first().click(); await p.waitForTimeout(300); await p.locator('#pfb-board .pfb-lit').first().click();
    await p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.classList.contains('pf-playing'); }, null, { timeout: 10000, polling: 15 }).catch(() => {});
    await p.waitForTimeout(800);
    const sp = await spot(p, ['#pf-preview', '.pfc-top', '.pfv-row'], false);
    await p.evaluate(() => { window.__sk = { armed: true }; }); await tapAt(X, sp.x, sp.y); await p.waitForTimeout(2200);
    const sk = await p.evaluate(() => window.__sk), ms = sk.tap && sk.end ? Math.round(sk.end - sk.tap) : null;
    ck(`${tag} quick turns: the auto-ended turn's replay is skipped by a tap; only that one turn was posted, nothing ends by itself after the skip`, [ms !== null && ms <= 200, L.posts.slice(n0).filter(x => /moves=/.test(x)).length, await playing(p)], [true, 1, false]);
    sql(`UPDATE pf_decks SET quick_turns=0 WHERE user_id=(SELECT id FROM users WHERE username='sprout')`);
    ck(`${tag} quick turns: no page or console error`, L.errs, []);
    await X.c.close();
  }
  // 6. reduced motion (no speed chosen): no replay; a tap on the fight does nothing
  {
    const X = await open(1280, 800, { reduce: true }), { p, L, tag } = X;
    await start(X); await place(X);
    await p.evaluate(() => { window.__pl = 0; new MutationObserver(() => { const f = document.getElementById('pfight'); if (f && f.classList.contains('pf-playing')) window.__pl++; }).observe(document.documentElement, { attributes: true, subtree: true, attributeFilter: ['class'] }); });
    const n0 = L.posts.length; await p.click('#pf-go'); await p.waitForTimeout(1500);
    const A = await snap(p), sp = await spot(p, ['#pf-preview', '.pfc-top'], false); if (sp) await tapAt(X, sp.x, sp.y); await p.waitForTimeout(400); const B = await snap(p);
    ck(`${tag}: no replay plays; a tap on the fight afterwards changes nothing`, [A.playing, diff(B, A), L.posts.slice(n0).filter(x => /moves=/.test(x)).length], [false, {}, 1]);
    ck(`${tag}: no page or console error`, L.errs, []);
    await X.c.close();
  }
  // 7. the pre-fight screen is not skipped by a tap; 8. a win and a defeat: the result card after the replay (or a tap), its button works
  {
    const X = await open(1280, 800), { p, L, tag } = X;
    seed('fight', 'small', 'no', 'aphid-swarm'); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' });
    const pre = await p.locator('#pfv-pre').count();
    if (pre) {
      const sp = await p.evaluate((CTRL) => { const h = document.getElementById('pfv-pre'), r = h.getBoundingClientRect(); for (const fy of [.3, .5, .2, .7]) for (const fx of [.5, .3, .7]) { const x = r.left + r.width * fx, y = r.top + r.height * fy; const e = document.elementFromPoint(x, y); if (e && h.contains(e) && !e.closest(CTRL)) return { x, y }; } return null; }, CTRL);
      const n0 = L.posts.length; if (sp) await tapAt(X, sp.x, sp.y); await p.waitForTimeout(600);
      ck(`${tag}: a tap on the pre-fight screen does not skip it (Let's fight still there, nothing posted)`, [await p.locator('#pfv-go').isVisible(), L.posts.length - n0], [true, 0]);
    } else console.log('note: no pre-fight screen for this creature; not checked');
    for (const [variant, label] of [['near', 'win'], ['defeat', 'defeat']]) for (const tap of [false, true]) {
      await start(X, variant); await place(X); await endTurn(X);
      if (tap) { await p.waitForTimeout(600); const sp = await spot(p, ['#pf-preview', '.pfc-top'], false); if (sp) await tapAt(X, sp.x, sp.y); }
      const ok = await p.waitForFunction(() => { const r = document.getElementById('pfv-res'), b = document.getElementById('pf-end'), f = document.getElementById('pfight'); if (!r || !b || b.disabled || (f && f.classList.contains('pf-playing'))) return false; const cs = getComputedStyle(r); if (cs.display === 'none' || cs.visibility === 'hidden') return false; const q = b.getBoundingClientRect(), e = document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2); return !!e && (e === b || b.contains(e)); }, null, { timeout: tap ? 1500 : 20000, polling: 25 }).then(() => true).catch(() => false);
      ck(`${tag} ${label}${tap ? ' (tap during the replay)' : ''}: the result card with a working button after the replay`, ok, true);
      if (ok) { await Promise.all([p.waitForResponse(x => x.request().method() === 'POST', { timeout: 10000 }).catch(() => {}), p.click('#pf-end')]); await p.waitForTimeout(1200); ck(`${tag} ${label}${tap ? ' (tap)' : ''}: the button ends the fight`, await p.locator('#pfight[data-mode=board]').count(), 0); }
    }
    ck(`${tag}: no page or console error`, L.errs, []);
    await X.c.close();
  }
  await br.close(); console.log('tapskip: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e.stack); process.exit(1); });
