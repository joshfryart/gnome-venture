// Live playtest bot (tools/livebot). Plays the real site in a phone-sized Chromium as a guest garden (no account, no password; the game
// deletes a guest garden after its idle hours), slowly, like one player, and writes a bug report. Never touches a real account.
//   node tools/livebot/livebot.js [--base URL] [--out DIR] [--actions N] [--pace MS] [--seed N] [--show]
// Defaults: base https://www.gnomeventure.ca, out livebot-out, 220 actions (page loads + button presses), pace 2000 ms between actions.
// Exit code 0 when the run finished (bugs or not; they are in the report), 2 when it could not start a guest garden, 3 when the host's bot shield
// challenged it (it never tries to get past one), 1 on a crash.
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const arg = (k, d) => { const i = process.argv.indexOf('--' + k); return i > 0 ? process.argv[i + 1] : d; };
const BASE = String(arg('base', 'https://www.gnomeventure.ca')).replace(/\/$/, '');
const OUT = arg('out', 'livebot-out');
const MAX_ACTIONS = +arg('actions', 220);
const PACE = +arg('pace', 2000);
const SHOW = process.argv.includes('--show');   // open a visible browser window so you can watch it play
let seed = +arg('seed', Date.now() % 100000);
const SEED0 = seed;
const rnd = () => { seed = (seed * 1103515245 + 12345) % 2147483648; return seed / 2147483648; };
const HOST = new URL(BASE).host;

// Never open these (account, admin, money for real, the guest -> account switch, pages a guest cannot use anyway).
const DENY_PAGES = /\/(admin\/|install|logout|register|login|mainlogin|forgot|reset|verify|unsub|sso_|account|community|feedback|market|pals\.php|report|mentor|trek|fair|show|gotm|tend|modtools|guest\.php)/i;
// Never press a form whose do= is one of these (destructive, account, or a long trip away that strands the run).
const DENY_DO = new Set(['rename', 'switch', 'dismiss', 'delete', 'reset', 'save', 'undo', 'remove', 'abandon', 'cancel', 'restore', 'install', 'sell_all',
  'clear', 'logout', 'password', 'email', 'delete_account', 'block', 'unblock', 'theme', 'set_region', 'travel', 'dest_forget', 'dest_opts', 'pm_end',
  'critter_rename', 'unupgrade', 'crew_recall', 'pal_recall', 'stamp_clear', 'uncellar', 'cellar', 'dig', 'heap_out', 'skip', 'later', 'reroll',
  'register', 'convert', 'pfd_toggle', 'pfd_auto', 'pfd_quick', 'pulse', 'home_sleep', 'camp_sleep', 'inn_pay']);
const ROAD_DO = /^(start|continue|explore|trail_|gather|sight|camp|wander)/;
// The web host's bot shield (a challenge page, e.g. wsidchk / failedChecks=webdriverCheck). The bot never tries to get past it: it stops and says so.
const SHIELD = /wsidchk|failedChecks=|captcha|cf-challenge|\/cdn-cgi\/challenge/i;
const DENY_LABEL = /delete|reset|log ?out|sign ?up|join|register|sell all|abandon|forget|rename|unsubscribe|report|leave|quit|give up|clear/i;

fs.mkdirSync(path.join(OUT, 'shots'), { recursive: true });
const issues = new Map();   // key -> {kind, where, text, n, shot}
const hard = new Map();     // buttons a real tap could not reach: label|page -> {where, label, why, n}
const guestOnly = new Set(); // pages that showed the guest "needs an account" card (normal for a guest, not a bug)
const log = [];
let actions = 0, presses = 0, server5xx = 0, shots = 0, shield = false;
const pagesSeen = new Set();
let where = 'start';
const note = (s) => { const line = new Date().toISOString().slice(11, 19) + ' ' + s; log.push(line); console.log(line); };
const sleep = (ms) => new Promise(r => setTimeout(r, ms));
const pause = () => sleep(PACE * (0.75 + rnd() * 0.5));

