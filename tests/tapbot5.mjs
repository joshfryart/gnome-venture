// A finger that plays the first 30 minutes (includes/tour5.php) as a new gnome would: it only taps what glows, with real touches, and fights the fights.
//   gvserve <checkout> <port> <folder> fresh       a private copy of the game with a new save
//   node tests/tapbot5.mjs <port> [844x390] [shots folder]
// It says how many taps each step took and complains about: a glowing thing that is covered or off the screen, a tap that changes nothing, page and script errors.
// One run lasts at most TAPBOT_SECS (55); run it again to go on from the same save. Exit 0 = the tour is over, 1 = stuck, 2 = out of time.
// TAPBOT_WANDER=7 (any number) makes it a curious person: now and then it taps other rail tiles and buttons, goes back, reloads, shuts and opens the app, or turns the phone.
// TAPBOT_KEEP='<folder>/save/data/game.sqlite|<other folder>' keeps the save of every step it reaches, to go back to.
// Needs the phone browser of /home/claude/pw/gv.mjs (or GV_PW = another file with the same open()).
import { mkdirSync, copyFileSync, existsSync } from 'fs';
const { open } = await import(process.env.GV_PW || '/home/claude/pw/gv.mjs');
const [port, size = '844x390', dir = ''] = process.argv.slice(2);
if (!port) { console.log('node tests/tapbot5.mjs <port> [WxH] [shots folder]'); process.exit(1); }
const [w, h] = size.split('x').map(Number), t0 = Date.now(), left = () => +(process.env.TAPBOT_SECS || 55) * 1000 - (Date.now() - t0);
if (dir) mkdirSync(dir, { recursive: true });
const g = await open(+port, { w, h }), p = g.page, nap = ms => p.waitForTimeout(ms), cdp = await g.c.newCDPSession(p);
const taps = {}, bad = new Set(), order = []; let shot = Date.now() % 1e8, last = '', same = 0;
const snap = async n => { if (dir) await p.screenshot({ path: `${dir}/${shot++}-${n}.png` }).catch(() => {}); };
const [db, keepIn] = (process.env.TAPBOT_KEEP || '').split('|'), keep = k => { if (keepIn) { mkdirSync(keepIn, { recursive: true }); for (const x of ['', '-wal']) if (existsSync(db + x)) copyFileSync(db + x, `${keepIn}/${k}.sqlite${x}`); } };
const say = s => { if (!bad.has(s)) { bad.add(s); console.log('  ! ' + s); } };

