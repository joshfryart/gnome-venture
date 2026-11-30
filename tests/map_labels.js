// 2.9.89 Map labels: the Map v2 region map (world.php?tab=map) and the Go tab's map, in a real Chromium, for 4 regions (the Maplewold and the
// crowded Spicepeak among them) at 430x900, 915x412, 844x390 and 1280x800, at the opening view, at Fit and zoomed in:
//   no two visible place labels overlap, no label sits on a red gate, every label renders at 11 px or more,
//   the "Near <place>" sheet covers at most 40% of the map's height on a phone on its side, its header and Go buttons are 44 px tap targets.
//   node tests/map_labels.js BASE GAMEDIR   (tests/map_labels.sh sets it up; tests/map_labels.php CODE arranges the player)
//   SHOTS=dir also writes a screenshot of every page and size; TAG=before|after names them.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const [base, game] = process.argv.slice(2);
const SHOTS = process.env.SHOTS || '', TAG = process.env.TAG || 'run';
const CODES = (process.env.CODES || 'NA CSA MENA SEA').split(/\s+/).filter(Boolean);
const SIZES = [[430, 900, true], [915, 412, true], [844, 390, true], [1280, 800, false]];
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const arrange = (code) => execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'map_labels.php'), game, code]).toString().trim().split(' ').map(Number);

async function login(b, w, h, touch) {
  const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch });
  const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
  await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
  await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
  return { c, p, errs };
}

// every visible label plate on the map (the old in-marker .plate groups and the 2.9.89 label layer), every visible gate, the sheet
function measure() {
  const box = document.querySelector('.mv2.on');
  if (!box) return null;
  const R = e => { const q = e.getBoundingClientRect(); return { l: q.left, t: q.top, r: q.right, b: q.bottom, w: q.width, h: q.height }; };
  const shown = el => { for (let e = el; e && e.nodeType === 1; e = e.parentNode) { const cs = getComputedStyle(e); if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) < 0.05) return false; } return true; };
  const vp = R(box.querySelector('.mv2-vp')), sheetEl = box.querySelector('.mv2-sheet'), sheet = R(sheetEl);
  const inVp = q => q.r > vp.l + 1 && q.l < vp.r - 1 && q.b > vp.t + 1 && q.t < vp.b - 1;
  const labels = [];
  box.querySelectorAll('svg.mv2-svg .plate, svg.mv2-svg .mv2-lab').forEach(g => {
    if (g.classList.contains('plate') && g.closest('.mv2-lab')) return;
    const rect = g.querySelector('rect'), t = g.querySelector('text');
    if (!rect || !t || !shown(g)) return;
    const q = R(rect);
    if (!inVp(q) || q.w < 1) return;
    labels.push({ txt: t.textContent, px: +(q.h / 1.44).toFixed(1), ...q });
  });
  const gates = [];
  box.querySelectorAll('svg.mv2-svg .mgate').forEach(g => { const s = g.querySelector('g[transform^="scale"]'); if (s && shown(g)) { const q = R(s); if (inVp(q)) gates.push({ id: g.getAttribute('data-gid'), ...q }); } });
  const hd = box.querySelector('.mv2-hd'), gos = [...box.querySelectorAll('.mv2-sheet .mv2-go')].filter(shown).map(a => R(a)).filter(q => q.h > 0);
  return { vp, sheet, open: sheetEl.classList.contains('open'), labels, gates, hd: hd ? R(hd) : null, gos };
}
const over = (a, b) => Math.max(0, Math.min(a.r, b.r) - Math.max(a.l, b.l)) * Math.max(0, Math.min(a.b, b.b) - Math.max(a.t, b.t));
function judge(m, what, short) {
  if (!m) { ck(what + ': the Map v2 widget is there', false); return; }
  const hits = [];
  for (let i = 0; i < m.labels.length; i++) for (let j = i + 1; j < m.labels.length; j++) if (over(m.labels[i], m.labels[j]) > 2) hits.push(m.labels[i].txt + ' / ' + m.labels[j].txt);
  const onGate = [];
  for (const l of m.labels) for (const g of m.gates) if (over(l, g) > 2) onGate.push(l.txt + ' on gate ' + g.id);
  const small = m.labels.filter(l => l.px < 10.95).map(l => l.txt + ' ' + l.px + 'px');
  const minPx = m.labels.length ? Math.min(...m.labels.map(l => l.px)) : 0;
  console.log('  ' + what + ': ' + m.labels.length + ' labels, ' + m.gates.length + ' gates, smallest ' + minPx + ' px, overlaps ' + hits.length + ', on gates ' + onGate.length + ', sheet ' + Math.round(m.sheet.h) + '/' + Math.round(m.vp.h) + ' px' + (m.open ? ' (open)' : ''));
  ck(what + ': no two labels overlap', hits.length === 0, hits.slice(0, 4));
  ck(what + ': no label on a gate', onGate.length === 0, onGate.slice(0, 4));
  ck(what + ': every label 11 px or more', small.length === 0, small.slice(0, 4));
  if (short) ck(what + ': the sheet covers at most 40% of the map height', m.sheet.h <= m.vp.h * 0.4 + 1, [Math.round(m.sheet.h), Math.round(m.vp.h)]);
  if (m.hd) ck(what + ': the sheet header is a 44 px tap target', m.hd.h >= 43.5, m.hd.h);
  if (m.gos.length) ck(what + ': Go buttons are 44 px tap targets', m.gos.every(q => q.h >= 43.5 && q.w >= 43.5), m.gos.slice(0, 2));
}

