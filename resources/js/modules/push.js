/*
 * Web push on the communication page: the "Anlık Bildirimler" card
 * ([data-push]). The permission is asked only when the button is pressed,
 * never on its own. Which sentence and button show is this device's state;
 * the sentences are in the page (data-push-text="off|on|denied|ios|none|error").
 * Loaded by js/enhance.js the first time a page needs it.
 *
 * data-push-key: the VAPID public key; data-push-url: the subscription's
 * address (POST saves it, DELETE removes it).
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, each = E.each;

  function keyBytes(key) {
    var text = atob((key + '==='.slice((key.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(text, function (c) { return c.charCodeAt(0); });
  }

  function mountPush(card) {
    var on = $('[data-push-on]', card), off = $('[data-push-off]', card);
    var url = card.getAttribute('data-push-url');
    var token = $('input[name="_token"]', card.closest('form') || document);

    function show(state) {
      $$('[data-push-text]', card).forEach(function (text) { text.hidden = text.getAttribute('data-push-text') !== state; });
      on.hidden = state !== 'off';
      off.hidden = state !== 'on';
    }

    function send(method, body) {
      return fetch(url, {
        method: method,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ? token.value : '' },
        body: JSON.stringify(body)
      }).then(function (response) { if (!response.ok) throw new Error(String(response.status)); });
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
      // iPhone and iPad: push exists only in the app added to the home screen.
      var apple = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      show(apple && !navigator.standalone ? 'ios' : 'none');
      return;
    }

    function current() {
      return navigator.serviceWorker.getRegistration().then(function (registration) {
        return registration ? registration.pushManager.getSubscription() : null;
      });
    }

    function sync() {
      if (Notification.permission === 'denied') { show('denied'); return Promise.resolve(); }
      return current().then(function (subscription) {
        show(subscription ? 'on' : 'off');
        // Known here, perhaps not (any more) on the server: said again.
        if (subscription) send('POST', subscription.toJSON()).catch(function () {});
      }, function () { show('off'); });
    }

    on.addEventListener('click', function () {
      on.setAttribute('aria-busy', 'true');
      Notification.requestPermission().then(function (permission) {
        if (permission !== 'granted') return sync();
        return navigator.serviceWorker.ready.then(function (registration) {
          return registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(card.getAttribute('data-push-key')) });
        }).then(function (subscription) {
          return send('POST', subscription.toJSON()).then(function () { show('on'); off.focus(); }, function () {
            return subscription.unsubscribe().then(function () { show('error'); on.hidden = false; });
          });
        });
      }).catch(function () { show('error'); on.hidden = false; }).then(function () { on.removeAttribute('aria-busy'); });
    });

    off.addEventListener('click', function () {
      off.setAttribute('aria-busy', 'true');
      current().then(function (subscription) {
        if (!subscription) return null;
        return send('DELETE', { endpoint: subscription.endpoint }).catch(function () {}).then(function () { return subscription.unsubscribe(); });
      }).then(function () { show('off'); on.focus(); }, function () { show('error'); off.hidden = false; })
        .then(function () { off.removeAttribute('aria-busy'); });
    });

    sync();
  }

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.push = function (scope) { each(scope, '[data-push]', 'push', mountPush); };
})();
