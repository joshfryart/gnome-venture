// Plays the start of the game in the app's own web view (or any Chrome) over the DevTools port, opens many pages, and measures them.
// Usage: node drive.mjs <devtools port> <out folder> [again|start]     again = the app was closed and reopened: the garden must still be there
//                                                                      start = only the welcome flow, past the tour ("I know my way around"), and the garden
// What it presses and which pages it opens is in steps.json. Environment: GNOME, GARDEN names to give (or, with again, to find); ADB_SHOTS=1 pictures from the
// phone; WIDE=1 the phone is held sideways; TURN=1 turn the phone both ways and see that the page stays; VIEW=844x390 the size of the page (Chrome only).
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
import { play } from './glow.mjs';
const [port, out, how] = process.argv.slice(2), again = how === 'again', { ADB_SHOTS, WIDE, TURN, VIEW } = process.env;
const GNOME = process.env.GNOME ?? 'Bramble', GARDEN = process.env.GARDEN ?? 'Test Patch';
const steps = JSON.parse(fs.readFileSync(new URL('steps.json', import.meta.url), 'utf8'));
const sleep = ms => new Promise(r => setTimeout(r, ms));
fs.mkdirSync(out, { recursive: true });
let bad = 0;
const check = (what, ok, more = '') => { console.log((ok ? 'ok   ' : 'FAIL ') + what + (more ? ': ' + more : '')); if (!ok) bad++; };

