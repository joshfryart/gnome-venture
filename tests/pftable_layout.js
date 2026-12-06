// The puzzle table's layout rules, measured in Chromium (setting pfight_table; assets/pftable.js + pftable.css; claude/table-ui-rules.md, claude/table-ui-final.md).
// node tests/pftable_layout.js BASE GAME TESTSDIR [SHOTDIR]      (sprout is an admin with pfight_table = admin; see tests/pftable_layout.sh)
// For every window size x creature x board size, with the fight idle and with a piece held:
//  - no page error, no console error or warning (a Content Security Policy refusal is one), no sideways scroll;
//  - the board's centre is the stage's centre (1 px);
//  - the gnome and the creature, as DRAWN (their pixels are read from a screenshot of the stage with everything else hidden), are clear of the board and of every
//    piece on it, stand on one ground line and are one height (3 px, or 3.5% of the gnome's height on a big stage; the rigs are read at the first beat of their idle pose); a creature drawn more than twice as wide as tall may be shorter, never taller;
//  - the desktop's info over the actors (your health; the creature's name and Yield bar) is inside the stage and covers neither the board, a piece, the action
//    pieces nor the hand, and is centred over its actor;
//  - the desktop's versus bar (1000 x 600 and up, 2.9.100): health, name, bars and the turn chip in the top bar; the Played list, the legend and "its next move" in the gutters;
//    the piece card, the hand and the action pieces in the front band, in that order; none over the board, a piece, an actor as drawn or each other; hand pieces 44 px and up;
//  - every hand piece is whole (not cut by the stage, the panel or the window);
//  - the action pieces, the card's close button and the legend's buttons take a tap 44 px high (hit-tested, not read from the style sheet);
//  - no text under 11 px; nothing in the fight moves when a piece is picked or planned (a third pass, with the piece placed and not yet sent) (the stage, the board, the action pieces, the hand strip, the legend).
// VIEWS="1280x800,390x664" SLUGS="garden-snail" SIZES="3,5" narrow the run; FULL=1 runs every size and creature of the checklist; LONG=1 adds the long-name, no-picture and extreme-number cases.
const { chromium } = require('playwright');
const { execSync } = require('child_process');
// a PNG reader for the actors' pixels: playwright-core's own (beside playwright, wherever that was found), else pngjs. Without one the actor rules cannot run: the test FAILS, it does not skip them.
let PNG = null;
for (const f of [() => require('playwright-core/lib/utilsBundle').PNG, () => require(require('path').join(require('path').dirname(require.resolve('playwright')), '..', 'playwright-core', 'lib', 'utilsBundle')).PNG,
  () => require(require.resolve('playwright-core/lib/utilsBundle', { paths: [require('path').dirname(require.resolve('playwright'))] })).PNG, () => require('pngjs').PNG]) { if (PNG) break; try { PNG = f(); } catch (e) {} }
const [base, game, here, shots] = process.argv.slice(2);
const ENVV = Object.assign({}, process.env, { PBOX_RULES: process.env.PBOX_RULES || 'new' });   // the rules a new fight has now (no set-aside, one Yield bar, free pass)
const seed = (...a) => execSync(`php -d display_errors=1 ${here}/pbox_v1_seed.php ${game} ${a.join(' ')}`, { env: ENVV }).toString().trim();
const sql = (q) => execSync(`php -r '$p=new PDO("sqlite:${game}/data/game.sqlite"); foreach($p->query($argv[1])->fetchAll(PDO::FETCH_NUM) as $r) echo implode("|",$r),"\\n";' ${JSON.stringify(q)}`).toString().trim();
const FULL = !!process.env.FULL;
const VIEWS = (process.env.VIEWS || (FULL ? '1920x1080,1440x900,1280x800,1024x768,768x1024,844x390,740x360,412x915,390x664,360x600,320x568' : '1920x1080,1440x900,1280x800,1024x768,1000x600,844x390,390x664,320x568')).split(',');
const SLUGS = (process.env.SLUGS || (FULL ? 'frost-owl-regent,wild-boar,river-otter,prairie-bison,fly-swarm,garden-snail,grey-heron,boss-lm-esa-2-lair-snowcrown-peak' : 'frost-owl-regent,prairie-bison,garden-snail')).split(',');
const SIZES = (process.env.SIZES || (FULL ? '3,4,5' : '3,5')).split(',');
let fails = 0, cases = 0;
const say = (ok, what, more) => { if (!ok) fails++; console.log(`${ok ? 'ok  ' : 'FAIL'} ${what}${more ? ' ' + more : ''}`); };

