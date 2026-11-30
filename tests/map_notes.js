// 2.9.89 Map notes in a real Chromium (world.php?tab=map, Map v2 on, tests/map_notes.php arranges player sprout):
//   the bars strip and the toggle row above the map (Repairs, Larder, Cheer, Done, Off; Off by default, 44 px buttons), the number chips on the map
//   (the active layer's number, the same as the table; none with Off), the choice remembered after a reload and the page fine without storage,
//   a tap on a stop shows its card with every number in words (44 px close), chips never overlap each other, a label or a red gate and are 11 px or more,
//   the Notes fold closed by default with a header row and greyed zero rows; screenshots at 915x412 and 1280x800 (chips drawn with a layer on,
//   the map the same as before with Off), plus 430x900 (portrait).
//   node tests/map_notes.js BASE GAMEDIR   (tests/map_notes.sh sets it up)   SHOTS=dir also keeps the screenshots.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const fs = require('fs');
const [base, game] = process.argv.slice(2);
const SHOTS = process.env.SHOTS || '';
const SIZES = [[915, 412, true], [1280, 800, false], [430, 900, true]];
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const arrange = () => { const o = execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'map_notes.php'), game, 'NA']).toString().trim().split('\n'); return o[o.length - 1].split(' ').map(Number); };

async function login(b, w, h, touch, noStorage) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch && w > h, reducedMotion: 'reduce' });   // no glides: what is measured is where it stays. Portrait: not isMobile (the World page's layout viewport is wider than a phone there, before 2.9.89 too)
  if (noStorage) await c.addInitScript(() => { Object.defineProperty(window, 'localStorage', { get() { throw new Error('blocked'); } }); });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}