let target;
for (let i = 0; i < 240 && !target; i++) {
  try { target = (await (await fetch(`http://127.0.0.1:${port}/json`)).json()).find(t => t.type === 'page' && /127\.0\.0\.1:\d+\/.*\.php/.test(t.url)); } catch { }
  if (!target) await sleep(500);
}
if (!target) { console.log('FAIL the game never opened'); process.exit(3); }
process.on('uncaughtException', e => { console.log('FAIL ' + e.message.slice(0, 300)); process.exit(2); });
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r, j) => { ws.onopen = r; ws.onerror = j; });
let id = 0; const wait = new Map(), errs = [];
ws.onmessage = m => {
  const d = JSON.parse(m.data);
  if (d.id) { wait.get(d.id)?.(d); wait.delete(d.id); }
  else if (d.method === 'Runtime.exceptionThrown') errs.push(d.params.exceptionDetails.exception?.description ?? d.params.exceptionDetails.text);
  else if (d.method === 'Log.entryAdded' && d.params.entry.level === 'error') errs.push(d.params.entry.text + ' ' + (d.params.entry.url ?? ''));
};
const cmd = (method, params = {}) => new Promise((r, j) => { const n = ++id; wait.set(n, r); ws.send(JSON.stringify({ id: n, method, params })); setTimeout(() => j(new Error(method + ' timed out')), 60000); });
const js = async e => { const r = await cmd('Runtime.evaluate', { expression: `(async()=>{${e}})()`, awaitPromise: true, returnByValue: true }); if (r.result?.exceptionDetails) throw new Error(JSON.stringify(r.result.exceptionDetails).slice(0, 400)); return r.result?.result?.value; };
await cmd('Runtime.enable'); await cmd('Log.enable'); await cmd('Page.enable');
const shot = async n => {
  if (ADB_SHOTS) fs.writeFileSync(`${out}/${n}.png`, execFileSync('adb', ['exec-out', 'screencap', '-p'], { maxBuffer: 1 << 27 }));
  else fs.writeFileSync(`${out}/${n}.png`, Buffer.from((await cmd('Page.captureScreenshot')).result.data, 'base64'));
};
if (VIEW) { const [width, height] = VIEW.split('x').map(Number); await cmd('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 2, mobile: true }); }
const wide = () => js('return innerWidth > innerHeight');
const rows = [];
async function go(p) {
  errs.length = 0;
  const mark = 'm' + Math.random();
  await js(`window.__m=${JSON.stringify(mark)}; setTimeout(()=>location.href=${JSON.stringify('/' + p)},0)`);
  let r;
  for (let i = 0; i < 300; i++) {
    await sleep(100);
    try {
      r = await js(`const n=performance.getEntriesByType('navigation')[0];
        return window.__m!==${JSON.stringify(mark)}&&n.loadEventEnd>0?{url:location.pathname+location.search,code:n.responseStatus,html:Math.round(n.responseEnd-n.requestStart),load:Math.round(n.loadEventEnd),title:document.title,text:document.body.innerText.length,imgs:document.images.length,broken:[...document.images].filter(i=>i.complete&&i.src&&!i.naturalWidth).map(i=>i.src).slice(0,5)}:null`);
    } catch { r = null; }
    if (r) break;
  }
  if (!r) { check(p + ' opens', false, 'no load in 30 s'); return null; }
  await sleep(300);
  r.asked = p; r.errs = [...errs]; rows.push(r);
  check(p, r.code === 200 && r.text > 40 && !r.broken.length && !/Oops/.test(r.title), `${r.code} ${r.url} "${r.title}" page ${r.html} ms, all ${r.load} ms, ${r.imgs} pictures${r.broken.length ? ', broken ' + r.broken : ''}${(r.errs = r.errs.filter(e => !/manifest\.json/.test(e))).length ? ', errors ' + JSON.stringify(r.errs).slice(0, 300) : ''}`);
  return r;
}
const post = (page, data) => js(`const h=await (await fetch(${JSON.stringify('/' + page)})).text(); const t=h.match(/name="csrf" value="([^"]*)"/)[1];
  const b=new URLSearchParams({csrf:t,...${JSON.stringify(data)}}); const r=await fetch(${JSON.stringify('/' + page.split('?')[0])},{method:'POST',body:b}); return r.status+' '+new URL(r.url).pathname`);

/** Goes through the welcome flow however many steps it has: gives the names it asks for and presses its main button until the game begins. */
async function welcome({ page, fill, press, skip, most }) {
  if (how === 'start') press = skip;
  const names = JSON.parse(JSON.stringify(fill).replaceAll('$GNOME', GNOME).replaceAll('$GARDEN', GARDEN));
  const here = () => js('return location.pathname.slice(1)').catch(() => page);
  await sleep(1000);
  check('starts at the welcome flow', (await here()) === page, await here());
  let n = 0;
  for (; n < most && (await here()) === page; n++) {
    await shot(`01-welcome-${n + 1}`);
    const pressed = await js(`for (const [k, v] of Object.entries(${JSON.stringify(names)})) { const i = document.querySelector('[name="' + k + '"]'); if (i && i.type !== 'hidden') { i.value = v; i.dispatchEvent(new Event('input', { bubbles: true })); } }
      for (const s of ${JSON.stringify(press)}) { const b = [...document.querySelectorAll(s)].find(b => b.getClientRects().length && !b.disabled); if (b) { setTimeout(() => b.click(), 0); return s + ' "' + b.innerText.trim() + '"'; } } return ''`);
    console.log('welcome', n + 1, pressed || 'nothing to press');
    if (!pressed) break;
    await sleep(2500);
  }
  check('the welcome flow ends', (await here()) !== page, `${n} steps, then ${await here()}`);
}

if (!again) await welcome(steps.welcome);
if (WIDE) check('held sideways: the page is wider than tall', await wide());
if (!how && steps.play) {   // the tour, tapping what glows, through the first fight
  fs.mkdirSync(`${out}/four`, { recursive: true });
  const t = Date.now(), r = await play({ js, cmd, shot, ...steps.play });
  console.log(`played ${Math.round((Date.now() - t) / 1000)} s, ${r.taps} taps: ${r.words.join(', ')}`);
  if (r.helped) console.log(`NOTE ${r.helped} touches did nothing and were done by script`);
  check('the first fight opens', r.fight); check(`the tour goes on to "${steps.play.until}"`, r.at === steps.play.until, r.stuck ?? r.at);
  if (r.at !== steps.play.until) await shot('02-stuck');
}
const g = await go('garden.php'); await sleep(1500); await shot(again ? '20-after-restart' : '03-garden');
check('the garden is there', g && g.url.startsWith('/garden.php'), g?.url);
if (again && process.env.GNOME) {   // tells one save from another
  await go(steps.name_on);
  check(`the right gnome: ${GNOME}`, await js(`return document.body.innerText.includes(${JSON.stringify(GNOME)})`));
  if (ADB_SHOTS) check('the app link is in the menu', await js(`return !!document.getElementById('gvapp')`));
}
if (TURN) {   // the same page must still be there after a turn, not a fresh load of it
  await go('garden.php'); await js('window.__turn = 1');
  const first = await wide(), start = first ? 1 : 0;
  for (const [i, r] of [1 - start, start].entries()) {
    execFileSync('adb', ['shell', `settings put system user_rotation ${r}; cmd window user-rotation lock ${r}`]);
    let now = !first; for (let t = 0; t < 40 && (now = await wide()) !== (r === 1); t++) await sleep(250);
    await sleep(800); await shot(`05-turn-${i + 1}`);
    check(`turned ${r ? 'sideways' : 'upright'}: the page follows and is not loaded again`, now === (r === 1) && await js('return window.__turn === 1'));
  }
}
if (!how) {
  for (const [p, data] of steps.post) { console.log('post', p, data.do, await post(p, data).catch(e => e.message.slice(0, 200))); await go(p); }
  for (const p of steps.pages) { await go(p); if (steps.four[p] || steps.shots.includes(p)) { await sleep(1200); await shot(steps.four[p] ? 'four/' + steps.four[p] : 'p-' + p.replace(/\W.*/, '')); } }
  check('a big trail picture shows', await js(`const i=new Image(); i.src='/assets/img/trail/ground/${steps.trail}.png'; await i.decode(); return i.naturalWidth`) === 960);
  check('private files are blocked', (await js(`return (await Promise.all(['/config.php','/data/game.sqlite','/install.php'].map(u=>fetch(u)))).map(r=>r.status).join()`)) === '403,403,403');
  const again2 = []; for (let i = 0; i < 20; i++) again2.push(await js(`const t=performance.now(); await (await fetch('/garden.php')).text(); return performance.now()-t`));
  again2.sort((a, b) => a - b); console.log(`garden.php 20 times: middle ${Math.round(again2[10])} ms, slowest ${Math.round(again2[19])} ms`);
}
const mid = k => rows.map(r => r[k]).sort((a, b) => a - b)[rows.length >> 1];
console.log(`${rows.length} pages: middle ${mid('html')} ms for the page, ${mid('load')} ms with pictures; slowest ${Math.max(...rows.map(r => r.load))} ms`);
fs.writeFileSync(`${out}/pages${how ? '-' + how : ''}.json`, JSON.stringify(rows, null, 1));
ws.close();
process.exit(bad ? 1 : 0);
