// 2.9.90 art wiring (claude/art-wiring-contract.md) in a real Chromium at 915 x 412 and 1280 x 800.
//   node tests/art_wiring.js BASE GAMEDIR [SHOTDIR]   (tests/art_wiring.sh arranges the game first)
// For each viewport: with no art files every host keeps its emoji / shape / reused picture and no request under assets/img fails (no 404); then
// tiny placeholder PNGs are dropped at the contract's paths and every group shows its picture (loaded, a real box, srcset where a 2x exists);
// then they are removed again. Hosts: act effects (actfx.js manifest, sprites, stamp, milestone banner keepsake), town banner pieces, delve tiles,
// prowler token + track, mood chips, the 15 dvl-* items (item_icon), Wren's desk + the 2x header flag, and the perk looks on six hosts
// (yard, hovel room, avatar, Today header, tile-walk map, stop scene) plus a reuse fallback.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra).slice(0, 400) : '')); fails++; } };
const helper = (...a) => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'art_wiring.php'), game, ...a]).toString().trim();
const ART = /\/assets\/img\/(actfx|delve|items|perks)\/|\/ico\/ico-(olive-badge|spider-web|never-done|tea-price|reed-sprig|guinea-fowl|night-flower|sundial|songline-dot)|here-stop-dress-desk|-2x\.png/;

async function login(b, w, h, touch) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
  const p = await c.newPage(); const errs = [], bad = [], seen = {};
  p.on('pageerror', e => errs.push(String(e)));
  p.on('response', r => { const u = r.url(); if (u.includes('/assets/img/')) { seen[u.replace(/^https?:\/\/[^/]+/, '')] = r.status(); if (r.status() >= 400) bad.push(r.status() + ' ' + u); } });
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs, bad, seen };
}
const go = async (p, u) => { await p.goto(base + u, { waitUntil: 'networkidle' }); await p.waitForTimeout(150); };
// every <img> / svg <image> under sel that points at art: [{tag, src, ok (loaded with a size), w, h, srcset}]
const arts = (p, sel) => p.evaluate(([sel, re]) => {
  const rx = new RegExp(re), root = document.querySelector(sel) || document.body;
  return [...root.querySelectorAll('img, image')].map(el => {
    const src = el.tagName === 'IMG' ? (el.currentSrc || el.getAttribute('src') || '') : (el.getAttribute('href') || '');
    const r = el.getBoundingClientRect();
    return { tag: el.tagName, src: src.replace(/^https?:\/\/[^/]+/, ''), ok: el.tagName === 'IMG' ? el.complete && el.naturalWidth > 0 : true, w: Math.round(r.width), h: Math.round(r.height), srcset: el.getAttribute('srcset') || '', style: el.hasAttribute('style') };
  }).filter(a => rx.test(a.src));
}, [sel, ART.source]);
const text = (p, sel) => p.evaluate(s => (document.querySelector(s) || {}).textContent || '', sel);
// an <image> counts as shown when its URL was fetched with 200 and it has a box
const shown = (a, seen) => a.ok && a.w > 0 && a.h > 0 && (a.tag === 'IMG' || seen[a.src] === 200);

