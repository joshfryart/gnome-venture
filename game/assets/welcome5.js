/* The one welcome screen (includes/onboard.php welcome5): the dice picks another name. */
(function () {
  var d = document.getElementById('w5dice'), n = document.querySelector('.w5name input');
  if (!d || !n) return;
  var a = JSON.parse(d.getAttribute('data-first')), b = JSON.parse(d.getAttribute('data-last'));
  function one(l) { return l[Math.floor(Math.random() * l.length)]; }
  d.addEventListener('click', function () { var v; do { v = one(a) + ' ' + one(b); } while (v === n.value || v.length > 24); n.value = v; });
})();
