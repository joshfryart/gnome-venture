// Landscape-phone puzzle fight mockups: fills the page from one fight snapshot (taken from the real game, new rules) and fits the board to its seat.
// URL: ?s=idle|held|planned  &c=owl|snail (owl = 5x5, snail = 3x3)
(function () {
  var q = new URLSearchParams(location.search), st = q.get('s') || 'idle', cr = q.get('c') || 'owl';
  var F = {
    owl: { n: 5, dir: 'assets/owl/', name: 'Frost Owl Regent', sub: 'lv 14 · wary · hand 3', kind: 'Two turns', yv: 0, ym: 109, fg: 0, hp: 52, hm: 60, g: 0,
      aim: 'Slam: hits you for 2', aim2: 'then Rime Talon 3', dmg: '2', aimico: 'assets/ico-hurt-s.png', env: ['Rain', 'Wind'], hintn: 3, wear: 'Hoe Hook 18/20',
      pcs: [[3, 2, 'pc0'], [2, 3, 'pc1'], [4, 3, 'pc2'], [0, 0, 'pc3', 1, 'you'], [3, 4, 'pc4'], [3, 0, 'pc5', 2, 'foe'], [1, 0, 'pc6'], [4, 0, 'pc7'], [0, 2, 'pc8'], [0, 4, 'pc9']],
      lit: [[1, 1], [2, 1], [2, 2], [1, 3], [4, 2]], plan: [2, 2], aimc: [4, 1],
      hand: ['Dodge', 'Swing', 'Pierce', 'Swing', 'Jab'],
      card: ['Dodge · Guard 10', 'Blocks 10 damage until your next turn. Stays 3 rounds.'],
      planTx: '<b>Its aim now hits you for 0</b> · fires Bramble.<br>No effect on the creature.',
      played: [['env', 'Env', 'Bramble'], ['env', 'Env', 'Mud'], ['foe', 'Owl', 'Frost Beak · −2 hp'], ['env', 'Env', 'Bramble: you −6 hp'], ['you', 'You', 'Hoe Hook · 7 hurt'], ['foe', 'Owl', 'Sun'], ['env', 'Env', 'Bramble'], ['env', 'Env', 'Sun'], ['foe', 'Owl', 'Ice Glare'], ['foe', 'Owl', '+6 hp']] },
    snail: { n: 3, dir: 'assets/snail/', name: 'Garden Snail', sub: 'lv 1 · gentle · hand 3', kind: '', yv: 10, ym: 42, fg: 8, hp: 48, hm: 60, g: 0,
      aim: 'Slime Trail: guard 4', aim2: 'fires Sun', dmg: '4', aimico: 'assets/ico-guard-s.png', env: ['Mud'], hintn: 3, wear: 'Hoe Hook 18/20',
      pcs: [[1, 1, 'pc0']], lit: [[0, 1], [2, 1], [1, 0], [1, 2]], plan: [2, 1], aimc: [0, 0],
      hand: ['Dodge', 'Swing', 'Cool Shower', 'Hoe Hook', 'Swing'],
      card: ['Dodge · Guard 10', 'Blocks 10 damage until your next turn. Stays 3 rounds.'],
      planTx: '<b>Guard 10 for you</b> · links to Sun: fires Sun x2.<br>No effect on the creature.',
      played: [['env', 'Env', 'Sun'], ['you', 'You', 'Double Swing · −7 hp'], ['you', 'You', '+10 charm'], ['foe', 'Snail', '−5 hp'], ['env', 'Env', 'Rain'], ['you', 'You', '+6 hp'], ['you', 'You', '+9 hp'], ['foe', 'Snail', 'Path-Hog Glide']] }
  }[cr];
  var $ = function (s) { return document.querySelector(s); }, $$ = function (s) { return Array.prototype.slice.call(document.querySelectorAll(s)); };
  var el = function (t, c, h) { var e = document.createElement(t); if (c) e.className = c; if (h != null) e.innerHTML = h; return e; };
  document.body.classList.add('s-' + st, 'c-' + cr);
  var set = function (k, v) { $$('[data-f="' + k + '"]').forEach(function (e) { e.innerHTML = v; }); };
  set('name', F.name); set('sub', F.sub); set('kind', F.kind); if (!F.kind) $$('.rulebox').forEach(function (e) { e.hidden = true; }); set('aim', F.aim); set('aim2', F.aim2); set('dmg', F.dmg);
  set('yield', F.yv + '/' + F.ym); set('hp', F.hp + '/' + F.hm); set('fg', F.fg); set('g', st === 'planned' ? 10 : F.g); set('hintn', F.hintn); set('wear', F.wear);
  set('card1', F.card[0]); set('card2', F.card[1]); set('plan', F.planTx);
  $$('[data-w="yield"]').forEach(function (e) { e.style.width = (100 * F.yv / F.ym) + '%'; });
  $$('[data-w="hp"]').forEach(function (e) { e.style.width = (100 * F.hp / F.hm) + '%'; });
  $$('.guard').forEach(function (e) { var b = e.querySelector('b'); if (b && b.textContent === '0') e.classList.add('zero'); });
  $$('[data-img="foe"]').forEach(function (e) { e.src = F.dir + 'foe.png'; });
  $$('[data-img="aim"]').forEach(function (e) { e.src = F.aimico; });
  // environment's next pieces
  $$('[data-list="env"]').forEach(function (box) { F.env.forEach(function (n) { box.appendChild(el('button', 'envp tap', n + '<span class="pips"><i></i><i></i><i></i></span>')); }); });
  // played list, newest first
  $$('[data-list="played"]').forEach(function (ol) { F.played.forEach(function (r) { ol.appendChild(el('li', r[0], '<b>' + r[1] + '</b>' + r[2])); }); });
  // hand
  $$('[data-list="hand"]').forEach(function (box) { F.hand.forEach(function (n, i) { var t = el('button', 'tile tap' + (i === 0 ? ' pick' : ''), '<img class="pix" alt="' + n + '" src="' + F.dir + 'hand' + i + '.png">'); box.appendChild(t); }); });
  // board
  var bd = $('.board'), N = F.n, parts = [];
  for (var r = 0; r < N; r++) for (var c = 0; c < N; c++) { var ce = el('div', 'cell' + ((r + c) % 2 ? ' alt' : '')); bd.appendChild(ce); parts.push({ e: ce, c: c, r: r, k: 'cell' }); }
  F.lit.forEach(function (p) { var e = el('div', 'cell lit'); bd.appendChild(e); parts.push({ e: e, c: p[0], r: p[1], k: 'cell' }); });
  var am = el('div', 'cell aim'); am.style.background = 'none'; bd.appendChild(am); parts.push({ e: am, c: F.aimc[0], r: F.aimc[1], k: 'cell' });
  F.pcs.forEach(function (p) { var im = el('img', 'pc'); im.src = F.dir + p[2] + '.png'; im.alt = ''; bd.appendChild(im); parts.push({ e: im, c: p[0], r: p[1], k: p[3] ? 'last' : 'pc' });
    if (p[3]) { var n = el('span', 'pc-n ' + p[4], p[3]); bd.appendChild(n); parts.push({ e: n, c: p[0], r: p[1], k: 'n' }); } });
  var pl = el('img', 'pc plan'); pl.src = F.dir + 'hand0.png'; pl.alt = ''; bd.appendChild(pl); parts.push({ e: pl, c: F.plan[0], r: F.plan[1], k: 'pc' });
  var R = 0.674;   // the tilted board: a cell is 0.674 as high as it is wide (the game's 38 degree table)
  function fit() {
    var seat = $('.seat'), cs = getComputedStyle(seat), w = seat.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight), h = seat.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
    var cw = Math.floor(Math.min((w - 14) / N, (h - 16) / (N * R), 104)), ch = Math.round(cw * R);
    bd.style.width = cw * N + 'px'; bd.style.height = ch * N + 'px';
    parts.forEach(function (p) { var s = p.e.style, x = p.c * cw, y = p.r * ch;
      if (p.k === 'cell') { s.left = x + 'px'; s.top = y + 'px'; s.width = cw + 'px'; s.height = ch + 'px'; }
      else if (p.k === 'n') { s.left = x + cw - 14 + 'px'; s.top = y - 6 + 'px'; }
      else { var k = p.k === 'last' ? 1.148 : 1.074, kh = p.k === 'last' ? 1.236 : 1.18, pw = cw * k, ph = ch * kh; s.width = pw + 'px'; s.height = ph + 'px'; s.left = x + (cw - pw) / 2 + 'px'; s.top = y + (ch - ph) / 2 + 'px'; } });
    document.documentElement.dataset.board = cw * N + 'x' + ch * N;
  }
  fit(); addEventListener('resize', fit); addEventListener('load', fit);
})();
