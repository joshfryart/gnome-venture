/* First thing in the body, not deferred: is this a sideways phone? Then the left rail takes its room before the first frame, so the page never jumps.
   The class dock-side is the one switch: css (dock-side.css) and assets/dock.js read it. It follows a turn of the phone. */
(function () {
  'use strict';
  var b = document.body, m = window.matchMedia && window.matchMedia('(orientation: landscape)');
  if (!b || !m) return;
  function set() {
    var el = document.activeElement, typing = el && /^(INPUT|TEXTAREA)$/.test(el.tagName) && m.matches;   // the keyboard makes the window low and wide: nothing changes while typing
    if (!typing) b.classList.toggle('dock-side', m.matches && window.innerHeight < 520);
  }
  set();
  window.addEventListener('resize', set);
  window.addEventListener('orientationchange', set);
})();
