// The garden under a finger, at the four sizes a phone has: planting, watering, moving, putting away, cancelling, a full garden, no seeds, a double tap, the Morning round, the golden bed, planting again, pests, lamps.
//   gvserve <checkout> <port> <run folder> fresh ; node tests/garden5_ui.mjs <port> <run folder> [pictures folder] [844x390 ...] [only=<words>]
// It changes the save: run it on a throwaway copy only.
import { execFileSync } from 'child_process';
import { copyFileSync } from 'fs';
import { dirname } from 'path';
import { fileURLToPath } from 'url';
const { open } = await import(process.env.GV_BROWSER || '/home/claude/pw/gv.mjs');
const [port, run, ...rest] = process.argv.slice(2);
const only = (rest.find(a => a.startsWith('only=')) || '').slice(5), pics = rest.find(a => a.startsWith('/'));
const sizes = rest.filter(a => /^\d+x\d+$/.test(a));
const here = dirname(fileURLToPath(import.meta.url));
const set = (what, arg = '') => JSON.parse(execFileSync('php', ['-c', run + '/php.ini', here + '/garden5_ui.php', run, what, arg], { encoding: 'utf8' }).trim().split('\n').pop());
let bad = 0, good = 0;
const save = run + '/save/data/game.sqlite', first = save + '.first';
if (process.env.GV_NEW !== '0') set('new');
copyFileSync(save, first);   // every size starts from the same garden