async function issue(p, kind, text) {
  text = String(text).replace(/\s+/g, ' ').trim().slice(0, 300);
  const page = where.replace(/[?#].*$/, '');
  const key = kind + '|' + page + '|' + text.replace(/\d+/g, 'N').slice(0, 120);
  const it = issues.get(key);
  if (it) { it.n++; return; }
  const rec = { kind, where, text, n: 1, shot: null };
  issues.set(key, rec);
  note('ISSUE ' + kind + ' at ' + where + ': ' + text);
  if (p && shots < 40) { shots++; rec.shot = 'shots/' + shots + '.png'; await p.screenshot({ path: path.join(OUT, rec.shot) }).catch(() => { rec.shot = null; }); }
}

async function check(p, status) {
  where = p.url().replace('https://' + HOST, '').replace('http://' + HOST, '') || '/';
  pagesSeen.add(where.replace(/\?.*$/, ''));
  const guestCard = await p.locator('.guestcard img[alt*="key" i], .guestcard .lp-jeffface').count().catch(() => 0) > 0 && /gnomes with an account/i.test(await p.locator('main').innerText().catch(() => ''));
  if (guestCard) { guestOnly.add(where.replace(/#.*$/, '')); note('guest-only page: ' + where); return; }
  if (status >= 500) { server5xx++; await issue(p, 'server error ' + status, 'page answered ' + status); }
  else if (status >= 400) await issue(p, 'http ' + status, 'page answered ' + status);
  const st = await p.evaluate(() => {
    const html = document.documentElement.innerHTML;
    const php = [...html.matchAll(/<b>(Fatal error|Warning|Notice|Deprecated|Parse error)<\/b>:\s*([^<]{0,200})/g)].map(m => m[1] + ': ' + m[2]);
    if (/Something went wrong/i.test(document.body ? document.body.innerText : '')) php.push('Something went wrong (game error page)');
    const errs = [...document.querySelectorAll('.flash.err, .ml.err.new')].map(e => e.innerText.trim()).filter(Boolean);
    const main = document.querySelector('main');
    const empty = !!main && main.innerText.trim().length < 30 && !main.querySelector('canvas, img, svg, #pfb-board');
    const broken = [...document.images].filter(i => i.complete && i.naturalWidth === 0 && i.getAttribute('src') && !i.getAttribute('src').startsWith('data:')).map(i => i.getAttribute('src'));
    return { php, errs, empty, broken };
  }).catch(() => ({ php: [], errs: [], empty: false, broken: [] }));
  for (const t of st.php) await issue(p, 'php error', t);
  for (const t of st.errs) note('game said no: ' + t.slice(0, 140));   // refusals are normal play; listed in the log, not as bugs
  if (st.empty) await issue(p, 'empty page', 'main area has almost no content');
  for (const s of st.broken.slice(0, 5)) await issue(p, 'broken image', s);
}

async function go(p, url) {
  if (actions >= MAX_ACTIONS) return false;
  actions++;
  await pause();
  const r = await p.goto(url.startsWith('http') ? url : BASE + url, { waitUntil: 'load', timeout: 45000 }).catch(e => { note('load failed ' + url + ': ' + e.message.split('\n')[0]); return null; });
  if (!r) { where = url; await issue(null, 'page did not load', url); return false; }
  await p.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await check(p, r.status());
  return true;
}

// Press one form's button the way a player would (real click, the page's own script runs). Returns true when something was pressed.
async function press(p, formSel, label) {
  if (actions >= MAX_ACTIONS) return false;
  actions++; presses++;
  await pause();
  const before = p.url();
  let status = 200;
  const onResp = (r) => { if (r.request().isNavigationRequest() && r.frame() === p.mainFrame()) status = r.status(); };
  p.on('response', onResp);
  note('press "' + label + '" on ' + where);
  const btn = p.locator(formSel + ' [data-lbbtn]').first();
  let failed = null;
  const nav = p.waitForNavigation({ timeout: 15000 }).catch(() => {});
  await btn.click({ timeout: 6000 }).catch(e => { failed = e.message; });
  if (failed) {
    // a player's tap would not reach it (covered by something, off screen, not visible): note why, then send the form the way its button would
    const m = failed.match(/<[^>]{1,160}>[^\n]{0,40}intercepts pointer events|element is not visible|element is outside of the viewport|not stable|not attached/);
    const why = m ? m[0].replace(/\s+/g, ' ').slice(0, 200) : failed.split('\n').slice(0, 3).join(' ').slice(0, 200);
    const pg = where.replace(/[?#].*$/, '');
    const k = label.replace(/\d+/g, 'N') + '|' + pg;
    const h = hard.get(k); if (h) h.n++; else hard.set(k, { where, label, why, n: 1 });
    note('tap could not reach "' + label + '" (' + why.slice(0, 90) + '); sending the form');
    const sent = await p.evaluate((s) => { const f = document.querySelector(s); const b = f && f.querySelector('[data-lbbtn]'); if (!f) return false; try { f.requestSubmit(b && b.type !== 'button' ? b : undefined); } catch (e) { f.submit(); } return true; }, formSel).catch(() => false);
    if (!sent) note('form gone before it could be sent');
  }
  await nav;
  await p.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  p.off('response', onResp);
  where = before.replace(/^https?:\/\/[^/]+/, '') + ' [' + label + ']';
  await check(p, status);
  return true;
}

// Forms in the page a player could press now, minus the deny lists. Marks each with data-lbform=N and its button with data-lbbtn.
async function forms(p) {
  return p.evaluate(({ denyDo, denyLabel, denyPages }) => {
    const dl = new RegExp(denyLabel, 'i'), dp = new RegExp(denyPages, 'i');
    document.querySelectorAll('[data-lbform]').forEach(f => f.removeAttribute('data-lbform'));
    document.querySelectorAll('[data-lbbtn]').forEach(f => f.removeAttribute('data-lbbtn'));
    const out = [];
    [...document.querySelectorAll('main form, .box form')].forEach((f, i) => {
      if ((f.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
      if (f.enctype === 'multipart/form-data' || f.querySelector('input[type=password], input[type=email], input[type=file]')) return;
      const action = f.getAttribute('action') || location.pathname;
      if (dp.test(action)) return;
      const btn = [...f.querySelectorAll('button, input[type=submit]')].find(b => !b.disabled && b.offsetParent !== null && (b.type || 'submit') !== 'button');
      if (!btn) return;
      const label = (btn.innerText || btn.value || '').trim().replace(/\s+/g, ' ').slice(0, 60);
      const doEl = f.querySelector('[name=do]'), act = f.querySelector('[name=act]');
      const doV = (btn.name === 'do' ? btn.value : (doEl ? doEl.value : (act ? act.value : ''))) || '';
      if (denyDo.includes(doV) || dl.test(label) || f.closest('[data-confirm]') || btn.hasAttribute('data-confirm')) return;
      // fill what a player must fill: numbers to their minimum or 1, empty required text with a plain word, first real option of a select
      f.querySelectorAll('input[type=number]').forEach(n => { if (!n.value) n.value = n.min || '1'; });
      f.querySelectorAll('input[type=text][required], input:not([type])[required]').forEach(t => { if (!t.value) t.value = 'Sprout'; });
      f.querySelectorAll('select[required]').forEach(s => { if (!s.value) { const o = [...s.options].find(o => o.value && !o.disabled); if (o) s.value = o.value; } });
      f.querySelectorAll('textarea[required]').forEach(t => { if (!t.value) t.value = 'Hello'; });
      f.setAttribute('data-lbform', String(i)); btn.setAttribute('data-lbbtn', '1');
      out.push({ do: doV, sel: 'form[data-lbform="' + i + '"]', sig: action.replace(/\?.*$/, '') + '|' + doV + '|' + label.replace(/\d+/g, 'N'), label: label || doV || 'button' });
    });
    return out;
  }, { denyDo: [...DENY_DO], denyLabel: DENY_LABEL.source, denyPages: DENY_PAGES.source }).catch(() => []);
}

async function links(p) {
  return p.evaluate(() => [...document.querySelectorAll('a[href]')].map(a => a.href)).catch(() => []);
}

// ---- phase 1: a guest garden -------------------------------------------------------------------------------------------------
async function startGuest(p) {
  if (!await go(p, '/guest.php')) return false;
  const b = p.locator('main form button', { hasText: /guest garden/i }).first();
  if (!await b.count()) { await issue(p, 'no guest start', (await p.locator('main').innerText().catch(() => '')).slice(0, 200)); return false; }
  actions++; await pause();
  note('start a guest garden');
  await Promise.all([p.waitForNavigation({ timeout: 30000 }).catch(() => {}), b.click()]);
  await p.waitForLoadState('networkidle', { timeout: 8000 }).catch(() => {});
  await check(p, 200);
  if (/guest\.php/.test(p.url())) { await issue(p, 'no guest start', (await p.locator('main').innerText().catch(() => '')).slice(0, 200)); return false; }
  // a welcome / first steps flow: press its forward button until it lets go
  for (let i = 0; i < 6 && /welcome|firstweek|tour/.test(p.url()); i++) {
    const f = await forms(p); if (!f.length) break;
    await press(p, f[f.length - 1].sel, f[f.length - 1].label);
  }
  return true;
}

// ---- phase 2: walk the pages a player can reach, pressing each new kind of button once -------------------------------------
async function explore(p, budget) {
  const stop = actions + budget;
  const queue = ['/index.php', '/garden.php', '/inventory.php', '/kitchen.php', '/crafting.php', '/jobs.php', '/puzzles.php', '/puzzlebox.php', '/here.php', '/town.php', '/world.php', '/gnome.php'];
  const seenKey = new Set(), pressed = new Set();
  while (queue.length && actions < stop && actions < MAX_ACTIONS) {
    const u = queue.shift();
    let url; try { url = new URL(u, BASE); } catch (e) { continue; }
    if (url.host !== HOST || !/\.php$/.test(url.pathname) || DENY_PAGES.test(url.pathname)) continue;
    const key = url.pathname + url.search.replace(/=\d+/g, '=N');
    if (seenKey.has(key)) continue;
    seenKey.add(key);
    if (!await go(p, url.pathname + url.search)) continue;
    for (const h of await links(p)) queue.push(h);
    // press at most 2 new kinds of button here, then come back to the page for the next link
    let n = 0;
    for (const f of await forms(p)) {
      if (n >= 2 || actions >= stop) break;
      if (ROAD_DO.test(f.do) || /adventure|landmark|delve|lair/.test(url.pathname)) continue;   // roads are the road phase's job (a walk started here strands the rest of the tour)
      if (pressed.has(f.sig)) continue;
      pressed.add(f.sig); n++;
      await press(p, f.sel, f.label);
      if (n < 2 && actions < stop) { if (!await go(p, url.pathname + url.search)) break; }
    }
  }
  note('explore done: ' + seenKey.size + ' page kinds');
}

// ---- phase 3: set off on a road, walk it, play any fight to its end ---------------------------------------------------------
// Walk order on a trail map, as tools/bots/lib/acts.php learned it: arrive > walk to the way on > next stretch > continue > tap the farthest tile.
const WALK_ORDER = ['trail_arrive', 'trail_walkon', 'trail_next', 'continue'];
const ROAD_SKIP = /^(trail_back|trail_stance|trail_wander|trail_stay|trail_prev|trail_camp|trail_mapscrap|trail_chalk|trail_toll|gather|sight|start|explore_back|explore_road|local|repair_drop)/;
async function road(p, budget) {
  const stop = actions + budget;
  let fights = 0, moves = 0, setoffs = 0, idle = 0, lastUrl = '';
  const tries = new Map();   // sig -> times pressed with no change
  const st0 = async () => p.evaluate(() => {
    const pfi = document.getElementById('pfi'); const d = document.getElementById('pf-data');
    let data = null; try { data = d ? JSON.parse(d.textContent) : null; } catch (e) {}
    return { intro: !!(pfi && !pfi.hidden), pre: !!document.getElementById('pfv-pre'), board: !!document.getElementById('pfb-board'), data,
      end: !!document.getElementById('pf-end') || !!document.getElementById('pfv-res'), path: location.pathname,
      sig: location.href + '|' + (document.querySelector('main') ? document.querySelector('main').innerText.length : 0) };
  }).catch(() => ({}));
  await go(p, '/adventure.php');
  while (actions < stop && actions < MAX_ACTIONS) {
    const st = await st0();
    if (st.sig === lastUrl) idle++; else idle = 0;
    lastUrl = st.sig;
    if (idle >= 6) { note('road: nothing changes after 6 tries, giving up the road'); break; }
    if (st.intro) { actions++; const nx = p.locator('#pfi .pfi-done:visible, #pfi .pfi-next:visible').first(); if (await nx.count()) await nx.click().catch(() => {}); else await p.keyboard.press('Escape'); await sleep(500); continue; }
    if (st.pre) { actions++; await pause(); fights++; note('fight ' + fights + ' starts'); await Promise.all([p.waitForNavigation({ timeout: 15000 }).catch(() => {}), p.click('#pfv-go').catch(() => {})]); await check(p, 200); continue; }
    if (st.board && st.data && !st.data.won && !st.end) {
      actions++; await sleep(900 + rnd() * 600);
      const hand = p.locator('#pf-hand .pf-tile:not(.pfv-off)');
      if (await hand.count()) { await hand.nth(Math.floor(rnd() * await hand.count())).click({ timeout: 4000 }).catch(() => {}); await sleep(350); }
      const lit = p.locator('.pfb-lit'); if (await lit.count()) { await lit.nth(Math.floor(rnd() * await lit.count())).click({ timeout: 4000 }).catch(() => {}); await sleep(300); }
      const g = p.locator('#pf-go');
      if (await g.count() && await g.isEnabled().catch(() => false)) {
        await Promise.all([p.waitForResponse(r => r.request().method() === 'POST', { timeout: 12000 }).catch(() => null), g.click({ timeout: 4000 }).catch(() => {})]);
        await sleep(700);
        const cw = p.locator('#pf-go'); if (await cw.count() && /sure|anyway|still/i.test(await cw.innerText().catch(() => ''))) await cw.click({ timeout: 4000 }).catch(() => {});
        moves++; idle = 0; lastUrl = '';
      } else { const ps = p.locator('#pf-pass'); if (await ps.count()) { await ps.click({ timeout: 4000 }).catch(() => {}); await sleep(500); } else await go(p, '/adventure.php'); }
      continue;
    }
    if ((st.board && st.data && st.data.won) || st.end) {
      note('fight over: ' + ((st.data && st.data.won) || 'result card'));
      const cont = (await forms(p))[0];
      if (cont) await press(p, cont.sel, cont.label); else await go(p, '/adventure.php');
      continue;
    }
    if (/adventure|landmark/.test(st.path || '')) {
      const f = (await forms(p)).filter(x => !ROAD_SKIP.test(x.do) && !/sleep|nap|camp|turn back/i.test(x.label) && (tries.get(x.sig) || 0) < 2);
      let pick = null;
      for (const d of WALK_ORDER) { pick = f.find(x => x.do === d); if (pick) break; }
      if (!pick) { const gos = f.filter(x => x.do === 'trail_go'); if (gos.length) pick = gos[gos.length - 1]; }
      if (!pick) pick = f.find(x => !/^trail_/.test(x.do));   // a road event or problem: its first choice
      if (pick) { tries.set(pick.sig, (tries.get(pick.sig) || 0) + 1); await press(p, pick.sel, pick.label); continue; }
    }
    // not walking: set off on the first open way from the stop (the compass list of ways on)
    if (setoffs >= 4) break;
    if (!await go(p, '/here.php?o=routes')) break;
    const way = (await forms(p)).filter(x => x.do === 'start' && !/closed/i.test(x.label));
    if (!way.length) { note('no road to set off on from here'); break; }
    setoffs++;
    const w = way[Math.floor(rnd() * way.length)];
    await press(p, w.sel, w.label);
  }
  note('road done: ' + setoffs + ' roads, ' + fights + ' fights, ' + moves + ' moves');
  return { fights, moves, setoffs };
}
async function press2(p, sel, label) {   // press a form found by a selector (not from forms())
  await p.evaluate((s) => { const f = document.querySelector(s); const b = f && f.querySelector('button'); if (b) b.setAttribute('data-lbbtn', '1'); }, sel).catch(() => {});
  return press(p, sel, label);
}

// ---- phase 4: the garden loop (plant, water, harvest, whatever the garden offers) ---------------------------------------------
async function garden(p, budget) {
  const stop = actions + budget;
  while (actions < stop && actions < MAX_ACTIONS) {
    if (!await go(p, '/garden.php')) break;
    const f = await forms(p);
    if (!f.length) break;
    const pick = f[Math.floor(rnd() * f.length)];
    await press(p, pick.sel, pick.label);
  }
}

function report(meta) {
  const list = [...issues.values()];
  const byKind = {};
  for (const i of list) byKind[i.kind] = (byKind[i.kind] || 0) + 1;
  const md = [];
  md.push('# Gnome Venture live bot report', '');
  md.push(`Site ${BASE} (${meta.version || 'version not seen'}), ${new Date().toISOString().slice(0, 16).replace('T', ' ')} UTC, seed ${SEED0}.`);
  md.push(`Played as a guest garden. ${actions} actions (${presses} button presses), ${pagesSeen.size} pages, ${meta.road.setoffs || 0} roads, ${meta.road.fights} fights (${meta.road.moves} moves).`, '');
  if (shield) md.push('**Stopped: the web host\'s bot shield challenged the bot** (it checks for an automated browser). The bot does not try to get past it. Ask the host to let it through, or run it from your own computer.', '');
  if (!list.length) md.push(shield ? 'No bugs found before it stopped.' : '**No bugs found.**', '');
  else {
    md.push(`**${list.length} problems found**: ` + Object.entries(byKind).map(([k, n]) => `${n} ${k}`).join(', ') + '.', '');
    md.push('| # | Kind | Where | What | Times |', '|---|---|---|---|---|');
    list.forEach((i, n) => md.push(`| ${n + 1} | ${i.kind} | \`${i.where.replace(/\|/g, '/')}\` | ${i.text.replace(/\|/g, '/')}${i.shot ? ` (${i.shot})` : ''} | ${i.n} |`));
    md.push('');
  }
  if (hard.size) {
    md.push(`**Buttons a tap could not reach** (${hard.size}; the bot sent the form instead. Check by hand: something may cover the button on a phone):`, '');
    md.push('| Button | Where | Why | Times |', '|---|---|---|---|');
    for (const h of hard.values()) md.push(`| ${h.label.replace(/\|/g, '/')} | \`${h.where.replace(/\|/g, '/')}\` | ${h.why.replace(/\|/g, '/').replace(/</g, '&lt;')} | ${h.n} |`);
    md.push('');
  }
  if (guestOnly.size) md.push('Guest-only cards seen (normal for a guest, not bugs): ' + [...guestOnly].map(x => '`' + x + '`').join(', ') + '.', '');
  md.push('<details><summary>Pages visited</summary>', '', [...pagesSeen].sort().join(', '), '', '</details>', '');
  fs.writeFileSync(path.join(OUT, 'report.md'), md.join('\n'));
  fs.writeFileSync(path.join(OUT, 'issues.json'), JSON.stringify(list, null, 1));
  fs.writeFileSync(path.join(OUT, 'log.txt'), log.join('\n'));
  if (process.env.GITHUB_STEP_SUMMARY) fs.appendFileSync(process.env.GITHUB_STEP_SUMMARY, md.join('\n') + '\n');
  console.log('\n' + md.join('\n'));
}

(async () => {
  const b = await chromium.launch({ headless: !SHOW, args: ['--no-sandbox'] }).catch(() => chromium.launch({ executablePath: '/opt/pw-browsers/chromium', args: ['--no-sandbox'] }));
  const ctx = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, userAgent: undefined });
  const ua = (await (await ctx.newPage()).evaluate(() => navigator.userAgent)).replace('HeadlessChrome', 'Chrome') + ' GnomeVentureLiveBot/1';
  await ctx.close();
  const c2 = await b.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, userAgent: ua });
  const p = await c2.newPage();
  p.on('dialog', d => { note('dialog dismissed: ' + d.message().slice(0, 100)); d.dismiss().catch(() => {}); });   // a confirm box means "are you sure": always say no
  p.on('pageerror', e => issue(null, 'script error', String(e.message || e)));
  p.on('console', m => { if (m.type() === 'error' && !/favicon|Failed to load resource/i.test(m.text())) issue(null, 'console error', m.text()); });
  p.on('response', r => { const u = r.url(); if (SHIELD.test(u)) { if (!shield) note('the host\'s bot shield challenged the bot: ' + u.replace(/^https?:\/\/[^/]+/, '').slice(0, 120)); shield = true; actions = MAX_ACTIONS; return; } if (u.includes(HOST) && r.status() >= 400 && !r.request().isNavigationRequest() && !/favicon/.test(u)) issue(null, 'missing file ' + r.status(), u.replace(/^https?:\/\/[^/]+/, '')); });
  p.on('requestfailed', r => { const u = r.url(); if (u.includes(HOST) && !/favicon/.test(u) && !/ERR_ABORTED/.test(r.failure()?.errorText || '')) issue(null, 'request failed', u.replace(/^https?:\/\/[^/]+/, '') + ' ' + (r.failure()?.errorText || '')); });
  const meta = { road: { fights: 0, moves: 0 } };
  note(`live bot: ${BASE}, ${MAX_ACTIONS} actions, pace ${PACE} ms, seed ${SEED0}`);
  if (!await startGuest(p)) { report(meta); await b.close(); process.exit(shield ? 3 : 2); }
  meta.version = await p.evaluate(() => (document.querySelector('footer, .footer, [role=contentinfo]')?.innerText.match(/v\d+\.\d+\.\d+/) || [''])[0]).catch(() => '');
  const watchdog = setInterval(() => { if (server5xx >= 5) { note('5 server errors: stopping to be gentle'); actions = MAX_ACTIONS; } }, 1000);
  await explore(p, Math.round(MAX_ACTIONS * 0.45));
  await garden(p, Math.round(MAX_ACTIONS * 0.1));
  meta.road = await road(p, MAX_ACTIONS);
  clearInterval(watchdog);
  report(meta);
  await b.close();
  process.exit(0);
})().catch(e => { console.log('crash: ' + (e.stack || e)); try { report({ road: { fights: 0, moves: 0 } }); } catch (x) {} process.exit(1); });
