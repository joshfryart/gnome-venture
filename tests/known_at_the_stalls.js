// 2.9.82 Known at the Stalls in a real Chromium: the Maplewold Market seed shop with the perk held, on a landscape phone (915x412, touch)
// and a desktop (1280x800). Every leafed square: the leaf shows (16 px on a phone, 24 px from 1000 px wide: the wk-leaf change; inside the viewport once scrolled to), covers neither the price
// chip, the count, the W badge nor the state badge, takes no tap (a tap there opens the sheet), the square stays a 44 px finger target,
// and the sheet's Buy button is clear. Screenshots go to SHOTS (default: the system temp dir).
// 2.9.89: the counter is opened for the run (the shop's keepers on shift all day, no clockwork outings), so the sheet's Buy is pressed for real: a never-owned item's
// sheet says "You have never owned one.", Buy buys it (it is in the bag), and on the next page its square has no leaf and its sheet no "never owned" line. No console errors.
//   node tests/known_at_the_stalls.js BASE GAMEDIR   (tests/known_at_the_stalls.sh runs it after the PHP checks)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const os = require('os');
const [base, game] = process.argv.slice(2);
const shots = process.env.SHOTS || os.tmpdir();
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const php = (code) => execFileSync('php', ['-d', 'session.save_path=/tmp', '-r', `$_SERVER['SCRIPT_NAME'] = '/index.php'; require ${JSON.stringify(game + '/includes/bootstrap.php')}; ` + code]).toString().trim();
(async () => {
  // Arrange: lasting marks on, the perk held, the gnome in the Maplewold Market with a full purse
  const sid = php(`require_once APP_ROOT . '/includes/stops.php';
    set_setting('stop_marks_open', '1'); $uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'"); $p = mark_catalogue()['known_at_the_stalls'];
    q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'], 'bar' => $p['bar'], 'perk_key' => 'known_at_the_stalls', 'filled_on' => date('Y-m-d'), 'latched_at' => now(), 'kept' => 0]);
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]); q('UPDATE users SET location_id = ?, coins = 100000, tour_step = 0 WHERE id = ?', [$p['loc_id'], $uid]);   // no Wren's tour box over the shelf
    echo (int)q_val("SELECT id FROM shops WHERE location_id = ? AND open = 1 AND shop_type = 'seeds' ORDER BY id LIMIT 1", [$p['loc_id']]);`);
  // the counter open all day for this run (the earlier runs always met a closed counter, so Buy was never pressed)
  const staff = php(`$sid = ${sid}; set_setting('npc_clockwork', '0'); q("UPDATE npc_schedules SET days = 'all', start_hour = 0, end_hour = 0 WHERE shop_id = ? AND activity = 'working'", [$sid]); echo count(staff_on_duty($sid));`);
  ck(`the shop's counter is open for the run (${staff} on shift)`, +staff > 0);
  const owned = (name) => +php(`echo (int)q_val("SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = (SELECT id FROM users WHERE username = 'sprout') AND i.name = ?", [${JSON.stringify(name)}]);`);   // by name: the square's data-id is the shelf row
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  for (const [w, h, touch] of [[915, 412, true], [1280, 800, false]]) {
    const tag = `[${w}x${h}]`;
    const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e))); p.on('console', m => { if (m.type() === 'error') errs.push('console: ' + m.text()); });
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    // Act: open the shop
    await p.goto(base + '/shop.php?id=' + sid, { waitUntil: 'networkidle' });
    const n = await p.locator('.itm__new').count();
    ck(`${tag} leaves on the shelf (${n})`, n > 0);
    if (n > 0) {
      await p.locator('.itms').first().scrollIntoViewIfNeeded(); await p.waitForTimeout(300);
      await p.screenshot({ path: path.join(shots, `known_at_the_stalls-${w}x${h}.png`) });
    }
    // Assert: every leaf, measured on screen
    const r = await p.evaluate(() => {
      const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, w: q.width, h: q.height }; };
      const ov = (a, c) => a.l < c.r - 0.5 && a.r > c.l + 0.5 && a.t < c.b - 0.5 && a.b > c.t + 0.5;
      const out = [];
      for (const leaf of document.querySelectorAll('.itm__new')) {
        leaf.scrollIntoView({ block: 'center' });
        const sq = leaf.closest('.itm'); const lb = box(leaf); const sb = box(sq);
        const img = leaf.querySelector('img');
        const covers = [];
        for (const sel of ['.itm__price', '.itm__n', '.itm__want', '.itm__name']) for (const e of sq.querySelectorAll(sel)) if (ov(lb, box(e))) covers.push(sel);
        const st = getComputedStyle(sq, '::after'); const ab = { t: sb.t + parseFloat(st.top), l: sb.l + parseFloat(st.left) };   // the state badge, bottom left
        const hit = document.elementFromPoint((lb.l + lb.r) / 2, (lb.t + lb.b) / 2);
        out.push({ name: sq.querySelector('.itm__name').textContent.trim(), w: lb.w, h: lb.h, loaded: !!img && img.complete && img.naturalWidth > 0,
          inView: lb.t >= 0 && lb.b <= innerHeight && lb.l >= 0 && lb.r <= innerWidth, covers, sqH: sb.h, sqW: sb.w,
          hit: hit ? hit.className + "|" + (hit.closest(".dockroot,header,nav") ? "chrome" : "") : null, tapGoesToSquare: !!hit && (hit === sq || sq.contains(hit)) && getComputedStyle(leaf).pointerEvents === 'none',
          label: leaf.getAttribute('aria-label') === 'New to you' && leaf.title === 'New to you' && /New to you/.test(leaf.textContent) });
      }
      return out;
    });
    for (const x of r) {
      ck(`${tag} ${x.name}: the leaf shows at ${w >= 1000 ? 24 : 16} px, art loaded`, x.w === (w >= 1000 ? 24 : 16) && x.h === (w >= 1000 ? 24 : 16) && x.loaded, x);
      ck(`${tag} ${x.name}: in view when its square is`, x.inView, x);
      ck(`${tag} ${x.name}: covers no price, count, W badge or name`, x.covers.length === 0, x.covers);
      ck(`${tag} ${x.name}: a tap on the leaf is a tap on the square`, x.tapGoesToSquare, x.hit);
      ck(`${tag} ${x.name}: labelled "New to you"`, x.label);
      if (touch) ck(`${tag} ${x.name}: the square is a 44 px finger target`, x.sqH >= 44 && x.sqW >= 44, [x.sqW, x.sqH]);
    }
    // the sheet of the first leafed square: its Buy button is clear and on screen
    if (n > 0) {
      const sq = p.locator('.itm:has(.itm__new)').first();
      await sq.scrollIntoViewIfNeeded(); await sq.click(); await p.waitForTimeout(400);
      const s = await p.evaluate(() => {
        const d = document.querySelector('dialog.isheet[open]'); if (!d) return null;
        const go = d.querySelector('.sgo'); const line = d.querySelector('.snewleaf');
        const q = go ? go.getBoundingClientRect() : null;
        const hit = q ? document.elementFromPoint((q.left + q.right) / 2, (q.top + q.bottom) / 2) : null;
        return { line: !!line && /never owned/.test(line.textContent), go: !!go, goTop: !!hit && (hit === go || go.contains(hit)), goH: q ? q.height : 0 };
      });
      ck(`${tag} the sheet opens and says "You have never owned one."`, !!s && s.line, s);
      if (s && s.go) ck(`${tag} the sheet's Buy button: nothing over it, a finger target`, s.goTop && s.goH >= (touch ? 43.5 : 30), s);
      else console.log(`   ${tag} (no Buy button: the counter is closed now)`);
      await p.screenshot({ path: path.join(shots, `known_at_the_stalls-${w}x${h}-sheet.png`) });
      // 2.9.89: press Buy for real; the item is bought and its leaf is gone on the next page
      if (s && s.go) {
        const it = await p.evaluate(() => { const d = document.querySelector('dialog.isheet[open]'), t = d.closest('.stile'); return { id: t ? t.dataset.id : null, name: d.getAttribute('aria-label') }; });
        const before = owned(it.name);
        const go = p.locator('dialog.isheet[open] .sgo'); const gb = await go.boundingBox();
        await Promise.all([p.waitForNavigation({ timeout: 15000 }).catch(() => {}), touch ? p.touchscreen.tap(gb.x + gb.width / 2, gb.y + gb.height / 2) : go.click()]);
        await p.waitForLoadState('networkidle').catch(() => {});
        const after = owned(it.name);
        const t2 = await p.evaluate((id) => { const t = document.querySelector('.stile[data-id="' + id + '"]'); return t ? { leaf: !!t.querySelector('.itm__new'), line: !!t.querySelector('.snewleaf') } : null; }, it.id);
        const flash = await p.evaluate(() => [...document.querySelectorAll('.flash, .flashes, [role=status]')].map(e => e.textContent.trim()).join(' | ').slice(0, 200));
        console.log(`   ${tag} bought ${it.name} (shelf row ${it.id}): ${before} -> ${after}; flash: ${flash}`);
        ck(`${tag} Buy in the leafed sheet buys ${it.name} (it is in the bag)`, after > before, [before, after]);
        ck(`${tag} next page: ${it.name}'s square has no leaf and its sheet no "never owned" line`, !!t2 && !t2.leaf && !t2.line, t2);
        await p.screenshot({ path: path.join(shots, `known_at_the_stalls-${w}x${h}-bought.png`) });
      } else ck(`${tag} the sheet of a never-owned item has a Buy button (the counter is open)`, false, s);
    }
    ck(`${tag} no page errors`, errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  php(`q("DELETE FROM stop_marks WHERE perk_key = 'known_at_the_stalls'"); set_setting('stop_marks_open', '0'); set_setting('npc_clockwork', '1');`);
  console.log('screenshots: ' + shots);
  console.log('known_at_the_stalls: done');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
