/*
 * Content helpers: read more, “was this helpful?”, relative time, the
 * table of contents and the countdowns.
 * Loaded by js/enhance.js the first time a page needs it; uses its helpers
 * (window.Enhance) and its English strings (t). Strings here are collected
 * into enhance.js's STRINGS block by tools/build.py.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, t = E.t, each = E.each;

  /* ---- Read more: the button appears only when the text is cut -------------- */
  function mountReadMore(box) {
    var content = $('.read-more__content', box), button = $('.read-more__toggle', box);
    if (!content || !button) return;
    box.setAttribute('data-clamped', '');
    if (content.scrollHeight <= content.clientHeight + 2) { box.removeAttribute('data-clamped'); return; }
    button.hidden = false;
    button.addEventListener('click', function () {
      var open = button.getAttribute('aria-expanded') !== 'true';
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      button.textContent = open ? t('Daha Az Göster') : t('Devamını Oku');
      if (open) box.removeAttribute('data-clamped');
      else box.setAttribute('data-clamped', '');
      // Closed again after a long read: back to its start, not left far below.
      if (!open && box.getBoundingClientRect().top < 0) box.scrollIntoView({ block: 'start', behavior: E.scrollBehavior() });
    });
    // A link to a part of the cut text (the guide's contents, a shared
    // #anchor) opens it first, so the browser lands on the heading.
    function openFor(id) {
      var target = id && document.getElementById(id);
      if (target && content.contains(target) && box.hasAttribute('data-clamped')) button.click();
    }
    document.addEventListener('click', function (event) {
      var link = event.target.closest && event.target.closest('a[href^="#"]');
      if (link) openFor(decodeURIComponent(link.getAttribute('href').slice(1)));
    });
    if (location.hash) {
      openFor(decodeURIComponent(location.hash.slice(1)));
      var target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
      if (target && content.contains(target)) target.scrollIntoView({ block: 'start' });
    }
  }

  /* ---- Helpful: the answer is sent in the background, thanks in its place -- */
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.matches || !form.matches('[data-helpful]') || typeof window.fetch !== 'function') return;
    event.preventDefault();
    var submitter = event.submitter;
    var data = new FormData(form);
    if (submitter && submitter.name) data.append(submitter.name, submitter.value);
    fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .catch(function () { /* a lost vote is not worth an error message */ });
    $$('.helpful__answers', form).forEach(function (el) { el.hidden = true; });
    var thanks = $('[data-helpful-thanks]', form);
    if (thanks) { thanks.hidden = false; thanks.focus(); }
  });

  /* ---- Relative time: "2 hafta önce" when the page is drawn; exact date as title */
  var relativeFormat = null;
  function relativeText(date) {
    var lang = (document.documentElement.lang || 'tr').split('-')[0];
    if (!relativeFormat || relativeFormat.lang !== lang) {
      relativeFormat = { lang: lang, rtf: window.Intl && Intl.RelativeTimeFormat ? new Intl.RelativeTimeFormat(lang, { numeric: 'auto' }) : null };
    }
    if (!relativeFormat.rtf) return null;
    var seconds = (date.getTime() - Date.now()) / 1000;
    var units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
    for (var i = 0; i < units.length; i++) {
      if (Math.abs(seconds) >= units[i][1]) return relativeFormat.rtf.format(Math.round(seconds / units[i][1]), units[i][0]);
    }
    return relativeFormat.rtf.format(0, 'minute');
  }
  function mountRelative(el) {
    var date = new Date(el.getAttribute('datetime'));
    if (isNaN(date.getTime())) return;
    var text = relativeText(date);
    if (text) el.textContent = text;
    var lang = (document.documentElement.lang || 'tr').split('-')[0];
    if (!el.title) el.title = E.dateText(date, lang, { day: 'numeric', month: 'long', year: 'numeric' });
  }

  window.EnhanceModules = window.EnhanceModules || {};
  /* ---- Order cut-off countdown (product page) ------------------------
     [data-cutoff] holds the ISO time of today's last dispatch; the text
     counts down each minute and turns to "Yarın kargoda" when it passes.
     The server writes the same sentence, so without JS it is still right
     when the page was made. data-cutoff-eta: the delivery days once the
     cut-off has passed ("18–19 Aralık"); they replace the date in the
     <strong> of the same row. */
  function mountCutoff(node) {
    var end = Date.parse(node.getAttribute('data-cutoff'));
    if (isNaN(end)) return;
    function tick() {
      if (!node.isConnected) return;
      var left = Math.ceil((end - Date.now()) / 60000);
      if (left <= 0) {
        node.textContent = t('Bugünün kargosu kapandı; siparişiniz yarın kargoda.');
        var eta = node.getAttribute('data-cutoff-eta');
        var row = node.parentElement;
        var date = eta && row && row.querySelector('strong');
        if (date) date.textContent = eta;
        return;
      }
      var h = Math.floor(left / 60), m = left % 60;
      node.textContent = h
        ? t(':hours saat :minutes dakika içinde siparişte bugün kargoda.', { hours: h, minutes: m })
        : t(':minutes dakika içinde siparişte bugün kargoda.', { minutes: m });
      setTimeout(tick, 60000 - (Date.now() % 60000));
    }
    tick();
  }

  /* ---- Time left until a moment (maintenance, 429) --------------------
     [data-until] holds an ISO time, or a number of seconds from now (a
     Retry-After header as it is); the text counts down each minute
     ("1 sa 30 dk", "25 dk") and says "Birazdan" when it passes. The
     server writes the same text, so without JS it is right when made. */
  function mountUntil(node) {
    var value = node.getAttribute('data-until');
    var end = /^\d+$/.test(value) ? Date.now() + value * 1000 : Date.parse(value);
    if (isNaN(end)) return;
    function tick() {
      if (!node.isConnected) return;
      var left = Math.ceil((end - Date.now()) / 60000);
      if (left <= 0) { node.textContent = t('Birazdan'); return; }
      var h = Math.floor(left / 60), m = left % 60;
      node.textContent = h && m ? t(':hours sa :minutes dk', { hours: h, minutes: m })
        : h ? t(':hours sa', { hours: h }) : t(':minutes dk', { minutes: m });
      setTimeout(tick, 60000 - (Date.now() % 60000));
    }
    tick();
  }

  /* ---- Table of contents: where am I (legal and help pages) -----------
     The link of the section being read gets aria-current="true": the last
     heading that has passed the top third of the screen. */
  function mountToc(nav) {
    var links = $$('a[href^="#"]', nav);
    var heads = links.map(function (a) { return document.getElementById(a.getAttribute('href').slice(1)); });
    if (!('IntersectionObserver' in window) || heads.indexOf(null) > -1) return;
    function mark() {
      var line = window.innerHeight / 3, current = 0;
      heads.forEach(function (h, i) { if (h.getBoundingClientRect().top <= line) current = i; });
      links.forEach(function (a, i) {
        if (i === current) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      });
    }
    var observer = new IntersectionObserver(mark, { rootMargin: '0px 0px -66% 0px' });
    heads.forEach(function (h) { observer.observe(h); });
    mark();
  }

  /* ---- Contents links: a short, soft glide to the heading (decision 0132) --
     The browser's own anchor jump is instant ("tak"); its smooth scroll is
     slow on long pages. Here: about a third of a second, easing out, and
     instant for those who ask for reduced motion. A cut text (read more)
     around the heading opens first, so the glide ends on the heading. */
  function glideTo(target) {
    var pad = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;
    var from = window.scrollY;
    var to = Math.max(0, Math.min(from + target.getBoundingClientRect().top - pad,
      document.documentElement.scrollHeight - window.innerHeight));
    var distance = to - from;
    if (E.reduceMotion.matches || Math.abs(distance) < 2) { window.scrollTo(0, to); return; }
    var duration = Math.min(450, Math.max(220, Math.abs(distance) / 8));
    var start = null;
    function step(now) {
      if (start === null) start = now;
      var p = Math.min(1, (now - start) / duration);
      var eased = 1 - Math.pow(1 - p, 3);
      window.scrollTo(0, from + distance * eased);
      if (p < 1) window.requestAnimationFrame(step);
    }
    window.requestAnimationFrame(step);
  }

  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('.toc__list a[href^="#"]');
    if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    var id = decodeURIComponent(link.getAttribute('href').slice(1));
    var target = id && document.getElementById(id);
    if (!target) return;
    event.preventDefault();
    var cut = target.closest('.read-more[data-clamped]');
    var toggle = cut && $('.read-more__toggle', cut);
    if (toggle) toggle.click();
    if (history.pushState) history.pushState(null, '', '#' + id);
    // The heading takes the focus (without a second jump): the next Tab
    // goes on from there, and a screen reader reads it.
    if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
    target.focus({ preventScroll: true });
    glideTo(target);
  });

  window.EnhanceModules.content = function (scope) {
    each(scope, '[data-toc]', 'toc', mountToc);
    each(scope, '[data-read-more]', 'readmore', mountReadMore);
    $$('time[data-relative]', scope).forEach(mountRelative);
    each(scope, '[data-cutoff]', 'cutoff', mountCutoff);
    each(scope, '[data-until]', 'until', mountUntil);
  };
})();