// ---- in the page: every box the rules are about
const measure = () => {
  const R = (e) => { if (!e) return null; const b = e.getBoundingClientRect(); if (!b.width && !b.height) return null; return { l: b.left, t: b.top, r: b.right, b: b.bottom, w: b.width, h: b.height }; };
  const Q = (s) => R(document.querySelector(s));
  const shown = (e) => { if (!e || !e.getClientRects().length) return false; const c = getComputedStyle(e); return c.visibility !== 'hidden' && c.display !== 'none' && +c.opacity !== 0; };
  const root = document.getElementById('pfight'), st = document.querySelector('.pft-stage'), cs = getComputedStyle(root);
  const sr = st.getBoundingClientRect(), bd = document.querySelector('#pfb-board').getBoundingClientRect();
  // hand pieces cut by a clipping box, the panel or the window
  const hand = document.querySelector('#pf-hand'), rr = root.getBoundingClientRect(), clips = [];
  for (let a = hand; a && a !== document.body; a = a.parentElement) { const c = getComputedStyle(a); if (c.overflowX !== 'visible' || c.overflowY !== 'visible') clips.push(a.getBoundingClientRect()); }
  clips.push(rr, { left: 0, top: 0, right: innerWidth, bottom: innerHeight });
  const tiles = Array.from(document.querySelectorAll('#pf-hand .pf-tile')).filter(t => !t.hidden).map(t => (t.querySelector('canvas') || t).getBoundingClientRect());
  const clipped = tiles.filter(t => clips.some(c => t.left < c.left - .5 || t.top < c.top - .5 || t.right > c.right + .5 || t.bottom > c.bottom + .5)).length;
  // a tap 44 px high: hit-test 21 px over and under the control's middle
  const taps = [];
  const hit = (e, name) => { if (!shown(e)) return; const b = e.getBoundingClientRect(), x = Math.min(b.right - 3, Math.max(b.left + 3, b.left + b.width / 2)), y = b.top + b.height / 2; const at = (dy) => { const n = document.elementFromPoint(x, y + dy); return !!n && (n === e || e.contains(n) || (n.closest && n.closest('label') === e)); };
    taps.push({ name, w: Math.round(b.width), h: Math.round(b.height), ok: at(0) && at(-21) && at(21) && b.width >= 43.5 }); };
  root.querySelectorAll('.pf-buttons :is(.pf-box, #pf-undo, #pf-go, #pf-flip, #pf-hint, .pf-runf .btn)').forEach(e => hit(e, e.id || (e.classList.contains('pf-box') ? 'box' : 'run')));
  root.querySelectorAll('#pfi-x').forEach(e => { if (shown(document.getElementById('pf-inspect'))) hit(e, 'card-close'); });
  const under = (e) => { const b = e.getBoundingClientRect(); return [0, -21, 21].some(dy => { const n = document.elementFromPoint(b.left + b.width / 2, b.top + b.height / 2 + dy); return !!(n && n.closest && n.closest('.pfv-pair, #pfv-res, .pfv.res, .pf-won, .pfb2r-in')); }); };   // a phone: the piece card lies over the legend's row (all of it or its edge) while a piece is held, on purpose; a won fight's result card lies over it too (only End fight matters then)
  const ended = /tools worn/i.test((document.getElementById('pfight') || {}).innerText || '');   // a fight already over (the seeded boss won): the result card covers the legend, nothing to hit-test
  if (!ended) root.querySelectorAll('.pfv-legend button.tg').forEach(e => { if (!under(e)) hit(e, 'legend ' + (e.textContent || '').trim().slice(0, 12)); });
  root.querySelectorAll('.pf-opts:not([hidden]) .btn').forEach(e => hit(e, 'option'));
  // text under 11 px (drawn text only: the node has a box and its element is shown)
  const tiny = []; const tw = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
  for (let n = tw.nextNode(); n; n = tw.nextNode()) { if (!n.nodeValue.trim()) continue; const e = n.parentElement; if (!shown(e) || e.closest('[aria-hidden="true"], .pfi, script, .pf-hand, .pfb-board')) continue; const rg = document.createRange(); rg.selectNodeContents(n); const b = rg.getBoundingClientRect(); if (!b.width || !b.height) continue;
    let z = 1; for (let a = e; a; a = a.parentElement) z *= parseFloat(getComputedStyle(a).zoom) || 1;
    const fs = parseFloat(getComputedStyle(e).fontSize) * z; if (fs < 10.95) tiny.push(Math.round(fs * 10) / 10 + 'px "' + n.nodeValue.trim().slice(0, 14) + '" ' + (e.className || e.tagName)); }
  const info = cs.getPropertyValue('--pft-info').trim() === 'actors';
  const flank = cs.getPropertyValue('--pft-flank').trim() === '1';   // a landscape phone 700 px and up: the two flanks (the actors are portraits, the board fills the middle column)
  const deskA = cs.getPropertyValue('--pft-desk').trim() === 'A';   // the desktop's versus bar (1000 x 600 and up): a top bar, the two gutters, the front band
  const tileMin = tiles.length ? Math.min.apply(null, Array.from(document.querySelectorAll('#pf-hand .pf-tile')).filter(t => !t.hidden).map(t => { const b = t.getBoundingClientRect(); return Math.min(b.width, b.height); })) : null;
  return { deskA, tileMin, tile1: (() => { const t = document.querySelectorAll('#pf-hand .pf-tile')[1]; return t && !t.hidden ? R(t) : null; })(), step: shown(document.querySelector('#pfight .pfv-row .tg.step')) ? Q('#pfight .pfv-row .tg.step') : null, hint: shown(document.querySelector('#pfight > .pf-preview')) ? Q('#pfight > .pf-preview') : null, plan: shown(document.querySelector('#pf-plan')) ? Q('#pf-plan') : null, pairBox: shown(document.querySelector('#pfight > .pfv-pair')) ? Q('#pfight > .pfv-pair') : null,
    vw: innerWidth, sw: document.documentElement.scrollWidth, info, flank, seat: Q('.pft-seat'), spots: { me: Q('.pft-spot-me'), foe: Q('.pft-spot-foe') }, aim: shown(document.querySelector('#pfight .pfv-row .tg.aim')) ? Q('#pfight .pfv-row .tg.aim') : null, rcmax: parseFloat(cs.getPropertyValue('--pft-rcmax')) || 1.2,
    stage: R(st), scx: sr.left + st.clientLeft + st.clientWidth / 2, bcx: bd.left + bd.width / 2, board: R(document.querySelector('#pfb-board')),
    pcs: Array.from(document.querySelectorAll('.pft-pcs .pft-pc:not(.pft-flying)')).map(R).filter(Boolean),
    ground: (() => { const s = R(document.querySelector('.pft-spot-me')); return s ? s.b : null; })(),
    me: shown(document.querySelector('.pfc-top .pfc-me')) ? Q('.pfc-top .pfc-me') : null, hp: Q('.pfc-top .pfc-me .pf-hp'), fname: Q('.pfc-top .pfc-fname'), fnameB: Q('.pfc-top .pfc-fname > b'), bars: Q('.pfc-top .pf-bars'),
    nameCut: (() => { const b = document.querySelector('.pfc-top .pfc-fname > b'); return b ? b.scrollWidth > b.clientWidth + 1 : false; })(),
    buttons: Q('#pfight .pf-buttons'), tray: Q('#pfight .pf-tray'), legend: Q('#pfight .pfv-legend'), hist: shown(document.querySelector('#pfight .pf-hist')) ? Q('#pfight .pf-hist') : null, pair: shown(document.querySelector('#pf-inspect')) ? Q('#pfight .pfv-pair') : null,
    held: Q('.pft-fl'), clipped, tiles: tiles.length, taps, tiny: tiny.slice(0, 6), k: cs.getPropertyValue('--pft-k').trim(), acth: cs.getPropertyValue('--pft-acth').trim(),
    fe: !!document.querySelector('.pft-fe-on'), feFoe: !!document.querySelector('.pft-fe-foe') };
};
// ---- the actors as drawn: everything else in the fight hidden, the stage one flat colour, then the boxes of what is left in each half of a screenshot
const KEY = [255, 0, 255];
const drawn = async (p) => {
  if (!PNG) return null;
  const st = await p.evaluate(() => {
    const root = document.getElementById('pfight'), stage = document.querySelector('.pft-stage'), undo = [];
    const set = (e, k, v) => { undo.push([e, k, e.style.getPropertyValue(k), e.style.getPropertyPriority(k)]); e.style.setProperty(k, v, 'important'); };
    Array.from(root.children).forEach(e => { if (e !== stage) set(e, 'visibility', 'hidden'); });
    stage.querySelectorAll('.pft-bg, .pfb-board, .pft-pcs, .pfc-top, .pfc-histrow, .pft-sky, .pfv-row, .pf-intent-bubble, .pft-fl, .pft-stars, .pft-bubble, .fe-sh, .fe-hud, .pft-dust, .pft-ring').forEach(e => set(e, 'visibility', 'hidden'));   // .pfc-top: its cards and the panel drawn behind them (::before)
    stage.querySelectorAll('.pfc-foe .pfc-av').forEach(e => set(e, 'visibility', 'visible'));
    stage.querySelectorAll('.fe-body, .pfc-av img, .pft-gnome img, .pft-gnome').forEach(e => set(e, 'filter', 'none'));
    set(stage, 'background', 'rgb(255,0,255)'); window.__pftUndo = undo;
    const b = stage.getBoundingClientRect(); return { x: Math.ceil(b.left) + 4, y: Math.ceil(b.top) + 4, width: Math.floor(b.width) - 9, height: Math.floor(b.height) - 9 };
  });
  // a rig is alive (it breathes, nods, fidgets): it is read at the first beat of its idle pose, the pose pftable.js fits (posedBox); its hat and scarf (springs) get 450 ms to settle
  await p.evaluate(() => { window.__pftHeld = []; document.getAnimations().forEach(a => { try { const t = a.effect && a.effect.target; if (t && t.closest && t.closest('.pft-fe')) { window.__pftHeld.push([a, a.currentTime, a.playState]); a.pause(); a.currentTime = 0; } } catch (e) {} }); });
  await p.waitForTimeout(450);
  // three readings, the middle one of each edge kept: a fidget or a blink that begins between the hold and the shot does not decide the result
  const hold = () => p.evaluate(() => { document.getAnimations().forEach(a => { try { const t = a.effect && a.effect.target; if (t && t.closest && t.closest('.pft-fe') && a.playState === 'running') { window.__pftHeld.push([a, a.currentTime, a.playState]); a.pause(); a.currentTime = 0; } } catch (e) {} }); });
  const bufs = []; for (let i = 0; i < 3; i++) { if (i) { await hold(); await p.waitForTimeout(120); } bufs.push(await p.screenshot({ clip: st })); }
  if (process.env.KEYSHOT) require('fs').writeFileSync(process.env.KEYSHOT, bufs[0]);
  await p.evaluate(() => { (window.__pftUndo || []).reverse().forEach(u => { if (u[2]) u[0].style.setProperty(u[1], u[2], u[3]); else u[0].style.removeProperty(u[1]); }); window.__pftUndo = null;
    (window.__pftHeld || []).forEach(h => { try { h[0].currentTime = h[1]; if (h[2] === 'running') h[0].play(); } catch (e) {} }); window.__pftHeld = null; });
  const reads = bufs.map(buf => box(buf, st)), out = {}, mid = a => a.slice().sort((x, y) => x - y)[a.length >> 1];
  for (const nm of ['me', 'foe']) { const rs = reads.map(r => r[nm]).filter(Boolean); if (rs.length < 2) { out[nm] = rs[0] || null; continue; }
    const o = {}; for (const k of ['l', 't', 'r', 'b']) o[k] = mid(rs.map(r => r[k])); o.w = o.r - o.l; o.h = o.b - o.t; out[nm] = o; }
  return out;
};
const box = (buf, st) => {
  const im = PNG.sync.read(buf), W = im.width, H = im.height, d = im.data, out = {}, sc = W / st.width;
  for (const [nm, x0, x1] of [['me', 0, W >> 1], ['foe', W >> 1, W]]) {
    let l = W, t = H, r = -1, b = -1;
    for (let y = 0; y < H; y++) for (let x = x0; x < x1; x++) { const i = (y * W + x) * 4; if (Math.abs(d[i] - KEY[0]) + Math.abs(d[i + 1] - KEY[1]) + Math.abs(d[i + 2] - KEY[2]) > 150) { if (x < l) l = x; if (x > r) r = x; if (y < t) t = y; if (y > b) b = y; } }   // 150: a pixel at least half covered (a scaled rig's edge is soft)
    out[nm] = r < 0 ? null : { l: st.x + l / sc, t: st.y + t / sc, r: st.x + (r + 1) / sc, b: st.y + (b + 1) / sc };
    if (out[nm]) { out[nm].w = out[nm].r - out[nm].l; out[nm].h = out[nm].b - out[nm].t; }
  }
  return out;
};
const over = (a, b, pad = 0) => !!a && !!b && a.l < b.r - pad && a.r > b.l + pad && a.t < b.b - pad && a.b > b.t + pad;
const inside = (a, s, tol = 1) => a.l >= s.l - tol && a.t >= s.t - tol && a.r <= s.r + tol && a.b <= s.b + tol;
const rules = (m, d, tag) => {
  const out = [], desk = m.info;
  if (m.sw > m.vw) out.push(`sideways scroll ${m.sw} > ${m.vw}`);
  const dc = Math.abs((m.flank && m.seat ? (m.seat.l + m.seat.r) / 2 : m.scx) - m.bcx); if (dc > 1) out.push('board off centre ' + dc.toFixed(2));   // the two flanks: the middle column's seat, not the stage
  if (d) {
    for (const who of ['me', 'foe']) { const a = d[who]; if (!a) { out.push(who + ' not drawn'); continue; }
      if (over(a, m.board, 1)) out.push(who + ' over the board');
      const hitPc = m.pcs.filter(q => over(a, q, 2)).length; if (hitPc) out.push(`${who} over ${hitPc} piece(s)`);
      if (!inside(a, m.stage, 1)) out.push(who + ' out of the stage'); }
    if (m.flank) { for (const who of ['me', 'foe']) if (d[who] && m.spots[who] && !inside(d[who], m.spots[who], 2)) out.push(`${who} out of its portrait box`); }   // portraits: each in its own box; they are not one height and not on one line
    else if (d.me && d.foe) {
      const wide = d.foe.w / d.foe.h > 1.95, dh = d.foe.h - d.me.h, T = Math.max(3, d.me.h * .035);   // 3 px (2 + 1 for the scaled gnome's soft edge); 3.5% on a big stage (5 px at 150: a living rig's height moves about 2% either way with its hat's spring and its breath, measured): a scaled rig's soft edge and its hat spring
      if (dh > T || (dh < -T && !wide)) out.push(`actors not one height: gnome ${d.me.h.toFixed(0)}, creature ${d.foe.h.toFixed(0)} (${(d.foe.w / d.foe.h).toFixed(2)} wide)`);
      if (Math.abs(d.me.b - d.foe.b) > T) out.push(`not one ground line: gnome ${d.me.b.toFixed(0)}, creature ${d.foe.b.toFixed(0)}`);
      const TG = Math.max(2, d.me.h * .0125);   // 2 px; on a big stage (a 200 px actor at 1920) 1.25%: under one of the picture's own pixels
      if (m.ground != null && (Math.abs(d.me.b - m.ground) > TG || Math.abs(d.foe.b - m.ground) > TG)) out.push(`off the ground line ${m.ground.toFixed(0)}: gnome ${d.me.b.toFixed(0)}, creature ${d.foe.b.toFixed(0)}`);
    }
  }
  if (desk) {
    for (const [nm, r] of [['health', m.me], ['name', m.fnameB || m.fname], ['bars', m.bars]]) { if (!r) { out.push(nm + ' missing'); continue; }
      if (!inside(r, m.stage, 0)) out.push(nm + ' out of the stage');
      if (over(r, m.board, 0)) out.push(nm + ' over the board');
      if (m.pcs.some(q => over(r, q, 1))) out.push(nm + ' over a piece');
      if (over(r, m.buttons, 0)) out.push(nm + ' over the action pieces');
      if (over(r, m.tray, 0)) out.push(nm + ' over the hand'); }
    if (d && d.me && m.hp && (m.hp.b > d.me.t + 2 || Math.abs((m.hp.l + m.hp.r) / 2 - (d.me.l + d.me.r) / 2) > Math.max(24, d.me.w * .5))) out.push('health not over the gnome');
    if (d && d.foe && m.bars && (m.bars.b > d.foe.t + 2 || d.foe.t - m.bars.b > 40 || Math.abs((m.bars.l + m.bars.r) / 2 - (d.foe.l + d.foe.r) / 2) > Math.max(24, d.foe.w * .5))) out.push(`bars not over the creature (bars bottom ${m.bars.b.toFixed(0)}, creature top ${d.foe.t.toFixed(0)})`);
    if (m.buttons && m.board && (m.buttons.b > m.board.t || m.board.t - m.buttons.b > 64)) out.push(`action pieces not right above the board (${(m.board.t - m.buttons.b).toFixed(0)} px)`);
    for (const [nm, r] of [['played list', m.hist], ['legend', m.legend], ['card', m.pair]]) if (r && (over(r, m.board, 0) || over(r, m.buttons, 0) || m.pcs.some(q => over(r, q, 1)))) out.push(nm + ' over the board or the action pieces');
  }
  if (m.deskA) {   // the versus bar: every part in its own place, none over the board, a piece, an actor as drawn or another part
    const parts = [['health', m.me], ['name', m.fnameB || m.fname], ['bars', m.bars], ['turn chip', m.step], ['hint', m.hint], ['plan', m.plan], ['played list', m.hist], ['legend', m.legend], ['aim', m.aim], ['card', m.pairBox], ['hand', m.tray], ['action pieces', m.buttons]];
    for (const nm of ['health', 'name', 'bars', 'legend', 'hand', 'action pieces']) if (!parts.find(q => q[0] === nm)[1]) out.push(nm + ' missing');
    for (const [nm, r] of parts) { if (!r) continue;
      if (!inside(r, m.stage, 1)) out.push(nm + ' out of the stage');
      if (over(r, m.board, 0)) out.push(nm + ' over the board');
      if (m.pcs.some(q => over(r, q, 1))) out.push(nm + ' over a piece');
      if (d) for (const who of ['me', 'foe']) if (d[who] && over(r, d[who], 1)) out.push(nm + ' over the ' + (who === 'me' ? 'gnome' : 'creature')); }
    for (let i = 0; i < parts.length; i++) for (let j = i + 1; j < parts.length; j++) { const a = parts[i], b = parts[j];
      if (a[0] === 'hint' && b[0] === 'plan') continue;   // the plan line takes the hint's place
      if (over(a[1], b[1], 0)) out.push(a[0] + ' over the ' + b[0]); }
    for (const [nm, r] of [['health', m.me], ['name', m.fnameB || m.fname], ['bars', m.bars], ['turn chip', m.step]]) if (r && r.b > m.board.t) out.push(nm + ' not in the top bar');
    for (const [nm, r] of [['card', m.pairBox], ['hand', m.tray], ['action pieces', m.buttons]]) if (r && r.t < m.board.b) out.push(nm + ' not in the front band');
    if (m.tray && m.pairBox && m.buttons && !(m.pairBox.r <= m.tray.l && m.tray.r <= m.buttons.l)) out.push('front band out of order (card, hand, action pieces)');
    if (m.tileMin != null && m.tileMin < 43.5) out.push('hand piece under 44 px: ' + m.tileMin.toFixed(0));
  }
  if (m.flank) {   // nothing of the flanks over the board, a piece or each other
    for (const [nm, r] of [['health', m.me], ['name', m.fname], ['bars', m.bars], ['played list', m.hist], ['card', m.pair], ['legend', m.legend], ['action pieces', m.buttons], ['aim', m.aim]]) if (r && (over(r, m.board, 0) || m.pcs.some(q => over(r, q, 1)))) out.push(nm + ' over the board or a piece');
    if (over(m.legend, m.buttons, 0)) out.push('legend over the action pieces');
    if (over(m.aim, m.legend, 0)) out.push('aim over the legend');
    if (over(m.aim, m.bars, 0)) out.push('aim over the bars');
    if (over(m.tray, m.board, 0)) out.push('hand over the board');
  }
  if (tag === 'held' && m.held && over(m.held, m.board, 1)) out.push('held piece over the board');
  if (tag === 'held' && m.held && !inside(m.held, m.stage, 1)) out.push('held piece out of the stage');
  if (m.clipped) out.push(`${m.clipped} hand piece(s) cut`);
  const small = m.taps.filter(t => !t.ok); if (small.length) out.push('tap < 44: ' + small.map(t => `${t.name} ${t.w}x${t.h}`).join(', '));
  if (m.tiny.length) out.push('text < 11px: ' + m.tiny.join('; '));
  return out;
};