function measure() {
  const R = e => { const q = e.getBoundingClientRect(); return { l: q.left, t: q.top, r: q.right, b: q.bottom, w: q.width, h: q.height }; };
  const shown = el => { for (let e = el; e && e.nodeType === 1; e = e.parentNode) { const cs = getComputedStyle(e); if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.05) return false; } return true; };
  const box = document.querySelector('.mv2.on'), vp = R(box.querySelector('.mv2-vp'));
  const inVp = q => q.r > vp.l + 1 && q.l < vp.r - 1 && q.b > vp.t + 1 && q.t < vp.b - 1;
  const notes = {};
  document.querySelectorAll('tr.mvn-row[data-b]').forEach(tr => { notes[tr.dataset.stop] = { b: tr.dataset.b.split(' ').map(Number), f: tr.dataset.f.split(' ').map(Number), name: tr.dataset.name }; });
  const chips = [...document.querySelectorAll('.mvn-chip')].filter(shown).map(g => ({ sid: g.dataset.for, txt: g.querySelector('text').textContent, ...R(g.querySelector('rect')) })).filter(inVp);
  const labels = [];
  box.querySelectorAll('svg.mv2-svg .mv2-lab').forEach(g => { if (!shown(g)) return; const q = R(g.querySelector('rect')); if (inVp(q) && q.w > 1) labels.push({ txt: g.querySelector('text').textContent, ...q }); });
  const gates = [];
  box.querySelectorAll('svg.mv2-svg .mgate').forEach(g => { const s = g.querySelector('g[transform^="scale"]'); if (s && shown(g)) { const q = R(s); if (inVp(q)) gates.push(q); } });
  const tog = [...document.querySelectorAll('.mvn-tog .mvn-lay')].map(bt => ({ k: bt.dataset.layer, on: bt.getAttribute('aria-pressed') === 'true', ...R(bt) }));
  const togRow = document.querySelector('.mvn-tog'), card = document.querySelector('.mvn-card'), ctl = box.querySelector('.mv2-ctl');
  return { vp, notes, chips, labels, gates, tog, togShown: !!togRow && !togRow.hidden && shown(togRow), togAbove: !!togRow && R(togRow).b <= vp.t + 1,
    card: card && !card.hidden ? { txt: card.innerText, ...R(card), x: R(card.querySelector('.mvn-cx')) } : null, ctl: ctl ? R(ctl) : null,
    pressed: (tog.find(t => t.on) || {}).k || '' };
}
async function lay(p, k) {   // press a toggle (a DOM click: the page's own scroll helpers move it under a real pointer; its size is checked separately)
  await p.evaluate(k => { const bt = document.querySelector('.mvn-lay[data-layer="' + k + '"]'); bt.scrollIntoView({ block: 'center' }); bt.click(); }, k);
  await p.waitForTimeout(250);
}
const over = (a, b) => Math.max(0, Math.min(a.r, b.r) - Math.max(a.l, b.l)) * Math.max(0, Math.min(a.b, b.b) - Math.max(a.t, b.t));
const IDX = { repairs: 0, larder: 1, cheer: 2 };
function want(n, layer) { if (layer === 'done') return String(n.f.reduce((a, b) => a + b, 0)); const i = IDX[layer]; return n.f[i] ? '✔' : String(n.b[i]); }
function judgeChips(m, what, layer) {
  ck(what + ': chips on the map', m.chips.length > 0, m.chips.length);
  const wrong = m.chips.filter(c => !m.notes[c.sid] || c.txt !== want(m.notes[c.sid], layer)).map(c => c.sid + ':' + c.txt);
  ck(what + ': each chip shows the ' + layer + ' number of its stop (as in the table)', wrong.length === 0, wrong.slice(0, 4));
  const hits = [];
  for (let i = 0; i < m.chips.length; i++) for (let j = i + 1; j < m.chips.length; j++) if (over(m.chips[i], m.chips[j]) > 2) hits.push(m.chips[i].sid + '/' + m.chips[j].sid);
  for (const c of m.chips) for (const l of m.labels) if (over(c, l) > 2) hits.push(c.sid + ' on label ' + l.txt);
  for (const c of m.chips) for (const g of m.gates) if (over(c, g) > 2) hits.push(c.sid + ' on a gate');
  if (m.card) for (const c of m.chips) if (over(c, m.card) > 2) hits.push(c.sid + ' under the card');
  ck(what + ': no chip covers another chip, a label, a gate or the card', hits.length === 0, hits.slice(0, 4));
  ck(what + ': chips are 11 px text or more (17 px tall)', m.chips.every(c => c.h >= 16.9), Math.min(...m.chips.map(c => c.h)));
}