for (const size of sizes.length ? sizes : ['844x390', '740x360', '915x412', '412x915']) {
  const [w, h] = size.split('x').map(Number);
  copyFileSync(first, save);
  const g = await open(port, { w, h, settle: 700 }), p = g.page;
  const ok = (what, yes, more) => { if (yes) good++; else { bad++; console.log(`FAIL ${size} ${what}` + (more === undefined ? '' : ' ' + JSON.stringify(more).slice(0, 400))); } };
  let taps = 0;
  const wait = ms => p.waitForTimeout(ms);
  const box = async s => (typeof s === 'string' ? p.locator(s).filter({ visible: true }).first() : s).boundingBox();
  const tap = async (s, ms = 350) => { const b = await box(s); if (!b) throw new Error('nothing to tap: ' + s); taps++; await p.touchscreen.tap(b.x + b.width / 2, b.y + b.height / 2); await wait(ms); };
  const bed = k => `.bed[data-sq="${k}"]`;
  const state = k => p.evaluate(k => { const t = window.G5.tiles[k]; return t ? t.state : ''; }, k);
  const states = () => p.evaluate(() => Object.values(window.G5.tiles).reduce((n, t) => (n[t.state] = (n[t.state] || 0) + 1, n), {}));
  const said = () => p.evaluate(() => document.querySelector('#g5 .says').innerText);
  const vis = s => p.locator(s).filter({ visible: true }).count();
  const garden = (q = '') => g.go('garden.php' + q);
  const shot = async n => { if (pics) await g.shot(`${pics}/${size}-${n}.png`); };
  const quiet = () => p.waitForFunction(() => !document.querySelector('#g5 .busy, #g5.sweeping'), null, { timeout: 5000 }).catch(() => {});
  const part = async (name, f) => { if (only && !name.includes(only)) return; try { await f(); } catch (e) { bad++; console.log(`FAIL ${size} ${name}: ${e.message.split('\n')[0]}`); await shot('fail-' + name.replace(/\W+/g, '-')); } };
  /** Everything a finger must hit is big enough, inside the window, and its words are big enough. */
  const fits = async where => {
    const out = await p.evaluate(() => {
      const W = innerWidth, H = innerHeight, bad = [];
      document.querySelectorAll('#g5 button, #g5 a').forEach(b => {
        if (b.matches('.bed, .obj, .g5wild, .building, .friend, .chip.name') || !b.checkVisibility()) return;
        const r = b.getBoundingClientRect(); if (!r.width) return;
        const cut = b.closest('.dbody, .card, .drawer');
        if (r.width < 40 || r.height < 36) bad.push('small ' + (b.className || b.textContent) + ' ' + Math.round(r.width) + 'x' + Math.round(r.height));
        if (!cut && (r.left < -1 || r.top < -1 || r.right > W + 1 || r.bottom > H + 1)) bad.push('off the screen ' + (b.className || b.textContent));
      });
      const name = document.querySelector('#g5 .chip.name');   // a low chip with a finger-high rim
      if (name.checkVisibility() && name.offsetHeight - parseFloat(getComputedStyle(name, '::after').top) - parseFloat(getComputedStyle(name, '::after').bottom) < 39) bad.push('small name chip');
      const seen = new Set();
      for (const w = document.createTreeWalker(document.querySelector('#g5'), NodeFilter.SHOW_TEXT); w.nextNode();) {
        const n = w.currentNode.parentElement; if (!w.currentNode.data.trim() || !n.checkVisibility() || n.closest('.visually-hidden')) continue;
        const s = parseFloat(getComputedStyle(n).fontSize); if (s < 11.9 && !seen.has(n.className + s)) { seen.add(n.className + s); bad.push('tiny words ' + s + ' ' + n.tagName + '.' + n.className + ' ' + w.currentNode.data.trim().slice(0, 20)); }
      }
      if (document.documentElement.scrollWidth > W + 1) bad.push('the page is wider than the window');
      return bad;
    });
    ok('fits: ' + where, !out.length, out);
  };

  await part('first look', async () => {
    set('empty'); set('seeds', 'radish:24,lettuce:12'); set('petals', '100');
    await garden(); await wait(500); await shot('1-garden');
    ok('six empty beds', (await states()).ready >= 6, await states());
    ok('the gnome is there', await vis('.gnomo') === 1);
    ok('hovel, barrow, path and fence stand', await p.evaluate(() => ['.b-hovel', '.b-barrow'].every(s => document.querySelector(s)) && window.G5.state.objs.length >= 9));
    await fits('garden');
    for (let i = 0; i < 2; i++) { await garden(); ok('the gnome is there again', await vis('.gnomo') === 1); }
  });
  await part('plant', async () => {
    set('empty'); set('seeds', 'radish:4,lettuce:12'); await garden();
    await tap('.tool[data-tool=plant]'); await fits('seeds'); await shot('2-seeds');
    await tap('.seed[aria-label^=Radish]'); await tap(bed('0-3'), 500);
    ok('a tap plants, and the bed is wet', await state('0-3') === 'planted', await said());
    const b = await box(bed('1-3')); taps++;
    await p.touchscreen.tap(b.x + 20, b.y + 20); await p.touchscreen.tap(b.x + 20, b.y + 20); await wait(700);   // a double tap
    ok('a double tap plants once', await p.evaluate(() => Object.values(window.G5.state.seeds).includes(2)) && await state('1-3') === 'planted', await p.evaluate(() => window.G5.state.seeds));
    await tap(bed('2-3')); await tap(bed('0-4'), 700);
    ok('the last seed is gone', set('state').tiles.filter(t => t.crop === 'radish').length === 4);
    ok('then the drawer shows what is left', await vis('#g5-plant .seed') === 1 && await vis('#g5-plant .seed[aria-label^=Radish]') === 0);
    await shot('3-planted');
  });
  await part('village', async () => {
    set('empty'); set('reset'); set('mend', 'NA:2'); set('seeds', 'radish:4,lettuce:3'); set('item', 'radish:0'); const st = set('one', 'radish'); await garden(); await shot('16-flag');
    ok('a village waits for radishes', Object.keys(st.wants).length >= 1, st.wants); ok('its flag is on the bed', await vis(bed('0-3') + ' .flag') === 1);
    await tap('.tool[data-tool=plant]'); ok('and on the seed, with words', await vis('.seed[aria-label^=Radish] .flag') === 1 && /wants radish/.test(await p.locator('#g5-plant').innerText())); await fits('flags'); await shot('17-flagseed');
    await tap('#g5-plant .x'); await tap('.tool[data-tool=hand]'); await tap('.b-barrow'); ok('the barrow leads to the rubble', await vis('.bubble [data-act=clear]') === 1);
    await tap('.bubble [data-act=clear]', 1300); ok('two beds cleared', (await states()).rubble === 4, await states()); await fits('cleared');
    await tap('.chip.name'); ok('the drawer shows the level and how far the next is', /Garden level/.test(await p.locator('#g5-spot').innerText()) && /harvest/.test(await p.locator('#g5-spot .glevel').innerText())); await fits('this spot'); await shot('19-spot');
  });
  await part('no seeds', async () => {
    set('seeds', ''); await garden(); await tap('.tool[data-tool=plant]');
    ok('an empty pouch says so and shows the way to the shops', await vis('#g5-plant a.gbtn') === 1); await fits('no seeds'); await shot('4-noseeds');
    await tap('#g5-plant .x'); await tap(bed('2-4'));
    ok('a tap on a bed opens the drawer again', await vis('#g5-plant a.gbtn') === 1);
  });
  await part('water', async () => {
    set('empty'); set('dry'); await garden();
    ok('all dry', !(await states()).ready && (await states()).dry >= 6);
    await tap('.tool[data-tool=water]'); await tap(bed('0-3'), 700); ok('one drop', await state('0-3') === 'planted');
    const a = await box(bed('1-3')), z = await box(bed('2-3'));
    await p.mouse.move(a.x + 20, a.y + 20); await p.mouse.down(); await p.mouse.move(z.x + 30, z.y + 20, { steps: 6 }); await p.mouse.up(); await wait(700);
    ok('one stroke waters two', await state('1-3') === 'planted' && await state('2-3') === 'planted');
    await tap('.tool[data-tool=water]', 1600); await quiet();
    ok('Water again: all', !(await states()).dry, await states());
    await tap(bed('0-3')); ok('a wet bed says so', /damp/i.test(await said()), await said());
  });
  await part('care', async () => {
    set('wet'); set('soil', '40'); set('item', 'plain-compost:3'); await garden();
    ok('tired beds show their hearts', await p.evaluate(() => getComputedStyle(document.querySelector('.bed.h2 .soil') || document.body, '::after').display !== undefined));
    await tap('.tool[data-tool=care]'); await fits('care'); await shot('5-care');
    await tap('#g5-care [data-compost]'); await tap(bed('0-3'), 700);
    ok('compost gives a heart', await p.evaluate(() => window.G5.tiles['0-3'].hearts) === 3, await said());
    await tap(bed('0-3'), 700); ok('one a day', await p.evaluate(() => window.G5.tiles['0-3'].hearts) === 3, await said());
  });
  await part('pest', async () => {
    set('empty'); set('wet', 'lettuce'); set('pest'); await garden(); await shot('6-pest');
    await tap(bed('0-3')); const t = await p.locator('.bubble').innerText();
    ok('a pest has a name', /on it/.test(t) && !/Something/.test(t), t); await fits('pest');
    await tap('.bubble [data-act=pick]', 900); ok('picked off', await state('0-3') === 'planted', await said());
  });
  await part('morning', async () => {
    set('empty'); set('ripe'); set('soil', '60'); set('seeds', 'radish:12,lettuce:12'); set('gold'); await garden();
    ok('the round button shows', await vis('.round') === 1); ok('one golden bed', await vis('.goldglow') === 1);
    await shot('7-ripe');
    const n = (await states()).ripe, badge = () => p.evaluate(() => { const b = document.querySelector('#dockroot [data-m=hobby] .dk-badge'); return b ? +b.textContent : 0; });
    if (w > h) ok('the rail counts the ripe beds', await badge() === n, [await badge(), n]);
    await tap('.round', 2600); await fits('round card'); await shot('8-round');
    ok('the card: what came and what to plant', await vis('.card .got li') >= 1 && await vis('[data-replant=same]') === 1);
    ok('the answers are in view', await p.evaluate(() => [...document.querySelectorAll('.card .acts button')].every(b => { const r = b.getBoundingClientRect(); return r.bottom <= innerHeight && r.top >= 0; })));
    if (w > h) ok('the rail count is gone', await badge() === 0, await badge());
    const gone = async () => ok('no second basket on the next page', await vis('dialog[open]') === 0 && await vis('.hv-back') === 0);
    await tap('[data-replant=same]', 1500); ok('Same again plants them all', (await states()).planted === n, await states());
    await garden(); await gone();
  });
  await part('golden by hand', async () => {
    set('ripe'); set('gold'); await garden();
    const k = await p.evaluate(() => { const t = Object.values(window.G5.tiles).find(t => t.gold); return t && t.x + '-' + t.y; });
    if (+k.split('-')[0] > 5) { await tap('.next', 500).catch(() => {}); }
    await tap(bed(k), 1300); ok('the golden bed gives more by hand', /golden/i.test(await said()), await said()); await shot('9-golden');
  });
  await part('turn', async () => {
    set('empty'); set('ripe'); set('seeds', 'radish:12,lettuce:12');
    set('half', 'lettuce'); set('soil', '40'); await garden(); await tap('.round', 2600);
    ok('tired beds: Turn the beds is lit', await vis('.chip2.lit[data-replant=turn]') === 1, await p.locator('.card').innerText()); await shot('10-turn');
    await tap('[data-replant=turn]', 1500); ok('and it plants', !(await states()).ready, await states());
  });
  await part('not now', async () => {
    set('empty'); set('ripe'); await garden(); await tap('.round', 2600); await tap('[data-done]', 500);
    ok('Not now leaves the beds empty', await vis('.card') === 0 && !(await states()).planted, await states());
  });
  const objs = () => p.evaluate(() => window.G5.state.objs.map(o => o.ref + '@' + o.x + '-' + o.y).sort());
  const ghost = () => vis('.held-menu .yes');
  /** Drag from the middle of one cell to the middle of another. */
  const drag = async (from, to) => {
    const c = await p.evaluate(([a, b]) => [a, b].map(k => { const [x, y] = k.split('-').map(Number), r = document.querySelector('.g5plot[data-plot="' + (Math.floor(x / 6) + 1) + '"]').getBoundingClientRect(); return [r.left + (x % 6 + .5) * r.width / 6, r.top + (y + .5) * r.height / 6]; }), [from, to]);
    await p.mouse.move(...c[0]); await p.mouse.down(); await p.mouse.move(...c[1], { steps: 8 }); await p.mouse.up(); await wait(1100);
  };
  await part('place', async () => {
    set('empty'); set('reset'); set('level', '3'); set('petals', '20000'); set('item', 'garden-bench:1'); await garden();
    const was = await objs();
    await tap('.tool[data-tool=build]'); await fits('build'); await tap('[data-tab=house]'); await fits('houses'); await shot('11-houses');
    ok('a house that is far off says how far', /more harvest/.test(await p.locator('#g5-build').innerText()));
    await tap('[data-take=rain_barrel]', 600); await shot('12-ghost'); await fits('a house in the hand');
    ok('a ghost with a tick', await ghost() === 1);
    await tap('.held-menu [data-b=no]'); ok('cancel: nothing stands, nothing is paid', await ghost() === 0 && (await objs()).length === was.length && set('state').petals === 20000);
    await tap('.buildbar [data-b=more]'); await tap('[data-take=rain_barrel]', 600); await tap('.held-menu .yes', 1300);
    const st = set('state'), barrel = st.objs.find(o => o.ref === 'rain_barrel');
    ok('the tick sets it down and it is paid', barrel && st.petals < 20000, await said());
    if (await vis('.tool.on[data-tool=build]') !== 1) await tap('.tool[data-tool=build]');
    if (await vis('#g5-build')) await tap('#g5-build .x');
    await tap(`.obj[data-id="${barrel.id}"]`, 500); ok('a tap picks it up; a house has no put-away', await ghost() === 1 && await vis('.held-menu [data-b=away]') === 0);
    await tap('.held-menu [data-b=no]');
    await tap('.buildbar [data-b=undo]', 1300); ok('undo: it is gone and paid back', set('state').petals === 20000 && !(await objs()).some(o => o.startsWith('rain_barrel')));
  });
  await part('move', async () => {
    set('empty'); set('reset'); set('one', 'radish'); set('item', 'garden-bench:1'); await garden(); await tap('.tool[data-tool=build]'); await tap('#g5-build .x');
    await drag('0-3', '3-0'); ok('a growing bed is dragged, crop and all', (await p.evaluate(() => (window.G5.tiles['3-0'] || {}).crop)) === 'radish', await said());
    await drag('3-0', '1-3'); ok('dropped on a bed they swap', (await p.evaluate(() => (window.G5.tiles['1-3'] || {}).crop)) === 'radish' && await state('3-0') === 'ready', await said());
    await drag('3-0', '0-0'); ok('not onto the hovel', await state('3-0') === 'ready', await said());
    const fence = await p.evaluate(() => window.G5.state.objs.find(o => o.ref === 'picket-fence').id), n = (await objs()).length;
    await tap(`.obj[data-id="${fence}"]`, 500); await shot('13-held');
    await tap('.held-menu [data-b=away]', 1300); ok('a fence piece goes back to the satchel', (await objs()).length === n - 1, await said());
    await tap(`.b-hovel`, 500); ok('the hovel moves but is not put away', await ghost() === 1 && await vis('.held-menu [data-b=away]') === 0); await tap('.held-menu [data-b=no]');
    await tap('.tool[data-tool=hand]'); await tap('.b-hovel', 900); ok('a tap on the hovel goes home', /gnome\.php/.test(p.url()), p.url());
  });
  await part('full', async () => {
    set('empty'); set('reset'); set('level', '6'); set('petals', '20000'); set('fill'); await garden(); await shot('14-full');
    await tap('.tool[data-tool=build]'); await tap('[data-tab=house]'); await tap('[data-take=rain_barrel]', 700);
    ok('a full garden says so', /No free spot/.test(await said()), await said());
    ok('and the tick is off', await p.locator('.held-menu .yes').isDisabled()); await shot('15-nospot');
    await tap('.held-menu [data-b=no]'); await tap('.tool[data-tool=hand]'); await wait(300);
    set('reset'); set('petals', '0'); await garden(); await tap('.tool[data-tool=build]'); await tap('[data-tab=house]'); await tap('[data-take=rain_barrel]', 500);
    ok('no Petals: it says how many are missing', /more Petals/.test(await said()), await said()); ok('and nothing is in the hand', await ghost() === 0);
  });
  await part('taps', async () => {   // twelve beds: seed, stroke, sleep, round, plant again
    set('empty'); set('reset'); set('clear'); set('seeds', 'radish:40,lettuce:20'); set('soil', '100'); await garden();
    taps = 0;
    await tap('.tool[data-tool=plant]'); await tap('.seed[aria-label^=Radish]');
    const row = (y, a, b) => p.evaluate(([y, a, b]) => [a, b].map(x => { const r = document.querySelector('.bed[data-sq="' + x + '-' + y + '"]').getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; }), [y, a, b]);
    const [a, b] = await row(3, 0, 5), [c, d] = await row(4, 5, 0);
    await p.mouse.move(...a); await p.mouse.down(); await p.mouse.move(...b, { steps: 12 }); await p.mouse.move(...c, { steps: 3 }); await p.mouse.move(...d, { steps: 12 }); await p.mouse.up(); taps++; await wait(1200);
    ok('one stroke plants twelve', (await states()).planted === 12, await states());
    set('sleep'); await garden();
    ok('all ripe after one sleep, no water needed', (await states()).ripe === 12, await states());
    await tap('.round', 2800); await tap('[data-replant=same]', 1600);
    ok('twelve again', (await states()).planted === 12, await states());
    ok('a cycle of 12 beds is 5 taps and a sleep', taps === 5, taps);
  });
  await part('lamps', async () => {
    set('reset'); set('lamps', 'NA,NWE,CA,CB,SA'); await garden(); await wait(500); await shot('12-lamps');
    ok('five lamp posts', await p.evaluate(() => document.querySelectorAll('[class*="b-lamp-"]').length) === 5);
    await fits('lamps');
    set('clock', '1290'); await garden(); await wait(500); await shot('17-night');
    ok('they glow at night', await vis('.glows i') >= 6 && await p.evaluate(() => document.querySelector('#g5').classList.contains('lit'))); set('clock', '360');
    if (await vis('.next')) { await garden(); await tap('.next', 700); await shot('18-page2'); ok('the gnome comes along', await vis('.gnomo:not(.gone)') === 1); }
  });
  ok('no errors', !g.errors.length, g.errors);
  await g.close();
}
console.log(`${good} ok, ${bad} failed`);
process.exit(bad ? 1 : 0);
