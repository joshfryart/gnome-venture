// 2.9.85: the opt-in puzzle table look (setting pfight_table: 0 off = the default, admin, 1; assets/pftable.js + pftable.css; plan: claude/plan-puzzle-table.md)
// node tests/pftable.js BASE GAME TESTSDIR [SHOTDIR]   (sprout logged in by password; settings pfight_open, pfight_v1, pfight_mode=board, pfight_intro=0; see tests/pftable.sh)
//  - off (0): no request for pftable.css / pftable.js, no #pft-cfg, no pf-table / pft-* in the page; with fight_scene off too, no fight engine file either
//  - admin: a player does not get it, an admin does; 1: everyone; the engine is loaded by pftable.js when the page has none (a fight met by an in-place swap)
//  - pick / deselect / re-pick / place / Undo / re-place / End turn post exactly the moves they post with the table off
//  - win and defeat: the result card only after the last replay, its button works, it ends the fight (pf_endwait expectations)
//  - the creature losing its turn shows "Loses its turn"; tapping a piece opens the piece card; reduced motion = no flights; quick turns still end the turn
//  - desktop 1280x800, landscape phones 915x412 and 844x390, portrait 430x900: no page / console error, pieces inside the stage, the held piece clear of the board
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const [base, game, here, shots] = process.argv.slice(2);
const seed = (...a) => execSync(`php -d display_errors=1 ${here}/pbox_v1_seed.php ${game} ${a.join(' ')}`).toString().trim();
const sql = (q) => execSync(`php -r '$p=new PDO("sqlite:${game}/data/game.sqlite"); $p->exec($argv[1]);' ${JSON.stringify(q)}`);
const setv = (k, v) => sql(`INSERT OR REPLACE INTO settings (name,value) VALUES ('${k}','${v}')`);
let fails = 0;
const ck = (what, got, want) => { const g = JSON.stringify(got), w = JSON.stringify(want); if (g === w) console.log('ok   ' + what); else { console.log(`FAIL ${what} (got ${g}, want ${w})`); fails++; } };
const NEW = /pftable\.(css|js)|fightengine\.(css|js)|fightrigs\.js|fightarch\.js/;
const SLUG = 'garden-snail';   // a rigged creature: the fight engine draws it
(async () => {
  const br = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const open = async (w, h, opt = {}) => {
    const touch = w < 1000;
    const c = await br.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch && !opt.desktopish, reducedMotion: opt.reduce ? 'reduce' : 'no-preference' });
    const p = await c.newPage(); const L = { errs: [], reqs: [], posts: [] };
    p.on('pageerror', e => { if (!/Transition was aborted/.test(String(e))) L.errs.push('page: ' + e); });   // a cross-document view transition (style.css) cut short by an emulated phone's viewport: site-wide, not the table p.on('console', m => { if (m.type() === 'error') L.errs.push('console: ' + m.text()); });
    p.on('request', r => { L.reqs.push(r.url()); if (r.method() === 'POST') L.posts.push(r.postData() || ''); });
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    await p.evaluate(() => { try { localStorage.setItem('pfvspd', '2'); } catch (e) {} });
    L.reqs = [];
    return { c, p, L, tag: `${w}x${h}${opt.reduce ? ' reduced' : ''}` };
  };
  const quiet = (p) => p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.dataset.mode === 'board' && !f.classList.contains('pf-playing'); }, null, { timeout: 25000 }).then(() => p.waitForTimeout(900)).catch(() => {});
  const built = (p) => p.waitForFunction(() => !!document.querySelector('#pfight.pf-table .pft-stage .pft-pcs'), null, { timeout: 15000 }).then(() => true).catch(() => false);
  const state = (p) => p.evaluate(() => {
    const r = (e) => { if (!e) return null; const b = e.getBoundingClientRect(); return { l: b.left, t: b.top, r: b.right, b: b.bottom, w: b.width, h: b.height }; };
    const f = document.getElementById('pfight');
    return { table: !!document.querySelector('#pfight.pf-table'), stage: !!document.querySelector('.pft-stage'), fe: !!document.querySelector('.pft-fe-on'), cfg: !!document.getElementById('pft-cfg'),
      pft: document.querySelectorAll('[class*="pft-"]').length, tags: [...document.querySelectorAll('script[src],link[rel=stylesheet]')].map(s => s.src || s.href).filter(u => /pftable/.test(u)).length,
      turn: f && f.dataset.turn, held: !!document.querySelector('.pft-fl.pft-held'), away: document.querySelectorAll('#pf-hand .pft-away').length,
      stageR: r(document.querySelector('.pft-stage')), boardR: r(document.querySelector('.pfb-board')), heldR: r(document.querySelector('.pft-fl')),
      pcs: [...document.querySelectorAll('.pft-pcs .pft-pc:not(.pft-flying)')].map(r), cells: document.querySelectorAll('.pfb-cell[data-id]').length };
  });
  const inside = (a, s, tol) => a.l >= s.l - tol && a.t >= s.t - tol && a.r <= s.r + tol && a.b <= s.b + tol;
  const overlap = (a, b) => !(a.r <= b.l || b.r <= a.l || a.b <= b.t || b.b <= a.t);
  const shot = async (p, name) => { if (shots) await p.screenshot({ path: `${shots}/${name}.png` }).catch(() => {}); };
  const fight = async (p, variant, slug = SLUG) => {
    seed('fight', 'small', 'no', variant ? slug : 'aphid-swarm'); if (variant) seed('charm', '7', variant);   // no variant: a creature with the pre-fight screen (the fixed first fight, the snail, has none)
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' });
    if (!variant) { await p.click('#pfv-go'); }   // "Let's fight" swaps the fight in (its script tags do not run)
    await quiet(p);
  };
  const tileAll = (p, i) => p.locator('#pf-hand .pf-tile').nth(i);
  const tile = (p, i) => p.locator(process.env.PBOX_RULES === 'new' ? '#pf-hand .pf-tile:not([aria-disabled="true"])' : '#pf-hand .pf-tile').nth(i);   // new rules: only a playable piece takes a pick
  // the same moves on any fight: pick 0, deselect, pick 1, place it, Undo, pick 2, place it (the first lit cell each time)
  const play = async (p, s) => {
    const T = [];
    await tile(p, 0).click(); await p.waitForTimeout(650); T.push(await state(p));
    await tile(p, 0).click(); await p.waitForTimeout(650); T.push(await state(p));
    await tile(p, 1).click(); await p.waitForTimeout(650); T.push(await state(p));
    await p.locator('#pfb-board .pfb-lit').first().click(); await p.waitForTimeout(400);
    await p.click('#pf-undo'); await p.waitForTimeout(650); T.push(await state(p));
    for (let j = 2; j < 5; j++) { await tile(p, j).click(); await p.waitForTimeout(400); if (await p.locator('#pfb-board .pfb-lit').count()) break; }
    if (s) await shot(p, s);
    await p.locator('#pfb-board .pfb-lit').first().click(); await p.waitForTimeout(400);
    return T;
  };
  const endTurn = async (p, L) => { const n = L.posts.length; await p.click('#pf-go'); await p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.classList.contains('pf-playing'); }, null, { timeout: 8000 }).catch(() => {}); await quiet(p); const q = L.posts.slice(n).find(x => /pfb_play/.test(x)) || ''; const u = new URLSearchParams(q); return u.get('moves'); };

  // ---------- 1. off (the default) and the admin setting
  for (const fs of ['1', '0']) {
    setv('pfight_table', '0'); setv('fight_scene', fs);
    const { c, p, L } = await open(1280, 800);
    await fight(p, null); const s = await state(p);
    ck(`off (fight_scene ${fs}): no pftable request, no table markup`, [L.reqs.filter(u => /pftable/.test(u)), s.table, s.stage, s.cfg, s.pft, s.tags], [[], false, false, false, 0, 0]);
    if (fs === '0') ck('off with fight_scene off: none of the new files is requested', L.reqs.filter(u => NEW.test(u)), []);
    await shot(p, 'off-fs' + fs);
    ck(`off (fight_scene ${fs}): no page or console error`, L.errs, []);
    await c.close();
  }
  setv('fight_scene', '1');
  setv('pfight_table', 'admin');
  for (const role of ['player', 'admin']) {
    sql(`UPDATE users SET role='${role}' WHERE username='sprout'`);
    const { c, p, L } = await open(1280, 800); await fight(p, 'plain');
    const on = role === 'admin' ? await built(p) : false; const s = await state(p);
    ck(`setting admin, a ${role}: the table ${role === 'admin' ? 'is on' : 'stays off'}`, [s.table, s.stage, L.reqs.some(u => /pftable/.test(u))], [role === 'admin', role === 'admin', role === 'admin']);
    if (role === 'admin') ck('setting admin, an admin: built with the rigged actors', [on, s.fe], [true, true]);
    ck(`setting admin, a ${role}: no page or console error`, L.errs, []);
    await c.close();
  }
  sql(`UPDATE users SET role='player' WHERE username='sprout'`);

  // ---------- 2. what is posted: the table never changes it
  const posted = {};
  for (const t of ['0', '1']) {
    setv('pfight_table', t); const { c, p, L } = await open(1280, 800); await fight(p, 'plain');
    if (t === '1') await built(p);
    await play(p); posted[t] = await endTurn(p, L);
    ck(`table ${t}: no page or console error over a turn`, L.errs, []);
    await c.close();
  }
  ck('the moves posted with the table on are the moves posted with it off (pick, deselect, re-pick, place, Undo, re-place, End turn)', [posted['1'], !!posted['0']], [posted['0'], true]);

  // ---------- 3. every size, on (1); fight_scene off on the phones so pftable.js loads the engine itself
  setv('pfight_table', '1');
  for (const [w, h] of [[1280, 800], [915, 412], [844, 390], [430, 900]]) {
    setv('fight_scene', w === 1280 ? '1' : '0');
    const { c, p, L, tag } = await open(w, h);
    await fight(p, null); const ok = await built(p); await p.waitForTimeout(500); let s = await state(p);
    ck(`${tag}: met by an in-place swap, the table is built with the rigged gnome`, [ok, s.table, s.fe], [true, true, true]);
    await shot(p, `${w}x${h}-1-opening`);
    await fight(p, 'plain'); await built(p); await p.waitForTimeout(400); await shot(p, `${w}x${h}-2-turn`);
    s = await state(p);
    ck(`${tag}: every piece drawn inside the stage`, s.pcs.filter(q => !inside(q, s.stageR, 6)).length, 0);
    await tile(p, 0).click(); await p.waitForTimeout(650); await shot(p, `${w}x${h}-3-held`); await tile(p, 0).click(); await p.waitForTimeout(650);
    const T = await play(p, `${w}x${h}-4-planned`);
    ck(`${tag}: pick lifts the piece (held, the hand slot emptied)`, [T[0].held, T[0].away], [true, 1]);
    ck(`${tag}: the held piece is inside the stage and clear of the board`, !!T[0].heldR && inside(T[0].heldR, T[0].stageR, 4) && !overlap(T[0].heldR, T[0].boardR), true);
    ck(`${tag}: deselect puts it back`, [T[1].held, T[1].away], [false, 0]);
    ck(`${tag}: re-pick lifts the other piece`, [T[2].held, T[2].away], [true, 1]);
    ck(`${tag}: Undo after placing puts it back`, [T[3].held, T[3].away], [false, 0]);
    const t0 = +(await state(p)).turn; await endTurn(p, L); await built(p); await p.waitForTimeout(600); s = await state(p);
    await shot(p, `${w}x${h}-5-after`);
    ck(`${tag}: after End turn the table is still there, next turn, pieces inside the stage`, [s.table, s.stage, +s.turn, s.pcs.filter(q => !inside(q, s.stageR, 6)).length], [true, true, t0 + 1, 0]);
    // the piece card: tap a piece on the board
    const cell = p.locator('#pfb-board .pfb-cell[data-id]').first(); const bx = await cell.boundingBox();
    if (bx) { if (w < 1000) await p.touchscreen.tap(bx.x + bx.width / 2, bx.y + bx.height / 2); else await p.mouse.click(bx.x + bx.width / 2, bx.y + bx.height / 2); }
    await p.waitForTimeout(500);
    ck(`${tag}: tapping a piece opens its piece card`, await p.evaluate(() => { const i = document.getElementById('pf-inspect'); return !!i && !i.hidden && i.getBoundingClientRect().height > 0; }), true);
    await shot(p, `${w}x${h}-6-card`);
    if (w === 1280) {   // Flip with a piece held: the held copy takes the flipped face, still held
      let fi = -1; for (let j = 0; j < 5 && fi < 0; j++) { if (!(await tile(p, j).count())) break; await tile(p, j).click(); await p.waitForTimeout(650); if (await p.locator('#pf-flip:not([disabled])').count()) fi = j; else { await tile(p, j).click(); await p.waitForTimeout(400); } }
      if (fi < 0) console.log('note: no piece in this hand can flip; Flip not checked');
      else {
        const face = () => p.evaluate(() => { const c = document.querySelector('.pft-fl canvas'); return c ? c.toDataURL() : ''; });
        const tface = () => p.evaluate(() => document.querySelector('#pf-hand .pf-tile[aria-pressed="true"]').querySelector('canvas').toDataURL());   // the held hand piece
        const f0 = await face(); await p.click('#pf-flip'); await p.waitForTimeout(1200); const f1 = await face(), t1 = await tface(), s1 = await state(p);
        ck(`${tag}: Flip with the piece held: the held copy shows the flipped face, still held`, [f1 !== f0, f1 === t1, s1.held], [true, true, true]);
        await shot(p, `${w}x${h}-7-flipped`);
        await tile(p, fi).click(); await p.waitForTimeout(650);
      }
    }
    ck(`${tag}: no page or console error`, L.errs, []);
    await c.close();
  }
  setv('fight_scene', '1');

  // ---------- 4. the end of a fight: win and defeat (pf_endwait expectations, with the table on)
  const SAMPLER = () => {
    window.__tl = []; clearInterval(window.__iv);
    window.__iv = setInterval(() => {
      const f = document.getElementById('pfight'), r = document.getElementById('pfv-res'), b = document.getElementById('pf-end'); let res = false, btn = false;
      if (r) { const cs = getComputedStyle(r), bx = r.getBoundingClientRect(); res = cs.display !== 'none' && cs.visibility !== 'hidden' && bx.height > 0 && +cs.opacity > 0.05; }
      if (res && b && !b.disabled) { const q = b.getBoundingClientRect(); const x = q.left + q.width / 2, y = q.top + q.height / 2; if (q.width > 0 && y >= 0 && y < innerHeight && x >= 0 && x < innerWidth) { const e = document.elementFromPoint(x, y); btn = !!e && (e === b || b.contains(e)); } }
      window.__tl.push({ at: performance.now(), pl: !!f && f.classList.contains('pf-playing'), res, btn });
    }, 20);
  };
  for (const [w, h] of [[1280, 800], [915, 412], [430, 900]]) {
    const { c, p, L, tag } = await open(w, h);
    for (const [variant, label] of [['near', 'win'], ['defeat', 'defeat']]) {
      await fight(p, variant); await built(p);
      await tile(p, 0).click(); await p.waitForTimeout(300); await p.locator('#pfb-board .pfb-lit').first().click(); await p.waitForTimeout(300);
      await p.evaluate(SAMPLER); await p.click('#pf-go');
      for (let k = 0; k < 800; k++) { await p.waitForTimeout(25); const tl = await p.evaluate(() => window.__tl); const l = tl[tl.length - 1]; if (l && l.btn === true && !l.pl && tl.filter(x => x.at > l.at - 300).every(x => x.btn === true)) break; }
      const tl = await p.evaluate(() => window.__tl), pl = tl.filter(x => x.pl), r0 = tl.find(x => x.res), b0 = tl.find(x => x.btn === true);
      await shot(p, `${w}x${h}-end-${label}`);
      ck(`${tag} ${label}: the last turn is replayed, the card comes after it and its button works at once`, [pl.length > 10, tl.some(x => x.pl && x.res), !!r0 && r0.at >= pl[pl.length - 1].at, !!b0 && b0.at - r0.at <= 100], [true, false, true, true]);
      await Promise.all([p.waitForResponse(x => x.request().method() === 'POST', { timeout: 10000 }).catch(() => {}), p.click('#pf-end')]); await p.waitForTimeout(1500);
      ck(`${tag} ${label}: the card's button ends the fight`, await p.locator('#pfight[data-mode=board]').count(), 0);
    }
    ck(`${tag}: no page or console error over a win and a defeat`, L.errs, []);
    await c.close();
  }

  // ---------- 5. the creature loses its turn: "Loses its turn"
  {
    const { c, p, L, tag } = await open(1280, 800);
    seed('fight', 'small', 'no', SLUG); seed('notes', 'slow');
    await p.goto(base + '/adventure.php', { waitUntil: 'domcontentloaded' });
    const lost = await p.waitForFunction(() => [...document.querySelectorAll('.pft-bubble')].some(b => /Loses its turn/.test(b.textContent)), null, { timeout: 20000, polling: 50 }).then(() => true).catch(() => false);
    await shot(p, 'stun');
    ck(`${tag}: the creature loses its turn: "Loses its turn" on the stage`, lost, true);
    await quiet(p); ck(`${tag}: no page or console error (stun)`, L.errs, []);
    await c.close();
  }

  // ---------- 6. reduced motion: no flights, the fight still works
  {
    const { c, p, L, tag } = await open(1280, 800, { reduce: true });
    await fight(p, 'plain'); await built(p);
    await p.evaluate(() => { window.__fl = 0; new MutationObserver(m => m.forEach(r => r.addedNodes.forEach(n => { if (n.classList && n.classList.contains('pft-flying')) window.__fl++; }))).observe(document.body, { childList: true, subtree: true }); });
    await tile(p, 0).click(); await p.waitForTimeout(100);
    const an = await p.evaluate(() => document.getAnimations().filter(a => a.effect && a.effect.target && a.effect.target.closest && a.effect.target.closest('.pft-fl, .pft-pcs, .pft-dust, .pft-ring, .pft-shadow')).length);
    const s0 = await state(p);
    await p.locator('#pfb-board .pfb-lit').first().click(); await p.waitForTimeout(300); await endTurn(p, L); await built(p); await p.waitForTimeout(500);
    const s = await state(p), fl = await p.evaluate(() => window.__fl);
    await shot(p, 'reduced-after');
    ck(`${tag}: pick puts the piece in the hand at once (no animation on the stage)`, [s0.held || s0.away === 1, an], [true, 0]);
    ck(`${tag}: no thrown pieces; the turn went on with the table`, [fl, s.table, +s.turn], [0, true, +s0.turn + 1]);
    ck(`${tag}: no page or console error`, L.errs, []);
    await c.close();
  }

  // ---------- 7. quick turns (the player's setting): End turn fires by itself after a piece is placed
  {
    sql(`UPDATE pf_decks SET quick_turns=1 WHERE user_id=(SELECT id FROM users WHERE username='sprout')`);
    const { c, p, L, tag } = await open(915, 412);
    await fight(p, 'plain'); await built(p);
    const n = L.posts.length, t0 = +(await state(p)).turn;
    await tile(p, 0).click(); await p.waitForTimeout(400); await p.locator('#pfb-board .pfb-lit').first().click();
    await p.waitForTimeout(2500); await quiet(p); await built(p); await p.waitForTimeout(500);
    const s = await state(p); await shot(p, 'quick-after');
    ck(`${tag} quick turns: End turn fired by itself, the next turn has the table`, [L.posts.slice(n).some(x => /pfb_play/.test(x)), +s.turn, s.table, s.stage], [true, t0 + 1, true, true]);
    ck(`${tag} quick turns: no page or console error`, L.errs, []);
    sql(`UPDATE pf_decks SET quick_turns=0 WHERE user_id=(SELECT id FROM users WHERE username='sprout')`);
    await c.close();
  }
  // ---------- 8. a whole fight from the pre-fight screen with the table on: the opening, then every turn (the first piece that fits, else Pass) to the end
  {
    setv('pfight_table', '1');
    const { c, p, L, tag } = await open(1280, 800);
    await fight(p, null); await built(p);
    let turns = 0, tableEvery = true, end = null;
    for (; turns < 40; turns++) {
      if (await p.locator('#pfv-res').isVisible().catch(() => false)) { end = 'card'; break; }
      if (!(await p.locator('#pfight[data-mode=board]').count())) { end = 'gone'; break; }
      tableEvery = tableEvery && !!(await state(p)).stage;
      let placed = false; const n = await p.locator('#pf-hand .pf-tile').count();
      for (let j = 0; j < n && !placed; j++) {
        const t = tileAll(p, j); if ((await t.getAttribute('aria-disabled')) === 'true') continue;
        await t.click({ timeout: 5000 }).catch(() => {}); await p.waitForTimeout(350);   // a turn swap can replace the hand under the click: try the next one
        if (await p.locator('#pfb-board .pfb-lit').count()) { await p.locator('#pfb-board .pfb-lit').first().click({ timeout: 5000 }).catch(() => {}); await p.waitForTimeout(350); placed = true; }
        else { await t.click({ timeout: 5000 }).catch(() => {}); await p.waitForTimeout(200); }
      }
      if (!(await p.locator('#pf-go:not([disabled])').count())) { end = await p.waitForSelector('#pfv-res', { state: 'visible', timeout: 12000 }).then(() => 'card').catch(() => 'stuck'); break; }   // End turn off: the fight is over and its card is on the way (or it is stuck)
      await p.click('#pf-go'); await p.waitForTimeout(400); await quiet(p); await p.waitForTimeout(300);
    }
    if (!end) await p.waitForSelector('#pfv-res', { state: 'visible', timeout: 25000 }).then(() => { end = 'card'; }).catch(() => {});
    const won = await p.evaluate(() => { try { return JSON.parse(document.getElementById('pf-data').textContent).won || null; } catch (e) { return null; } });
    await shot(p, 'full-fight-end');
    console.log(`${tag} full fight: ${turns} turns, ended with ${end}, won: ${won}`);
    ck(`${tag} full fight from the pre-fight screen: played to its result card, the table on every turn`, [end, tableEvery], ['card', true]);
    if (end === 'card') { await Promise.all([p.waitForResponse(x => x.request().method() === 'POST', { timeout: 10000 }).catch(() => {}), p.click('#pf-end')]); await p.waitForTimeout(1500); ck(`${tag} full fight: the card's button ends it`, await p.locator('#pfight[data-mode=board]').count(), 0); }
    ck(`${tag} full fight: no page or console error`, L.errs, []);
    await c.close();
  }
  // ---------- 9. (2.9.89) a whole real fight to DEFEAT with the table on: the gnome comes in weak (5 health), the fight starts from its pre-fight screen and every turn is
  //            really played (Pass, or the first piece that fits when a pass is not allowed) until the creature wins; the card after the replay, its button; then the next fight starts clean
  {
    setv('pfight_table', '1');
    const { c, p, L, tag } = await open(1280, 800);
    seed('fight', 'small', 'no', 'aphid-swarm');
    sql(`UPDATE expeditions SET hp = 5 WHERE user_id = (SELECT id FROM users WHERE username = 'sprout') AND status = 'active'`);   // the gnome's own health before the fight (not a seeded fight state)
    await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); if (await p.locator('#pfv-go').count()) await p.click('#pfv-go'); await quiet(p); await built(p);
    let turns = 0, end = null, tableEvery = true;
    for (; turns < 60; turns++) {
      if (await p.locator('#pfv-res').isVisible().catch(() => false)) { end = 'card'; break; }
      if (!(await p.locator('#pfight[data-mode=board]').count())) { end = 'gone'; break; }
      tableEvery = tableEvery && !!(await state(p)).stage;
      if (!(await p.locator('#pf-go:not([disabled])').count())) {   // no pass here: play the first piece that fits
        const n = await p.locator('#pf-hand .pf-tile').count();
        for (let j = 0; j < n; j++) { const t = tile(p, j); if ((await t.getAttribute('aria-disabled')) === 'true') continue; await t.click({ timeout: 5000 }).catch(() => {}); await p.waitForTimeout(300); if (await p.locator('#pfb-board .pfb-lit').count()) { await p.locator('#pfb-board .pfb-lit').first().click({ timeout: 5000 }).catch(() => {}); await p.waitForTimeout(300); break; } await t.click({ timeout: 5000 }).catch(() => {}); }
      }
      if (!(await p.locator('#pf-go:not([disabled])').count())) { end = await p.waitForSelector('#pfv-res', { state: 'visible', timeout: 12000 }).then(() => 'card').catch(() => 'stuck'); break; }   // End turn off: the fight is over and its card is on the way (or it is stuck)
      await p.evaluate(SAMPLER); await p.click('#pf-go'); await p.waitForTimeout(400); await quiet(p); await p.waitForTimeout(300);
    }
    if (!end) await p.waitForSelector('#pfv-res', { state: 'visible', timeout: 25000 }).then(() => { end = 'card'; }).catch(() => {});
    const res = await p.evaluate(() => { try { const d = JSON.parse(document.getElementById('pf-data').textContent); return { won: d.won || null }; } catch (e) { return null; } });
    const tl = await p.evaluate(() => window.__tl || []), pl = tl.filter(x => x.pl), r0 = tl.find(x => x.res), b0 = tl.find(x => x.btn === true);
    await shot(p, 'defeat-full-end');
    console.log(`${tag} full fight to defeat: ${turns} turns, ended with ${end}, ${JSON.stringify(res)}, ${await p.evaluate(() => (document.querySelector('#pfv-res') || {}).textContent || '').then(t => t.replace(/\s+/g, ' ').trim().slice(0, 120))}`);
    ck(`${tag} full fight to defeat (from the pre-fight screen, real turns, the table on every turn): the defeat's result card`, [end, tableEvery, res && res.won], ['card', true, 'defeat']);   // data.won holds how it ended: 'defeat' when the creature wins
    ck(`${tag} full defeat: the last turn is replayed, the card comes after it and its button works at once`, [pl.length > 10, tl.some(x => x.pl && x.res), !!r0 && !!pl.length && r0.at >= pl[pl.length - 1].at, !!b0 && !!r0 && b0.at - r0.at <= 100], [true, false, true, true]);
    if (end === 'card') { await Promise.all([p.waitForResponse(x => x.request().method() === 'POST', { timeout: 10000 }).catch(() => {}), p.click('#pf-end')]); await p.waitForTimeout(1500); ck(`${tag} full defeat: the card's button ends the fight`, await p.locator('#pfight[data-mode=board]').count(), 0); }
    // the next fight starts clean: the table built afresh, turn 1, nothing left over from the last one
    seed('fight', 'small', 'no', 'aphid-swarm'); await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); if (await p.locator('#pfv-go').count()) await p.click('#pfv-go'); await quiet(p); const ok = await built(p); await p.waitForTimeout(600);
    const nx = await p.evaluate(() => ({ turn: (document.getElementById('pfight') || {}).dataset.turn, res: !!document.querySelector('#pfv-res'), left: document.querySelectorAll('.pft-fl, .pft-flying, .pft-bubble, .pft-wait, .pft-stun').length,
      stages: document.querySelectorAll('.pft-stage').length, fe: document.querySelectorAll('.pft-fe').length <= 1 }));   // the actors may be parked on a slow runner (pftable.js fpsWatch)
    ck(`${tag} after the defeat the next fight starts clean (one stage, turn 1, no card, nothing left over)`, [ok, nx], [true, { turn: '1', res: false, left: 0, stages: 1, fe: true }]);
    ck(`${tag} full defeat: no page or console error`, L.errs, []);
    await c.close();
  }
  // ---------- 10. (2.9.89) touch only (no mouse): an emulated phone, every step by a tap: pick, tap again (put back), pick, tap a lit spot, Undo, re-pick, place, End turn,
  //            then the piece card by a tap on a board piece (there is no tap-and-hold in the v1 fight: picking a hand piece shows its card too)
  for (const [w, h] of [[844, 390], [390, 664]]) {
    setv('pfight_table', '1');
    const { c, p, L, tag } = await open(w, h);
    const tp = async (loc) => { await loc.scrollIntoViewIfNeeded().catch(() => {}); const b = await loc.boundingBox(); await p.touchscreen.tap(b.x + b.width / 2, b.y + b.height / 2); };
    await p.evaluate(() => { window.__mouse = 0; document.addEventListener('pointerdown', e => { if (e.pointerType === 'mouse') window.__mouse++; }, true); });
    await fight(p, 'plain'); await built(p); await p.evaluate(() => { window.__mouse = 0; window.__ptypes = {}; document.addEventListener('pointerdown', e => { window.__ptypes[e.pointerType] = (window.__ptypes[e.pointerType] || 0) + 1; }, true); });
    const S = [];
    await tp(tile(p, 0)); await p.waitForTimeout(650); S.push(await state(p));
    await tp(tile(p, 0)); await p.waitForTimeout(650); S.push(await state(p));
    await tp(tile(p, 1)); await p.waitForTimeout(650); S.push(await state(p));
    const card = await p.evaluate(() => { const i = document.getElementById('pf-inspect'); return !!i && !i.hidden && i.getBoundingClientRect().height > 0; });
    await tp(p.locator('#pfb-board .pfb-lit').first()); await p.waitForTimeout(400); const planned = await p.locator('#pfb-board .pfb-planned').count();
    await tp(p.locator('#pf-undo')); await p.waitForTimeout(650); S.push(await state(p));
    await tp(tile(p, 1)); await p.waitForTimeout(500); await tp(p.locator('#pfb-board .pfb-lit').first()); await p.waitForTimeout(400);
    const t0 = +(await state(p)).turn; await tp(p.locator('#pf-go')); await p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && f.classList.contains('pf-playing'); }, null, { timeout: 8000 }).catch(() => {}); await quiet(p); await built(p); await p.waitForTimeout(500);
    const s2 = await state(p);
    await tp(p.locator('#pfb-board .pfb-cell[data-id]').first()); await p.waitForTimeout(500);
    const card2 = await p.evaluate(() => { const i = document.getElementById('pf-inspect'); return !!i && !i.hidden && i.getBoundingClientRect().height > 0; });
    const pt = await p.evaluate(() => window.__ptypes);
    ck(`${tag} touch only: tap picks (held), tap again puts it back, tap picks another`, [S[0].held, S[0].away, S[1].held, S[1].away, S[2].held], [true, 1, false, 0, true]);
    ck(`${tag} touch only: a picked hand piece shows its piece card; a tap on a lit spot plans it; Undo puts it back`, [card, planned > 0, S[3].held, S[3].away], [true, true, false, 0]);
    ck(`${tag} touch only: End turn by a tap: the next turn with the table, pieces in the stage`, [+s2.turn, s2.table, s2.pcs.filter(q => !inside(q, s2.stageR, 6)).length], [t0 + 1, true, 0]);
    ck(`${tag} touch only: a tap on a board piece opens its piece card`, card2, true);
    ck(`${tag} touch only: every tap was a touch pointer (no mouse)`, [!!pt.touch, pt.mouse || 0], [true, 0]);
    await shot(p, `${w}x${h}-touch-card`);
    ck(`${tag} touch only: no page or console error`, L.errs, []);
    await c.close();
  }
  // ---------- 11. (2.9.89) zoom: the plain v1 fight zooms by wheel and pinch (its + / - buttons are hidden in every v1 fight, pfv1.css); with the table look zoom is off on purpose (its buttons hidden, the wheel and a pinch do not
  //            zoom the tilted plane, which would pull the cells away from the upright pieces drawn over them)
  for (const t of ['0', '1']) {
    setv('pfight_table', t);
    const { c, p, L, tag } = await open(1280, 800);
    await fight(p, 'plain'); if (t === '1') await built(p); await p.waitForTimeout(400);
    const bx = await p.locator('#pfb-board').boundingBox(); await p.mouse.move(bx.x + bx.width / 2, bx.y + bx.height / 2);
    await p.mouse.wheel(0, -300); await p.waitForTimeout(300);
    const z = await p.evaluate(() => { const wd = document.querySelector('.pfb-world'), zb = document.querySelector('.pfb-zoom'); return { tf: wd ? wd.style.transform : '', btn: !!zb && getComputedStyle(zb).display !== 'none' }; });
    const s = await state(p);
    if (t === '0') ck(`${tag} table off: the wheel zooms the play area (the v1 fight never shows the zoom buttons: pfv1.css)`, [z.btn, /scale/.test(z.tf)], [false, true]);
    else ck(`${tag} table on: zoom is off (no buttons, the wheel does not zoom the plane), every piece still over the stage`, [z.btn, z.tf, s.pcs.filter(q => !inside(q, s.stageR, 6)).length], [false, '', 0]);
    ck(`${tag} zoom (table ${t}): no page or console error`, L.errs, []);
    await c.close();
  }
  // ---------- 12. (3.0.10) the Turn track on a phone held upright: the turn banner keeps off the board. A plain one is clipped (screen readers only), one with a second line is a strip clear of the board;
  //            one lit step box at a time, the row 46 px. Every frame a banner is up is sampled from the page's start, so nothing is missed and nothing waits on a guess. Track off or sideways: not clipped
  const BANNERS = () => {
    window.__bn = []; window.__lit = [];
    const go = () => {
      const f = document.getElementById('pfight'), b = f && f.querySelector(':scope > .pf-turn:not([hidden])'), bd = f && f.querySelector('.pfb-board'), row = f && f.querySelector('#pfv-row');
      if (f && f.classList.contains('pft-built') && row) for (const x of row.querySelectorAll('.pftk-s.on')) { const a = getComputedStyle(x).animationName; if (x.classList.contains('pftk-lit') && !window.__lit.includes(a)) window.__lit.push(a); }
      if (b && bd && row && f.classList.contains('pft-built')) {
        const r = b.getBoundingClientRect(), q = bd.getBoundingClientRect(), sm = b.querySelector('small');
        window.__bn.push({ who: (b.className.match(/pf-turn-(me|foe|env)/) || [])[1], text: b.textContent, sub: sm ? sm.textContent : '', clip: r.width <= 1.01 && r.height <= 1.01, seen: r.width > 40 && r.height > 10, board: q.width > 40 && q.height > 20,
          over: !(r.right <= q.left || q.right <= r.left || r.bottom <= q.top || q.bottom <= r.top), inPanel: r.left >= -1 && r.right <= innerWidth + 1 && r.top >= row.getBoundingClientRect().bottom - 1, on: row.querySelectorAll('.pftk-s.on').length, rowH: Math.round(row.getBoundingClientRect().height) });
      }
      requestAnimationFrame(go);
    };
    requestAnimationFrame(go);
  };
  const both = (p) => p.waitForFunction(() => { const w = (window.__bn || []).map(x => x.who); return w.includes('foe') && w.includes('me') && !document.querySelector('.pf-turn:not([hidden])'); }, null, { timeout: 25000 }).catch(() => {}).then(() => p.evaluate(() => ({ B: window.__bn, lit: window.__lit })));   // the creature's banner in the replay, then yours after it
  const turnBanners = async (p) => { await fight(p, 'plain'); await built(p); await tile(p, 0).click(); await p.waitForTimeout(400); await p.locator('#pfb-board .pfb-lit').first().click(); await p.waitForTimeout(400); await p.waitForFunction(() => !document.querySelector('.pf-turn:not([hidden])'), null, { timeout: 8000 }).catch(() => {}); await p.evaluate(() => { window.__bn = []; window.__lit = []; }); await p.click('#pf-go'); return both(p); };
  // the words in the step boxes: 12 px or more, the row 46 px, no box out of the row (sz: what is drawn; empty = the track is not there, a FAIL)
  const boxes = (p) => p.evaluate(() => {
    const row = document.querySelector('#pfight.pf-track.pft-built #pfv-row'); if (!row) return null;
    const q = row.getBoundingClientRect(), seen = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(e).visibility !== 'hidden'; };
    const txt = (s) => [...row.querySelectorAll(s)].filter(seen).map(e => ({ t: e.textContent, px: parseFloat(getComputedStyle(e).fontSize) })), nm = txt('.pftk-n'), tg = txt('.pftk-s > .tg'), bx = [...row.querySelectorAll('.pftk-s')].filter(seen).map(e => e.getBoundingClientRect());
    return { names: nm.length, chips: tg.length > 0, small: nm.concat(tg).filter(x => !(x.px >= 12)), boxes: bx.length, rowH: Math.round(q.height * 10) / 10, out: bx.filter(r => r.left < q.left - .5 || r.right > q.right + .5 || r.top < q.top - .5 || r.bottom > q.bottom + .5).length };
  });
  const okBan = (x) => x.board && (x.sub ? x.seen && !x.over && x.inPanel : x.clip);
  setv('pfight_table', '1'); setv('pfight_track', '1');
  for (const [w, h, note, say] of [[360, 640, 'slow', /loses its turn/], [390, 664, 'trip', /Tripped/]]) {
    const { c, p, L, tag } = await open(w, h); await p.addInitScript(BANNERS);
    let { B, lit } = await turnBanners(p);
    ck(`${tag} turn track: the creature's banner and yours both came up`, ['foe', 'me'].map(k => B.some(x => x.who === k)), [true, true]);
    ck(`${tag} turn track: no banner on the board (plain ones clipped, others a strip under the track)`, B.filter(x => !okBan(x)).slice(0, 2), []);
    ck(`${tag} turn track: one lit step box and a 46 px row while a banner is up`, [[...new Set(B.map(x => x.on))], [...new Set(B.map(x => x.rowH))]], [[1], [46]]);
    ck(`${tag} turn track: the box that has just been lit pulses`, lit, ['pftk-lit']);
    await quiet(p); await built(p);
    ck(`${tag} turn track: names and chips in the step boxes 12 px or more, the row 46 px, no box out of it`, await boxes(p), { names: 3, chips: true, small: [], boxes: 3, rowH: 46, out: 0 });
    seed('fight', 'small', 'no', SLUG); seed('notes', note);   // a turn whose banner has more to say
    await p.goto(base + '/adventure.php', { waitUntil: 'domcontentloaded' }); ({ B, lit } = await both(p)); await shot(p, `${w}x${h}-banner-${note}`);
    ck(`${tag} turn track, ${note}: the banner that says more is drawn, clear of the board, under the track`, [B.some(x => say.test(x.sub) && x.seen), B.filter(x => !okBan(x)).slice(0, 2)], [true, []]);
    ck(`${tag} turn track banners: no page or console error`, L.errs, []);
    await c.close();
  }
  for (const [w, h, tr, reduce] of [[390, 664, '0', false], [844, 390, '1', false], [390, 664, '1', true]]) {
    setv('pfight_track', tr);
    const { c, p, L, tag } = await open(w, h, { reduce }); await p.addInitScript(BANNERS);
    const { B, lit } = await turnBanners(p), me = B.filter(x => x.who === 'me'), foe = B.filter(x => x.who === 'foe');
    if (reduce) ck(`${tag} turn track: no banner on the board, the lit box does not pulse`, [me.length > 0 && foe.length > 0, B.filter(x => !okBan(x)).slice(0, 2), lit], [true, [], ['none']]);
    else ck(`${tag} track ${tr === '1' ? 'on, sideways' : 'off'}: the plain banners are drawn as before (not clipped)`, [me.some(x => x.seen), foe.some(x => x.seen), B.some(x => x.clip)], [true, true, false]);
    ck(`${tag} banners (track ${tr}): no page or console error`, L.errs, []);
    await c.close();
  }
  setv('pfight_track', '1');
  await br.close(); console.log('pftable: done'); process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e.stack); process.exit(1); });
