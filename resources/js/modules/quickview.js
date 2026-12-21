/*
 * Quick view: the product in a dialog from a product card.
 * Loaded by js/enhance.js the first time a page has a quick view link; uses
 * its helpers (window.Enhance). The click listener is delegated on
 * document, so it is added once.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, openDialog = E.openDialog, mount = E.mount;
  var requestId = 0;

  /* ---- Quick view: a[data-quick-view] opens the product in a dialog -------
     The link points at the quick view fragment (Laravel: route
     product.quick-view); its [data-quick-view-content] goes into
     #quick-view and the dialog opens. While it loads the dialog shows a card
     skeleton; if it cannot load, the link opens the page as usual. */
  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('a[data-quick-view]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.button) return;
    var seq = ++requestId;
    var dialog = document.getElementById('quick-view');
    var body = dialog && $('[data-quick-view-body]', dialog);
    if (!body || typeof window.fetch !== 'function') return;
    event.preventDefault();
    var skeleton = body.getAttribute('data-skeleton');
    if (skeleton === null) { skeleton = body.innerHTML; body.setAttribute('data-skeleton', skeleton); }
    body.innerHTML = skeleton;
    body.setAttribute('aria-busy', 'true');
    dialog.setAttribute('aria-labelledby', 'qv-title');
    openDialog(dialog);
    fetch(link.href, { credentials: 'same-origin' }).then(function (response) {
      if (!response.ok) throw new Error(String(response.status));
      return response.text();
    }).then(function (html) {
      if (seq !== requestId || !dialog.open) return;
      var content = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-quick-view-content]');
      if (!content) throw new Error('empty');
      while (body.firstChild) body.removeChild(body.firstChild);
      body.appendChild(document.importNode(content, true));
      body.removeAttribute('aria-busy');
      var title = $('h2', body);
      if (title && title.id) dialog.setAttribute('aria-labelledby', title.id);
      mount(body);
    }).catch(function () {
      // Closed meanwhile, or a newer quick view: nothing to do.
      if (seq !== requestId || !dialog.open) return;
      dialog.close();
      window.location.href = link.href;
    });
  });

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.quickview = function () {};
})();
