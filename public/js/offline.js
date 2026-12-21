/*
 * Offline page (resources/views/pages/system/offline.blade.php). Precached by sw.js with the page,
 * the CSS, enhance.js and the sprite, so it runs with no connection at all.
 * Only this page loads it. Its one request is a HEAD of /up, the shop's
 * health address: never the page asked for, which may be a link that works
 * once (the worker handles only GET, so it goes to the network).
 *
 *   [data-connection]    the status line: says when the connection is back,
 *                        then the page reloads, and the worker serves the
 *                        address that was asked for instead of this page.
 *                        A phone often reports "online" while nothing gets
 *                        through (weak signal, a captive Wi-Fi, the server
 *                        down): no "online" event comes then, so while the
 *                        page is visible it asks every 10 seconds itself.
 *   [data-offline-pages] the section listing the pages stored for offline
 *                        use (sw.js "pages-" cache), newest first, in the
 *                        page's language; stays hidden when there are none.
 */
(function () {
  'use strict';
  var t = (window.Enhance && window.Enhance.t) || function (text) { return text; };
  var english = (document.documentElement.lang || 'tr').split('-')[0] === 'en';
  var LIMIT = 6;

  function back() {
    var line = document.querySelector('[data-connection]');
    if (line) {
      line.className = 'status status--success';
      line.textContent = t('Bağlantı geri geldi, sayfa yenileniyor.');
    }
    setTimeout(function () { location.reload(); }, 800);
  }
  var waiting = false;
  function probe() {
    if (waiting || document.hidden || !navigator.onLine) return;
    waiting = true;
    fetch('/up', { method: 'HEAD', cache: 'no-store' })
      .then(function (response) { if (response.status < 500) back(); })
      .catch(function () { /* still unreachable */ })
      .then(function () { waiting = false; });
  }

  // Opened at its own address (the preview, a bookmark), the page stands in
  // for no other: nothing to wait for, and no reload loop.
  var OWN = /\/(offline|cevrimdisi)(\.html)?\/?$/;
  if (OWN.test(location.pathname)) {
    var own = document.querySelector('[data-connection]');
    if (own && navigator.onLine) {
      own.className = 'status status--success';
      own.textContent = t('Bağlantınız var');
    }
  } else {
    window.addEventListener('online', back);
    if (navigator.onLine) {
      var status = document.querySelector('[data-connection]');
      if (status) status.textContent = t('Bağlantı zayıf, yeniden deneniyor');
    }
    setInterval(probe, 10000);
    document.addEventListener('visibilitychange', probe);
  }

  function text(html) {
    return new DOMParser().parseFromString(html, 'text/html').documentElement.textContent;
  }

  function row(page, sprite) {
    var li = document.createElement('li');
    li.className = 'list__item';
    var a = document.createElement('a');
    a.className = 'list__row';
    a.href = page.url;
    a.innerHTML = '<svg class="icon" aria-hidden="true"><use href="' + sprite + '#history"></use></svg>'
      + '<span class="list__text"><span></span><span class="list__meta"></span></span>';
    a.querySelector('.list__text > span').textContent = page.title;
    a.querySelector('.list__meta').textContent = page.path;
    li.appendChild(a);
    return li;
  }

  function render(pages) {
    var section = document.querySelector('[data-offline-pages]');
    var list = section && section.querySelector('[data-offline-list]');
    if (!list || !pages.length) return;
    pages.forEach(function (page) { list.appendChild(row(page, '/assets/icons.svg')); });
    section.hidden = false;
  }

  if (!('caches' in window)) return;
  caches.keys().then(function (names) {
    var name = names.filter(function (n) { return n.indexOf('pages-') === 0; })[0];
    if (!name) return [];
    return caches.open(name).then(function (cache) {
      return cache.keys().then(function (requests) {
        var wanted = requests.slice().reverse().filter(function (request) {
          var path = new URL(request.url).pathname;
          return /^\/en\//.test(path) === english && !OWN.test(path);
        }).slice(0, LIMIT);
        return Promise.all(wanted.map(function (request) {
          return cache.match(request).then(function (response) { return response.text(); }).then(function (html) {
            var match = html.match(/<title>([^<]*)<\/title>/i);
            var url = new URL(request.url);
            return { url: url.href, path: url.pathname, title: match ? text(match[1]).split(' · ')[0] : url.pathname };
          });
        }));
      });
    });
  }).then(render).catch(function () { /* storage blocked: the list stays hidden */ });
})();
