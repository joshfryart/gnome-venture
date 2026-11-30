// 2.9.89: the puzzle table look (pfight_table) on a slow device: a measurement, not a CI suite (frame rates on a shared runner say little).
// node tests/pftable_perf.js BASE GAME TESTSDIR   (an install as tests/pftable.sh makes: sprout, pfight_open, pfight_v1, pfight_mode=board, pfight_intro=0)
// For desktop 1280x800 and the emulated phones iPhone 13 and Galaxy A55 (portrait and landscape, touch), CPU throttled 1x, 4x and 6x (CDP Emulation.setCPUThrottlingRate),
// the table off, on (the rigged actors) and parked (the still pictures pftable.js falls back to after a slow replay): the frame rate (requestAnimationFrame deltas) from End turn to the end of the replay (your piece thrown and landing, the creature's turn),
// then (once the last throws have landed, at most 10 s): nothing left in flight or hidden, the turn goes on. With the table on, 4x: a win shows its result card with a working button; quick turns end the turn.
// PERF_VIEWS / PERF_RATES narrow the run (e.g. PERF_VIEWS="iPhone 13" PERF_RATES=6).
const { chromium, devices } = require('playwright');
const { execSync } = require('child_process');
const [base, game, here] = process.argv.slice(2);
const seed = (...a) => execSync(`php -d display_errors=1 ${here}/pbox_v1_seed.php ${game} ${a.join(' ')}`).toString().trim();
const sql = (q) => execSync(`php -r '$p=new PDO("sqlite:${game}/data/game.sqlite"); $p->exec($argv[1]);' ${JSON.stringify(q)}`);
const setv = (k, v) => sql(`INSERT OR REPLACE INTO settings (name,value) VALUES ('${k}','${v}')`);
let fails = 0;
const ck = (what, got, want) => { const g = JSON.stringify(got), w = JSON.stringify(want); if (g === w) console.log('ok   ' + what); else { console.log(`FAIL ${what} (got ${g}, want ${w})`); fails++; } };
const VIEWS = { 'desktop': { viewport: { width: 1280, height: 800 } }, 'iPhone 13': devices['iPhone 13'], 'iPhone 13 landscape': devices['iPhone 13 landscape'], 'Galaxy A55': devices['Galaxy A55'], 'Galaxy A55 landscape': devices['Galaxy A55 landscape'] };
(async () => {
  const br = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const names = (process.env.PERF_VIEWS || Object.keys(VIEWS).join(',')).split(','), rates = (process.env.PERF_RATES || '1,4,6').split(',').map(Number);
  const rows = [];
  for (const name of names) {
    const dv = Object.assign({}, VIEWS[name]); delete dv.defaultBrowserType;
    const c = await br.newContext(dv); const p = await c.newPage(); const errs = [];
    p.on('pageerror', e => { if (!/Transition was aborted/.test(String(e))) errs.push(String(e)); }); p.on('console', m => { if (m.type() === 'error') errs.push('console: ' + m.text()); });
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    await p.evaluate(() => { try { localStorage.setItem('pfvspd', '1'); } catch (e) {} });
    const cdp = await c.newCDPSession(p);
    const tap = async (loc) => { if (dv.hasTouch) { const b = await loc.boundingBox(); await p.touchscreen.tap(b.x + b.width / 2, b.y + b.height / 2); } else await loc.click(); };
    const ready = () => p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && !f.classList.contains('pf-playing'); }, null, { timeout: 60000 }).catch(() => {});
    for (const rate of rates) for (const mode of ['off', 'on', 'parked']) {
      const table = mode === 'off' ? '0' : '1'; setv('pfight_table', table);
      await p.evaluate(m => { try { if (m === 'parked') sessionStorage.setItem('pftslow', '1'); else sessionStorage.removeItem('pftslow'); } catch (e) {} }, mode);   // on: the rigged actors; parked: the still pictures (pftable.js parks the actors after a slow replay) await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
      seed('fight', 'small', 'no', 'garden-snail'); seed('charm', '7', 'plain');
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await ready(); await p.waitForTimeout(800);
      if (table === '1') await p.waitForFunction(() => !!document.querySelector('.pft-stage .pft-pcs'), null, { timeout: 20000 }).catch(() => {});
      await cdp.send('Emulation.setCPUThrottlingRate', { rate });
      await tap(p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first()); await p.waitForTimeout(900); await tap(p.locator('#pfb-board .pfb-lit').first()); await p.waitForTimeout(600);
      await p.evaluate(() => { window.__fr = []; window.__frOn = true; const f = (t) => { window.__fr.push(t); if (window.__frOn) requestAnimationFrame(f); }; requestAnimationFrame(f); });
      await tap(p.locator('#pf-go'));
      await p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.classList.contains('pf-playing'); }, null, { timeout: 30000 }).catch(() => {});
      await ready(); await p.waitForTimeout(1200);
      const drain = await p.evaluate(async () => { const t0 = performance.now(); while (document.querySelectorAll('.pft-flying, .pfb-cell.pft-wait').length && performance.now() - t0 < 10000) await new Promise(r => setTimeout(r, 100)); return Math.round(performance.now() - t0); });
      const r = await p.evaluate(() => { window.__frOn = false; const t = window.__fr, d = []; for (let i = 1; i < t.length; i++) d.push(t[i] - t[i - 1]); d.sort((a, b) => a - b);
        const span = t[t.length - 1] - t[0];
        return { fps: Math.round(10 * (t.length - 1) * 1000 / span) / 10, p95: Math.round(d[Math.floor(d.length * .95)] || 0), max: Math.round(d[d.length - 1] || 0), long: d.filter(x => x > 50).length, secs: Math.round(span / 100) / 10,
          flying: document.querySelectorAll('.pft-flying, .pft-shadow').length, wait: document.querySelectorAll('.pfb-cell.pft-wait').length, table: !!document.querySelector('#pfight.pf-table .pft-stage'),
          pcs: document.querySelectorAll('.pft-pcs .pft-pc:not(.pft-flying):not(.gone)').length, cells: [...document.querySelectorAll('#pfb-board .pfb-cell[data-id]')].filter(c => !c.classList.contains('pfb-gone') && !c.classList.contains('pfb-lit')).length,
          turn: document.getElementById('pfight').dataset.turn, fe: !!document.querySelector('.pft-fe-on') }; });
      rows.push(`${name.padEnd(20)} cpu ${rate}x table ${mode.padEnd(6)}: ${String(r.fps).padStart(5)} fps, p95 frame ${r.p95} ms, worst ${r.max} ms, ${r.long} frames over 50 ms (${r.secs} s)${drain > 50 ? `; throws still landing ${drain} ms after the replay` : ''}${mode === 'on' && !r.fe ? '; actors parked after it' : ''}`);
      console.log(rows[rows.length - 1]);
      ck(`${name} ${rate}x table ${mode}: after the replay (and its last throws, at most 10 s) nothing in flight or hidden, every piece drawn, next turn`, [r.flying, r.wait, table === '1' ? r.pcs === r.cells && r.table : true, r.turn], [0, 0, true, '2']);
    }
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
    // a win and quick turns with the table, CPU 4x (6x on the phones)
    if (!/landscape/.test(name)) {
      const rate = name === 'desktop' ? 4 : 6; setv('pfight_table', '1');
      seed('fight', 'small', 'no', 'garden-snail'); seed('charm', '7', 'near'); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await ready(); await p.waitForTimeout(800);
      await p.waitForFunction(() => !!document.querySelector('.pft-stage .pft-pcs'), null, { timeout: 20000 }).catch(() => {});
      await cdp.send('Emulation.setCPUThrottlingRate', { rate });
      await tap(p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first()); await p.waitForTimeout(900); await tap(p.locator('#pfb-board .pfb-lit').first()); await p.waitForTimeout(600); await tap(p.locator('#pf-go'));
      const ok = await p.waitForFunction(() => { const b = document.getElementById('pf-end'), r = document.getElementById('pfv-res'); if (!b || b.disabled || !r || getComputedStyle(r).display === 'none') return false; const q = b.getBoundingClientRect(), e = document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2); return !!e && (e === b || b.contains(e)); }, null, { timeout: 60000 }).then(() => true).catch(() => false);
      ck(`${name} ${rate}x table on: a win shows the result card with a working button`, ok, true);
      if (ok) { await Promise.all([p.waitForResponse(x => x.request().method() === 'POST', { timeout: 30000 }).catch(() => {}), tap(p.locator('#pf-end'))]); await p.waitForTimeout(2500); ck(`${name} ${rate}x: the button ends the fight`, await p.locator('#pfight[data-mode=board]').count(), 0); }
      await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
      sql(`UPDATE pf_decks SET quick_turns=1 WHERE user_id=(SELECT id FROM users WHERE username='sprout')`);
      seed('fight', 'small', 'no', 'garden-snail'); seed('charm', '7', 'plain'); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await ready(); await p.waitForTimeout(800);
      await p.waitForFunction(() => !!document.querySelector('.pft-stage .pft-pcs'), null, { timeout: 20000 }).catch(() => {});
      await cdp.send('Emulation.setCPUThrottlingRate', { rate });
      await tap(p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first()); await p.waitForTimeout(900); await tap(p.locator('#pfb-board .pfb-lit').first());
      await p.waitForFunction(() => document.getElementById('pfight') && document.getElementById('pfight').dataset.turn === '2', null, { timeout: 30000 }).catch(() => {}); await ready(); await p.waitForTimeout(1500);
      await p.evaluate(async () => { const t0 = performance.now(); while (document.querySelectorAll('.pft-flying, .pfb-cell.pft-wait').length && performance.now() - t0 < 10000) await new Promise(r => setTimeout(r, 100)); });
      const q = await p.evaluate(() => ({ turn: document.getElementById('pfight').dataset.turn, flying: document.querySelectorAll('.pft-flying, .pft-shadow').length, wait: document.querySelectorAll('.pfb-cell.pft-wait').length, table: !!document.querySelector('.pft-stage') }));
      ck(`${name} ${rate}x table on, quick turns: the turn ended by itself, nothing stuck`, q, { turn: '2', flying: 0, wait: 0, table: true });
      sql(`UPDATE pf_decks SET quick_turns=0 WHERE user_id=(SELECT id FROM users WHERE username='sprout')`);
      await cdp.send('Emulation.setCPUThrottlingRate', { rate: 1 });
    }
    ck(`${name}: no page or console error`, errs, []);
    await c.close();
  }
  setv('pfight_table', '0');
  console.log('\n' + rows.join('\n'));
  await br.close(); console.log('pftable_perf: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e.stack); process.exit(1); });
