// 2.9.89 Known at the Stalls in a real Chromium, three screens: desktop 1280x800 (the leaf is 24 px from the 32 px art), a landscape phone 915x412
// and a portrait phone 430x900 (16 px). Pages: the Maplewold Market seed shop (squares and the seed ladder's "Not on the shelf yet" rows),
// the Trading Post's other gnomes' listings (market.php) and Market Day's stalls (marketday.php). Every leaf: its size, the art loaded (the 32 px
// file on desktop), inside its square, covering no price chip, count, W badge, name, flag or (rows) Special order button, and a tap on it is a tap on
// the square. Screenshots: SHOTS/leaf_scope-<page>-<w>x<h>.png.   node tests/leaf_scope.js BASE GAMEDIR  (tests/leaf_scope.sh runs it)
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
  // Arrange: marks on, the perk held, the seed ladder and Market Day on, the gnome in the Maplewold Market; a never-owned good on another gnome's stall
  const sid = php(`require_once APP_ROOT . '/includes/stops.php'; require_once APP_ROOT . '/includes/market100.php';
    foreach (['stop_marks_open' => '1', 'seed_ladder_open' => '1', 'market_on' => '1', 'market_day' => (string)mk_weekday(mk_date())] as $k => $v) set_setting($k, $v);
    $uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'"); $p = mark_catalogue()['known_at_the_stalls'];
    q("DELETE FROM stop_marks WHERE user_id = ? AND perk_key = 'known_at_the_stalls'", [$uid]);
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'], 'bar' => $p['bar'], 'perk_key' => 'known_at_the_stalls', 'filled_on' => date('Y-m-d'), 'latched_at' => now(), 'kept' => 0]);
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]); q('UPDATE users SET location_id = ?, coins = 100000, tour_step = 0 WHERE id = ?', [$p['loc_id'], $uid]);
    $admin = (int)q_val("SELECT id FROM users WHERE username = 'admin'");
    $never = (int)q_val("SELECT id FROM items WHERE category = 'produce' AND id NOT IN (SELECT item_id FROM user_items WHERE user_id = ?) ORDER BY id LIMIT 1", [$uid]);
    q('DELETE FROM stall_listings WHERE seller_id = ? AND item_id = ?', [$admin, $never]);
    db_insert('stall_listings', ['seller_id' => $admin, 'item_id' => $never, 'qty' => 2, 'sold' => 0, 'price' => 5, 'listed_at' => now()]);
    echo (int)q_val("SELECT id FROM shops WHERE location_id = ? AND open = 1 AND shop_type = 'seeds' ORDER BY id LIMIT 1", [$p['loc_id']]);`);
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const pages = [['shop', '/shop.php?id=' + sid], ['ladder', '/shop.php?id=' + sid], ['market', '/market.php?t=buy'], ['marketday', '/marketday.php']];
  for (const [w, h, touch] of [[1280, 800, false], [915, 412, true], [430, 900, true]]) {
    const tag = `[${w}x${h}]`;
    const want = w >= 1000 ? 24 : 16;
    const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    for (const [name, url] of pages) {
      await p.goto(base + url, { waitUntil: 'networkidle' });
      // LEAF_FONT='"DejaVu Sans"' plays the CI runner's wide fallback font (names wrap to 3 lines on the 88 px squares) on a machine that has a narrow one
      if (process.env.LEAF_FONT) await p.evaluate(f => document.documentElement.style.setProperty('--font', f), process.env.LEAF_FONT);
      if (name === 'ladder') {
        const has = await p.locator('details.sl-locked').count();
        if (!has) { ck(`${tag} ladder: the "Not on the shelf yet" list is on the seed shop`, false); continue; }
        await p.evaluate(() => { const d = document.querySelector('details.sl-locked'); d.open = true; d.scrollIntoView({ block: 'start' }); });
        await p.waitForTimeout(300);
        const r = await p.evaluate(() => {
          const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, w: q.width, h: q.height }; };
          const ov = (a, c) => a.l < c.r - 0.5 && a.r > c.l + 0.5 && a.t < c.b - 0.5 && a.b > c.t + 0.5;
          return [...document.querySelectorAll('.sl-lrow .sl-newleaf')].map(leaf => {
            const row = leaf.closest('.sl-lrow'); const lb = box(leaf); const img = leaf.querySelector('img');
            const btn = row.querySelector('button'); const rb = box(row);
            return { w: lb.w, h: lb.h, loaded: !!img && img.complete && img.naturalWidth > 0, src: img ? img.currentSrc : '', inRow: lb.l >= rb.l - 0.5 && lb.r <= rb.r + 0.5 && lb.t >= rb.t - 0.5 && lb.b <= rb.b + 0.5,
              onButton: !!btn && ov(lb, box(btn)), name: row.textContent.trim().slice(0, 30) };
          });
        });
        ck(`${tag} ladder: leaves on the never-owned rows (${r.length})`, r.length > 0);
        for (const x of r) {
          ck(`${tag} ladder ${x.name}: ${want} px, art loaded${want === 24 ? ' (the 32 px file)' : ''}`, x.w === want && x.h === want && x.loaded && (want === 16 || /-2x\.png/.test(x.src)), x);
          ck(`${tag} ladder ${x.name}: inside its row, clear of the Special order button`, x.inRow && !x.onButton, x);
        }
        await p.screenshot({ path: path.join(shots, `leaf_scope-ladder-${w}x${h}.png`) });
        continue;
      }
      const n = await p.locator('.itm__new').count();
      ck(`${tag} ${name}: leaves on the squares (${n})`, n > 0);
      if (!n) { await p.screenshot({ path: path.join(shots, `leaf_scope-${name}-${w}x${h}.png`) }); continue; }
      await p.locator('.itm:has(.itm__new)').first().scrollIntoViewIfNeeded(); await p.waitForTimeout(300);
      await p.screenshot({ path: path.join(shots, `leaf_scope-${name}-${w}x${h}.png`) });
      const r = await p.evaluate(() => {
        const box = e => { const q = e.getBoundingClientRect(); return { t: q.top, b: q.bottom, l: q.left, r: q.right, w: q.width, h: q.height }; };
        const ov = (a, c) => a.l < c.r - 0.5 && a.r > c.l + 0.5 && a.t < c.b - 0.5 && a.b > c.t + 0.5;
        const out = [];
        for (const leaf of document.querySelectorAll('.itm__new')) {
          leaf.scrollIntoView({ block: 'center' });
          const sq = leaf.closest('.itm'); const lb = box(leaf); const sb = box(sq); const img = leaf.querySelector('img');
          const covers = [];
          for (const sel of ['.itm__price', '.itm__n', '.itm__want', '.itm__flag']) for (const e of sq.querySelectorAll(sel)) if (ov(lb, box(e))) covers.push(sel);
          // the name: its lines of text, not its box (a centred 3-line name, a wide fallback font, fills the ribbon's width while its words stay clear of the leaf)
          for (const e of sq.querySelectorAll('.itm__name')) { const rg = document.createRange(); rg.selectNodeContents(e);
            if ([...rg.getClientRects()].some(q => q.width > 0 && ov(lb, { t: q.top, b: q.bottom, l: q.left, r: q.right }))) covers.push('.itm__name'); }
          const hit = document.elementFromPoint((lb.l + lb.r) / 2, (lb.t + lb.b) / 2);
          out.push({ name: sq.querySelector('.itm__name').textContent.trim(), w: lb.w, h: lb.h, loaded: !!img && img.complete && img.naturalWidth > 0, src: img ? img.currentSrc : '',
            covers, sq: [Math.round(sb.w), Math.round(sb.h)], tap: !!hit && (hit === sq || sq.contains(hit)) && getComputedStyle(leaf).pointerEvents === 'none',
            inside: lb.l >= sb.l - 10 && lb.t >= sb.t && lb.b <= sb.b });
        }
        return out;
      });
      const one = r[0];
      ck(`${tag} ${name}: every leaf ${want} px with its art loaded${want === 24 ? ' (the 32 px file)' : ''}`, r.every(x => x.w === want && x.h === want && x.loaded && (want === 16 || /-2x\.png/.test(x.src))), r.filter(x => !(x.w === want && x.h === want && x.loaded)).slice(0, 3).concat(want === 24 ? [one.src] : []));
      ck(`${tag} ${name}: no leaf covers a price, count, W badge, name or flag`, r.every(x => x.covers.length === 0), r.filter(x => x.covers.length).slice(0, 3));
      ck(`${tag} ${name}: every leaf sits on its square's left edge, inside its height`, r.every(x => x.inside), r.filter(x => !x.inside).slice(0, 3));
      ck(`${tag} ${name}: a tap on a leaf is a tap on its square`, r.every(x => x.tap), r.filter(x => !x.tap).slice(0, 3));
      console.log(`   ${tag} ${name}: squares about ${one.sq.join('x')} px`);
    }
    ck(`${tag} no page errors`, errs.length === 0, errs);
    await c.close();
  }
  await b.close();
  php(`q("DELETE FROM stop_marks WHERE perk_key = 'known_at_the_stalls'"); q("DELETE FROM stall_listings WHERE seller_id = (SELECT id FROM users WHERE username = 'admin')"); set_setting('stop_marks_open', '0');`);
  console.log('screenshots: ' + shots);
  console.log('leaf_scope: done');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