/** What a finger would go for now: { k: step, what, x, y, over: what covers it, sig: how the screen looks }. */
const look = () => p.evaluate(() => {
  const seen = e => { if (!e || e.disabled || e.closest('.sending') || !e.getClientRects().length) return false; const s = getComputedStyle(e); return s.visibility !== 'hidden' && +s.opacity > .1; };
  const q = (s, r = document) => [...r.querySelectorAll(s)].find(seen);
  const strip = document.getElementById('w5strip'), scene = document.getElementById('t5');
  const k = scene ? scene.dataset.k : strip ? strip.dataset.k : document.querySelector('.w5w') ? 'welcome' : '';
  const out = (e, what, more = {}) => {
    const r = e.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2, on = document.elementFromPoint(x, y);
    const off = x < 0 || y < 0 || x > innerWidth || y > innerHeight, ok = on && (e.contains(on) || on.contains(e) && on.closest('a,button,label') === e.closest('a,button,label'));
    return { k, what, x, y, w: r.width, h: r.height, off, over: ok || off ? '' : on ? on.tagName.toLowerCase() + '.' + String(on.className.baseVal ?? on.className).split(' ').slice(0, 3).join('.') : 'nothing', words: strip && !strip.classList.contains('w5-hide') ? strip.querySelector('.w5-t')?.textContent || '' : '',
      sig: location.pathname + k + what + Math.round(x) + ',' + Math.round(y) + (more.sig || ''), ...more };
  };
  const pf = document.querySelector('#pfight.pf-flat');
  if (pf && window.PFFlat) {
    const { D, ui, busy } = window.PFFlat.state(), sig = 't' + D?.turn + (busy ? 'b' : '') + ui?.held + (ui?.plan ? 'p' : '') + D?.over;
    const end = q('#pff-sheet [data-act=retry]') || q('#pff-sheet [data-act=collect]'); if (end) return out(end, 'fight: ' + end.textContent.trim(), { fight: 1, sig });
    if (document.querySelector('#pff-sheet')) { const x = q('#pff-sheet [data-act=close]'); return x ? out(x, 'fight: close', { fight: 1, sig }) : { k, wait: 1 }; }
    if (busy) return { k, wait: 1, fight: 1, sig };
    if (ui.plan) { const b = q('.pff-go'); return b ? out(b, 'fight: ' + b.textContent.trim(), { fight: 1, sig }) : { k, wait: 1 }; }
    const cells = [...pf.querySelectorAll('.lit')].filter(seen);
    if (ui.held !== null && cells.length) {   // beside as many pieces as it can
      const near = c => D.pcs.filter(o => Math.abs(o.x - c.dataset.x) + Math.abs(o.y - c.dataset.y) === 1).length;
      return out(cells.sort((a, b) => near(b) - near(a))[0], 'fight: a lit cell', { fight: 1, sig });
    }
    const hand = [...pf.querySelectorAll('.pff-h:not(.no)')].filter(seen), rank = b => ({ hurt: 3, charm: 3, heal: 1 }[D.hand[b.dataset.i].t] || 2) + (b.classList.contains('lead') ? 9 : 0);
    if (ui.held !== null && !cells.length) { const b = pf.querySelector('.pff-h.held'); if (b && D.hand[ui.held].canflip) return out(b, 'fight: flip', { fight: 1, sig: sig + D.hand[ui.held].flip }); }
    const pick = hand.sort((a, b) => rank(b) - rank(a))[0] || q('.pff-go'); return pick ? out(pick, 'fight: ' + (pick.getAttribute('aria-label') || pick.textContent).trim().slice(0, 24), { fight: 1, sig }) : { k, wait: 1 };
  }
  const fx = q('.mendfx'); if (fx) return { ...out(q('.mendfx button, .mendfx a') || fx, 'mending show'), over: '' };
  if (scene || k === 'welcome') { const b = q('.t5-btn'); return b ? out(b, b.textContent.trim()) : { k, wait: 1 }; }
  if (!strip) return { k: '', wait: 1 };
  if (document.querySelector('.tr5-auto')) return { k, wait: 1, moving: 1 };   // the gnome walks on by itself
  const hl = q('.w5hl'); if (hl) { const n = (hl.getAttribute('aria-label') || hl.innerText || hl.className).trim().replace(/\s+/g, ' ').slice(0, 40); return out(hl, n, { hl: 1, bed: hl.matches('.bed.is-ready'), sig: hl.className + (document.querySelector('.tm-trail')?.getAttribute('aria-label') || '') + document.querySelectorAll('.bed.is-ready,.bed.is-ripe,.bed.is-dry').length + (hl.closest('form')?.querySelector('.qin')?.value || '') + document.querySelector('.gclock,.dk-time')?.textContent }); }
  const go = q('#w5strip .w5-go'); if (go) return out(go, go.textContent.trim(), { go: 1 });
  const lone = q('main button.btn--go'); return lone ? out(lone, lone.textContent.trim().slice(0, 40)) : { k, wait: 1, sig: location.pathname + 'nothing glows' };
}).catch(() => ({ k: last, wait: 1, moving: 1 }));

/** Draw a finger over all beds that are ready. */
async function drag() {
  const b = await p.$$eval('.bed.is-ready', l => l.map(e => e.getBoundingClientRect()).map(r => ({ x: r.left + r.width / 2, y: r.top + r.height / 2 })).filter(r => r.x > 0 && r.x < innerWidth && r.y > 0 && r.y < innerHeight));
  if (b.length < 2) return false;
  const ev = (type, pt) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: pt ? [pt] : [] });
  await ev('touchStart', b[0]);
  for (let i = 1; i < b.length; i++) for (let s = 1; s <= 4; s++) { await ev('touchMove', { x: b[i - 1].x + (b[i].x - b[i - 1].x) * s / 4, y: b[i - 1].y + (b[i].y - b[i - 1].y) * s / 4 }); await nap(12); }
  await ev('touchEnd'); return true;
}

