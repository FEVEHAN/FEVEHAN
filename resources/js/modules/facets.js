/*
 * Live filter counts in the filter drawer (form[data-facet-count]).
 * Loaded by js/enhance.js the first time a page needs it; uses its helpers
 * (window.Enhance) and its English strings (t). Strings here are collected
 * into enhance.js's STRINGS block by tools/build.py.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, t = E.t, announce = E.announce, each = E.each, money = E.money;

  /* ---- Facet counts: form[data-facet-count] ---------------------------------
     While the shopper ticks filters in the drawer, every option shows how
     many products it would leave and the drawer's button says "14 Ürünü
     Göster", before anything is applied (Baymard: no dead ends).
     The endpoint answers in one of two ways:
       {"items": [{"family": "woody", "price": 590, "in_stock": true}, …]}
         a small category's facet values, counted here (one request);
       {"count": 14, "counts": {"family[]": {"woody": 3, …}}}
         a large category: the server counts (Laravel: GET …/sayac?…),
         asked again after each change.
     Within one group the choices add up (OR), groups narrow (AND); an
     option's own group is left out when counting it (disjunctive facets). */
  function mountFacetCount(form) {
    var url = form.getAttribute('data-facet-count');
    if (!url || typeof window.fetch !== 'function') return;
    var submit = form.id ? $('[type="submit"][form="' + form.id + '"]') : null;
    var items = null;
    var timer = 0;
    var request = 0;
    var last = null;

    function state() {
      var data = new FormData(form);
      var s = { groups: {}, flags: [], min: -Infinity, max: Infinity };
      data.forEach(function (value, name) {
        if (/\[\]$/.test(name)) (s.groups[name] = s.groups[name] || []).push(String(value));
        else if (name === 'price[min]' && value !== '') s.min = Number(value);
        else if (name === 'price[max]' && value !== '') s.max = Number(value);
        else if (value) s.flags.push(name);
      });
      return s;
    }

    function has(item, key, value) {
      var v = item[key];
      return Array.isArray(v) ? v.indexOf(value) >= 0 : String(v) === value;
    }

    function matches(item, s, skip) {
      if (s.flags.some(function (f) { return !item[f]; })) return false;
      if (typeof item.price === 'number' && (item.price < s.min || item.price > s.max)) return false;
      return Object.keys(s.groups).every(function (name) {
        if (name === skip) return true;
        var key = name.slice(0, -2);
        return s.groups[name].some(function (v) { return has(item, key, v); });
      });
    }

    function paint(count, counts) {
      $$('input[type="checkbox"][name$="[]"]', form).forEach(function (box) {
        var label = box.closest('label');
        var out = label && $('.choice__count', label);
        var n = counts[box.name] ? counts[box.name][box.value] || 0 : null;
        if (!out || n === null) return;
        out.textContent = String(n);
        if (n || box.checked) label.removeAttribute('data-empty');
        else label.setAttribute('data-empty', '');
      });
      if (submit) {
        submit.textContent = t(':count Ürünü Göster', { count: count });
        // Nothing to show: the button cannot lead to an empty page.
        submit.disabled = count === 0;
      }
      if (last !== null && count !== last) announce(t(':count ürün bulundu.', { count: count }));
      last = count;
    }

    function local() {
      var s = state();
      var counts = {};
      $$('input[type="checkbox"][name$="[]"]', form).forEach(function (box) {
        var key = box.name.slice(0, -2);
        counts[box.name] = counts[box.name] || {};
        counts[box.name][box.value] = items.filter(function (item) {
          return matches(item, s, box.name) && has(item, key, box.value);
        }).length;
      });
      paint(items.filter(function (item) { return matches(item, s); }).length, counts);
    }

    function remote() {
      var seq = ++request;
      var query = new URLSearchParams(new FormData(form)).toString();
      fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + query, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.json(); })
        .then(function (data) { if (seq === request) paint(data.count, data.counts || {}); })
        .catch(function () { /* the counts stay as the server drew them */ });
    }

    function update() {
      window.clearTimeout(timer);
      timer = window.setTimeout(function () { if (items) local(); else remote(); }, 200);
    }

    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error(String(r.status)); return r.json(); })
      .then(function (data) {
        if (Array.isArray(data.items)) { items = data.items; local(); }
        form.addEventListener('change', update);
        form.addEventListener('input', function (event) { if (event.target.type === 'number') update(); });
      })
      .catch(function () { /* no counts: the form still applies */ });
  }

  // Price range (data-range): the sliders and the number fields mirror each
  // other; the lower thumb never passes the upper one. Both fire input while
  // moving and change at the end, like the native controls (wire:model.live).
  function paintRange(range) {
    var from = $('[data-range-from]', range);
    var to = $('[data-range-to]', range);
    if (!from || !to) return;
    var span = Number(from.max) - Number(from.min) || 1;
    range.style.setProperty('--range-from', ((Number(from.value) - Number(from.min)) / span) * 100 + '%');
    range.style.setProperty('--range-to', ((Number(to.value) - Number(to.min)) / span) * 100 + '%');
    from.setAttribute('aria-valuetext', money(from.value));
    to.setAttribute('aria-valuetext', money(to.value));
  }
  function rangeParts(range) {
    var numbers = $$('input[type="number"]', range);
    return { from: $('[data-range-from]', range), to: $('[data-range-to]', range), min: numbers[0], max: numbers[1] };
  }
  function mountRange(range) {
    var p = rangeParts(range);
    if (!p.from || !p.to || !p.min || !p.max) return;
    if (p.min.value !== '') p.from.value = p.min.value;
    if (p.max.value !== '') p.to.value = p.max.value;
    $('[data-range-slider]', range).hidden = false;
    paintRange(range);
  }
  function onRange(event) {
    var target = event.target;
    var range = target.closest && target.closest('[data-range]');
    if (!range) return;
    var p = rangeParts(range);
    if (!p.from || !p.to || !p.min || !p.max) return;
    if (target === p.from || target === p.to) {
      if (Number(p.from.value) > Number(p.to.value)) {
        if (target === p.from) p.from.value = p.to.value; else p.to.value = p.from.value;
      }
      p.from.toggleAttribute('data-range-top', target === p.from);
      p.to.toggleAttribute('data-range-top', target === p.to);
      var number = target === p.from ? p.min : p.max;
      number.value = target.value;
      number.dispatchEvent(new Event(event.type, { bubbles: true }));
    } else if (target === p.min || target === p.max) {
      (target === p.min ? p.from : p.to).value = target.value;
    } else {
      return;
    }
    paintRange(range);
  }
  document.addEventListener('input', onRange);
  document.addEventListener('change', onRange);

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.facets = function (scope) {
    each(scope, 'form[data-facet-count]', 'facet-count', mountFacetCount);
    each(scope, '[data-range]', 'range', mountRange);
  };
})();