(async () => {
  const [rid, stop] = arrange();
  ck('map_notes.php arranged the player', rid > 0 && stop > 0, [rid, stop]);
  const url = base + '/world.php?tab=map&r=' + rid;
  const b = await chromium.launch();
  for (const [w, h, touch] of SIZES) {
    const tag = w + 'x' + h;
    const { c, p, errs } = await login(b, w, h, touch);
    await p.goto(url); await p.waitForLoadState('networkidle').catch(() => {});
    await p.evaluate(() => { try { localStorage.clear(); sessionStorage.clear(); } catch (e) {} });
    await p.goto(url); await p.waitForLoadState('networkidle').catch(() => {});
    if (!(await p.$('.mv2.on'))) { ck(tag + ': the Map v2 widget is there', false); await c.close(); continue; }
    await p.waitForTimeout(700);
    await p.evaluate(() => document.querySelector('.mvn-top').scrollIntoView({ block: 'start' }));
    await p.waitForTimeout(300);
    let m = await p.evaluate(measure);
    ck(tag + ': the toggle row shows above the map', m.togShown && m.togAbove);
    ck(tag + ': five toggles, Off pressed by default', m.tog.map(t => t.k).join(' ') === 'repairs larder cheer done off' && m.pressed === 'off', m.tog.map(t => t.k + (t.on ? '*' : '')));
    ck(tag + ': toggles are 44 px tap targets', m.tog.every(t => t.h >= 43.5 && t.w >= 43.5), m.tog.map(t => [Math.round(t.w), Math.round(t.h)]));
    ck(tag + ': Off: no chip on the map', m.chips.length === 0, m.chips.length);
    const vpEl = await p.$('.mv2.on .mv2-vp');
    const offShot = await vpEl.screenshot();
    for (const layer of ['repairs', 'larder', 'cheer', 'done']) {
      await lay(p, layer);
      m = await p.evaluate(measure);
      ck(tag + ' ' + layer + ': pressed', m.pressed === layer, m.pressed);
      judgeChips(m, tag + ' ' + layer, layer);
    }
    await lay(p, 'repairs');
    if (w === 915 || w === 1280) {   // screenshot checks: chips drawn with a layer on, the map as before with Off
      const onShot = await vpEl.screenshot();
      ck(tag + ' screenshot: the Repairs chips change the map picture', !onShot.equals(offShot));
      if (SHOTS) fs.writeFileSync(path.join(SHOTS, 'map_notes-' + tag + '-repairs.png'), onShot);
    }
    // a tap on a stop whose marker is in view (above the sheet): its card, every number in words
    const target = await p.evaluate(() => {
      const vp = document.querySelector('.mv2.on .mv2-vp').getBoundingClientRect(), sh = document.querySelector('.mv2.on .mv2-sheet').getBoundingClientRect();
      const ids = [...document.querySelectorAll('tr.mvn-row[data-b]')].map(tr => tr.dataset.stop);
      let best = null;
      for (const id of ids) {
        const d = document.querySelector('.mv2-stop[data-sid="' + id + '"] .dot');
        if (!d) continue;
        const q = d.getBoundingClientRect(), x = q.left + q.width / 2, y = q.top + q.height / 2;
        if (x < vp.left + 70 || x > vp.right - 70 || y < vp.top + 30 || y > Math.min(vp.bottom, sh.top) - 10) continue;
        const top = document.elementFromPoint(x, y);
        if (!top || !top.closest('.mv2-stop[data-sid="' + id + '"]')) continue;
        if (!best || id === document.querySelector('.mv2-stop.here')?.dataset.sid) best = { id, x, y };
      }
      return best;
    });
    ck(tag + ': a stop with notes is in view to tap', !!target);
    if (target) {
      const loc = p.locator('.mv2-stop[data-sid="' + target.id + '"] .ms');
      await loc.evaluate(el => el.scrollIntoView({ block: 'center' })); await p.waitForTimeout(400);
      const hit = await loc.evaluate(el => { const q = el.querySelector('.dot').getBoundingClientRect(), t = document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2); return !!t && el.contains(t); });
      ck(tag + ': nothing covers the stop to tap', hit);
      try { if (touch) await loc.tap({ force: true, timeout: 8000 }); else await loc.click({ force: true, timeout: 8000 }); } catch (e) { ck(tag + ': the stop can be tapped', false, String(e).split('\n')[0]); }
      await p.waitForTimeout(450);
      m = await p.evaluate(measure);
      const n = m.notes[target.id] || { b: [], f: [] };
      const words = ['Repairs', 'Larder', 'Cheer'].map((wd, i) => wd + ' ' + (n.f[i] ? 'full' : n.b[i])).join(', ');
      ck(tag + ': the card shows the stop and its numbers in words (' + words + ')', !!m.card && m.card.txt.includes(n.name) && m.card.txt.replace(/ ✔/g, '').includes(words), m.card && m.card.txt);
      ck(tag + ': the card\'s close button is a 44 px tap target', !!m.card && m.card.x.w >= 43.5 && m.card.x.h >= 43.5, m.card && [m.card.x.w, m.card.x.h]);
      ck(tag + ': the card sits inside the map and off the zoom buttons', !!m.card && m.card.t >= m.vp.t && m.card.r <= m.vp.r + 1 && (!m.ctl || over(m.card, m.ctl) === 0));
      judgeChips(m, tag + ' card open', 'repairs');
      if (SHOTS) await vpEl.screenshot({ path: path.join(SHOTS, 'map_notes-' + tag + '-card.png') });
      if (m.card) { await p.click('.mvn-card .mvn-cx'); await p.waitForTimeout(200); ck(tag + ': the close button hides the card', !(await p.evaluate(measure)).card); }
    }
    // remembered per player after a reload
    await p.goto(url); await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(300);
    m = await p.evaluate(measure);
    ck(tag + ': the layer is remembered after a reload', m.pressed === 'repairs' && m.chips.length > 0, m.pressed);
    await lay(p, 'off');
    m = await p.evaluate(measure);
    ck(tag + ': Off clears the chips and the card', m.chips.length === 0 && !m.card);
    // the Notes fold
    const fold = await p.evaluate(() => {
      const d = document.querySelector('.mkf-notes .mvn-fold'), s = d && d.querySelector('summary');
      if (!d) return null;
      const closed = !d.open; d.open = true;
      const th = [...d.querySelectorAll('thead th')].map(t => t.textContent.trim());
      const z = d.querySelector('tr.mvn-row.zero'), nz = d.querySelector('tr.mvn-row:not(.zero)');
      const vw = document.documentElement.clientWidth, sw = [...document.querySelectorAll('.mvn-top, .mvn-tog, .mkf-notes')].every(e => e.getBoundingClientRect().right <= vw + 1);
      return { closed, sum: s.getBoundingClientRect().height, th, zo: z ? parseFloat(getComputedStyle(z).opacity) : 1, nzo: nz ? parseFloat(getComputedStyle(nz).opacity) : 0, sw };
    });
    ck(tag + ': the Notes fold is there, closed by default, its summary a 44 px tap target', !!fold && fold.closed && fold.sum >= 43.5, fold);
    ck(tag + ': the fold has a header row of labels', !!fold && fold.th[0] === 'Stop' && /Repairs/.test(fold.th[1]) && /Larder/.test(fold.th[2]) && /Cheer/.test(fold.th[3]), fold && fold.th);
    ck(tag + ': zero-only stops are greyed, others not', !!fold && fold.zo < 1 && fold.nzo === 1, fold && [fold.zo, fold.nzo]);
    ck(tag + ': the strip, the toggles and the notes fit the width (no sideways scroll from them)', !!fold && fold.sw);
    if (SHOTS) await (await p.$('.mkf-notes')).screenshot({ path: path.join(SHOTS, 'map_notes-' + tag + '-fold.png') });
    if (w === 915 || w === 1280) {
      await p.goto(url); await p.waitForLoadState('networkidle').catch(() => {});
      await (await p.$('.mvn-top')).scrollIntoViewIfNeeded(); await p.waitForTimeout(400);
      const off2 = await (await p.$('.mv2.on .mv2-vp')).screenshot();
      ck(tag + ' screenshot: with Off the map is drawn as with no layer (no chips)', (await p.evaluate(measure)).chips.length === 0 && off2.length > 1000);
      if (SHOTS) fs.writeFileSync(path.join(SHOTS, 'map_notes-' + tag + '-off.png'), off2);
    }
    ck(tag + ': no JavaScript error', errs.length === 0, errs.slice(0, 2));
    await c.close();
  }
  // no storage at all (a private window that throws): the toggles still work for the page, Off at the start, no error
  {
    const { c, p, errs } = await login(b, 915, 412, true, true);
    await p.goto(url); await p.waitForLoadState('networkidle').catch(() => {});
    let m = await p.evaluate(measure);
    ck('no storage: the toggles show, Off by default', m.togShown && m.pressed === 'off');
    await lay(p, 'cheer');
    m = await p.evaluate(measure);
    ck('no storage: Cheer puts its chips on the map', m.pressed === 'cheer' && m.chips.length > 0);
    ck('no storage: no JavaScript error', errs.length === 0, errs.slice(0, 2));
    await c.close();
  }
  await b.close();
  console.log('map_notes: done');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
