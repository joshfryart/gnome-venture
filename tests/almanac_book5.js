// node tests/almanac_book5.js BASE   (run by tests/almanac_book5.php)
// Turns every page of the Mending Book: follows its own links, two or three of each kind, and checks that both leaves hold what is on them.
const { chromium } = require('playwright');
const base = process.argv[2];
let fails = 0;
const ok = (what, cond, got) => { console.log((cond ? 'ok   ' : 'FAIL ') + what + (cond || got === undefined ? '' : ' (got ' + JSON.stringify(got).slice(0, 2500) + ')')); if (!cond) fails++; };
const OLD = ['ch=Contents', 'ch=Plants', 'ch=Creatures', 'ch=Folk', 'ch=Recipes', 'ch=Glossary', 'ch=Milestones', 'ch=Journey', 'ch=General', 'ch=Regions', 'ch=Nonsense&open=99999'];
const kind = h => { const q = new URLSearchParams(h.split('?')[1] || ''); return ['b', 's', 'r'].map(k => q.get(k) || '').join('|') + (q.has('e') ? '|e' : '') + (q.has('pl') ? '|pl' : ''); };
// what sticks out of a leaf's text box, in px, and small type or small targets
const measure = () => {
  const out = { over: [], small: [], tap: [], leaves: document.querySelectorAll('.mbk-pg').length, side: document.documentElement.scrollWidth - innerWidth, down: document.documentElement.scrollHeight - innerHeight };
  document.querySelectorAll('.mbk-in').forEach(el => {
    const b = el.getBoundingClientRect();
    el.querySelectorAll('*').forEach(c => {
      if (c.closest('svg') && c.tagName !== 'svg') return;
      const r = c.getBoundingClientRect(); if (!r.height || !r.width) return;
      if (r.bottom > b.bottom + 2 || r.right > b.right + 3) out.over.push(c.className + ':' + Math.round(r.bottom - b.bottom) + '/' + Math.round(r.right - b.right));
      if ([...c.childNodes].some(n => n.nodeType === 3 && n.data.trim()) && parseFloat(getComputedStyle(c).fontSize) < 12) out.small.push(c.className || c.tagName);
    });
  });
  document.querySelectorAll('.mbk-turn, .mbk-btn').forEach(a => { const r = a.getBoundingClientRect(); if (r.width < 44 || r.height < 40) out.tap.push([a.className, a.textContent, r.width, r.height]); });
  return out;
};
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const errs = [];
  for (const [w, h] of [[844, 390], [740, 360]]) {
    const c = await b.newContext({ viewport: { width: w, height: h }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' }); await c.addCookies([{ name: 'gvapp', value: 'abc123', url: base }]);
    const p = await c.newPage(); p.on('pageerror', e => errs.push(String(e))); p.on('response', r => { if (r.status() >= 400) errs.push(r.status() + ' ' + r.url().slice(base.length)); });
    await p.goto(base + '/app-enter');
    const queue = ['/book.php'], seen = new Set(), per = {}, bad = [];
    while (queue.length && seen.size < 110) {
      const u = queue.shift(), k = kind(u); if (seen.has(u) || (per[k] = (per[k] || 0) + 1) > 3) continue; seen.add(u);
      await p.goto(base + u, { waitUntil: 'domcontentloaded' });
      const m = await p.evaluate(measure);
      if (m.leaves !== 2 || m.over.length || m.small.length || m.tap.length || m.side > 0 || m.down > 0) bad.push([u, m]);
      queue.push(...await p.$$eval('.mbk a[href*="book.php"]', as => as.map(a => a.getAttribute('href')).filter(x => !x.includes('ch='))));
    }
    ok(`${w}x${h}: ${seen.size} spreads, two leaves each, nothing taller or wider than its leaf, no type under 12 px`, seen.size > 40 && !bad.length, bad);
    if (w === 844) {
      const lost = []; for (const o of OLD) { await p.goto(base + '/book.php?' + o); if (!await p.$('.mbk')) lost.push(o); }
      ok('old links open the book', !lost.length, lost);
      await p.goto(base + '/book.php'); await p.click('.mbk-rib-goals');
      const t = await p.waitForSelector('.mbk-title-pick select', { timeout: 8000 }).catch(() => null); ok('an earned title can be picked', !!t);
      if (t) { const v = await t.$$eval('option', os => os.map(o => o.value).filter(Boolean)[0]); await t.selectOption(v); await p.click('.mbk-title-pick button'); await p.waitForTimeout(1500); await p.goto(base + '/book.php?b=goals'); ok('and stays worn', await p.$eval('.mbk-title-pick select', s => s.value) === v); }
    }
    await c.close();
  }
  ok('no script error and no missing file', !errs.length, errs);
  await b.close(); process.exit(fails ? 1 : 0);
})();