(async () => {
  if (!PNG) say(false, 'no PNG reader (playwright-core/lib/utilsBundle or pngjs): the drawn actors cannot be measured');
  const br = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const orig = {}; for (const s of SLUGS.concat(['prairie-bison'])) orig[s] = sql(`SELECT size FROM creatures WHERE slug='${s}'`);
  const login = async (p) => { await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!'); await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]); };
  const ready = async (p) => { await p.waitForFunction(() => { const f = document.getElementById('pfight'); return f && !f.classList.contains('pf-playing') && document.querySelector('.pft-stage .pft-pcs'); }, null, { timeout: 60000 }).catch(() => say(false, 'the table never built')); await p.waitForTimeout(1800); };
  const open = async (W, H, opt = {}) => {
    const touch = W < 1000;
    const c = await br.newContext({ viewport: { width: W, height: H }, deviceScaleFactor: 1, hasTouch: touch, isMobile: touch, reducedMotion: opt.reduce ? 'reduce' : 'no-preference' });
    const p = await c.newPage(), errs = [];
    p.on('pageerror', e => { if (!/Transition was aborted/.test(String(e))) errs.push('page: ' + String(e).slice(0, 160)); });   // a cross-document view transition cut short by an emulated phone: site-wide, not the table
    p.on('console', m => { if ((m.type() === 'error' || m.type() === 'warning') && !/favicon/.test(m.text())) errs.push(m.type() + ': ' + m.text().slice(0, 160)); });
    await login(p); return { c, p, errs, touch };
  };
  const tap = async (p, touch, loc) => { if (!(await loc.count())) return false; const bb = await loc.boundingBox(); if (!bb) return false; if (touch) await p.touchscreen.tap(bb.x + bb.width / 2, bb.y + bb.height / 2); else await p.mouse.click(bb.x + bb.width / 2, bb.y + bb.height / 2); return true; };
  const one = async (p, touch, errs, name, tag, opt = {}) => {
    const m = await p.evaluate(measure), d = await drawn(p); if (opt.nopic && d && !d.foe) d.foe = d.me && null;   // no picture: an emoji or nothing stands there
    const out = rules(m, d, tag).filter(x => !(opt.nopic && /^foe not drawn/.test(x)));
    if (errs.length) { out.push('errors: ' + errs.join(' | ')); errs.length = 0; }
    cases++;
    say(!out.length, `${name} ${tag}`, out.length ? '(' + out.join('; ') + ')' : `board ${m.board.w.toFixed(0)}x${m.board.h.toFixed(0)}` + (d && d.me && d.foe ? ` gnome ${d.me.w.toFixed(0)}x${d.me.h.toFixed(0)} creature ${d.foe.w.toFixed(0)}x${d.foe.h.toFixed(0)} ground ${(d.me.b - m.ground).toFixed(0)}/${(d.foe.b - m.ground).toFixed(0)}` : ''));
    return m;
  };
  const still = (a, b) => ['stage', 'board', 'buttons', 'tray', 'legend'].concat(a.deskA ? ['pairBox', 'hist', 'tile1'] : []).filter(k => a[k] && b[k] && ['l', 't', 'w', 'h'].some(q => Math.abs(a[k][q] - b[k][q]) > .6));
  try {
    for (const v of VIEWS) for (const slug of SLUGS) for (const n of SIZES) {
      const [W, H] = v.split('x').map(Number), name = `${v} ${n}x${n} ${slug}`;
      sql(`UPDATE creatures SET size='${n === '3' ? 'small' : n === '4' ? 'medium' : (orig[slug] === 'boss' ? 'boss' : 'large')}' WHERE slug='${slug}'`);
      const { c, p, errs, touch } = await open(W, H);
      seed('fight', 'small', 'no', slug); seed('midfight', '7', '3', 'soft');
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await ready(p);
      const a = await one(p, touch, errs, name, 'idle');
      if (shots) await p.screenshot({ path: `${shots}/${v}-${n}x${n}-${slug}-idle.png` });
      if (await tap(p, touch, p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first())) {
        await p.waitForTimeout(1300);
        const b = await one(p, touch, errs, name, 'held');
        if (shots) await p.screenshot({ path: `${shots}/${v}-${n}x${n}-${slug}-held.png` });
        const moved = still(a, b); say(!moved.length, `${name}: nothing moves when a piece is picked`, moved.length ? '(' + moved.join(', ') + ')' : '');
        if (await tap(p, touch, p.locator('#pfb-board .pfb-lit').first())) {   // planned: the piece lies on the board, End turn is lit
          await p.waitForTimeout(1300);
          const pl = await one(p, touch, errs, name, 'planned');
          if (shots) await p.screenshot({ path: `${shots}/${v}-${n}x${n}-${slug}-planned.png` });
          const mv = still(a, pl); say(!mv.length, `${name}: nothing moves when the piece is planned`, mv.length ? '(' + mv.join(', ') + ')' : '');
        }
      }
      await c.close();
    }
    // ---- the phone is turned and the window resized in the middle of a fight, a piece in the hand: every rule holds again in each shape, and back
    if (process.env.TURN || FULL || process.env.LONG) {
      const slug = SLUGS[0]; seed('fight', 'small', 'no', slug); seed('midfight', '7', '3', 'soft');
      const { c, p, errs, touch } = await open(390, 664);
      await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await ready(p);
      await tap(p, touch, p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first()); await p.waitForTimeout(1300);
      for (const [W, H] of [[664, 390], [390, 664], [844, 390], [1280, 800], [412, 915], [390, 664]]) {
        await p.setViewportSize({ width: W, height: H }); await p.waitForTimeout(1600);
        for (let i = errs.length - 1; i >= 0; i--) if (/Viewport size changed|Transition was (aborted|skipped)/.test(errs[i])) errs.splice(i, 1);   // the site's page transition, cut short by the resize: not the fight's
        await one(p, touch, errs, `turned to ${W}x${H} with a piece held (${slug})`, 'held');
        if (shots) await p.screenshot({ path: `${shots}/turned-${W}x${H}.png` });
      }
      await c.close();
    }
    // ---- the shapes play rarely shows (LONG=1 or FULL=1): long names, extreme numbers, a full and an empty hand, a long and an empty Played list, no environment, no picture at all
    if (process.env.LONG || FULL) {
      const fs = require('fs'), edge = (...a) => execSync(`php -d display_errors=1 ${here}/pftable_edge_seed.php ${game} ${a.join(' ')}`).toString().trim();
      const EV = (process.env.EVIEWS || '1280x800,1024x768,844x390,390x664,320x568').split(','), slug = 'prairie-bison', name0 = sql(`SELECT name FROM creatures WHERE slug='${slug}'`);
      const LONGNAME = "Grandmother Thistledown's Thunderous Mountain Bison of the Snowpeak";
      const pics = ['png', 'svg'].map(x => `${game}/assets/img/ph/creature-${slug}.${x}`).filter(f => fs.existsSync(f));
      const CASES = [
        ['long', ['hand=7', 'piece=long', 'hist=40', 'hp=9999', 'max=9999', 'guard=999', 'fguard=999', 'bar=88888', 'barmax=99999'], { name: LONGNAME }],
        ['bare', ['hand=0', 'hist=0', 'noenv=1', 'hp=1', 'bar=0'], {}],
        ['hand1', ['hand=1'], {}], ['hand2', ['hand=2'], {}],
        ['nopic', [], { nopic: true }],
      ].filter(c => !process.env.ECASES || process.env.ECASES.split(',').includes(c[0]));
      try {
        for (const v of EV) for (const [tag, args, o] of CASES) {
          const [W, H] = v.split('x').map(Number), name = `${v} edge ${tag}`;
          sql(`UPDATE creatures SET size='large', name='${(o.name || name0).replace(/'/g, "''")}' WHERE slug='${slug}'`);
          if (o.nopic) pics.forEach(f => fs.renameSync(f, f + '.off'));
          const { c, p, errs, touch } = await open(W, H);
          seed('fight', 'small', 'no', slug); seed('midfight', '7', '3', 'soft'); if (args.length) edge(...args);
          await p.goto(base + '/adventure.php', { waitUntil: 'networkidle' }); await ready(p);
          if (o.nopic) for (let i = errs.length - 1; i >= 0; i--) if (/404|Failed to load resource/.test(errs[i])) errs.splice(i, 1);   // the picture taken away on purpose
          const a = await one(p, touch, errs, name, 'idle', { nopic: o.nopic });
          if (shots) await p.screenshot({ path: `${shots}/${v}-edge-${tag}-idle.png` });
          if (await tap(p, touch, p.locator('#pf-hand .pf-tile:not([aria-disabled="true"])').first())) {
            await p.waitForTimeout(1300);
            const b = await one(p, touch, errs, name, 'held', { nopic: o.nopic });
            if (shots) await p.screenshot({ path: `${shots}/${v}-edge-${tag}-held.png` });
            const moved = still(a, b); say(!moved.length, `${name}: nothing moves when a piece is picked`, moved.length ? '(' + moved.join(', ') + ')' : '');
          }
          await c.close();
          if (o.nopic) pics.forEach(f => fs.renameSync(f + '.off', f));
        }
      } finally { pics.forEach(f => { if (fs.existsSync(f + '.off')) fs.renameSync(f + '.off', f); }); sql(`UPDATE creatures SET name='${name0.replace(/'/g, "''")}' WHERE slug='${slug}'`); }
    }
  } finally { for (const s of Object.keys(orig)) sql(`UPDATE creatures SET size='${orig[s]}' WHERE slug='${s}'`); }
  await br.close();
  console.log(`pftable_layout: done, ${cases} cases, ${fails} failed`);
  process.exit(fails ? 1 : 0);
})();
