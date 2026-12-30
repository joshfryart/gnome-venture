// Off the path and on the road under a finger: Gather, Journal and the other boxes must open on top of the map, every card in them must be there for a finger, and they must shut again.
//   gvserve <checkout> <port> <run folder> fresh ; node tests/offpath5_ui.mjs <port> <run folder> [pictures folder] [868x405 ...]
// It changes the save: run it on a throwaway copy only.  (Josh, build 8: Gather off the path opened under the map.)
import { execFileSync } from 'child_process';
import { copyFileSync } from 'fs';
import { dirname } from 'path';
import { fileURLToPath } from 'url';
const { open } = await import(process.env.GV_BROWSER || '/home/claude/pw/gv.mjs');
const [port, run, ...rest] = process.argv.slice(2), pics = rest.find(a => a.startsWith('/')), sizes = rest.filter(a => /^\d+x\d+$/.test(a));
const here = dirname(fileURLToPath(import.meta.url)), save = run + '/save/data/game.sqlite', first = save + '.first';
const set = (what, arg = '') => execFileSync('php', ['-c', run + '/php.ini', here + '/garden5_ui.php', run, what, arg], { encoding: 'utf8' });
let good = 0, bad = 0;
if (process.env.GV_NEW !== '0') { set('new'); set('item', 'foraging-knife:1'); }
copyFileSync(save, first);
for (const size of sizes.length ? sizes : ['868x405', '740x360', '412x915']) {
  const [w, h] = size.split('x').map(Number);
  copyFileSync(first, save);
  const g = await open(port, { w, h, settle: 450 }), p = g.page, wait = ms => p.waitForTimeout(ms);
  const ok = (what, yes, more) => { if (yes) good++; else { bad++; console.log(`FAIL ${size} ${what}` + (more === undefined ? '' : ' ' + JSON.stringify(more).slice(0, 300))); } };
  const shot = async n => { if (pics) await g.shot(`${pics}/${size}-${n}.png`); };
  const see = s => p.locator(s).filter({ visible: true }).first();
  const tap = async (s, ms = 700) => { const l = see(s); if (!await l.count()) return false; await l.scrollIntoViewIfNeeded(); const b = await l.boundingBox(); await p.touchscreen.tap(b.x + b.width / 2, b.y + b.height / 2); await wait(ms); return true; };
  const post = async (act, more = {}) => { await p.evaluate(([act, more]) => { const f = document.createElement('form'); f.method = 'post'; f.action = 'adventure.php'; f.append(document.querySelector('[name="csrf"], [name="_csrf"], [name="csrf_token"]').cloneNode()); for (const [k, v] of Object.entries({ do: act, ...more })) { const i = document.createElement('input'); i.name = k; i.value = v; f.append(i); } document.body.append(f); f.submit(); }, [act, more]); await wait(1200); };
  /** The open box: is it a real pop-up, and is each thing to press in it what a finger would hit? */
  const boxed = async (what, id) => {
    const r = await p.evaluate(id => {
      const d = document.getElementById(id); if (!d || !d.open) return { shut: 1 };
      const under = [];
      d.querySelectorAll('button, a.btn, a.pickx, summary').forEach(b => {
        if (!b.checkVisibility()) return; b.scrollIntoView({ block: 'nearest' });
        const r = b.getBoundingClientRect(), on = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
        if (!on || !b.contains(on)) under.push((b.className || b.textContent) + ' < ' + (on ? on.className || on.tagName : 'off the screen'));
      });
      return { modal: d.matches(':modal'), n: d.querySelectorAll('button, a').length, under };
    }, id);
    ok(what + ' opens on top of everything', r.modal === true, r); ok(what + ': a finger reaches every button', r.under && !r.under.length, r.under); await shot(what.replace(/\W+/g, '-'));
  };
  const shut = async (what, id) => { await tap(`#${id} .pickx`); ok(what + ' shuts with its X', await p.evaluate(id => !document.getElementById(id)?.open, id)); };
  /** Something met them on the way (a creature, a choice): it is gone, and the map is back. */
  const clear = async sel => { for (let i = 0; i < 6 && !await see(sel).count(); i++) { set('calm'); await g.go('adventure.php'); } return !!await see(sel).count(); };
  try {
    await g.go('here.php'); await post('explore'); await clear('.ws-rail');
    ok('off the path is there', await see('.ws-rail').count() > 0, p.url());
    for (let i = 0; i < 6 && !await see('.ws-b.gather[data-pop]').count(); i++) { await post('deeper'); await clear('.ws-rail'); }
    ok('a step out, Gather can be pressed', await see('.ws-b.gather[data-pop]').count() > 0);
    await shot('map');
    await tap('.ws-b.gather'); await boxed('Gather off the path', 'hubpop-wgather'); await shut('Gather off the path', 'hubpop-wgather');
    await tap('.ws-b.more'); await boxed('Journal', 'hubpop-wmore'); await shut('Journal', 'hubpop-wmore');
    await g.go('adventure.php?g=1'); await boxed('Gather by its address', 'hubpop-wgather');
    const uses = () => p.evaluate(() => (document.querySelector('#hubpop-wgather [value="knife"], #hubpop-wgather .gcard[type="submit"]')?.innerText.match(/(\d+) uses/) || [])[1]);
    const u0 = await uses(); ok('there is a card to press', await see('#hubpop-wgather .gcard[type="submit"]').count() > 0);
    await tap('#hubpop-wgather .gcard[type="submit"]', 2200); await shot('after');
    const again = await p.evaluate(() => document.getElementById('hubpop-wgather')?.open), asked = !await see('.ws-rail').count() && !again;
    if (again) await boxed('Gather after a gather', 'hubpop-wgather'); else await clear('.ws-rail');
    await g.go('adventure.php?g=1'); const u1 = await uses(); ok('the tap on the card gathered (one use less)', asked || +u1 === +u0 - 1, [u0, u1]);
    // the road
    await clear('.ws-rail'); await post('return'); await g.go('here.php?o=routes');
    const dest = await p.evaluate(() => [...document.querySelectorAll('form')].filter(f => f.querySelector('[name="do"][value="start"]')).map(f => Object.fromEntries(new FormData(f)))[0]);
    ok('a road to walk', !!dest); if (!dest) throw new Error('no road from here');
    await post('start', { ...(dest.route_id ? { route_id: dest.route_id } : {}), ...(dest.dest ? { dest: dest.dest } : {}) }); await clear('.tr5-acts');
    const free = p.locator('.tr5-side button').filter({ hasText: 'Take the old road' }); if (await free.count()) { await free.first().click(); await wait(1000); await g.go('adventure.php'); await clear('.tr5-acts'); }
    await shot('road');
    const pops = await p.$$eval('.tr5-acts [data-pop]', l => l.filter(e => e.checkVisibility()).map(e => e.dataset.pop));
    for (const id of pops) { await tap(`.tr5-acts [data-pop="${id}"]`); await boxed('Road ' + id, id); await shut('Road ' + id, id); }
    for (const [q, id] of [['g', 'hubpop-tgather'], ['w', 'hubpop-twander'], ['sg', 'hubpop-tsights']]) { await g.go('adventure.php?' + q + '=1'); if (await p.locator('#' + id).count()) await boxed('Road by its address ' + id, id); }
    console.log(`     ${size}: ${pops.length} boxes on the road (${pops.join(', ')})`);
  } catch (e) { bad++; console.log(`FAIL ${size} ${e.message.split('\n')[0]}`); await shot('fail'); }
  ok('no page or script errors', !g.errors.length, g.errors); await g.close();
}
console.log(`${bad ? 'FAIL' : 'ok  '} off the path under a finger: ${good} good, ${bad} bad`); process.exit(bad ? 1 : 0);
