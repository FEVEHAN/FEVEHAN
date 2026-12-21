/*
 * Address forms: searchable selects (combobox) and province → district →
 * neighbourhood or village with the postal code (decision 0075).
 * Loaded by js/enhance.js the first time a page needs it; uses its helpers
 * (window.Enhance) and its English strings (t). Strings here are collected
 * into enhance.js's STRINGS block by tools/build.py.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, t = E.t, announce = E.announce, each = E.each;

  /* ---- 3b. Combobox: a long <select> becomes a searchable list ------------
     <select data-combobox> stays in the form (it is what the server gets);
     a text field with a listbox takes its place on screen and its id, so the
     label still points at it. Typing filters without Turkish letters
     mattering ("caferaga" finds "Caferağa"); arrows move, Enter chooses,
     Escape closes. Without JavaScript the plain select works. Options can
     change later (the address script): the select then gets a
     "combobox:sync" event. */
  function fold(text) {
    return text.toLocaleLowerCase('tr').replace(/ç/g, 'c').replace(/ğ/g, 'g').replace(/ı/g, 'i')
      .replace(/ö/g, 'o').replace(/ş/g, 's').replace(/ü/g, 'u').replace(/[âà]/g, 'a').replace(/[îì]/g, 'i').replace(/[ûù]/g, 'u');
  }

  function mountCombobox(select) {
    var id = select.id;
    var wrap = document.createElement('div');
    var input = document.createElement('input');
    var list = document.createElement('ul');
    wrap.className = 'combobox';
    input.className = 'input select combobox__input';
    input.type = 'text';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    list.className = 'combobox__list';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    select.id = id + '-native';
    input.id = id;
    list.id = id + '-listbox';
    input.setAttribute('aria-controls', list.id);
    // The description and the error state move to the field on screen.
    ['aria-describedby', 'aria-invalid'].forEach(function (name) {
      if (!select.hasAttribute(name)) return;
      input.setAttribute(name, select.getAttribute(name));
      select.removeAttribute(name);
    });
    if (select.required) { input.required = true; select.required = false; }
    // Conditionally required (data-required-if): the rule moves to the
    // visible input, so the hidden select is never the one left required.
    if (select.hasAttribute('data-required-if')) {
      input.setAttribute('data-required-if', select.getAttribute('data-required-if'));
      select.removeAttribute('data-required-if');
    }
    select.hidden = true;
    select.tabIndex = -1;
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(input);
    wrap.appendChild(list);
    wrap.appendChild(select);

    var items = [];
    var active = -1;
    function text(option) { return option.textContent.trim(); }
    function chosen() { var o = select.options[select.selectedIndex]; return o && o.value ? o : null; }
    function sync() {
      var o = chosen();
      var first = select.options[0];
      input.value = o ? text(o) : '';
      input.placeholder = first && !first.value ? text(first) : '';
      input.disabled = select.disabled;
      input.setCustomValidity('');
    }
    function highlight(index) {
      var options = $$('[role="option"]', list);
      options.forEach(function (li) { li.removeAttribute('data-active'); });
      active = index;
      if (index < 0 || !options[index]) { input.removeAttribute('aria-activedescendant'); return; }
      options[index].setAttribute('data-active', '');
      input.setAttribute('aria-activedescendant', options[index].id);
      options[index].scrollIntoView({ block: 'nearest' });
    }
    function render(query) {
      var q = fold(query.trim());
      while (list.firstChild) list.removeChild(list.firstChild);
      items = Array.prototype.filter.call(select.options, function (o) {
        return o.value && (!q || fold(text(o)).indexOf(q) !== -1);
      });
      items.forEach(function (o, k) {
        var li = document.createElement('li');
        li.className = 'combobox__option';
        li.id = list.id + '-' + k;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', o.selected ? 'true' : 'false');
        if (o.hasAttribute('translate')) li.setAttribute('translate', o.getAttribute('translate'));
        li.textContent = text(o);
        list.appendChild(li);
      });
      if (!items.length) {
        var empty = document.createElement('li');
        empty.className = 'combobox__empty';
        empty.setAttribute('role', 'option');
        empty.setAttribute('aria-disabled', 'true');
        empty.textContent = t('Sonuç yok');
        list.appendChild(empty);
      }
    }
    function open(query) {
      render(query);
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      var o = chosen();
      highlight(query ? (items.length ? 0 : -1) : items.indexOf(o));
    }
    function close() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      highlight(-1);
    }
    function choose(option) {
      select.value = option.value;
      input.value = text(option);
      input.setCustomValidity('');
      close();
      select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    // Leaving the field: an exact name counts as a choice, anything else is
    // flagged so the form cannot be sent with a half-typed place.
    function settle() {
      var typed = fold(input.value.trim());
      var o = chosen();
      if (!typed) { if (o) { select.value = ''; select.dispatchEvent(new Event('change', { bubbles: true })); } return; }
      if (o && fold(text(o)) === typed) { input.value = text(o); return; }
      var match = Array.prototype.find.call(select.options, function (x) { return x.value && fold(text(x)) === typed; });
      if (match) { choose(match); return; }
      select.value = '';
      input.setCustomValidity(t('Listeden bir seçenek seçin.'));
    }

    input.addEventListener('input', function () { input.setCustomValidity(''); open(input.value); });
    input.addEventListener('click', function () { if (list.hidden) open(''); });
    input.addEventListener('keydown', function (event) {
      var count = items.length;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (list.hidden) { open(''); return; }
        if (!count) return;
        var step = event.key === 'ArrowDown' ? 1 : -1;
        highlight(active < 0 ? (step > 0 ? 0 : count - 1) : Math.min(count - 1, Math.max(0, active + step)));
      } else if (event.key === 'Enter' && !list.hidden) {
        event.preventDefault();
        if (active >= 0 && items[active]) choose(items[active]);
      } else if (event.key === 'Escape' && !list.hidden) {
        event.preventDefault();
        close();
        sync();
      } else if (event.key === 'Tab') {
        if (!list.hidden && active >= 0 && items[active] && input.value.trim()) choose(items[active]);
        close();
      }
    });
    input.addEventListener('blur', function () {
      window.setTimeout(function () {
        if (wrap.contains(document.activeElement)) return;
        close();
        settle();
      }, 0);
    });
    // Keep focus in the field while an option is clicked.
    list.addEventListener('mousedown', function (event) { event.preventDefault(); });
    list.addEventListener('click', function (event) {
      var li = event.target.closest('[role="option"]');
      if (!li || li.getAttribute('aria-disabled') === 'true') return;
      var index = $$('[role="option"]', list).indexOf(li);
      if (items[index]) choose(items[index]);
    });
    select.addEventListener('combobox:sync', sync);
    sync();
  }

  /* ---- 3c. Address: province → district → neighbourhood or village ------
     <div data-address data-address-endpoint="/assets/address"> holds the
     three selects (data-address-city, -district, -place) and the postal code
     line (data-address-postal). Changing the province loads its districts
     (provinces.json, once); changing the district loads its places
     (district/<id>.json); choosing a place shows its postal code. The page
     already lists the chosen province, district and places, so nothing loads
     until the customer changes something. src/address.py, decision 0075. */
  var addressFiles = {};

  function addressJSON(base, path) {
    var url = base.replace(/\/$/, '') + '/' + path;
    if (!addressFiles[url]) {
      addressFiles[url] = fetch(url, { credentials: 'same-origin' }).then(function (response) {
        if (!response.ok) throw new Error(String(response.status));
        return response.json();
      });
      addressFiles[url].catch(function () { delete addressFiles[url]; });
    }
    return addressFiles[url];
  }

  function fillSelect(select, rows, placeholder) {
    while (select.options.length) select.remove(0);
    var first = new Option(placeholder, '');
    first.disabled = true;
    first.selected = true;
    select.add(first);
    rows.forEach(function (row) {
      var option = new Option(row[1], String(row[0]));
      option.setAttribute('translate', 'no');
      if (row.length > 2 && typeof row[2] === 'string' && row[2]) option.setAttribute('data-postal', row[2]);
      select.add(option);
    });
    select.disabled = !rows.length;
    select.dispatchEvent(new CustomEvent('combobox:sync'));
  }

  function mountAddress(group) {
    var base = group.getAttribute('data-address-endpoint') || '/assets/address';
    var city = $('[data-address-city]', group);
    var district = $('[data-address-district]', group);
    var place = $('[data-address-place]', group);
    var postal = $('[data-address-postal]', group);
    var code = $('[data-address-postal-code]', group);
    if (!city || !district || !place) return;
    function showPostal() {
      var o = place.options[place.selectedIndex];
      var value = o && o.value ? o.getAttribute('data-postal') : '';
      if (!postal) return;
      postal.hidden = !value;
      if (value && code) code.textContent = value;
    }
    // A list that cannot load: its parent goes back to empty, so choosing
    // again fires "change" and loads it again (no select is left stuck).
    function failed(parent, child, placeholder) {
      return function () {
        fillSelect(child, [], placeholder);
        parent.value = '';
        parent.dispatchEvent(new CustomEvent('combobox:sync'));
        announce(t('Liste yüklenemedi. Yeniden deneyin.'));
      };
    }
    city.addEventListener('change', function () {
      fillSelect(place, [], t('Önce İlçe Seçin'));
      showPostal();
      if (!city.value) { fillSelect(district, [], t('Önce İl Seçin')); return; }
      fillSelect(district, [], t('Yükleniyor'));
      var asked = city.value;
      addressJSON(base, 'provinces.json').then(function (provinces) {
        if (city.value !== asked) return;
        var province = provinces.find(function (p) { return String(p[0]) === city.value; });
        var rows = province ? province[2] : [];
        fillSelect(district, rows, t('Seçin'));
        announce(t(':count sonuç', { count: rows.length }));
      }).catch(failed(city, district, t('Önce İl Seçin')));
    });
    district.addEventListener('change', function () {
      showPostal();
      if (!district.value) { fillSelect(place, [], t('Önce İlçe Seçin')); showPostal(); return; }
      fillSelect(place, [], t('Yükleniyor'));
      var asked = district.value;
      addressJSON(base, 'district/' + asked + '.json').then(function (rows) {
        if (district.value !== asked) return;
        fillSelect(place, rows, t('Seçin'));
        showPostal();
        announce(t(':count sonuç', { count: rows.length }));
      }).catch(failed(district, place, t('Önce İlçe Seçin')));
    });
    place.addEventListener('change', showPostal);

    /* "Konumumu Kullan" (decision 0106): asked only on this click. The
       browser's position goes to the server (data-address-locate, Laravel
       GET /adres/konum), which answers with our ids; the three lists fill in
       order and the street field takes the focus. Refused or not found: the
       line says so and the lists stay as they were. */
    var locate = $('[data-address-locate]', group);
    var status = $('[data-address-locate-status]', group);
    if (locate) {
      if (!('geolocation' in navigator)) {
        locate.parentNode.hidden = true;
      } else {
        locate.addEventListener('click', function () {
          if (locate.getAttribute('aria-busy') === 'true') return;
          locate.setAttribute('aria-busy', 'true');
          say(t('Konumunuz alınıyor…'));
          navigator.geolocation.getCurrentPosition(function (position) {
            var url = locate.getAttribute('data-address-locate') + '?lat=' + position.coords.latitude.toFixed(5) + '&lng=' + position.coords.longitude.toFixed(5);
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (response) {
              if (!response.ok) throw new Error(String(response.status));
              return response.json();
            }).then(fillFrom).then(function () {
              var found = [place, district, city].map(function (s) { var o = s.options[s.selectedIndex]; return o && o.value ? o.textContent.trim() : ''; });
              say(t('Bulundu: :place, :district / :city. Sokağı ve numarayı yazın.', { place: found[0], district: found[1], city: found[2] }), 'done');
              var street = group.parentNode.querySelector('textarea[autocomplete$="street-address"], input[autocomplete$="street-address"]');
              if (street) street.focus();
            }).catch(function () {
              say(t('Konumunuzdan adres bulunamadı. İl, ilçe ve mahalleyi kendiniz seçin.'), 'error');
            });
          }, function (error) {
            say(error.code === 1 ? t('Konum izni verilmedi. İl, ilçe ve mahalleyi kendiniz seçin.')
              : t('Konumunuz bulunamadı. İl, ilçe ve mahalleyi kendiniz seçin.'), 'error');
          }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
        });
      }
    }
    function say(text, state) {
      if (state || text) locate.removeAttribute('aria-busy');
      if (!state) locate.setAttribute('aria-busy', 'true');
      if (!status) { announce(text); return; }
      status.textContent = text;
      if (state) status.setAttribute('data-state', state); else status.removeAttribute('data-state');
    }
    function pick(select, value) {
      select.value = String(value);
      if (select.value !== String(value)) throw new Error('not listed');
      select.dispatchEvent(new CustomEvent('combobox:sync'));
      // A field the server marked wrong is right now: its error goes.
      var shown = document.getElementById(select.id.replace(/-native$/, '')) || select;
      shown.removeAttribute('aria-invalid');
      var field = shown.closest('.field');
      var message = field && $('.field__message--error', field);
      if (!message) return;
      var described = (shown.getAttribute('aria-describedby') || '').split(' ').filter(function (id) { return id && id !== message.id; });
      if (described.length) shown.setAttribute('aria-describedby', described.join(' '));
      else shown.removeAttribute('aria-describedby');
      message.remove();
    }
    function fillFrom(ids) {
      pick(city, ids.city);
      return addressJSON(base, 'provinces.json').then(function (provinces) {
        var province = provinces.find(function (p) { return String(p[0]) === String(ids.city); });
        fillSelect(district, province ? province[2] : [], t('Seçin'));
        pick(district, ids.district);
        return addressJSON(base, 'district/' + ids.district + '.json');
      }).then(function (rows) {
        fillSelect(place, rows, t('Seçin'));
        pick(place, ids.place);
        showPostal();
      });
    }
  }

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.address = function (scope) {
    each(scope, 'select[data-combobox]', 'combobox', mountCombobox);
    each(scope, '[data-address]', 'address', mountAddress);
  };
})();
