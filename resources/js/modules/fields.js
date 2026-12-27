/*
 * Form helpers: password strength, phone grouping, file drop zone,
 * engraving and label preview, resend countdown, T.C. kimlik / vergi no,
 * one-time code paste, card number and expiry grouping with the card
 * brand, field errors of a novalidate form (each under its
 * field, decision 0105), the gift card that follows its form.
 * The listeners are delegated on document, so they are added once.
 * Loaded by js/enhance.js the first time a page needs it; uses its helpers
 * (window.Enhance) and its English strings (t). Strings here are collected
 * into enhance.js's STRINGS block by tools/build.py.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, t = E.t;

  /* ---- Password strength: length first, no forced symbols ------------------ */
  function passwordScore(value) {
    if (!value) return 0;
    if (value.length < 8) return 1;
    var kinds = [/[a-zçğıöşü]/, /[A-ZÇĞİÖŞÜ]/, /\d/, /[^\wçğıöşüÇĞİÖŞÜ]/].filter(function (re) { return re.test(value); }).length;
    if (value.length >= 12 || (value.length >= 10 && kinds >= 3)) return 3;
    return 2;
  }
  var strengthTimer = 0;
  document.addEventListener('input', function (event) {
    var input = event.target;
    var box = input.id && input.tagName === 'INPUT' ? $('[data-password-strength="' + input.id + '"]') : null;
    if (!box) return;
    var score = passwordScore(input.value);
    box.hidden = !input.value;
    box.setAttribute('data-score', String(score));
    clearTimeout(strengthTimer);
    strengthTimer = setTimeout(function () {
      var text = $('[data-password-strength-text]', box);
      if (!text) return;
      text.textContent = score === 1 ? t('Şifre gücü: Zayıf. En az 8 karakter olmalı.')
        : score === 2 ? t('Şifre gücü: Orta. Daha uzun bir şifre daha güvenli.')
        : score === 3 ? t('Şifre gücü: Güçlü.') : '';
    }, 400);
  });

  /* ---- Phone: Turkish mobile grouped on leaving the field ------------------
     "5320000000" becomes "532 000 00 00"; ten digits starting with 5, or the
     field says so. Other countries are left as typed. */
  function checkPhone(input) {
    var country = input.parentNode && $('.phone-input__country', input.parentNode);
    if (country && country.value !== 'TR') { input.setCustomValidity(''); return; }
    var digits = input.value.replace(/\D/g, '').replace(/^(90|0)(?=5\d{9}$)/, '');
    if (!digits) { input.setCustomValidity(''); return; }
    if (/^5\d{9}$/.test(digits)) {
      input.value = digits.replace(/^(\d{3})(\d{3})(\d{2})(\d{2})$/, '$1 $2 $3 $4');
      input.setCustomValidity('');
    } else {
      input.setCustomValidity(t('Cep telefonu 10 haneli olmalı ve 5 ile başlamalı. Örnek: 532 000 00 00'));
    }
  }
  document.addEventListener('focusout', function (event) {
    var input = event.target;
    if (input.matches && input.matches('input[data-phone]')) checkPhone(input);
  });
  document.addEventListener('input', function (event) {
    var input = event.target;
    if (input.matches && input.matches('input[data-phone]')) input.setCustomValidity('');
  });
  document.addEventListener('change', function (event) {
    var select = event.target;
    if (!select.classList || !select.classList.contains('phone-input__country')) return;
    var input = select.parentNode && $('input[data-phone]', select.parentNode);
    if (input) checkPhone(input);
  });

  /* ---- Country picker: flag and code, a searchable list (decision 0103) ----
     The country select of a phone field becomes a button with the flag and
     the code; it opens a list of flags, country names in the page's
     language (Intl.DisplayNames) and codes. Typing filters by name, code
     or ISO letters. The often used countries come first (data-often), the
     rest A to Z. The select stays in the form, hidden, and gets the value
     and a change event, so validation and Livewire see it. Pasting
     "+49 151 …" into the number picks Germany and keeps the rest. */
  var FLAGS = '/assets/flags.svg#';
  var pickerCount = 0;
  function regionNames() {
    try { return new Intl.DisplayNames([document.documentElement.lang || 'tr'], { type: 'region' }); } catch (e) { return null; }
  }
  function svgUse(cls, href) {
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', cls);
    svg.setAttribute('aria-hidden', 'true');
    var use = document.createElementNS(ns, 'use');
    use.setAttribute('href', href);
    svg.appendChild(use);
    return svg;
  }
  function fold(text) {
    return String(text).toLocaleLowerCase('tr').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i');
  }
  function mountPicker(select) {
    if (select.hasAttribute('data-picker')) return;
    select.setAttribute('data-picker', '');
    var group = select.parentNode;
    var number = $('input', group);
    var names = regionNames();
    var id = 'country-' + (++pickerCount);
    var countries = Array.prototype.map.call(select.options, function (o) {
      var name = (names && names.of(o.value)) || o.value;
      return { code: o.value, dial: o.getAttribute('data-dial') || '', name: name, often: o.hasAttribute('data-often') };
    });
    var rest = countries.filter(function (c) { return !c.often; })
      .sort(function (a, b) { return a.name.localeCompare(b.name, document.documentElement.lang || 'tr'); });
    countries = countries.filter(function (c) { return c.often; }).concat(rest);

    var wrap = document.createElement('div');
    wrap.className = 'country-picker';
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'country-picker__button';
    button.setAttribute('aria-haspopup', 'listbox');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-controls', id + '-panel');
    var flag = svgUse('flag', '');
    var dial = document.createElement('span');
    dial.className = 'country-picker__dial';
    button.appendChild(flag);
    button.appendChild(dial);
    button.appendChild(svgUse('icon icon--sm', '/assets/icons.svg#chevron-down'));

    var panel = document.createElement('div');
    panel.className = 'country-picker__panel';
    panel.id = id + '-panel';
    panel.hidden = true;
    var search = document.createElement('input');
    search.className = 'input';
    search.type = 'search';
    search.autocomplete = 'off';
    search.setAttribute('role', 'combobox');
    search.setAttribute('aria-expanded', 'true');
    search.setAttribute('aria-autocomplete', 'list');
    search.setAttribute('aria-controls', id + '-list');
    search.setAttribute('aria-label', t('Ülke ara'));
    search.placeholder = t('Ülke ya da kod ara');
    var list = document.createElement('ul');
    list.className = 'country-picker__list';
    list.id = id + '-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', t('Ülkeler'));
    panel.appendChild(search);
    panel.appendChild(list);
    wrap.appendChild(button);
    wrap.appendChild(panel);
    group.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.hidden = true;
    select.tabIndex = -1;

    var shown = [];
    var active = -1;
    function current() {
      return countries.find(function (c) { return c.code === select.value; }) || countries[0];
    }
    function paint() {
      var c = current();
      flag.firstChild.setAttribute('href', FLAGS + c.code.toLowerCase());
      dial.textContent = '+' + c.dial;
      button.setAttribute('aria-label', t('Ülke kodu: :name +:dial', { name: c.name, dial: c.dial }));
    }
    function render(query) {
      var q = fold(query.trim().replace(/^\+/, ''));
      shown = countries.filter(function (c) {
        return !q || fold(c.name).indexOf(q) !== -1 || c.dial.indexOf(q) === 0 || fold(c.code) === q;
      });
      list.textContent = '';
      shown.forEach(function (c, k) {
        if (!q && k > 0 && shown[k - 1].often && !c.often) {
          var hr = document.createElement('li');
          hr.className = 'country-picker__divider';
          hr.setAttribute('role', 'separator');
          list.appendChild(hr);
        }
        var li = document.createElement('li');
        li.className = 'country-picker__option';
        li.id = id + '-' + c.code;
        li.setAttribute('role', 'option');
        li.setAttribute('aria-selected', String(c.code === select.value));
        li.setAttribute('data-index', String(k));
        li.appendChild(svgUse('flag', FLAGS + c.code.toLowerCase()));
        var name = document.createElement('span');
        name.className = 'country-picker__name';
        name.textContent = c.name;
        var code = document.createElement('span');
        code.className = 'country-picker__code';
        code.textContent = '+' + c.dial;
        li.appendChild(name);
        li.appendChild(code);
        list.appendChild(li);
      });
      if (!shown.length) {
        var empty = document.createElement('li');
        empty.className = 'country-picker__empty';
        empty.textContent = t('Bu adla ya da kodla bir ülke yok.');
        list.appendChild(empty);
      }
      highlight(q ? 0 : Math.max(0, shown.indexOf(current())));
    }
    function highlight(index) {
      $$('[role="option"]', list).forEach(function (li) { li.removeAttribute('data-active'); });
      active = shown.length ? Math.max(0, Math.min(index, shown.length - 1)) : -1;
      if (active < 0) { search.removeAttribute('aria-activedescendant'); return; }
      var li = $('#' + id + '-' + shown[active].code, list);
      li.setAttribute('data-active', '');
      search.setAttribute('aria-activedescendant', li.id);
      li.scrollIntoView({ block: 'nearest' });
    }
    function open() {
      panel.hidden = false;
      button.setAttribute('aria-expanded', 'true');
      search.value = '';
      render('');
      search.focus();
    }
    function close(focusButton) {
      if (panel.hidden) return;
      panel.hidden = true;
      button.setAttribute('aria-expanded', 'false');
      if (focusButton) button.focus();
    }
    function choose(c, focusNumber) {
      var changed = select.value !== c.code;
      select.value = c.code;
      paint();
      close(!focusNumber);
      if (focusNumber && number) number.focus();
      if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
    }
    button.addEventListener('click', function () { if (panel.hidden) open(); else close(true); });
    button.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(); }
    });
    search.addEventListener('input', function () { render(search.value); });
    search.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown') { event.preventDefault(); highlight(active + 1); }
      else if (event.key === 'ArrowUp') { event.preventDefault(); highlight(active - 1); }
      else if (event.key === 'Home') { event.preventDefault(); highlight(0); }
      else if (event.key === 'End') { event.preventDefault(); highlight(shown.length - 1); }
      else if (event.key === 'Enter') { event.preventDefault(); if (active >= 0) choose(shown[active], true); }
      else if (event.key === 'Escape') { event.preventDefault(); close(true); }
      else if (event.key === 'Tab') { close(false); }
    });
    list.addEventListener('mousedown', function (event) { event.preventDefault(); });
    list.addEventListener('click', function (event) {
      var li = event.target.closest('[role="option"]');
      if (li) choose(shown[Number(li.getAttribute('data-index'))], true);
    });
    document.addEventListener('pointerdown', function (event) {
      if (!panel.hidden && !wrap.contains(event.target)) close(false);
    });
    // "+49 151 2345678" or "0049…" pasted into the number: the longest code
    // that matches picks the country; the number keeps the rest.
    if (number) number.addEventListener('input', function () {
      var m = number.value.match(/^\s*(?:\+|00)(\d{1,4})/);
      if (!m) return;
      var digits = number.value.replace(/^\s*(?:\+|00)/, '').replace(/\D/g, '');
      var hit = null;
      countries.forEach(function (c) {
        if (digits.indexOf(c.dial) === 0 && (!hit || c.dial.length > hit.dial.length || (c.dial === hit.dial && c.code === select.value))) hit = c;
      });
      if (!hit || digits.length <= hit.dial.length) return;
      number.value = digits.slice(hit.dial.length);
      if (hit.code !== select.value) { select.value = hit.code; paint(); select.dispatchEvent(new Event('change', { bubbles: true })); }
    });
    paint();
  }

  /* ---- Drop zone: the file area lights up while files are dragged over ----- */
  ['dragenter', 'dragover'].forEach(function (type) {
    document.addEventListener(type, function (event) {
      var zone = event.target.closest && event.target.closest('.file-input');
      if (zone) zone.setAttribute('data-dragging', '');
    });
  });
  ['dragleave', 'drop'].forEach(function (type) {
    document.addEventListener(type, function (event) {
      var zone = event.target.closest && event.target.closest('.file-input');
      if (zone && (type === 'drop' || !zone.contains(event.relatedTarget))) zone.removeAttribute('data-dragging');
    });
  });
  document.addEventListener('change', function (event) {
    var input = event.target;
    if (!input.classList || !input.classList.contains('file-input__control')) return;
    var text = $('.file-input__text', input.parentNode);
    if (!text) return;
    if (!text.hasAttribute('data-original')) text.setAttribute('data-original', text.textContent);
    var count = input.files ? input.files.length : 0;
    text.textContent = count ? t(':count dosya seçildi', { count: count }) : text.getAttribute('data-original');
    listFiles(input);
  });

  /* ---- Chosen files: listed under the area, a picture with its thumbnail;
     the button takes one file out of the field (nothing is uploaded yet). ---- */
  function fileSize(bytes) {
    var mb = bytes / 1048576;
    var value = mb >= 1 ? Math.round(mb * 10) / 10 : Math.max(1, Math.round(bytes / 1024));
    return value.toLocaleString(document.documentElement.lang) + '\u00a0' + (mb >= 1 ? 'MB' : 'KB');
  }
  function listFiles(input) {
    var zone = input.closest('.file-input');
    var list = zone.nextElementSibling;
    if (!list || !list.hasAttribute('data-file-preview')) {
      list = document.createElement('ul');
      list.className = 'file-list';
      list.setAttribute('role', 'list');
      list.setAttribute('data-file-preview', '');
      zone.after(list);
    }
    $$('img', list).forEach(function (img) { URL.revokeObjectURL(img.src); });
    var files = Array.from(input.files || []);
    list.hidden = !files.length;
    list.replaceChildren.apply(list, files.map(function (file, index) {
      var row = document.createElement('li');
      row.className = 'file-list__item';
      var picture = /^image\/(jpeg|png|webp|gif|avif)$/.test(file.type);
      if (picture) {
        var img = document.createElement('img');
        img.className = 'file-list__thumb';
        img.alt = '';
        img.src = URL.createObjectURL(file);
        row.append(img);
      }
      var body = document.createElement('span');
      body.className = 'file-list__body';
      var name = document.createElement('span');
      name.className = 'file-list__name';
      name.textContent = file.name;
      var meta = document.createElement('span');
      meta.className = 'file-list__meta';
      meta.textContent = fileSize(file.size);
      body.append(name, meta);
      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'icon-button icon-button--sm file-list__remove';
      remove.setAttribute('aria-label', t(':name dosyasını kaldır', { name: file.name }));
      remove.innerHTML = '<svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#close"/></svg>';
      remove.addEventListener('click', function () {
        var rest = new DataTransfer();
        files.forEach(function (other, i) { if (i !== index) rest.items.add(other); });
        input.files = rest.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        input.focus();
      });
      row.append(body, remove);
      return row;
    }));
  }

  /* ---- Engraving preview: the label text as it will be printed ------------ */
  function engrave(field) {
    var preview = $('[data-engrave-preview]', field.closest('.personalize') || document);
    if (preview) preview.textContent = field.value.trim() || preview.getAttribute('data-placeholder');
  }
  document.addEventListener('input', function (event) {
    var field = event.target.closest && event.target.closest('[data-engrave]');
    if (field) engrave(field);
  });

  /* ---- Personal label: the style shown on the jar --------------------------- */
  document.addEventListener('change', function (event) {
    var input = event.target;
    if (input.name !== 'label_style' || !input.checked) return;
    var preview = $('.label-preview');
    if (preview) preview.setAttribute('data-style', input.value);
  });

  // Countdown: <button disabled data-countdown="42" data-countdown-label="Tekrar Gönder">
  // shows "Tekrar Gönder (42 sn.)" and enables itself at zero. Without JS the
  // server renders the remaining time and a reload updates it.
  var countdowns = new WeakMap();
  function mountCountdown(button) {
    var value = button.getAttribute('data-countdown');
    var running = countdowns.get(button);
    if (running && running.value === value && button.disabled) return;
    if (running) window.clearInterval(running.timer);
    if (!button.disabled) { countdowns.delete(button); return; }
    var left = Number(value);
    var label = button.getAttribute('data-countdown-label') || button.textContent;
    var timer = window.setInterval(function () {
      left -= 1;
      if (!button.isConnected) { window.clearInterval(timer); return; }
      if (left > 0) {
        button.textContent = label + ' ' + t('(:seconds sn.)', { seconds: left });
        return;
      }
      window.clearInterval(timer);
      countdowns.delete(button);
      button.textContent = label;
      button.disabled = false;
    }, 1000);
    countdowns.set(button, { value: value, timer: timer });
  }

  // Check digits: data-validate="national-id" (T.C. kimlik no, 11 digits) or
  // "tax-id" (vergi kimlik no, 10 digits, or a sole trader's 11-digit
  // national id). A wrong number is reported by the browser on submit; the
  // server checks the same rule (app/Rules/NationalId.php, TaxId.php).
  // An empty field is left to required / optional.
  function nationalId(value) {
    if (!/^[1-9]\d{10}$/.test(value)) return false;
    var d = value.split('').map(Number);
    var odd = d[0] + d[2] + d[4] + d[6] + d[8];
    var even = d[1] + d[3] + d[5] + d[7];
    var sum = 0;
    for (var i = 0; i < 10; i++) sum += d[i];
    return ((odd * 7 - even) % 10 + 10) % 10 === d[9] && sum % 10 === d[10];
  }
  function taxId(value) {
    if (/^\d{11}$/.test(value)) return nationalId(value);
    if (!/^\d{10}$/.test(value)) return false;
    var sum = 0;
    for (var i = 0; i < 9; i++) {
      var step = (Number(value[i]) + 9 - i) % 10;
      var part = (step * Math.pow(2, 9 - i)) % 9;
      sum += step !== 0 && part === 0 ? 9 : part;
    }
    return (10 - (sum % 10)) % 10 === Number(value[9]);
  }
  var VALIDATORS = {
    'national-id': [nationalId, 'Geçerli bir T.C. kimlik numarası girin.'],
    'tax-id': [taxId, 'Geçerli bir vergi numarası girin.'],
  };
  function validate(input) {
    var rule = VALIDATORS[input.getAttribute('data-validate')];
    if (!rule) return;
    var value = input.value.replace(/\s+/g, '');
    input.setCustomValidity(value === '' || rule[0](value) ? '' : t(rule[1]));
  }
  document.addEventListener('input', function (event) {
    if (event.target.matches && event.target.matches('[data-validate]')) validate(event.target);
  });

  /* ---- One-time code: digits only, pasted whole ---------------------------
     A code is pasted as it was written ("123 456", "123-456", "Kodunuz:
     123456"); maxlength would cut it before the digits are picked out, so
     the paste is read here and the field gets its digits. Letters typed by
     mistake drop out. The code is not sent by itself: the customer presses
     the button. */
  var CODE = 'input[autocomplete="one-time-code"]';
  function codeDigits(input, text) {
    var max = parseInt(input.getAttribute('maxlength'), 10) || 6;
    return text.replace(/\D/g, '').slice(0, max);
  }
  document.addEventListener('paste', function (event) {
    var input = event.target;
    if (!input.matches || !input.matches(CODE) || !event.clipboardData) return;
    var digits = codeDigits(input, event.clipboardData.getData('text'));
    if (!digits) return;
    event.preventDefault();
    input.value = digits;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  });
  document.addEventListener('input', function (event) {
    var input = event.target;
    if (!input.matches || !input.matches(CODE)) return;
    var digits = codeDigits(input, input.value);
    if (digits !== input.value) input.value = digits;
  });

  /* ---- Card number and expiry: grouped as they are typed -----------------
     The number keeps digits only, in fours (American Express 4-6-5), at most
     19 digits, and the caret stays after the digit just typed. Its first
     digits name the brand: the mark at the field's end and the accepted
     cards list (card-brand--detected, its hidden text "…, kart numaranızdan
     tanındı.") follow. The expiry reads "AA / YY". With the payment
     provider's hosted fields (iyzico / PayTR) the provider does this and
     the look stays the same. */
  var CARD_BRANDS = [['AMEX', /^3[47]/], ['TROY', /^(9792|65)/], ['VISA', /^4/],
    ['MC', /^(5[1-5]|222[1-9]|22[3-9]\d|2[3-6]\d\d|27[01]\d|2720)/]];
  function cardBrand(digits) {
    for (var i = 0; i < CARD_BRANDS.length; i++) if (CARD_BRANDS[i][1].test(digits)) return CARD_BRANDS[i][0];
    return '';
  }
  function brandNote(brand) {
    return brand === 'VISA' ? t('Visa, kart numaranızdan tanındı.')
      : brand === 'MC' ? t('Mastercard, kart numaranızdan tanındı.')
      : brand === 'TROY' ? t('Troy, kart numaranızdan tanındı.')
      : t('American Express, kart numaranızdan tanındı.');
  }
  function showBrand(input, brand) {
    var box = input.closest('[data-payment-fields]');
    if (!box) return;
    var mark = $('.input-group__brand', box);
    if (mark) {
      var own = brand && $('.card-brands > [data-card-brand="' + brand + '"] .card-brand__mark', box);
      mark.classList.toggle('card-brand--mark', !!own);
      mark.replaceChildren(own ? own.cloneNode(true) : '');
    }
    $$('.card-brands > .card-brand', box).forEach(function (item) {
      var hidden = $('.visually-hidden', item);
      if (!hidden) return;
      // The hidden text is the name, or the name and ", … tanındı.".
      var on = !!brand && item.getAttribute('data-card-brand') === brand;
      item.classList.toggle('card-brand--detected', on);
      hidden.textContent = on ? brandNote(brand) : hidden.textContent.split(',')[0];
    });
  }
  // The card's programme and instalments (decision 0148). The first six
  // digits (the BIN, never the card number) go to the fieldset's
  // data-bin-url (?bin=); the answer, {program, counts}, names the programme
  // above the list and keeps only the counts the card allows. A card whose
  // programme is unknown, or an answer that fails, leaves every count.
  var binAsked = '';
  function lookupProgram(input, digits) {
    var form = input.closest('form');
    var box = form && $('.installments[data-bin-url]', form);
    if (!box) return;
    var bin = digits.length >= 6 ? digits.slice(0, 6) : '';
    if (bin === binAsked) return;
    binAsked = bin;
    function show(program, counts) {
      var line = $('.installments__program', box);
      if (!line && program) {
        line = document.createElement('p');
        line.className = 'installments__program';
        box.insertBefore(line, $('.installment-list', box));
      }
      if (line) {
        line.textContent = program || '';
        line.hidden = !program;
      }
      var picked = $('input[name="installments"]:checked', box);
      $$('.installment', box).forEach(function (item) {
        var radio = $('input[name="installments"]', item);
        item.hidden = !!counts && counts.indexOf(parseInt(radio.value, 10)) < 0;
      });
      if (picked && picked.closest('.installment').hidden) {
        var first = $$('.installment', box).filter(function (item) { return !item.hidden; })[0];
        var radio = first && $('input[name="installments"]', first);
        if (radio) {
          radio.checked = true;
          radio.dispatchEvent(new Event('change', { bubbles: true }));
        }
      }
    }
    if (!bin) { show('', null); return; }
    fetch(box.getAttribute('data-bin-url') + '?bin=' + bin, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (response) { if (!response.ok) throw new Error(String(response.status)); return response.json(); })
      .then(function (answer) { if (bin === binAsked) show(answer.program, answer.counts); })
      .catch(function () { if (bin === binAsked) show('', null); });
  }
  document.addEventListener('input', function (event) {
    var input = event.target;
    if (!input.matches) return;
    if (input.matches('[data-payment-field="number"]')) {
      var caret = input.selectionStart === null ? input.value.length : input.selectionStart;
      var before = input.value.slice(0, caret).replace(/\D/g, '').length;
      var digits = input.value.replace(/\D/g, '').slice(0, 19);
      var brand = cardBrand(digits);
      if (brand === 'AMEX') digits = digits.slice(0, 15);
      var value = brand === 'AMEX'
        ? [digits.slice(0, 4), digits.slice(4, 10), digits.slice(10)].filter(Boolean).join(' ')
        : digits.replace(/(\d{4})(?=\d)/g, '$1 ');
      if (value !== input.value) {
        input.value = value;
        var pos = 0;
        for (var seen = 0; pos < value.length && seen < before; pos++) if (/\d/.test(value.charAt(pos))) seen++;
        if (document.activeElement === input) input.setSelectionRange(pos, pos);
      }
      showBrand(input, brand);
      lookupProgram(input, digits);
    } else if (input.matches('[data-payment-field="expiry"]')) {
      var d = input.value.replace(/\D/g, '').slice(0, 4);
      if (d.length === 1 && d > '1') d = '0' + d;
      var removing = /^delete/.test(event.inputType || '');
      var text = d.length > 2 || (d.length === 2 && !removing) ? d.slice(0, 2) + ' / ' + d.slice(2) : d;
      if (text !== input.value) input.value = text;
    }
  });

  /* ---- Field errors: on submit, each under its field (decision 0105) ------
     A long form with novalidate (checkout, the payment link) is checked here
     before it is sent, the way the server will check it: every invalid
     field gets its own message under it (aria-invalid, aria-describedby),
     nothing is summed up on top, and the first one takes the focus. Fields
     of a hidden panel are not required (data-required-if), so only what the
     customer sees counts. A message, the server's too, goes as soon as its
     field is right. The server still checks everything. */
  function errorText(control) {
    var v = control.validity;
    if (v.customError) return control.validationMessage;
    // data-error: the field's own words for "missing", as the server says
    // them ("Devam etmek için sözleşmeleri onaylayın.").
    if (v.valueMissing && control.hasAttribute('data-error')) return control.getAttribute('data-error');
    if (v.valueMissing) {
      if (control.type === 'checkbox') return t('Devam etmek için onaylayın.');
      if (control.tagName === 'SELECT' || control.getAttribute('role') === 'combobox') return t('Listeden bir seçenek seçin.');
      return t('Bu alanı doldurun.');
    }
    if (v.typeMismatch && control.type === 'email') return t('E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com');
    return t('Bu alanı kontrol edin.');
  }
  function errorId(control) {
    return (control.id || control.name || 'field').replace(/[^\w-]/g, '-') + '-error';
  }
  function clearError(control) {
    var field = control.closest('.field');
    var message = field && $('.field__message--error', field);
    control.removeAttribute('aria-invalid');
    if (!message) return;
    var ids = (control.getAttribute('aria-describedby') || '').split(' ').filter(function (id) { return id && id !== message.id; });
    if (ids.length) control.setAttribute('aria-describedby', ids.join(' '));
    else control.removeAttribute('aria-describedby');
    message.remove();
  }
  function showError(control, text) {
    var field = control.closest('.field');
    if (!field) return;
    var message = $('.field__message--error', field);
    if (!message) {
      message = document.createElement('span');
      message.className = 'field__message field__message--error';
      message.id = errorId(control);
      var sprite = $('use[href*="icons.svg#"]');
      message.appendChild(svgUse('icon', (sprite ? sprite.getAttribute('href').split('#')[0] : '/assets/icons.svg') + '#alert'));
      message.appendChild(document.createTextNode(''));
      // Under the control, before a suggestion or a counter.
      var after = $('.field__suggestion, .field__counter', field);
      field.insertBefore(message, after && after.parentNode === field ? after : null);
    }
    // An example number ("532 000 00 00") never breaks across lines.
    message.lastChild.textContent = text.replace(/(\d) (?=\d)/g, '$1\u00a0');
    control.setAttribute('aria-invalid', 'true');
    var ids = (control.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
    if (ids.indexOf(message.id) === -1) control.setAttribute('aria-describedby', ids.concat(message.id).join(' '));
  }
  function shown(control) {
    return !control.disabled && control.type !== 'hidden' && !control.hidden && control.getClientRects().length > 0;
  }
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.noValidate || event.defaultPrevented || (event.submitter && event.submitter.formNoValidate)) return;
    var first = null;
    Array.prototype.forEach.call(form.elements, function (control) {
      if (!control.willValidate || !shown(control)) return;
      if (control.checkValidity()) { if (control.getAttribute('aria-invalid') === 'true') clearError(control); return; }
      showError(control, errorText(control));
      if (!first) first = control;
    });
    if (!first) return;
    event.preventDefault();
    first.focus({ preventScroll: true });
    first.scrollIntoView({ block: 'center', behavior: E.scrollBehavior() });
  }, true);
  // Changed and right now: the message goes (a searchable list reports the
  // change on its hidden select; its message sits on the visible field).
  // Leaving the field by pressing a button: the message waits for the
  // release, or the form would move up under the pointer and the press
  // would miss “Gönder”.
  var pressed = false;
  var waiting = [];
  function release() {
    setTimeout(function () {
      pressed = false;
      waiting.splice(0).forEach(function (control) { if (control.checkValidity()) clearError(control); });
    }, 0);
  }
  document.addEventListener('pointerdown', function () { pressed = true; }, true);
  document.addEventListener('pointerup', release, true);
  document.addEventListener('pointercancel', release, true);
  document.addEventListener('change', function (event) {
    var control = event.target;
    if (control.matches && control.matches('select[data-combobox]')) control = document.getElementById(control.id.replace(/-native$/, '')) || control;
    if (!control.matches || !control.matches('[aria-invalid="true"]')) return;
    if (pressed) { waiting.push(control); return; }
    if (control.checkValidity()) clearError(control);
  });

  window.EnhanceModules = window.EnhanceModules || {};
  // Delegated listeners above cover every form. On mount, a label text typed
  // before this file arrived (or restored by the back button) is shown, a
  // number typed meanwhile is checked, and countdowns start.
  // Checkout total (decision 0105). form[data-checkout] carries the order
  // total (data-base), the transfer discount rate and the cash on delivery
  // fee; each instalment radio its plan's total (data-total), the points
  // switch its value (data-points-value). On every change the summary rows
  // [data-checkout-row], every [data-checkout-total] and the submit text
  // [data-checkout-submit] follow; the server computes the same again.
  // ?payment_method=bank_transfer|cash_on_delivery|card preselects a method
  // (the payment-failed page): the same code as the radio's value, in both
  // languages. Laravel checks it the same way: old('payment_method',
  // request('payment_method')).
  function round(value) { return Math.round(value * 100) / 100; }
  function mountCheckout(form) {
    if (form.hasAttribute('data-checkout-ready')) return;
    form.setAttribute('data-checkout-ready', '');
    var base = parseFloat(form.getAttribute('data-base'));
    var rate = parseFloat(form.getAttribute('data-transfer-rate')) || 0;
    var fee = parseFloat(form.getAttribute('data-cod-fee')) || 0;
    var money = E.money;
    var methods = form.elements.payment_method;
    var preset = new URLSearchParams(window.location.search).get('payment_method');
    if (preset && methods) {
      var radio = Array.prototype.find.call(form.querySelectorAll('input[name="payment_method"]'),
        function (input) { return input.value === preset; });
      if (radio) radio.checked = true;
    }
    function setRow(name, value, sign) {
      $$('[data-checkout-row="' + name + '"]').forEach(function (row) {
        row.hidden = !value;
        var dd = $('dd', row);
        if (dd) dd.textContent = value ? sign + money(value, true) : '';
      });
    }
    // The card label is the button's own ("Siparişi Onayla ve Öde", "Öde");
    // the other methods confirm without paying now.
    var submit = $('[data-checkout-submit]', form);
    var cardLabel = submit ? submit.textContent.split(' · ')[0] : '';
    var last = '';
    function update(event) {
      var method = methods ? methods.value : 'card';
      var points = $('input[name="use_points"]', form);
      var off = points && points.checked ? parseFloat(points.getAttribute('data-points-value')) : 0;
      var goods = round(base - off);
      var plan = $('input[name="installments"]:checked', form);
      var ratio = method === 'card' && plan ? parseFloat(plan.getAttribute('data-total')) / base : 1;
      // Each plan's total and monthly amount follow the points.
      $$('input[name="installments"]', form).forEach(function (input) {
        var label = input.closest('.installment__label');
        var count = parseInt(input.value, 10);
        var total = round(goods * parseFloat(input.getAttribute('data-total')) / base);
        var totalEl = $('.installment__total', label);
        var monthly = $('.installment__monthly', label);
        if (totalEl) totalEl.textContent = money(total, true);
        if (monthly && count > 1) monthly.textContent = count + ' × ' + money(round(total / count), true);
      });
      var interest = round(goods * ratio - goods);
      var transfer = method === 'bank_transfer' ? round(goods * rate) : 0;
      var cod = method === 'cash_on_delivery' ? fee : 0;
      var carrier = $('input[name="shipping_method"]:checked', form);
      var ship = carrier ? parseFloat(carrier.getAttribute('data-fee')) || 0 : 0;
      $$('[data-checkout-shipping]').forEach(function (el) { el.textContent = ship ? money(ship, true) : t('Ücretsiz'); });
      var total = round(goods + interest - transfer + cod + ship);
      setRow('points', off, '−');
      setRow('transfer', transfer, '−');
      setRow('interest', interest, '');
      setRow('cod', cod, '');
      var text = money(total, true);
      $$('[data-checkout-total]').forEach(function (el) { el.textContent = text; });
      if (submit) submit.textContent = (method === 'card' ? cardLabel : t('Siparişi Onayla')) + ' · ' + text;
      if (event && text !== last) E.announce(t('Toplam: :total', { total: text }));
      last = text;
    }
    form.addEventListener('change', update);
    update();
  }

  // Cart (form[data-cart], decision 0110): every line's total, the
  // summary, the free shipping meter and the header count follow the
  // quantities and "Puanlarımı kullan". Laravel: the same figures come back
  // from the server (Livewire); this keeps the page honest until they do.
  function mountCart(form) {
    if (form.hasAttribute('data-cart-ready')) return;
    form.setAttribute('data-cart-ready', '');
    var money = E.money;
    var free = parseFloat(form.getAttribute('data-free-shipping')) || 0;
    var fee = parseFloat(form.getAttribute('data-shipping-fee')) || 0;
    var last = '';
    function setRow(name, text) {
      $$('[data-cart-row="' + name + '"]').forEach(function (row) {
        row.hidden = !text;
        var dd = $('dd', row);
        if (dd && text) dd.textContent = text;
      });
    }
    function update(event) {
      var subtotal = 0;
      var discount = 0;
      var count = 0;
      $$('[data-cart-line]', form).forEach(function (line) {
        var input = $('.quantity__input', line);
        var qty = Math.max(0, parseInt(input && input.value, 10) || 0);
        var unit = parseFloat(line.getAttribute('data-unit-price'));
        var rate = parseFloat(line.getAttribute('data-discount-rate')) || 0;
        var sum = round(unit * qty);
        subtotal += sum;
        discount += round(sum * rate);
        count += qty;
        var totalEl = $('[data-line-total]', line);
        if (totalEl) totalEl.textContent = money(sum, true);
        var approxEl = $('[data-line-approx]', line);
        if (approxEl) approxEl.textContent = E.approx(sum);
        var unitEl = $('[data-line-unit]', line);
        if (unitEl) {
          unitEl.hidden = qty < 2;
          unitEl.textContent = qty + ' × ' + money(unit, true);
        }
      });
      subtotal = round(subtotal);
      discount = round(discount);
      var goods = round(subtotal - discount);
      var shipping = goods >= free ? 0 : fee;
      var points = form.elements.use_points;
      var off = points && points.checked ? Math.min(parseFloat(points.getAttribute('data-points-value')), round(goods / 2)) : 0;
      var total = round(goods - off + shipping);
      setRow('subtotal', money(subtotal, true));
      setRow('discount', discount ? '−' + money(discount, true) : '');
      setRow('points', off ? '−' + money(off, true) : '');
      setRow('shipping', shipping ? money(shipping, true) : t('Ücretsiz'));
      var text = money(total, true);
      $$('[data-cart-total]').forEach(function (el) { el.textContent = text; });
      $$('[data-cart-approx]').forEach(function (el) { el.textContent = E.approx(total); });
      $$('[data-cart-count]').forEach(function (el) { el.textContent = String(count); });
      $$('a[href$="/cart.html"] .badge--count').forEach(function (el) { el.textContent = String(count); });
      var meter = $('[data-shipping-meter]');
      if (meter && free) {
        var left = round(free - goods);
        var bar = $('progress', meter);
        var line = $('[data-meter-text]', meter);
        meter.classList.toggle('progress--complete', left <= 0);
        if (bar) {
          bar.max = free;
          bar.value = Math.min(free, Math.max(0, goods));
          bar.textContent = '%' + Math.round(bar.value / free * 100);
        }
        if (line) {
          line.innerHTML = left <= 0 ? '<strong>' + t('Kargo ücretsiz.') + '</strong>'
            : t('Ücretsiz kargo için :amount daha ekleyin.', { amount: '<strong>' + money(left, true) + '</strong>' });
        }
      }
      if (event && text !== last) E.announce(t('Toplam: :total', { total: text }));
      last = text;
    }
    // The points box sits outside the form (form="cart-form"): listen on
    // the document and keep to this form's controls.
    document.addEventListener('change', function (event) {
      if (event.target.form === form) update(event);
    });
    update();
  }

  /* ---- Gift card: form[data-gift-card] (decision 0123) -------------------
     The card beside the form follows it: the amount (a chosen one or the
     one typed), who it is for, the expiry two years from the purchase day (today).
     The summary under it repeats the recipient, the day it goes, until
     when it lasts and the note; a row not filled in yet is data-empty.
     The server renders the first state; Livewire may re-render it, this
     keeps it right in between. Here, not in enhance.js: only the gift card
     page has it, and its first state needs no script. */
  function mountGiftCard(form) {
    if (form.hasAttribute('data-gift-card-ready')) return;
    form.setAttribute('data-gift-card-ready', '');
    var money = E.money;
    var lang = (document.documentElement.lang || 'tr').split('-')[0];
    var locale = lang === 'en' ? 'en-GB' : lang === 'tr' ? 'tr-TR' : lang;
    var min = Number(form.getAttribute('data-gift-card-min'));
    var max = Number(form.getAttribute('data-gift-card-max'));
    var span = min.toLocaleString(locale) + '–' + max.toLocaleString(locale);
    var range = lang === 'tr' ? span + ' TL' : E.codeFirst(lang) ? 'TRY ' + span : span + ' TRY';
    var card = $('[data-gc-card]');
    function field(name) { var el = form.elements[name]; return el && el.value ? el.value.trim() : ''; }
    function set(key, text, empty) {
      $$(key).forEach(function (el) {
        el.textContent = text;
        el.toggleAttribute('data-empty', !!empty);
      });
    }
    function day(date, withDay) {
      return E.dateText(date, lang, withDay ? { day: 'numeric', month: 'long', year: 'numeric' } : { month: 'long', year: 'numeric' });
    }
    function sync() {
      var chosen = form.querySelector('input[name="amount"]:checked');
      var amount = 0;
      if (chosen && chosen.value !== 'custom') amount = Number(chosen.value);
      else {
        var typed = Number(field('custom_amount').replace(/\D/g, ''));
        if (typed >= min && typed <= max) amount = typed;
      }
      set('[data-gc-amount]', amount ? money(amount) : range);
      set('[data-gc-price]', amount ? money(amount, true) : range);
      set('[data-gc-approx]', amount ? E.approx(amount) : '');
      var delivery = form.querySelector('input[name="delivery"]:checked');
      var self = delivery && delivery.value === 'self';
      var name = field('recipient_name');
      var email = field('recipient_email');
      // The recipient's line stays on the card, quiet until a name is typed;
      // a card sent to oneself has none.
      $$('[data-gc-to]').forEach(function (el) {
        el.textContent = name ? t(':name için', { name: name }) : t('Alıcının Adı');
        el.toggleAttribute('data-empty', !name);
        el.hidden = self;
      });
      if (self) set('[data-gc-recipient]', t('Siz; hesabınızın e-posta adresine'));
      else if (name || email) set('[data-gc-recipient]', [name, email].filter(Boolean).join(' · '));
      else set('[data-gc-recipient]', t('Henüz yazılmadı'), true);
      var sendDate = self ? '' : field('send_date');
      var date = sendDate ? new Date(sendDate + 'T12:00:00') : new Date();
      set('[data-gc-when]', sendDate ? day(date, true) : t('Ödeme onaylanınca, birkaç dakika içinde'));
      var ends = new Date();
      ends.setFullYear(ends.getFullYear() + 2);
      set('[data-gc-expires]', day(ends, false));
      set('[data-gc-until]', t(':date tarihine kadar', { date: day(ends, true) }));
      var note = field('message');
      set('[data-gc-note]', note || t('Not eklenmedi'), !note);
      $$('[data-gc-row-note]').forEach(function (row) { row.hidden = self; });
      if (card) {
        card.setAttribute('aria-label', t('Hediye Kartı, :amount', { amount: amount ? money(amount) : range })
          + (name && !self ? ', ' + t(':name için', { name: name }) : ''));
      }
    }
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    sync();
  }
  /* ---- Live summary: form[data-live-summary="region id"] -------------------
     The cancel and the return form: the amounts beside the form follow the
     chosen products and quantities. The page answers them itself
     (?summary=1&items[]=…) and only the region is swapped, so the sums stay
     the server's. When they cannot be read, no old amount is left standing. */
  function mountLiveSummary(form) {
    var region = document.getElementById(form.getAttribute('data-live-summary'));
    if (!region || form.hasAttribute('data-live-summary-ready') || typeof window.fetch !== 'function') return;
    form.setAttribute('data-live-summary-ready', '');
    var choice = /^(items|quantities)\[/;
    var requestId = 0;
    function refresh() {
      var seq = ++requestId;
      var query = new URLSearchParams('summary=1');
      new FormData(form).forEach(function (value, name) { if (choice.test(name)) query.append(name, value); });
      region.setAttribute('aria-busy', 'true');
      fetch(window.location.pathname + '?' + query, { credentials: 'same-origin' }).then(function (response) {
        if (!response.ok) throw new Error(String(response.status));
        return response.text();
      }).then(function (html) {
        if (seq !== requestId) return;
        var next = new DOMParser().parseFromString(html, 'text/html').getElementById(region.id);
        // The order moved on meanwhile (shipped, cancelled): the page says so itself.
        if (!next) { window.location.reload(); return; }
        region.innerHTML = next.innerHTML;
        region.removeAttribute('aria-busy');
        var total = $('.totals__row--total', region);
        if (total) E.announce(t(':label: :value', { label: $('dt', total).textContent, value: $('dd', total).textContent }));
      }).catch(function () {
        if (seq !== requestId) return;
        var note = document.createElement('p');
        note.className = 'text-sm text-secondary';
        note.textContent = t('Tutar şu an hesaplanamadı; seçiminiz yine de geçerli.');
        $$('dl, p', region).forEach(function (el) { el.parentNode.removeChild(el); });
        region.appendChild(note);
        region.removeAttribute('aria-busy');
        E.announce(note.textContent);
      });
    }
    form.addEventListener('change', function (event) { if (choice.test(event.target.name || '')) refresh(); });
    // The browser put an earlier choice back (Back, reload): the amounts follow it.
    if (Array.prototype.some.call(form.elements, function (el) {
      if (!choice.test(el.name || '')) return false;
      return el.type === 'checkbox' ? el.checked !== el.defaultChecked
        : !!(el.selectedOptions && el.selectedOptions[0]) && !el.selectedOptions[0].defaultSelected;
    })) refresh();
  }
  /* ---- Typed fields: form[data-keeps="form id"] ---------------------------
     The code box and the sign-in dialog are forms of their own on the cart
     and the checkout: what was typed in the page's form goes along with
     them, so the page comes back with it. Card details stay behind. */
  function mountKeeper(form) {
    if (form.hasAttribute('data-keeps-ready')) return;
    form.setAttribute('data-keeps-ready', '');
    form.addEventListener('submit', function () {
      var page = document.getElementById(form.getAttribute('data-keeps'));
      if (!page) return;
      var typed = new FormData(page);
      ['_token', 'card_number', 'card_holder', 'card_expiry', 'card_cvc', 'payment_token'].forEach(function (name) { typed.delete(name); });
      var kept = $('input[name="typed_fields"]', form);
      if (!kept) {
        kept = document.createElement('input');
        kept.type = 'hidden';
        kept.name = 'typed_fields';
        form.appendChild(kept);
      }
      kept.value = new URLSearchParams(typed).toString();
    });
  }
  window.EnhanceModules.fields = function (scope) {
    $$('form[data-checkout]', scope).forEach(mountCheckout);
    $$('form[data-cart]', scope).forEach(mountCart);
    $$('form[data-live-summary]', scope).forEach(mountLiveSummary);
    $$('form[data-keeps]', scope).forEach(mountKeeper);
    $$('[data-engrave]', scope).forEach(function (field) { if (field.value) engrave(field); });
    $$('[data-validate]', scope).forEach(function (input) { if (input.value) validate(input); });
    $$('[data-countdown]', scope).forEach(mountCountdown);
    $$('.phone-input > select.phone-input__country', scope).forEach(mountPicker);
    $$('form[data-gift-card]', scope).forEach(mountGiftCard);
  };
})();