(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const uid = helper('uid');
  for (const [w, h, touch] of [[915, 412, true], [1280, 800, false]]) {
    const tag = `[${w}x${h}]`;
    // ---------------------------------------------------------------- no art: the fallbacks, and no request for a missing file
    helper('clean'); const ready = helper('arrange'); ck(`${tag} arranged (${ready})`, /^ready [a-z]+$/.test(ready), ready);
    const area = ready.split(' ')[1];
    helper('render');
    let { c, p, errs, bad, seen } = await login(b, w, h, touch);
    await go(p, '/__artprobe.html');
    for (const [s, emo] of [['#aw-delve-grotto', '🍄'], ['#aw-delve-mine', '🛤️'], ['#aw-delve-roamer', '🐾']]) {
      ck(`${tag} no art: ${s} keeps its emoji, no drawn tile`, (await text(p, s)).includes(emo) && (await arts(p, s)).length === 0, await arts(p, s));
    }
    ck(`${tag} no art: the 15 dvl items show their emoji`, await p.evaluate(() => [...document.querySelectorAll('#aw-items li')].filter(li => !li.querySelector('img') && li.textContent.trim() !== '').length) === 15);
    ck(`${tag} no art: the banner keeps 🛒 and its CSS strips`, (await text(p, '#aw-banner')).includes('🛒') && await p.evaluate(() => !document.querySelector('.rb-art-scaffold, .rb-art-bunting, .rb-keep, .rb-artico')));
    ck(`${tag} no art: no desk, the 1x header flag (no srcset)`, (await arts(p, '#aw-stop')).length === 0 && await p.evaluate(() => { const f = document.querySelector('#aw-stop img.sart-hflag-img'); return !!f && !f.hasAttribute('srcset'); }));
    ck(`${tag} no art: no map hornbill, no star tile floor`, (await arts(p, '#aw-perk-map')).length === 0 && (await arts(p, '#aw-perk-stop')).length === 0);
    ck(`${tag} no art: the 9 info icons keep their glyph`, (await arts(p, '#aw-ico')).length === 0 && await p.evaluate(() => document.querySelectorAll('#aw-ico li').length === 9));
    ck(`${tag} no art: actfx.js has no manifest`, await p.evaluate(() => !document.querySelector('script[data-afx-art]')));
    await p.evaluate(() => window.gvActFx({ k: 'mend_board', r: 'win', i: '🔨', latch: 'repairs', ms: 100, crate: 0, a: 'na' }, document.querySelector('main')));
    await p.waitForTimeout(700);
    ck(`${tag} no art: the effect plays emoji, the stamp word and the banner text`, await p.evaluate(() => !document.querySelector('.afx img, .afx-ban img') && (document.querySelector('.afx') || {}).textContent.includes('🔨')
      && (document.querySelector('.afx-word') || {}).textContent === 'Mended' && /Rebuilt/.test((document.querySelector('.afx-ban') || {}).textContent || '')));
    await go(p, '/garden.php');
    ck(`${tag} no art, yard: hammock not drawn (A: nothing until drawn)`, await p.evaluate(() => !document.querySelector('[data-mkl="hammock_between_two_limes"]')));
    await go(p, '/hovel.php');
    const room0 = await p.evaluate(() => [...document.querySelectorAll('[data-mkl] image')].map(i => i.getAttribute('href')));
    ck(`${tag} no art, hovel room: woven basket uses the reused ico-basket.png, no snow leopard`, room0.some(s => s.includes('ico/ico-basket.png')) && await p.evaluate(() => !document.querySelector('[data-mkl="whittled_snow_leopard"]')), room0);
    await go(p, '/profile.php?id=' + uid);
    ck(`${tag} no art, avatar: no flower layer`, await p.evaluate(() => !document.querySelector('[data-mkl="flower_behind_the_ear"]')));
    await go(p, '/gnome.php?tab=today');
    ck(`${tag} no art, Today header: no cedar sprig`, await p.evaluate(() => !document.querySelector('.mkl-k-hush_under_the_cedars')));
    await go(p, '/here.php');
    ck(`${tag} no art, the real page: actfx.js loaded with no manifest`, await p.evaluate(() => !!document.querySelector('script[src*="assets/actfx.js"]') && !document.querySelector('script[data-afx-art]')));
    ck(`${tag} no art: no request under assets/img failed (no 404)`, bad.length === 0, bad);
    ck(`${tag} no art: no page errors`, errs.length === 0, errs);
    await c.close();

    // ---------------------------------------------------------------- art dropped: every group shows it
    helper('drop'); helper('render');
    ({ c, p, errs, bad, seen } = await login(b, w, h, touch));
    await go(p, '/__artprobe.html');
    const want = {
      '#aw-delve-grotto': ['delve/glowcap', 'delve/mood-grotto'], '#aw-delve-mine': ['delve/rail-h', 'delve/mood-mine'],
      '#aw-delve-roamer': ['delve/prowler-mangrove-root-maze', 'delve/prowler-track', 'delve/mood-roamer'],
      '#aw-banner': ['actfx/banner-cart', 'actfx/keep-' + area], '#aw-stop': ['here-stop-dress-desk-coast_driftwood'],
      '#aw-perk-map': ['perks/hornbill_overhead'], '#aw-perk-stop': ['perks/star_tile_floor-aw-spring'],
    };
    for (const [s, names] of Object.entries(want)) {
      const a = await arts(p, s);
      const miss = names.filter(n => !a.some(x => x.src.includes(n) && shown(x, seen)));
      ck(`${tag} art: ${s} shows ${names.join(', ')}`, miss.length === 0, { miss, a: a.map(x => [x.src.slice(-50), x.w, x.h, x.ok, seen[x.src]]) });
      ck(`${tag} art: ${s} no style attribute on a picture`, !a.some(x => x.style));
    }
    ck(`${tag} art: the mood chip and the banner cart carry a 2x srcset`, (await arts(p, '#aw-delve-grotto')).some(x => x.srcset.includes('mood-grotto-2x.png')) && (await arts(p, '#aw-banner')).some(x => x.srcset.includes('banner-cart-2x.png')));
    ck(`${tag} art: the header flag carries the 2x banner`, await p.evaluate(() => (document.querySelector('#aw-stop img.sart-hflag-img') || { getAttribute: () => '' }).getAttribute('srcset').includes('coast_driftwood-2x.png')));
    await p.evaluate(() => document.querySelector('#aw-items').scrollIntoView()); await p.waitForTimeout(400);   // item pictures are loading="lazy"
    const items = await p.evaluate(() => [...document.querySelectorAll('#aw-items li')].map(li => { const i = li.querySelector('img'); return [li.dataset.slug, !!i && i.complete && i.naturalWidth > 0 && (i.getAttribute('src') || '').includes('items/' + li.dataset.slug + '.png')]; }));
    const ico = await arts(p, '#aw-ico');
    ck(`${tag} art: the 9 info icons (ico/ico-<name>.png) show, with 2x`, ico.length === 9 && ico.every(x => shown(x, seen) && x.srcset.includes('-2x.png')), ico);
    ck(`${tag} art: all 15 dvl items show their picture`, items.length === 15 && items.every(x => x[1]), items.filter(x => !x[1]));
    const strips = await p.evaluate(() => [...document.querySelectorAll('.rb-art-scaffold, .rb-art-bunting')].map(e => getComputedStyle(e).backgroundImage));
    ck(`${tag} art: the scaffold and bunting strips tile the drawn piece`, strips.length === 2 && strips.every(s => /banner-(scaffold|bunting)/.test(s)), strips);
    ck(`${tag} art: actfx.js has the manifest`, await p.evaluate(() => { try { return Object.keys(JSON.parse(document.querySelector('script[data-afx-art]').getAttribute('data-afx-art'))).length >= 26; } catch (e) { return false; } }));
    await p.evaluate(() => window.gvActFx({ k: 'mend_board', r: 'win', i: '🔨', latch: 'repairs', ms: 100, crate: 0, a: 'na' }, document.querySelector('main')));
    await p.waitForTimeout(450);
    const fx1 = await p.evaluate(() => ({ hammer: [...document.querySelectorAll('.afx img')].some(i => /actfx\/hammer\.png/.test(i.getAttribute('src')) && i.complete && i.naturalWidth > 0),
      styled: [...document.querySelectorAll('.afx *, .afx-ban *')].filter(e => e.hasAttribute('style')).length, emoji: /🔨/.test((document.querySelector('.afx') || {}).textContent || '') }));
    ck(`${tag} art: the hammer sprite swings instead of 🔨, no style attribute`, fx1.hammer && !fx1.emoji && fx1.styled === 0, fx1);
    await p.waitForTimeout(500);
    const fx2 = await p.evaluate(() => ({ stamp: !!document.querySelector('.afx-wordart img[src*="stamp-mended"]'), keep: !!document.querySelector('.afx-ban img[src*="actfx/keep-na"]'), ban: (document.querySelector('.afx-ban') || {}).textContent || '' }));
    ck(`${tag} art: the Mended stamp sprite and the keepsake in the Rebuilt banner`, fx2.stamp && fx2.keep && /Rebuilt/.test(fx2.ban), fx2);
    if (shots) await p.screenshot({ path: path.join(shots, `art-${w}-fx.png`) });
    await p.waitForTimeout(1500);
    await p.evaluate(() => window.gvActFx({ k: 'gossip', r: 'win', i: '💬' }, document.querySelector('main')));
    await p.waitForTimeout(400);
    ck(`${tag} art: gossip rings the bell sprite`, await p.evaluate(() => !!document.querySelector('.afx img[src*="actfx/bell"]')));
    if (shots) { await p.evaluate(() => window.scrollTo(0, 0)); await p.screenshot({ path: path.join(shots, `art-${w}-probe.png`), fullPage: true }); }
    // perk looks on the real pages
    await go(p, '/garden.php');
    let a = await arts(p, '[data-mkl="hammock_between_two_limes"]');
    ck(`${tag} art, yard: the hammock PNG shows`, a.some(x => x.src.includes('perks/hammock_between_two_limes.png') && shown(x, seen)), a);
    await go(p, '/hovel.php');
    a = await arts(p, 'body');
    ck(`${tag} art, hovel room: the snow leopard and the woven basket (perks PNG over the reuse picture)`, a.some(x => x.src.includes('perks/whittled_snow_leopard.png') && shown(x, seen)) && a.some(x => x.src.includes('perks/woven_basket_lid.png') && shown(x, seen)), a);
    await go(p, '/profile.php?id=' + uid);
    a = await arts(p, 'body');
    ck(`${tag} art, avatar: the flower layer`, a.some(x => x.src.includes('perks/flower_behind_the_ear.png') && shown(x, seen)), a);
    await go(p, '/gnome.php?tab=today');
    a = await arts(p, 'body');
    ck(`${tag} art, Today header: the cedar sprig`, a.some(x => x.src.includes('perks/hush_under_the_cedars.png') && shown(x, seen)), a);
    await go(p, '/here.php');
    ck(`${tag} art, the real page: actfx.js carries the manifest`, await p.evaluate(() => !!document.querySelector('script[src*="assets/actfx.js"][data-afx-art]')));
    ck(`${tag} art: no request under assets/img failed`, bad.length === 0, bad);
    ck(`${tag} art: no page errors`, errs.length === 0, errs);
    await c.close();
    helper('clean');
  }
  await b.close();
  console.log(fails ? `art_wiring: ${fails} FAILED` : 'art_wiring: done');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); helper('clean'); process.exit(1); });
