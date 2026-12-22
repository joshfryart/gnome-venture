  // ================= v1 (2.6.74 stage C): state, texts and drawing helpers. Ported from the approved demo (tools/pfdemo_v1/app.js); the texts mirror claude/design-board-strategy.md, "Player-facing terrain text".
  var V1 = data.v1 || {}, PREV = data.prev || null, phase = 'now', terOver = {}, movedBack = {}, usedGone = {}, leavingUsed = {}, flashEnv = null, flashIds = {}, aimHide = false, stepNow = 0, stepNote = '', aimLive = null;
  var ENV = !!V1.env, ENVD = data.env || { next: [] }, envLit = {}, slideIds = {}, fadeIds = {}, fxPop = null, stripRem = [], stripNew = false, stripBad = false, lastLegend = '';
  if (willReplay) (data.gone || []).forEach(function (g) { if (g.fnew) hiddenIds[g.id] = true; });   // 2.6.986: a creature piece put down AND used up this turn shows at its own step, not from the first frame
  // T12 (2.6.95): the week-1 rules as the view resolved them (a fight under way keeps its own: 2.6.94 fights carry set-aside, must-link, the pass button, the once-a-turn flip, Teamwork, Wind and Mud)
  var MUSTL = V1.must === undefined || !!V1.must, ASIDE = V1.aside === undefined || !!V1.aside, FREEP = !!V1.freepass, FLIP1 = V1.flip1 === undefined || !!V1.flip1, TEAM = (V1.team2 || 1) > 1, ONE = !!V1.onebar, AIMT = !!V1.aimtot, NOWM = !!V1.nowm;
  var TRACK = !!data.track && root.classList.contains('pf-track'), trackOpen = false;   // 3.0.09 the Turn track (Josh: mockup 4): the round chip is a three-step track, each step's chips sit with it (pftable.css)
  var YIELD = data.yieldw || 'Yield';   // the creature's bar in a new-rule fight (PF_YIELD in pfboard.php sends it); a 2.6.94 fight keeps its health and charm bars
  var ONETIP = 'The ' + YIELD + ' bar: both ways to win fill it. Hurt pieces fill it red, Charm pieces fill it pink. When it is full the creature yields: with more charm than hurt you win it over for a better reward, otherwise it backs off. Guard and Heal keep you alive meanwhile. Great creatures cannot be charmed.';
  var flipBusy = false, wrapObs = null, wrapEl = null, fitTW = 0, fitTH = 0;
  var costOk = false, planFree = false, COSTW = !!data.costwarn;   // 2.7.01 costly cell: End turn asked once (costOk); a lit spot that costs nothing was open for the placed piece (planFree); the ask is on (first fights)
  var planQ = null, offMsg = '', popEl = null, sheetEl = null, rowEl = document.getElementById('pfv-row'), legendEl = document.getElementById('pfv-legend'), flipBtn = document.getElementById('pf-flip');
  /* 2.8.80 (Josh): the times of the replay are set for 1x; 2x keeps the old (2.8.77 1x) times; 1.25x is the 1x time / 1.25. T1(ms at 1x, ms at 2x). */
  function T1(ms1x, ms2x) { return SPD >= 2 ? ms2x : ms1x / SPD; }
  var SPD = 1, banMs = 1450, ban1 = 2350, RF = 1; try { var sp0 = window.localStorage.getItem('pfvspd'); SPD = sp0 === '2' ? 2 : sp0 === '1.25' ? 1.25 : sp0 === '0' ? 0 : 1; if (sp0 === null && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) SPD = 0; } catch (e) {}   // 2.6.96: reduced motion with no speed chosen = skip (the player's own choice wins)
  var FOETAG = { quick: 'Quick: it plays one more piece this turn', evade: 'Evade: your next hit on it misses', bash: 'Bash: adds its guard to its next hit', poison: 'Poison: 2 ticks on your health',
    trip: 'Trip: you draw 1 fewer next round', heal: 'Heal: empties some of its Yield bar', thorns: 'Thorns: hitting its guard pricks you', hold: 'Hold: this guard lasts a turn longer', pierce: 'Pierce: ignores your guard' };
  var EVN = { sunbeam: 'Sunbeam', creep: 'Bramble creep', puddle: 'Puddle', gust: 'Gust', thorn: 'Thorn burst' }, EVW = { sunbeam: 'sunny', creep: 'bramble', puddle: 'mud', gust: 'push', thorn: 'burst' };
  var EVG = { sunbeam: 'sun', creep: 'br', puddle: 'mud', gust: 'gust', thorn: 'thorn' }, EVT = { sunbeam: 'sun', creep: 'br', puddle: 'mud' }, GRN = { sun: 'Sunny patch', br: 'Bramble', mud: 'Mud' }, ROT = { R: 0, B: 90, L: 180, T: 270 };
  var SRCI = { tool: '🔧', pal: '🐾', crop: '🌾', craft: '🔨', region: '🗺️', knack: '✨', calling: '🎓' };
  var SVG = {
    sun: '<circle cx="8" cy="8" r="3.2" fill="currentColor"/><path d="M8 1v2.4M8 12.6V15M1 8h2.4M12.6 8H15M3 3l1.7 1.7M11.3 11.3L13 13M13 3l-1.7 1.7M4.7 11.3L3 13" stroke="currentColor" stroke-width="1.6" fill="none"/>',
    br: '<path d="M2 13C5 11 6 6 9 5s4-2 5-3" stroke="currentColor" stroke-width="1.8" fill="none"/><path d="M5 10l-3-2M7 7L5 3M10 5l3 3M12 3l-1-2" stroke="currentColor" stroke-width="1.6" fill="none"/>',
    mud: '<path d="M1 5c2-2 3 2 5 0s3 2 5 0 3 1 4 0M1 9c2-2 3 2 5 0s3 2 5 0 3 1 4 0M1 13c2-2 3 2 5 0s3 2 5 0 3 1 4 0" stroke="currentColor" stroke-width="1.6" fill="none"/>',
    gust: '<path d="M2 8h10M8 3.5L12.5 8 8 12.5" stroke="currentColor" stroke-width="2.2" fill="none"/>',
    thorn: '<path d="M8 0l1.8 5L15 3l-3 4.6L16 9l-4.6 1L13 15l-4.2-3L8 16l-1-4-4 3 1.6-5L0 9l4-1.4L1 3l5.2 2z" fill="currentColor"/>',
    rain: '<path d="M4.4 9.2A2.9 2.9 0 0 1 4.9 3.6a3.6 3.6 0 0 1 6.9 1.1 2.5 2.5 0 0 1-.5 4.5z" stroke="currentColor" stroke-width="1.5" fill="none"/><path d="M5 11.2v2.6M8 11v3.4M11 11.2v2.6" stroke="currentColor" stroke-width="1.6" fill="none"/>',
    wind: '<path d="M1.5 5.5h8.2a2 2 0 1 0-2-2" stroke="currentColor" stroke-width="1.7" fill="none"/><path d="M1.5 8.6h11.2a2 2 0 1 1-2 2" stroke="currentColor" stroke-width="1.7" fill="none"/><path d="M1.5 11.7h5.5" stroke="currentColor" stroke-width="1.7" fill="none"/>',
    env: '<path d="M1 13.5l4.6-7.6 3 4.6 2-2.9L15 13.5z" fill="currentColor"/><circle cx="12" cy="3.6" r="1.8" fill="currentColor"/>',
    aim: '<circle cx="8" cy="8" r="5.2" stroke="currentColor" stroke-width="1.8" fill="none"/><circle cx="8" cy="8" r="1.6" fill="currentColor"/><path d="M8 0v3.4M8 12.6V16M0 8h3.4M12.6 8H16" stroke="currentColor" stroke-width="1.8"/>',
    win: '<path d="M8 1l2.1 4.4 4.8.6-3.5 3.3.9 4.7L8 11.7 3.7 14l.9-4.7L1.1 6l4.8-.6z" fill="currentColor"/>',   // 2.7.01 help sheet: its own mark for each row (Chains, Guard and Flip all used the gust arrow)
    chain: '<rect x="1" y="5" width="7" height="6" rx="3" stroke="currentColor" stroke-width="1.8" fill="none"/><rect x="8" y="5" width="7" height="6" rx="3" stroke="currentColor" stroke-width="1.8" fill="none"/>',
    guard: '<path d="M8 1l6 2.2v4.3c0 3.6-2.6 6.2-6 7.5-3.4-1.3-6-3.9-6-7.5V3.2z" stroke="currentColor" stroke-width="1.7" fill="none"/>',
    flip: '<path d="M4 2v11M1.5 10.5L4 13l2.5-2.5M12 14V3M9.5 5.5L12 3l2.5 2.5" stroke="currentColor" stroke-width="1.8" fill="none"/>',
    num: '<path d="M5.5 1.5L4 14.5M12 1.5l-1.5 13M1.5 5.5h13M1 10.5h13" stroke="currentColor" stroke-width="1.7" fill="none"/>',
    combo: '<path d="M1 12l4-4 3 3 6-8" stroke="currentColor" stroke-width="2" fill="none"/><circle cx="14" cy="3" r="1.6" fill="currentColor"/>',
    quake: '<path d="M1 12h14M3 12l2-5 3 3 2-6 3 8" stroke="currentColor" stroke-width="1.7" fill="none"/>',   // 2.7.55 Tremor
    spring: '<path d="M8 1.5C6 5 4 7 4 9.5a4 4 0 0 0 8 0C12 7 10 5 8 1.5z" stroke="currentColor" stroke-width="1.6" fill="none"/><path d="M6.4 10a1.8 1.8 0 0 0 1.8 1.6" stroke="currentColor" stroke-width="1.4" fill="none"/>',   // 2.7.55 Spring
    aoe: '<path d="M8 0l1.6 4.6L14 2.2l-2.4 4.4L16 8l-4.4 1.4L14 13.8l-4.4-2.4L8 16l-1.6-4.6L2 13.8l2.4-4.4L0 8l4.4-1.4L2 2.2l4.4 2.4z" fill="currentColor"/>'   // 2.7.55 boss AOE
  };
  function esc(x) { return String(x).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function svg(k, rot) { return '<svg viewBox="0 0 16 16" aria-hidden="true"' + (rot ? ' class="pfv-r' + rot + '"' : '') + '>' + SVG[k] + '</svg>'; }
  function svgEl(k, rot) { var h = document.createElement('span'); h.innerHTML = svg(k, 0); var el = h.firstChild; if (rot) el.style.transform = 'rotate(' + rot + 'deg)'; return el; }
  function pc100(x) { return Math.round(x * 100) + '%'; }
  function times(x) { return x === 2 ? 'double' : x === 3 ? 'triple' : x === 1 ? 'as normal' : '×' + x; }
  // ---- 2.6.75 ENVIRONMENT PIECES (design-board-strategy.md, "Sim 5"): a third player that puts pieces on the board. Texts and numbers come from the fight's own rule values (V1).
  var EK = { sun: { n: 'Sun', s: 'Sun', c: '#ffd65a', h: 46, i: 'sun' }, bramble: { n: 'Bramble', s: 'Bramble', c: '#7ab55c', h: 105, i: 'br' }, rain: { n: 'Rain', s: 'Rain', c: '#6db4d0', h: 200, i: 'rain' },
    wind: { n: 'Wind', s: 'Wind', c: '#c3cde0', h: 220, i: 'wind' }, mud: { n: 'Mud', s: 'Mud', c: '#a67c52', h: 28, i: 'mud' }, thorn: { n: 'Thornburst', s: 'Thorn', c: '#ff6a4a', h: 8, i: 'thorn' },
    quake: { n: 'Tremor', s: 'Tremor', c: '#b39a7a', h: 34, i: 'quake' }, spring: { n: 'Spring', s: 'Spring', c: '#5fd3b8', h: 165, i: 'spring' } };   // 2.7.55: large and boss fights only
  var DIRW = { L: 'left', R: 'right', T: 'up', B: 'down' }, DXY = { L: [-1, 0], R: [1, 0], T: [0, -1], B: [0, 1] };
  var ENAME = { Sun: 'sun', Bramble: 'bramble', Rain: 'rain', Wind: 'wind', Mud: 'mud', Thornburst: 'thorn', Tremor: 'quake', Spring: 'spring' };
  (data.gone || []).forEach(function (g) { if (g.by === 'env' && !g.kind) g.kind = ENAME[g.n] || 'mud'; });   // an older save: no kind on a piece that left
  function envKind(k) { return EK[k] || EK.mud; }
  function envBadge(kind) {
    return { sun: '×' + (V1.sun || 2), bramble: '−' + pc100(V1.bramble || 0), rain: '+' + pc100(V1.rain || 0), mud: '−' + pc100(V1.mud || 0), thorn: '−' + pc100(V1.thorn || 0), quake: '↓' + (V1.quake || 2), spring: '+' + pc100(V1.spring || 0.1) }[kind] || '';
  }
  function envText(kind, life) {
    var who = 'Goes to whoever fires it: you or the creature.', lf = life ? ' It goes after ' + life + ' rounds.' : '', N = (V1.limit || 3);
    var T = {
      sun: { l: ['Fire it in your chain: your pieces in that chain count ' + times(V1.sun || 2) + ' (damage, charm, guard and healing).'], chip: '×' + (V1.sun || 2) + ' for the chain' },
      bramble: { l: ['Fire it in your chain: ' + (ONE ? 'it adds ' + pc100((V1.bramble || 0) * (V1.br_foe || 1)) + ' of the ' + YIELD + ' bar' : 'the creature loses ' + pc100((V1.bramble || 0) * (V1.br_foe || 1)) + ' of its health') + '. If the creature fires it, you lose ' + pc100(V1.bramble || 0) + ' of yours. Guard does not help.'], chip: '−' + pc100(V1.bramble || 0) + ' to the other side' },
      rain: { l: ['Fire it in your chain: you get guard worth ' + pc100(V1.rain || 0) + ' of your health. If the creature fires it, it gets the guard.'], chip: 'guard' },
      wind: { l: ['Fire it in your chain: the piece its arrow points at slides one cell along the arrow, if that cell is free.'], chip: 'pushes a piece' },
      quake: { l: ['Fire it in your chain: up to ' + (V1.quake || 2) + ' of the creature\u2019s pieces touching it fall off the board after the chain. If the creature fires it, yours fall. Only in fights with large creatures and bosses.'], chip: 'knocks off ' + (V1.quake || 2) },
      spring: { l: ['Fire it in your chain: you recover ' + pc100(V1.spring || 0.1) + ' of your health. If the creature fires it, its ' + YIELD + ' bar empties ' + pc100(V1.spring || 0.1) + '. Only in fights with large creatures and bosses.'], chip: '+' + pc100(V1.spring || 0.1) + ' for whoever fires it' },
      mud: { l: ['Nothing links to it, so chains stop here. A piece next to it counts ' + pc100(V1.mud || 0) + ' less.' + lf], chip: 'no links, −' + pc100(V1.mud || 0) + ' next to it' },
      thorn: { l: ['Fire it in your chain and you lose ' + pc100(V1.thorn || 0) + ' of your health. ' + (ONE ? 'The ' + YIELD + ' bar takes ' : 'The creature loses ') + pc100((V1.thorn || 0) * (V1.th_foe || 1)) + ' when the creature fires it. Link around it, or make the creature run into it.'], chip: '−' + pc100(V1.thorn || 0) + ' to you, −' + pc100((V1.thorn || 0) * (V1.th_foe || 1)) + ' to the creature' }
    }[kind];
    if (!T) return null;
    if (kind !== 'mud' && lf) T.l.push(lf.trim());
    return { n: envKind(kind).n, g: envKind(kind).i, l: T.l, who: who, chip: T.chip };
  }
  function envTurnText() {
    var n = ENVD.n || V1.envn || 2;
    return { n: 'Environment turn', g: 'env', l: ['Every round goes: you, the creature, then the environment.',
      'On its turn the environment puts ' + (n === 1 ? 'a piece' : n + ' pieces') + ' on the board. The pieces shown as NEXT are the ones it places at the end of this round, the left one first.',
      'The environment drops its pieces on empty spots away from the action, with nothing next to them, to keep fights varied. Place next to one to link to it. Its pieces belong to nobody. Link to one and it fires in your chain, for you. The creature can do the same.',
      'They count for the chain like any piece: a chain of ' + (V1.limit || 3) + ' or more uses them up.'], who: 'Same rules for you and the creature.' };
  }
  function envTurnNote() { var n = ENVD.n || V1.envn || 2; return 'Environment turn. It puts ' + (n === 1 ? 'its piece' : 'its ' + n + ' pieces') + ' on the board. Nothing fires on its turn.'; }
  function envTurnSub() { var n = ENVD.n || V1.envn || 2; return 'the environment places ' + (n === 1 ? 'a piece' : n + ' pieces') + ', not the creature'; }
  // 2.6.76: notices (Quick, a lost turn, a trip, the opening): short plain words for the banner, the message line and the row
  /** after 2.6.96 (owner: "Enemy is getting random plays"): the creature's step says whether it plays the aim you saw, picks again, or had none */
  function foeNote(fn) {
    var a = PREV && PREV.aim, rp = data.replay || [];
    if (rp.some(function (e) { return e.note === 'slow'; })) return 'The ' + fn + ' loses its turn.';
    if (!a) return 'The ' + fn + ' showed no aim: it looks for a spot now.';
    if (data.reaim) return 'The ' + fn + ' cannot play its aim (' + a.n + '): its cell was taken or it no longer fits there. It picks again.';
    return 'The ' + fn + ' plays its aim, ' + a.n + ', on the marked cell.' + (rp.some(function (e) { return e.note === 'quick'; }) ? ' Quick: then a second piece.' : '');
  }
  var SPAWNW = 'put out for the creature by the board: it had fewer than 2 pieces out';
  function spawnPiece() { return (data.pcs || []).filter(function (p) { return p.spawn; })[0] || null; }
  /** the piece the board puts out for the creature (pfb_spawn): its own last step of the replay, with a line, instead of a wiggle after it */
  function spawnStep(tt) {
    var sp = hideSpawn ? spawnPiece() : null; if (!sp || data.won) return tt;
    playTimers.push(setTimeout(function () { hideSpawn = false; animateSpawn = true; flashIds = {}; fxPop = null; stepNow = 1; stepNote = 'The board puts out ' + sp.n + ' for the ' + (data.foe || 'creature') + ' (it had under 2 pieces out). Its chain can use it next turn.'; render(); animateSpawn = false; }, tt));
    return tt + T1(1350 * RF, 950 * RF);
  }
  function foeSub() { var q = (data.replay || []).filter(function (e) { return e.note === 'quick' || e.note === 'slow'; })[0]; return q ? (q.note === 'slow' ? 'loses its turn' : (q.n ? q.n + ': ' : '') + 'Quick, plays a second piece') : ''; }
  function meSub() { return data.tripped ? 'Tripped: you drew 1 fewer piece' : (data.opened && root.dataset.turn === '1' ? 'the ' + (data.foe || 'creature') + ' opened with ' + data.opened + ' piece' + (data.opened === 1 ? '' : 's') : ''); }
  /** a piece drawn on a canvas: the vector icons above, painted with Path2D */
  function glyph(g, k, x, y, size, col) {
    var re = /<(circle|path)([^>]*)\/>/g, m, sc = size / 16;
    g.save(); g.translate(x, y); g.scale(sc, sc); g.fillStyle = col; g.strokeStyle = col; g.lineCap = 'round'; g.lineJoin = 'round';
    while ((m = re.exec(SVG[k]))) {
      var a = m[2], at = function (n) { var q = new RegExp(' ' + n + '="([^"]*)"').exec(' ' + a.trim()); return q ? q[1] : null; }, pp;
      if (m[1] === 'circle') { pp = new Path2D(); pp.arc(+at('cx'), +at('cy'), +at('r'), 0, 7); } else pp = new Path2D(at('d'));
      if (at('fill') === 'none') { g.lineWidth = +at('stroke-width') || 1.6; g.stroke(pp); } else g.fill(pp);
    }
    g.restore();
  }
  /** an environment piece: the parts kit's piece (so the edges and knobs are the real ones) in its own colour, a dark disc with the kind's icon, and a dashed cream frame no player piece has */
  function envCv(P, p, size) {
    if (P.env) return P.env({ size: size, kind: p.kind, edges: p.e });   // the v48 kit draws the environment piece itself (glyph, stitch, crisp)
    var K = envKind(p.kind), sz = P.atlas.sizes[size], cv = P.piece({ size: size, owner: 'foe', type: 'soothe', tint: K.h, edges: p.e, old: false, num: '' }), g = cv.getContext('2d');
    g.globalCompositeOperation = 'source-atop'; g.fillStyle = K.c + 'a6'; g.fillRect(0, 0, cv.width, cv.height); g.globalCompositeOperation = 'source-over';
    var ia = sz.icon.at, is = sz.icon.size[0];
    g.fillStyle = '#2a1a10'; g.beginPath(); g.arc(ia[0] + is / 2, ia[1] + is / 2, is / 2 + 1, 0, 7); g.fill();
    glyph(g, K.i, ia[0] + 3, ia[1] + 3, is - 6, K.c);
    g.setLineDash([4, 3]); g.strokeStyle = '#f2e4c0'; g.lineWidth = size === 'hand' ? 3 : 1.6; g.strokeRect(sz.body_at[0] + 2, sz.body_at[1] + 2, sz.body[0] - 4, sz.body[1] - 4);
    return cv;
  }
  function mudNear(x, y) { return ENV && data.pcs.some(function (q) { return q.kind === 'mud' && Math.abs(q.x - x) + Math.abs(q.y - y) === 1; }); }
  /** on a board cell: an environment piece's effect badge (Wind: its arrow) and the effect it is playing now; a player piece next to a Mud: the mud mark */
  function envDeco(cell, p) {
    if (p.spawn && !hideSpawn && !p.gone && p.by === 'foe') { cell.classList.add('pfv-spawned'); cell.title = p.n + ': ' + SPAWNW + '.'; cell.setAttribute('aria-label', (cell.getAttribute('aria-label') || p.n) + ' ' + p.n + ' was ' + SPAWNW + '.'); }
    if (!ENV || p.ghost || p.gone || p.by === 'none') return;
    var b;
    if (p.by === 'env') {
      b = document.createElement('span'); b.className = 'pfv-eb k-' + p.kind; b.setAttribute('aria-hidden', 'true');
      if (p.kind === 'wind') b.appendChild(svgEl('gust', ROT[p.dir] || 0)); else b.textContent = envBadge(p.kind);
      cell.appendChild(b);
    } else if (mudNear(p.x, p.y)) {
      b = document.createElement('span'); b.className = 'pfv-mn'; b.title = 'Next to Mud: counts ' + pc100(V1.mud || 0) + ' less'; b.setAttribute('aria-hidden', 'true'); b.appendChild(svgEl('mud')); cell.appendChild(b);
    }
    if (fxPop && fxPop.id === p.id) { var f = document.createElement('span'); f.className = 'pfv-fx k-' + (fxPop.kind || ''); f.textContent = fxPop.t; cell.appendChild(f); }
  }
  /** which environment pieces your chain would fire from each lit spot: they glow while a piece is picked */
  function envLitSet(lit, b) {
    var out = {}; if (!ENV || selected === null || selected === 'group' || !data.hand[selected]) return out;
    var e = data.hand[selected].e;
    Object.keys(lit).forEach(function (k) {
      var q = k.split(','), seen = {}, stack = [{ x: +q[0], y: +q[1], e: e }]; seen[k] = 1;
      while (stack.length) {
        var a = stack.pop();
        for (var s in SIDE) {
          var nx = a.x + SIDE[s][0], ny = a.y + SIDE[s][1], nk = nx + ',' + ny, n = b.map[nk];
          if (!n || seen[nk] || n.by === 'none' || n.gone || n.ghost || !joint(a.e[s], n.e[SIDE[s][2]])[1]) continue;
          seen[nk] = 1; if (n.by === 'env') out[n.id] = 1; stack.push({ x: nx, y: ny, e: n.e });
        }
      }
    });
    return out;
  }
  function envPieceInfo(p) {
    var T = envText(p.kind, null), t = T.n + ' (environment piece). ';
    if (p.gone) return t + (p.used ? 'Used up by a chain of ' + (V1.limit || 3) + ' or more.' : 'It has faded.');
    return t + T.l.join(' ') + (p.kind === 'wind' && p.dir ? ' Its arrow points ' + DIRW[p.dir] + '.' : '') + ' It belongs to nobody. ' + (p.left <= 1 ? 'It leaves the board at the end of this round.' : 'It stays for ' + p.left + ' more rounds.');
  }
  var WHEN = 'Lands at the end of this round, after the creature’s move.';
  function terrText(k) {
    var foeBr = V1.br_foe !== 1 ? ' The creature’s pieces cost it ' + pc100(V1.bramble * V1.br_foe) + '.' : '';
    return { sun: { n: 'Sunny patch', g: 'sun', l: ['A Hurt or Charm piece standing here counts ' + times(V1.sun) + '.'], who: 'Works for you and the creature.' },
      br: { n: 'Bramble', g: 'br', l: ['At the end of every round, a piece standing here costs its owner ' + pc100(V1.bramble) + ' of their health.' + foeBr], who: 'Pricks you and the creature.' },
      mud: { n: 'Mud', g: 'mud', l: ['A piece here does not link. No chain runs into it or out of it.'], who: 'Stops your chains and the creature’s.' } }[k];
  }
  function evText2(k) {
    var foeEv = V1.ev_foe !== 1 ? ' The creature’s pieces cost it ' + pc100(V1.thorn * V1.ev_foe) + '.' : '';
    return { sunbeam: { n: 'Sunbeam', g: 'sun', w: 'turns sunny', l: ['This cell turns sunny. The oldest sunny patch fades.', WHEN], who: 'Good for whoever stands here.' },
      creep: { n: 'Bramble creep', g: 'br', w: 'turns to bramble', l: ['This cell turns to bramble and pricks at once (' + pc100(V1.bramble) + ' of health). The oldest bramble withers.', WHEN], who: 'Hurts whoever stands here.' },
      puddle: { n: 'Puddle', g: 'mud', w: 'turns to mud', l: ['This cell turns to mud, so links here are cut. The old mud dries up.', WHEN], who: 'Cuts chains for both sides.' },
      gust: { n: 'Gust', g: 'gust', w: 'pushes a piece', l: ['The piece here is pushed one cell along the arrow, if that cell is free.', WHEN], who: 'Moves your piece or the creature’s.' },
      thorn: { n: 'Thorn burst', g: 'thorn', w: 'hurts around it', l: ['Every piece on this cell and the 4 cells next to it costs its owner ' + pc100(V1.thorn) + ' of their health.' + foeEv, WHEN], who: 'Hits both sides.' } }[k];
  }
  function turnText() { return { n: 'Terrain turn', g: 'thorn', l: ['Every round goes: you, the creature, then the terrain.', 'On the terrain turn the marked events land in order, then bramble pricks, then old pieces expire. The next events are marked before you move.'], who: 'Same rules for you and the creature.' }; }

  function isOld(p) { return p.left !== undefined ? p.left <= 1 : (p.gone ? false : p.age >= LIFE1); }
  function mudAt(x, y) { return ((data.ter || {})[x + ',' + y] || '') === 'mud'; }   // the rules use the ground as it is now
  function terAt(x, y) { var k = x + ',' + y; return phase === 'pre' && PREV ? (terOver[k] !== undefined ? terOver[k] : ((PREV.ter || {})[k] || '')) : ((data.ter || {})[k] || ''); }   // what is drawn (the replay starts from the ground before the turn)
  function dispEnvs() { return (phase === 'pre' && PREV ? PREV.envs : data.envs) || []; }
  var qAim = null;   // 2.7.06: the aim marker of Quick's second piece during the replay
  function setQuickAim(a) { if (a === null && qAim === null) return; qAim = a; render(); }
  var aoeFlash = false, aoeLanded = false;   // 2.7.55 boss AOE in the replay: its old marks stay until it lands, then they flash once
  function dispAoe() { if (phase === 'pre' && PREV) return aoeLanded && !aoeFlash ? null : (PREV.aoe || null); return data.aoe || null; }
  function aoeWhat(ao) { var p = pc100(ao.pct || 0); return ao.n + ' (' + ({ sq2: '2x2 square', pincer: 'pincer', diag: 'diagonal', plus: 'plus', row: 'row', ring: 'ring', x: 'X', corners: 'corners', diamond: 'diamond', col: 'column', ell: 'L' }[ao.shape] || ao.shape) + '): lands after its move. ' + (ao.fx === 'break' ? 'Your pieces here break; a Guard piece holds.' : ao.fx === 'hurt' ? 'You lose ' + p + ' of your health for each of your pieces here; your guard takes it first.' : 'It recovers ' + p + ' of its ' + YIELD + ' bar for each of your pieces here.') + ' Keep out, or chain your pieces here away.'; }
  function dispAim() { if (qAim) return qAim; return phase === 'pre' && PREV ? (aimHide ? null : PREV.aim) : data.aim; }
  function pipsEl(n, max) { var s = document.createElement('span'); s.className = 'xp' + (n <= 1 && max > 1 ? ' last' : ''); s.setAttribute('aria-hidden', 'true'); for (var i = 0; i < max; i++) { var d = document.createElement('i'); if (i >= n) d.className = 'e'; s.appendChild(d); } return s; }
  /** 2.7.08 (puzzle clarity P7, expiry label): a piece on the board says how long it stays, not only in pips: a number beside them, a tooltip and the cell's spoken label ("fades in 2 rounds" / "fades at the end of this round"). */
  function lifeWords(n) { return n <= 1 ? 'fades at the end of this round' : 'fades in ' + n + ' rounds'; }
  function lifeEl(n, max, cell) {
    var s = pipsEl(n, max), b = document.createElement('b'); b.className = 'xpn'; b.textContent = String(Math.max(0, n)); s.appendChild(b);
    if (cell) { var w = lifeWords(n), al = cell.getAttribute('aria-label'); if (!cell.title) cell.title = w.charAt(0).toUpperCase() + w.slice(1); if (al) cell.setAttribute('aria-label', al + ' It ' + w + '.'); cell.dataset.left = String(n); }
    return s;
  }
  function flipE(e) { return { L: e.L, R: e.R, T: e.B, B: e.T }; }

  /** Ground under every cell: a plain cell, or a button that says what the ground does. */
  function drawGround(putBody) {
    for (var y = 0; y < H; y++) for (var x = 0; x < W; x++) {
      var k = terAt(x, y), el = document.createElement(k ? 'button' : 'div');
      el.className = 'gc' + (k ? ' g-' + k : '');
      if (k) { el.type = 'button'; el.dataset.ter = k; el.dataset.y = String(y); el.setAttribute('aria-label', GRN[k] + ', column ' + (x + 1) + ' row ' + (y + 1) + ': what it does'); }
      putBody(el, x, y);
    }
  }
  /** Over the pieces: a frame and an icon on every ground cell, the forecast marks (with a word), the creature's aim. */
  function drawMarks(putBody, b) {
    var x, y, k;
    for (y = 0; y < H; y++) for (x = 0; x < W; x++) { k = terAt(x, y); if (!k) continue; var gf = document.createElement('div'); gf.className = 'gf g-' + k; gf.appendChild(svgEl(k)); putBody(gf, x, y); }
    if (data.won || rewind) return;
    var envs = dispEnvs();
    envs.forEach(function (e, ek) {
      if (phase === 'pre' && envDone[ek]) return;
      if (e.kind === 'thorn') [[0, 0], [1, 0], [-1, 0], [0, 1], [0, -1]].forEach(function (d) { var zx = e.x + d[0], zy = e.y + d[1]; if (zx >= 0 && zy >= 0 && zx < W && zy < H) { var z = document.createElement('div'); z.className = 'mk zone'; putBody(z, zx, zy); } });
      var mk = document.createElement('div'); mk.className = 'mk ev k-' + e.kind + (flashEnv === ek ? ' evflash' : '');
      var bt = document.createElement('button'); bt.type = 'button'; bt.className = 'mkb' + (envs.some(function (o, ok) { return ok < ek && o.x === e.x && o.y === e.y; }) ? ' m2' : ''); bt.dataset.ev = String(ek);
      bt.setAttribute('aria-label', EVN[e.kind] + ', column ' + (e.x + 1) + ' row ' + (e.y + 1) + ': what it will do');
      bt.appendChild(svgEl(EVG[e.kind], e.kind === 'gust' ? ROT[e.dir] : 0)); var em = document.createElement('em'); em.textContent = EVW[e.kind]; bt.appendChild(em); mk.appendChild(bt); putBody(mk, e.x, e.y);
    });
    var aim = dispAim(), st = data.status || {};
    if (aim && !data.start && !(st.foe_slow && phase !== 'pre') && typeof aim.x === 'number') {
      var am = document.createElement('div'); am.className = 'mk aim'; am.setAttribute('role', 'img'); am.setAttribute('aria-label', 'The creature aims ' + aim.n + ' ' + aim.t + ' ' + aim.v + ' here, column ' + (aim.x + 1) + ' row ' + (aim.y + 1));
      if (aim.tot && aim.tot.strike) { am.classList.add('strike'); am.setAttribute('aria-label', 'The creature will strike this piece of yours, ' + aim.tot.strike.n + ': ' + aim.n + ' ' + aim.v + (aim.tot.strike.broke ? ', it breaks' : ', your guard holds')); am.title = 'It will strike this piece' + (aim.tot.strike.broke ? ' and break it' : ': your guard holds'); }   // 2.6.98: aimhit
      am.appendChild(svgEl('aim')); var ab = document.createElement('b'); ab.textContent = String(aim.v); am.appendChild(ab); putBody(am, aim.x, aim.y);
      if (aim.alt && typeof aim.alt.x === 'number') {   // 2.6.98 Two aims
        var a2 = document.createElement('div'); a2.className = 'mk aim alt'; a2.setAttribute('role', 'img'); a2.setAttribute('aria-label', 'Second aim: ' + aim.alt.n + ' ' + aim.alt.t + ' ' + aim.alt.v + ', column ' + (aim.alt.x + 1) + ' row ' + (aim.alt.y + 1)); a2.title = 'Its second aim: it plays this if you take the first cell';
        a2.appendChild(svgEl('aim')); var b2 = document.createElement('b'); b2.textContent = String(aim.alt.v); a2.appendChild(b2); putBody(a2, aim.alt.x, aim.alt.y);
      }
    }
    var ao = dispAoe();   // 2.7.55 boss AOE: the marked cells (it lands after the boss's move this round)
    if (ao && ao.cells && ao.cells.length) ao.cells.forEach(function (c, ci) {
      var z = document.createElement('div'); z.className = 'mk aoe fx-' + ao.fx + (aoeFlash ? ' aoeflash' : ''); z.setAttribute('role', 'img');
      z.setAttribute('aria-label', ao.n + ' lands here after its move, column ' + (c[0] + 1) + ' row ' + (c[1] + 1)); z.title = aoeWhat(ao);
      if (ci === 0) z.appendChild(svgEl('aoe'));
      putBody(z, c[0], c[1]);
    });
    (data.ven || []).forEach(function (vc) {   // 2.6.98 Venom trail
      var vm = document.createElement('div'); vm.className = 'mk venom'; vm.setAttribute('role', 'img'); vm.setAttribute('aria-label', 'Venom, column ' + (vc.x + 1) + ' row ' + (vc.y + 1) + ': a piece of yours put here poisons you'); vm.title = 'Venom: a piece of yours put here poisons you (2 a round, 2 rounds)'; vm.textContent = '\u2620'; putBody(vm, vc.x, vc.y);
    });
  }
  var envDone = {};

  // ---- the hand: life pips, Teamwork source, flipped mark; a piece that cannot be played right now is faded and says why when tapped
  function countCells(e, must) { var b = baseBoard(), n = 0; for (var y = 0; y < H; y++) for (var x = 0; x < W; x++) { var f = fitInfo(b, e, x, y); if (f >= 0 && (!must || f === 1)) n++; } return n; }
  function handWhy(i) {
    var h = data.hand[i]; if (!h || data.start || data.won) return null;
    var b = baseBoard(), edges = handEdges(), must = mustLink(b, edges);
    if (countCells(h.e, must)) return null;
    if (h.canflip) { var e2 = edges.slice(); e2[i] = flipE(h.e); if (countCells(e2[i], mustLink(b, e2))) return null; }   // it fits once flipped: playable (the Flip button)
    if (countCells(h.e, false) || (h.canflip && countCells(flipE(h.e), false))) return 'No spot links. Another piece can link, so this one has to wait.';
    return 'No spot fits this piece' + (FLIP1 && V1.flip && !h.canflip && data.flip && data.flip.used ? ', and your flip is used this turn.' : ', flipped or not.');
  }
  function handDeco(busy) {
    tiles.forEach(function (t, i) {
      var h = data.hand[i]; if (!h) return;
      if (!t.dataset.v1) { t.dataset.v1 = '1';
        if (h.life) t.appendChild(pipsEl(h.life, h.life));
        if (TEAM && SRCI[h.src]) { var s = document.createElement('span'); s.className = 'src'; s.title = 'Teamwork source: ' + h.src; s.setAttribute('aria-hidden', 'true'); s.textContent = SRCI[h.src]; t.appendChild(s); }
        t.setAttribute('aria-label', t.getAttribute('aria-label') + '; stays ' + (h.life || 3) + ' rounds' + (TEAM && SRCI[h.src] ? '; Teamwork source: ' + h.src : '') + (h.flip ? '; flipped' : ''));
      }
      t.classList.toggle('pfv-flipped', !!h.flip);
      var why = busy || redrawMode ? null : handWhy(i);
      t.classList.toggle('pfv-off', !!why); if (why) t.setAttribute('aria-disabled', 'true'); else t.removeAttribute('aria-disabled');
    });
  }

  // ---- T12: the creature's aim as one chip: what it would do now ("Aims Snap: hits you for 9"), the reasons behind a tap ("Sun x2, fires your Jab: 6 to it")
  var RINGHELP = 'Lit rings: pieces its chain would fire';
  /** after 2.6.96 (owner: the environment's pieces its chain fires were a surprise): the pieces its aimed chain would fire if nothing changes. The aim's total (plan.tot.ids, or the preview's aim after your placement) lists them:
   *  an environment piece gets a pulsing ring and what it would give (it works for whoever's chain fires it), one of yours a dotted ring 'it fires this'. A fight saved before ids (no ids) shows none. */
  function ringList() {
    if (!AIMT || phase === 'pre' || playing || data.start || data.won || rewind) return [];
    var t = moves.length ? aimLive : (data.aim && data.aim.tot);
    return t && !t.broken && t.ids && t.ids.length ? t.ids.filter(function (q) { return q.by === 'env' || q.by === 'me'; }) : [];
  }
  function ringText(q, nm) {
    var v = q.v || 0, k = q.kind;
    return q.by === 'me' ? 'it fires this' : k === 'sun' ? nm + ' x' + String(Number(v)) + ' for it' : k === 'rain' ? nm + (v ? ' +' + v + ' guard' : ' guard') + ' for it' : k === 'bramble' ? nm + (v ? ' -' + v : '') + ' you' : k === 'thorn' ? nm + (v ? ' -' + v : '') + ' it' : nm + ' for it';
  }
  function paintRings() {
    if (!boardEl) return;
    Array.prototype.forEach.call(boardEl.querySelectorAll('.pfv-rg'), function (e) { e.remove(); });
    Array.prototype.forEach.call(boardEl.querySelectorAll('.pfv-ring'), function (e) { e.classList.remove('pfv-ring', 'pfv-ring-env', 'pfv-ring-me'); });
    var foe = data.foe || 'creature', PP = window.PFParts, SZ = PP && PP.ok && PP.atlas && PP.atlas.sizes ? PP.atlas.sizes.strip : null;
    ringList().forEach(function (q) {
      var cell = boardEl.querySelector('.pfb-cell[data-id="' + q.id + '"]'); if (!cell || cell.classList.contains('pfb-gone')) return;
      var pc = data.pcs.filter(function (z) { return z.id === q.id; })[0], nm = pc ? pc.n : 'piece', txt = ringText(q, nm);
      cell.classList.add('pfv-ring', q.by === 'env' ? 'pfv-ring-env' : 'pfv-ring-me');
      var rg = document.createElement('span'); rg.className = 'pfv-rg'; rg.setAttribute('aria-hidden', 'true'); cell.appendChild(rg);
      var rb = document.createElement('span'); rb.className = 'pfv-rb'; rb.setAttribute('aria-hidden', 'true'); rb.textContent = txt; cell.appendChild(rb);
      if (SZ) { rg.style.cssText = 'inset:auto;left:' + (SZ.tab[0] * 100 / SZ.piece[0]) + '%;top:' + (SZ.tab[1] * 100 / SZ.piece[1]) + '%;width:' + (SZ.body[0] * 100 / SZ.piece[0]) + '%;height:' + (SZ.body[1] * 100 / SZ.piece[1]) + '%'; rb.style.top = (SZ.tab[1] * 100 / SZ.piece[1]) + '%'; }   // the ring is the piece's body (its tabs stay clear)
      var why = 'The ' + foe + '\u2019s chain would fire this ' + (q.by === 'env' ? 'environment piece' : 'piece of yours') + ' (' + txt + ') if nothing changes.';
      cell.title = why; cell.setAttribute('aria-label', (cell.getAttribute('aria-label') || nm) + ' ' + why);
    });
  }
  function aimBits(aim) {
    var t = AIMT && aim && aim.tot && typeof aim.tot.hp === 'number' ? aim.tot : null; if (!t) return null;
    if (t.strike) return { head: 'will strike your ' + t.strike.n + (t.strike.broke ? ' (it breaks)' : ' (your guard ' + t.strike.guard + ' holds)'), why: ['A Hurt aim on a cell where your piece stands hits that piece, not you.', t.strike.broke ? 'It breaks (a Guard at least as strong as the hit would hold).' : 'Your Guard is at least as strong as the hit, so it holds.'] };   // 2.6.98 aimhit
    var head = t.hp > 0 ? 'hits you for ' + t.hp : t.g > 0 ? 'is blocked by your guard' : t.heal > 0 ? 'heals ' + t.heal : aim.t === 'hurt' ? 'does no damage' : aim.t + ' ' + aim.v;
    if (t.hp > 0 && t.heal > 0) head += ', heals ' + t.heal;
    var envs = []; (t.why || []).forEach(function (w) { var m = /^fires (Sun|Rain|Bramble|Thornburst|Wind|Mud)$/.exec(w); if (m) { if (envs.indexOf(m[1]) < 0) envs.push(m[1]); } else if (/^Sun x/.test(w) && envs.indexOf('Sun') < 0) envs.unshift('Sun'); });
    if (envs.length) head += ' \u00B7 fires ' + envs.join(', ');   // after 2.6.96 (owner: "a free activate ... I wasn't aware"): the environment pieces its chain fires, on the chip, not only behind a tap
    if ((t.why || []).indexOf('Quick: plays again') >= 0) head += ' \u00B7 2 pieces';   // Quick: a second piece comes this round
    var why = (t.why || []).slice(), bait = Math.round((+t.bait || 0) * 10) / 10;
    if (bait > 0) { var k = -1; why.forEach(function (w, i) { if (/^fires your /.test(w)) k = i; }); if (k >= 0) why[k] += ': ' + bait + ' to it'; else why.push('your pieces it fires: ' + bait + ' to it'); }
    if (t.g > 0 && t.hp > 0) why.push('your guard takes ' + t.g);
    return { head: head, why: why };
  }
  var KIND = { critter: ['Swarm', 'Its Hurt hits +1 for every 2 of its other pieces on the board (up to +2). Use up or outlast its pieces to shrink it.'], bird: ['Two aims', 'It shows two moves on different cells. Take the first cell and it plays the second; take both and it picks again.'],
    beast: ['Grudge', 'Each time you block its aim, its Hurt hits 25% harder (up to 3 times). A hit that lands on you clears it. Blocking only sends the hit to another cell: it still plays a piece at full value.'], water: ['Current', 'After its piece lands, one of your pieces touching it slides a cell away, if that cell is free.'],
    plant: ['Grows', 'After its turn it grows a Bramble beside its piece (one of its own at a time). Whoever chains the Bramble fires it.'], reptile: ['Venom trail', 'When one of its pieces leaves the board, that cell is venom for 2 turns. A piece of yours put there poisons you (2 a round, 2 rounds).'],
    boss: ['Two turns', 'It also shows the piece it will play next round. That piece is forced; its cell is chosen then.'] };
  function kindChip() {
    var k = data.kind; if (!k || !KIND[k] || data.won) return '';
    var g = k === 'beast' && data.grudge ? ' x' + data.grudge : '';
    return '<span class="tg kind" title="' + esc(KIND[k][1]) + '" aria-label="' + esc(foe0() + ' rule: ' + KIND[k][0] + g + '. ' + KIND[k][1]) + '">' + esc(KIND[k][0]) + g + '</span>';
  }
  function foe0() { return data.foe || 'The creature'; }
  function aimExtra(aim) {   // 2.6.98: a Bird's second aim, a boss's next piece
    var x = '';
    if (aim.alt) x += ' \u00B7 or ' + esc(aim.alt.n) + ' ' + aim.alt.v + ' at ' + String.fromCharCode(65 + aim.alt.x) + (aim.alt.y + 1);
    if (aim.next) x += ' \u00B7 then ' + esc(aim.next.n) + ' ' + aim.next.v;
    return x;
  }
  function aimChip(aim) {
    var b = aimBits(aim), pick = data.reaim && phase !== 'pre' ? ' (picked again)' : '';
    var rt = ' title="' + RINGHELP + '"';   // after 2.6.96: the lit rings
    if (!b) return '<span class="tg aim">' + svg('aim') + 'Aims ' + esc(aim.n) + ' ' + esc(aim.t) + ' ' + aim.v + aimExtra(aim) + pick + '</span>';
    var txt = (/ \u00B7 /.test(b.head) ? '' : 'Aims ') + esc(aim.n) + ': ' + esc(b.head) + aimExtra(aim) + pick;   // after 2.6.96: with 'fires Sun' or '2 pieces' on it the chip drops 'Aims' (the target icon says it) to stay on one line
    if (!b.why.length) return '<span class="tg aim"' + rt + '>' + svg('aim') + txt + '</span>';
    return '<button type="button" class="tg aim"' + rt + ' data-a="aim" aria-expanded="' + (popEl && popEl.dataset.k === 'aim:aim' ? 'true' : 'false') + '" aria-label="' + esc('Aims ' + aim.n + ': ' + b.head + '. Press for the reasons') + '">' + svg('aim') + txt + '<span class="pfv-more" aria-hidden="true">\u25BE</span></button>';
  }
  function aimText() {
    var b = aimBits(dispAim()); if (!b) return null;
    return { n: 'Why it ' + b.head, g: 'aim', l: b.why.length ? b.why : ['Nothing adds to it.'], who: 'This is what its aim does if nothing on the board changes.' };
  }

  // ---- the rows above the board: turn order, chain dots, Teamwork, the aim, the forecast (with words), what waits on each side, tool wear
  var litAt = 0;   // 3.0.10: when the lit step last changed
  function drawRows() {
    if (!rowEl) return;
    var cell = ['', '', ''], put = function (k, x) { if (TRACK) cell[k] += x; else h += x; };   // 3.0.09: with the Turn track each chip goes in its own step's box (you, the creature, the environment)
    var foe = data.foe || 'Creature', h = '', lim = V1.limit || 0, n = planQ && moves.length ? planQ.n || 0 : 0, tw = planQ && moves.length ? planQ.tw || 1 : 1, st = data.status || {}, i, dots = '';
    var who = data.won ? 'over' : stepNow === 1 ? '<span class="fn">' + esc(foe) + '</span>' : stepNow === 2 ? (ENV ? 'Environment' : 'Terrain') : 'You';
    if (TRACK) {   // 3.0.09: R3, then You, the creature and Env, the one whose turn it is lit; the words "· You" stay in the chip for screen readers (and the replay's step watchers), not drawn
      var kk = ['You', foe, 'Env'], tk = '';
      kk.forEach(function (n, k) { tk += (k ? '<b class="pftk-ar" aria-hidden="true">\u203A</b>' : '') + '<i class="pftk-k' + (!data.won && stepNow === k ? ' on' : '') + '" data-k="' + k + '">' + esc(n) + '</i>'; });
      h += '<span class="tg step on pftk-step" title="Every round goes: you, the creature, then the ' + (ENV ? 'environment' : 'terrain') + '">R' + (data.round || 1) + '<span class="pftk-t" aria-hidden="true">' + tk + '</span><span class="pftk-w"> \u00B7 ' + who + '</span></span>';
      h += '<button type="button" class="pftk-pl" data-a="played" aria-expanded="' + (trackOpen ? 'true' : 'false') + '" aria-label="What has been played: show or hide the list">Played<span aria-hidden="true">' + (trackOpen ? ' \u25B4' : ' \u25BE') + '</span></button>';
    } else h += '<span class="tg step on" title="Every round goes: you, the creature, then the ' + (ENV ? 'environment' : 'terrain') + '">R' + (data.round || 1) + ' \u00B7 ' + who + '</span>';
    for (i = 1; i <= Math.max(lim, 3); i++) dots += '<i class="' + (n >= i ? (lim > 0 && n >= lim ? 'over' : 'on') : '') + '"></i>';
    put(0, '<span class="tg" role="img" aria-label="Pieces that fire in your chain: ' + n + '. ' + (lim > 0 ? lim + ' or more: every piece that fired is used up.' : '') + '" title="' + (lim > 0 ? 'A chain of ' + lim + ' or more uses up every piece that fired.' : 'Chain') + '"><span class="dots">' + dots + '</span></span>');   // 2.6.90 (Josh: "very busy"): no word, the dots say it
    if (planQ && moves.length && planQ.pal) put(0, '<span class="tg good pal" title="Pal targeting: a pal piece you place knocks the ' + esc(foe) + '\u2019s strongest piece (up to the pal piece\u2019s own number) off the board after its chain">\uD83D\uDC3E knocks off ' + esc(planQ.pal.n) + '</span>');   // 2.7.08 pal targeting: what your pal goes for from this cell
    if (TEAM && tw > 1) put(0, '<span class="tg team on" title="Pieces from different sources in one chain (pal, tool, crop, craft, region, knack, calling): 2 kinds +30%, 3 or more +60%">Teamwork +' + Math.round((tw - 1) * 100) + '%</span>');   // 2.6.90: only when the chain has it (the rule is in the help sheet)
    if (!data.won) {
      var aim = dispAim();
      if (!data.start) put(1, st.foe_slow && phase !== 'pre' ? '<span class="tg good">' + esc(foe) + ' is slowed: no move</span>' : aim ? aimChip(aim) : '<span class="tg aim">no aim</span>');
      put(1, kindChip());   // 2.6.98: the creature's class rule
      var ao2 = dispAoe(); if (ao2) put(1, ao2.cells && ao2.cells.length ? '<span class="tg bad aoe" title="' + esc(aoeWhat(ao2)) + '">' + svg('aoe') + esc(ao2.n) + ': lands after its move</span>' : (ao2.in > 0 ? '<span class="tg aoe" title="' + esc(aoeWhat(ao2)) + '">' + svg('aoe') + esc(ao2.n) + ' in ' + ao2.in + '</span>' : ''));   // 2.7.55 boss AOE
      dispEnvs().forEach(function (e, k) { if (phase === 'pre' && envDone[k]) return; put(2, '<button type="button" class="tg ev" data-ev="' + k + '">' + svg(EVG[e.kind]) + (e.kind === 'gust' && e.on ? 'Gust: pushes ' + esc(e.on.n) : EVN[e.kind]) + '</button>'); });
      if (st.poison) put(0, '<span class="tg bad">poisoned ' + st.poison + '</span>');
      if (st.slowdraw) put(0, '<span class="tg bad">tripped −1 draw</span>');
      else if (data.tripped) put(0, '<span class="tg bad" title="The creature tripped you: you drew one fewer piece this turn">tripped −1 draw</span>');
      if (st.foe_block > 0) put(1, '<span class="tg bad" title="The creature has guard: your Hurt pieces lose this much before they reach the bar" aria-label="The creature has ' + st.foe_block + ' guard">its guard ' + st.foe_block + '</span>');
      if (st.foe_evade) put(1, '<span class="tg bad" title="The creature dodges your next hit">dodges next hit</span>');
      if (st.foe_thorns) put(1, '<span class="tg bad">thorny guard</span>');
      if (st.foe_bash) put(1, '<span class="tg bad">bash waits</span>');
      if (st.evade) put(0, '<span class="tg good" title="You dodge the creature\u2019s next hit">you dodge next</span>');
    }
    var tools = data.tools || {}, wear = data.wear || {}, inHand = {}, tl = [], worst = 1; data.hand.forEach(function (t) { if (t.tool) inHand[t.tool] = 1; });
    Object.keys(tools).forEach(function (ty) { var w = wear[ty] || 0; if (!w && !inHand[ty]) return; var left = Math.max(0, tools[ty].left - w), f = left / Math.max(1, tools[ty].max); worst = Math.min(worst, f); tl.push(tools[ty].n + ' ' + left + '/' + tools[ty].max); });
    if (tl.length) put(0, '<span class="tg wear' + (worst <= .25 ? ' crit' : worst <= .5 ? ' low' : '') + '" title="Tool durability (\u2212' + (data.toolwear || 2) + ' each time its piece is played): ' + esc(tl.join(', ')) + '" aria-label="Tool durability: ' + esc(tl.join(', ')) + '">\uD83D\uDD27 ' + tl.length + '</span>');   // 2.6.90: one chip for all the tools in play; the numbers are in its title
    if (TRACK) {   // the three step boxes (a phone held upright draws them as boxes; every other layout sets them display: contents so each chip keeps its old place)
      var nm = ['You', foe, ENV ? 'Environment' : 'Terrain'];
      cell.forEach(function (c, k) { h += '<span class="pftk-s' + (!data.won && stepNow === k ? ' on' : '') + '" data-k="' + k + '"><b class="pftk-n" aria-hidden="true">' + esc(nm[k]) + '</b>' + c + '</span>'; });
      var sk = data.won ? 'over' : String(stepNow); if (rowEl.dataset.step !== undefined && rowEl.dataset.step !== sk) litAt = Date.now();   // 3.0.10: the step changed (not on the first draw)
      rowEl.dataset.step = sk;
    }
    rowEl.innerHTML = h;
    var lit = TRACK && Date.now() - litAt < 650 ? rowEl.querySelector('.pftk-s.on') : null;   // 3.0.10: the newly lit box pulses once (pftable.css, upright phones); a redraw in the middle of the pulse picks it up where it was
    if (lit) { lit.style.animationDelay = '-' + (Date.now() - litAt) + 'ms'; lit.classList.add('pftk-lit'); setTimeout(function () { lit.classList.remove('pftk-lit'); }, 700); }
    Array.prototype.forEach.call(rowEl.querySelectorAll('.tg.ev'), function (bt) { var e = dispEnvs()[+bt.dataset.ev]; if (e && e.kind === 'gust') { var sv = bt.querySelector('svg'); if (sv) sv.style.transform = 'rotate(' + ROT[e.dir] + 'deg)'; } });
  }
  function spdLabel() { return '▶ ' + (SPD === 2 ? '2×' : SPD === 1.25 ? '1.25×' : SPD === 0 ? 'skip' : '1×'); }
  function stripItems() {
    if (phase === 'pre' && PREV && PREV.env) return (PREV.env.next || []).map(function (it, i) { return { it: it, i: i }; }).filter(function (o) { return stripRem.indexOf(o.i) < 0; }).map(function (o) { return o.it; });
    return ENVD.next || [];
  }
  function NOPLACE(n) { return n + ' could not be placed: no free cell where it fits, or the board is too full. It waits here for the next round.'; }   // after 2.6.96: what the shake of a NEXT piece means
  function drawStrip() {
    var items = stripItems(), h = '<button type="button" class="tg envlab" data-a="turn" aria-label="Environment turn: what happens in a round">' + svg('env') + '<span class="el">Environment</span><span class="es">Env</span></button>';
    items.forEach(function (it, i) {
      var K = envKind(it.kind), pips = '<span class="xp" aria-hidden="true">'; for (var q = 0; q < it.life; q++) pips += '<i></i>'; pips += '</span>';
      h += '<button type="button" class="tg envp k-' + it.kind + (stripNew ? ' pfv-flipup' : '') + (stripBad && i === 0 ? ' pfv-nope' : '') + '" data-en="' + i + '"' + (stripBad && i === 0 ? ' title="' + esc(NOPLACE(K.n)) + '"' : '') + ' aria-label="' + (stripBad && i === 0 ? esc(NOPLACE(K.n)) + ' ' : '') + 'Next environment piece ' + (i + 1) + ': ' + K.n + ', stays ' + it.life + ' rounds. What it does">' + svg(K.i) + '<span class="fn">' + K.s + '</span>' + pips + '</button>';
    });
    if (!items.length) h += '<span class="tg envnone">all on the board</span>';
    h += '<button type="button" class="tg qm" data-a="help" aria-label="Help: how the board and the environment work">?</button>'
      + '<button type="button" class="tg spd" data-a="spd" aria-label="Animation speed: ' + (SPD === 2 ? 'double' : SPD === 1.25 ? 'a quarter faster' : SPD === 0 ? 'skip' : 'normal') + '. Press to change">' + spdLabel() + '</button>';
    if (h !== lastLegend) { lastLegend = h; legendEl.innerHTML = h; }
  }
  function drawLegend() {
    if (!legendEl) return;
    if (ENV) { drawStrip(); return; }
    legendEl.innerHTML = [['sun', '\u00d7' + V1.sun, 'Sunny: counts ' + times(V1.sun)], ['br', '\u2212' + pc100(V1.bramble || 0), 'Bramble: \u2212' + pc100(V1.bramble || 0) + ' a round'], ['mud', 'no links', 'Mud: no links']].map(function (q) { return '<button type="button" class="tg lg-' + q[0] + '" data-ter="' + q[0] + '" aria-label="' + q[2] + '. Press for more" title="' + q[2] + '">' + svg(q[0]) + q[1] + '</button>'; }).join('')
      + '<button type="button" class="tg" data-a="turn" aria-label="Terrain turn: what happens in a round">Turn</button><button type="button" class="tg qm" data-a="help" aria-label="Help: how the board works">?</button>'
      + '<button type="button" class="tg spd" data-a="spd" aria-label="Animation speed: ' + (SPD === 2 ? 'double' : SPD === 1.25 ? 'a quarter faster' : SPD === 0 ? 'skip' : 'normal') + '. Press to change">' + spdLabel() + '</button>';
  }

  // ---- popover over the board (a ground cell, a forecast mark, a legend chip) and the help sheet
  function closePop() { if (popEl && popEl.parentNode) popEl.parentNode.removeChild(popEl); popEl = null; }
  function popHtml(pt, rot) { return '<span class="pfv-popi">' + svg(pt.g, 0) + '</span><span class="pfv-popt"><b>' + esc(pt.n) + '</b>' + pt.l.map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + '<i>' + esc(pt.who) + '</i>' + (pt.chip ? '<em class="pfv-pchip">' + esc(pt.chip) + '</em>' : '') + '</span>'; }
  function showPop(o) {
    var same = popEl && popEl.dataset.k === o.t + ':' + o.k; closePop(); if (same) return;
    var pt = o.t === 'aim' ? aimText() : o.t === 'ter' ? terrText(o.k) : o.t === 'turn' ? (ENV ? envTurnText() : turnText()) : o.t === 'envp' ? envText(o.k, o.life) : evText2(o.k); if (!pt) return;
    popEl = document.createElement('div'); popEl.className = 'pfv-pop'; popEl.setAttribute('role', 'dialog'); popEl.setAttribute('aria-label', pt.n); popEl.dataset.k = o.t + ':' + o.k;
    popEl.innerHTML = popHtml(pt) + '<button type="button" class="pfv-popx" aria-label="Close">×</button>';
    if (o.rot) { var sv = popEl.querySelector('svg'); if (sv) sv.style.transform = 'rotate(' + o.rot + 'deg)'; }
    root.appendChild(popEl);
    var top = o.y !== undefined && o.y !== null && o.y >= H / 2;
    popEl.style.top = (top ? boardEl.offsetTop + 4 : Math.max(4, boardEl.offsetTop + boardEl.offsetHeight - popEl.offsetHeight - 4)) + 'px';
    popEl.querySelector('.pfv-popx').addEventListener('click', closePop);
  }
  function boardTap(ev) {
    if (playing) { if (!(ev.target.closest && ev.target.closest('.pfb-zoom'))) skipNow(); return true; }   // 2.6.96: a tap on the board skips the replay (the Skip button is far from the thumb); 2.9.89: not a tap on the zoom buttons
    var m = ev.target.closest('.mkb');
    if (m) { var e = dispEnvs()[+m.dataset.ev]; if (e) showPop({ t: 'ev', k: e.kind, rot: e.kind === 'gust' ? ROT[e.dir] : 0, y: e.y }); return true; }
    var g = ev.target.closest('.gc[data-ter]');
    if (g) { showPop({ t: 'ter', k: g.dataset.ter, y: +g.dataset.y }); return true; }
    return false;
  }
  function closeSheet() { if (sheetEl && sheetEl.parentNode) sheetEl.parentNode.removeChild(sheetEl); sheetEl = null; }
  function helpSheet() {
    closeSheet(); closePop();
    var row = function (t) { return '<li><span class="pfv-popi">' + svg(t.g, 0) + '</span><span class="pfv-popt"><b>' + esc(t.n) + '</b>' + t.l.filter(function (x) { return x !== WHEN; }).map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + (t.who ? '<i>' + esc(t.who) + '</i>' : '') + (t.chip ? '<em class="pfv-pchip">' + esc(t.chip) + '</em>' : '') + '</span></li>'; };
    var lim = V1.limit || 0;
    sheetEl = document.createElement('div');
    sheetEl.innerHTML = '<button type="button" class="pfv-sheetbg" data-x="1" aria-label="Close"></button><div class="pfv-sheet" role="dialog" aria-label="How the board works"><div class="pfv-sheet-in">'
      + '<div class="hrow"><h2>How the board works</h2><button type="button" class="btn small" data-x="1">Done</button></div>'
      + (document.getElementById('pfi') ? '<p class="hint pfi-again"><button type="button" class="btn small ghost" data-pfintro="1">New to puzzle fights? Read the 4-step intro</button></p>' : '')   // 2.7.57: assets/pfintro.js opens the card in place
      + '<div class="sl">Win and lose</div><ul class="helpl">' + row({ n: 'How a fight ends', g: 'win', l: [ONE ? 'You win when the ' + YIELD + ' bar is full: Hurt and Charm both fill it.' : 'You win when the creature\u2019s health is empty (Hurt) or its charm bar is full (Charm).', 'You lose when your health reaches 0. After ' + (data.turncap || 24) + ' turns the creature loses interest and wanders off (a boss does not).'], who: '' }) + '</ul>'
      + '<div class="sl">The round</div><ul class="helpl">' + row(ENV ? envTurnText() : turnText())
      + row({ n: 'The creature’s aim', g: 'aim', l: ['The red mark is where its next piece goes. Take the cell, or put a piece beside it that no longer fits, and it has to pick again (the chip then says \u201cpicked again\u201d: that is normal, about once every few turns). Blocking only reroutes the hit: the new move is as strong as the old one (a beast also hits harder for each block), so it is not a way to stop damage.' + (V1.aimhit ? ' If its piece is a Hurt and you take the cell with one of YOUR pieces, it strikes that piece instead: the piece breaks (a Guard at least as strong holds) and you take no damage.' : '') + (AIMT ? ' The chip says what it would do now, with your move included (poison ticking at the end of the round and the terrain come on top); tap it for the reasons. ' + RINGHELP + '.' : '')], who: '' })
      + (ONE ? row({ n: 'The ' + YIELD + ' bar', g: 'gust', l: ['One bar, two ways to win. Hurt pieces fill it, Charm pieces fill it. When it is full the creature yields: with more charm than hurt you win it over, otherwise it backs off. A great creature cannot be charmed.'], who: '' }) : '')
      + row({ n: 'Chains', g: 'chain', l: ['A piece you place fires, then every piece linked to it.' + (lim ? ' A chain of ' + lim + ' or more uses up every piece that fired.' : '') + (TEAM ? ' Pieces from different sources in one chain (pal, tool, crop, craft, region, knack, calling): 2 kinds +' + Math.round((V1.team2 - 1) * 100) + '%, 3 or more +' + Math.round(((V1.team3 || V1.team2) - 1) * 100) + '%.' : ''), 'Resolve order: environment pieces, then Guard and Soothe, then Trick, then Hurt and Charm, then Heal and Item. Pieces of one type fire in the order they linked.', 'Tags on your pieces: Quick fires first in its chain, Heavy fires last and then falls away; a Sticky upgrade keeps the piece on the board one round longer.', 'Combos: a piece gets its combo when a partner of your own is anywhere in the same chain, whatever order you put them down in. Trick + Hurt = Ambush, Guard + Hurt = Riposte, Hurt + Hurt = Double Swing (the second Hurt), Soothe + Charm = Calm Charm, Charm + Item = Win Over, Trick + Guard = Bait.', 'A piece of the creature linked into your chain fires for the creature; Thornburst hurts whoever fires it.', 'If its aim fires one of your pieces, your piece works for you.'], who: '' })
      + row({ n: 'Numbers on a lit spot', g: 'num', l: ['Pick a piece and every spot it can go shows what your chain would do there: \u2694 hurt to the creature, \u273F charm, \u2764\u2212 health YOU lose (a creature piece or a Thornburst in your chain). A spot with a red edge costs you health; tap it to see why.', '\u00d7N used: the chain is long enough to use its pieces up. \u2013 nothing counted. \u2605 the fight ends.'], who: '' })
      + row({ n: 'Combos', g: 'combo', l: ['Two of your pieces linked in a set pair fire stronger: Trick then Hurt (Ambush), Guard then Hurt (Riposte), Hurt then Hurt (Double Swing), Soothe then Charm (Calm Charm), Charm then Item (Win Over), Trick then Guard (Bait). The second piece of the pair gets the bonus; its name shows with a sparkle in the plan.'], who: '' })
      + (ASIDE ? row({ n: 'Set aside', g: 'chain', l: ['Instead of placing a piece you can set two hand pieces aside, joined; play the group on a later turn and it fires for more.'], who: '' }) : '')
      + (V1.paltgt ? row({ n: 'Pal targeting', g: 'aim', l: ['A pal piece (\uD83D\uDC3E) you place goes for the creature\u2019s strongest piece on the board after its chain: that piece is knocked off. Strongest = the highest value that is not above the pal piece\u2019s own number (a bigger piece is left alone; a great creature shrugs it off); a tie goes to the piece fewest steps from your pal, then the oldest. No dice: the lit spot shows \uD83D\uDC3E and, once placed, the chip names the piece.'], who: '' }) : '')
      + (V1.firex ? row({ n: 'Creature pieces that stay', g: 'chain', l: ['A creature piece falls away once it has fired twice (the \u00d71 badge marks its last firing). A great creature\u2019s pieces fire three times, and so do the creature\u2019s Guard and Hold pieces; a great creature\u2019s Guard fires four times. Tap a piece to see how many firings it has left.'], who: '' }) : '')
      + row({ n: 'Guard', g: 'guard', l: ['Your guard blocks the creature’s hits. It fades when your turn starts, unless Hold keeps it (what is left of a Hold guard stays up once).'], who: '' })
      + row({ n: 'How long a piece stays', g: 'chain', l: ['The bars and the number under a piece on the board are the rounds it still stays: 2 = it fades in 2 rounds. Red bars and ⌛: it fades at the end of this round.'], who: 'Same for your pieces and the creature’s.' })
      + row({ n: 'Flip', g: 'flip', l: [(FLIP1 ? 'Once a turn, free: ' : 'Free, as often as you like: ') + 'Flip swaps the top and bottom edges of the piece you picked. A faded piece cannot be played right now; tap it to see why.'], who: '' })
      + (ENV ? '</ul><div class="sl">Environment pieces <span>tap one in the Next strip</span></div><ul class="helpl">' + ['sun', 'bramble', 'rain', 'wind', 'mud', 'thorn'].filter(function (k) { return !(NOWM && (k === 'wind' || k === 'mud')); }).map(function (k) { return row(envText(k, null)); }).join('') + '</ul>' : '')
      + (ENV ? '' : '</ul><div class="sl">Terrain <span>tap a ground cell</span></div><ul class="helpl">' + ['sun', 'br', 'mud'].map(function (k) { return row(terrText(k)); }).join('') + '</ul>'
      + '<div class="sl">Events <span>marked a round ahead</span></div><p class="hint">' + WHEN + '</p><ul class="helpl">' + ['sunbeam', 'creep', 'puddle', 'gust', 'thorn'].map(function (k) { return row(evText2(k)); }).join('') + '</ul>')
      + '<div class="sl">Animation speed</div><div class="spdrow">' + [['1', '1×'], ['1.25', '1.25×'], ['2', '2×'], ['0', 'Skip']].map(function (o) { return '<button type="button" class="btn small' + (String(SPD) === o[0] ? ' primary' : ' ghost') + '" data-spd="' + o[0] + '">' + o[1] + '</button>'; }).join('') + '</div>'
      + '<div class="sl">Piece effects</div><div class="spdrow pfa-row">' + [['full', 'Full'], ['light', 'Light'], ['off', 'Off']].map(function (o) { return '<button type="button" class="btn small' + (pfaMode() === o[0] ? ' primary' : ' ghost') + '" data-pfx="' + o[0] + '" aria-pressed="' + (pfaMode() === o[0]) + '">' + o[1] + '</button>'; }).join('') + '</div>'
      + '<p class="hint">How the pieces land and fire in the replay. Light: they land with a wiggle, no edge effects. Off: none.' + (pfaRm() && !pfaChosen() ? ' Your device asks for less motion, so they are off until you pick one.' : '') + '</p>'
      + '</div></div>';
    (root.closest('dialog') || document.body).appendChild(sheetEl);   // inside the Trail's popover when the fight is in one (a modal dialog covers the page)
    sheetEl.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-x]')) { closeSheet(); return; }
      if (ev.target.closest('[data-pfintro]')) { closeSheet(); return; }   // the intro script (listening on the document) opens its card
      var sb = ev.target.closest('[data-spd]'); if (sb) { setSpd(+sb.dataset.spd); helpSheet(); }
      var fb = ev.target.closest('[data-pfx]'); if (fb) { setPfx(fb.dataset.pfx); helpSheet(); }
    });
    var done = sheetEl.querySelector('.btn'); if (done) done.focus();
  }
  // ---- 2.7.55 piece effects (assets/pfanim.js, one overlay canvas): the replay's hooks. Purely visual: they start an effect and return at once; they never add a timer to
  // playTimers or move tt, so the replay's steps come at the same times with the effects on or off. The setting is per device like the animation speed (localStorage pfvfx:
  // full | light | off; none chosen = full, or off when the device asks for reduced motion).
  var pfaCh = null, pfaFx = 0, pfaDone = {}, pfaTrap = {};
  function pfaRm() { try { return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches); } catch (e) { return false; } }
  function pfaChosen() { var v = ''; try { v = window.localStorage.getItem('pfvfx') || ''; } catch (e) {} return v === 'full' || v === 'light' || v === 'off' ? v : ''; }
  function pfaMode() { return pfaChosen() || (pfaRm() ? 'off' : 'full'); }
  function setPfx(v) { if (window.PFAnim) PFAnim.set(v); else try { window.localStorage.setItem('pfvfx', v); } catch (e) {} root.classList.toggle('pfa-place', playing && pfaMode() !== 'off'); }
  function pfaCtx(step) { return { board: boardEl, root: root, w: W, h: H, step: step, slug: data.cslug || '' }; }
  function pfaReset() { pfaCh = null; pfaFx = 0; pfaDone = {}; pfaTrap = {}; if (window.PFAnim) { try { PFAnim.cancel(); } catch (e) {} } }
  function pfaStart() { pfaReset(); root.classList.toggle('pfa-place', !!window.PFAnim && pfaMode() !== 'off'); }   // the replay starts: PFAnim lands the pieces (the old 400 ms drop steps aside)
  /** a piece appears at this step (revealed, the environment's, or yours as its chain starts): it is put down */
  function pfaPlace(id, step) { if (!window.PFAnim || rewind || pfaDone[id]) return; var p = pieceById(id); if (!p) return; pfaDone[id] = 1; try { PFAnim.place(p, pfaCtx(step)); } catch (e) {} }
  /** the chain (pieces in firing order, data.fx) a firing piece belongs to: the replay's events of one chain come one after another, in that order */
  function pfaChain(id) {
    var fx = data.fx || [], j;
    if (pfaCh && pfaCh.ids[pfaCh.i + 1] === id) { pfaCh.i++; return pfaCh.pcs; }
    for (j = pfaFx; j < fx.length; j++) if (fx[j].ids && fx[j].ids[0] === id) { pfaFx = j + 1; pfaCh = { ids: fx[j].ids, i: 0, pcs: fx[j].ids.map(pieceById).filter(function (q) { return !!q; }) }; return pfaCh.pcs; }
    pfaCh = null; var p = pieceById(id); return p ? [p] : [];
  }
  function pfaStep(ev, step) {
    if (!window.PFAnim || rewind) return;
    try {
      PFAnim.tick();   // the step's own time (tests compare them with the effects on and off)
      if (ev.cs && ev.rid) { var rp = pieceById(ev.rid); if (rp && rp.by === 'me') pfaPlace(ev.rid, step); }   // your own piece was on the board from the first frame: it lands as its chain starts
      if (ev.note === 'aoe') { var ao = (PREV && PREV.aoe) || data.aoe; if (ao && ao.cells) PFAnim.aoe(ao.cells, pfaCtx(step)); return; }
      if (!ev.id || ev.note || ev.strike || (ev.env && ev.env !== 'fire')) return;
      var p = pieceById(ev.id); if (p && ev.snr && p.fnew && PFAnim.trap && !pfaTrap[ev.id]) { pfaTrap[ev.id] = 1; PFAnim.trap(p, pfaCtx(step)); }   // 2.7.58 stat pieces (Snare Field): a creature piece comes down on a snare: the trapdoor
      if (p) PFAnim.fire(ev, p, pfaChain(ev.id), pfaCtx(step));
    } catch (e) {}
  }
  function setSpd(v) { SPD = v === 2 ? 2 : v === 1.25 ? 1.25 : v === 0 ? 0 : 1; try { window.localStorage.setItem('pfvspd', String(SPD)); } catch (e) {} drawLegend(); if (!SPD && playing) skipNow(); }
  function onKey(ev) { if (ev.key === 'Escape') { if (sheetEl) closeSheet(); else closePop(); } }

  // ---- the replay: it starts from the ground, forecast and aim as they stood before the turn; each terrain event flashes its mark and what it hit; used-up pieces leave after their side's chain
  function replayStart() {
    if (insp) { insp.hidden = true; picked = null; Array.prototype.forEach.call(boardEl.querySelectorAll('.pfb-picked'), function (c) { c.classList.remove('pfb-picked'); }); }   // 2.6.77: the card never stays open into a replay
    if (PREV) phase = 'pre';
    terOver = {}; movedBack = {}; usedGone = {}; leavingUsed = {}; envDone = {}; flashEnv = null; flashIds = {}; aimHide = false; stepNow = 0; stepNote = ''; aoeFlash = false; aoeLanded = false;
    stripRem = []; stripBad = false; slideIds = {}; fadeIds = {}; fxPop = null;
    if (ENV) { envPre(); drawLegend(); }
    (data.replay || []).forEach(function (ev) { if (ev.env === 'gust' && ev.moved && ev.moved.id !== undefined && typeof ev.x === 'number') movedBack[ev.moved.id] = { x: ev.x, y: ev.y }; });
  }
  var envPush = {};
  function envPre() {   // pieces the environment places this turn stay off the board until its turn plays; a piece Wind pushes starts where it stood
    var pushes = {};
    (data.replay || []).forEach(function (ev) {
      if (ev.env === 'place' && ev.id) hiddenIds[ev.id] = true;
      if (ev.note === 'grows' && ev.id) hiddenIds[ev.id] = true;   // 2.6.985: a Plant's Bramble appears at its own step, not while your turn resolves
      if (ev.env === 'fire' && ev.kind === 'wind' && ev.moved && ev.moved.id !== undefined && ev.dir && DXY[ev.dir]) { var d = DXY[ev.dir]; (pushes[ev.moved.id] = pushes[ev.moved.id] || []).push({ x: ev.moved.x - d[0], y: ev.moved.y - d[1] }); }
    });
    movedBack = {}; envPush = {};
    Object.keys(pushes).forEach(function (id) { movedBack[id] = pushes[id][0]; envPush[id] = pushes[id].slice(1); });
    (data.replay || []).forEach(function (ev) { if (ev.note === 'current' && ev.moved && ev.moved.id !== undefined && typeof ev.moved.fx === 'number') movedBack[ev.moved.id] = { x: ev.moved.fx, y: ev.moved.fy }; });   // 2.6.985: a Water current pushes your piece at its own step, not before
  }
  function replayDone() { qAim = null; root.classList.remove('pf-turnhold'); banMs = 1450; ban1 = 2350; if (ENV && PREV && phase === 'pre') { stripNew = true; stripBad = false; stripRem = []; setTimeout(function () { stripNew = false; drawLegend(); }, 900); }
    fxPop = null; fadeIds = {}; slideIds = {}; phase = 'now'; terOver = {}; movedBack = {}; usedGone = {}; leavingUsed = {}; envDone = {}; flashEnv = null; flashIds = {}; aimHide = false; stepNow = 0; stepNote = ''; aoeFlash = false; aoeLanded = false; }
  function envStepE(ev) {   // one step of the environment's own events: a piece fires in a chain, the environment places, finds no place, pieces fade
    var K = envKind(ev.kind);
    flashIds = {}; fxPop = null; slideIds = {}; fadeIds = {}; stripBad = false;
    if (ev.env === 'fire') {
      flashIds[ev.id] = 1;
      var t = ev.kind === 'sun' ? '\u00d7' + (V1.sun || 2) + ' for ' + (ev.for === 'me' ? 'you' : 'the creature')
        : ev.kind === 'bramble' ? (ev.for === 'me' ? 'creature \u2212' + Math.round(ev.foe || 0) : 'you \u2212' + (ev.me || 0))
        : ev.kind === 'rain' ? (ev.for === 'me' ? '+' + (ev.guard || ev.v || 0) + ' guard' : 'its guard')
        : ev.kind === 'thorn' ? (ev.for === 'me' ? 'you \u2212' + (ev.me || 0) : 'creature \u2212' + Math.round(ev.foe || 0))
        : ev.kind === 'wind' ? (ev.moved ? 'push' : 'no push') : '';
      fxPop = { id: ev.id, t: t, kind: ev.kind };
      stepNote = (ev.for === 'me' ? 'Your chain fires the ' + K.n + ': it works for you. ' : 'The ' + (data.foe || 'creature') + '\u2019s chain links into the ' + K.n + ' and fires it, for the ' + (data.foe || 'creature') + '. ') + (ev.ln || '');   // after 2.6.96: an environment piece works for whoever fires it: say whose chain it was
      if (ev.kind === 'wind' && ev.moved && ev.moved.id !== undefined) {
        var nxt = envPush[ev.moved.id] || []; if (nxt.length) movedBack[ev.moved.id] = nxt.shift(); else delete movedBack[ev.moved.id];
        flashIds[ev.moved.id] = 1; slideIds[ev.moved.id] = ev.dir || 'R';
      }
    } else if (ev.env === 'place') {
      var pi = (PREV && PREV.env ? PREV.env.next : []).findIndex(function (it, i) { return it.kind === ev.kind && stripRem.indexOf(i) < 0; }); if (pi >= 0) stripRem.push(pi);
      flashIds[ev.id] = 1; fxPop = { id: ev.id, t: K.n, kind: ev.kind };
    } else if (ev.env === 'pass') { stripBad = true; }
    else if (ev.env === 'expire') { (ev.ids || []).forEach(function (id) { fadeIds[id] = 1; }); }
    else if (ev.note === 'current' && ev.moved && ev.moved.id !== undefined) { delete movedBack[ev.moved.id]; flashIds[ev.moved.id] = 1; }   // 2.6.985
    else if (ev.note === 'grows' && ev.id) { flashIds[ev.id] = 1; fxPop = { id: ev.id, t: 'Bramble', kind: 'bramble' }; }
    else if (ev.note === 'aoe') { aoeLanded = true; aoeFlash = true; (ev.hit || []).forEach(function (h) { flashIds[h.id] = 1; }); (ev.held || []).forEach(function (id) { flashIds[id] = 1; }); playTimers.push(setTimeout(function () { aoeFlash = false; render(); }, 900)); }   // 2.7.55 boss AOE lands
    render(); drawLegend();
  }
  function envStep(ev) {
    if (ENV) { envStepE(ev); return; }
    var had = flashEnv !== null || Object.keys(flashIds).length > 0;
    flashEnv = null; flashIds = {};
    if (!ev.env) { if (had) render(); return; }
    var envs = (PREV && PREV.envs) || [], k, map = working().map;
    for (k = 0; k < envs.length; k++) if (!envDone[k] && envs[k].kind === ev.env && envs[k].x === ev.x && envs[k].y === ev.y) { flashEnv = k; break; }
    if (EVT[ev.env] && typeof ev.x === 'number') { if (ev.drop) terOver[ev.drop] = ''; terOver[ev.x + ',' + ev.y] = EVT[ev.env]; }   // 2.7.05: the oldest patch fades at this step
    if (ev.env === 'gust' && ev.moved && ev.moved.id !== undefined) { delete movedBack[ev.moved.id]; flashIds[ev.moved.id] = 1; }
    if (ev.env === 'thorn' || ev.env === 'creep') Object.keys(map).forEach(function (key) { var p = map[key]; if (p.by !== 'none' && !p.gone && p.id !== undefined && Math.abs(p.x - ev.x) + Math.abs(p.y - ev.y) <= (ev.env === 'thorn' ? 1 : 0)) flashIds[p.id] = 1; });
    if (ev.env === 'bramble') { if (ev.ids && ev.ids.length) ev.ids.forEach(function (id) { flashIds[id] = 1; }); else Object.keys(map).forEach(function (key) { var p = map[key]; if (p.by !== 'none' && !p.gone && p.id !== undefined && terAt(p.x, p.y) === 'br') flashIds[p.id] = 1; }); }
    render();
    if (flashEnv !== null) { var done = flashEnv; playTimers.push(setTimeout(function () { envDone[done] = 1; }, 10)); }   // its mark stays for this step, then it is gone
  }
  /** the replay takes at most REPLAY_MS (16.9 s at 1x, 8.46 s at 2x since 2.8.78: 1x is half the old speed) however many events there are: the creature's banner is short, the pieces' steps shrink by RF to fit. */
  var REPLAY_MS = 8460, REPLAY_MS1 = 16920;   // Josh: the replay is too fast to follow at 4.6 s, 8.46 s at 1x (half at 2x)
  function replayScale() {
    var n = (data.replay || []).length, ups = 0, g = data.gone || [];
    if (g.some(function (x) { return x.used === 'me'; })) ups++;
    if (g.some(function (x) { return x.used === 'foe' || (x.fell && !x.used && x.by === 'foe'); })) ups++;
    var steps = n + (hideSpawn && spawnPiece() ? 1 : 0);   // after 2.6.96: the board's piece for the creature is a step too
    if (SPD >= 2) return Math.max(0.1, Math.min(1, (REPLAY_MS - (200 + 700)) / Math.max(1, steps * 950 + ups * 850)));   // 2x: the old numbers
    return Math.max(0.1, Math.min(1, (REPLAY_MS1 - (130 + 1150)) / Math.max(1, (steps + ups) * 1350)));   // 1x (and 1.25x, same shape, all / SPD): the cap is 16.9 s at 1x
  }
  function useUpStep(side, tt) {
    var ids = (data.gone || []).filter(function (g) { return g.used === side || (side === 'foe' && g.fell && !g.used && g.by === 'foe'); }).map(function (g) { return g.id; });
    if (!ids.length) return tt;
    playTimers.push(setTimeout(function () { ids.forEach(function (id) { leavingUsed[id] = 1; }); flashEnv = null; flashIds = {}; stepNote = side === 'me' ? 'A chain of ' + (V1.limit || 3) + ' or more: the pieces that fired are used up.' : 'Pieces that fired their last time, or in a chain of ' + (V1.limit || 3) + ', fall away.'; render(); }, tt));
    playTimers.push(setTimeout(function () { ids.forEach(function (id) { usedGone[id] = 1; delete leavingUsed[id]; }); render(); }, tt + T1(1270 * RF, 800 * RF)));
    return tt + T1(1350 * RF, 850 * RF);
  }

  /** 2.6.78: the result card of a fight that is over waits (the server marks the fight pfv-endwait) until the last turn has been replayed in full, then it fades in. A skipped or absent replay shows it at once. */
  function endReveal() { if (!root.classList.contains('pfv-endwait')) return; root.classList.remove('pfv-endwait'); root.classList.add('pfv-endin'); var eb = document.getElementById('pf-end'); if (eb && !playing) eb.disabled = false; }
  /** 2.6.79 (Josh: "reload still occurring on End turn"): nothing reloads (checked on an emulated phone, no navigation, no plain submit), but the turn is swapped in place and for a moment the board and hand are EMPTY until the new script has drawn them: it looks like a quick reload.
   So the old fight is snapshotted when a form is sent (canvases copied) and shown, frozen, over the new fight until the new board is drawn; then it goes. */
  /* 2.6.96 (owner: "I started a new combat after winning an old one ... resolves on refresh"): the snapshot was taken on EVERY form sent from the fight, the result card's Collect / Continue and Run too, and it then waited
     15 s for any new #pfight. The page after Collect has none, so it kept waiting, and the next encounter's pre-fight screen (pfv_assets: <i id="pfight" hidden>) got the frozen finished fight laid over it, fixed,
     for good (no board script runs there to take it away). Now: only a turn's forms take it, only a new BOARD fight gets it, and the wait ends with the swap that answers the form. */
  var GHOST_DO = { pfb_play: 1, pfb_pass: 1, pfb_flip: 1, pf_redraw: 1 };   // the forms whose answer is this same fight's next turn
  function ghostSnap(ev) {
    var dv = ev && ev.target && ev.target.querySelector ? ev.target.querySelector('input[name=do]') : null;
    if (!dv || !GHOST_DO[dv.value]) return;
    try {
      var r = root.getBoundingClientRect(), g = root.cloneNode(true), a = root.querySelectorAll('canvas'), b = g.querySelectorAll('canvas'), i;
      for (i = 0; i < a.length && i < b.length; i++) { try { b[i].getContext('2d').drawImage(a[i], 0, 0); } catch (e) {} }
      g.removeAttribute('data-turn');
      if (root.classList.contains('pft-built')) { /* the puzzle table look styles by id (#pfight, #pf-go ...): keep the ids on the frozen copy, which sits AFTER the new fight, so getElementById still finds the new one's */ }
      else { g.removeAttribute('id'); Array.prototype.forEach.call(g.querySelectorAll('[id]'), function (x) { x.removeAttribute('id'); }); }
      Array.prototype.forEach.call(g.querySelectorAll('script, form, [hidden]'), function (x) { if (x.parentNode) x.parentNode.removeChild(x); });
      g.classList.add('pfv-ghost'); g.setAttribute('aria-hidden', 'true');
      var gh = window.__pfbGhost = { n: g, t: Date.now(), x: r.left, y: r.top, w: r.width, h: r.height, bg: '#2b1d14', shown: false };
      if (window.__pfbGhostObs) window.__pfbGhostObs.disconnect();
      var place = function () {   // the moment the new fight is swapped in (before anything is painted), the frozen old one goes over it
        var n = document.getElementById('pfight'); if (!n || n === root || !n.parentNode || n.dataset.mode !== 'board' || gh.shown) return;   // a board fight only: its script (ghostShow) takes the copy away
        gh.shown = true; obs.disconnect(); g.style.left = gh.x + 'px'; g.style.top = gh.y + 'px'; g.style.width = gh.w + 'px'; g.style.height = gh.h + 'px'; g.style.backgroundColor = gh.bg; n.parentNode.insertBefore(g, n.nextSibling);
        setTimeout(function () { if (g.parentNode) g.parentNode.removeChild(g); }, 8000);   // never left up for good (a new script that did not start)
      };
      var obs = window.__pfbGhostObs = new MutationObserver(place);
      var done = function () { document.removeEventListener('gv:swapped', done); place(); if (!gh.shown) { obs.disconnect(); if (window.__pfbGhost === gh) window.__pfbGhost = null; } };   // the swap that answers this form is over: no new fight in it = no copy
      document.addEventListener('gv:swapped', done);
      obs.observe(document.body, { childList: true, subtree: true }); setTimeout(function () { obs.disconnect(); document.removeEventListener('gv:swapped', done); }, 15000);
    } catch (e) { window.__pfbGhost = null; }
  }
  function ghostShow() {   // the new script has started: take the ghost away when the new board is drawn
    var gh = window.__pfbGhost; window.__pfbGhost = null;
    if (!gh || !gh.shown) return;
    if (Date.now() - gh.t > 15000) { if (gh.n.parentNode) gh.n.parentNode.removeChild(gh.n); return; }   // too old to be this turn's: just take it away
    var g = gh.n, t0 = Date.now(), tm = setInterval(function () {
      var drawn = boardEl.children.length > 0 && !!boardEl.querySelector('canvas, .pfb-cell') && document.querySelectorAll('#pf-hand .pf-tile').length > 0 && (!root.classList.contains('pf-table') || root.classList.contains('pft-built'));   // the table look: the copy stays until the new stage is built (pftable.js removes pf-table when it cannot)
      if ((drawn && Date.now() - t0 > 120) || Date.now() - t0 > 2500) { clearInterval(tm); if (g.parentNode) g.parentNode.removeChild(g); }
    }, 40);
  }
  // ---- T12: the one bar (a damage segment and a charm segment), the plan line for the aim, the End turn button that passes
  var oneV = { tot: data.fh || 0, ch: data.bar || 0 };
  function oneBar(tot, ch, max) {   // the bar the page drew: both segments and the words move with the replay (tot = damage + charm, ch = charm)
    var el = root.querySelector('.pf-fhp.pf-one'); if (!el) return false;
    if (tot !== null) oneV.tot = +tot; if (ch !== null) oneV.ch = +ch;
    var t = Math.min(max, Math.max(0, oneV.tot)), c = Math.min(t, Math.max(0, oneV.ch)), d = t - c;
    var fd = el.querySelector('.fhfill'), fc = el.querySelector('.chfill'), b = el.querySelector('b');
    if (fd) fd.style.width = (100 * d / max) + '%'; if (fc) fc.style.width = (100 * c / max) + '%';
    var tn = Math.round(t), cn = Math.round(c), dn = Math.max(0, tn - cn), mx = Math.round(max), head = YIELD + ' ' + tn + '/' + mx + ': hurt ' + dn + ', charm ' + cn;
    if (b) b.textContent = tn + '/' + mx;
    el.title = head; el.setAttribute('aria-label', (el.getAttribute('aria-label') || '').replace(/^[^:]*\d+ of \d+: hurt \d+, charm \d+/, YIELD + ' ' + tn + ' of ' + mx + ': hurt ' + dn + ', charm ' + cn));
    return true;
  }
  function barParts(j) {   // the plan line's bar part: one bar, or the 2.6.94 health and charm bars
    var ps = [];
    if (ONE) {
      if (j.fh && j.bar) { var dd = (j.fh[1] - j.bar[1]) - (j.fh[0] - j.bar[0]), dc = j.bar[1] - j.bar[0], q = [];
        if (dd > 0.04) q.push('hurt +' + Math.round(dd)); if (dc > 0.04) q.push('charm +' + Math.round(dc));
        if (q.length) ps.push(YIELD + ' ' + Math.round(j.fh[0]) + ' \u2192 ' + Math.round(j.fh[1]) + ' of ' + Math.round(j.fh[2]) + ' (' + q.join(', ') + ')'); }
      return ps;
    }
    if (j.fh && j.fh[1] > j.fh[0]) ps.push('Creature health ' + Math.ceil(j.fh[2] - j.fh[0]) + ' \u2192 ' + Math.ceil(j.fh[2] - j.fh[1]));
    if (j.bar[1] > j.bar[0]) ps.push('Charm ' + Math.round(j.bar[0]) + ' \u2192 ' + Math.round(j.bar[1]) + ' of ' + Math.round(j.bar[2]));
    return ps;
  }
  function aimPlanLine(j) {   // after your placement: the creature's aim as it would stand (aimtot fights)
    aimLive = AIMT && j && j.aim ? j.aim : null; paintRings();   // the rings follow the new aim
    if (planEl) planEl.classList.remove('pf-hasaim');
    if (!AIMT || !j.aim || !planEl) return;
    var a = j.aim, txt, why = '', dispA = data.aim || {};
    if (a.broken) txt = a.broken === 'slow' ? 'Its aim is gone: it loses its turn.' : 'Its aim is broken: it will pick again.';
    else { var b = aimBits({ t: dispA.t, v: dispA.v, tot: a }); txt = b ? 'Its aim now ' + b.head + '.' : ''; why = b && b.why.length ? 'Because: ' + b.why.join(', ') + '.' : ''; }
    if (!txt) return;
    var li = document.createElement('li'); li.className = 'pf-plan-aim'; li.textContent = '\uD83C\uDFAF ' + txt; planEl.appendChild(li); planEl.classList.add('pf-hasaim');
    if (why) { var lw = document.createElement('li'); lw.textContent = why; planEl.appendChild(lw); }   // the reasons show when the plan line is opened
  }
  function passMode(busy) {   // a free pass: with nothing placed or picked, End turn says Pass and posts the pass form (no second button)
    if (!FREEP || !go) return;
    var pm = !busy && !data.start && !data.won && !redrawMode && !data.held && moves.length === 0 && selected === null;
    go.textContent = pm ? 'Pass' : data.start ? 'Confirm start' : 'End turn';
    go.setAttribute('form', pm ? 'pf-pform' : 'pf-form'); go.disabled = busy || (!pm && moves.length === 0);
    go.title = pm ? 'Skip your turn: no piece is played, the round goes on' : ''; go.classList.toggle('pfv-pass', pm);
  }
  // ---- 2.7.01 costly cell (learn.md item 1): a lit spot whose chain costs your health has a red edge and names the cause; once placed, the line above End turn says it; in the first fights End turn asks once
  function costNames(q) {
    var out = [];
    (q && q.hw || []).forEach(function (w) { var t = w[1] === 'foe' ? 'the ' + (data.foe || 'creature') + '\u2019s ' + w[0] : w[1] === 'me' ? 'your ' + w[0] : w[0]; if (out.indexOf(t) < 0) out.push(t); });
    return out.join(' and ');
  }
  function costPlaced() {
    if (!planQ || !planQ.hp || !moves.length || (moves[0].k !== 'p' && moves[0].k !== 'c') || playing || submitted) return '';
    var nm = costNames(planQ), t = (nm ? 'This fires ' + nm + '. ' : 'This move costs health. ') + 'You lose ' + planQ.hp + ' health.';
    return costOk ? t + (planFree ? ' A lit spot that costs nothing was open.' : '') + ' Tap End turn again to play it anyway.' : t;
  }
  function costAsk(ev) {   // a capture listener on End turn: the first tap on a costly move (with a free spot open) only asks
    if (!COSTW || costOk || !planFree || !costPlaced()) return;
    ev.preventDefault(); ev.stopImmediatePropagation(); costOk = true; render();
  }
  // ---- 2.7.01 guided first turns (learn.md item 4): one line of coaching on the first turns of a gnome's first fights, never in the way; the close button switches it off for good (pfb_guideoff).
  //      Also the stall nudge (learn.md item 11: from turn data.stall while the bar is under half) and the Hint button (item 10: the server's pick from public information; a free hint, data.hints a fight)
  var GUIDE = !!data.guide, guideEl = null, guideTx = null, guideGone = false, stallGone = false, hintBtn = document.getElementById('pf-hint'), hintAt = null, hintMsg = '', hintBusy = false, hintLeft = +data.hints || 0;
  function turnNo() { return +((form.querySelector('[name=turn]') || {}).value || 0); }
  function barFill() { var f = (+data.fh || 0) / Math.max(0.1, +data.fhmax || 1); if (!ONE && data.charmable && data.barmax) f = Math.max(f, (+data.bar || 0) / data.barmax); return f; }
  function guideText() {
    if (playing || submitted || data.won || rewind) return ['', ''];
    if (hintMsg) return ['hint', hintMsg];
    if (GUIDE && !guideGone) {
      if (data.start) return ['guide', moves.length ? 'Tap Confirm start. The ' + (data.foe || 'creature') + ' picks its side of the blank too, hidden.' : selected !== null ? 'Now tap a lit spot beside the blank \u2726: that side of the blank is where you start.' : 'Your first move: tap a piece in your hand.'];
      if (turnNo() <= 2) return ['guide', moves.length ? 'Your piece fires, then every piece linked to it: that is your chain. Tap End turn.' : selected !== null ? 'Tap a lit spot. Its numbers are what your chain does there: \u2694 hurt, \u273F charm, \u2764\u2212 health you lose.' : 'Tap a piece in your hand. Put it where it links to other pieces, so they fire in your chain.'];
    }
    if (+data.stall && turnNo() >= +data.stall && !stallGone && !data.start && barFill() < 0.5) return ['stall', 'Stuck? Link to a Bramble or to your own pieces for a longer chain' + (hintBtn && hintLeft > 0 ? ', or tap Hint.' : '.')];
    return ['', ''];
  }
  function guideDraw() {
    if (!guideEl) return;
    var g = guideText(); guideEl.hidden = !g[1]; guideEl.dataset.k = g[0]; if (guideTx.textContent !== g[1]) guideTx.textContent = g[1];
    if (hintAt && selected === hintAt.i) { var c = boardEl.querySelector('.pfb-lit[data-x="' + hintAt.x + '"][data-y="' + hintAt.y + '"]'); if (c) c.classList.add('pfv-hint'); }
    tiles.forEach(function (t, i) { t.classList.toggle('pfv-hinted', !!hintAt && i === hintAt.i && !moves.length); });
    if (hintBtn) { hintBtn.disabled = playing || submitted || !!data.won || !!data.start || hintBusy || (hintLeft <= 0 && !hintAt); var hl = hintBtn.querySelector('small'); if (hl) hl.textContent = String(hintLeft); }
  }
  function guideClose() {
    var k = guideEl.dataset.k;
    if (k === 'hint') { hintMsg = ''; hintAt = null; }
    else if (k === 'stall') stallGone = true;
    else if (k === 'guide') {
      guideGone = true;
      var fd = new FormData(), qs = function (n) { var e = form.querySelector('[name=' + n + ']'); return e ? e.value : ''; };
      fd.append('csrf', qs('csrf')); fd.append('do', 'pfb_guideoff'); fd.append('nonce', qs('nonce'));
      if (typeof fetch === 'function') fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'pfguide' } }).catch(function () {});
    }
    render();
  }
  function askHint() {
    if (hintBusy || playing || submitted || data.won || data.start) return;
    if (hintAt) { if (selected !== hintAt.i && usable(hintAt.i)) select(hintAt.i); else render(); return; }   // the same turn: the same hint, nothing counted
    hintBusy = true; render();
    var fd = new FormData(), qs = function (n) { var e = form.querySelector('[name=' + n + ']'); return e ? e.value : ''; };
    fd.append('csrf', qs('csrf')); fd.append('do', 'pfb_hint'); fd.append('nonce', qs('nonce')); fd.append('turn', qs('turn'));
    fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'pfhint' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        hintBusy = false;
        if (!j || !j.ok) { hintMsg = (j && j.err) || 'No hint this time.'; render(); return; }
        hintAt = { i: j.i, x: j.x, y: j.y }; hintMsg = '\uD83D\uDCA1 ' + j.why; hintLeft = j.left;
        if (selected !== j.i && usable(j.i)) select(j.i); else render();
      })
      .catch(function () { hintBusy = false; hintMsg = 'No hint: the server did not answer.'; render(); });
  }
  function guideBoot() {
    guideEl = document.createElement('div'); guideEl.className = 'pfv-guide'; guideEl.id = 'pfv-guide'; guideEl.setAttribute('role', 'status'); guideEl.hidden = true;
    guideTx = document.createElement('span'); guideTx.className = 'gt'; guideEl.appendChild(guideTx);
    var x = document.createElement('button'); x.type = 'button'; x.className = 'gx'; x.textContent = '\u2715'; x.setAttribute('aria-label', 'Hide this tip'); x.title = 'Hide this tip'; x.addEventListener('click', guideClose); guideEl.appendChild(x);
    var at = rowEl || boardEl; at.parentNode.insertBefore(guideEl, at);
    if (hintBtn) hintBtn.addEventListener('click', askHint);
  }
  function v1Boot() {
    guideBoot();
    if (go) go.addEventListener('click', costAsk, true);
    if (pform && FREEP) pform.addEventListener('submit', function (e) { if (submitted || playing) { e.preventDefault(); return; } submitted = true; go.disabled = true; undo.disabled = true; });
    root.addEventListener('submit', ghostSnap, true);
    root.addEventListener('click', function (ev) { if (playing && !ev.defaultPrevented && (data.won || !(ev.target.closest && ev.target.closest(NOSKIP)))) skipNow(); });   // 2.9.81: the turn that ends the fight: a tap anywhere on the fight skips its replay, so the result card (and its button) is never more than a tap away; 2.9.89 (owner): every turn's replay, unless the tap is on a control
    // 2.9.89: the skip happens as the finger (or the mouse button) comes up, not at the click: on a busy phone the click can come a few hundred ms later. A finger that moves (a scroll,
    // a pinch: the browser cancels the pointer) is not a tap. The click of that same tap is then eaten (a click at the same place within 0.9 s), so it does not also open a piece card
    // or pick a spot on the board that has just been drawn.
    root.addEventListener('pointerdown', function (ev) { skipDown = null; if (!playing || ev.isPrimary === false || (ev.button !== undefined && ev.button > 0)) return; if (!data.won && ev.target.closest && ev.target.closest(NOSKIP)) return; skipDown = { id: ev.pointerId, x: ev.clientX, y: ev.clientY }; });
    root.addEventListener('pointercancel', function () { skipDown = null; });
    root.addEventListener('pointerup', function (ev) { var d = skipDown; skipDown = null; if (!d || !playing || d.id !== ev.pointerId || Math.abs(ev.clientX - d.x) > 12 || Math.abs(ev.clientY - d.y) > 12) return; skipNow(); skipEat = { x: ev.clientX, y: ev.clientY }; clearTimeout(skipEatT); skipEatT = setTimeout(function () { skipEat = false; }, 900); });
    root.addEventListener('click', function (ev) { if (!skipEat) return; var near = Math.abs(ev.clientX - skipEat.x) < 16 && Math.abs(ev.clientY - skipEat.y) < 16; skipEat = false; clearTimeout(skipEatT); if (near) { ev.stopPropagation(); ev.preventDefault(); } }, true);   // only the click of that tap (the redraw can drop it, then a tap elsewhere is a plain tap)
    ghostShow();
    if (data.bar !== undefined && data.barmax) setBar(willReplay && data.replay0 && data.replay0.bar !== undefined ? data.replay0.bar : data.bar, data.barmax);   // 2.6.80: the N/100 number is there from the first frame
    if (willReplay && data.replay0) { setFh(data.replay0.fh || 0, data.fhmax); setHp(data.replay0.hp); setGuard(data.replay0.g); setFoeGuard(data.replay0.fg); }   // 2.6.88: the page is sent with the NEW health, guard and creature health in it; until the replay reaches the piece that changes them they show what they were before the turn
    if (!willReplay || !SPD || !(data.replay && data.replay.length)) endReveal();
    else setTimeout(endReveal, 40000);   // never hold the card for ever (a replay that never ran)
    drawLegend();
    if (rowEl) rowEl.addEventListener('click', function (ev) { if (ev.target.closest('[data-a=played]')) { trackOpen = !trackOpen; root.classList.toggle('pftk-open', trackOpen); drawRows(); return; } var ab = ev.target.closest('[data-a=aim]'); if (ab) { showPop({ t: 'aim', k: 'aim', y: null }); drawRows(); return; } var b = ev.target.closest('[data-ev]'); if (!b) return; var e = dispEnvs()[+b.dataset.ev]; if (e) showPop({ t: 'ev', k: e.kind, rot: e.kind === 'gust' ? ROT[e.dir] : 0, y: e.y }); });
    if (legendEl) legendEl.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'); if (!b) return;
      if (b.dataset.en !== undefined) { var it = stripItems()[+b.dataset.en]; if (it) showPop({ t: 'envp', k: it.kind, life: it.life, y: null }); }
      else if (b.dataset.ter) showPop({ t: 'ter', k: b.dataset.ter, y: null });
      else if (b.dataset.a === 'turn') showPop({ t: 'turn', k: 'turn', y: null });
      else if (b.dataset.a === 'help') helpSheet();
      else if (b.dataset.a === 'spd') setSpd(SPD === 1 ? 1.25 : SPD === 1.25 ? 2 : SPD === 2 ? 0 : 1);
    });
    if (flipBtn) flipBtn.addEventListener('click', doFlip);
    wrapEl = document.createElement('div'); wrapEl.className = 'pfv-bwrap'; boardEl.parentNode.insertBefore(wrapEl, boardEl); wrapEl.appendChild(boardEl);   // the board takes the room that is left: the fight fits the window
    if (window.pfvFrame) window.pfvFrame();
    window.addEventListener('resize', refit);
    if (typeof ResizeObserver === 'function') { wrapObs = new ResizeObserver(function () { fitBoard(); }); wrapObs.observe(wrapEl); }
    document.addEventListener('keydown', onKey);
    if (insp) wrapEl.appendChild(insp);   // 2.6.76: the piece card is an overlay on the top of the board room when there is no room to dock it
    var ge0 = root.querySelector('.pf-guard'); if (ge0) { ge0.title = 'Guard: blocks the creature\u2019s hits. Your guard fades when your turn starts, unless Hold keeps it.'; ge0.setAttribute('aria-label', ge0.title); }   // 2.6.77
    dockEl = document.createElement('div'); dockEl.className = 'pfv-dock'; dockEl.id = 'pfv-dock'; if (legendEl && legendEl.parentNode) legendEl.parentNode.insertBefore(dockEl, legendEl.nextSibling);   // 2.6.77: docked card (in the flow) between the board and the hand
    if (dockEl.parentNode && optsEl) { pairEl = document.createElement('div'); pairEl.className = 'pfv-pair'; dockEl.parentNode.insertBefore(pairEl, dockEl); pairEl.appendChild(dockEl); pairEl.appendChild(optsEl); }   // 2.6.90 (Josh): the piece card and "Or set aside with" are one row, side by side
    if (histEl && typeof MutationObserver === 'function') { dockMo = new MutationObserver(function () { if (dockOn) dockFill(); }); dockMo.observe(histEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] }); }
    document.addEventListener('pointerdown', inspOut, true);
    if (window.pfvSizes) window.pfvSizes();
  }
  /** 2.6.76: the piece card shows the same chips, life and tag words as the Puzzle box's detail sheet (PFSheet, assets/pfv1box.js): one line under the text, the card stays slim. */
  function inspExtra(i) {
    var d = data.hand && data.hand[i], t = document.getElementById('pfi-desc'); if (!t || !d || !window.PFSheet) return;
    var old = insp.querySelector('.pfi-ch'); if (old) old.parentNode.removeChild(old);
    var TY = { hurt: 'Hurt', guard: 'Guard', heal: 'Heal', charm: 'Charm', soothe: 'Soothe', trick: 'Trick', item: 'Item' }, RN = ['', 'Common', 'Uncommon', 'Rare', 'Masterwork'];
    var pv = d.v !== undefined ? d.v : +(tiles[i] && tiles[i].dataset.v) || 0, pc = { t: d.t, ty: TY[d.t] || d.t, v: pv, rn: d.rank ? RN[d.rank] : '', rk: d.rank || 0, src: d.src && d.src !== 'knack' ? d.src : '', life: 0 };
    var el = document.createElement('div'); el.className = 'pfi-ch'; el.innerHTML = window.PFSheet.chips(pc) + (d.life ? ' <span class="ch">stays ' + d.life + '</span>' : '') + (window.PFSheet.typeText ? '<div class="pfi-tx">' + window.PFSheet.esc(window.PFSheet.typeText(d.t, pv)) + '</div>' : '');   // 2.6.96: what the piece type does, in words insp.querySelector('.pf-itext').appendChild(el);
  }
  function inspOut(ev) {   // a tap outside the piece card closes it
    if (!insp || insp.hidden || insp.contains(ev.target)) return;
    insp.hidden = true; picked = null; Array.prototype.forEach.call(boardEl.querySelectorAll('.pfb-picked'), function (c) { c.classList.remove('pfb-picked'); });
  }
  function v1Off() { closeSheet(); closePop(); document.removeEventListener('pointerdown', inspOut, true); document.removeEventListener('keydown', onKey); window.removeEventListener('resize', refit); if (wrapObs) wrapObs.disconnect(); if (dockMo) dockMo.disconnect(); }

  /** 2.6.77: the board keeps the art's own proportion at every size (a cell is the piece's body, 56 x 40, never stretched; the pieces scale with it). It is as large as the width and its share of the height allow. A tall phone has height to spare: it goes to the hand (larger pieces, uniformly scaled), a docked card under the board (the picked piece, or the last plays and what comes next), 44px+ buttons, bigger gaps between the rows; what is left is split above and under the whole block. Nothing here changes a piece's proportion. */
  var fitBusy = false, dockEl = null, dockOn = false, dockMo = null, pairEl = null;
  function handAR() { var P = window.PFParts, S = P && P.ok && P.atlas && P.atlas.sizes && P.atlas.sizes.strip; return S && P.atlas.version === 47 ? S.piece[1] / S.piece[0] : 52 / 74; }   // 2.6.89: the hand shows the strip-size piece; the jigsaw piece is 82 x 73, the old one 74 x 52
  var HAND_W = function () { return window.innerWidth <= 560 ? 74 : 112; };
  function fitVars(v) { var st = root.style; ['--pfv-gap', '--pfv-btn', '--pfv-hw', '--pfv-hh', '--pfv-dock', '--pfv-leg', '--pfr-hand', '--pfr-board'].forEach(function (k) { if (v && v[k] !== undefined) st.setProperty(k, v[k]); else st.removeProperty(k); }); }
  function setDock(on) {
    if (on === dockOn || !dockEl) return; dockOn = on; root.classList.toggle('pfv-dockon', on);
    if (insp) { if (on) dockEl.insertBefore(insp, dockEl.firstChild); else if (wrapEl) wrapEl.appendChild(insp); }   // the card docks under the board (in the flow) or, with no room to spare, lies over the board room
  }
  /* 2.8.78 (Josh: "go with thumb rails"): a phone held sideways (landscape, under 600 px high) lays the fight out in three columns: your hand down the left edge, the board in the middle,
     the bars, tips and buttons down the right edge (assets/pfv1.css, the .pfv-fit grid under the same media test). The hand pieces are sized to the column's height (one piece per fifth of it), the board to its column.
     A bigger window keeps the three columns together in the middle (the panel is at most 1080 px wide and centred). */
  var railsMq = window.matchMedia ? window.matchMedia('(orientation: landscape) and (max-height: 599px) and (min-width: 560px)') : null;
  function railsFit() { return !!(railsMq && railsMq.matches && document.body.classList.contains('game')); }
  function fitRails() {
    var ar = fitTW / fitTH, n = Math.max(1, tiles.filter(function (t) { return !t.hidden; }).length || tiles.length || 5), cs = getComputedStyle(root);
    var H = root.clientHeight - (parseFloat(cs.paddingTop) || 0) - (parseFloat(cs.paddingBottom) || 0), gap = 6, k = handAR();
    var hh = Math.floor((H - 20 - gap * (n - 1)) / n), hw = Math.round(hh / k), cap = Math.round(Math.min(120, root.clientWidth * 0.14));
    if (hw > cap) { hw = cap; hh = Math.round(hw * k); }
    fitVars({ '--pfv-btn': '44px', '--pfv-gap': '4px', '--pfv-leg': '30px', '--pfv-dock': '46px', '--pfv-hw': hw + 'px', '--pfv-hh': hh + 'px', '--pfr-hand': (hw + 4) + 'px' });
    setDock(true); wrapEl.style.flex = ''; wrapEl.style.height = '';
    var r = wrapEl.getBoundingClientRect(); if (r.height < 30 || r.width < 30) return;
    var w = Math.floor(Math.min(r.width - 4, (r.height - 4) * ar, fitTW * 4.5)), h = Math.round(w / ar);
    boardEl.style.maxWidth = 'none'; boardEl.style.aspectRatio = fitTW + ' / ' + fitTH; boardEl.style.width = w + 'px'; boardEl.style.height = h + 'px';
    root.style.setProperty('--pfr-board', (w + 4) + 'px');   // the board's column shrinks to the board, so hand, board and rail sit together in the middle of a wide window
    if (dockOn) { root.classList.toggle('pfv-docks', true); if (insp && !insp.hidden && selected === null && picked === null) insp.hidden = true; dockEl.style.setProperty('--pfv-dockh', dockEl.clientHeight + 'px'); dockFill(); }
  }
  function fitBoard() {
    if (fitBusy || !wrapEl || !fitTW || !root.classList.contains('pfv-fit')) return;
    fitBusy = true;
    try {
      var ar = fitTW / fitTH, base = {}, r, w, h, rem, hw0 = HAND_W(), hh0 = Math.round(hw0 * handAR()), n = tiles.length || 5, d0 = 46, rows = (data.h || 5);
      fitVars({ '--pfv-btn': '44px', '--pfv-dock': d0 + 'px' }); wrapEl.style.flex = ''; wrapEl.style.height = ''; setDock(true);   // the card is docked always, never over the board
      r = wrapEl.getBoundingClientRect(); if (r.height < 30 || r.width < 30) return;
      w = Math.floor(Math.min(r.width, r.height * ar, fitTW * 1.7)); h = Math.round(w / ar);
      if (h < 27 * rows) { d0 = 34; fitVars({ '--pfv-btn': '44px', '--pfv-dock': d0 + 'px' }); r = wrapEl.getBoundingClientRect(); w = Math.floor(Math.min(r.width, r.height * ar, fitTW * 1.7)); h = Math.round(w / ar); }   // a small screen: the card is one line high so the cells stay readable
      boardEl.style.maxWidth = 'none'; boardEl.style.aspectRatio = fitTW + ' / ' + fitTH; boardEl.style.width = w + 'px'; boardEl.style.height = h + 'px';
      rem = Math.floor(r.height - h) - 4;
      if (rem >= 10) {
        var v = { '--pfv-btn': '44px', '--pfv-dock': d0 + 'px' }, dock = d0, hs = 1, gaps = Math.max(1, Array.prototype.filter.call(root.children, function (k) { return !/^(absolute|fixed)$/.test(getComputedStyle(k).position); }).length - 1);   // 3.0.01: not the overlays (the bar's tip, the turn banner, a piece's pop-up): they come and go with taps, and counting them changed the gaps (the board 2 px off after a tap on the bar, tests/pf_tapskip.js at 430x900)
        if (rem >= 8) { v['--pfv-btn'] = '48px'; rem -= 4; }
        var avail = handEl.clientWidth, hsW = Math.min(1.5, avail / (hw0 * (n - 0.12 * (n - 1)))), hcost = function (x) { return Math.round(hh0 * (x - 1)); };
        hsW = Math.max(1, Math.floor(hsW * 20) / 20);
        if (rem >= 12 + 20) { dock = 66; rem -= 20; }
        hs = hsW; if (hcost(hs) > rem - (dock ? 0 : 0)) hs = Math.max(1, Math.floor((1 + Math.max(0, rem) / hh0) * 20) / 20);
        rem -= hcost(hs);
        { var more = Math.min(54, rem); dock += more; rem -= more; }
        if (rem >= 8) { v['--pfv-leg'] = '34px'; rem -= 8; }
        var gx = Math.max(0, Math.min(18, Math.floor(rem / gaps))); rem -= gx * gaps;
        v['--pfv-gap'] = (3 + gx) + 'px'; v['--pfv-hw'] = Math.round(hw0 * hs) + 'px'; v['--pfv-hh'] = Math.round(hh0 * hs) + 'px';
        v['--pfv-dock'] = dock + 'px';
        fitVars(v);
        if (rem > 6) { wrapEl.style.flex = '0 1 auto'; wrapEl.style.height = h + 'px'; }   // what is left: the whole block is centred, one band over it and one under it (the rows give way first if something grows)
        // the card, the hand and the buttons must not push the board out of its room: if they did, take the extras back step by step
        var tries = 0; while (tries++ < 4 && wrapEl.getBoundingClientRect().height < h - 1 && (v['--pfv-hw'] !== hw0 + 'px' || v['--pfv-dock'] !== d0 + 'px')) {
          if (v['--pfv-dock'] !== d0 + 'px') v['--pfv-dock'] = d0 + 'px'; else { delete v['--pfv-hw']; delete v['--pfv-hh']; }
          fitVars(v);
        }
        if (wrapEl.getBoundingClientRect().height < h - 1) { fitVars({ '--pfv-btn': '44px', '--pfv-dock': d0 + 'px' }); wrapEl.style.flex = ''; wrapEl.style.height = ''; var r2 = wrapEl.getBoundingClientRect(); w = Math.floor(Math.min(r2.width, r2.height * ar, fitTW * 1.7)); h = Math.round(w / ar); boardEl.style.width = w + 'px'; boardEl.style.height = h + 'px'; }
      }
      if (dockOn) { root.classList.toggle('pfv-docks', dockEl.clientHeight < 70); if (insp && !insp.hidden && selected === null && picked === null) insp.hidden = true; dockEl.style.setProperty('--pfv-dockh', dockEl.clientHeight + 'px'); dockFill(); }
    } finally { fitBusy = false; }
    fan();
  }
  /** the dock when no piece is picked: the last plays and what comes next (the strip's two environment pieces are on the row above) */
  function dockFill() {
    if (!dockEl) return;
    var idle = dockEl.querySelector('.pfv-dockidle'); if (!idle) { idle = document.createElement('div'); idle.className = 'pfv-dockidle'; dockEl.appendChild(idle); }
    var lines = [], chips = histEl ? Array.prototype.slice.call(histEl.querySelectorAll('.pf-chip:not([hidden])')) : [];
    chips.slice(0, 4).forEach(function (c) { var t = (c.getAttribute('aria-label') || c.textContent || '').replace(/\. Press to see the board then\.?$/, '').replace(/\s+/g, ' ').trim(); if (t) lines.push(t); });
    var nx = ''; if (ENV) { var it = stripItems(); nx = it.length ? 'Next in the environment: ' + it.map(function (x) { return envKind(x.kind).n; }).join(', ') + '.' : 'Next: the environment has nothing more to place.'; }
    var sp = !playing && !hideSpawn ? spawnPiece() : null; if (sp && !sp.gone) lines.unshift('+1 ' + sp.n + ': put out for the ' + (data.foe || 'creature') + ' by the board.');   // after 2.6.96: the piece the board put out says so until your move
    if (playing) { var bn = turnEl && !turnEl.hidden ? turnEl.textContent : ''; lines = [(bn ? bn + ': ' : '') + (stepNote || 'playing…')]; nx = ''; }
    var key = (playing ? 'P' : '') + lines.join('|') + '#' + nx; if (idle.dataset.k === key) return; idle.dataset.k = key;
    idle.innerHTML = '<b class="dl">' + (playing ? 'Now' : 'Last plays') + '</b><ul>' + (lines.length ? lines.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') : '<li>Nothing played yet.</li>') + '</ul>' + (nx ? '<p class="dn">' + esc(nx) + '</p>' : '');
  }
  function refit() { if (window.pfvFrame) window.pfvFrame(); fitBoard(); fan(); }

  /** FLIP (2.6.75: no page load): the server flips the picked piece and answers with the hand; the piece turns over where it is, its lit spots and their numbers are worked out again. */
  function flipLabel() {
    if (!flipBtn) return;
    var used = FLIP1 && !!(data.flip && data.flip.used), can = typeof selected === 'number' && data.hand[selected] && data.hand[selected].canflip;
    var why = used && !can ? 'You have flipped a piece this turn. Flip that piece back to get the flip again.' : typeof selected !== 'number' ? 'Pick a piece from your hand first.' : !can ? 'This piece cannot be flipped.' : 'Flip: swap the top and bottom edges of the piece you picked (' + (FLIP1 ? 'once a turn, free' : 'free, as often as you like') + ')';
    flipBtn.textContent = used && !can ? '\u21C5 Flip used' : '\u21C5 Flip'; flipBtn.title = why; flipBtn.setAttribute('aria-label', why);
  }
  function redrawTile(i) {   // the hand piece is drawn again with its edges as they are now
    var t = tiles[i]; if (!t) return;
    Array.prototype.forEach.call(t.querySelectorAll('.pfh-cv, .pfb-mod, .pfe'), function (x) { x.parentNode.removeChild(x); });
    delete t.dataset.arted;
    if (!(window.PFParts && window.PFParts.ok)) ['B', 'T', 'R', 'L'].forEach(function (sd) { t.insertBefore(edgeSpan(data.hand[i].e[sd], sd), t.firstChild); });
  }
  /** after 2.6.94 (Josh): pick a different piece after flipping one and the flip is taken back by itself (the flip is free again for the piece you pick). While the flip is used, exactly the piece flipped this turn still says canflip. */
  function unflipPrev(next) {
    if (!(data.flip && data.flip.used) || !FLIP1) return;   // 2.6.95: flip1 off = flip any piece any number of times: nothing to take back
    for (var p = 0; p < data.hand.length; p++) if (p !== next && data.hand[p] && data.hand[p].canflip) { doFlip(p); return; }
  }
  function doFlip(idx) {
    var i = typeof idx === 'number' ? idx : selected;
    if (typeof i !== 'number' || playing || submitted || flipBusy || !data.hand[i] || !data.hand[i].canflip) return;
    flipBusy = true; flipBtn.disabled = true;
    var fd = new FormData(), qs = function (n) { var e = form.querySelector('[name=' + n + ']'); return e ? e.value : ''; };
    fd.append('csrf', qs('csrf')); fd.append('do', 'pfb_flip'); fd.append('nonce', qs('nonce')); fd.append('turn', qs('turn')); fd.append('hand', String(i));
    fetch(location.pathname, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'pfflip' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        flipBusy = false;
        if (!j || !j.ok) { offMsg = (j && j.err) || 'The piece could not be flipped.'; render(); return; }
        (j.hand || []).forEach(function (h, k) { if (data.hand[k]) { data.hand[k].e = h.e; data.hand[k].flip = h.flip; data.hand[k].canflip = h.canflip; } });
        data.flip = j.flip || data.flip;
        redrawTile(i); nums.key = null; nums.d = null; planQ = null; offMsg = ''; moves = []; closePop();
        tiles[i].classList.add('pfv-flipping'); render();
        setTimeout(function () { if (tiles[i]) tiles[i].classList.remove('pfv-flipping'); }, 450);
      })
      .catch(function () {   // no answer (offline, an old server): the plain form post, which reloads the page
        flipBusy = false; var ff = document.getElementById('pf-fform'), fh = document.getElementById('pf-fhand');
        if (ff && fh) { submitted = true; fh.value = String(i); if (typeof ff.requestSubmit === 'function') ff.requestSubmit(); else ff.submit(); }
      });
  }
  if (ENV && willReplay) { envPre(); if (PREV) phase = 'pre'; }
