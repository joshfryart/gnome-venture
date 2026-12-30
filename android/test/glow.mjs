// A finger that plays the start of the game like a new gnome: it taps only what glows, and fights the first fight (tests/tapbot5.mjs is the big brother of this).
// play({ js, cmd, shot, until, secs, pictures }) goes on until the tour is at the step `until`. Answers { at, steps, taps, fight, helped, words }: `fight` = a fight was seen,
// `helped` = how often a touch did nothing and the button had to be pressed by script. `pictures`: a step => the name of the picture taken when it begins; "fight" => one in the middle of the fight.
const sleep = ms => new Promise(r => setTimeout(r, ms));

/** What a finger would go for now: { k: step, what, x, y, sig: how the screen looks }, or { k, wait: 1 }. */
const LOOK = `
  const seen = e => { if (!e || e.disabled || e.closest('.sending') || !e.getClientRects().length) return false; const s = getComputedStyle(e); return s.visibility !== 'hidden' && +s.opacity > .1; };
  const q = (s, r = document) => [...r.querySelectorAll(s)].find(seen);
  const strip = document.getElementById('w5strip'), scene = document.getElementById('t5');
  const k = scene ? scene.dataset.k : strip ? strip.dataset.k : document.querySelector('.w5w') ? 'welcome' : '';
  const out = (e, what, more = {}) => { window.__tap = e; const r = e.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2;
    return { k, what: what.trim().replace(/\\s+/g, ' ').slice(0, 40), x, y, ...more, sig: [location.pathname, k, what, Math.round(x), Math.round(y), more.sig || ''].join() }; };
  const pf = document.querySelector('#pfight.pf-flat');
  if (pf && window.PFFlat) {
    const { D, ui, busy } = window.PFFlat.state(), sig = 't' + D?.turn + (busy ? 'b' : '') + ui?.held + (ui?.plan ? 'p' : '') + D?.over, f = { fight: 1, sig };
    const end = q('#pff-sheet [data-act=retry]') || q('#pff-sheet [data-act=collect]'); if (end) return out(end, 'fight: ' + end.textContent, { fight: 1, end: 1, sig });
    if (document.querySelector('#pff-sheet')) { const x = q('#pff-sheet [data-act=close]'); return x ? out(x, 'fight: close', f) : { k, wait: 1 }; }
    if (busy) return { k, wait: 1, fight: 1 };
    if (ui.plan) { const b = q('.pff-go'); return b ? out(b, 'fight: ' + b.textContent, f) : { k, wait: 1 }; }
    const cells = [...pf.querySelectorAll('.lit')].filter(seen), held = pf.querySelector('.pff-h.held');
    if (ui.held !== null && cells.length) {
      const near = c => D.pcs.filter(o => Math.abs(o.x - c.dataset.x) + Math.abs(o.y - c.dataset.y) === 1).length;
      return out(cells.sort((a, b) => near(b) - near(a))[0], 'fight: a lit cell', f);
    }
    if (ui.held !== null && held && D.hand[ui.held].canflip) return out(held, 'fight: flip', { fight: 1, sig: sig + D.hand[ui.held].flip });
    const rank = b => ({ hurt: 3, charm: 3, heal: 1 }[D.hand[b.dataset.i].t] || 2) + (b.classList.contains('lead') ? 9 : 0);
    const pick = [...pf.querySelectorAll('.pff-h:not(.no)')].filter(seen).sort((a, b) => rank(b) - rank(a))[0] || q('.pff-go');
    return pick ? out(pick, 'fight: ' + (pick.getAttribute('aria-label') || pick.textContent), f) : { k, wait: 1 };
  }
  const fx = q('.mendfx'); if (fx) return out(q('.mendfx button, .mendfx a') || fx, 'mending show');
  if (scene || k === 'welcome') { const b = q('.t5-btn'); return b ? out(b, b.textContent) : { k, wait: 1 }; }
  if (!strip || document.querySelector('.tr5-auto')) return { k, wait: 1 };
  const hl = q('.w5hl'); if (hl) return out(hl, hl.getAttribute('aria-label') || hl.innerText || hl.className, { beds: hl.matches('.bed.is-ready') ? [...document.querySelectorAll('.bed.is-ready')].map(e => e.getBoundingClientRect()).map(r => [r.left + r.width / 2, r.top + r.height / 2]).filter(([x, y]) => x > 0 && y > 0 && x < innerWidth && y < innerHeight) : null, sig: hl.className });
  const go = q('#w5strip .w5-go') || q('main button.btn--go'); return go ? out(go, go.textContent) : { k, wait: 1 };`;

export async function play({ js, cmd, shot, until, secs, pictures = {} }) {
  const end = Date.now() + secs * 1000, r = { at: '', steps: 0, taps: 0, fight: false, helped: 0, words: [] };
  const touch = async pts => {   // one finger down at the first place, over the others, and up
    const ev = (type, p) => cmd('Input.dispatchTouchEvent', { type, touchPoints: p ? [{ x: p[0], y: p[1] }] : [] });
    await ev('touchStart', pts[0]);
    for (let i = 1; i < pts.length; i++) for (let s = 1; s <= 4; s++) { await ev('touchMove', [0, 1].map(n => pts[i - 1][n] + (pts[i][n] - pts[i - 1][n]) * s / 4)); await sleep(12); }
    await ev('touchEnd');
  };
  let sig = '', same = 0, moves = 0, lost = 0;
  while (Date.now() < end) {
    const o = await js(LOOK).then(v => (lost = 0, v)).catch(() => (lost++, { wait: 1 }));   // between two pages
    if (lost > 80) { r.stuck = `the phone stopped answering at "${r.at}"`; return r; }
    if (o.k && o.k !== r.at) { r.at = o.k; r.steps++; r.words.push(o.k); if (o.k === until) return r; await sleep(300); if (pictures[o.k] && o.k !== 'fight') await shot(pictures[o.k]); continue; }
    if (o.fight) r.fight = true;
    if (o.wait) { await js(`document.querySelector('.pff-go[data-act=skip]')?.click()`).catch(() => {}); await sleep(250); continue; }
    if (o.fight && ++moves === 4 || o.end && moves < 4) { moves = 4; if (pictures.fight) await shot(pictures.fight); }   // a few pieces are on the table
    same = o.sig === sig ? same + 1 : 0; sig = o.sig;
    if (same > 6) { r.stuck = `${o.k}: "${o.what}" does nothing`; return r; }
    r.taps++;
    if (same > 2) { r.helped++; await js(`for (const t of ['pointerdown','pointerup','click']) window.__tap?.dispatchEvent(t === 'click' ? new MouseEvent(t, { bubbles: true, cancelable: true }) : new PointerEvent(t, { bubbles: true, cancelable: true, pointerId: 1, clientX: ${o.x}, clientY: ${o.y} }))`).catch(() => {}); }
    else await touch(o.beds?.length > 1 ? o.beds : [[o.x, o.y]]).catch(() => {});
    await sleep(o.fight ? 250 : 600);
  }
  return r;
}
