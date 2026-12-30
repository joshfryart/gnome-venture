/* The Mending Book: swipe or arrow keys turn the page (the corners are links and work without this). */
(function () {
  var book = document.querySelector('.mbk-book'), x = 0, y = 0;
  if (!book) return;
  function turn(cls) { var a = book.querySelector('.' + cls); if (a) location.href = a.href; }
  document.addEventListener('keydown', function (ev) {
    if (ev.altKey || ev.ctrlKey || ev.metaKey || /^(INPUT|SELECT|TEXTAREA)$/.test(ev.target.tagName) || document.querySelector('dialog[open]')) return;
    if (ev.key === 'ArrowRight') turn('mbk-next'); else if (ev.key === 'ArrowLeft') turn('mbk-prev');
  });
  book.addEventListener('touchstart', function (ev) { x = ev.changedTouches[0].clientX; y = ev.changedTouches[0].clientY; }, { passive: true });
  book.addEventListener('touchend', function (ev) {
    var dx = ev.changedTouches[0].clientX - x, dy = ev.changedTouches[0].clientY - y;
    if (Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy)) turn(dx < 0 ? 'mbk-next' : 'mbk-prev');
  }, { passive: true });
})();
