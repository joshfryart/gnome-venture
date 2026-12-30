/* The Folk page (includes/folk5_view.php): links and forms marked data-f5 swap the page in place; without this file they are plain links and posts. */
(function () {
  'use strict';
  if (window.folk5) return;
  window.folk5 = true;
  var busy = false;

  function swap(url, opts) {
    var root = document.querySelector('[data-f5root]');
    if (!root || busy) return false;
    busy = true;
    var main = root.querySelector('.f5main'), top = main ? main.scrollTop : 0, tab = root.querySelector('.f5tabs .on'), was = tab && tab.textContent;
    fetch(url, opts || {}).then(function (r) { return r.ok ? r.text().then(function (t) { return [t, r.url]; }) : Promise.reject(r.status); }).then(function (a) {
      var doc = new DOMParser().parseFromString(a[0], 'text/html'), next = doc.querySelector('[data-f5root]');
      if (!next) { location.href = a[1]; return; }
      var news = doc.querySelectorAll('main .flash, main .prizebox, main .newpages');   // a level gained, a present from a friend: said the usual way
      root.replaceWith(next);
      var nm = next.querySelector('.f5main'), nt = next.querySelector('.f5tabs .on');
      if (nm && nt && nt.textContent === was) nm.scrollTop = top;
      show();
      if (nt) nt.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      history.replaceState(null, '', a[1].replace(/&gift=1/, ''));
      if (news.length && window.gvShowToasts) window.gvShowToasts(Array.prototype.map.call(news, function (n) { return document.importNode(n, true); }));
    }).catch(function () { if (!opts) location.href = url; else location.reload(); }).then(function () { busy = false; });
    return true;
  }

  function show() { var on = document.querySelector('.fcard.on'); if (on) on.scrollIntoView({ block: 'nearest' }); }
  show();

  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[data-f5]');
    if (a && !e.ctrlKey && !e.metaKey && !e.shiftKey && swap(a.href)) { e.preventDefault(); return; }
    var c = e.target.closest('.lchair');
    if (c) {
      var t = c.closest('.ltable');
      t.querySelectorAll('.lchair.on').forEach(function (x) { x.classList.remove('on'); });
      c.classList.add('on');
      t.querySelector('[data-ltsay]').textContent = c.dataset.say;
    }
  });
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('form[data-f5]');
    if (!f) return;
    var d = new FormData(f);
    if (e.submitter && e.submitter.name) d.append(e.submitter.name, e.submitter.value);
    if (swap(f.action, { method: 'POST', body: d })) e.preventDefault();
  });
}());
