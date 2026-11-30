// 2.9.89 Sights v2 slice 9: the one-move puzzle in a real Chromium. The Sight card shows a mini board drawn with the fight's pieces, tapping a piece (a legal move)
// sends the normal Sight form, the result card says how it went. On a landscape phone with the dock (915x412), a tall phone (430x900) and a computer (1280x800);
// 44 px targets, the keyboard, reduced motion, and the page with no script (a plain list of buttons).
//   node tests/sights_puzzle.js BASE GAMEDIR [SHOTDIR]   (tests/sights_puzzle.sh sets it up; tests/sights_puzzle.php GAMEDIR setup arranges each walk)
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const path = require('path');
const fs = require('fs');
const [base, game, shots] = process.argv.slice(2);
let fails = 0;
const ck = (what, cond, extra) => { if (cond) console.log('ok   ' + what); else { console.log('FAIL ' + what + (extra !== undefined ? '  ' + JSON.stringify(extra) : '')); fails++; } };
const setup = () => JSON.parse(execFileSync('php', ['-d', 'session.save_path=/tmp', path.join(__dirname, 'sights_puzzle.php'), game, 'setup']).toString().trim().split('\n').pop());
const shot = async (p, name) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.screenshot({ path: path.join(shots, name + '.png') }); } };
(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }).catch(() => chromium.launch({ args: ['--no-sandbox'] }));
  const runs = [[915, 412, true, 'win', 'no-preference', 'tap'], [430, 900, true, 'miss', 'reduce', 'tap'], [1280, 800, false, 'win', 'no-preference', 'key']];
  for (const [w, h, touch, aim, motion, how] of runs) {
    const tag = `[${w}x${h}]`;
    const c = await b.newContext({ viewport: { width: w, height: h }, hasTouch: touch, isMobile: touch, reducedMotion: motion });
    const p = await c.newPage(); const errs = []; p.on('pageerror', e => errs.push(String(e)));
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    const sp = setup();
    ck(tag + ' a walk beside a ready puzzle Sight', sp && sp.slug && sp.labels.length === 3, sp);
    await p.goto(base + '/adventure.php?sg=1&sgs=' + encodeURIComponent(sp.slug), { waitUntil: 'networkidle' });
    await p.waitForSelector('form.spz.spz-live', { timeout: 8000 }).catch(() => null);
    const r = await p.evaluate(() => {
      const f = document.querySelector('form.spz'), bd = f && f.querySelector('.spz-board'), gap = f && f.querySelector('.spz-gap');
      const box = el => { if (!el) return null; const q = el.getBoundingClientRect(); return { x: q.x, y: q.y, w: q.width, h: q.height }; };
      const btns = f ? Array.from(f.querySelectorAll('button.spz-move')).map(x => box(x)) : [];
      return { live: !!(f && f.classList.contains('spz-live')), canv: bd ? bd.querySelectorAll('canvas.spz-cv').length : 0, hand: f ? f.querySelectorAll('canvas.spz-hcv').length : 0,
        board: box(bd), gap: box(gap), btns, vw: innerWidth, sw: document.documentElement.scrollWidth, label: bd ? bd.getAttribute('aria-label') : '' };
    });
    ck(tag + ' the card shows the mini board: 8 pieces drawn by the fight renderer and the gap', r.live && r.canv === 8 && r.gap && r.gap.w > 20, r);
    ck(tag + ' the hand: 3 pieces, each a button of at least 44 px', r.hand === 3 && r.btns.length === 3 && r.btns.every(q => q.h >= 44 && q.w >= 44), r.btns);
    ck(tag + ' the board fits the window (no sideways scroll)', r.board && r.board.x >= 0 && r.board.x + r.board.w <= r.vw + 1 && r.sw <= r.vw + 1, r);
    ck(tag + ' the board says what the gap needs (screen readers)', /gap\. .*(knob|hole)/.test(r.label || ''), r.label);
    const btnSel = await p.evaluate(() => { const f = document.querySelector('form.spz'); const bb = f ? f.querySelector('.spz-board') : null; if (bb && bb.scrollIntoView) bb.scrollIntoView({ block: 'center' }); return 1; });
    await p.waitForTimeout(300);
    await shot(p, `card-${w}x${h}`);
    const pickIdx = aim === 'win' ? sp.right : (sp.right + 1) % 3;
    const btn = p.locator(`form.spz button.spz-move[value="${pickIdx}"]`);
    await btn.scrollIntoViewIfNeeded();
    if (how === 'key') { await btn.focus(); await Promise.all([p.waitForNavigation({ timeout: 10000 }).catch(() => null), p.keyboard.press('Enter')]); }
    else await Promise.all([p.waitForNavigation({ timeout: 10000 }).catch(() => null), btn.tap()]);
    await p.waitForLoadState('networkidle'); await p.waitForTimeout(700);
    const res = await p.evaluate(() => { const d = document.querySelector('#hubpop-tsightres'); return d ? { open: d.open, text: d.innerText } : null; });
    ck(tag + ' ' + (how === 'key' ? 'Enter on' : 'tapping') + ' a piece sends the move; the result card says ' + (aim === 'win' ? 'it fits (full share)' : 'half a share and which piece fit'), res && res.open && (aim === 'win' ? /it fits/.test(res.text) : /half a share/.test(res.text) && res.text.includes('"' + sp.labels[sp.right] + '" was the piece that fit')), res);
    await shot(p, `result-${w}x${h}`);
    ck(tag + ' no page errors', errs.length === 0, errs);
    await c.close();
  }
  // no script: the board is hidden, the hand is a plain list of buttons that still plays
  {
    const c = await b.newContext({ viewport: { width: 430, height: 900 }, javaScriptEnabled: false });
    const p = await c.newPage();
    await p.goto(base + '/login.php'); await p.fill('input[name=username]', 'sprout'); await p.fill('input[name=password]', 'TestPass123!');
    await Promise.all([p.waitForNavigation(), p.press('input[name=password]', 'Enter')]);
    const sp = setup();
    await p.goto(base + '/adventure.php?sg=1&sgs=' + encodeURIComponent(sp.slug));
    const r = await p.evaluate(() => { const f = document.querySelector('form.spz'); return f ? { board: getComputedStyle(f.querySelector('.spz-board')).display, btns: Array.from(f.querySelectorAll('button.spz-move')).map(x => x.innerText.trim()) } : null; });
    ck('[no script] the board is hidden and the moves are a plain list of buttons with the Sight\'s choices', r && r.board === 'none' && r.btns.length === 3 && r.btns.join('|').includes(sp.labels[0]), r);
    await shot(p, 'nojs-430x900');
    await Promise.all([p.waitForNavigation(), p.click(`form.spz button.spz-move[value="${sp.right}"]`)]);
    const t = await p.evaluate(() => { const d = document.querySelector('#hubpop-tsightres'); return d ? d.innerText : ''; });
    ck('[no script] a button plays the move: the result card', /it fits/.test(t), t.slice(0, 200));
    await c.close();
  }
  await b.close();
  console.log('sights_puzzle: done');
  process.exit(fails ? 1 : 0);
})();
