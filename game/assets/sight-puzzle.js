/* 2.9.89 Sights v2 slice 9: the one-move puzzle of a pick Sight (includes/sight_puzzle.php, assets/sight-puzzle.css).
   Draws the read-only 3x3 board and the hand with the fight's own piece renderer (assets/pfparts47.js, window.PFParts: the same pieces as in a fight),
   and sends the chosen move through the card's normal Sight form (do=sight, pick, pzk). The server checks the move on the board again.
   Without this script, or when the piece art cannot load, the board stays hidden and the hand is a plain list of buttons. Runs again when the page is swapped in place. */
(function () {
  var BW = 194, BH = 167, PW = 56, PH = 47, TAB = 13, CW = 82, CH = 73;   // the strip piece of the parts kit: 56 x 47 body, 13 px tabs, 82 x 73 canvas; the board is 3 bodies plus a tab on each side
  function all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function pct(v, of) { return (v / of * 100).toFixed(3) + '%'; }
  function reduced() { try { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) { return false; } }
  function data(el) { try { return JSON.parse(el.getAttribute('data-p')); } catch (e) { return null; } }
  function piece(P, o) { var c = P.piece({ size: 'strip', owner: 'me', type: o.t, edges: o.e, num: '' }); c.setAttribute('aria-hidden', 'true'); return c; }
  function at(el, x, y) { el.style.left = pct(x * PW, BW); el.style.top = pct(y * PH, BH); el.style.width = pct(CW, BW); el.style.height = pct(CH, BH); }
  function gapAt(el, x, y) { el.style.left = pct(TAB + x * PW, BW); el.style.top = pct(TAB + y * PH, BH); el.style.width = pct(PW, BW); el.style.height = pct(PH, BH); }

  function mountOne(f, P) {
    if (f.classList.contains('spz-live')) return;
    var board = f.querySelector('.spz-board'); if (!board) return;
    try {
      all('i.spz-p', board).forEach(function (h) { var o = data(h); if (!o) return; var c = piece(P, o); c.className = 'spz-cv'; at(c, +h.getAttribute('data-x'), +h.getAttribute('data-y')); h.parentNode.replaceChild(c, h); });
      all('.spz-gap', board).forEach(function (g) { gapAt(g, +g.getAttribute('data-x'), +g.getAttribute('data-y')); });
      all('i.spz-hp', f).forEach(function (h) { var o = data(h); if (!o) return; var c = piece(P, o); c.className = 'spz-hcv'; c._spz = o; h.parentNode.replaceChild(c, h); });
    } catch (e) { return; }   // the plain list stays
    f.classList.add('spz-live');
    f.addEventListener('click', function (ev) { play(f, P, ev); });
  }

  function play(f, P, ev) {
    var b = ev.target && ev.target.closest ? ev.target.closest('button.spz-move') : null;
    if (!b || !f.contains(b)) return;
    ev.preventDefault();
    if (f.getAttribute('data-sent') === '1') return;   // one move: a second tap (or a double click) sends nothing
    f.setAttribute('data-sent', '1');
    var inp = document.createElement('input'); inp.type = 'hidden'; inp.name = 'pick'; inp.value = b.value; f.appendChild(inp);
    all('button.spz-move', f).forEach(function (x) { x.setAttribute('aria-disabled', 'true'); if (x !== b) x.classList.add('spz-off'); });
    b.classList.add('spz-chosen');
    var gap = f.querySelector('.spz-gap'), hc = b.querySelector('canvas.spz-hcv'), board = f.querySelector('.spz-board');
    if (gap && hc && hc._spz && board) {   // the chosen piece goes into the gap
      var c = piece(P, hc._spz); c.className = 'spz-cv spz-drop';
      at(c, +gap.getAttribute('data-x'), +gap.getAttribute('data-y')); board.appendChild(c);
      if (!reduced()) requestAnimationFrame(function () { requestAnimationFrame(function () { c.classList.add('spz-in'); }); }); else c.classList.add('spz-in');
    }
    var st = f.querySelector('.spz-ask'); if (st) st.setAttribute('aria-live', 'polite');
    setTimeout(function () { if (f.requestSubmit) f.requestSubmit(); else f.submit(); }, reduced() ? 0 : 420);
  }

  function mount() {
    var P = window.PFParts; if (!P || !P.ok) return;
    all('form.spz').forEach(function (f) { mountOne(f, P); });
  }
  document.addEventListener('pfparts-ready', mount);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mount); else mount();
})();