/* A curious person: off the path and back. The same number gives the same mood, not the same run (the screens differ). */
let seed = +(process.env.TAPBOT_WANDER || 0); const wander = !!seed, dice = n => { seed = (seed * 1103515245 + 12345 + Date.now() % 97) % 2147483648; return Math.floor(seed / 65536) % n; };
const oddTap = async sel => {
  const all = await p.evaluate(s => [...document.querySelectorAll(s)].map(e => { const r = e.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2, on = document.elementFromPoint(x, y); return on && e.contains(on) && !e.disabled ? { x, y, n: (e.getAttribute('aria-label') || e.innerText || e.className || '').toString().trim().replace(/\s+/g, ' ').slice(0, 34) } : null; }).filter(o => o && !/know my way|start over|new gnome|delete|erase|sign out|log out/i.test(o.n)), sel).catch(() => []);
  if (!all.length) return 'nothing'; const o = all[dice(all.length)]; await p.touchscreen.tap(o.x, o.y).catch(() => {}); return o.n;
};
async function roam() {
  const at = [];
  for (let i = 0, n = 1 + dice(4); i < n; i++) {
    const m = dice(10);
    if (m < 3) at.push('tile ' + await oddTap('#dockroot a, #dockroot button'));
    else if (m < 7) at.push('tap ' + await oddTap('main a, main button, main summary, .bed, dialog[open] button, dialog[open] a'));
    else if (m === 7) { at.push('back'); await p.goBack({ timeout: 4000 }).catch(() => {}); }
    else if (m === 8) { const v = p.viewportSize(); at.push('turn the phone'); await p.setViewportSize({ width: v.height, height: v.width }); }
    else { at.push(dice(2) ? 'reopen' : 'reload'); await (at.at(-1) === 'reload' ? p.reload() : p.goto(g.base + '/app-enter')).catch(() => {}); }
    await nap(500); await p.waitForLoadState('load', { timeout: 5000 }).catch(() => {});
    if (p.url() === 'about:blank') await p.goto(g.base + '/app-enter').catch(() => {});   // back at the very start: the app would shut
    if (!p.url().startsWith(g.base) || await p.evaluate(() => /Fatal error|Uncaught|Whoops/.test(document.body?.innerText || '')).catch(() => false)) { say('broken page after ' + at.join(', ') + ': ' + p.url()); await snap('broken'); await p.goto(g.base + '/app-enter'); }
  }
  console.log('     ~ ' + at.join(' | ') + '  -> ' + p.url().slice(g.base.length));
}

let code = 2, idle = 0, began = false;
while (left() > 0) {
  if (wander && began && dice(5) === 0) { await roam(); idle = 0; same = 0; }
  const o = await look();
  if (o.k && o.k !== last) { console.log(`${String(Math.round((Date.now() - t0) / 1000)).padStart(3)}s ${o.k}`); last = o.k; order.push(o.k); same = 0; keep(o.k); await nap(500); await snap(o.k); began = true; continue; }
  if (o.wait) {
    if (o.k === '' && began && !o.moving && !/tour|welcome/.test(p.url())) { if (++idle > 6) { code = 0; break; } }
    else if (o.fight) { if (await p.$('.pff-go[data-act=skip]')) await p.locator('.pff-go[data-act=skip]').tap({ timeout: 800, force: true }).catch(() => {}); }
    else if (!o.k && !began && idle > 12) { code = 0; break; }
    else if (++idle > 25) { say(`${o.k}: nothing glows on ${p.url().slice(g.base.length)}`); await snap('stuck'); code = 1; break; }
    await nap(300); continue;
  }
  idle = 0;
  if (o.off) await nap(700);
  if (o.off && (await look()).off) say(`${o.k}: "${o.what}" is off the screen`);
  if (o.over) { await nap(500); const again = await look(); if (again.over && again.what === o.what) { say(`${o.k}: "${o.what}" is covered by ${again.over}`); await snap('covered'); } }
  if (!o.fight && (o.w < 40 || o.h < 36)) say(`${o.k}: "${o.what}" is small (${Math.round(o.w)}x${Math.round(o.h)})`);
  same = o.sig === taps.sig ? same + 1 : 0; Object.defineProperty(taps, 'sig', { value: o.sig, writable: true, configurable: true, enumerable: false });
  if (same === 2) say(`${o.k}: a tap on "${o.what}" changes nothing on ${p.url().slice(g.base.length)}`);
  if (same > 5) { say(`${o.k}: STUCK at "${o.what}"`); await snap('stuck'); code = 1; break; }
  if (process.env.TAPBOT_ALL) await snap(o.k + '-tap');
  taps[o.k] = (taps[o.k] || 0) + 1;
  if (process.env.TAPBOT_LOUD) console.log(`     ${o.what}${o.words ? '   | ' + o.words : ''}`);
  if (!(o.bed && await drag())) await p.touchscreen.tap(o.x, o.y).catch(() => {});
  await nap(o.fight ? 250 : 650);
  await p.waitForLoadState('load', { timeout: 6000 }).catch(() => {});
}
console.log(['over', 'STUCK', 'out of time: run it again to go on'][code] + ` after ${order.length} steps, ${size}. Taps: ` + Object.entries(taps).map(([k, n]) => k + ' ' + n).join(', '));
for (const e of new Set(g.errors)) console.log('  ! ' + e);
if (code === 0) await snap('after');
await g.close();
process.exit(code || (g.errors.length ? 1 : 0));
