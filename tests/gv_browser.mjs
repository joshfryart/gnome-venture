// A phone browser signed in to a copy of the app (tests/app_serve.sh), for the .mjs suites: GV_BROWSER / GV_PW = this file.
// open(port, { w, h, dpr, desktop, light, settle }) => { page, b, c, base, errors, go(path), shot(file, full), text(selector), close() }
import { createRequire } from 'module';
const { chromium } = createRequire(import.meta.url)('playwright');   // require, not import: only that looks in NODE_PATH
export async function open(port, o = {}) {
  const run = { args: ['--no-sandbox', '--disable-gpu'] };
  const b = await chromium.launch(process.env.PW_CHROMIUM ? { ...run, executablePath: process.env.PW_CHROMIUM } : run);
  const c = await b.newContext({ viewport: { width: o.w || 844, height: o.h || 390 }, deviceScaleFactor: o.dpr || 1, isMobile: !o.desktop, hasTouch: !o.desktop, colorScheme: o.light ? 'light' : 'dark' });
  const base = `http://127.0.0.1:${port}`, errors = [];
  await c.addCookies([{ name: 'gvapp', value: 'abc123', url: base }]);
  const page = await c.newPage(); page.setDefaultTimeout(8000);
  page.on('pageerror', e => errors.push('JS ' + page.url().slice(base.length) + ' ' + e.message));
  page.on('response', r => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url().slice(base.length)); });
  await page.route(u => !u.href.startsWith(base) && !/^(data|blob):/.test(u.href), r => r.abort());
  const g = { page, b, c, base, errors,
    go: async p => { await page.goto(base + '/' + p, { waitUntil: 'load' }); await page.waitForTimeout(o.settle ?? 400); return page.url().slice(base.length); },
    shot: (f, full) => page.screenshot({ path: f, fullPage: !!full }),
    text: async (sel = 'body') => (await page.locator(sel).first().innerText()).replace(/\n{2,}/g, '\n'),
    close: () => b.close() };
  await g.go('app-enter');
  return g;
}
