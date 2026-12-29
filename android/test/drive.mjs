// Plays the first steps in the app's own web view (or any Chrome) over the DevTools port, opens many pages, and measures them.
// Usage: node drive.mjs <devtools port> <out folder> [again]     again = the app was closed and reopened: the garden must still be there
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
const [port, out, again] = process.argv.slice(2);
const sleep = ms => new Promise(r => setTimeout(r, ms));
fs.mkdirSync(out, { recursive: true });
let bad = 0;
const check = (what, ok, more = '') => { console.log((ok ? 'ok   ' : 'FAIL ') + what + (more ? ': ' + more : '')); if (!ok) bad++; };

let target;
for (let i = 0; i < 240 && !target; i++) {
  try { target = (await (await fetch(`http://127.0.0.1:${port}/json`)).json()).find(t => t.type === 'page' && /127\.0\.0\.1:\d+\/.*\.php/.test(t.url)); } catch { }
  if (!target) await sleep(500);
}
if (!target) { console.log('FAIL the game never opened'); process.exit(1); }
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
  if (process.env.ADB_SHOTS) fs.writeFileSync(`${out}/${n}.png`, execFileSync('adb', ['exec-out', 'screencap', '-p'], { maxBuffer: 1 << 27 }));
  else fs.writeFileSync(`${out}/${n}.png`, Buffer.from((await cmd('Page.captureScreenshot')).result.data, 'base64'));
};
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

if (!again) {
  await sleep(1000); await shot('01-first-screen');
  check('starts at the welcome flow', /welcome\.php/.test(await js('return location.href')));
  console.log('gnome', await post('welcome.php', { do: 'gnome', gnome_name: 'Bramble', hat: '#2e7d4f', beard: '#b5651d' }));
  await go('welcome.php?step=place'); await shot('02-village');
  const v = await js(`return document.querySelector('[name=village_id]')?.value`);
  check('villages are offered', !!v, String(v));
  console.log('place', await post('welcome.php?step=place', { do: 'place', village_id: v }));
  console.log('finish', await post('welcome.php?step=garden', { do: 'finish', garden_name: 'Test Patch' }));
}
const g = await go('garden.php'); await sleep(1500); await shot(again ? '20-after-restart' : '03-garden');
check('the garden is there', g && g.url.startsWith('/garden.php'), g?.url);
if (process.env.GARDEN) {  // the page only greets by first name, so the garden's name tells the two saves apart
  const t = await js(`return document.querySelector('h1')?.innerText || ''`);
  check(`the right garden: ${process.env.GARDEN} (page says ${t.trim().slice(0, 40)})`, t.includes(process.env.GARDEN)); await go('gnome.php');
  check('the app link is in the menu', await js(`return !!document.getElementById('gvapp')`));
}
if (!again) {
  console.log('till', await post('garden.php?sel=0-0', { do: 'till', x: 0, y: 0 }));
  await go('garden.php?sel=0-0'); await shot('04-tilled');
  const seen = ['gnome.php', 'here.php', 'world.php', 'town.php', 'inventory.php', 'book.php', 'adventure.php', 'catfish.php', 'kitchen.php', 'jobs.php', 'puzzles.php', 'puzzlepals.php', 'workshop.php', 'yard.php', 'hovel.php', 'hollow.php', 'journey.php', 'folk.php', 'letters.php', 'daily.php', 'games.php', 'account.php', 'customise.php', 'passport.php', 'mushroom.php', 'worms.php', 'tailor.php', 'market.php', 'community.php', 'guide.php'];
  for (const p of seen) { await go(p); if (['gnome.php', 'here.php', 'world.php', 'adventure.php', 'catfish.php', 'puzzles.php', 'inventory.php'].includes(p)) { await sleep(1200); await shot('p-' + p.replace('.php', '')); } }
  check('a big trail picture shows', await js(`const i=new Image(); i.src='/assets/img/trail/ground/247-1-r.png'; await i.decode(); return i.naturalWidth`) === 960);
  check('private files are blocked', (await js(`return (await Promise.all(['/config.php','/data/game.sqlite','/install.php'].map(u=>fetch(u)))).map(r=>r.status).join()`)) === '403,403,403');
  const again2 = []; for (let i = 0; i < 20; i++) again2.push(await js(`const t=performance.now(); await (await fetch('/garden.php')).text(); return performance.now()-t`));
  again2.sort((a, b) => a - b); console.log(`garden.php 20 times: middle ${Math.round(again2[10])} ms, slowest ${Math.round(again2[19])} ms`);
}
const mid = k => rows.map(r => r[k]).sort((a, b) => a - b)[rows.length >> 1];
console.log(`${rows.length} pages: middle ${mid('html')} ms for the page, ${mid('load')} ms with pictures; slowest ${Math.max(...rows.map(r => r.load))} ms`);
fs.writeFileSync(`${out}/pages${again ? '-again' : ''}.json`, JSON.stringify(rows, null, 1));
ws.close();
process.exit(bad ? 1 : 0);
