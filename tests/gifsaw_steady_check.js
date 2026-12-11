// 3.0.01: the puzzle table must stand still on a desktop (called by tests/jigsaw.sh). node gifsaw_steady_check.js BASE
// Josh: "on desktop the gifsaws move the screen around all crazy". Jeff's message line (#sub) changes when a table opens, on Guide / Scatter / Zoom and again 5 s later;
// a longer line wrapped the bar (60 px to 108 px), the table under it shrank and puzzles.js laid the board out again, so the picture and every piece jumped.
// Per view: open a table, sample EVERY animation frame for 6.2 s (past the 5 s message change), press Guide, sample 5.8 s more. Over all frames the window scroll,
// the table's scroll and size, the bar's height and the board's rectangle must each have had ONE value. One view runs with classic scrollbars (as on Windows).
const { chromium } = require('playwright');
(async () => {
  const [base] = process.argv.slice(2);
  const opts = { executablePath: process.env.PW_CHROMIUM || undefined, args: ['--no-sandbox'] };
  const b = await chromium.launch(opts).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const bs = await chromium.launch({ ...opts, ignoreDefaultArgs: ['--hide-scrollbars'] }).catch(() => chromium.launch({ args: ['--no-sandbox'], ignoreDefaultArgs: ['--hide-scrollbars'] }));
  let fails = 0;
  const say = (ok, msg) => { if (!ok) fails++; console.log((ok ? 'ok   ' : 'FAIL ') + msg); };
  const views = [
    ['GIFsaw 1280x800', b, 'gifsaw.php#sunflower-54', 1280, 800],
    ['GIFsaw 1440x900', b, 'gifsaw.php#sunflower-54', 1440, 900],
    ['GIFsaw 1440x900, classic scrollbars', bs, 'gifsaw.php#sunflower-54', 1440, 900],
    ['GIFsaw 1280x520 (short window)', b, 'gifsaw.php#sunflower-150', 1280, 520],
    ['Jigsaw 1280x800', b, 'jigsaw.php#jig-maplewold-24', 1280, 800],
  ];
  await Promise.all(views.map(async ([tag, br, url, w, h]) => {
    const c = await br.newContext({ viewport: { width: w, height: h } });
    const p = await c.newPage(); const errs = [];
    p.on('pageerror', e => errs.push(String(e)));
    try {
      await p.goto(base + '/login.php');
      await p.fill('input[name="username"]', 'sprout'); await p.fill('input[name="password"]', 'TestPass123!');
      await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.press('input[name="password"]', 'Enter')]);
      await p.goto(base + '/' + url);
      await p.waitForFunction(() => document.querySelectorAll('#field .piece').length > 0, null, { timeout: 15000 });
      await p.evaluate(() => {
        const st = document.getElementById('stage'), bd = document.getElementById('board'), bar = document.querySelector('#game .bar'), sub = document.getElementById('sub');
        const seen = window.__seen = { frames: 0, subs: {}, v: {} };
        (function f() {
          const q = bd.getBoundingClientRect();
          const cur = { 'window scroll': scrollX + ',' + scrollY, 'table scroll': st.scrollLeft + ',' + st.scrollTop, 'table size': st.clientWidth + 'x' + st.clientHeight,
            'bar height': Math.round(bar.getBoundingClientRect().height * 10) / 10, 'board rect': [q.left, q.top, q.width, q.height].map(v => Math.round(v * 10) / 10).join(',') };
          for (const k in cur) { const l = seen.v[k] = seen.v[k] || []; if (l[l.length - 1] !== cur[k]) l.push(cur[k]); }
          seen.subs[sub.textContent] = 1; seen.frames++;
          requestAnimationFrame(f);
        })();
      });
      await p.waitForTimeout(6200);
      await p.click('#guide');
      await p.waitForTimeout(5800);
      const r = await p.evaluate(() => ({ frames: window.__seen.frames, subs: Object.keys(window.__seen.subs).length, v: window.__seen.v }));
      say(r.frames >= 120, `${tag}: sampled every frame (${r.frames} frames)`);
      say(r.subs >= 3, `${tag}: the message line did change (${r.subs} texts seen)`);
      for (const k in r.v) say(r.v[k].length === 1, `${tag}: ${k} stays put (${r.v[k].slice(0, 5).join(' -> ')}${r.v[k].length > 5 ? ' ... ' + r.v[k].length + ' values' : ''})`);
      say(errs.length === 0, `${tag}: no script errors ${errs.join(' | ')}`);
    } catch (e) { say(false, `${tag}: ${String(e).split('\n')[0]}`); }
    await c.close();
  }));
  await b.close(); await bs.close();
  process.exit(fails ? 1 : 0);
})();
