/* Nav dock, phase 1 (plan: claude/plan-nav-dock.md; includes/dock.php).
   Draws the landscape bottom dock from the JSON data block #dockjson: four menu pieces with strips of tile pieces, the status plate with its popover,
   and two page actions (a link, or a strip of links). Pieces are jigsaw SVGs locked along a curve; strips snap in one piece after another and come
   apart in reverse. CSP: no inline styles, so positions are set through the style object. If anything here fails, assets/dock.css leaves the plain list of
   links (.dockfb) visible, so the menu never disappears. Shown in landscape (the same media query as dock.css): phones, tablets and desktops. */
(function () {
  'use strict';
  var root = document.getElementById('dockroot');
  if (!root || !window.matchMedia || !document.querySelector) return;
  try { if (!(window.CSS && CSS.supports('translate', '0 0') && CSS.supports('rotate', '0deg'))) return; } catch (e) { return; }
  var mq = window.matchMedia('(orientation: landscape)');
  /* 3.0.01: a portrait phone gets the dock too, in the corner-stacks layout (portrait_dock_mockups.html, option A): one arch, two menu pieces stacked at each
     end, the two page actions and the status plate in the middle; a menu's tiles open as a tray of pieces above the dock. PORT is set by render(). */
  var mqP = window.matchMedia('(orientation: portrait) and (max-width: 599px)');
  /* 3.0.03: a player can switch the portrait dock off (Account): the body then has dock-noport, and a portrait phone keeps today's chrome like a portrait tablet (dock.css is not even loaded there) */
  function noPort() { return document.body.classList.contains('dock-noport'); }
  function dockOn() { return mq.matches || (mqP.matches && !noPort()); }
  /* The rework's left rail: a sideways phone (rail-early.js puts dock-side on the body) gets a carved post on the left with the same tablets hung on it, one under
     the other: status, the menus, a mossy ledge, the page's two actions. Menus and action lists open as a board beside it. SIDE is set by render(). */
  var SIDE = false, RW = 64, RH = 390, SY = {};   // RW, RH = the rail's width and height; SY = where each tablet hangs (its middle), for the boards
  function sideOn() { return !!(D && D.side) && mq.matches && document.body.classList.contains('dock-side'); }
  var PORT = false, DH_L = 106, DH_P = 134;
  var DH = DH_L, AMP = 40, uid = 0;
  var D = null, slip = null, lastKey = '', stage = null, ghostTimer = 0, popTab = 'now', K = 1, LW = 844;   // K = how much the whole dock is scaled up on a big screen, LW = the screen width in dock units
  var DOME = [[-4, 0], [-4, -3], [-6, -4], [-8, -6], [-8, -10], [-6, -12], [-4, -13], [4, -13], [6, -12], [8, -10], [8, -6], [6, -4], [4, -3], [4, 0]];
  var KEY = [[-8, 0], [-6, -2], [-3, -4], [-3, -7], [-6, -8], [-7, -10], [-6, -13], [-3, -14], [3, -14], [6, -13], [7, -10], [6, -8], [3, -7], [3, -4], [6, -2], [8, 0]];

  /* every class the dock draws is prefixed dk- so nothing in the game's own stylesheet (tag, chip, badge, tile, row...) can reach it */
  function pref(h) {
    return h.replace(/class="([^"]*)"/g, function (m, c) {
      return 'class="' + c.split(/\s+/).filter(Boolean).map(function (t) { return /^(dock|dk)/.test(t) ? t : 'dk-' + t; }).join(' ') + '"';
    });
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function tod() { return D && (D.tod === 'gold' || D.tod === 'night') ? D.tod : 'day'; }
  function readData() {
    var el = document.getElementById('dockjson');
    try { D = el ? JSON.parse(el.textContent) : null; } catch (e) { D = null; }
    return !!D;
  }

  /* ---- jigsaw geometry: knob shapes 1 = dome, 2 = keyhole; sign = out (+) or in (-) ---- */
  function edgePts(len, s, cc) {
    if (!s) return [[len, 0]];
    var c = cc === undefined ? len / 2 : cc, sg = s > 0 ? 1 : -1, P = Math.abs(s) === 2 ? KEY : DOME;
    return P.map(function (q) { return [c + q[0], q[1] * sg]; }).concat([[len, 0]]);
  }
  function pathD(w, h, t, r, b, l, ox, oy) {
    var d = 'M' + ox + ',' + oy;
    function add(pts, f) { pts.forEach(function (p) { var q = f(p[0], p[1]); d += ' L' + (q[0] + ox).toFixed(1) + ',' + (q[1] + oy).toFixed(1); }); }
    add(edgePts(w, t), function (a, y) { return [a, y]; });
    add(edgePts(h, r, 18), function (a, y) { return [w - y, a]; });
    add(edgePts(w, b), function (a, y) { return [w - a, h - y]; });
    add(edgePts(h, l, h - 18), function (a, y) { return [y, h - a]; });
    return d + ' Z';
  }
  /* 2.5D piece: side face (4 px, always straight down on screen), face, light top-left and shaded bottom-right strips, grain, stitch */
  function pieceSVG(w, h, t, r, b, l, rot, pat, ghost) {
    var id = 'dkp' + (uid++), P = pathD(w, h, t, r, b, l, 0, 0), rad = (rot || 0) * Math.PI / 180;
    var open = '<svg class="ps" width="' + (w + 32) + '" height="' + (h + 36) + '" viewBox="-16 -16 ' + (w + 32) + ' ' + (h + 36) + '" aria-hidden="true" focusable="false"><defs><path id="' + id + '" d="' + P + '"/><clipPath id="c' + id + '"><use href="#' + id + '"/></clipPath></defs>';
    if (ghost) return open + '<use href="#' + id + '" class="gf"/></svg>';
    var dx = (4 * Math.sin(rad)).toFixed(1), dy = (4 * Math.cos(rad)).toFixed(1);
    var hi = P + ' ' + pathD(w, h, t, r, b, l, 2, 2), lo = P + ' ' + pathD(w, h, t, r, b, l, -2, -2);
    var st = 'M7,5H' + (w - 7) + 'M7,' + (h - 5) + 'H' + (w - 7);
    return open + '<use href="#' + id + '" class="sd" transform="translate(' + dx + ' ' + dy + ')"/><use href="#' + id + '" class="fc"/>'
      + '<g clip-path="url(#c' + id + ')">' + (pat ? '<rect fill="url(#' + pat + ')" x="-16" y="-16" width="' + (w + 32) + '" height="' + (h + 32) + '"/>' : '')
      + '<path class="hi" fill-rule="evenodd" d="' + hi + '"/><path class="lo" fill-rule="evenodd" d="' + lo + '"/><rect class="gr" x="-16" y="-16" width="' + (w + 32) + '" height="' + (h + 32) + '"/></g><path class="st" d="' + st + '"/></svg>';
  }
  /* ---- v2.8.55: the stone arch (approved mockup claude/mockups/dock-lantern-all.html). Every piece is a carved stone tablet with an enamel inlay in its
     area colour; the band behind is soil, a mortar bed, a strip of sky, coping stones with moss and grass, the keystone with a sun / setting sun / moon
     window, and ONE iron lantern on a crook over the menu the page belongs to. The clock (D.tod: day, gold, night; includes/dock.php dock_tod()) is the
     data-tod attribute of .dockroot: every colour and what is lit is CSS (assets/dock.css), the script only draws the shapes. Flat fills, no blur, no gradients. */
  function hsh(n) { n = (n * 2654435761) >>> 0; return (n % 1000) / 1000; }
  function rc(c, x, y, w, h) { return '<rect class="' + c + '" x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '"/>'; }
  function outline(w, h, r, l) {   // a tablet with hard pixel corners and a small stepped tab on each side (r, l: 1 = out, -1 = in, 0 = none)
    var m = Math.round(h / 2), p = [[0, 2], [2, 2], [2, 0], [w - 2, 0], [w - 2, 2], [w, 2]];
    if (r) p.push([w, m - 4], [w + 2 * r, m - 4], [w + 2 * r, m - 7], [w + 7 * r, m - 7], [w + 7 * r, m + 7], [w + 2 * r, m + 7], [w + 2 * r, m + 4], [w, m + 4]);
    p.push([w, h - 2], [w - 2, h - 2], [w - 2, h], [2, h], [2, h - 2], [0, h - 2]);
    if (l) p.push([0, m + 4], [-2 * l, m + 4], [-2 * l, m + 7], [-7 * l, m + 7], [-7 * l, m - 7], [-2 * l, m - 7], [-2 * l, m - 4], [0, m - 4]);
    return 'M' + p.map(function (q) { return q[0] + ',' + q[1]; }).join(' L') + ' Z';
  }
  function stepRect(x, y, w, h, c) { return 'M' + (x + c) + ',' + y + ' H' + (x + w - c) + ' V' + (y + c) + ' H' + (x + w) + ' V' + (y + h - c) + ' H' + (x + w - c) + ' V' + (y + h) + ' H' + (x + c) + ' V' + (y + h - c) + ' H' + x + ' V' + (y + c) + ' H' + (x + c) + ' Z'; }
  /* one tablet: o = { w, h, r, l, rot, seed, ghost, plate, dis, ring (the current menu or tile: a gold stepped rim), lamp (the lantern's light on its border) } */
  function tabletSVG(o) {
    var w = o.w, h = o.h, id = 'dkt' + (uid++), P = outline(w, h, o.r, o.l), rad = (o.rot || 0) * Math.PI / 180, i;
    var dx = (4 * Math.sin(rad)).toFixed(2), dy = (4 * Math.cos(rad)).toFixed(2), f = o.ghost ? ['f-gh', 'f-ghhi', 'f-ghlo'] : ['f-st', 'f-hi', 'f-lo'];
    var s = '<svg class="ts" width="' + (w + 32) + '" height="' + (h + 40) + '" viewBox="-16 -20 ' + (w + 32) + ' ' + (h + 40) + '" aria-hidden="true" focusable="false" shape-rendering="crispEdges"><defs><clipPath id="c' + id + '"><path d="' + P + '"/></clipPath></defs>';
    if (o.ring) s += '<path class="rim2" d="' + stepRect(-6, -6, w + 12, h + 12, 4) + '"/><path class="rim1" d="' + stepRect(-3, -3, w + 6, h + 6, 2) + '"/>';
    s += '<path class="f-dk side" d="' + P + '" transform="translate(' + dx + ' ' + dy + ')"/><path class="ol side" d="' + P + '" transform="translate(' + dx + ' ' + dy + ')"/>';
    s += '<g class="face"><path class="' + f[0] + '" d="' + P + '"/><g clip-path="url(#c' + id + ')">'
      + rc(f[1] + ' bv-hi', -8, 0, w + 16, 2) + rc(f[1] + ' bv-hi', 0, 0, 2, h) + rc(f[2] + ' bv-lo', -8, h - 2, w + 16, 2) + rc(f[2] + ' bv-lo', w - 2, 0, 2, h);
    for (i = 0; i < (o.ghost ? 6 : 3); i++) {   // chisel marks, only where the inlay does not cover the stone
      var a = hsh(o.seed * 7 + i * 13), b = hsh(o.seed * 11 + i * 5), cx = 4 + Math.floor(a * (w - 10) / 2) * 2, cy = 4 + Math.floor(b * (h - 10) / 2) * 2;
      if (!o.ghost && cx > 4 && cx < w - 8 && cy > 3 && cy < h - 7) continue;
      s += rc(f[2], cx, cy, 2, 2) + rc(f[1], cx + 2, cy + 2, 2, 2);
    }
    if (o.ghost) {   // the wall at the ends: a mortar course and moss along the top
      var cy2 = 26 + Math.floor(hsh(o.seed) * 3) * 2, vx = 10 + Math.floor(hsh(o.seed + 3) * (w - 20) / 2) * 2;
      s += rc('f-mortar', 0, cy2, w, 2) + rc(f[1], 0, cy2 + 2, w, 2) + rc('f-mortar', vx, 0, 2, cy2) + rc('f-mortar', (vx + w / 2) % w, cy2 + 4, 2, h - cy2 - 4)
        + rc('f-moss', 0, 0, w, 3) + rc('f-mossdk', 0, 3, w, 1) + rc('f-moss', 4, 3, 6, 3) + rc('f-moss', (w / 2 | 0), 3, 8, 2) + rc('f-mosslt', 6, 0, 4, 1);
    } else if (o.lamp) {   // the lantern's light on the stone border: two flat steps at golden hour, the side strips too at night
      s += '<g class="lamp-light">' + rc('spot s1', Math.round((w - 40) / 2), 0, 40, 5) + rc('spot s2', Math.round((w - 24) / 2), 0, 24, 3) + rc('spot s2 side2', 2, 0, 2, h) + rc('spot s2 side2', w - 4, 0, 2, h) + '</g>';
    }
    s += '</g><path class="ol" d="' + P + '"/>';
    var iw = w - 10, ih = h - 10;
    if (o.plate) {   // the status plate: a slate panel with a gold thread
      s += '<path class="f-lo" d="' + stepRect(4, 4, w - 7, h - 7, 2) + '"/><path class="f-hi" d="' + stepRect(5, 5, w - 7, h - 7, 2) + '"/>'
        + '<path class="f-slate" d="' + stepRect(5, 5, w - 10, h - 10, 2) + '"/><path class="ol" d="' + stepRect(5, 5, w - 10, h - 10, 2) + '"/><path class="thread" d="' + stepRect(8.5, 8.5, w - 17, h - 17, 1) + '"/>';
    } else if (!o.ghost && o.dis) {   // can't be used: no enamel, a bare dark recess
      s += '<path class="f-lo" d="' + stepRect(4, 4, iw + 1, ih + 1, 2) + '"/><path class="f-hi" d="' + stepRect(5, 5, iw + 1, ih + 1, 2) + '"/><path class="f-dk" d="' + stepRect(5, 5, iw, ih, 2) + '"/>'
        + rc('f-lo', 7, 7, iw - 4, 1) + rc('f-lo', 7, 8, 1, ih - 6);
    } else if (!o.ghost) {   // the enamel inlay (its colour comes from the piece's en- class)
      if (o.lamp) s += '<path class="glow g2" d="' + stepRect(1, 1, iw + 8, ih + 8, 3) + '"/><path class="glow" d="' + stepRect(3, 3, iw + 4, ih + 4, 2) + '"/>';
      s += '<path class="f-lo" d="' + stepRect(4, 4, iw + 1, ih + 1, 2) + '"/><path class="f-hi" d="' + stepRect(5, 5, iw + 1, ih + 1, 2) + '"/>'
        + '<path class="f-en" d="' + stepRect(5, 5, iw, ih, 2) + '"/>' + rc('f-enhi', 7, 6, iw - 4, 2) + rc('f-enhi', 6, 7, 2, ih - 4)
        + '<path class="ol" d="' + stepRect(5, 5, iw, ih, 2) + '"/><path class="wire" d="M9,9.5 H' + (w - 9) + ' M9,' + (h - 8.5) + ' H' + (w - 9) + '"/>';
    }
    return s + '</g></svg>';
  }
  /* the sun / setting sun / moon: all three are drawn, the clock (CSS) shows one */
  function dialSVG() {
    var o = '<svg class="dial" width="14" height="14" viewBox="0 0 14 14" aria-hidden="true" focusable="false" shape-rendering="crispEdges">';
    o += '<g class="tw tw-day">' + rc('f-sun', 6, 0, 2, 2) + rc('f-sun', 6, 12, 2, 2) + rc('f-sun', 0, 6, 2, 2) + rc('f-sun', 12, 6, 2, 2) + '<path class="f-sun" d="M4 3H10V4H11V10H10V11H4V10H3V4H4Z"/><path class="ol" d="M4 3H10V4H11V10H10V11H4V10H3V4H4Z"/></g>';
    o += '<g class="tw tw-gold"><path class="f-gold" d="M3 9V6H4V5H5V4H9V5H10V6H11V9Z"/><path class="ol" d="M3 9V6H4V5H5V4H9V5H10V6H11V9Z"/>' + rc('f-ember', 0, 10, 14, 2) + rc('f-gold', 2, 12, 10, 2) + '</g>';
    o += '<g class="tw tw-night"><path class="f-cream" d="M5 1H9V2H7V3H6V5H5V9H6V11H7V12H11V13H9V14H5V13H3V12H2V10H1V5H2V3H3V2H5Z"/><path class="ol" d="M5 1H9V2H7V3H6V5H5V9H6V11H7V12H11V13H9V14H5V13H3V12H2V10H1V5H2V3H3V2H5Z"/>' + rc('f-sun', 11, 2, 2, 2) + '</g>';
    return o + '</svg>';
  }
  function keystone(kx, ky) {
    var d = 'M' + (kx - 18) + ',' + (ky - 16) + ' H' + (kx + 18) + ' V' + (ky - 13) + ' H' + (kx + 15) + ' V' + (ky - 6) + ' H' + (kx + 12) + ' V' + (ky + 4) + ' H' + (kx - 12) + ' V' + (ky - 6) + ' H' + (kx - 15) + ' V' + (ky - 13) + ' H' + (kx - 18) + ' Z';
    var s = '<path class="f-dk" d="' + d + '" transform="translate(0 2)"/><path class="f-st" d="' + d + '"/>' + rc('f-hi', kx - 18, ky - 16, 36, 2) + rc('f-lo', kx + 10, ky - 13, 2, 14) + '<path class="ol" d="' + d + '"/>';
    var bx = kx - 6, by = ky - 13;
    s += rc('f-ol', bx - 1, by - 1, 14, 12) + rc('f-sky', bx, by, 12, 10);
    s += '<g class="tw tw-day">' + rc('f-sun', bx + 3, by + 2, 6, 6) + rc('f-cream', bx + 4, by + 3, 2, 1) + '</g>';
    s += '<g class="tw tw-gold">' + rc('f-sun', bx + 3, by + 4, 6, 4) + rc('f-gold', bx + 2, by + 6, 8, 2) + rc('f-ember', bx, by + 8, 12, 2) + '</g>';
    s += '<g class="tw tw-night">' + rc('f-cream', bx + 4, by + 2, 4, 6) + rc('f-cream', bx + 3, by + 3, 2, 4) + rc('f-sky', bx + 6, by + 3, 2, 4) + rc('f-sun', bx + 9, by + 1, 1, 1) + rc('f-sun', bx + 1, by + 6, 1, 1) + '</g>';
    return s;
  }
  /* THE lantern: iron, on a crook planted in the coping beside the current menu tablet; it hangs plumb whatever the curve. Unlit by day; lit at golden hour; brightest at night */
  function lantern(g, cx) {
    cx = Math.round(cx);
    var px = cx - 9, by = Math.round(g.ay(px) - 6), top = Math.min(by - 24, Math.round(g.ay(cx) - 31)), ly = top + 5;
    var s = '<g class="lan"><g class="night-only">' + rc('halo h1', cx - 13, ly - 6, 27, 28) + rc('halo h2', cx - 10, ly - 3, 21, 22) + '</g>'
      + '<g class="lit-only">' + rc('halo h3', cx - 7, ly, 15, 16) + '</g>'
      + rc('f-ol', px - 1, top - 1, 4, by - top + 1) + rc('f-iron', px, top, 2, by - top - 1)
      + rc('f-ol', px, top - 1, cx - px + 2, 4) + rc('f-iron', px, top, cx - px + 1, 2) + rc('f-ol', cx, top + 2, 1, 3)
      + rc('f-ol', cx - 3, ly, 7, 2) + rc('f-ol', cx - 5, ly + 2, 11, 11) + rc('f-iron', cx - 4, ly + 3, 9, 1)
      + rc('f-glass', cx - 3, ly + 4, 7, 7) + rc('f-cream', cx - 2, ly + 5, 1, 2) + rc('f-ol', cx, ly + 4, 1, 7)
      + '<g class="lit-only">' + rc('f-lamp', cx - 3, ly + 4, 7, 7) + rc('f-flame', cx - 1, ly + 6, 3, 3) + '</g>'
      + '<g class="night-only">' + rc('f-flame', cx - 1, ly + 5, 3, 5) + rc('f-lamp', cx - 2, ly + 4, 1, 1) + '</g>'
      + rc('f-ol', cx - 4, ly + 13, 9, 2) + rc('f-iron', cx - 3, ly + 13, 7, 1) + '</g>';
    return { svg: s, gx: cx, gy: ly + 8 };
  }
  function disc(cx, cy, rx, ry, cls) { var h = '', y, w, m; for (y = -ry; y < ry; y += 4) { m = y + 2; w = Math.round(rx * Math.sqrt(Math.max(0, 1 - (m * m) / (ry * ry))) / 4) * 4; if (w > 0) h += rc(cls, Math.round(cx - w), Math.round(cy + y), 2 * w, 4); } return h; }
  /* the band behind the pieces: soil, mortar bed, sky strip, coping stones, keystone, the lantern's pool, moss, grass and flowers, the lantern */
  function bandSVG(W, g, lampX) {
    var x, y, k, pts = [], bot = [], sky = [], skyTop = [], s = '', f = 0, kx = W / 2, L = lampX === null ? null : lantern(g, lampX), p, cx;
    for (x = 0; x <= W; x += 4) pts.push(x + ',' + (g.ay(x) - 1).toFixed(1));
    s += '<path class="f-soil" d="M' + pts.join(' L') + ' L' + W + ',' + DH + ' L0,' + DH + ' Z"/>';
    for (x = 6; x < W; x += 23) {
      k = hsh(x); y = Math.round((g.ay(x) + 62 + k * 40) / 2) * 2; if (y > DH - 4) continue;
      s += rc(k > .5 ? 'f-soildk' : 'f-soillt', x, y, 8 + Math.round(k * 3) * 2, 4);
      if (k > .72) s += rc('f-peb', x + 12, y - 6, 6, 4) + rc('f-ol', x + 12, y - 2, 6, 1);
      if (k < .2) s += rc('f-root', x - 4, y + 6, 8, 2) + rc('f-root', x + 4, y + 8, 8, 2) + rc('f-root', x + 12, y + 10, 4, 2);
    }
    for (x = 0; x <= W; x += 4) bot.push(x + ',' + (g.ay(x) + 62).toFixed(1));
    s += '<path class="f-mortar" d="M' + pts.join(' L') + ' L' + bot.reverse().join(' L') + ' Z"/>';
    for (x = 0; x <= W; x += 4) { sky.push(x + ',' + (g.ay(x) + 3).toFixed(1)); skyTop.push(x + ',' + (g.ay(x) - 6).toFixed(1)); }
    s += '<path class="f-sky" d="M' + skyTop.join(' L') + ' L' + sky.reverse().join(' L') + ' Z"/>';
    for (x = 0; x < W; x += 22) {   // coping stones, tilted along the curve
      cx = x + 11; if (Math.abs(cx - kx) < 24) continue;
      p = place(g, cx, -3);
      s += '<g transform="translate(' + p.x.toFixed(1) + ' ' + p.y.toFixed(1) + ') rotate(' + p.rot.toFixed(2) + ')">' + rc('f-cap', -9, -4, 18, 8) + rc('f-caphi', -9, -4, 18, 2) + rc('f-lo', -9, 2, 18, 2) + '<rect class="ol" x="-9" y="-4" width="18" height="8"/></g>';
    }
    s += keystone(kx, g.ay(kx));
    if (L) s += '<g class="lamp-light">' + disc(L.gx, L.gy + 8, 64, 26, 'pool p1') + disc(L.gx, L.gy + 6, 44, 20, 'pool p2') + disc(L.gx, L.gy + 4, 26, 13, 'pool p3') + '</g>';
    for (x = 4; x < W; x += 13) {
      k = hsh(x * 3 + 1); if (Math.abs(x - kx) < 22) continue; y = Math.round(g.ay(x) - 7);
      s += rc('f-moss', x, y - 1, 6 + Math.round(k * 4) * 2, 3) + (k > .4 ? rc('f-mossdk', x + 2, y + 2, 4, 2 + Math.round(k * 2) * 2) : '') + (k > .7 ? rc('f-mosslt', x + 1, y - 1, 2, 1) : '');
    }
    function lit(x) { return L && Math.abs(x - L.gx) < 44 ? ' class="lit"' : ''; }
    for (x = 0; x < W; x += 9) {
      y = g.ay(x) - 7; k = (x * 7 + 3) % 5; var hh = 4 + k * 2; if (Math.abs(x - kx) < 20) continue; if (L && Math.abs(x - (L.gx - 9)) < 3) continue;
      s += '<g' + lit(x) + '>' + rc(k % 2 ? 'f-g1' : 'f-g2', x, Math.round(y - hh + 1), 2, hh) + rc('f-g3', x + 4, Math.round(y - hh / 2 + 1), 2, Math.round(hh / 2)) + '</g>';
    }
    for (x = 30; x < W; x += 61) {
      if (Math.abs(x - kx) < 28) continue; if (L && Math.abs(x - L.gx) < 14) continue; y = g.ay(x) - 7;
      s += '<g' + lit(x) + '>' + rc('f-stem', x, Math.round(y - 10), 2, 10) + rc(['f-fl1', 'f-fl2', 'f-fl3'][f++ % 3], x - 2, Math.round(y - 16), 6, 6) + rc('f-fl3', x, Math.round(y - 14), 2, 2) + '</g>';
    }
    if (L) s += L.svg;
    return '<svg class="band" width="' + W + '" height="' + DH + '" viewBox="0 0 ' + W + ' ' + DH + '" aria-hidden="true" focusable="false" shape-rendering="crispEdges">' + s + '</svg>';
  }
  /* over the pieces: moss hanging in the seams of the end walls, and the night's fireflies (open air only, never over a label) */
  function overSVG(W, g, seams, lampX) {
    var s = '', lx = lampX === null ? -999 : lampX;
    seams.forEach(function (sx, i) {
      var p = place(g, sx, 0), len = [14, 22, 18, 26][i % 4], j, sd;
      s += '<g transform="translate(' + p.x.toFixed(1) + ' ' + (p.y - 5).toFixed(1) + ') rotate(' + p.rot.toFixed(2) + ')">' + rc('f-mossdk', -1, 0, 2, len);
      for (j = 4; j < len; j += 6) { sd = (j / 6 | 0) % 2 ? 1 : -1; s += rc('f-moss', sd > 0 ? 1 : -5, j, 4, 3) + rc('f-mossdk', sd > 0 ? 1 : -5, j + 3, 4, 1); }
      s += '</g>';
    });
    function ff(fx, fy, d) { return '<g class="ff d' + d + '">' + rc('ffr', fx - 2, fy - 2, 6, 6) + rc('ffb', fx, fy, 2, 2) + '</g>'; }
    [[.30, 10], [.36, 22], [.41, 6], [.58, 18], [.63, 8], [.69, 20], [.46, 26], [.54, 12]].forEach(function (p, i) {
      var fx = Math.round(W * p[0] / 2) * 2, fy = Math.round((g.ay(fx) - p[1]) / 2) * 2; if (fy < 4 || Math.abs(fx - lx) < 20) return; s += ff(fx, fy, i % 6);
    });
    if (lampX !== null) [[-30, -30], [26, -38], [34, -16]].forEach(function (d, i) { var fx = Math.round((lampX + d[0]) / 2) * 2, fy = Math.round((g.ay(fx) + d[1] / 2 - 6) / 2) * 2; if (fy < 4) fy = 4; s += ff(fx, fy, (i + 2) % 6); });
    [.03, .09, .93, .975].forEach(function (p, i) { var fx = Math.round(W * p / 2) * 2, fy = Math.round((g.ay(fx) + 70 + i % 2 * 14) / 2) * 2; if (fy > DH - 6) return; s += ff(fx, fy, (i + 3) % 6); });
    return '<svg class="over" width="' + W + '" height="' + DH + '" viewBox="0 0 ' + W + ' ' + DH + '" aria-hidden="true" focusable="false" shape-rendering="crispEdges">' + s + '</svg>';
  }
  /* one piece: the element carries data-* for its place; position() sets the style after the markup is in the page */
  function pc(o) {
    var tg = o.tag || 'button', t = o.tabs || [0, 0, 0, 0];
    var attrs = (o.attrs || '') + (tg === 'button' && o.attrs !== undefined && !/type=/.test(o.attrs) ? ' type="button"' : '');
    var art = tabletSVG({ w: o.w, h: o.h, r: t[1] > 0 ? 1 : t[1] < 0 ? -1 : 0, l: t[3] > 0 ? 1 : t[3] < 0 ? -1 : 0, rot: o.rot, seed: o.seed || 1, ghost: o.ghost, plate: o.plate, dis: o.dis, ring: o.ring, lamp: o.lamp });
    return '<' + tg + ' class="pc ' + (o.cls || '') + (o.en && !o.dis ? ' en-' + o.en : '') + (o.dis ? ' dis' : '') + '" data-x="' + o.x.toFixed(1) + '" data-y="' + o.y.toFixed(1) + '" data-w="' + o.w + '" data-h="' + o.h + '" data-rot="' + (o.rot || 0).toFixed(1) + '"'
      + (o.op !== undefined ? ' data-op="' + o.op + '"' : '') + (o.o !== undefined ? ' data-o="' + o.o + '" data-fx="' + o.fx + '"' : '') + ' ' + attrs + '>'
      + art + '<span class="in">' + (o.inner || '') + '</span>' + (o.after || '') + '</' + tg + '>';
  }
  function position(c) {
    Array.prototype.forEach.call(c.querySelectorAll('[data-x]'), function (el) {
      var s = el.style;
      s.left = el.getAttribute('data-x') + 'px'; s.top = el.getAttribute('data-y') + 'px';
      s.width = el.getAttribute('data-w') + 'px'; s.height = el.getAttribute('data-h') + 'px';
      s.setProperty('--rot', el.getAttribute('data-rot') + 'deg');
      if (el.hasAttribute('data-op')) s.opacity = el.getAttribute('data-op');
      if (el.hasAttribute('data-o')) { s.setProperty('--o', el.getAttribute('data-o')); s.setProperty('--fx', el.getAttribute('data-fx') + 'px'); }
    });
    Array.prototype.forEach.call(c.querySelectorAll('[data-pl]'), function (el) {   // a plain box (the popover, a label): left/top/width/height only
      var p = el.getAttribute('data-pl').split(',');
      el.style.left = p[0] + 'px'; el.style.top = p[1] + 'px'; if (p[2]) el.style.width = p[2] + 'px'; if (p[3]) el.style.height = p[3] + 'px';
    });
  }
  /* bigger screens get a bigger dock: the dock is drawn at one size (about 106 px high at 844 wide) and scaled in steps of a quarter, never taller than about 28% of the screen */
  var smallDock = false;
  function scaleFor(vw, vh) {
    var k = Math.max(1, Math.min(2, Math.round(vw / 860 * 4) / 4));
    k = Math.min(k, Math.max(1, 0.28 * vh / DH));
    k = Math.max(1, Math.round(k * 4) / 4);
    if (k === 1) { if (vh < 340) smallDock = true; else if (vh >= 380) smallDock = false; if (smallDock) k = 0.75; } else smallDock = false;   // very short views (about 640x260): a smaller dock, 75%, so the page keeps more of the height; it stays small until the window grows past 380 px (an address bar moving the height does not flip it)
    var sq = shortLand(vw, vh);   // 2.9.3: a landscape phone gets a smaller dock (more height for the page) with the pieces spread out and a wider status plate
    if (sq) k = sq;
    return k;
  }
  function shortLand(vw, vh) {
    if (!(vw > 600 && vh < 460 && vw > vh)) return 0;
    return 0.75;
  }
  function geom(W) {
    if (PORT) {   // portrait: the arch rises from the flat middle (top at y 44) to y 16 under the corner stacks
      var mwP = pmw(W), Ap = 28, Op = 16, halfP = mwP + 12;
      var ayP = function (x) { var d = x < halfP ? halfP - x : (x > W - halfP ? x - (W - halfP) : 0); return Op + Ap * (1 - (d / halfP) * (d / halfP)); };
      var slP = function (x) { return x < halfP ? 2 * Ap * (halfP - x) / (halfP * halfP) : (x > W - halfP ? -2 * Ap * (x - (W - halfP)) / (halfP * halfP) : 0); };
      return { dh: DH, A: Ap, pw: 0, half: halfP, ay: ayP, sl: slP };
    }
    var A = AMP, pw = K < 1 ? 330 : W < 720 ? 170 : W < 900 ? 244 : 300, cw = pw + 136, half = (W - cw) / 2;
    function ay(x) { var d = x < half ? half - x : (x > W - half ? x - (W - half) : 0); return A * (1 - (d / half) * (d / half)); }
    function sl(x) { return x < half ? 2 * A * (half - x) / (half * half) : (x > W - half ? -2 * A * (x - (W - half)) / (half * half) : 0); }
    return { dh: DH, A: A, pw: pw, half: half, ay: ay, sl: sl };
  }
  function place(g, cx, off) {   // a point on the curve moved along the inward normal (negative = above the line)
    var s = g.sl(cx), n = Math.sqrt(1 + s * s);
    return { x: cx - s / n * off, y: g.ay(cx) + off / n, rot: Math.atan(s) * 180 / Math.PI };
  }

  /* ---- content helpers ---- */
  function icon(name, big) {
    if (!name) return '';
    if (D.iconNames.indexOf(name) >= 0) return '<img class="px" src="' + esc(D.iconBase + name + '.png') + '" width="32" height="32" alt="">';
    return esc(name);
  }
  function ic(name) { var img = D.iconNames.indexOf(name) >= 0; return '<span class="ic' + (img ? ' pi' : '') + '">' + icon(name) + '</span>'; }
  function menuBadge(m) {
    if (m.k === 'tog' && D.unread) return '!';
    var n = 0; m.tiles.forEach(function (t) { if (/^\d+$/.test(t.badge)) n += parseInt(t.badge, 10); });
    return n > 0 ? String(n) : '';
  }
  function defs() {
    function r(c, x, y, w, h) { return '<rect class="' + c + '" x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '"/>'; }
    return '<svg class="dkdefs" width="0" height="0" aria-hidden="true" focusable="false"><defs>'
      + '<pattern id="dk-grain" width="8" height="8" patternUnits="userSpaceOnUse">' + r('g-d', 1, 2, 2, 2) + r('g-l', 5, 6, 2, 2) + '</pattern>'
      + '<pattern id="dk-dirt" width="64" height="48" patternUnits="userSpaceOnUse">' + r('db', 0, 0, 64, 48) + r('dd', 4, 6, 10, 4) + r('dd', 30, 2, 6, 4) + r('dd', 46, 20, 12, 4) + r('dd', 10, 30, 8, 6) + r('dd', 36, 38, 10, 4)
      + r('dl', 18, 14, 6, 4) + r('dl', 40, 10, 8, 4) + r('dl', 2, 22, 6, 4) + r('dl', 24, 26, 10, 4) + r('dl', 52, 34, 6, 4) + r('pb', 20, 36, 6, 4) + r('ph', 21, 36, 2, 2) + r('pb', 48, 4, 6, 4) + r('ph', 49, 4, 2, 2)
      + r('rt', 0, 18, 6, 2) + r('rt', 6, 16, 6, 2) + r('rt', 12, 18, 4, 2) + r('rt', 38, 30, 6, 2) + r('rt', 44, 32, 6, 2) + '</pattern>'
      + '<pattern id="dk-dirt2" width="64" height="48" patternUnits="userSpaceOnUse">' + r('db2', 0, 0, 64, 48) + r('dd half', 8, 10, 8, 4) + r('dd half', 40, 6, 6, 4) + r('dd half', 26, 30, 10, 4)
      + r('dl', 20, 4, 6, 4) + r('dl', 50, 26, 8, 4) + r('pb', 4, 36, 6, 4) + r('ph', 5, 36, 2, 2) + r('rt', 34, 18, 6, 2) + '</pattern>'
      + '<pattern id="dk-diamond" width="8" height="8" patternUnits="userSpaceOnUse">' + r('pw', 3, 0, 2, 2) + r('pw', 1, 2, 2, 2) + r('pw', 5, 2, 2, 2) + r('pw', 3, 4, 2, 2) + '</pattern>'
      + '<pattern id="dk-leaf" width="10" height="8" patternUnits="userSpaceOnUse">' + r('pw', 1, 1, 2, 2) + r('pw', 3, 3, 2, 2) + r('pw', 5, 1, 2, 2) + r('pw', 3, 5, 2, 2) + '</pattern>'
      + '<pattern id="dk-wave" width="12" height="8" patternUnits="userSpaceOnUse">' + r('pw', 0, 4, 4, 2) + r('pw', 6, 4, 2, 2) + r('pw', 9, 1, 2, 2) + '</pattern>'
      + '<pattern id="dk-flower" width="10" height="10" patternUnits="userSpaceOnUse">' + r('pw', 4, 1, 2, 6) + r('pw', 2, 3, 6, 2) + '</pattern>'
      + '</defs></svg>';
  }

  /* ---- phase 2: pieces that work the page's own controls (includes/dock.php, dock_remote()) ----
     The dock never posts anything itself: it clicks a button the page already has, so the page's CSRF token, confirm dialog and in-place update all apply. */
  var G_TOOL = { water: '.selacts [data-act="water"]', harvest: '.selacts [data-act="harvest"]', till: '.selacts [data-act="till"]' }, tool = null;   /* garden tool mode: a tapped bed is picked alone, then the page's own action button is clicked */
  /* community garden Select mode: beds are picked on the page (.cbed[data-bed][data-state][data-weedy]); one POST does a job for each (community.php, acts[]) */
  var tendOn = false, tSel = {};
  function tBeds() { return [].slice.call(document.querySelectorAll('.cbed[data-bed]')); }
  function tPicked(test) { return tBeds().filter(function (e) { return tSel[e.getAttribute('data-bed')] && test(e); }); }
  var T_PICK = [['thirsty', '💧', 'Thirsty', function (e) { return e.getAttribute('data-state') === 'thirsty'; }], ['weedy', '🌿', 'Weedy', function (e) { return e.getAttribute('data-weedy') === '1'; }],
    ['ripe', '🧺', 'Ripe', function (e) { return e.getAttribute('data-state') === 'ripe'; }], ['empty', '🟫', 'Empty', function (e) { return e.getAttribute('data-state') === 'empty'; }]];
  var T_THEN = [['water', '💧', 'Water', function (e) { return e.getAttribute('data-state') === 'thirsty'; }], ['weed', '🌿', 'Weed', function (e) { return e.getAttribute('data-weedy') === '1'; }],
    ['harvest', '🧺', 'Harvest', function (e) { return e.getAttribute('data-state') === 'ripe'; }], ['plant', '🌱', 'Plant', function (e) { return e.getAttribute('data-state') === 'empty' && !!q1('.tendform select[name="seed"]'); }]];
  function tPaint() { tBeds().forEach(function (e) { e.classList.toggle('dkpick', !!tSel[e.getAttribute('data-bed')]); }); }
  function tCount() { return Object.keys(tSel).length; }
  function tendStrips() {
    var pick = T_PICK.map(function (p) { var n = tBeds().filter(p[3]).length; return { label: p[2], icon: p[1], badge: n ? String(n) : '', rem: remKey({ tendpick: p[0] }), why: n ? '' : 'none' }; }), then = [];
    pick.push({ label: 'None', icon: '✕', rem: remKey({ tendpick: 'none' }), why: '' });
    T_THEN.forEach(function (t) { var n = tPicked(t[3]).length; then.push({ label: t[2], icon: t[1], badge: n ? String(n) : '', rem: remKey({ tendgo: t[0] }), why: n ? '' : 'pick', cls: 'do' }); });
    return [{ items: pick, label: 'Pick beds', side: 'L', flat: false, small: true }, { items: then, label: 'Then do this to the picked ones', side: 'R', flat: false, small: true }];
  }
  var REM = [], ACT = { L: null, R: null }, hdPage = 0, selOn = false, qMode = false, lp = false, lpT = 0;
  function q1(sel) { try { return document.querySelector(sel); } catch (e) { return null; } }
  function formBtn(doVal, firstOn) {   // firstOn: take the first matching form whose button is enabled (else the first match, disabled)
    var fs = document.querySelectorAll('main form'), i, f, inp, b, first = null, o;
    for (i = 0; i < fs.length; i++) {
      f = fs[i]; inp = f.querySelector('input[name="do"]');
      if (inp && inp.value === doVal) {
        b = f.querySelector('button, input[type="submit"]'); o = { btn: b, dis: !b || b.disabled };
        if (!firstOn || !o.dis) return o;
        if (!first) first = o;
      }
    }
    return first;
  }
  function attrCount(c) { var el = c && q1(c[0]), v = el ? parseInt(el.getAttribute(c[1]), 10) : 0; return v > 0 ? String(v) : ''; }
  function resolveOne(a) {   // -> { why, badge } for a piece or tile that works a control on the page
    var r = a.remote || {}, t, e;
    if (r.doForm) { t = formBtn(r.doForm, r.firstOn); if (!t || t.dis) return { why: 'none' }; return { badge: attrCount(r.count) }; }
    if (r.focus) { e = q1(r.focus); return !e || e.disabled ? { why: 'n/a' } : {}; }   /* a piece that focuses a field (the Find box) */
    if (r.once && onceLock) return { why: 'busy' };   /* one tap per page load: greyed until the in-place swap lands */
    if (r.sel) { e = q1(r.sel); if (!e) return r.href || r.post ? {} : { why: 'n/a' }; if (e.disabled) return { why: 'none' }; var ap = e.getAttribute('aria-pressed'); return ap === 'true' ? { on: true, pr: 'true' } : ap === 'false' ? { pr: 'false' } : {}; }   /* v2.8.56: a page button that says aria-pressed="true" (Sneak, Hunt on the Trail) shows as the lit, ringed tile */
    return {};
  }
  var onceLock = false;
  function remoteGo(spec) {   // looked up again at the moment of the tap: the page may have been swapped since the dock was drawn
    var t, e;
    if (!spec) return;
    if (spec.page) { hdPage += spec.page; return 'keep'; }   /* 2.9.89: a long Do here strip: the next or previous page of tiles */
    if (spec.dlg) {
      if (!spec.dlg.isConnected && spec.dlg.id) spec.dlg = document.getElementById(spec.dlg.id) || spec.dlg;   /* 2.9.89: the page was swapped in place since the draw: the same card by its id */
      if (spec.dlg.isConnected) {
        document.querySelectorAll('dialog.hubpop[open]').forEach(function (o) { if (o !== spec.dlg && o.close) o.close(); });   // one card at a time, as a tap on the picture does
        if (window.gvOpenDlg) window.gvOpenDlg(spec.dlg); else if (spec.dlg.showModal) spec.dlg.showModal();
        if (window.gvHubLazy) window.gvHubLazy(spec.dlg);   /* a card that loads when it opens (a town place) */
      }
      return;
    }
    if (spec.node) { if (spec.node.isConnected) spec.node.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true })); return; }   // may be an SVG link (no click())
    if (spec.tend) { tendOn = spec.tend === 'on'; tSel = {}; tPaint(); return; }
    if (spec.tendpick) { tSel = {}; if (spec.tendpick !== 'none') { var tp = T_PICK.filter(function (p) { return p[0] === spec.tendpick; })[0]; tBeds().filter(tp[3]).forEach(function (e) { tSel[e.getAttribute('data-bed')] = 1; }); } tPaint(); return 'keep'; }
    if (spec.tendgo) {
      var tt = T_THEN.filter(function (p) { return p[0] === spec.tendgo; })[0], acts = tPicked(tt[3]).map(function (e) { return spec.tendgo + ':' + e.getAttribute('data-bed'); }), sd = q1('.tendform select[name="seed"]'), fl = { do: 'tend', acts: acts };
      if (!acts.length) return 'keep';
      if (sd) fl.seed = sd.value;
      tSel = {}; tPaint(); postTo(location.pathname + '?t=garden', fl); return 'keep';
    }
    if (spec.foe) { slip = 'status'; popTab = 'foe'; return 'keep'; }
    if (spec.tool) { tool = tool === spec.tool ? null : spec.tool; e = q1('.selbar [data-sel="' + (tool ? 'on' : 'off') + '"]'); if (tool === null) { e = q1('.selbar [data-sel="off"]'); } if (e && !e.hidden && (tool || gSelOn())) e.click(); return; }
    if (spec.focus) { e = q1(spec.focus); if (e && !e.disabled) { try { e.focus(); e.scrollIntoView({ block: 'center' }); } catch (x) {} } return 'keep'; }   /* focus() inside the tap, so a phone opens its keyboard */
    if (spec.once) { if (onceLock) return; onceLock = true; setTimeout(function () { onceLock = false; if (D) render(); }, 8000); }
    if (spec.doForm) { t = formBtn(spec.doForm, spec.firstOn); if (t && !t.dis) t.btn.click(); return; }
    if (spec.sel) { e = q1(spec.sel); if (!e && spec.post) { postTo(spec.post.url, { do: spec.post.do }); return; } if (!e && spec.href) { location.href = spec.href; return; } if (e && !e.disabled) { if (!(e.tagName === 'SUMMARY' && e.parentNode && e.parentNode.open)) e.click(); if (e.tagName === 'SUMMARY') { try { e.scrollIntoView({ block: 'start', behavior: 'smooth' }); } catch (x) { e.scrollIntoView(); } } } }
  }
  function remKey(spec) { REM.push(spec); return REM.length - 1; }
  /* the garden's own select panel: .selbar (data-tiles: a flag letter string per square), .selon while it is on, .selcount, the Pick buttons [data-q], the action buttons in .selacts */
  var G_PICK = [['P', '🟫', 'Empty'], ['A', '🌿', 'Improver'], ['T', '⛏️', 'Tilling'], ['W', '💧', 'Thirsty'], ['H', '🧺', 'Ready'], ['none', '✕', 'None']];
  var G_THEN = [['🌱', 'Plant…', '.selacts [data-open="seed"]'], ['🪱', 'Work in…', '.selacts [data-open="soil"]'], ['🍂', 'Mulch…', '.selacts [data-open="mulch"]:not([data-act])'],
    ['📰', 'Sheet mulch…', '.selacts [data-open="mulch"][data-act="sheet"]'], ['⛏️', 'Till', '.selacts [data-act="till"]'], ['💧', 'Water', '.selacts [data-act="water"]'],
    ['🧺', 'Harvest', '.selacts [data-act="harvest"]'], ['🕳️', 'Dig up', '.selacts [data-act="dig"]']];
  function gSelOn() { var e = q1('.selbar .selon'); return !!(e && !e.hidden); }
  function gCount() { var e = q1('.selbar .selcount'); return e ? parseInt(e.textContent, 10) || 0 : 0; }
  function gFlagCount(letter) {
    var bar = q1('.selbar'), raw = bar ? bar.getAttribute('data-tiles') : '', n = 0;
    if (!raw) return '';
    raw.split(',').forEach(function (s) { var p = s.split(':'); if (p[1] && p[1].indexOf(letter) >= 0) n++; });
    return n ? String(n) : '';
  }
  function postTo(url, fields) {   // a form the page's own submit handler loads in place (assets/site.js allows .dockroot forms): the token is the page's
    var f = document.createElement('form'), k, i;
    f.method = 'post'; f.action = url; f.hidden = true; f.className = 'dockpost';
    fields.csrf = D.csrf; fields._n = Math.random().toString(16).slice(2, 10);
    for (k in fields) {
      if (Array.isArray(fields[k])) { fields[k].forEach(function (v) { var x = document.createElement('input'); x.type = 'hidden'; x.name = k + '[]'; x.value = v; f.appendChild(x); }); continue; }
      i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = fields[k]; f.appendChild(i);
    }
    root.appendChild(f);
    if (f.requestSubmit) f.requestSubmit(); else f.submit();
    setTimeout(function () { if (f.parentNode) f.parentNode.removeChild(f); }, 8000);
  }
  function satchelPick() {   // the item panel open in the Satchel: its Eat or Drink form names the item and shows it can go on the Quick button
    var d = q1('main .shpanel:not([hidden])') || q1('main details.itile[open]'), forms, i, dd, it;   // the Satchel's shelves: the picked item's panel (the old pop-up is the fallback)
    if (!d) return null;
    forms = d.querySelectorAll('form');
    for (i = 0; i < forms.length; i++) {
      dd = forms[i].querySelector('input[name="do"]'); it = forms[i].querySelector('input[name="item_id"]');
      if (dd && it && (dd.value === 'eat' || dd.value === 'drink_heal')) return { id: it.value };
    }
    return { id: '', no: true };
  }
  /* Assigning the Quick slot: in landscape a shelf opens in a full-screen picker dialog that sits above the dock (the top layer), so the dock's Confirm piece cannot be tapped
     while an item is open. So the open item's panel gets its own "Set as Quick" button here (only while assigning, only for an item the Quick slot can hold). */
  function quickPanel() {
    var old = document.querySelectorAll('main .dkqset'), i, pn, pk, b, host;
    for (i = 0; i < old.length; i++) if (old[i].parentNode) old[i].parentNode.removeChild(old[i]);
    if (!qMode || !D || !D.quickUrl) return;
    pn = q1('main .shpanel:not([hidden])'); if (!pn) return;
    pk = satchelPick(); if (!pk || pk.no) return;
    host = pn;
    b = document.createElement('button'); b.type = 'button'; b.className = 'btn dkqset'; b.setAttribute('data-qset', pk.id); b.textContent = '\u26a1 Set as Quick';
    host.insertBefore(b, host.querySelector('.shdesc') || host.firstChild);   // near the top, so it shows without scrolling the dialog
  }
  function copy(o) { var r = {}, k; for (k in o) r[k] = o[k]; return r; }
  function finalItem(t) {
    var o = copy(t), r;
    if (t.remote && (t.remote.tendpick || t.remote.tendgo)) { o.rem = remKey(t.remote); return o; }
    if (t.remote && t.remote.select === 'garden') { o.rem = remKey({ sel: '.selbar [data-sel="on"]' }); o.why = q1('.selbar') ? '' : 'n/a'; return o; }
    if (t.remote && t.remote.foe) { o.rem = remKey(t.remote); o.why = D.foe ? '' : 'none'; return o; }
    if (t.remote && t.remote.tool) { o.why = q1('.selbar') ? '' : 'n/a'; o.rem = remKey(t.remote); o.badge = tool === t.remote.tool ? '\u25cf' : ''; return o; }
    if (t.remote && (t.remote.doForm || t.remote.sel || t.remote.focus)) { r = resolveOne(t); o.why = r.why || t.why; o.badge = r.badge || t.badge; o.rem = remKey(t.remote); if (r.on) o.on = true; if (t.press && r.pr) { o.pr = r.pr; if (r.on && t.onLabel) o.label = t.onLabel; } }   /* 2.9.82: a stance (Sneak, Hunt): a toggle tile, aria-pressed, and its in-use name */
    return o;
  }
  function finalAct(a) {
    var o, pick = null, r;
    if (!a) return null;
    if (a.cands && a.cands.length) {   // the first candidate whose control is on the page
      a.cands.some(function (c) { var rr = resolveOne(c); if (!rr.why) { pick = { c: c, r: rr }; return true; } return false; });
      if (pick) { o = copy(pick.c); o.badge = pick.r.badge || ''; o.rem = remKey(pick.c.remote); }
      else { o = copy(a.cands[0]); o.why = 'nothing here'; }
      o.menu = []; return o;
    }
    o = copy(a);
    if (a.remote && a.remote.quick === 'slot') {   // the Quick slot: empty (＋ Quick), assigning (open an item in the Satchel, then Confirm), or holding an item (tap to use, x or hold to clear)
      var qk = D.quick, pk;
      if (qMode) { o.label = 'Confirm'; o.icon = '✔'; o.qk = 'confirm'; o.qx = 'cancel'; pk = satchelPick(); if (!pk) o.chip = 'open an item'; else if (pk.no) o.chip = 'can\u2019t use'; return o; }
      if (qk) { o.label = qk.name; o.icon = qk.kind === 'heal' ? '🧪' : '🍽️'; o.badge = qk.qty > 0 ? String(qk.qty) : ''; o.qk = 'use'; o.qx = 'clear'; if (qk.qty <= 0) o.chip = '0 left'; return o; }
      o.label = 'Quick'; o.icon = '＋'; o.qk = 'empty'; return o;
    }
    if (a.remote && a.remote.quick === 'use') {   // use only (adventure): the Quick item, no assign, no x, no hold; empty = set it in the Satchel
      if (D.foe) {   // in a fight: a home-cooked snack works in the old fight (the page's own Snack action); a puzzle fight's Snack is a tile on its board
        o.label = D.quick ? D.quick.name : 'Quick'; o.icon = D.quick && D.quick.kind === 'heal' ? '🧪' : '🍽️';
        if (!D.quick) o.why = 'set in Satchel'; else if (!D.foe.snack) o.why = 'not a snack'; else { o.qk = 'fightsnack'; o.badge = D.quick.qty > 0 ? String(D.quick.qty) : ''; }
      }
      else if (D.quick) { o.label = D.quick.name; o.icon = D.quick.kind === 'heal' ? '🧪' : '🍽️'; o.badge = D.quick.qty > 0 ? String(D.quick.qty) : ''; o.qk = 'useonly'; if (D.quick.qty <= 0) o.chip = '0 left'; }
      else { o.label = 'Quick'; o.icon = '＋'; o.why = 'set in Satchel'; }
      return o;
    }
    if (a.remote && a.remote.hereMenu) {   // the Here picture's round buttons (Routes, World, Perks, Fast travel, GPS, Wander) move into this piece; the page's own row is hidden in the dock layout
      var HM = { 'hs-routes': 'explore', 'hs-world': 'globe', 'hs-perks': 'sights', 'hs-ft': 'trail', 'hs-gps': 'tag', 'hs-mentors': 'journey' };   // 2.8.99c: Mossbottom's Mentors button
      var bs = [].slice.call(document.querySelectorAll('ul.hubnavbar li a, ul.hubnavbar li button'));
      o.menu = bs.map(function (e) {
        var li = e.closest('li'), nm = (li && li.textContent || e.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim();
        return { label: nm, icon: HM[e.id] || 'wander', href: '', menu: [], why: '', badge: '', mlabel: '', remote: {}, cands: [], rem: remKey({ node: e }) };
      });
      if (!o.menu.length) o.why = 'none';
      return o;
    }
    if (a.remote && a.remote.hereDo) {   // the Here picture: every doable thing the picture has no spot for (hidden cards from the server, includes/here_view.php here_extra_do); each tile opens its card
      var ds = [].slice.call(document.querySelectorAll('main dialog[data-xname], main .hxdo a[data-xhref]')), en = D.plate && D.plate.energy ? +D.plate.energy[0] : -1;   /* 2.9.89: all of them (it was the first three), read again at every draw; 2.9.90: the 📦 crate tile (a link, first) */
      o.menu = ds.map(function (e) {
        if (e.hasAttribute('data-xhref')) return { label: e.getAttribute('data-xname'), icon: e.getAttribute('data-xicon') || '📦', href: e.getAttribute('data-xhref'), menu: [], why: '', badge: '', mlabel: '', remote: {}, cands: [] };   /* 2.9.90: goes to the stop card's crate row */
        var cost = parseInt(e.getAttribute('data-energy'), 10) || 0, why = e.hasAttribute('data-done') ? 'done today' : e.hasAttribute('data-late') ? 'too late' : e.hasAttribute('data-why') ? e.getAttribute('data-why') : (cost > 0 && en >= 0 && en < cost ? 'no energy' : '');   /* 2.8.64: done in place today = done (once a game day); 2.9.89: not enough energy for it; 2.9.90: it would run past closing */
        return { label: e.getAttribute('data-xname'), icon: e.getAttribute('data-xicon') || 'dohere', href: '', menu: [], why: why, whyLong: why === 'too late' ? e.getAttribute('data-late') : '', badge: '', mlabel: '', remote: {}, cands: [], rem: remKey({ dlg: e }) };
      });
      o.big = true;   // a long list pages (stripHTML), finger-sized tiles
      if (!o.menu.length) o.why = 'nothing more';
      return o;
    }
    if (a.remote && a.remote.townDo) {   /* 2.9.89: town.php: every thing the page offers to do, read from the page at each draw (after an in-place swap too) */
      var tm = [];
      [].forEach.call(document.querySelectorAll('main .jobpanel[data-jobname]'), function (p) {   /* stop jobs: the repair job's panel on the stop page, first; the tile goes to it (worked today or not now: greyed; a finished job: no tile) */
        var st = p.getAttribute('data-job'); if (st === 'done') return;
        tm.push({ label: p.getAttribute('data-jobname'), icon: p.getAttribute('data-jobicon') || '🔨', href: '#' + p.id, menu: [], why: st === 'worked' ? 'done today' : st === 'wait' ? 'not now' : '', badge: '', mlabel: '', remote: {}, cands: [] });
      });
      [].forEach.call(document.querySelectorAll('main button.docard'), function (b) {   // a rest stop's activity cards: the card opens its sheet; done today = disabled, not now = aria-disabled
        var lb = b.querySelector('.gcard__label'), nm = (lb ? lb.textContent : b.textContent).replace(/\s+/g, ' ').trim();
        tm.push({ label: nm, icon: 'dohere', href: '', menu: [], why: b.disabled ? 'done today' : b.getAttribute('aria-disabled') === 'true' ? 'not now' : '', badge: '', mlabel: '', remote: {}, cands: [], rem: remKey({ node: b }) });
      });
      [].forEach.call(document.querySelectorAll('main form.tact button.act:not([name="togo"])'), function (b) {   // a town place's own buttons (order, read, answer the question...)
        var dv = b.form && b.form.querySelector('input[name="do"]'), c; if (!dv || dv.value !== 'act') return;   // the festival stall is the Festival tile below
        c = b.cloneNode(true); [].forEach.call(c.querySelectorAll('.cost'), function (x) { x.remove(); });
        tm.push({ label: c.textContent.replace(/\s+/g, ' ').trim(), icon: 'dohere', href: '', menu: [], why: b.disabled ? 'closed' : '', badge: '', mlabel: '', remote: {}, cands: [], rem: remKey({ node: b }) });
      });
      (a.menu || []).map(finalItem).forEach(function (t) { if (!t.why) tm.push(t); });   // wave, sit, snack, game, festival: only when this page has them
      o.menu = tm; o.big = true;
      if (!tm.length) o.why = 'nothing here';
      return o;
    }
    if (a.remote && a.remote.select === 'tend') {
      if (!q1('.tendform')) { o.why = 'on shift'; return o; }
      if (tendOn) { o.label = 'Done'; o.icon = '✓'; o.rem = remKey({ tend: 'off' }); } else o.rem = remKey({ tend: 'on' });
      return o;
    }
    if (a.remote && a.remote.select === 'garden') {
      if (!q1('.selbar')) { o.why = 'Beds'; return o; }
      if (tool) { o.label = 'Done'; o.icon = '✓'; o.chip = 'tap a bed'; o.menu = []; o.rem = remKey({ tool: tool }); }
      else if (selOn) { o.label = 'Done'; o.icon = '✓'; o.menu = []; o.rem = remKey({ sel: '.selbar [data-sel="off"]' }); }
      else if (a.menu && a.menu.length) o.menu = a.menu.map(finalItem);   // Select and the tools are a strip
      else o.rem = remKey({ sel: '.selbar [data-sel="on"]' });
      return o;
    }
    if (a.remote && a.remote.selectInfo === 'tend' && tendOn) return { label: 'Picked', icon: '🔲', href: '', menu: [], why: '', badge: String(tCount()), info: true, remote: {}, cands: [], mlabel: '' };
    if (a.remote && a.remote.selectInfo === 'garden' && selOn) return { label: 'Picked', icon: '🔲', href: '', menu: [], why: '', badge: String(gCount()), info: true, remote: {}, cands: [], mlabel: '' };
    if (a.remote && (a.remote.doForm || a.remote.sel || a.remote.focus)) { r = resolveOne(a); o.why = r.why || a.why; o.badge = r.badge || a.badge; o.rem = remKey(a.remote); }
    if (a.menu && a.menu.length) o.menu = a.menu.map(finalItem);
    if (a.remote && a.remote.hideNone && o.menu) { o.menu = o.menu.filter(function (m) { return !m.why; }); if (!o.menu.length) o.why = 'nothing to do'; }
    return o;
  }
  function selStrips() {   // the garden's select mode: Pick on the left, Then on the right (the page's own buttons)
    var cnt = gCount(), pick = G_PICK.map(function (p) { return { label: p[2], icon: p[1], badge: p[0] === 'none' ? '' : gFlagCount(p[0]), rem: remKey({ sel: '.selon [data-q="' + p[0] + '"]' }), why: '' }; }), then = [];
    G_THEN.forEach(function (t) { if (q1(t[2])) then.push({ label: t[1], icon: t[0], rem: remKey({ sel: t[2] }), why: cnt ? '' : 'pick', cls: 'do' }); });
    return [{ items: pick, label: 'Pick squares', side: 'L', flat: false, small: true }, { items: then, label: 'Then do this to the picked ones', side: 'R', flat: false, small: true }];
  }
  var mo = null;
  function watch() {   // pages that set "watch": redraw when the page's own buttons change (select mode on or off, a button disabled)
    var main, t = 0;
    if (mo || !window.MutationObserver) return;
    main = document.querySelector('main'); if (!main) return;
    mo = new MutationObserver(function () { if (D && D.actions.watch) { clearTimeout(t); t = setTimeout(render, 120); } });
    mo.observe(main, { subtree: true, attributes: true, attributeFilter: ['hidden', 'disabled', 'open', 'data-done'], childList: true, characterData: true });
  }

  /* ---- the chain of pieces along the curve ---- */
  function pmw(W) { return Math.max(60, Math.min(78, Math.round(W * 0.17))); }   // portrait: a menu piece's width
  /* portrait corner stacks: You over Hobbies on the left, Out & about over Together on the right (tilted with the arch), left action, plate, right action in the middle */
  function chainP(W, g) {
    var menus = {}, mw = pmw(W), mh = 52, cw = W - 2 * mw - 24, aw = Math.max(50, Math.min(64, Math.round(cw * 0.23))), pw = cw - 2 * aw - 4, h = 62, main = '', x0 = mw + 12;
    D.menus.forEach(function (m) { menus[m.k] = m; });
    LAMP = null; SEAMS = [];
    [['you', 6, 8, -4], ['hobby', 8, 68, -2], ['out', W - mw - 6, 8, 4], ['tog', W - mw - 8, 68, 2]].forEach(function (q, i) {
      var m = menus[q[0]]; if (!m) return;
      main += menuPiece({ m: q[0] }, { x: q[1], y: q[2], w: mw, h: mh, rot: q[3], tabs: [0, 0, 0, 0], seed: i + 1 }, m);
    });
    var cy = g.ay(W / 2) + 35, y = cy - h / 2;
    main += actPiece('L', ACT.L, { x: x0, y: y, w: aw, h: h, rot: 0, tabs: [0, 1, 0, 0], seed: 5 });
    main += platePiece({ x: x0 + aw + 2, y: y + 2, w: pw, h: h - 4, rot: 0, tabs: [0, -1, 0, 1], seed: 6 });
    main += actPiece('R', ACT.R, { x: x0 + aw + 2 + pw + 2, y: y, w: aw, h: h, rot: 0, tabs: [0, 0, 0, -1], seed: 7 });
    return main;
  }
  function chain(W, g) {
    if (PORT) return chainP(W, g);
    var pw = g.pw, aw = K < 1 ? 78 : 64, mw = K < 1 ? Math.max(70, Math.min(104, (W - pw - 2 * aw - 8) / 4)) : Math.max(58, Math.min(72, (W - pw - 2 * 64 - 8) / 4)), menus = {}, i;
    D.menus.forEach(function (m) { menus[m.k] = m; });
    var core = [{ k: 'm', m: 'you', w: mw }, { k: 'm', m: 'hobby', w: mw }, { k: 'aL', w: aw }, { k: 'plate', w: pw }, { k: 'aR', w: aw }, { k: 'm', m: 'out', w: mw }, { k: 'm', m: 'tog', w: mw }];
    var coreW = core.reduce(function (a, o) { return a + o.w; }, 0), gn = Math.max(1, Math.ceil(((W - coreW) / 2) / 58) + 1), it, n, total, tabs, has1, x, row0 = '', row1 = '', main = '';
    if (gn % 2 === 0) gn++;
    var ghL = [], ghR = [];
    for (i = 0; i < gn; i++) { ghL.push({ k: 'ghost', w: 58, d: gn - i }); ghR.push({ k: 'ghost', w: 58, d: i + 1 }); }
    it = ghL.concat(core, ghR); n = it.length;
    total = it.reduce(function (a, o) { return a + o.w; }, 0);
    tabs = it.map(function () { return [0, 0, 0, 0]; });
    for (i = 0; i < n - 1; i++) { var k = i % 3 === 0 ? 2 : 1, sg = i % 2 ? -1 : 1; tabs[i][1] = sg * k; tabs[i + 1][3] = -sg * k; }
    x = (W - total) / 2;
    var core0 = null, core1 = null;
    LAMP = null;
    it.forEach(function (o, j) {
      var here = o.k === 'm' && menus[o.m] && D.here === o.m, ps = place(g, x + o.w / 2, here ? 26 : 30), base = { x: ps.x - o.w / 2, y: ps.y - 29, w: o.w, h: 58, rot: ps.rot, tabs: tabs[j], seed: j + 1 };   // the current menu stands 4 px proud
      if (o.k !== 'ghost') { if (core0 === null) core0 = x; core1 = x + o.w; }
      if (here) LAMP = x + o.w / 2;
      if (o.k === 'ghost') row0 += pc({ x: base.x, y: base.y, w: base.w, h: base.h, rot: base.rot, tabs: base.tabs, seed: base.seed, tag: 'div', cls: 'ghost', ghost: true });
      else if (o.k === 'm') main += menuPiece(o, base, menus[o.m]);
      else if (o.k === 'plate') main += platePiece(base);
      else main += actPiece(o.k === 'aL' ? 'L' : 'R', ACT[o.k === 'aL' ? 'L' : 'R'], base);
      x += o.w;
    });
    SEAMS = core0 === null ? [] : [core0 - 116, core0 - 58, core0, core1 + 58, core1 + 116];
    return row1 + row0 + main;
  }
  /* ---- the left rail ---- */
  function planks(x, y, w, h, n, seed) {   // upright boards with grain and knots
    var s = '<svg x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" viewBox="' + [x, y, w, h].join(' ') + '">', i, j, a, b, px, pw = w / n;   // its own svg: nothing runs over the edge
    for (i = 0; i < n; i++) {
      px = Math.round(x + i * pw); a = Math.round(x + (i + 1) * pw) - px;
      s += rc(['w-a', 'w-b', 'w-c'][(i + seed) % 3], px, y, a, h) + rc('w-h', px, y, 1, h) + rc('w-d', px + a - 1, y, 1, h);
      for (j = 0; j < h / 34; j++) {
        b = hsh(seed * 31 + i * 17 + j * 7); s += rc(b > .5 ? 'w-g' : 'w-h', px + 3 + Math.floor(b * (a - 6)), y + j * 34 + Math.floor(hsh(j * 5 + i + seed) * 12), 1, 12 + Math.floor(b * 18));
        s += rc('w-g', px + 2 + Math.floor(hsh(j * 11 + i * 3 + seed) * (a - 5)), y + j * 34 + 10, 1, 9);
      }
      for (j = 0; j < h / 150; j++) {   // a knot: two stepped rings
        b = hsh(seed * 13 + i * 29 + j * 3); var kx = px + Math.round(a / 2) - 3, ky = y + Math.round(j * 150 + 20 + b * 100); if (ky > y + h - 14) continue;
        s += rc('w-g', kx, ky + 1, 7, 6) + rc('w-g', kx + 1, ky, 5, 8) + rc('w-d', kx + 2, ky + 2, 3, 4) + rc('w-h', kx + 1, ky + 1, 1, 5);
      }
    }
    return s + '</svg>';
  }
  function strap(x, y, w) {   // an iron strap with two rivets
    return rc('f-ol', x, y, w, 7) + rc('w-i', x, y + 1, w, 5) + rc('w-il', x, y + 1, w, 1) + [x + 4, x + w - 7].map(function (q) { return rc('f-ol', q - 1, y + 2, 5, 4) + rc('w-r', q, y + 2, 3, 3) + rc('w-rl', q, y + 2, 1, 1); }).join('');
  }
  function chainLinks(x, y0, y1) { var s = '', y; for (y = y0; y < y1; y += 5) s += rc('f-ol', x - 2, y, 5, 6) + rc('w-il', x - 1, y + 1, 3, 4) + rc('w-d', x, y + 2, 1, 2); return s; }
  function tuft(x, y, k) { return rc('f-g1', x, y - 5 - k, 2, 5 + k) + rc('f-g2', x + 3, y - 8 - k, 2, 8 + k) + rc('f-g3', x + 6, y - 4, 2, 4); }
  function railSVG(W, H, L) {   // L = { ends: [chain from, to], ledge: y, lh: its height, foot: where the actions end }
    var s = '<svg class="band" width="' + (W + 6) + '" height="' + H + '" viewBox="0 0 ' + (W + 6) + ' ' + H + '" aria-hidden="true" focusable="false" shape-rendering="crispEdges">', y, k, x, ly = L.ledge;
    s += rc('w-sh', W, 0, 4, H) + planks(0, 0, W, H, 3, 2) + rc('f-ol', 0, 0, 2, H) + rc('w-h', 2, 0, 1, H);
    for (y = 0; y < H; y += 9) { k = hsh(y + 5); s += rc('w-bk', W - 5 - (k > .6 ? 1 : 0), y, 4 + (k > .6 ? 1 : 0), 9) + (k > .45 ? rc('w-d', W - 4, y + 2, 1, 5) : rc('w-h', W - 5, y + 1, 1, 4)); }   // the bark left on the outer edge
    s += rc('f-ol', W - 1, 0, 2, H);
    if (L.ends) [13, W - 14].forEach(function (cx) { s += chainLinks(cx, L.ends[0], L.ends[1]); });
    if (L.straps) L.straps.forEach(function (q) { s += strap(0, q, W); });
    if (ly) {   // the ledge: a shelf of its own wood, moss over its lip, grass, a toadstool and a flower
      s += rc('w-sh', 0, ly + L.lh, W, 3) + rc('f-ol', 0, ly + L.lh - 8, W + 2, 8) + rc('w-c', 0, ly + L.lh - 7, W + 1, 6) + rc('w-h', 0, ly + L.lh - 7, W + 1, 1) + rc('w-g', 9, ly + L.lh - 4, 18, 1) + rc('w-g', 36, ly + L.lh - 3, 14, 1);
      y = ly + L.lh - 8;
      if (L.lh > 11) {
        s += '<g class="lit">' + tuft(6, y, 1) + tuft(19, y, 0) + tuft(W - 14, y, 0) + '</g>';
        s += rc('f-cream', 31, y - 4, 3, 4) + rc('f-ol', 27, y - 9, 11, 6) + rc('f-ol', 29, y - 10, 7, 1) + rc('f-ember', 28, y - 8, 9, 4) + rc('f-ember', 30, y - 9, 5, 1) + rc('f-cream', 30, y - 7, 2, 2) + rc('f-cream', 34, y - 8, 1, 2);
        s += rc('f-stem', W - 21, y - 7, 2, 7) + rc('f-fl2', W - 23, y - 11, 6, 5) + rc('f-gold', W - 21, y - 9, 2, 2);
      }
      for (x = 0; x < W; x += 7) { k = hsh(x * 3 + 2); s += rc('f-moss', x, y - 1, Math.min(7, W + 1 - x), 3) + (k > .35 ? rc('f-mossdk', x + 1, y + 2, 4, 1 + Math.round(k * 4)) : '') + (k > .6 ? rc('f-mosslt', x + 2, y - 1, 3, 1) : ''); }
    }
    return s + '</svg>';
  }
  function hangLantern(x, y) {   // a small iron lantern on the current menu's corner; lit from golden hour on (the CSS clock)
    return '<g class="lan"><g class="night-only">' + rc('halo h2', x - 5, y + 1, 21, 20) + '</g><g class="lit-only">' + rc('halo h3', x - 3, y + 3, 17, 16) + '</g>'
      + rc('f-ol', x + 4, y - 3, 3, 6) + rc('w-il', x + 5, y - 3, 1, 5) + rc('f-ol', x + 2, y + 2, 7, 2) + rc('f-ol', x, y + 4, 11, 12) + rc('w-i', x + 1, y + 5, 9, 1)
      + rc('f-glass', x + 2, y + 6, 7, 8) + rc('f-cream', x + 3, y + 7, 1, 3) + rc('f-ol', x + 5, y + 6, 1, 8)
      + '<g class="lit-only">' + rc('f-lamp', x + 2, y + 6, 7, 8) + rc('f-flame', x + 4, y + 8, 3, 4) + '</g>' + rc('f-ol', x + 1, y + 16, 9, 2) + rc('w-i', x + 2, y + 16, 7, 1) + '</g>';
  }
  function sideGeom(H) {   // heights: the status plate, the menus, the ledge, the two actions; what is left over goes between them
    var n = D.menus.length, st = H >= 380 ? 66 : H >= 340 ? 58 : 52, lh = H >= 380 ? 19 : H >= 350 ? 12 : 9, pad = 3;
    var h = Math.max(38, Math.min(52, Math.floor((H - st - lh - 2 * pad - 5 * 4) / 6))), gap = Math.max(2, Math.min(9, Math.floor((H - st - lh - 2 * pad - 6 * h) / 6)));
    return { st: st, lh: lh, pad: pad, h: h, gap: gap, n: n };
  }
  function chainS(W, H) {
    var q = sideGeom(H), x = 4, w = W - 9, y = q.pad, main = '', over = '', first, last, acts = '', ay, ledge;
    SY = { status: y + q.st / 2 };
    main += platePiece({ x: x, y: y, w: w, h: q.st, rot: 0, seed: 6 });
    y += q.st; first = y; y += q.gap + 2;
    D.menus.forEach(function (m, i) {
      SY[m.k] = y + q.h / 2;
      main += menuPiece({ m: m.k }, { x: x, y: y, w: w, h: q.h, rot: 0, seed: i + 1 }, m);
      if (D.here === m.k) over = hangLantern(x + 1, y + 3);
      last = y; y += q.h + q.gap;
    });
    ay = H - q.pad - 3 - 2 * q.h - q.gap;   // each action has its own place: the ledge and the tablets never move from page to page
    ledge = Math.max(y - q.gap + 3, Math.min(ay - q.lh - 3, Math.round((y - q.gap + ay - q.lh) / 2)));
    y = ay;
    ['L', 'R'].forEach(function (s) {
      if (!ACT[s]) { y += q.h + q.gap; return; }
      SY['act' + s] = y + q.h / 2;
      acts += actPiece(s, ACT[s], { x: x, y: y, w: w, h: q.h, rot: 0, seed: s === 'L' ? 5 : 7 });
      y += q.h + q.gap;
    });
    return railSVG(W, H, { ends: q.n ? [first, last] : null, ledge: ledge, lh: q.lh, straps: ay - ledge > q.lh + 30 ? [ledge + q.lh + 12] : [] }) + main + acts
      + '<svg class="over" width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" aria-hidden="true" focusable="false" shape-rendering="crispEdges">' + over + '</svg>';
  }
  /* a board beside the rail: planks, a name strip in the menu's enamel, rows of tablets with their whole names */
  function boardHTML(s) {
    var vw = window.innerWidth, vh = window.innerHeight, tw = 88, th = vh < 340 ? 56 : 64, gap = 7, pad = 11, head = 30, rows = Math.max(1, Math.floor((vh - 16 - head - pad) / (th + gap))), maxC = Math.max(3, Math.floor((vw - RW - 34) / (tw + gap)));
    var all = s.items, cols = Math.min(maxC, Math.max(3, Math.ceil(all.length / rows))), cap = cols * rows, label = s.label, it = all, pages;
    if (all.length > cap) {   // more than a screen of them: pages, with Back and More tablets
      pages = Math.ceil(all.length / (cap - 2)); hdPage = Math.max(0, Math.min(pages - 1, hdPage)); it = all.slice(hdPage * (cap - 2), (hdPage + 1) * (cap - 2));
      if (hdPage > 0) it.unshift({ label: 'Back', icon: 'back', rem: remKey({ page: -1 }), why: '', nav: true });
      if (hdPage < pages - 1) it.push({ label: 'More', icon: '\u203a', rem: remKey({ page: 1 }), why: '', nav: true });
      label += ' \u00b7 ' + (hdPage + 1) + '/' + pages;
    } else hdPage = 0;
    var n = it.length, nr = Math.max(1, Math.ceil(n / cols)), used = Math.min(cols, Math.max(n, 2)), w = pad * 2 + used * tw + (used - 1) * gap, h = head + nr * th + (nr - 1) * gap + pad + 3, mid = SY[slip] || vh / 2;
    var y = Math.max(5, Math.min(vh - h - 9, Math.round(mid - h / 2))), x = RW + 9, o = '', a = Math.round(mid - y);
    var en = s.en || 'l', b = '<svg class="bsvg" width="' + (w + 26) + '" height="' + (h + 10) + '" viewBox="-14 0 ' + (w + 26) + ' ' + (h + 10) + '" aria-hidden="true" focusable="false" shape-rendering="crispEdges">';
    b += rc('w-sh', 4, 5, w, h) + [a - 9, a + 4].map(function (yy) { return rc('f-ol', -12, yy, 16, 5) + rc('w-i', -12, yy + 1, 15, 3) + rc('w-il', -12, yy + 1, 15, 1); }).join('')   // two iron arms hold it to the post
      + rc('f-ol', 0, 0, w, h) + planks(2, 2, w - 4, h - 4, Math.max(2, Math.round(w / 74)), 5) + rc('w-bk', 2, 2, w - 4, 3) + rc('w-bk', 2, h - 5, w - 4, 3) + rc('w-bk', 2, 2, 3, h - 4) + rc('w-bk', w - 5, 2, 3, h - 4) + rc('w-h', 5, 5, w - 10, 1)
      + [[3, 3], [w - 8, 3], [3, h - 8], [w - 8, h - 8]].map(function (p) { return rc('f-ol', p[0], p[1], 5, 5) + rc('w-r', p[0] + 1, p[1] + 1, 3, 3) + rc('w-rl', p[0] + 1, p[1] + 1, 1, 1); }).join('')
      + '<g class="moss">' + [0, 1, 2, 3, 4].map(function (i) { return rc('f-moss', w - 46 + i * 7, -1, 7, 3 + (i % 2) * 2) + (i % 2 ? rc('f-mossdk', w - 45 + i * 7, 4, 3, 3) : ''); }).join('') + tuft(w - 38, 0, 0) + '</g></svg>';
    o = '<div class="board en-' + en + '" data-pl="' + [x, y, w, h].join(',') + '" role="group" aria-label="' + esc(s.label) + '">' + b + '<div class="bhead">' + esc(label) + '</div></div>';
    it.forEach(function (t, i) {
      var c = i % cols, rr = (i / cols) | 0, rem = t.rem !== undefined && !t.why, link = t.href && !t.why && !rem;
      o += pc({ x: x + pad + c * (tw + gap), y: y + head + rr * (th + gap), w: tw, h: th, rot: 0, seed: i + 40, en: t.cls === 'do' ? 'hobby' : t.cls === 'danger' ? 'tog' : en, dis: !!t.why, ring: !!t.on, lamp: !!(t.pr && t.on), tag: rem ? 'button' : link ? 'a' : 'span',
        cls: 'tile big' + (t.label.length > 11 ? ' two' : '') + (t.on ? ' on' : '') + (t.pr && t.on ? ' pressed' : '') + (t.why ? ' dis' : '') + (t.cls ? ' ' + t.cls : ''),
        attrs: (rem ? 'data-rem="' + t.rem + '"' : link ? 'href="' + esc(t.href) + '"' : 'aria-disabled="true"') + (t.pr ? ' aria-pressed="' + (t.on ? 'true' : 'false') + '"' : t.on ? ' aria-current="page"' : '') + ' aria-label="' + esc(t.aria || t.label) + '"' + (t.why && !t.nav ? ' title="' + esc(t.label + ': ' + (t.whyLong || t.why)) + '"' : ''), o: i, fx: -22,
        inner: ic(t.icon) + '<span class="lb">' + esc(t.label) + '</span>' + (t.why ? '<span class="bwhy">' + esc(t.why) + '</span>' : '') + (t.badge && !t.why ? '<b class="badge">' + esc(t.badge) + '</b>' : '') + (t.pr && t.on && !t.why ? '<span class="onmark" aria-hidden="true">\u2713 ON</span>' : '') });
    });
    return o;
  }
  function selBarHTML(list) {   // squares are being picked: one low row along the bottom, so the beds stay in view
    var n = list.reduce(function (a, s) { return a + s.items.length; }, 0), vw = window.innerWidth, tw = Math.max(40, Math.min(58, Math.floor((vw - RW - 24) / Math.max(1, n)))), h = 50, y = window.innerHeight - h - 6, x = RW + 8, o = '';
    list.forEach(function (s, k) {
      s.items.forEach(function (t, i) {
        var rem = t.rem !== undefined && !t.why;
        o += pc({ x: x, y: y, w: tw - 2, h: h, rot: 0, seed: i + 40 + k * 9, en: t.cls === 'do' ? 'hobby' : 'l', dis: !!t.why, tag: rem ? 'button' : 'span', cls: 'tile' + (t.why ? ' dis' : ''), attrs: (rem ? 'data-rem="' + t.rem + '"' : 'aria-disabled="true"') + ' aria-label="' + esc(t.label) + '"', o: i, fx: 0,
          inner: ic(t.icon) + '<span class="lb">' + esc(t.label) + '</span>' + (t.badge && !t.why ? '<b class="badge">' + esc(t.badge) + '</b>' : '') });
        x += tw;
      });
      x += 8;
    });
    return o;
  }
  /* a minigame: a slim post with only Back and Menu, so the game keeps the width; a puzzle fight has its own Menu and no post at all */
  function renderSlim(back) {
    var H = Math.max(240, window.innerHeight), s;
    RW = back ? 44 : 0; root.classList.toggle('dk-none', !back);
    document.body.classList.toggle('rail-slim', !!back); document.body.classList.toggle('rail-none', !back);
    if (rail) rail.hidden = true;
    if (!stage) { stage = document.createElement('div'); stage.className = 'dockstage'; root.appendChild(stage); }
    stage.style.cssText = ''; stage.style.width = RW + 'px'; stage.style.height = H + 'px';
    s = back ? railSVG(RW, H, { ledge: Math.round(H / 2) - 10, lh: 19, straps: [Math.round(H * .3), Math.round(H * .7)] })
      + pc({ x: 2, y: 6, w: 39, h: 54, seed: 5, en: 'l', cls: 'act', tag: 'a', attrs: 'href="' + esc(D.play.back) + '" aria-label="Back to ' + esc(D.play.backLabel) + '"', inner: ic('back') + '<span class="lb">Back</span>' })
      + pc({ x: 2, y: H - 62, w: 39, h: 54, seed: 7, en: 'you', cls: 'menu', attrs: 'data-rail="open" aria-label="Open the menu"', inner: ic('you') + '<span class="lb">Menu</span>' }) : '';
    stage.innerHTML = pref(defs() + '<div class="dock">' + s + '</div>');
    position(stage); root.setAttribute('data-tod', tod());
    dockH('0px'); document.body.classList.remove('dock-rail'); document.body.classList.add('dock-ready');
  }
  function renderSide() {
    var key = slip || '', same = key === lastKey, st = document.body.classList;
    root.classList.remove('dk-none', 'dk-small'); st.remove('rail-none', 'dock-rail'); if (D.play) st.remove('rail-slim');
    K = 1; RW = window.innerWidth <= 760 ? 60 : 64; RH = Math.max(300, window.innerHeight);   // with the keyboard up the post keeps its shape and runs on under it
    root.classList.toggle('dk-low', RH < 352);
    if (key !== lastKey) hdPage = 0;
    if (!stage) { stage = document.createElement('div'); stage.className = 'dockstage'; root.appendChild(stage); }
    stage.style.width = RW + 'px'; stage.style.height = RH + 'px'; stage.style.transform = '';
    root.setAttribute('data-tod', tod());
    var pieces = chainS(RW, RH), boards = !slip || slip === 'status' ? '' : slip === 'sel' ? selBarHTML(stripList()) : stripList().map(boardHTML).join('');
    stage.innerHTML = pref(defs() + '<div class="dock">' + pieces + '</div><div class="dockslip' + (same ? ' still' : '') + '">' + boards + '</div>');
    position(stage);
    dockH('0px'); stripH(0); drawSheet();
    lastKey = key;
    quickPanel();
    st.add('dock-ready');
    document.dispatchEvent(new Event('gv:dockdrawn'));
  }
  var LAMP = null, SEAMS = [];
  function menuPiece(o, base, m) {
    if (!m) return '';
    var here = D.here === m.k, open = slip === m.k, b = menuBadge(m);
    base.en = m.k; base.ring = here; base.lamp = here; base.dis = selOn; base.cls = 'menu' + (here ? ' here' : '') + (open ? ' open' : '');
    base.attrs = 'data-m="' + m.k + '" aria-expanded="' + open + '" aria-haspopup="true" aria-label="' + esc(m.name) + ' menu"' + (selOn ? ' disabled' : '');   // the menus wait while squares are being picked
    if (m.href && !selOn) { base.tag = 'a'; base.attrs = 'data-m="' + m.k + '" href="' + esc(m.href) + '"' + (here ? ' aria-current="page"' : ''); }   // the Mend button is a page of its own
    base.inner = ic(m.icon || m.k) + '<span class="lb">' + esc(m.name) + '</span>' + (b ? '<b class="badge">' + esc(b) + '</b>' : '');
    return pc(base);
  }
  function petal() { return '<img class="pt" src="' + esc(D.iconBase.replace('img/nav/dock-', 'img/ico/ico-petal.png')) + '" width="14" height="14" alt="Petals">'; }
  function platePiece(base) {
    var p = D.plate, open = slip === 'status';
    base.plate = true; base.cls = 'plate' + (open ? ' open' : '');
    base.attrs = 'id="dockplate" aria-label="Status, tap for more" aria-expanded="' + open + '"';
    base.after = '<span class="pip" aria-hidden="true">▴</span>';
    var ep = p.energy[1] ? Math.round(100 * p.energy[0] / p.energy[1]) : 0, hp = p.hp, hpp = hp && hp[1] ? Math.round(100 * hp[0] / hp[1]) : 0;
    if (SIDE) {   // the rail: energy over its bar, the clock, the petals; a red dot while messages wait
      base.cls += ' sd'; base.after = '';
      var un = unseen(), c0 = +String(p.coins).replace(/[^\d]/g, '') || 0, c1 = c0 >= 100000 ? Math.round(c0 / 1000) + 'k' : c0 >= 10000 ? (Math.round(c0 / 100) / 10) + 'k' : num(c0);
      base.attrs = 'id="dockplate" aria-label="Status: ' + p.energy[0] + ' of ' + p.energy[1] + ' energy' + (p.time ? ', ' + esc(p.time) : '') + ', ' + num(c0) + ' Petals' + (un ? ', ' + un + ' new messages' : '') + '" aria-haspopup="dialog" aria-expanded="' + open + '"';
      base.inner = '<span class="sr"><b>\u26a1' + p.energy[0] + (p.energy[0] < 10 && p.energy[1] < 100 && RW > 60 && !un ? '<i>/' + p.energy[1] + '</i>' : '') + '</b></span><progress max="100" value="' + ep + '"></progress>'
        + '<span class="sr">' + (p.time ? dialSVG() + '<span class="dk-tm">' + esc(p.time) + '</span>' : 'Lv ' + p.level) + '</span><span class="sr">' + petal() + '<span class="tag">' + esc(c1) + '</span></span>' + (un ? '<b class="badge">' + Math.min(un, 99) + '</b>' : '');
      return pc(base);
    }
    if (PORT) {   // portrait: a narrow plate, energy (no maximum once it is 100 or more) and health over their bars, the clock and the petals under them
      base.cls += ' pt';
      var cn = +String(p.coins).replace(/[^\d]/g, '') || 0, cs = cn >= 100000 ? Math.round(cn / 1000) + 'k' : cn >= 10000 ? (Math.round(cn / 100) / 10) + 'k' : String(p.coins);
      base.inner = '<span><b>\u26a1' + p.energy[0] + (p.energy[1] < 100 && base.w >= 118 ? '/' + p.energy[1] : '') + '</b><progress max="100" value="' + ep + '"></progress></span>'
        + (hp ? '<span><b>\u2764\ufe0f' + hp[0] + '</b><progress class="hp" max="100" value="' + hpp + '"></progress></span>' : '<span><b>\ud83c\udf31 ' + p.level + '</b><progress class="xp" max="100" value="' + p.xp + '"></progress></span>')
        + '<span>' + (p.time ? (base.w >= 118 ? dialSVG() : '') + '<span class="dk-tm">' + esc(p.time) + '</span>' : '') + '</span><span>' + petal() + '<span class="tag">' + esc(cs) + '</span></span>';
      return pc(base);
    }
    if (K < 1) {   // 2.9.3: the wide plate: energy over health, level over the clock, the petals big on the right
      base.cls += ' wide';
      var tm = p.time ? dialSVG() + '<span class="dk-tm">' + esc(p.time) + '</span>' : '', dy = '<span class="dayp">Day ' + (p.dayno || ((+p.day || 0) + 1)) + '</span>';
      var bE = '<progress max="100" value="' + ep + '"></progress>', bH = hp ? '<progress class="hp" max="100" value="' + hpp + '"></progress>' : '', bX = '<progress class="xp" max="100" value="' + p.xp + '"></progress>';
      // one row of three gauges (a number over a thin bar), then the clock, the day and the petals centred under them
      base.inner = '<span class="g"><b>\u26a1 ' + p.energy[0] + '/' + p.energy[1] + '</b>' + bE + '</span>' + (hp ? '<span class="g"><b>\u2764\ufe0f ' + hp[0] + '/' + hp[1] + '</b>' + bH + '</span>' : '<span class="g"></span>')
        + '<span class="g"><b>\ud83c\udf31 Lv ' + p.level + '</b>' + bX + '</span><span class="r2">' + tm + dy + petal() + '<span class="tag">' + p.coins + '</span></span>';
      return pc(base);
    }
    base.inner = '<span>\u26a1<progress max="100" value="' + ep + '"></progress><b class="bn">' + p.energy[0] + '/' + p.energy[1] + '</b></span>'
      + '<span>\ud83c\udf31 <b>' + p.level + '</b><progress class="xp" max="100" value="' + p.xp + '"></progress></span>'
      + (hp ? '<span>\u2764\ufe0f<progress class="hp" max="100" value="' + hpp + '"></progress><b class="bn">' + hp[0] + '/' + hp[1] + '</b></span>' : '<span></span>')
      + '<span>' + (p.time ? dialSVG() + '<span class="dk-tm">' + esc(p.time) + '</span> <span class="tag">' + 'd' + (p.dayno || ((+p.day || 0) + 1)) + '</span> ' : '') + petal() + ' <span class="tag">' + p.coins + '</span></span>';
    return pc(base);
  }
  function actPiece(side, a, base) {
    if (!a) { base.cls = 'act empty'; base.dis = true; base.attrs = 'disabled aria-label="No action"'; base.inner = '<span class="ic">·</span>'; return pc(base); }
    var open = slip === 'act' + side, label = !SIDE && a.label.length > 10 ? a.label.slice(0, 9) + '…' : a.label, link = !a.menu.length && a.href && a.rem === undefined;
    base.cls = 'act' + (SIDE && a.label.length > 8 ? ' two' : '') + (side === 'R' && !a.why && !a.info ? ' go' : '') + (a.info ? ' info' : '') + (a.chip && !a.why ? ' soft' : '') + (a.qk === 'confirm' ? ' open' : '') + (open ? ' open' : '');
    base.tag = link && !a.why ? 'a' : 'button';
    base.dis = !!(a.why || a.info || (a.chip && !a.why && a.qk !== 'confirm')); base.en = side === 'R' ? 'r' : 'l';   // v2.8.55: helper = cream enamel, main verb = gold; greyed = a bare recess
    base.attrs = 'data-act="' + side + '" aria-label="' + esc(a.label) + '"' + (link && !a.why ? ' href="' + esc(a.href) + '"' : '') + (a.rem !== undefined && !a.why ? ' data-rem="' + a.rem + '"' : '') + (a.qk ? ' data-quick="' + a.qk + '"' : '') + (a.menu.length ? ' aria-haspopup="true" aria-expanded="' + open + '"' : '') + (a.why ? ' disabled' : '') + (a.info ? ' aria-disabled="true"' : '');
    base.inner = ic(a.icon) + '<span class="lb">' + esc(label) + '</span>' + (a.badge && !a.why ? '<b class="badge">' + esc(a.badge) + '</b>' : '') + ((a.why || a.chip) ? '<span class="chip">' + esc(a.why || a.chip) + '</span>' : '');
    base.after = (a.menu.length ? '<span class="pip" aria-hidden="true">' + (SIDE ? '▸' : '▴') + '</span>' : '') + (a.qx ? '<span class="qx" role="button" data-qx="' + a.qx + '" aria-label="' + (a.qx === 'cancel' ? 'Cancel' : 'Clear the Quick button') + '">✕</span>' : '');
    return pc(base);
  }

  /* ---- strips and the popover ---- */
  /* 2.9.82: a pinned strip (dock.php "pin": the Trail on a tile walk) is open whenever no other strip is: from the page load, after a tile tap, after an in-place
     swap. Another menu replaces it while that menu is open; when it closes the pinned strip comes back. A tap on its own piece folds it for this walk
     (sessionStorage, keyed by the walk: a new walk starts open again); a second tap unfolds it. A fight sends no pin, so the Fight menu works as before. */
  var PIN_TOP = 0, pinH = 0;
  function pinKey() { return 'dkpin:' + location.pathname + ':' + ((D && D.actions && D.actions.pinKey) || ''); }
  function pinFolded() { try { return sessionStorage.getItem(pinKey()) === '1'; } catch (x) { return false; } }
  function pinFold(v) { try { if (v) sessionStorage.setItem(pinKey(), '1'); else sessionStorage.removeItem(pinKey()); } catch (x) {} }
  function pinSide() { if (SIDE || PORT && window.innerHeight < 800) return '';   /* a short upright phone: open it would lie over the way on */ var p = D && D.actions && D.actions.pin, a = p && ACT && ACT[p]; return a && a.menu && a.menu.some(function (t) { return t.why !== 'n/a'; }) && !a.why ? p : ''; }   // the side whose strip is pinned, '' when none (or when the page has none of its buttons)
  function pinOn() { return !!pinSide() && !pinFolded(); }
  function stripList() {
    var m, a;
    if (slip === 'sel') return tendOn ? tendStrips() : selStrips();
    if (slip === 'actL' || slip === 'actR') {
      a = ACT[slip === 'actL' ? 'L' : 'R'];
      return a ? [{ items: a.menu.map(function (t) { return { href: t.href, label: t.label, icon: t.icon, badge: t.badge, why: t.why, whyLong: t.whyLong, on: !!(t.pr && t.on), pr: t.pr, rem: t.rem }; }), label: a.mlabel || a.label, flat: true, side: 'C', en: 'l', pin: pinSide() === (slip === 'actL' ? 'L' : 'R'), big: !!a.big }] : [];
    }
    D.menus.forEach(function (x) { if (x.k === slip) m = x; });
    return m ? [{ items: m.tiles, label: m.name, flat: false, side: (slip === 'you' || slip === 'hobby') ? 'L' : 'R', en: m.k }] : [];
  }
  function pageItems(s, W) {   /* 2.9.89: a long strip (the Here page's Do here: every doable thing the picture has no spot for) keeps finger-sized tiles and pages: at most 7 tiles a row, the last one
     "More" (and the first "Back" after the first page), so nothing is squeezed below 44 px or runs off the screen */
    var fing = Math.ceil(46 / K), cap = PORT ? 3 * trayCols(W) : Math.max(3, Math.min(7, Math.floor((W - 16) / (fing + 8)))), all = s.items, pages, per, from;
    if (all.length <= cap) { hdPage = 0; return { items: all, fing: fing, label: s.label }; }
    per = cap - 2;   // first page: cap-1 things and More; the middle ones: Back, cap-2 things, More; the last: Back and the rest (at most cap-1)
    pages = all.length - (cap - 1) <= cap - 1 ? 2 : 2 + Math.ceil((all.length - 2 * (cap - 1)) / per);
    hdPage = Math.max(0, Math.min(pages - 1, hdPage));
    if (hdPage === 0) from = 0; else from = (cap - 1) + (hdPage - 1) * per;
    var last = hdPage === pages - 1, take = hdPage === 0 ? cap - 1 : (last ? all.length - from : per), it = all.slice(from, from + take);
    if (hdPage > 0) it.unshift({ label: 'Back', icon: '\u2039', rem: remKey({ page: -1 }), why: '', nav: true, aria: 'Back: page ' + hdPage + ' of ' + pages });
    if (!last) it.push({ label: 'More', icon: '\u203a', rem: remKey({ page: 1 }), why: '', badge: String(all.length - from - take), nav: true, aria: 'More: page ' + (hdPage + 2) + ' of ' + pages });
    return { items: it, fing: fing, label: s.label + ' \u00b7 ' + (hdPage + 1) + '/' + pages };
  }
  function stripHTML(s, W, g) {
    if (s.big) { var pg = pageItems(s, W); s = { items: pg.items, label: pg.label, flat: s.flat, side: s.side, en: s.en, pin: s.pin, big: true, fing: pg.fing }; }
    var n = s.items.length, th = 54, per = Math.floor((W / 2 - 16) / Math.max(1, n)), tw = s.small ? Math.max(44, Math.min(50, per)) : Math.max(44, Math.min(58, per)), o = '', prev = 0, top = 0;
    if (s.pin) { var fing = Math.ceil(46 / K); th = Math.max(th, fing); tw = Math.max(tw, Math.min(fing, Math.floor((W - 16) / Math.max(1, n)))); }   // 2.9.82: the always-open strip keeps a 44 px finger target on the 75% dock
    if (s.big) { th = Math.max(th, s.fing); tw = Math.max(s.fing, Math.min(s.fing + 14, Math.floor((W - 16) / Math.max(1, n)))); }   // 2.9.89: the paged Do here strip: 44 px tiles (pageItems keeps them on the screen)
    var startX = s.flat ? W / 2 - n * tw / 2 : (s.side === 'L' ? 8 : W - 8 - n * tw);
    s.items.forEach(function (t, i) {
      var r = i < n - 1 ? (i % 2 ? -1 : 1) : 0, l = i > 0 ? -prev : 0, ps, fromRight = s.flat || s.side !== 'R', rem = t.rem !== undefined && !t.why, link = t.href && !t.why && !rem;
      prev = r; ps = place(g, startX + tw * (i + .5), -(th / 2 + 9)); top = Math.min(top, ps.y - th / 2 - (t.on ? 4 : 0) - (t.why ? 12 : 0) - 6);
      o += pc({ x: ps.x - tw / 2, y: ps.y - th / 2 - (t.on ? 4 : 0), w: tw, h: th, rot: ps.rot, tabs: [0, r, 0, l], seed: i + 40, en: t.cls === 'do' ? 'hobby' : t.cls === 'danger' ? 'tog' : (s.en || 'l'), dis: !!t.why, ring: !!t.on, lamp: !!(t.pr && t.on), tag: rem ? 'button' : link ? 'a' : 'span', cls: 'tile' + (t.on ? ' on' : '') + (t.pr && t.on ? ' pressed' : '') + (t.why ? ' dis' : '') + (t.cls ? ' ' + t.cls : ''),
        attrs: (rem ? 'data-rem="' + t.rem + '"' : link ? 'href="' + esc(t.href) + '"' : 'aria-disabled="true"') + (t.pr ? ' aria-pressed="' + (t.on ? 'true' : 'false') + '"' : t.on ? ' aria-current="page"' : '') + ' aria-label="' + esc(t.aria || t.label) + '"' + (t.why && !t.nav ? ' title="' + esc(t.label + ': ' + (t.whyLong || t.why)) + '"' : ''), o: fromRight ? i : n - 1 - i, fx: fromRight ? 22 : -22,
        inner: ic(t.icon) + '<span class="lb">' + esc(t.label) + '</span>' + (t.badge && !t.why ? '<b class="badge">' + esc(t.badge) + '</b>' : '') + (t.why ? '<span class="chip">' + esc(t.why) + '</span>' : '') + (t.pr && t.on && !t.why ? '<span class="onmark" aria-hidden="true">\u2713 ON</span>' : '') });
    });
    var f = place(g, startX + tw / 2, -(th / 2 + 9)), up = s.items.some(function (t) { return t.why; }) ? 14 : 0;   // the name sits above the "why" tags
    if (s.pin) PIN_TOP = Math.min(top, Math.round(f.y - th / 2 - 26 - up));   // 2.9.82: how far the pinned strip reaches above the dock (dock units), for --dock-strip-h
    return o + '<div class="gname" data-pl="' + startX + ',' + Math.round(f.y - th / 2 - 26 - up) + '">' + esc(s.label) + '</div>';
  }
  /* portrait: a strip is a tray of tile pieces above the dock, rows of 3 (narrow phones) or 4; two strips (select mode) stack, the first on top */
  function trayCols(W) { return W < 380 ? 3 : 4; }
  function trayHTML(s, W, bottom) {
    var pinS = s.pin;
    if (s.big) { var pg = pageItems(s, W); s = { items: pg.items, label: pg.label, flat: s.flat, en: s.en, pin: s.pin }; }
    var n = s.items.length, cols = trayCols(W), gap = 6, tw = Math.floor((W - 32 - (cols - 1) * gap) / cols), th = 56, rows = Math.max(1, Math.ceil(n / cols)), why = s.items.some(function (t) { return t.why; }) ? 12 : 0;
    var hgt = 20 + rows * th + (rows - 1) * (12 + why) + why + 10, top = bottom - hgt, o = '<div class="tray" data-pl="8,' + top + ',' + (W - 16) + ',' + hgt + '"></div>';
    s.items.forEach(function (t, i) {
      var c = i % cols, r = (i / cols) | 0, last = c === cols - 1 || i === n - 1, rem = t.rem !== undefined && !t.why, link = t.href && !t.why && !rem;
      o += pc({ x: 16 + c * (tw + gap), y: top + 20 + why + r * (th + 12 + why) - (t.on ? 3 : 0), w: tw, h: th, rot: 0, tabs: [0, last ? 0 : (c % 2 ? -1 : 1), 0, c ? (c % 2 ? -1 : 1) : 0], seed: i + 40, en: t.cls === 'do' ? 'hobby' : t.cls === 'danger' ? 'tog' : (s.en || 'l'), dis: !!t.why, ring: !!t.on, lamp: !!(t.pr && t.on), tag: rem ? 'button' : link ? 'a' : 'span', cls: 'tile' + (t.on ? ' on' : '') + (t.pr && t.on ? ' pressed' : '') + (t.why ? ' dis' : '') + (t.cls ? ' ' + t.cls : ''),
        attrs: (rem ? 'data-rem="' + t.rem + '"' : link ? 'href="' + esc(t.href) + '"' : 'aria-disabled="true"') + (t.pr ? ' aria-pressed="' + (t.on ? 'true' : 'false') + '"' : t.on ? ' aria-current="page"' : '') + ' aria-label="' + esc(t.aria || t.label) + '"' + (t.why && !t.nav ? ' title="' + esc(t.label + ': ' + (t.whyLong || t.why)) + '"' : ''), o: i, fx: 0,
        inner: ic(t.icon) + '<span class="lb">' + esc(t.label) + '</span>' + (t.badge && !t.why ? '<b class="badge">' + esc(t.badge) + '</b>' : '') + (t.why ? '<span class="chip">' + esc(t.why) + '</span>' : '') + (t.pr && t.on && !t.why ? '<span class="onmark" aria-hidden="true">\u2713 ON</span>' : '') });
    });
    if (pinS) PIN_TOP = Math.min(PIN_TOP, top - 12);
    return { html: o + '<div class="gname" data-pl="14,' + (top - 11) + '">' + esc(s.label) + '</div>', top: top };
  }
  function slipHTML(W, g) {
    if (!slip) return '';
    if (slip === 'status') return '';   // 2.9.6: the popover is its own fixed box (drawSheet)
    if (PORT) {
      var bottom = -6, out = [];
      stripList().slice().reverse().forEach(function (s) { var t = trayHTML(s, W, bottom); out.unshift(t.html); bottom = t.top - 18; });
      return out.join('');
    }
    return stripList().map(function (s) { return stripHTML(s, W, g); }).join('');
  }

  /* ---- 2.9.6: the status popover (claude/proposal-dock-tabs.md). A fixed box in real CSS px above the dock (not inside the scaled stage), tabs Creature (in a
     fight), Now, Pots/boosts/tasks and More, a close X. Data: D.now (includes/dock.php dock_now()), D.rail (dock_rail()), D.more, D.foe, and D.wren (asked for when
     the popover opens: dockstate.php?pop=1). A row with nothing to show is not drawn. ---- */
  var sheet = null, sheetKey = '', sheetTab = '', wrenBusy = false;
  function num(n) { return (+n || 0).toLocaleString('en-US'); }
  function clk(s) { s = Math.max(0, Math.round(+s || 0)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }
  function hm(s) { s = Math.max(0, Math.round(+s || 0)); if (s >= 86400) { var d = Math.floor(s / 86400), h0 = Math.floor((s % 86400) / 3600); return d + 'd' + (h0 ? ' ' + h0 + 'h' : ''); } if (s >= 3600) { var m0 = Math.floor((s % 3600) / 60); return Math.floor(s / 3600) + 'h' + (m0 ? ' ' + ('0' + m0).slice(-2) + 'm' : ''); } return s >= 60 ? Math.floor(s / 60) + 'm' : Math.max(1, s) + 's'; }
  function pct(a, b) { return b > 0 ? Math.max(0, Math.min(100, Math.round(100 * a / b))) : 0; }
  function bar(v, cls) { return '<progress' + (cls ? ' class="dk-' + cls + '"' : '') + ' max="100" value="' + v + '"></progress>'; }
  function card(title, val, mid, sub) {
    return '<div class="dk-card"><div class="dk-ct"><span>' + title + '</span><span>' + (val || '') + '</span></div>' + (mid || '') + (sub ? '<small>' + sub + '</small>' : '') + '</div>';
  }
  /* a row: o = { icon, title, sub (html), v (html), href, tab (opens a popover tab), hot, cls } */
  function srow(o) {
    var go = !!(o.href || o.tab), tag = o.href ? 'a' : o.tab ? 'button' : 'div', cls = 'dk-srow' + (go ? ' dk-go' : '') + (o.hot ? ' dk-hot' : '');
    var at = o.href ? ' href="' + esc(o.href) + '"' : o.tab ? ' type="button" data-poptab="' + esc(o.tab) + '"' : '';
    return '<' + tag + ' class="' + cls + '"' + at + ' title="' + esc(o.title) + '"' + (go ? ' aria-label="' + esc(o.title + (o.subTxt ? ', ' + o.subTxt : '')) + '"' : '') + '><span class="dk-ri" aria-hidden="true">' + esc(o.icon || '') + '</span>'
      + '<span class="dk-rm"><span class="dk-rt">' + esc(o.title) + '</span>' + (o.mid || '') + (o.sub ? '<small>' + o.sub + '</small>' : '') + '</span>' + (o.v ? '<span class="dk-rv' + (o.soon ? ' dk-soon' : '') + '">' + o.v + '</span>' : '') + '</' + tag + '>';
  }
  function hereRow(r) {
    var sub = (r.pill ? '<span class="dk-pill dk-' + esc(r.tone || '') + '">' + esc(r.pill) + '</span>' : '') + esc(r.sub || '');
    return srow({ icon: r.icon, title: r.title, sub: sub, subTxt: (r.pill ? r.pill + ' ' : '') + (r.sub || ''), href: r.href, hot: r.hot });
  }
  function nowTab() {
    var N = D.now || {}, y = N.you || {}, t = N.today || {}, h = '', e = y.energy, line = '';
    if (e) {
      if (e.clock) line = e.tired ? 'Tired. Time for bed' : 'Sleep refills it' + (e.next !== undefined ? ' · +1 in ' + clk(e.next) : '');
      else if (e.full !== undefined) line = '+' + (e.amt || 1) + ' every ' + hm(e.per) + ' · full in ' + hm(e.full);
      var et = '⚡ Energy', ev = num(e.n) + ' / ' + num(e.max);
      h += e.clock && e.tired && e.rest ? srow({ icon: '⚡', title: 'Energy ' + num(e.n) + ' / ' + num(e.max), mid: bar(pct(e.n, e.max)), sub: esc(line), subTxt: line, href: e.rest, hot: true })
        : card(et, ev, bar(pct(e.n, e.max)), line ? esc(line) : '');
    }
    if (y.hp) h += card('❤️ Health', num(y.hp[0]) + ' / ' + num(y.hp[1]), bar(pct(y.hp[0], y.hp[1]), 'h'), y.hp[0] < y.hp[1] ? 'A meal or a rest heals' : '');
    if (y.level) h += card('🌱 Level ' + y.level.n, y.level.pct + '%', bar(y.level.pct, 'x'), y.level.top ? 'Top level' : y.level.to > 0 ? num(y.level.to) + ' XP to Level ' + (y.level.n + 1) : '');
    if (y.stats) h += srow({ icon: '✨', title: y.stats.n + ' stat point' + (y.stats.n === 1 ? '' : 's'), href: y.stats.href, hot: true });
    var c1 = h ? '<div><h4>You</h4>' + h + '</div>' : '';
    h = '';
    if (t.clock) h += card('🕕 ' + esc(t.clock.time), '<span class="dk-pill">Day ' + t.clock.dayno + '</span>', '', esc((t.clock.part ? t.clock.part + ' · ' : '') + (t.clock.tired ? 'bedtime' : 'tired at ' + t.clock.tiredAt)));
    if (SIDE && D.sleep) h += '<div class="dk-beds">' + D.sleep.opts.map(function (o, i) { return '<button type="button" class="dk-bed' + (o[1] !== 'Nap' ? ' dk-main' : '') + (/^wet:/.test(o[0]) ? ' dk-wet' : '') + '" data-bed="' + i + '" aria-label="' + esc(o[4] + ', ' + o[2]) + '"><img src="' + esc(D.iconBase + (o[1] === 'Nap' ? 'nap' : 'sleep') + '.png') + '" alt=""><span>' + esc(o[1]) + '<small>' + esc(o[2]) + '</small></span></button>'; }).join('') + '</div>' + (D.sleep.opts[0][3] ? '<small class="dk-bednote">' + esc(D.sleep.opts[0][3]) + '</small>' : '');   // two taps from anywhere
    if (t.season) { var sn = t.season.name + ' ' + t.season.day + ' of ' + t.season.len, ss = t.season.wicon + ' ' + t.season.weather + ' \u00b7 ' + t.season.tomorrow + ' tomorrow', sv = t.season.wicon + ' ' + t.season.weather + ' \u2192 ' + t.season.tomorrow; h += srow({ icon: t.season.icon, title: sn, sub: esc(sv), subTxt: ss, href: t.season.href }); }
    if (t.petals !== undefined) h += card(petal() + ' Petals', num(t.petals));
    if (t.boosts) { var bt = t.boosts.n + ' boost' + (t.boosts.n === 1 ? '' : 's'), bs = t.boosts.name + ' ends in ' + hm(t.boosts.left); h += srow({ icon: '✨', title: t.boosts.name, v: esc(hm(t.boosts.left)), soon: true, sub: esc(bt), subTxt: bt + ', ' + bs, tab: 'rail' }); }
    var c2 = h ? '<div><h4>Today</h4>' + h + '</div>' : '';
    var rows = (N.here || []).slice(); if (D.wren) rows.push(D.wren);
    var c3 = rows.length ? '<div><h4>Here and next</h4>' + rows.map(hereRow).join('') + '</div>' : '';
    var n = (c1 ? 1 : 0) + (c2 ? 1 : 0) + (c3 ? 1 : 0);
    return '<div class="dk-cols dk-c' + n + (n === 3 ? ' dk-now' : '') + '">' + c1 + c2 + c3 + '</div>';
  }
  var PERIOD = { daily: '☀️', weekly: '📅', monthly: '🌕' };
  function railTab() {
    var R = D.rail || {}, cook = R.cook || [], fx = R.fx || [], jobs = R.jobs || [], cols = [];
    if (cook.length) cols.push('<div><h4><span>🍳 Pots and jars</span>' + (R.kitchen ? '<a href="' + esc(R.kitchen) + '">Kitchen ›</a>' : '') + '</h4>' + cook.map(function (p) {
      var ic = p.k === 'jar' ? '🫙' : '🍲';
      if (p.ready) return srow({ icon: ic, title: p.name, sub: 'Ready · collect', subTxt: 'Ready, collect', href: p.href, hot: true });
      if (p.pal) return srow({ icon: '🧩', title: p.name, sub: esc(p.pal + ' is tending') });
      return srow({ icon: ic, title: p.name, mid: bar(pct(p.total - p.left, p.total)), v: esc(hm(p.left)) });
    }).join('') + '</div>');
    if (fx.length) cols.push('<div><h4><span>✨ Boosts</span></h4>' + fx.map(function (f) {
      return srow({ icon: f.icon, title: f.name, sub: esc(f.what), v: f.left === null || f.left === undefined ? '' : esc(hm(f.left)), soon: f.left !== null && f.left !== undefined && f.left < 600 });
    }).join('') + '</div>');
    if (jobs.length) cols.push('<div><h4><span>📋 Tasks</span>' + (R.tasksUrl ? '<a href="' + esc(R.tasksUrl) + '">All tasks ›</a>' : '') + '</h4>' + jobs.map(function (j) {
      if (j.ready) return srow({ icon: '✋', title: j.title, sub: 'Done · hand in' + (j.reward > 0 ? ' · ' + petal() + ' ' + num(j.reward) : ''), subTxt: 'Done, hand in', href: j.href, hot: true });
      return srow({ icon: PERIOD[j.period] || '📋', title: j.title, mid: bar(pct(j.d, j.m), 'g'), v: j.d + '/' + j.m, href: j.href });
    }).join('') + '</div>');
    if (!cols.length) return '<p class="dk-smute">Nothing cooking, no boosts, no tasks.<br>' + (R.kitchen ? '<a href="' + esc(R.kitchen) + '">Kitchen ›</a>' : '') + (R.tasksUrl ? '<a href="' + esc(R.tasksUrl) + '">Tasks ›</a>' : '') + '</p>';
    return '<div class="dk-cols dk-c' + cols.length + '">' + cols.join('') + '</div>';
  }
  function msgsTab() {
    var src = document.querySelector('.msglog.top .mllist'), h = '';
    if (recent.length) h += recent.map(function (r) { return '<li>' + esc(r.t) + '<span class="mlwhen">just now</span></li>'; }).join('');
    return h || msgLi().length ? '<div class="dk-msgs">' + (h ? '<ul class="mllist">' + h + '</ul>' : '') + (msgLi().length ? src.outerHTML : '') + '</div>' : '<p class="dk-smute">No messages yet.</p>';
  }
  function moreTab() {
    var game = (D.more || []).filter(function (r) { return !r[2]; }), staff = (D.more || []).filter(function (r) { return r[2]; }), cols = [];
    function btn(r) { return '<a class="dk-sbtn" href="' + esc(r[1]) + '">' + esc(r[0]) + '</a>'; }
    cols.push('<div><h4>The game</h4>' + game.map(btn).join('') + '</div>');
    if (staff.length) cols.push('<div><h4>Staff</h4>' + staff.map(btn).join('') + '</div>');
    cols.push('<div class="dk-sdev"><h4>This device</h4><!--dkTHEME-->' + (D.logoutForm ? '<div class="dk-out"><!--dkLOGOUT--></div>' : '') + '</div>');
    return '<div class="dk-cols dk-c' + cols.length + '">' + cols.join('') + '</div>';
  }
  function foeTab() {
    var f = D.foe, pic = f.img ? '<div class="dk-foepic"><img src="' + esc(f.img) + '" alt="' + esc(f.name) + '"></div>' : '', you = '';
    if (f.you) you = card('💚 You', num(f.you[0]) + ' / ' + num(f.you[1]), bar(pct(f.you[0], f.you[1]), 'x'), f.energy !== undefined ? '⚡ ' + num(f.energy) + ' energy' : '');
    else if (f.energy !== undefined) you = card('⚡ Energy', num(f.energy));
    return '<div class="dk-foe' + (pic ? '' : ' dk-nopic') + '">' + pic
      + '<div><h4><span>' + esc(f.name) + '</span></h4>' + card('❤️ Creature', num(f.hp) + ' / ' + num(f.max), bar(pct(f.hp, f.max), 'h'), 'Level ' + f.level + (f.size ? ' · ' + esc(f.size.charAt(0).toUpperCase() + f.size.slice(1)) : '')) + you + '</div>'
      + '<div><h4>About</h4>' + (f.text ? '<p>' + esc(f.text) + '</p>' : '') + (f.book ? srow({ icon: '📖', title: 'Almanac page', href: f.book }) : '') + '</div></div>';
  }
  function sheetTabs() {
    var t = SIDE ? [['now', 'Now'], ['rail', 'On the go'], ['msgs', 'What happened'], ['more', 'Settings']] : [['now', 'Now'], ['rail', 'Pots, boosts, tasks'], ['more', 'More']];   // the rail has no bell: the list lives here
    if (D.foe) t.unshift(['foe', 'Creature']);
    return t;
  }
  function sheetHTML() {
    var tabs = sheetTabs(), cnt = D.rail && D.rail.count > 0 ? D.rail.count : 0, body;
    if (!tabs.some(function (t) { return t[0] === popTab; })) popTab = 'now';
    body = popTab === 'foe' ? foeTab() : popTab === 'rail' ? railTab() : popTab === 'more' ? moreTab() : popTab === 'msgs' ? msgsTab() : nowTab();
    return '<div class="dk-stabs" role="tablist" aria-label="Status">' + tabs.map(function (t) {
      var on = popTab === t[0], n = t[0] === 'rail' && cnt ? cnt : t[0] === 'msgs' ? unseen() : 0;
      return '<button type="button" class="dk-stab" role="tab" id="dkst-' + t[0] + '" aria-controls="dkspanel" aria-selected="' + on + '" tabindex="' + (on ? 0 : -1) + '" data-poptab="' + t[0] + '"' + (n ? ' aria-label="' + esc(t[1]) + ', ' + n + (t[0] === 'msgs' ? ' new"' : ' ready"') : '') + '>' + esc(t[1]) + (n ? '<b class="dk-n" aria-hidden="true">' + n + '</b>' : '') + '</button>';
    }).join('') + '<button type="button" class="dk-stab dk-sx" data-popx aria-label="Close">✕</button></div>'
      + '<div class="dk-sbody" role="tabpanel" id="dkspanel" aria-labelledby="dkst-' + popTab + '" tabindex="0">' + body + '</div>';
  }
  function sheetEl() {
    if (!sheet) { sheet = document.createElement('div'); sheet.className = 'dk-sheet'; sheet.id = 'dockpop'; sheet.setAttribute('role', 'dialog'); sheet.setAttribute('aria-label', 'Status'); sheet.hidden = true; root.appendChild(sheet); }
    return sheet;
  }
  function hideSheet() {
    if (!sheet || sheet.hidden) return;
    var had = sheet.contains(document.activeElement);
    sheet.hidden = true; sheet.innerHTML = ''; sheetKey = '';
    if (had) { var pl = document.getElementById('dockplate'); if (pl) try { pl.focus(); } catch (x) {} }
  }
  function drawSheet() {
    if (slip !== 'status') { hideSheet(); return; }
    var s = sheetEl(), html = sheetHTML(), was = !s.hidden;
    if (was && html === sheetKey) return;   // nothing changed: keep the scroll and the focus
    var b0 = s.querySelector('.dk-sbody'), top = b0 && sheetTab === popTab ? b0.scrollTop : 0, ft = s.contains(document.activeElement) && document.activeElement.getAttribute('data-poptab');
    s.innerHTML = html.replace('<!--dkTHEME-->', D.themeForm || '').replace('<!--dkLOGOUT-->', D.logoutForm || '');
    sheetKey = html; sheetTab = popTab;
    s.hidden = false; s.classList.toggle('dk-rise', !was);
    var b1 = s.querySelector('.dk-sbody'); if (b1 && top) b1.scrollTop = top;
    if (!was || ft) { var tb = s.querySelector('.dk-stab[aria-selected="true"]'); if (tb) try { tb.focus({ preventScroll: true }); } catch (x) {} }   // open: the selected tab; a tab change keeps the focus on the tab row
    if (!was) askWren();
  }
  function askWren() {   // the Now tab's last row (Wren's next step, or the First Week card): asked for each time the popover opens; a failure leaves the tab as it is
    if (wrenBusy || !D.stateUrl || !window.fetch) return;
    wrenBusy = true;
    fetch(D.stateUrl + (D.stateUrl.indexOf('?') < 0 ? '?' : '&') + 'pop=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
      wrenBusy = false; if (!j || !D) return;
      takeState(j); if (slip === 'status') render();
    }).catch(function () { wrenBusy = false; });
  }
  function takeState(j) {
    if (j.plate) D.plate = j.plate; if (j.tod) D.tod = j.tod; if (j.now) D.now = j.now; if (j.rail) D.rail = j.rail;
    if (j.hasOwnProperty('wren')) D.wren = j.wren;
  }

  /* ---- render ---- */
  var lastDockH = '';
  function dockH(v) {   // the page clears the dock; screens that fit themselves to the window (the puzzle fight) are told when it changes
    document.body.style.setProperty('--dock-h', v);
    if (v !== lastDockH) { lastDockH = v; setTimeout(function () { try { window.dispatchEvent(new Event('resize')); } catch (e) {} }, 60); }
  }
  /* play mode: a thin rail (back, the game's name, energy and time, and a button that opens the full dock) */
  /* full screen: the browser's address bar hides and shows as the page changes and resizes a fight screen (the End turn flash); full screen keeps it away. It needs a tap, so the first tap on a fight enters it, and the rail has a button to leave or enter it. */
  function fsEl() { return document.documentElement; }
  function fsOk() { var el = fsEl(); return !!(el.requestFullscreen || el.webkitRequestFullscreen) && !!(window.matchMedia && matchMedia('(pointer: coarse)').matches); }   // v2.8.42: phones and tablets only (a desktop browser is never taken into full screen)
  function isFs() { return !!(document.fullscreenElement || document.webkitFullscreenElement); }
  function fsEnter() { var el = fsEl(); try { var r = el.requestFullscreen ? el.requestFullscreen({ navigationUI: 'hide' }) : el.webkitRequestFullscreen(); if (r && r.catch) r.catch(function () {}); } catch (x) {} }
  function fsLeave() { try { var r = document.exitFullscreen ? document.exitFullscreen() : document.webkitExitFullscreen(); if (r && r.catch) r.catch(function () {}); } catch (x) {} }
  var fsAuto = true;   // the first tap on a fight enters full screen once; leaving it by hand stops that for the rest of the page
  function inFight() { return !!document.querySelector('#pfight.pf-v1, #pfv-pre'); }
  document.addEventListener('pointerup', function (e) {
    if ((D && D.side) || !fsAuto || isFs() || !fsOk() || !inFight() || !mq.matches) return;
    if (e.target.closest && e.target.closest('#dockroot')) return;
    fsEnter();
  }, true);
  var fsSelf = false;
  document.addEventListener('fullscreenchange', function () { if (!isFs()) { if (!fsSelf) fsAuto = false; fsSelf = false; } if (D && D.play) render(); });   // left by the browser's own gesture: do not pull the player back in
  document.addEventListener('gv:swapped', function () { if (isFs() && !inFight()) { fsSelf = true; fsLeave(); } });
  var rail = null, playOpen = false;
  function renderRail() {
    var p = D.plate, e = p.energy || [0, 1];
    if (stage) stage.innerHTML = '';
    if (!rail) { rail = document.createElement('div'); rail.className = 'dk-rail'; rail.id = 'dockrail'; root.appendChild(rail); }
    rail.hidden = false;
    rail.innerHTML = (D.play.back ? '<a class="dk-rb" href="' + esc(D.play.back) + '">\u21a9 ' + esc(D.play.backLabel) + '</a>' : '<span class="dk-rb"></span>') + '<b class="dk-rn">' + esc(D.play.name) + '</b>'
      + '<span class="dk-rs">\u26a1 ' + e[0] + '/' + e[1] + (p.time ? ' \u00b7 ' + esc(String(p.time)) : '') + '</span>' + (fsOk() ? '<button type="button" class="dk-rb dk-fs" data-rail="fs" aria-label="Full screen">' + (isFs() ? '\u2715' : '\u26f6') + '</button>' : '') + '<button type="button" class="dk-rb" data-rail="open" aria-label="Open the menu">\u2630 Menu</button>';
    dockH('34px'); document.body.classList.add('dock-rail');
    document.body.classList.add('dock-ready');
  }
  function render() {
    SIDE = sideOn(); root.classList.toggle('dk-side', SIDE);
    PORT = !mq.matches && mqP.matches && !noPort(); DH = PORT ? DH_P : DH_L;
    root.classList.toggle('dk-port', PORT);
    root.hidden = !dockOn();   // 3.0.03: markup of a player with the portrait dock off carries hidden; turned to landscape it is shown (and hidden again in portrait)
    if (!D || !dockOn()) { if (stage) stage.innerHTML = ''; hideSheet(); stripH(0); document.body.classList.remove('dock-ready'); return; }
    if (SIDE && D.play && !playOpen) { hideSheet(); stripH(0); renderSlim(D.play.back); return; }
    if (D.play && !playOpen) { hideSheet(); stripH(0); renderRail(); return; }
    PIN_TOP = 0;
    if (rail) rail.hidden = true;
    document.body.classList.remove('dock-rail');
    var VW = root.clientWidth || window.innerWidth, W, g, old = stage && stage.querySelector('.dockslip'), oldN = old ? old.querySelectorAll('.dk-pc').length : 0;
    if (old && old.parentNode) old.parentNode.removeChild(old);   // kept as an element (not as markup): inline style attributes cannot be re-parsed under the CSP
    REM = [];
    if (tendOn && !q1('.tendform')) { tendOn = false; tSel = {}; }
    selOn = !!(D.actions.watch && ((gSelOn() && !tool) || tendOn));
    tPaint();
    if (selOn) { if (slip !== 'status') slip = 'sel'; } else if (slip === 'sel') slip = null;   // select mode shows its two strips by itself
    ACT = { L: finalAct(D.actions.L), R: finalAct(D.actions.R) };
    if (SIDE) {   // a tablet with nothing behind it is not hung up at all
      ['L', 'R'].forEach(function (q) { if (ACT[q] && !ACT[q].info && /^(nothing|none|n\/a|on shift|Beds|set in|not a)/.test(ACT[q].why || '')) ACT[q] = null; });
      renderSide(); return;
    }
    var pinned = pinOn() && !selOn && !qMode;
    if (pinned && !slip) slip = 'act' + pinSide();   // 2.9.82: the pinned strip is open whenever nothing else is
    var key = slip || '';
    if (key !== lastKey) hdPage = 0;   // 2.9.89: a Do here strip opens on its first page
    K = PORT ? 1 : scaleFor(VW, window.innerHeight); W = Math.round(VW / K); LW = W; g = geom(W);
    root.classList.toggle('dk-small', K < 1);   // 2.8.74: the 75% dock bumps its label size so the text still renders near 10px (dock.css)
    if (!stage) { stage = document.createElement('div'); stage.className = 'dockstage'; root.appendChild(stage); }
    stage.style.height = DH + 'px'; stage.style.width = W + 'px'; stage.style.transform = K !== 1 ? 'scale(' + K + ')' : '';   // origin is the bottom left (dock.css)
    dockH(Math.round(DH * K) + 'px');   // the page clears the scaled dock
    var same = key === lastKey;
    root.setAttribute('data-tod', tod());   // v2.8.55: the clock lights the arch (dock.css); a page swap or a plate refresh brings a new D.tod
    var pieces = chain(W, g);   // sets LAMP (the x of the current menu) and SEAMS
    stage.innerHTML = pref(defs() + '<div class="dock">' + bandSVG(W, g, LAMP) + pieces + overSVG(W, g, SEAMS, LAMP) + '</div><div class="dockslip' + (same ? ' still' : '') + '">' + slipHTML(W, g) + '</div>');
    position(stage);
    if (pinned && slip === 'act' + pinSide()) pinH = Math.max(0, Math.round(-PIN_TOP * K));   // another menu over it: keep the room it had
    stripH(pinned ? pinH : 0);
    drawSheet();
    if (!same && old && oldN && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {   // the old strip comes apart (last piece first) while the new one snaps together
      old.className = 'dockslip dk-ghost'; old.style.setProperty('--n', String(oldN)); stage.appendChild(old);
      clearTimeout(ghostTimer); ghostTimer = setTimeout(function () { if (old.parentNode) old.parentNode.removeChild(old); }, 700);
    }
    lastKey = key;
    quickPanel();
    document.body.classList.add('dock-ready');
    document.dispatchEvent(new Event('gv:dockdrawn'));   // the tour points at dock pieces; they are new elements after every draw
  }
  function open(k) { slip = slip === k ? null : k; render(); }
  function stripH(px) {   // 2.9.82: the room the pinned strip takes above the dock: the Trail layout shrinks its map by it (dock.css), the page pads for it
    var v = px + 'px', was = document.body.style.getPropertyValue('--dock-strip-h');
    document.body.classList.toggle('dock-pinstrip', px > 0);
    if (was === v) return;
    document.body.style.setProperty('--dock-strip-h', v);
    if (was) setTimeout(function () { try { window.dispatchEvent(new Event('resize')); } catch (e) {} }, 60);
  }
  document.addEventListener('click', function (e) {   // the Set as Quick button (quickPanel) lives in the page's picker dialog, outside the dock
    var qs = e.target.closest ? e.target.closest('[data-qset]') : null;
    if (!qs || !D || !D.quickUrl) return;
    qMode = false; postTo(D.quickUrl, { do: 'set', item_id: qs.getAttribute('data-qset'), back: D.back }); render();
  });

  root.addEventListener('click', function (e) {
    var m = e.target.closest('[data-m]'), a = e.target.closest('button[data-act]'), p = e.target.closest('#dockplate'), pt = e.target.closest('[data-poptab]');
    if (pt) { popTab = pt.getAttribute('data-poptab'); render(); if (SIDE) msgSeen(); return; }
    var bed = e.target.closest('[data-bed]');
    if (bed && D.sleep) { bed.disabled = true; slip = null; postTo(D.sleep.url, { do: D.sleep.opts[+bed.getAttribute('data-bed')][0], day: D.sleep.day }); render(); return; }
    if (e.target.closest('[data-popx]')) { slip = null; render(); return; }
    if (e.target.closest('[data-rail="fs"]')) { if (isFs()) { fsAuto = false; fsLeave(); } else fsEnter(); return; }
    if (e.target.closest('[data-rail="open"]')) { playOpen = true; render(); return; }
    var qx = e.target.closest('[data-qx]'), qb = e.target.closest('[data-quick]'), pk;
    if (qx) { if (qx.getAttribute('data-qx') === 'cancel') { qMode = false; render(); } else postTo(D.quickUrl, { do: 'clear', back: D.back }); return; }
    if (qb && !qb.disabled) {
      var qk = qb.getAttribute('data-quick');
      if (lp) { lp = false; return; }
      if (qk === 'empty') { qMode = true; render(); }
      else if (qk === 'confirm') { pk = satchelPick(); if (pk && !pk.no) { qMode = false; postTo(D.quickUrl, { do: 'set', item_id: pk.id, back: D.back }); render(); } }
      else if (qk === 'fightsnack') {
        var nn = q1('input[name="nonce"]');   // a puzzle fight: its own page carries the fight's nonce; an old fight takes the snack by item
        if (D.foe.pf) { if (nn) postTo(D.quickUrl.replace('quick.php', 'adventure.php'), { do: 'pf_quick', nonce: nn.value }); }
        else postTo(D.quickUrl.replace('quick.php', 'adventure.php'), { do: 'snack', item: D.quick.id });
      }
      else if (qk === 'use' || qk === 'useonly') postTo(D.quickUrl, { do: 'use', back: D.back });
      return;
    }
    var rm = e.target.closest('[data-rem]');
    if (rm && !rm.disabled) { if (remoteGo(REM[parseInt(rm.getAttribute('data-rem'), 10)]) !== 'keep' && !selOn) slip = null; render(); return; }   // a piece that works a control on the page
    if (m && m.href) return;
    if (m) { open(m.getAttribute('data-m')); return; }
    if (p) { if (SIDE && slip !== 'status') popTab = unseen() && !D.foe ? 'msgs' : 'now'; open('status'); if (SIDE) msgSeen(); return; }
    if (a && !a.disabled) {
      var side = a.getAttribute('data-act'), act = ACT[side];
      if (act && act.menu.length) {
        if (side === pinSide()) {   // 2.9.82: the pinned strip's own piece folds it (for this walk) or brings it back
          if (slip === 'act' + side) { pinFold(true); slip = null; } else { pinFold(false); slip = 'act' + side; }
          render(); return;
        }
        open('act' + side); return;
      }
      if (act && !act.href && act.label === 'Back') {   // Back: one step back in the game, else home
        var ok = false; try { ok = history.length > 1 && document.referrer && new URL(document.referrer).origin === location.origin; } catch (x) { ok = false; }
        if (ok) history.back(); else location.href = D.home;
      }
    }
  });
  root.addEventListener('keydown', function (e) {   // the popover's tab row: arrow keys, Home and End move between the tabs
    var t = e.target.closest && e.target.closest('.dk-stab[role="tab"]'), tabs, i, n;
    if (!t || slip !== 'status') return;
    tabs = sheetTabs().map(function (x) { return x[0]; }); n = tabs.length; i = tabs.indexOf(popTab);
    if (e.key === 'ArrowRight') i = (i + 1) % n; else if (e.key === 'ArrowLeft') i = (i + n - 1) % n; else if (e.key === 'Home') i = 0; else if (e.key === 'End') i = n - 1; else return;
    e.preventDefault(); popTab = tabs[i]; render();
  });
  root.addEventListener('pointerdown', function (e) {   // hold the Quick piece to clear it (the x does the same; a held press never also counts as a tap)
    var b = e.target.closest('[data-quick="use"]');
    lp = false; clearTimeout(lpT);
    if (b && !e.target.closest('[data-qx]')) { b.classList.add('dk-holding'); lpT = setTimeout(function () { lp = true; b.classList.remove('dk-holding'); postTo(D.quickUrl, { do: 'clear', back: D.back }); }, 650); }
  });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) { root.addEventListener(ev, function () { clearTimeout(lpT); Array.prototype.forEach.call(root.querySelectorAll('.dk-holding'), function (x) { x.classList.remove('dk-holding'); }); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && slip && !isPinSlip()) { slip = null; render(); } });
  function isPinSlip() { var p = pinSide(); return !!p && slip === 'act' + p && pinOn(); }   // the pinned strip: Escape and a tap on the page leave it open
  document.addEventListener('click', function (e) {   /* community Select mode: a tap on a bed picks or drops it */
    var b = tendOn && e.target.closest && e.target.closest('.cbed[data-bed]'), k;
    if (!b || e.target.closest('button')) return;
    k = b.getAttribute('data-bed'); if (tSel[k]) delete tSel[k]; else tSel[k] = 1;
    e.preventDefault(); render();
  }, true);
  document.addEventListener('click', function (e) {   /* tool mode: a bed tap picks that bed alone (None first, then the page's own pick), then the armed action runs */
    var a, act;
    if (!tool || !gSelOn()) return;
    a = e.target.closest && e.target.closest('#yard a.tile'); if (!a) return;
    q1('.selbar [data-q="none"]') && q1('.selbar [data-q="none"]').click();
    setTimeout(function () { var b = q1(G_TOOL[tool]); if (b && gCount() === 1) b.click(); }, 40);
  }, true);
  document.addEventListener('click', function (e) { if (D && D.play && playOpen && !slip && e.target.isConnected && !root.contains(e.target)) { playOpen = false; render(); return; } if (slip && !isPinSlip() && e.target.isConnected && !root.contains(e.target)) { slip = null; render(); } });   // a click on a piece re-draws the dock, so its target is no longer in the page: that is a click inside

  /* v2.8.06: energy feedback. Spend: the bar glows, then drains while a "-x" ghost floats up from its edge. Gain: it fills, glows, "+x" rises. Replaces the "(-1 energy)" words in messages. */
  var lastEn = null, enAnim = null;
  var RM = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  function enStore(v, m) { try { sessionStorage.setItem('gv_en', v + '/' + m); } catch (x) {} }
  function enRead() { try { var t = (sessionStorage.getItem('gv_en') || '').split('/'); return t.length === 2 ? [+t[0], +t[1]] : null; } catch (x) { return null; } }
  function stripEnergyWords() {
    document.querySelectorAll('.flash, .notice, .box.report').forEach(function (el) {
      var w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT), n;
      while ((n = w.nextNode())) if (/\((?:\u2212|-)\d+ energy\)/.test(n.nodeValue)) n.nodeValue = n.nodeValue.replace(/\s*\((?:\u2212|-)\d+ energy\)/g, '');
    });
  }
  function enGhost(txt, up, anchor, pct) {
    var r = anchor.getBoundingClientRect(), g = document.createElement('span');
    g.className = 'dockghost' + (up ? ' up' : ''); g.setAttribute('aria-hidden', 'true'); g.textContent = txt;
    g.style.fontSize = Math.round(12 * K) + 'px';
    document.body.appendChild(g);
    var gw = g.offsetWidth, gh = g.offsetHeight, x = r.left + r.width * (pct === null ? .5 : pct / 100) - gw / 2;
    x = Math.max(r.left - 8, Math.min(r.right + 8 - gw, x));
    g.style.left = Math.round(SIDE ? r.right + 12 : x) + 'px'; g.style.top = Math.round(SIDE ? r.top + 14 : r.top - 2 - gh) + 'px';
    var done = function () { if (g.parentNode) g.parentNode.removeChild(g); };
    if (!g.animate) { setTimeout(done, 1100); return; }
    var kf = RM.matches ? [{ opacity: 1 }, { opacity: 1, offset: .8 }, { opacity: 0 }]
      : [{ opacity: 0, transform: 'translateY(3px)' }, { opacity: 1, transform: 'translateY(0)', offset: .15 }, { opacity: 1, transform: 'translateY(-14px)', offset: .6 }, { opacity: 0, transform: 'translateY(-22px)' }];
    g.animate(kf, { duration: 1100, easing: 'cubic-bezier(.2,.6,.3,1)' }).onfinish = done;
  }
  /* v2.8.43: game clock feedback, like the energy one: when an action moves the time, a small clock face ticks in over the time itself ("+10 min"), then fades away. */
  function tmTick() { var p = D && D.plate; if (!p || !p.time) return null; var m = /^(\d+):(\d+)/.exec(String(p.time)); return m ? (+p.day) * 1440 + (+m[1]) * 60 + (+m[2]) : null; }
  function tmRead() { try { var v = sessionStorage.getItem('gv_tm'); return v === null || v === '' ? null : +v; } catch (x) { return null; } }
  function tmStore(v) { try { sessionStorage.setItem('gv_tm', String(v)); } catch (x) {} }
  function tmText(d) { if (d < 60) return '+' + d + ' min'; if (d < 1440) { var h = Math.floor(d / 60), m = d % 60; return '+' + h + ' h' + (m ? ' ' + m + ' min' : ''); } var dd = Math.floor(d / 1440), r = d % 1440; return '+' + dd + ' d' + (r >= 60 ? ' ' + Math.floor(r / 60) + ' h' : ''); }
  function timeFx() {
    var cur = tmTick(); if (cur === null) return;
    var prev = tmRead(); tmStore(cur);
    if (prev === null || cur <= prev || !dockOn()) return;
    var d = cur - prev, a = root.querySelector('#dockplate .dk-tm') || root.querySelector('.dk-rs'); if (!a) return;
    var r = a.getBoundingClientRect(); if (!r.width) return;
    var g = document.createElement('span'); g.className = 'dockghost dockclock'; g.setAttribute('aria-hidden', 'true');
    var ang = Math.min(d, 720) * 6, hr = Math.min(d, 720) * .5;   // the minute hand turns 6 deg a minute, the hour hand half a degree
    g.innerHTML = '<svg viewBox="0 0 20 20" width="' + Math.round(15 * K) + '" height="' + Math.round(15 * K) + '"><circle cx="10" cy="10" r="8.5" fill="#2a1a10" stroke="#ffe9a0" stroke-width="1.6"/>'
      + '<path class="hh" d="M10 10V5.6" stroke="#ffe9a0" stroke-width="1.8" stroke-linecap="round"/><path class="mh" d="M10 10V3.4" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/><circle cx="10" cy="10" r="1.2" fill="#ffe9a0"/></svg><b>' + esc(tmText(d)) + '</b>';
    g.style.fontSize = Math.round(12 * K) + 'px';
    document.body.appendChild(g);
    var gw = g.offsetWidth, gh = g.offsetHeight;
    g.style.left = Math.round(SIDE ? r.right + 14 : r.left + r.width / 2 - gw / 2) + 'px'; g.style.top = Math.round(r.top + r.height / 2 - gh / 2) + 'px';
    var done = function () { if (g.parentNode) g.parentNode.removeChild(g); a.style.opacity = ''; };
    var mh = g.querySelector('.mh'), hh = g.querySelector('.hh');
    if (!g.animate || RM.matches) { a.style.opacity = '.25'; g.style.opacity = '1'; setTimeout(done, 1300); return; }   // reduced motion: no ticking, just show and fade
    a.style.opacity = '.2';   // the old time sits under the ghost until it fades
    var n = Math.max(3, Math.min(12, Math.ceil(d / 5)));
    if (mh && mh.animate) mh.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(' + ang + 'deg)' }], { duration: 640, delay: 160, easing: 'steps(' + n + ', end)', fill: 'both' });
    if (hh && hh.animate) hh.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(' + hr + 'deg)' }], { duration: 640, delay: 160, easing: 'steps(' + n + ', end)', fill: 'both' });
    g.animate([{ opacity: 0, transform: 'scale(.6)' }, { opacity: 1, transform: 'scale(1)', offset: .14 }, { opacity: 1, transform: 'scale(1)', offset: .72 }, { opacity: 0, transform: 'scale(1.08)' }], { duration: 1250, easing: 'ease-out' }).onfinish = done;
    a.animate([{ opacity: .2 }, { opacity: .2, offset: .72 }, { opacity: 1 }], { duration: 1250 });
  }
  /* v2.8.43: forms sent in the background (the Gather box, village scenes, the Trek, fights...) do not reload the page, so the plate would keep the old clock, energy and coins. After any same-site POST the dock asks dockstate.php for its numbers (one small JSON call, 350 ms after the answer) and redraws, with the same energy and clock effects. */
  var stTimer = 0, stBusy = false;
  function refreshPlate() {
    if (!D || !D.stateUrl || stBusy) return;
    stBusy = true;
    var su = D.stateUrl + (slip === 'status' ? (D.stateUrl.indexOf('?') < 0 ? '?' : '&') + 'pop=1' : '');
    if (document.querySelector('.sartcard')) su += (su.indexOf('?') < 0 ? '?' : '&') + 'sart=1';   // 2.9.81: the stop-state card on the page comes back too (its bars load as you work)
    fetch(su, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
      stBusy = false; if (!j || !j.plate || !D) return;
      takeState(j);
      if (j.sart && window.gvSartTake) window.gvSartTake(j.sart);
      if (j.fx && window.gvActFx) window.gvActFx(j.fx, null);   // 2.9.90: a background reply that carries an act effect (assets/actfx.js; anchor: the tile tapped)
      if (typeof j.garden === 'number') D.menus.forEach(function (m) { m.tiles.forEach(function (t) { if (t.slug === 'garden') t.badge = j.garden > 0 ? String(j.garden) : ''; }); });
      render(); energyFx(); timeFx();
    }).catch(function () { stBusy = false; });
  }
  (function () {
    var of = window.fetch; if (!of || of.__gvDock) return;
    var nf = function (input, init) {
      var p = of.apply(this, arguments);
      try {
        var m = String((init && init.method) || (input && input.method) || 'GET').toUpperCase(), u = String(typeof input === 'string' ? input : (input && input.url) || '');
        if (m === 'POST' && u.indexOf('dockstate.php') < 0 && (u.charAt(0) === '/' || u.indexOf(location.origin) === 0 || !/^[a-z]+:/i.test(u))) {
          p.then(function () { clearTimeout(stTimer); stTimer = setTimeout(refreshPlate, 350); }, function () {});
        }
      } catch (x) {}
      return p;
    };
    nf.__gvDock = true; window.fetch = nf;
  })();
  function curBar() { return root.querySelector('#dockplate progress'); }
  function energyFx() {
    if (!D || !D.plate || !D.plate.energy) return;
    var cur = D.plate.energy[0], max = D.plate.energy[1], prev = enRead();
    enStore(cur, max);
    if (!prev || prev[1] !== max || prev[0] === cur || !dockOn()) return;
    var d = cur - prev[0], up = d > 0, txt = (up ? '+' : '\u2212') + Math.abs(d) + '\u00a0\u26a1';
    if (enAnim) { cancelAnimationFrame(enAnim); enAnim = null; }
    var bar = root.querySelector('#dockplate progress');
    if (!bar) { var rs = root.querySelector('.dk-rs'); if (rs) enGhost(txt, up, rs, null); return; }
    var from = max ? 100 * prev[0] / max : 0, to = max ? 100 * cur / max : 0;
    if (RM.matches) { enGhost(txt, up, bar, to); return; }
    bar.value = from;
    if (bar.animate) bar.animate([{ filter: 'brightness(1)' }, { filter: up ? 'brightness(1.5) saturate(1.5)' : 'brightness(1.6)', offset: up ? .6 : .17 }, { filter: 'brightness(1)' }], { duration: up ? 1000 : 820 });
    var delay = up ? 0 : 220, dur = up ? 550 : 650, t0 = null;
    setTimeout(function () { if (up) setTimeout(function () { var b2 = curBar(); if (b2) enGhost(txt, true, b2, to); }, 400); else var b2 = curBar(); if (b2) enGhost(txt, false, b2, to); }, up ? 0 : delay);
    function step(t) {
      if (t0 === null) t0 = t + delay;
      var k = Math.max(0, Math.min(1, (t - t0) / dur)), e = 1 - Math.pow(1 - k, 3);
      var b3 = curBar(); if (b3) b3.value = from + (to - from) * e;
      enAnim = k < 1 ? requestAnimationFrame(step) : null;
    }
    enAnim = requestAnimationFrame(step);
  }
  document.addEventListener('gv:swapped', function () { onceLock = false; tSel = {}; if (!q1('.selbar')) tool = null; qMode = false; playOpen = false; if (!selOn) slip = null; if (readData()) { watch(); render(); energyFx(); timeFx(); } stripEnergyWords(); });   // an in-place page load: new plate numbers and actions
  var rt = 0;
  function relayout() { clearTimeout(rt); rt = setTimeout(render, 80); }
  window.addEventListener('resize', relayout);
  window.addEventListener('orientationchange', relayout);
  [mq, mqP].forEach(function (q) { if (q.addEventListener) q.addEventListener('change', render); else if (q.addListener) q.addListener(render); });

  /* the message bell: the page's own top message list (.msglog.top, hidden in this layout) opens as a scrollable popover from a bell at the far right of the dock */
  var mBtn = null, mPop = null, recent = [], noteEl = null, noteT = 0, glowT = 0;   // v2.8.68: pop-ups with the dock go to the bell: it glows and the newest shows beside it for a few seconds
  function unseen() { var n = 0, s = ''; try { s = sessionStorage.getItem('dkmsg') || ''; } catch (x) {} recent.forEach(function (r) { if (!r.seen) n++; }); return n + (msgLi().length && msgSeenKey() !== s && !n ? 1 : 0); }
  function msgSeen() { if (slip !== 'status' || popTab !== 'msgs') return; recent.forEach(function (r) { r.seen = true; }); try { sessionStorage.setItem('dkmsg', msgSeenKey()); } catch (x) {} render(); }
  var noteQ = [];
  function sideToast(texts) {   // the rail: a small wooden sign at the bottom of the page, one line of news at a time (three at most, the rest is in the sheet); taps go through it
    noteQ = noteQ.concat(texts).slice(-3);
    if (!noteT) nextSign();
  }
  function nextSign() {
    if (!SIDE) { noteQ = []; noteT = 0; return; }   // turned upright: the bell has the news
    if (!noteEl) { noteEl = document.createElement('div'); noteEl.className = 'dk-sign'; noteEl.setAttribute('role', 'status'); root.appendChild(noteEl); }
    noteEl.classList.remove('dk-in');
    if (!noteQ.length) { noteT = 0; return; }
    if (document.querySelector('.g5 .sheet:not([hidden])')) { noteT = setTimeout(nextSign, 700); return; }   // a card of the garden is open: the note waits for it
    noteEl.innerHTML = '<span>' + esc(noteQ.shift()) + '</span>';
    void noteEl.offsetWidth; noteEl.classList.add('dk-in');
    noteT = setTimeout(nextSign, noteQ.length ? 2000 : 3000);
  }
  window.gvDockNote = function (nodes) {   // returns true when it took the messages (landscape dock + desktop); the caller keeps errors and prizes as pop-ups
    if (!D || !dockOn()) return false;
    if (SIDE) {
      var tx = [].map.call(nodes, function (n) { return (n.textContent || '').replace(/\s+/g, ' ').trim(); }).filter(Boolean);
      tx.forEach(function (t) { recent.unshift({ t: t, at: Date.now(), seen: false }); }); recent = recent.slice(0, 12);
      if (tx.length) { sideToast(tx); render(); }
      return true;
    }
    if (noteEl && noteEl.tagName !== 'BUTTON') { noteEl.remove(); noteEl = null; }   // turned upright: the bell's own bubble
    if (!mBtn) msgUpdate();
    if (!mBtn) return false;
    var last = '';
    [].forEach.call(nodes, function (n) { var t = (n.textContent || '').replace(/\s+/g, ' ').trim(); if (!t) return; recent.unshift({ t: t, at: Date.now(), seen: false }); last = t; });
    if (!last) return true;
    recent = recent.slice(0, 12);
    msgUpdate();
    mBtn.classList.remove('dk-glow'); void mBtn.offsetWidth; mBtn.classList.add('dk-glow');
    clearTimeout(glowT); glowT = setTimeout(function () { mBtn.classList.remove('dk-glow'); }, 6000);
    if (!noteEl) { noteEl = document.createElement('button'); noteEl.type = 'button'; noteEl.className = 'dk-note'; noteEl.setAttribute('role', 'status'); root.appendChild(noteEl); noteEl.addEventListener('click', function () { noteEl.classList.remove('dk-in'); mBtn.click(); }); }
    noteEl.textContent = last; noteEl.classList.remove('dk-in'); void noteEl.offsetWidth; noteEl.classList.add('dk-in');
    clearTimeout(noteT); noteT = setTimeout(function () { noteT = 0; if (noteEl) noteEl.classList.remove('dk-in'); }, 5000);
    return true;
  };
  function msgLi() { return [].slice.call(document.querySelectorAll('.msglog.top .mllist li')).filter(function (l) { return !l.classList.contains('mlempty'); }); }
  function msgSeenKey() { var l = msgLi()[0]; return l ? l.textContent.trim().slice(0, 80) : ''; }
  function msgUpdate() {
    var n = msgLi().length, seen = '';
    if (!D) return;
    if (!mBtn) {
      mBtn = document.createElement('button'); mBtn.type = 'button'; mBtn.className = 'dk-msg'; mBtn.setAttribute('aria-label', 'Messages'); mBtn.setAttribute('aria-haspopup', 'dialog');
      mBtn.innerHTML = '<img src="' + esc(D.iconBase.replace('img/nav/dock-', 'img/ico/ico-bell.png')) + '" alt=""><span class="dk-msgn" hidden></span>';
      mPop = document.createElement('div'); mPop.className = 'dk-msgpop'; mPop.setAttribute('role', 'dialog'); mPop.setAttribute('aria-label', 'Messages');
      root.appendChild(mBtn); root.appendChild(mPop);
      mBtn.addEventListener('click', function (e) { e.stopPropagation(); if (mPop.classList.contains('dk-on')) { mPop.classList.remove('dk-on'); return; } msgFill(); mPop.classList.add('dk-on'); try { sessionStorage.setItem('dkmsg', msgSeenKey()); } catch (x) {} msgUpdate(); });
      document.addEventListener('click', function (e) { if (mPop.classList.contains('dk-on') && !mPop.contains(e.target) && !mBtn.contains(e.target)) mPop.classList.remove('dk-on'); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') mPop.classList.remove('dk-on'); });
      mPop.addEventListener('click', function (e) { if (e.target.closest('[data-msgx]')) mPop.classList.remove('dk-on'); });
    }
    var shown = {}; msgLi().forEach(function (l) { shown[l.textContent.replace(/\s+/g, ' ').trim()] = 1; }); recent = recent.filter(function (r) { return !shown[r.t]; });   // the page list has it now
    if (SIDE) { render(); return; }
    root.classList.toggle('dk-has', n > 0 || recent.length > 0);
    try { seen = sessionStorage.getItem('dkmsg') || ''; } catch (x) {}
    var dot = mBtn.querySelector('.dk-msgn'), fresh = n > 0 && msgSeenKey() !== seen;
    var unseen = recent.filter(function (r) { return !r.seen; }).length, cnt = (fresh ? n : 0) + unseen;
    dot.hidden = cnt < 1; dot.textContent = cnt > 0 ? String(Math.min(cnt, 99)) : '';
    if (mPop.classList.contains('dk-on')) msgFill();
  }
  function msgFill() {
    var src = document.querySelector('.msglog.top .mllist');
    mPop.innerHTML = '<header><span>Messages</span><button type="button" data-msgx aria-label="Close">\u2715</button></header>';
    if (recent.length) { var rl = document.createElement('ul'); rl.className = 'mllist'; recent.forEach(function (r) { r.seen = true; var li = document.createElement('li'); li.textContent = r.t; var w = document.createElement('span'); w.className = 'mlwhen'; w.textContent = 'just now'; li.appendChild(w); rl.appendChild(li); }); mPop.appendChild(rl); }
    if (src) { var ul = src.cloneNode(true); mPop.appendChild(ul); }
  }
  document.addEventListener('gv:swapped', function () { setTimeout(msgUpdate, 0); });
  var dockMo = window.MutationObserver ? new MutationObserver(function () { clearTimeout(msgUpdate.t); msgUpdate.t = setTimeout(msgUpdate, 150); }) : null;
  if (dockMo) { var cw = document.querySelector('.chrome2'); if (cw) dockMo.observe(cw, { subtree: true, childList: true, characterData: true }); }
  try { if (readData()) { watch(); render(); msgUpdate(); energyFx(); timeFx(); } stripEnergyWords(); } catch (err) { document.body.classList.remove('dock-ready'); if (window.console) console.warn('dock: ' + (err && err.message)); }

  /* 2.9.89: portrait, and any window where the dock is not drawn: a tap on the header's pill row (clock, energy, petals) opens the same status sheet, as a bottom
     sheet. Its opener (assets/dock-sheet.js) loads on the first tap and builds the tabs with the functions above; nothing here runs in landscape. */
  var psSrc = ((document.currentScript && document.currentScript.src) || '').replace(/dock\.js(\?|$)/, 'dock-sheet.js$1'), psLoading = false;
  window.gvDockSheet = {
    on: function () { return !!D && !dockOn(); },
    tabs: function () { return D ? sheetTabs().map(function (t) { return t[0]; }) : []; },
    html: function (tab) { var keep = popTab; popTab = tab; try { return sheetHTML().replace('<!--dkTHEME-->', D.themeForm || '').replace('<!--dkLOGOUT-->', D.logoutForm || ''); } finally { popTab = keep; } },
    take: function (j) { if (D && j) takeState(j); },
    url: function () { return D && D.stateUrl ? D.stateUrl + (D.stateUrl.indexOf('?') < 0 ? '?' : '&') + 'pop=1' : ''; }
  };
  function psPill(t) { return t && t.closest ? t.closest('.userbar .hdr-pill') : null; }
  function psOpen(pill) {
    if (window.gvPSheet) { window.gvPSheet.open(pill); return; }
    window.gvPSheetWant = pill;
    if (psLoading || !psSrc) return;
    psLoading = true;
    var s = document.createElement('script'); s.src = psSrc; s.async = true;
    s.onerror = function () { psLoading = false; if (s.parentNode) s.parentNode.removeChild(s); if (pill.href) location.href = pill.href; };
    document.head.appendChild(s);
  }
  function psMark() {   // the pills say they open a dialog; the two plain ones become buttons (the clock stays a link: a new tab still goes to its page)
    if (!D) return;
    Array.prototype.forEach.call(document.querySelectorAll('.userbar .hdr-pill'), function (p) {
      p.setAttribute('aria-haspopup', 'dialog');
      if (p.tagName !== 'A') { p.setAttribute('role', 'button'); p.tabIndex = 0; }
    });
  }
  document.addEventListener('click', function (e) {   // capture: before the page's own link handling (assets/site.js)
    var p = psPill(e.target);
    if (!p || !D || dockOn() || e.defaultPrevented || e.button > 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault(); psOpen(p);
  }, true);
  document.addEventListener('keydown', function (e) {
    var p = psPill(e.target);
    if (!p || p.tagName === 'A' || !D || dockOn() || (e.key !== 'Enter' && e.key !== ' ')) return;
    e.preventDefault(); psOpen(p);
  });
  document.addEventListener('gv:swapped', psMark);
  psMark();
})();
