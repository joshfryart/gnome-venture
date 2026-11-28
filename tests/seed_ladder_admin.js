// 2.8.101 The seed ladder: the Admin Shop stock editor with the ladder_gate field, in a real browser (Playwright).
// Usage: node tests/seed_ladder_admin.js BASE_URL GAME_DIR [SHOT_DIR]   (a walk.sh install: admin / TestPassword123)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const [BASE, GAME, SHOTS] = process.argv.slice(2);
let fails = 0;
const ok = (what, cond, extra = '') => { console.log((cond ? 'ok   ' : 'FAIL ') + what + (cond ? '' : `  (${extra})`)); if (!cond) fails++; };
const sql = (q) => execFileSync('php', ['-r', `$p = new PDO('sqlite:' . $argv[1] . '/data/game.sqlite'); foreach ($p->query($argv[2])->fetchAll(PDO::FETCH_NUM) as $r) echo implode('|', array_map(fn($v) => $v === null ? 'NULL' : $v, $r)), "\\n";`, GAME, q]).toString().trim();
const ensure = () => execFileSync('php', ['-r', `$_SERVER['SCRIPT_NAME'] = '/index.php'; require $argv[1] . '/includes/bootstrap.php'; require_once APP_ROOT . '/includes/seed_ladder.php'; echo seed_ladder_ensure();`, GAME]).toString().trim();

(async () => {
  const browser = await chromium.launch();
  const beet = sql("SELECT st.id FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN locations l ON l.id = s.location_id JOIN items i ON i.id = st.item_id WHERE l.kind = 'hub' AND s.shop_type = 'seeds' AND i.slug = 'beet-seed'");
  const beetItem = sql("SELECT id FROM items WHERE slug = 'beet-seed'");
  const hub = sql("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.kind = 'hub' AND s.shop_type = 'seeds'");
  ok('beet at Twigg\'s carries the gate m1', sql(`SELECT ladder_gate FROM shop_stock WHERE id = ${beet}`) === 'm1');
  for (const [w, h] of [[430, 900], [1280, 900]]) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h } });
    const page = await ctx.newPage();
    const errs = [];
    page.on('pageerror', (e) => errs.push(String(e)));
    await page.goto(BASE + '/login.php');
    await page.fill('input[name=username]', 'admin');
    await page.fill('input[name=password]', 'TestPassword123');
    await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);

    await page.goto(`${BASE}/admin/crud.php?r=shop_stock&shop_id=${hub}&item_id=${beetItem}`);
    const list = await page.content();
    ok(`${w}px: the Shop stock list has a "Seed ladder gate" column`, list.includes('Seed ladder gate'));
    ok(`${w}px: ...and shows beet\'s gate in plain words`, list.includes('m1 Kitchen row'));
    const listW = await page.evaluate(() => document.documentElement.scrollWidth);
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/sl-admin-list-${w}.png`, fullPage: false });

    await page.goto(`${BASE}/admin/crud.php?r=shop_stock&action=edit&id=${beet}`);
    const sel = page.locator('select[name="f[ladder_gate]"]');
    ok(`${w}px: the edit form has the Seed ladder gate field`, (await sel.count()) === 1);
    ok(`${w}px: ...set to m1 Kitchen row`, (await sel.inputValue()) === 'm1');
    const opts = await sel.locator('option').allTextContents();
    ok(`${w}px: ...with a "By the rule" choice, the start shelf and the eight gates`, opts.length === 10 && opts.some((o) => o.startsWith('By the rule')), opts.join(' / '));
    ok(`${w}px: the page does not scroll sideways`, (await page.evaluate(() => document.documentElement.scrollWidth)) <= w && listW <= w + 1, String(listW));
    await sel.scrollIntoViewIfNeeded();
    if (SHOTS) await page.screenshot({ path: `${SHOTS}/sl-admin-edit-${w}.png`, fullPage: false });
    if (w === 430) {
      await sel.selectOption('');
      await Promise.all([page.waitForNavigation(), page.locator('form button.btn', { hasText: 'Save' }).first().click()]);
      ok('save "On the shelf from the start": stored as \'\' (not NULL)', sql(`SELECT COALESCE(ladder_gate, 'NULL') FROM shop_stock WHERE id = ${beet}`) === '');
      ensure();
      ok('...and the next ladder fill keeps the Admin\'s choice', sql(`SELECT COALESCE(ladder_gate, 'NULL') FROM shop_stock WHERE id = ${beet}`) === '');
      await page.goto(`${BASE}/admin/crud.php?r=shop_stock&action=edit&id=${beet}`);
      await sel.selectOption('-');
      await Promise.all([page.waitForNavigation(), page.locator('form button.btn', { hasText: 'Save' }).first().click()]);
      ok('save "By the rule": stored as NULL', sql(`SELECT COALESCE(ladder_gate, 'NULL') FROM shop_stock WHERE id = ${beet}`) === 'NULL');
      ensure();
      ok('...and the next ladder fill gives it its gate from the rule again (m1)', sql(`SELECT ladder_gate FROM shop_stock WHERE id = ${beet}`) === 'm1');
      await page.goto(`${BASE}/admin/crud.php?r=shop_stock&action=edit&id=${beet}`);
      await sel.selectOption('m2');
      await Promise.all([page.waitForNavigation(), page.locator('form button.btn', { hasText: 'Save' }).first().click()]);
      ok('save m2: stored', sql(`SELECT ladder_gate FROM shop_stock WHERE id = ${beet}`) === 'm2');
      await page.goto(`${BASE}/admin/crud.php?r=shop_stock&action=edit&id=${beet}`);
      ok('...the form shows m2 again', (await sel.inputValue()) === 'm2');
      await sel.selectOption('m1');
      await Promise.all([page.waitForNavigation(), page.locator('form button.btn', { hasText: 'Save' }).first().click()]);
      ok('put back to m1', sql(`SELECT ladder_gate FROM shop_stock WHERE id = ${beet}`) === 'm1');
      const tool = sql(`SELECT st.id FROM shop_stock st JOIN items i ON i.id = st.item_id WHERE st.shop_id = ${hub} AND i.category = 'tool' LIMIT 1`);
      await page.goto(`${BASE}/admin/crud.php?r=shop_stock&action=edit&id=${tool}`);
      await Promise.all([page.waitForNavigation(), page.locator('form button.btn', { hasText: 'Save' }).first().click()]);
      ok('saving a tool row untouched leaves it out of the ladder (no gate)', sql(`SELECT COALESCE(ladder_gate, 'NULL') FROM shop_stock WHERE id = ${tool}`) !== 'm4' && !(await page.content()).includes('flash err'));
    }
    ok(`${w}px: no script errors`, errs.length === 0, errs.join('; '));
    await ctx.close();
  }
  await browser.close();
  console.log(fails ? `${fails} FAILED` : 'ok');
  process.exit(fails ? 1 : 0);
})().catch((e) => { console.log('FAIL ' + e); process.exit(1); });