(async () => {
  const b = await chromium.launch();
  for (const code of CODES) {
    const [rid] = arrange(code);
    for (const [w, h, touch] of SIZES) {
      const { c, p, errs } = await login(b, w, h, touch);
      const short = h <= 520 && w > h;
      for (const [page, url] of [['map', 'world.php?tab=map&r=' + rid], ['go', 'world.php?tab=go']]) {
        const what = code + ' ' + page + ' ' + w + 'x' + h;
        await p.evaluate(() => { try { sessionStorage.clear(); } catch (e) {} }).catch(() => {});
        await p.goto(base + '/' + url);
        await p.waitForLoadState('networkidle').catch(() => {});
        const has = await p.$('.mv2.on');
        if (!has) { ck(what + ': the Map v2 widget is there', false); continue; }
        await has.scrollIntoViewIfNeeded();
        await p.waitForTimeout(450);
        judge(await p.evaluate(measure), what + ' opening view', short);
        if (SHOTS) await (await p.$('.mv2.on .mv2-vp')).screenshot({ path: path.join(SHOTS, TAG + '-' + code + '-' + page + '-' + w + 'x' + h + '.png') });
        if (short) {   // open the sheet: still at most 40%
          const open = await p.evaluate(() => document.querySelector('.mv2.on .mv2-sheet').classList.contains('open'));
          if (!open) { await p.click('.mv2.on .mv2-hd'); await p.waitForTimeout(450); }
          judge(await p.evaluate(measure), what + ' sheet open', short);
          if (SHOTS) await (await p.$('.mv2.on .mv2-vp')).screenshot({ path: path.join(SHOTS, TAG + '-' + code + '-' + page + '-' + w + 'x' + h + '-open.png') });
        }
        await p.click('.mv2.on [data-z="fit"]'); await p.waitForTimeout(450);
        judge(await p.evaluate(measure), what + ' fit', false);
        for (let i = 0; i < 6; i++) { await p.click('.mv2.on [data-z="in"]'); await p.waitForTimeout(80); }
        await p.waitForTimeout(450);
        judge(await p.evaluate(measure), what + ' zoomed in', false);
        if (SHOTS && w === 1280) await (await p.$('.mv2.on .mv2-vp')).screenshot({ path: path.join(SHOTS, TAG + '-' + code + '-' + page + '-' + w + 'x' + h + '-zoom.png') });
      }
      ck(code + ' ' + w + 'x' + h + ': no JavaScript error', errs.length === 0, errs.slice(0, 2));
      await c.close();
    }
  }
  await b.close();
  console.log('map_labels: done');
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('FAIL ' + e); process.exit(1); });
