/*
 * Live support on the conversation page (/asistan/): while the
 * conversation waits for or has an agent ([data-chat]), the page learns of
 * each new message and swaps in the thread the server prints.
 * Loaded by js/enhance.js the first time a page needs it.
 *
 * The news comes over a WebSocket (Laravel Reverb, the Pusher protocol):
 * data-chat-socket='{"key":"…","host":"…","port":443,"tls":true}', the
 * private channel in data-chat-channel. It carries no text, only "updated"
 * and "typing". Without a socket, or when it breaks, the page asks every
 * ten seconds while it is visible.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, each = E.each;
  var POLL = 10000, RETRY_MAX = 60000, TYPING = 6000;

  function mountChat(chat) {
    var socket = null, open = false, retry = 2000, loading = false, again = false, typingTimer = 0, over = false;

    function bottom() {
      var last = $('.thread__list', chat);
      last = last && last.lastElementChild;
      if (last) last.scrollIntoView({ block: 'nearest', behavior: E.scrollBehavior() });
    }

    // The page's own HTML again: thread and header swapped, the field the
    // customer is typing in stays as it is.
    function refresh() {
      if (over) return;
      if (loading) { again = true; return; }
      loading = true;
      fetch(location.pathname, { headers: { Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store' })
        .then(function (response) { return response.ok ? response.text() : Promise.reject(); })
        .then(function (html) {
          var fresh = $('.chat', new DOMParser().parseFromString(html, 'text/html'));
          if (!fresh) return;
          var list = $('.thread__list', chat), next = $('.thread__list', fresh);
          var head = $('.chat__header', chat), nextHead = $('.chat__header', fresh);
          if (head && nextHead) head.replaceChildren.apply(head, Array.from(nextHead.childNodes));
          if (list && next && list.innerHTML !== next.innerHTML) {
            // New rows are added one by one: role="log" reads only them.
            var have = $$('.message:not(.message--typing)', list).length;
            var rows = $$('.message', next);
            $$('.message--typing', list).forEach(function (row) { row.remove(); });
            rows.slice(have).forEach(function (row) { list.appendChild(document.importNode(row, true)); });
            E.mount(list);
            bottom();
          }
          if (!fresh.hasAttribute('data-chat')) stop();
        })
        .catch(function () { /* offline or an error page: the next turn tries again */ })
        .then(function () {
          loading = false;
          if (again) { again = false; refresh(); }
        });
    }

    function typing(label) {
      var list = $('.thread__list', chat);
      if (!list || !label) return;
      var row = $('.message--typing', list);
      if (!row) {
        row = document.createElement('li');
        row.className = 'message message--typing';
        row.setAttribute('aria-hidden', 'true');
        var dots = document.createElement('span'), text = document.createElement('span');
        dots.className = 'message__dots';
        for (var i = 0; i < 3; i++) dots.appendChild(document.createElement('i'));
        text.className = 'message__typing';
        row.appendChild(dots);
        row.appendChild(text);
        list.appendChild(row);
        bottom();
      }
      $('.message__typing', row).textContent = label;
      clearTimeout(typingTimer);
      typingTimer = setTimeout(function () { row.remove(); }, TYPING);
    }

    function stop() {
      over = true;
      clearInterval(timer);
      chat.removeAttribute('data-chat');
      if (socket) socket.close();
    }

    function connect() {
      var config;
      try { config = JSON.parse(chat.getAttribute('data-chat-socket') || 'null'); } catch (e) { config = null; }
      if (!config || !window.WebSocket || over) return;
      var channel = chat.getAttribute('data-chat-channel');
      var token = $('input[name="_token"]', chat);
      socket = new WebSocket((config.tls ? 'wss://' : 'ws://') + config.host + ':' + config.port + '/app/' + encodeURIComponent(config.key) + '?protocol=7&client=js&version=8.4.0&flash=false');
      socket.onmessage = function (event) {
        var message, data;
        try {
          message = JSON.parse(event.data);
          data = typeof message.data === 'string' ? JSON.parse(message.data) : message.data || {};
        } catch (e) { return; }
        if (message.event === 'pusher:connection_established') {
          fetch('/broadcasting/auth', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token ? token.value : '' },
            body: JSON.stringify({ socket_id: data.socket_id, channel_name: channel })
          }).then(function (response) { return response.ok ? response.json() : Promise.reject(); })
            .then(function (auth) { socket.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel: channel, auth: auth.auth } })); })
            .catch(function () { socket.close(); });
        } else if (message.event === 'pusher_internal:subscription_succeeded') {
          open = true;
          retry = 2000;
          refresh();
        } else if (message.event === 'pusher:ping') {
          socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
        } else if (message.event === 'updated') {
          refresh();
        } else if (message.event === 'typing') {
          typing(data.label);
        }
      };
      socket.onclose = function () {
        open = false;
        if (over) return;
        setTimeout(connect, retry);
        retry = Math.min(retry * 2, RETRY_MAX);
      };
    }

    var timer = setInterval(function () { if (!open && !document.hidden) refresh(); }, POLL);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    connect();
  }

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.chat = function (scope) { each(scope, '[data-chat]', 'chat', mountChat); };
})();
