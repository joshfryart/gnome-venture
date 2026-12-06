// Desktop puzzle fight mockups: fills the page from fight snapshots taken from the real game (2.9.99, new rules) and fits the board to its seat.
// URL: ?c=owl|boar|snail (creature)  &b=5|4 (board 5x5 / 4x4)  &h=5|8 (hand)  &s=idle|held|planned     or as a hash: #owl-5-8-held
(function () {
  var hp = location.hash.replace('#', '').split('-'), q = new URLSearchParams(location.search || (hp.length === 4 ? 'c=' + hp[0] + '&b=' + hp[1] + '&h=' + hp[2] + '&s=' + hp[3] : '')), st = q.get('s') || 'idle', cr = q.get('c') || 'owl', N = +(q.get('b') || 5) === 4 ? 4 : 5, HN = Math.max(1, Math.min(8, +(q.get('h') || 5)));
  var C = {
    owl: { dir: 'assets/owl/', wh: [225, 202], name: 'Frost Owl Regent', who: 'Owl', sub: 'lv 14 · wary · hand 3', kind: 'Two turns', yv: 0, ym: 109, fg: 0, hp: 52, hm: 60,
      aim: 'Slam: hits you for 2', aim2: 'then Rime Talon 3', dmg: '2', aimico: 'assets/ico-hurt-s.png', env: ['Rain', 'Wind'],
      played: [['env', 'Env', 'Bramble'], ['env', 'Env', 'Mud'], ['foe', 'Owl', 'Frost Beak · −2 hp'], ['env', 'Env', 'Bramble: you −6 hp'], ['you', 'You', 'Hoe Hook · 7 hurt'], ['foe', 'Owl', 'Sun'], ['env', 'Env', 'Bramble'], ['env', 'Env', 'Sun'], ['foe', 'Owl', 'Ice Glare'], ['foe', 'Owl', '+6 hp'], ['you', 'You', 'Dodge · guard 10'], ['env', 'Env', 'Rain'], ['foe', 'Owl', 'Rime Talon · −3 hp'], ['you', 'You', 'Swing · 10 hurt']] },
    boar: { dir: 'assets/boar/', wh: [328, 198], name: 'Wild Boar', who: 'Boar', sub: 'lv 21 · wary · hand 3', kind: '', yv: 0, ym: 115, fg: 0, hp: 30, hm: 60,
      aim: 'Boar Rush: hits you for 30', aim2: 'fires Bramble', dmg: '30', aimico: 'assets/ico-hurt-s.png', env: ['Bramble', 'Wind'],
      played: [['env', 'Env', 'Bramble'], ['env', 'Env', 'Bramble'], ['foe', 'Boar', '−14 hp · Double Swing'], ['foe', 'Boar', '−11 hp'], ['you', 'You', '+7 hp'], ['env', 'Env', 'Mud'], ['foe', 'Boar', 'Thornburst · −12 hp'], ['you', 'You', '+6 hp'], ['you', 'You', 'Hoe Hook · 7 hurt'], ['env', 'Env', 'Wind'], ['foe', 'Boar', 'Tusk · −9 hp'], ['you', 'You', 'Dodge · guard 10']] },
    snail: { dir: 'assets/snail/', wh: [250, 201], name: 'Garden Snail', who: 'Snail', sub: 'lv 1 · gentle · hand 3', kind: '', yv: 10, ym: 42, fg: 8, hp: 48, hm: 60,
      aim: 'Slime Trail: guard 4', aim2: 'fires Sun', dmg: '4', aimico: 'assets/ico-guard-s.png', env: ['Mud'],
      played: [['env', 'Env', 'Sun'], ['you', 'You', 'Double Swing · −7 hp'], ['you', 'You', '+10 charm'], ['foe', 'Snail', '−5 hp'], ['env', 'Env', 'Rain'], ['you', 'You', '+6 hp'], ['you', 'You', '+9 hp'], ['foe', 'Snail', 'Path-Hog Glide'], ['env', 'Env', 'Rain'], ['foe', 'Snail', '−5 hp'], ['you', 'You', '+6 hp']] }
  }[cr] || null;
  var B = {
    5: { dir: 'assets/owl/', pcs: [[3, 2, 'pc0'], [2, 3, 'pc1'], [4, 3, 'pc2'], [0, 0, 'pc3', 1, 'you'], [3, 4, 'pc4'], [3, 0, 'pc5', 2, 'foe'], [1, 0, 'pc6'], [4, 0, 'pc7'], [0, 2, 'pc8'], [0, 4, 'pc9']],
      lit: [[1, 1], [2, 1], [2, 2], [1, 3], [4, 2]], plan: [2, 2], aimc: [4, 1] },
    4: { dir: 'assets/boar/', pcs: [[1, 1, 'pc0'], [3, 1, 'pc1'], [2, 0, 'pc2'], [0, 2, 'pc3', 1, 'you'], [2, 3, 'pc4', 2, 'foe'], [0, 0, 'pc5'], [2, 2, 'pc6'], [0, 3, 'pc7']],
      lit: [[1, 0], [3, 0], [0, 1], [2, 1], [1, 2], [3, 2], [1, 3], [3, 3]], plan: [1, 2], aimc: [3, 2] }
  }[N];
  var HAND = ['Dodge', 'Swing', 'Pierce', 'Swing', 'Jab', 'Dodge', 'Swing', 'Pierce'].slice(0, HN);
  var CARD = ['Dodge · Guard 10', 'Blocks 10 damage until your next turn. Stays 3 rounds.'], PLAN = '<b>Its aim now hits you for 0</b> · fires Bramble.<br>No effect on the creature.';
  var ME = [141, 188];
  var $ = function (s) { return document.querySelector(s); }, $$ = function (s) { return Array.prototype.slice.call(document.querySelectorAll(s)); };
  var el = function (t, c, h) { var e = document.createElement(t); if (c) e.className = c; if (h != null) e.innerHTML = h; return e; };
  document.body.classList.add('s-' + st, 'c-' + cr, 'b-' + N, 'h-' + HN);
  var set = function (k, v) { $$('[data-f="' + k + '"]').forEach(function (e) { e.innerHTML = v; }); };
  set('name', C.name); set('sub', C.sub); set('kind', C.kind); set('aim', C.aim); set('aim2', C.aim2); set('dmg', C.dmg);
  set('yield', C.yv + '/' + C.ym); set('hp', C.hp + '/' + C.hm); set('fg', C.fg); set('g', st === 'planned' ? 10 : 0); set('hintn', 3);
  set('card1', CARD[0]); set('card2', CARD[1]); set('plan', PLAN);
  $$('[data-w="yield"]').forEach(function (e) { e.style.width = (100 * C.yv / C.ym) + '%'; });
  $$('[data-w="hp"]').forEach(function (e) { e.style.width = (100 * C.hp / C.hm) + '%'; });
  $$('.guard').forEach(function (e) { var b = e.querySelector('b'); if (b && b.textContent === '0') e.classList.add('zero'); });
  $$('[data-img="foe"]').forEach(function (e) { e.src = C.dir + 'foe.png'; });
  $$('[data-img="aim"]').forEach(function (e) { e.src = C.aimico; });
  $$('[data-list="env"]').forEach(function (box) { C.env.forEach(function (n) { box.appendChild(el('button', 'envp tap', n + '<span class="pips"><i></i><i></i><i></i></span>')); }); });
  $$('[data-list="played"]').forEach(function (ol) { C.played.forEach(function (r) { ol.appendChild(el('li', r[0], '<b>' + r[1] + '</b>' + r[2])); }); });
  $$('[data-list="hand"]').forEach(function (box) { HAND.forEach(function (n, i) { box.appendChild(el('button', 'tile tap' + (i === 0 ? ' pick' : ''), '<img class="pix" alt="' + n + '" src="assets/hand' + i + '.png">')); }); });
  // board
  var bd = $('.board'), parts = [];
  for (var r = 0; r < N; r++) for (var c = 0; c < N; c++) { var ce = el('div', 'cell' + ((r + c) % 2 ? ' alt' : '')); bd.appendChild(ce); parts.push({ e: ce, c: c, r: r, k: 'cell' }); }
  B.lit.forEach(function (p) { var e = el('div', 'cell lit'); bd.appendChild(e); parts.push({ e: e, c: p[0], r: p[1], k: 'cell' }); });
  var am = el('div', 'cell aim'); bd.appendChild(am); parts.push({ e: am, c: B.aimc[0], r: B.aimc[1], k: 'cell' });
  B.pcs.forEach(function (p) { var im = el('img', 'pc'); im.src = B.dir + p[2] + '.png'; im.alt = ''; bd.appendChild(im); parts.push({ e: im, c: p[0], r: p[1], k: p[3] ? 'last' : 'pc' });
    if (p[3]) { var n = el('span', 'pc-n ' + p[4], p[3]); bd.appendChild(n); parts.push({ e: n, c: p[0], r: p[1], k: 'n' }); } });
  var pl = el('img', 'pc plan'); pl.src = 'assets/hand0.png'; pl.alt = ''; bd.appendChild(pl); parts.push({ e: pl, c: B.plan[0], r: B.plan[1], k: 'plan' });
  var R = 0.662;   // the tilted board: a cell is 0.662 as high as it is wide (measured in the game)
  var probe = el('div'); probe.style.cssText = 'position:absolute;visibility:hidden;height:0;pointer-events:none'; document.body.appendChild(probe);
  var px = function (v, k) { probe.style.width = 'var(' + k + ')'; return probe.getBoundingClientRect().width || v; };   // a CSS length (clamp, vw) in px
  function fit() {
    var seat = $('.seat'), cs = getComputedStyle(seat), w = seat.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight), h = seat.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
    var cap = px(150, '--cellmax'), cw = Math.floor(Math.min((w - 20) / (N + .22), (h - 29) / ((N + .36) * R), cap)), ch = Math.round(cw * R);   // room for the frame and for the tabs that stick out of the outer cells
    bd.style.width = cw * N + 'px'; bd.style.height = ch * N + 'px';
    parts.forEach(function (p) { var s = p.e.style, x = p.c * cw, y = p.r * ch;
      if (p.k === 'cell') { s.left = x + 'px'; s.top = y + 'px'; s.width = cw + 'px'; s.height = ch + 'px'; }
      else if (p.k === 'n') { s.left = x + cw - 16 + 'px'; s.top = y - 8 + 'px'; }
      else if (p.k === 'plan') { var w2 = cw * 1.17, h2 = w2 * 150 / 168; s.width = w2 + 'px'; s.height = h2 + 'px'; s.left = x + (cw - w2) / 2 + 'px'; s.top = y + (ch - h2) / 2 - ch * .12 + 'px'; }
      else { var k = p.k === 'last' ? 1.2 : 1.17, kh = p.k === 'last' ? 1.33 : 1.306, pw = cw * k, ph = ch * kh; s.width = pw + 'px'; s.height = ph + 'px'; s.left = x + (cw - pw) / 2 + 'px'; s.top = y + (ch - ph) / 2 + 'px'; } });
    // hand: one size for every piece, smaller when the row is short of room
    $$('.hand').forEach(function (hd) { var room = hd.clientWidth - 6 * (HN - 1) - 8, t = Math.floor(Math.min(px(120, '--tilemax'), room / HN, (hd.clientHeight - 8) * 168 / 150)); document.body.style.setProperty('--tile', t + 'px'); });
    // layout A: the actors stand in the gutters beside the board: one height, the largest both fit at
    var gm = $('.g-me .spot');
    if (gm) { var g = (seat.clientWidth - cw * (N + .22) - 20) / 2 - 30, a = Math.floor(Math.min(px(200, '--actmax'), g / (C.wh[0] / C.wh[1]), g / (ME[0] / ME[1])));
      document.body.style.setProperty('--act', a + 'px'); document.body.style.setProperty('--gut', Math.floor((seat.clientWidth - cw * (N + .22) - 20) / 2) + 'px'); }
    var tl = $('.tile'), ac = $('.actor');
    document.documentElement.dataset.board = cw * N + 'x' + ch * N; document.documentElement.dataset.cell = cw + 'x' + ch;
    document.documentElement.dataset.tile = tl ? Math.round(tl.getBoundingClientRect().width) + 'x' + Math.round(tl.getBoundingClientRect().height) : ''; document.documentElement.dataset.act = ac ? Math.round(ac.getBoundingClientRect().height) : '';
  }
  addEventListener('hashchange', function () { location.reload(); });
  fit(); fit(); addEventListener('resize', function () { fit(); fit(); }); addEventListener('load', function () { fit(); fit(); });
})();
