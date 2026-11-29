/* 2.9.81: the wander scroll's animation (includes/wander_scroll.php, assets/wander-scroll.css). The page is drawn by the server in its end state;
   this only plays the move that led to it, starting from the depth before: data-move (deeper, back, roam, return, start), data-from (the depth before)
   and data-found (a place just found) on #wscroll. Without them it uses the last depth this tab saw for the expedition (sessionStorage 'wsd:<id>').
   Transform and opacity only (the Web Animations API on the strip, ruler and ink front; CSS classes for the rollers, gnome, seal and tag), plus the
   clip-path of the first unroll. Reduced motion: nothing moves. Runs again after an in-place page swap (gv:swapped). */
(function () {
  'use strict';
  var EASE = 'cubic-bezier(.45,0,.55,1)';
  function rm() { return !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches); }
  function readDepth(id) { try { var v = sessionStorage.getItem('wsd:' + id); return v === null ? null : +v; } catch (e) { return null; } }
  function keepDepth(id, d) { try { sessionStorage.setItem('wsd:' + id, String(d)); } catch (e) {} }
  function restart(el, cls) { if (!el) return; el.classList.remove(cls); void el.offsetWidth; el.classList.add(cls); }
  function later(ms, fn) { return setTimeout(fn, ms); }

  function init() {
    var sc = document.getElementById('wscroll');
    if (!sc || sc.getAttribute('data-ws-on')) return;
    sc.setAttribute('data-ws-on', '1');
    var id = sc.getAttribute('data-exp') || '0', d = +sc.getAttribute('data-depth') || 0;
    var mv = sc.getAttribute('data-move') || '', from = sc.hasAttribute('data-from') ? +sc.getAttribute('data-from') : null;
    var found = +(sc.getAttribute('data-found') || 0);
    var prev = readDepth(id);
    keepDepth(id, d);
    // the find's pieces (flag, seal, number, card) wait for the move to finish
    var finds = found ? Array.prototype.slice.call(sc.querySelectorAll('.ws-flag.new, .ws-slot.new, .ws-card.new')) : [];
    var flips = found ? Array.prototype.slice.call(sc.querySelectorAll('.ws-flip.go')) : [];
    if (rm()) return;   // reduced motion: the page as drawn, nothing moves
    finds.forEach(function (e) { e.classList.remove('new'); });
    flips.forEach(function (e) { e.classList.remove('go'); });
    if (!mv && prev !== null && prev !== d) { mv = d > prev ? 'deeper' : (d === 0 ? 'return' : 'back'); from = prev; }   // an event card came in between
    if (from === null) from = prev === null ? d : prev;
    if (mv === 'start' || (!mv && prev === null)) { open(sc); return; }
    var dur = move(sc, mv, from, d);
    if (found) later(dur + 60, function () { findPlay(sc, finds, flips); });
  }

  // first load: the right roller rolls out while the sheet is revealed, the rail fades up, the gnome hops in
  function open(sc) {
    var roll = sc.querySelector('.ws-roll.r'), box = sc.querySelector('.ws-scroll');
    if (roll && box) sc.style.setProperty('--odx', -(box.clientWidth - roll.offsetWidth) + 'px');
    restart(sc, 'opening');
    later(1800, function () { sc.classList.remove('opening'); });
  }

  // the strip and ruler slide from the old depth to the new one under the fixed gnome; the ink front (the blank paper's edge) follows
  function move(sc, mv, from, d) {
    var cs = getComputedStyle(sc), sw = parseFloat(cs.getPropertyValue('--sw')) || 160;
    var strip = sc.querySelector('.ws-strip'), ruler = sc.querySelector('.ws-ruler'), cover = sc.querySelector('.ws-cover');
    var gn = sc.querySelector('.ws-gn'), map = sc.querySelector('.ws-map');
    if (!strip || !ruler || !cover) return 0;
    var X = function (x) { return 'translateX(' + (-(x + 0.5) * sw) + 'px)'; };
    var C = function (x) { return 'translateX(' + (x <= 0 ? 0.95 * sw : (x + 1.45) * sw) + 'px)'; };
    var dur = 0.9, sOpt = { duration: 900, easing: EASE }, cOpt = null;
    if (mv === 'deeper') cOpt = { duration: 580, delay: from <= 0 ? 200 : 320, easing: 'cubic-bezier(.3,0,.3,1)', fill: 'backwards' };
    else if (mv === 'back') { sOpt = { duration: 550, delay: 350, easing: EASE, fill: 'backwards' }; cOpt = { duration: 500, easing: 'ease-in-out' }; }
    else if (mv === 'return') { dur = Math.min(1.8, 0.55 + 0.17 * Math.max(1, from)); sOpt = { duration: dur * 1000, easing: EASE }; cOpt = { duration: dur * 900, easing: 'ease-in-out' }; }
    else if (mv === 'roam') dur = 0.7;
    else return 0;
    var fwd = mv === 'deeper' || mv === 'roam';
    sc.style.setProperty('--dur', dur + 's');
    sc.style.setProperty('--spins', String(Math.max(1, Math.round(dur / 0.2))));
    sc.classList.remove('spinF', 'spinB');
    restart(sc, fwd ? 'spinF' : 'spinB');
    if (mv !== 'roam') restart(sc, 'inking');
    if (gn) { gn.classList.toggle('back', !fwd); restart(gn, 'walk'); }
    if (map) map.classList.add('moving');
    var anims = [];
    if (mv === 'roam') {   // wandering about: the scroll shuffles a little each way; no new ground is inked
      var x = -(d + 0.5) * sw, k = [{ transform: 'translateX(' + x + 'px)' }, { transform: 'translateX(' + (x - 26) + 'px)' }, { transform: 'translateX(' + (x + 10) + 'px)' }, { transform: 'translateX(' + x + 'px)' }];
      anims.push(strip.animate(k, { duration: 700, easing: 'ease-in-out' }), ruler.animate(k, { duration: 700, easing: 'ease-in-out' }));
    } else {
      anims.push(strip.animate([{ transform: X(from) }, { transform: X(d) }], sOpt), ruler.animate([{ transform: X(from) }, { transform: X(d) }], sOpt));
      if (cOpt) anims.push(cover.animate([{ transform: C(from) }, { transform: C(d) }], cOpt));
    }
    sc.setAttribute('data-anim', mv);
    later(dur * 1000 + 60, function () {
      sc.classList.remove('spinF', 'spinB', 'inking');
      if (gn) gn.classList.remove('walk', 'back');
      if (map) map.classList.remove('moving');
      sc.removeAttribute('data-anim');
    });
    return dur * 1000;
  }

  // a find: the scroll rocks, the tag swings, the flag grows and its wax seal stamps down, the slot stamps, the number flips, the gold card slides in
  function findPlay(sc, finds, flips) {
    restart(sc, 'rock');
    restart(sc.querySelector('.ws-tag'), 'swing');
    finds.forEach(function (e) { restart(e, 'new'); });
    flips.forEach(function (e) { restart(e, 'go'); });
    restart(sc.querySelector('.ws-slip'), 'upd');
    later(1400, function () { sc.classList.remove('rock'); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
  document.addEventListener('gv:swapped', init);
})();
