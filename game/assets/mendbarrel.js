/* A flooded village's rain barrel (rainbarrel.php?mend=ID, assets/mend5.css): one small board on the whole screen, begun at once, and back to the
   village when the water runs. The puzzle itself is assets/rainbarrel.js. Without this script the page's own buttons do the same. */
(function () {
  'use strict';
  var at = /[?&]mend=\d+/.test(location.search), $ = function (id) { return document.getElementById(id); };
  var play = $('rbplay'), win = $('rbwin'), go = $('rbprac'), back = win && win.querySelector('a.btn');
  if (!at || !play || !go || !back) return;
  document.documentElement.classList.add('mbarrel');
  var name = back.textContent.replace(/^Back to /, ''), home = back.getAttribute('href');
  var head = document.createElement('div'), h = document.createElement('h1'), p = document.createElement('p'), x = document.createElement('a');
  head.className = 'mb-head'; h.textContent = name + ' is under water';
  p.textContent = 'Tap the gutters to turn them. Water must reach every sprout, and no gutter may leak.';
  head.appendChild(h); head.appendChild(p); play.insertBefore(head, play.firstChild);
  x.className = 'mb-x'; x.href = home + (home.indexOf('?') < 0 ? '?' : '&') + 'mend=1'; x.textContent = 'Leave it'; play.appendChild(x);
  var msg = $('rbmsg');
  new MutationObserver(function () { if (/^(Practice|Tipping)/.test(msg.textContent)) msg.textContent = ''; }).observe(msg, { childList: true });
  new MutationObserver(function () {
    if (win.hidden) return;
    x.hidden = true; $('rbwintx').textContent = 'The water runs off.';
    setTimeout(function () { location.href = home; }, 1500);
  }).observe(win, { attributes: true, attributeFilter: ['hidden'] });
  play.hidden = false; go.click();
})();
