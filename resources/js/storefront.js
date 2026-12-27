/*
 * Progressive enhancement. Every page works without this file: links and
 * forms post to the server, <details> and <dialog> are native. This file only
 * adds what HTML cannot do on its own. No dependencies, no build step.
 *
 *  1. Polyfills: invoker commands (command / commandfor), dialog closedby="any"
 *  2. Dialog links (a[data-dialog]) and dismissible <details> menus
 *  3. Forms: quantity stepper, character counter, password toggle,
 *     selection limit, indeterminate checkboxes, error summary focus,
 *     one-shot submit, suggested values (data-fill), conditionally
 *     required fields (data-required-if)
 *  4. Product: add to cart, sticky buy bar (the gallery is js/gallery.js)
 *  5. Scroller previous / next buttons, keyboard access to wide tables
 *  6. Copy, share, print, reload
 *  7. Cookie consent
 *  8. PWA: service worker updates, install prompt, offline banner, bfcache
 *  9. Search palette: Cmd/Ctrl+K and "/" open it; js/search.js loads on first use
 * 10. Mounting: per-element setup runs on first load, after Livewire
 *     wire:navigate page swaps and after Livewire morphs (DOM updates)
 *
 * Event handlers are delegated on document, so they keep working when
 * Livewire replaces markup. Per-element setup lives in mount() and is
 * idempotent: each element is set up once. The "done" marks live in a
 * WeakMap, not in attributes: a Livewire morph removes attributes the server
 * HTML does not have, which would set everything up again.
 *
 * Text: Turkish is the source. The English strings below are copied from
 * lang/en.json by tools/build.py (between the i18n markers; do not edit them
 * by hand); <html lang> picks the set. Placeholders are Laravel style (:count).
 *
 * Events for the application (Laravel / Livewire):
 *   cart:refresh     after a back/forward-cache restore, and when the cart
 *                    changed in another tab (Livewire.dispatch)
 *   cart:count       window event the application sends, detail = { count,
 *                    label, suffix }: the cart links' badge and spoken text
 *   consent:change   window event, detail = "necessary" | "all" | "analytics,marketing"
 *   announce         window event the application sends, detail = { message }:
 *                    read out in the page's live region
 *
 * Bundle (form[data-bundle]): the total and the button follow the ticked
 * products (data-price on each box); see section 3.
 */
(function () {
  'use strict';

  var root = document.documentElement;
  root.classList.add('js');

  var reduceMotion = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };
  function scrollBehavior() { return reduceMotion.matches ? 'auto' : 'smooth'; }

  function $(selector, scope) { return (scope || document).querySelector(selector); }
  function $$(selector, scope) { return Array.prototype.slice.call((scope || document).querySelectorAll(selector)); }

  /* i18n:start */
  var STRINGS = {
    en: {
      "(:seconds sn.)": "(:seconds s)",
      "+ KDV": "+ VAT",
      ":caption tablosu": ":caption table",
      ":count / :max seçildi.": ":count / :max selected.",
      ":count dosya seçildi": ":count files chosen",
      ":count karakter kaldı.": ":count characters left.",
      ":count sonuç": ":count results",
      ":count Ürünü Göster": "Show :count Products",
      ":count Ürünü Sepete Ekle": "Add :count Items to Cart",
      ":count ürün": ":count products",
      ":count ürün bulundu.": ":count products found.",
      ":date tarihine kadar": "Until :date",
      ":hours sa": ":hours h",
      ":hours sa :minutes dk": ":hours h :minutes min",
      ":hours saat :minutes dakika içinde siparişte bugün kargoda.": "Order within :hours h :minutes min and it ships today.",
      ":minutes dakika içinde siparişte bugün kargoda.": "Order within :minutes min and it ships today.",
      ":minutes dk": ":minutes min",
      ":name dosyasını kaldır": "Remove :name",
      ":name için": "For :name",
      "Adet": "Quantity",
      "Alıcının Adı": "Recipient’s Name",
      "American Express, kart numaranızdan tanındı.": "American Express, recognised from your card number.",
      "Bağlantı geri geldi, sayfa yenileniyor.": "You’re back online; reloading the page.",
      "Bağlantı geri geldi.": "You’re back online.",
      "Bağlantı kopyalandı.": "Link copied.",
      "Bağlantı zayıf, yeniden deneniyor": "Weak connection, trying again",
      "Bağlantınız var": "You are online",
      "Birazdan": "Any moment",
      "Birim :price + KDV": "Unit :price + VAT",
      "Bu adla ya da kodla bir ülke yok.": "No country with this name or code.",
      "Bu alanı doldurun.": "Fill in this field.",
      "Bu alanı kontrol edin.": "Check this field.",
      "Bugünün kargosu kapandı; siparişiniz yarın kargoda.": "Today’s dispatch has closed; your order ships tomorrow.",
      "Bulundu: :place, :district / :city. Sokağı ve numarayı yazın.": "Found: :place, :district / :city. Type the street and number.",
      "Cep telefonu 10 haneli olmalı ve 5 ile başlamalı. Örnek: 532 000 00 00": "A Turkish mobile number has 10 digits and starts with 5. Example: 532 000 00 00",
      "Daha Az Göster": "Show Less",
      "Devam etmek için onaylayın.": "Tick this box to continue.",
      "Devamını Oku": "Read More",
      "Değiştirmek için birini kaldırın.": "Remove one to change your selection.",
      "E-posta adresinizi kontrol edin. Örnek: ad@fevehan.com": "Check your email address. Example: name@fevehan.com",
      "Favoriler güncellenemedi. Yeniden deneyin.": "Couldn’t update your favourites. Try again.",
      "Favorilerden çıkarıldı.": "Removed from favourites.",
      "Favorilerden çıkarıldı. Geri almak için kalbe yeniden dokunun.": "Removed from favourites. Tap the heart again to undo.",
      "Favorilere eklendi.": "Added to favourites.",
      "Favorilere geri eklendi.": "Added back to favourites.",
      "Geçerli bir T.C. kimlik numarası girin.": "Enter a valid Turkish ID number.",
      "Geçerli bir vergi numarası girin.": "Enter a valid tax number.",
      "Geçiş anahtarı eklenemedi. Tarayıcınız ya da cihazınız desteklemiyor olabilir.": "The passkey could not be added. Your browser or device may not support it.",
      "Geçiş anahtarıyla giriş şu an yapılamıyor. Şifrenizle ya da e-postanıza gelen kodla girin.": "Signing in with a passkey isn’t possible right now. Sign in with your password or the code sent to your email.",
      "Hediye Kartı, :amount": "Gift Card, :amount",
      "Henüz seçilmedi": "Not chosen yet",
      "Henüz yazılmadı": "Not entered yet",
      "Kargo ücretsiz.": "Shipping is free.",
      "Konum izni verilmedi. İl, ilçe ve mahalleyi kendiniz seçin.": "Location permission was not given. Choose the province, district and neighbourhood yourself.",
      "Konumunuz alınıyor…": "Getting your location…",
      "Konumunuz bulunamadı. İl, ilçe ve mahalleyi kendiniz seçin.": "Your location could not be found. Choose the province, district and neighbourhood yourself.",
      "Konumunuzdan adres bulunamadı. İl, ilçe ve mahalleyi kendiniz seçin.": "No address was found for your location. Choose the province, district and neighbourhood yourself.",
      "Kopyalanamadı. Metni seçip kopyalayın.": "Couldn’t copy. Select the text and copy it.",
      "Kopyalandı": "Copied",
      "Kopyalandı.": "Copied.",
      "Liste yüklenemedi. Yeniden deneyin.": "The list could not be loaded. Try again.",
      "Listeden bir seçenek seçin.": "Choose an option from the list.",
      "Mastercard, kart numaranızdan tanındı.": "Mastercard, recognised from your card number.",
      "Mesaj not kartına yazıldı.": "The message has been added to your note card.",
      "Not eklenmedi": "No note added",
      "Sepete Ekle": "Add to Cart",
      "Sepete Eklendi": "Added to Cart",
      "Seçin": "Choose",
      "Siparişi Onayla": "Confirm Order",
      "Siz; hesabınızın e-posta adresine": "You, at your account’s email address",
      "Son Aramalar": "Recent Searches",
      "Son aramalar temizlendi.": "Recent searches cleared.",
      "Son aramaları temizle": "Clear recent searches",
      "Sonuç yok": "No results",
      "Soru :n / :total": "Question :n / :total",
      "Tablo": "Table",
      "Tek tuş kısayolları açıldı.": "Single-key shortcuts turned on.",
      "Tek tuş kısayolları kapatıldı.": "Single-key shortcuts turned off.",
      "Toplam: :total": "Total: :total",
      "Troy, kart numaranızdan tanındı.": "Troy, recognised from your card number.",
      "Tutar şu an hesaplanamadı; seçiminiz yine de geçerli.": "The amount couldn’t be worked out just now; your selection still counts.",
      "Tümünü Sepete Ekle (:count)": "Add All to Cart (:count)",
      "Visa, kart numaranızdan tanındı.": "Visa, recognised from your card number.",
      "Yükleniyor": "Loading",
      "Yükleniyor…": "Loading…",
      "Çerez tercihiniz kaydedildi.": "Your cookie preference has been saved.",
      "Ödeme onaylanınca, birkaç dakika içinde": "Within minutes of payment approval",
      "Önce İl Seçin": "Choose a Province First",
      "Önce İlçe Seçin": "Choose a District First",
      "Önerilen değer yazıldı.": "Suggested value entered.",
      "Öneriler yüklenemedi. Aramak için Enter’a basın.": "Couldn’t load suggestions. Press Enter to search.",
      "Ücretsiz": "Free",
      "Ücretsiz kargo için :amount daha ekleyin.": "Add :amount more for free shipping.",
      "Ülke ara": "Search countries",
      "Ülke kodu: :name +:dial": "Country code: :name +:dial",
      "Ülke ya da kod ara": "Search country or code",
      "Ülkeler": "Countries",
      "Ürün sepete eklenemedi. Yeniden deneyin.": "Couldn’t add the product to your cart. Try again.",
      "Ürün sepetinize eklendi.": "Product added to your cart.",
      "Şifre gücü: Güçlü.": "Password strength: strong.",
      "Şifre gücü: Orta. Daha uzun bir şifre daha güvenli.": "Password strength: medium. A longer password is safer.",
      "Şifre gücü: Zayıf. En az 8 karakter olmalı.": "Password strength: weak. Use at least 8 characters.",
      "Şifreyi gizle": "Hide password",
      "Şifreyi göster": "Show password"
    },
  };
  /* i18n:end */
  // English singular forms ("1 product", not "1 products"): Turkish has one
  // form after a number, so the key is the same; used when values.count is 1.
  var SINGULAR = {
    en: {
      ":count dosya seçildi": ":count file chosen",
      ":count karakter kaldı.": ":count character left.",
      ":count sonuç": ":count result",
      ":count Ürünü Göster": "Show :count Product",
      ":count ürün": ":count product",
      ":count ürün bulundu.": ":count product found."
    }
  };
  // The panel's wording (Ayarlar › Çeviriler) of a sentence printed here: the
  // page carries it as data (script#text-overrides, in the page's language),
  // because the strings above are fixed when the script is built. A language
  // after English has no table above: the page hands over every sentence the
  // scripts print, and its singular forms under "#one".
  var OVERRIDES = null;
  function overrides() {
    if (OVERRIDES) return OVERRIDES;
    var node = document.getElementById('text-overrides');
    if (!node && document.readyState === 'loading') return {};
    try { OVERRIDES = node ? JSON.parse(node.textContent) || {} : {}; } catch (error) { OVERRIDES = {}; }
    return OVERRIDES;
  }
  function t(text, values) {
    var lang = (root.lang || 'tr').split('-')[0];
    var set = STRINGS[lang];
    var one = values && Number(values.count) === 1 && (SINGULAR[lang] || overrides()['#one']);
    var out = (one && one[text]) || overrides()[text] || (set && set[text]) || text;
    // Longest name first, so :count never eats the start of :count2.
    Object.keys(values || {}).sort(function (a, b) { return b.length - a.length; }).forEach(function (key) { out = out.split(':' + key).join(values[key]); });
    return out;
  }

  // Whether a language writes the currency before the amount ("TRY 1,250" in
  // English and Dutch, "1.250 TRY" in German and French): as the server does
  // (Format::codeFirst), from the language's own currency pattern.
  var CODE_FIRST = {};
  function codeFirst(lang) {
    if (lang === 'tr') return false;
    if (lang === 'en') return true;
    if (!(lang in CODE_FIRST)) {
      try {
        CODE_FIRST[lang] = new Intl.NumberFormat(lang, { style: 'currency', currency: 'TRY', currencyDisplay: 'code' }).formatToParts(1)[0].type === 'currency';
      } catch (error) { CODE_FIRST[lang] = false; }
    }
    return CODE_FIRST[lang];
  }
  // A number in the page's language: Turkish and English as the shop writes
  // them, another language with its own grouping (1.250, 1 250).
  function amount(n, lang, options) {
    return n.toLocaleString(lang === 'tr' ? 'tr-TR' : lang === 'en' ? 'en-GB' : lang, options);
  }

  // A date in the page's language, as the server writes it (Format::date):
  // English is en-GB ("17 December 2026", not "December 17, 2026"), French
  // says the first of a month as an ordinal ("1er janvier"). A month on its
  // own starts with a capital in every language ("Décembre 2027").
  function dateText(date, lang, options) {
    var text = date.toLocaleDateString(lang === 'tr' ? 'tr-TR' : lang === 'en' ? 'en-GB' : lang, options);
    if (!options.day) return text.charAt(0).toLocaleUpperCase(lang) + text.slice(1);
    return lang === 'fr' && date.getDate() === 1 ? text.replace(/(^|\D)1(?= \D)/, '$11er') : text;
  }

  // Shop currency: 1.250 TL in Turkish, TRY 1,250 in English, 1.250 TRY in
  // German. cents: always two decimals (1.250,00 TL), as the server prints totals.
  function money(value, cents) {
    var n = Number(value);
    var options = cents ? { minimumFractionDigits: 2, maximumFractionDigits: 2 } : undefined;
    var lang = (root.lang || 'tr').split('-')[0];
    if (lang === 'tr') return amount(n, lang, options) + '\u00a0TL';
    return codeFirst(lang) ? 'TRY\u00a0' + amount(n, lang, options) : amount(n, lang, options) + '\u00a0TRY';
  }

  // The visitor's display currency (decision 0065): an amount in lira as the
  // estimate the server prints beside a price, "≈ 24,27 USD" in Turkish and
  // "≈ USD 24.27" in English (<html data-currency data-currency-rate>: the
  // lira one unit costs). Empty while prices are read in Turkish lira.
  function approx(value) {
    var code = root.getAttribute('data-currency');
    var rate = Number(root.getAttribute('data-currency-rate'));
    if (!code || !(rate > 0)) return '';
    var n = Math.round(Number(value) / rate * 100) / 100;
    var options = { minimumFractionDigits: 2, maximumFractionDigits: 2 };
    var lang = (root.lang || 'tr').split('-')[0];
    return codeFirst(lang) ? '≈\u00a0' + code + '\u00a0' + amount(n, lang, options) : '≈\u00a0' + amount(n, lang, options) + '\u00a0' + code;
  }

  function announce(message) {
    var region = $('[data-live]');
    if (!region) return;
    region.textContent = '';
    window.setTimeout(function () { region.textContent = message; }, 50);
  }

  // Livewire: $this->dispatch('announce', message: __('…')) reaches the same
  // live region (the message comes translated from the server).
  window.addEventListener('announce', function (event) {
    if (event.detail && event.detail.message) announce(String(event.detail.message));
  });

  // Livewire: $this->dispatch('focus:element', id: '…') once the new markup is in
  // place (the storefront's CSP allows no evaluated script).
  window.addEventListener('focus:element', function (event) {
    var id = event.detail && event.detail.id;
    window.setTimeout(function () {
      var el = id && document.getElementById(String(id));
      if (el) el.focus();
    }, 50);
  });

  function openDialog(dialog) {
    if (dialog && !dialog.open && typeof dialog.showModal === 'function') {
      // <input data-copy-from="email">: bring what the page already holds
      // (the e-mail typed in checkout) into the dialog's empty field.
      $$('[data-copy-from]', dialog).forEach(function (input) {
        var source = document.getElementById(input.getAttribute('data-copy-from'));
        if (source && !input.value && source.value) input.value = source.value;
      });
      dialog.showModal();
      // With the e-mail already there, the customer starts on the password.
      if (dialog.querySelector('[data-copy-from]')) {
        var first = $$('input[required]', dialog).filter(function (input) { return !input.value; })[0];
        if (first) first.focus();
      }
    }
  }

  /* ---- 1. Polyfills ---------------------------------------------------- */

  // Invoker commands: Chrome 135, Firefox 144, Safari 26.2. Older browsers get this.
  if (!('commandForElement' in HTMLButtonElement.prototype)) {
    document.addEventListener('click', function (event) {
      var button = event.target.closest('button[commandfor]');
      if (!button || button.disabled) return;
      var target = document.getElementById(button.getAttribute('commandfor'));
      var command = button.getAttribute('command');
      if (!target) return;
      if (command === 'show-modal') openDialog(target);
      else if (command === 'close' && target.open) target.close();
      else if (command === 'toggle-popover' && target.togglePopover) target.togglePopover();
      else if (command === 'show-popover' && target.showPopover) target.showPopover();
      else if (command === 'hide-popover') { if (target.hidePopover) target.hidePopover(); else target.removeAttribute('data-open'); }
    });
  }

  // closedby="any": a click on the backdrop closes the dialog (no Safari support yet).
  if (!('closedBy' in HTMLDialogElement.prototype)) {
    document.addEventListener('click', function (event) {
      var dialog = event.target;
      if (!(dialog instanceof HTMLDialogElement) || dialog.getAttribute('closedby') !== 'any' || !dialog.open) return;
      var r = dialog.getBoundingClientRect();
      var inside = event.clientX >= r.left && event.clientX <= r.right && event.clientY >= r.top && event.clientY <= r.bottom;
      if (!inside) dialog.close();
    });
  }

  /* Favourites page ([data-wishlist-list]): a card taken out fades but
     stays (a second press brings it back); the count, the "Tümünü Sepete
     Ekle" number and the products it sends follow. */
  function syncWishlist(item, submitter, pressed) {
    item.toggleAttribute('data-removed', !pressed);
    var list = item.parentElement;
    var count = $$('[data-wishlist][aria-pressed="true"]', list).length;
    $$('[data-wishlist-count]').forEach(function (el) { el.textContent = t(':count ürün', { count: count }); });
    $$('input[data-wishlist-item]').forEach(function (input) {
      if (input.value === submitter.value) input.disabled = !pressed;
    });
    var left = $$('input[data-wishlist-item]:not(:disabled)').length;
    $$('[data-wishlist-add]').forEach(function (button) {
      // The label is the button's text node (the icon stays).
      var text = Array.prototype.filter.call(button.childNodes, function (node) {
        return node.nodeType === 3 && node.textContent.trim();
      }).pop();
      if (text) text.textContent = t('Tümünü Sepete Ekle (:count)', { count: left });
      button.disabled = left === 0;
    });
  }

  /* ---- 2. Dialog links and dismissible menus ------------------------------ */

  // Input modality (html[data-input="pointer" | "keyboard"]): Safari never
  // focuses a clicked button, so when a modal opens after a click or a tap
  // the first control it focuses matches :focus-visible there (ring and
  // tooltip on the close button). While the pointer is in use the ring waits
  // for the keyboard (base/elements.css); the first key press brings it back.
  document.addEventListener('pointerdown', function () { root.setAttribute('data-input', 'pointer'); }, true);
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Shift' || event.key === 'Control' || event.key === 'Alt' || event.key === 'Meta') return;
    root.setAttribute('data-input', 'keyboard');
  }, true);
  function pointerInput() { return root.getAttribute('data-input') === 'pointer'; }

  // Focus goes back to the control that opened a modal (WCAG 2.4.3). Browsers
  // return it to what was focused before showModal(); in Safari a clicked
  // button never had focus, so it would land on the page instead. A dialog
  // that moves focus on purpose (a suggested value fills a field) keeps it.
  var dialogOpeners = new WeakMap();
  document.addEventListener('click', function (event) {
    var opener = event.target.closest && event.target.closest('[command="show-modal"][commandfor], a[data-dialog]');
    if (!opener) return;
    var dialog = document.getElementById(opener.getAttribute('commandfor') || opener.getAttribute('data-dialog'));
    if (dialog) dialogOpeners.set(dialog, { opener: opener, before: document.activeElement });
  }, true);
  document.addEventListener('close', function (event) {
    var dialog = event.target;
    var record = dialogOpeners.get(dialog);
    if (!record) return;
    dialogOpeners.delete(dialog);
    var now = document.activeElement;
    if (dialog.open || !record.opener.isConnected || now === record.opener) return;
    if (!now || now === document.body || now === record.before || dialog.contains(now)) record.opener.focus({ preventScroll: true });
  }, true);

  // <a href="/legal" data-dialog="id">: the link still works without JS.
  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-dialog]');
    if (!link) return;
    var dialog = document.getElementById(link.getAttribute('data-dialog'));
    if (!dialog) return;
    event.preventDefault();
    openDialog(dialog);
  });

  // Clear button inside a field (data-clear): empties the field, tells
  // listeners (input event) and gives focus back to it.
  document.addEventListener('click', function (event) {
    var clear = event.target.closest('[data-clear]');
    if (!clear) return;
    var input = $('input', clear.closest('.input-group') || clear.parentElement);
    if (!input) return;
    input.value = '';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.focus();
  });

  // <details data-dismissible>: close on outside click and on Escape.
  document.addEventListener('click', function (event) {
    $$('details[data-dismissible][open]').forEach(function (menu) {
      if (!menu.contains(event.target)) menu.removeAttribute('open');
    });
  });
  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    $$('details[data-dismissible][open]').forEach(function (menu) {
      menu.removeAttribute('open');
      var summary = $('summary', menu);
      if (summary && menu.contains(document.activeElement)) summary.focus();
    });
  });

  /* Toggletip (details[data-toggletip]): keep the bubble on screen (shift it
     sideways, or open it upwards near the bottom) and, with a mouse, open it
     on hover. A bubble opened by hover closes when the pointer leaves the
     icon and the bubble; a click pins it open (WCAG 1.4.13: it can be
     hovered, dismissed with Escape and stays while needed). */
  function placeTip(tip) {
    var content = $('.toggletip__content', tip);
    if (!content) return;
    tip.removeAttribute('data-place');
    content.style.setProperty('--tip-shift', '0px');
    var edge = 8;
    var box = content.getBoundingClientRect();
    var shift = 0;
    if (box.left < edge) shift = edge - box.left;
    // clientWidth, not innerWidth: an overflowing bubble widens the mobile
    // layout viewport, so innerWidth would grow with it.
    else if (box.right > document.documentElement.clientWidth - edge) shift = document.documentElement.clientWidth - edge - box.right;
    if (shift) content.style.setProperty('--tip-shift', Math.round(shift) + 'px');
    if (box.bottom > window.innerHeight - edge && tip.getBoundingClientRect().top > box.height + edge * 2) {
      tip.setAttribute('data-place', 'top');
    }
  }

  document.addEventListener('toggle', function (event) {
    var tip = event.target;
    if (!tip.matches || !tip.matches('details[data-toggletip]')) return;
    if (tip.open) {
      $$('details[data-toggletip][open]').forEach(function (other) { if (other !== tip) other.removeAttribute('open'); });
      placeTip(tip);
    } else {
      tip.removeAttribute('data-hover');
    }
  }, true);

  if (window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    var tipTimer = 0;
    document.addEventListener('pointerover', function (event) {
      var tip = event.target.closest && event.target.closest('details[data-toggletip]');
      if (!tip) return;
      window.clearTimeout(tipTimer);
      if (tip.open) return;
      tipTimer = window.setTimeout(function () {
        tip.setAttribute('data-hover', '');
        tip.open = true;
      }, 120);
    });
    document.addEventListener('pointerout', function (event) {
      var tip = event.target.closest && event.target.closest('details[data-toggletip]');
      if (!tip || (event.relatedTarget && tip.contains(event.relatedTarget))) return;
      window.clearTimeout(tipTimer);
      if (!tip.hasAttribute('data-hover')) return;
      tipTimer = window.setTimeout(function () { tip.open = false; }, 200);
    });
    // A click on a bubble that hover opened keeps it open instead of closing it.
    document.addEventListener('click', function (event) {
      var summary = event.target.closest && event.target.closest('details[data-toggletip] > summary');
      if (!summary) return;
      var tip = summary.parentNode;
      if (tip.open && tip.hasAttribute('data-hover')) {
        event.preventDefault();
        tip.removeAttribute('data-hover');
      }
    }, true);
  }

  /* ---- Done state: “Sepete Eklendi” on the button for two seconds ---------
     After a background add to cart the button says it worked, then returns
     to its label. An icon button swaps its icon for a check. The live
     region announces the result; this is the visual echo. */
  function iconHref(name) {
    var any = $('svg use');
    var base = any ? (any.getAttribute('href') || '').split('#')[0] : '/assets/icons.svg';
    return base + '#' + name;
  }

  function flashDone(button) {
    if (!button || button.getAttribute('data-state') === 'done') return;
    var before = button.innerHTML;
    button.setAttribute('data-state', 'done');
    if (button.classList.contains('icon-button')) {
      var use = $('use', button);
      if (use) use.setAttribute('href', iconHref('check'));
    } else {
      var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('class', 'icon');
      svg.setAttribute('aria-hidden', 'true');
      var use2 = document.createElementNS('http://www.w3.org/2000/svg', 'use');
      use2.setAttribute('href', iconHref('check'));
      svg.appendChild(use2);
      var label = document.createElement('span');
      label.textContent = t('Sepete Eklendi');
      while (button.firstChild) button.removeChild(button.firstChild);
      button.appendChild(svg);
      button.appendChild(label);
    }
    window.setTimeout(function () {
      button.innerHTML = before;
      button.removeAttribute('data-state');
    }, 2000);
  }

  /* ---- Tooltip: an icon button's name, shown on hover and keyboard focus --
     Icon buttons (heart, close, plus) carry their name in aria-label; with a
     mouse or the keyboard a small label shows it too. It is aria-hidden
     (the name is already read), stays while the pointer is on the button or
     the label, and Escape hides it (WCAG 1.4.13). Touch screens skip it.
     [data-tooltip] (a day in the day picker) shows its own short note the
     same way, and on touch screens also when tapped; the note is in the
     control's name as well. */
  // A quick add that opens into its own label (decision 0129) needs no tooltip.
  var TIP_TARGETS = '.icon-button[aria-label]:not(.product-card__quick-add), [data-tooltip]';
  var tooltip = null;
  var tooltipFor = null;
  var tooltipTimer = 0;

  function hideTooltip() {
    window.clearTimeout(tooltipTimer);
    if (tooltip) tooltip.hidden = true;
    tooltipFor = null;
  }

  function showTooltip(target) {
    var text = target.getAttribute('data-tooltip') || target.getAttribute('aria-label');
    if (!text || target.hasAttribute('data-no-tooltip')) return;
    if (!tooltip) {
      tooltip = document.createElement('div');
      tooltip.className = 'tooltip';
      tooltip.setAttribute('aria-hidden', 'true');
      tooltip.hidden = true;
      tooltip.addEventListener('pointerleave', function (event) {
        if (tooltipFor && !tooltipFor.contains(event.relatedTarget)) hideTooltip();
      });
    }
    var host = target.closest('dialog[open]') || document.body;
    if (tooltip.parentNode !== host) host.appendChild(tooltip);
    tooltip.textContent = text;
    tooltip.hidden = false;
    tooltipFor = target;
    var box = target.getBoundingClientRect();
    var tip = tooltip.getBoundingClientRect();
    var left = Math.max(8, Math.min(document.documentElement.clientWidth - tip.width - 8, box.left + box.width / 2 - tip.width / 2));
    var top = box.top - tip.height - 6;
    tooltip.removeAttribute('data-place');
    if (top < 8) { top = box.bottom + 6; tooltip.setAttribute('data-place', 'bottom'); }
    tooltip.style.setProperty('--tooltip-x', Math.round(left) + 'px');
    tooltip.style.setProperty('--tooltip-y', Math.round(top) + 'px');
  }

  if (window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    document.addEventListener('pointerover', function (event) {
      var target = event.target.closest && event.target.closest(TIP_TARGETS);
      if (!target || target === tooltipFor) return;
      window.clearTimeout(tooltipTimer);
      tooltipTimer = window.setTimeout(function () { showTooltip(target); },
        parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--delay-hint')) || 400);
    });
    document.addEventListener('pointerout', function (event) {
      var target = event.target.closest && event.target.closest(TIP_TARGETS);
      if (!target) return;
      window.clearTimeout(tooltipTimer);
      if (event.relatedTarget && (target.contains(event.relatedTarget) || (tooltip && tooltip.contains(event.relatedTarget)))) return;
      hideTooltip();
    });
  }
  // Keyboard focus only: a modal opened by a click or a tap focuses its close
  // button too (Safari marks that :focus-visible). A modal still sliding in
  // moves the button, so the label waits until it has settled.
  document.addEventListener('focusin', function (event) {
    var target = event.target.closest && event.target.closest(TIP_TARGETS);
    if (!target || pointerInput() || !event.target.matches(':focus-visible')) { hideTooltip(); return; }
    var dialog = target.closest('dialog[open]');
    var moving = dialog && dialog.getAnimations ? dialog.getAnimations() : [];
    if (!moving.length) { showTooltip(target); return; }
    hideTooltip();
    Promise.all(moving.map(function (animation) { return animation.finished; })).then(function () {
      if (document.activeElement === target) showTooltip(target);
    }, function () {});
  });
  document.addEventListener('focusout', hideTooltip);
  document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && tooltipFor) hideTooltip(); });
  window.addEventListener('scroll', hideTooltip, { passive: true });
  document.addEventListener('click', function (event) {
    if (tooltipFor && tooltipFor.contains(event.target) && tooltipFor.hasAttribute('data-tooltip')) return;
    hideTooltip();
  }, true);
  // Touch: a tap on a [data-tooltip] card shows its note (and selects it).
  document.addEventListener('click', function (event) {
    if (event.pointerType !== 'touch' && !(window.matchMedia && window.matchMedia('(hover: none)').matches)) return;
    var target = event.target.closest && event.target.closest('[data-tooltip]');
    if (target) showTooltip(target);
  });


  /* ---- Steps: form[data-steps] (scent finder) ---------------------------
     Each fieldset[data-step] is one question; one is shown at a time.
     "Devam Et" (data-steps-next) moves on only when the step is answered
     (otherwise the error line says so and focus goes to the first option);
     "Geri" (data-steps-back) is hidden on the first; "Sonucu Göster"
     (data-steps-submit) shows on the last. A link to #step-n opens that
     question (the result page's "change this answer"); the answers given
     come back in the query string (?room=living&…) and are checked again,
     so changing one keeps the others (Laravel checks them on the server).
     Without JS every question is on the page. */
  function mountSteps(form) {
    var steps = $$('[data-step]', form);
    if (!steps.length) return;
    var given = new URLSearchParams(location.search);
    given.forEach(function (value, name) {
      $$('input[type="radio"]', form).forEach(function (input) {
        if (input.name === name && input.value === value) input.checked = true;
      });
    });
    var status = $('[data-steps-status]', form);
    var progress = $('[data-steps-progress]', form);
    var error = $('[data-steps-error]', form);
    var back = $('[data-steps-back]', form);
    var index = 0;
    function show(i, focus) {
      index = Math.max(0, Math.min(steps.length - 1, i));
      steps.forEach(function (step, n) { step.toggleAttribute('data-current', n === index); });
      form.toggleAttribute('data-steps-last', index === steps.length - 1);
      if (back) back.hidden = index === 0;
      if (error) error.hidden = true;
      var text = t('Soru :n / :total', { n: index + 1, total: steps.length });
      if (status) status.textContent = text;
      if (progress) { progress.value = index + 1; progress.textContent = (index + 1) + ' / ' + steps.length; }
      if (focus) {
        var legend = $('legend', steps[index]);
        if (legend) { legend.setAttribute('tabindex', '-1'); legend.focus(); }
      }
    }
    function answered(step) {
      return $$('input', step).some(function (input) { return input.checked; });
    }
    /* What the chosen option does (its data-effect) under the options, and
       the profile beside the form ([data-steps-summary], decision 0119):
       the row of an answered question is done and shows the answer; the
       row of the question on screen is aria-current="step". */
    var summary = $('[data-steps-summary]');
    function sync() {
      steps.forEach(function (step, n) {
        var input = $$('input', step).filter(function (i) { return i.checked; })[0];
        var effect = $('[data-steps-effect]', step);
        if (effect) {
          effect.hidden = !input || !input.getAttribute('data-effect');
          if (input) effect.textContent = input.getAttribute('data-effect') || '';
        }
        var row = summary && summary.children[n];
        if (!row) return;
        row.toggleAttribute('data-done', !!input);
        var value = $('[data-summary-value]', row);
        var title = input && $('.quiz-option__title', input.closest('label'));
        if (value) value.textContent = title ? title.textContent : t('Henüz seçilmedi');
        $('a', row).toggleAttribute('aria-current', false);
        if (n === index) $('a', row).setAttribute('aria-current', 'step');
      });
    }
    var showStep = show;
    show = function (i, focus) { showStep(i, focus); sync(); };
    form.setAttribute('data-steps-ready', '');
    var hash = /^#step-(\d+)$/.exec(location.hash);
    show(hash ? Number(hash[1]) - 1 : 0, false);
    // A link to #step-n (the profile's rows) opens that question.
    window.addEventListener('hashchange', function () {
      var to = /^#step-(\d+)$/.exec(location.hash);
      if (to) show(Number(to[1]) - 1, true);
    });
    form.addEventListener('click', function (event) {
      if (event.target.closest('[data-steps-back]')) { show(index - 1, true); return; }
      if (!event.target.closest('[data-steps-next]')) return;
      if (!answered(steps[index])) {
        if (error) error.hidden = false;
        var first = $('input', steps[index]);
        if (first) first.focus();
        return;
      }
      show(index + 1, true);
    });
    form.addEventListener('change', function () { if (error) error.hidden = true; sync(); });
  }
  $$('form[data-steps]').forEach(mountSteps);

  /* ---- Filters apply as they change: form[data-submit-on-change] --------
     The desktop filter column and its sort select (form="…"): a change
     submits the form (Livewire: wire:model.live does it instead). The
     <noscript> button stays for no JS. Typing in a number field waits for
     its change event (blur or Enter). */
  var submitTimer = 0;
  document.addEventListener('change', function (event) {
    var form = event.target.form;
    if (!form || !form.hasAttribute('data-submit-on-change') || form.hasAttribute('wire:submit')) return;
    window.clearTimeout(submitTimer);
    submitTimer = window.setTimeout(function () {
      if (typeof form.requestSubmit === 'function') form.requestSubmit();
      else form.submit();
    }, 300);
  });

  /* ---- Composer: Enter sends, Shift+Enter breaks the line ----------------- */
  document.addEventListener('keydown', function (event) {
    var input = event.target;
    if (event.key !== 'Enter' || event.shiftKey || event.isComposing || !input.closest || !input.closest('[data-composer]')) return;
    if (input.tagName !== 'TEXTAREA') return;
    event.preventDefault();
    var form = input.form;
    if (!form || !input.value.trim()) return;
    if (typeof form.requestSubmit === 'function') form.requestSubmit();
    else form.submit();
  });

  /* ---- Lazy blocks: [data-lazy] holds its markup in <noscript> -----------
     Drawn 800px before it scrolls into view, and before printing; then
     enhanced like the rest of the page. Without IntersectionObserver it is
     drawn at once. */
  var lazySources = new WeakMap();
  function mountLazy(box) {
    var source = $('noscript', box);
    if (!source || lazySources.has(source)) return;
    lazySources.set(source, true);
    var observer = null;
    function draw() {
      window.removeEventListener('beforeprint', draw);
      if (observer) { observer.disconnect(); observer = null; }
      if (source.parentNode !== box) return;
      var template = document.createElement('template');
      template.innerHTML = source.textContent;
      box.replaceChild(template.content, source);
      box.setAttribute('data-ready', '');
      mount(box);
    }
    window.addEventListener('beforeprint', draw);
    if (box.getAttribute('data-lazy') === 'open') {
      // A closed panel (mega menu, drawers, language sheet): drawn as the
      // pointer, focus or a finger reaches what opens it, so it is ready
      // before it opens, and at the latest as it opens (the "open"
      // attribute, whoever sets it: an invoker command, showModal, Livewire).
      var host = box.closest('details, dialog');
      if (!host) { draw(); return; }
      var openers = host.tagName === 'DETAILS' ? [host]
        : host.id ? $$('[commandfor="' + host.id + '"], [data-dialog="' + host.id + '"]') : [];
      openers.forEach(function (opener) {
        ['pointerenter', 'focusin', 'touchstart'].forEach(function (type) {
          opener.addEventListener(type, draw, { once: true, passive: true });
        });
      });
      if (host.open) { draw(); return; }
      observer = new MutationObserver(function () { if (host.open) draw(); });
      observer.observe(host, { attributes: true, attributeFilter: ['open'] });
      return;
    }
    if (!('IntersectionObserver' in window)) { draw(); return; }
    observer = new IntersectionObserver(function (entries) {
      if (entries.some(function (entry) { return entry.isIntersecting; })) draw();
    }, { rootMargin: '800px 0px' });
    observer.observe(box);
  }

  /* ---- Back to top: after two screens of scrolling ------------------------- */
  var backToTop = null, backFrame = 0;
  window.addEventListener('scroll', function () {
    if (backFrame) return;
    backFrame = requestAnimationFrame(function () {
      backFrame = 0;
      if (!backToTop || !backToTop.isConnected) backToTop = $('[data-back-to-top]');
      if (backToTop) backToTop.hidden = window.scrollY < window.innerHeight * 2;
    });
  }, { passive: true });


  /* ---- 3. Forms ---------------------------------------------------------- */

  // Bundle (data-bundle): the total and the button follow the ticked products
  // (data-price on each box). Livewire re-renders the same; this covers no-Livewire pages.
  document.addEventListener('change', function (event) {
    var form = event.target.closest && event.target.closest('[data-bundle]');
    if (!form) return;
    var on = $$('input[data-price]', form).filter(function (box) { return box.checked; });
    var sum = on.reduce(function (total, box) { return total + Number(box.getAttribute('data-price')); }, 0);
    var total = $('[data-bundle-total]', form);
    var submit = $('[data-bundle-submit]', form);
    if (total) total.textContent = money(sum, true);
    var estimate = $('[data-bundle-approx]', form);
    if (estimate) estimate.textContent = '(' + approx(sum) + ')';
    if (submit) {
      submit.textContent = on.length > 1 ? t(':count Ürünü Sepete Ekle', { count: on.length }) : t('Sepete Ekle');
      submit.disabled = on.length === 0;
    }
  });

  // Corporate account (form[data-price-tiers]): the quantity picks the price tier;
  // the unit price, the marked table row and the line total follow it.
  // data-price-tiers: [[from quantity, unit price], …], lowest first.
  function syncB2b(form) {
    var tiers = JSON.parse(form.getAttribute('data-price-tiers') || '[]');
    var input = $('.quantity__input', form);
    if (!tiers.length || !input) return;
    var qty = Math.max(tiers[0][0], parseInt(input.value, 10) || 0);
    var index = 0;
    tiers.forEach(function (tier, i) { if (qty >= tier[0]) index = i; });
    var unit = tiers[index][1];
    $$('[data-tier-unit]').forEach(function (el) {
      el.textContent = el.classList.contains('price__current') ? money(unit, true) : t('Birim :price + KDV', { price: money(unit, true) });
    });
    $$('.table tbody tr', form).forEach(function (row, i) {
      if (i === index) row.setAttribute('data-state', 'selected'); else row.removeAttribute('data-state');
    });
    var total = $('[data-tier-total]', form.parentElement || document);
    if (total) total.innerHTML = qty + ' × ' + money(unit, true) + ' = <strong>' + money(Math.round(qty * unit * 100) / 100, true) + '</strong> ' + t('+ KDV');
  }
  document.addEventListener('input', function (event) {
    var form = event.target.closest && event.target.closest('form[data-price-tiers]');
    if (form) syncB2b(form);
  });
  document.addEventListener('change', function (event) {
    var form = event.target.closest && event.target.closest('form[data-price-tiers]');
    if (form) syncB2b(form);
  });

  // A sold-out size stays selectable for a stock alert (decision 0115): its
  // buy box then shows "Gelince Haber Ver" in place of "Sepete Ekle", and
  // hides what only a buyable size has (stock line, delivery, sticky bar).
  document.addEventListener('change', function (event) {
    var input = event.target;
    if (input.type !== 'radio' || !input.closest || !input.closest('.option')) return;
    var box = input.form || input.closest('.buy-box');
    if (!box) return;
    var out = !!input.closest('.option--unavailable');
    box.toggleAttribute('data-variant-out', out);
    var scope = box.closest('[data-buy-box], .quick-view');
    if (scope) scope.toggleAttribute('data-variant-out', out);
    var sticky = !input.closest('dialog') && $('[data-sticky-buy]');
    if (sticky) sticky.toggleAttribute('data-variant-out', out);
  });

  // Variant pickers: the legend shows the chosen value ("Boyut Orta"), and
  // a size with its own price rewrites the price block: each option carries
  // data-variant-price / -left (what is left to free shipping), the page
  // marks the places with data-variant-target. The server renders the first state; Livewire may
  // re-render it, this keeps it right in between.
  document.addEventListener('change', function (event) {
    var input = event.target;
    if (input.type !== 'radio' || !input.closest) return;
    var set = input.closest('fieldset');
    var value = set && $('.buy-box__label-value', set);
    var label = input.id ? $('label[for="' + input.id + '"]') : input.closest('label');
    if (value && label) {
      var name = $('.option__name', label);
      value.textContent = (name || label).textContent.trim();
    }
    // Every data-variant-{key} on the chosen input rewrites the places
    // marked data-variant-target="{key}" (price, left, submit, amount …).
    Array.prototype.forEach.call(input.attributes, function (attr) {
      if (attr.name.indexOf('data-variant-') !== 0 || attr.name === 'data-variant-target') return;
      var key = attr.name.slice(13);
      // A picker in a dialog (quick view) changes only that dialog's price.
      var host = input.closest('dialog');
      $$('[data-variant-target="' + key + '"]', host || document).forEach(function (target) {
        if (host || !target.closest('dialog')) target.textContent = attr.value;
      });
    });
  });

  function syncStepper(wrapper) {
    var input = $('input', wrapper);
    var value = Number(input.value);
    var min = Number(input.min || 0);
    var max = Number(input.max || 99);
    $$('[data-step]', wrapper).forEach(function (step) {
      var dir = Number(step.getAttribute('data-step'));
      step.disabled = (dir < 0 && value <= min) || (dir > 0 && value >= max);
    });
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-step]');
    if (!button) return;
    var wrapper = button.closest('[data-quantity]');
    var input = wrapper && $('input', wrapper);
    if (!input) return;
    var min = Number(input.min || 0);
    var max = Number(input.max || 99);
    var next = Math.min(max, Math.max(min, Number(input.value || min) + Number(button.getAttribute('data-step'))));
    input.value = String(next);
    syncStepper(wrapper);
    // input first: wire:model.live and x-model listen for it on number fields.
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    announce(t(':label: :value', { label: input.getAttribute('aria-label') || t('Adet'), value: next }));
  });

  document.addEventListener('change', function (event) {
    var wrapper = event.target.closest && event.target.closest('[data-quantity]');
    if (!wrapper) return;
    var input = event.target;
    var min = Number(input.min || 0);
    var max = Number(input.max || 99);
    var value = Math.round(Number(input.value));
    if (isNaN(value)) value = min;
    input.value = String(Math.min(max, Math.max(min, value)));
    syncStepper(wrapper);
  });

  // Character counter: a control with maxlength and an element "<id>-counter".
  // The count is part of the field's description (aria-describedby). While
  // typing, the live region speaks only near the limit and only once the
  // typing pauses: a screen reader is not interrupted at every key.
  var counterTimer = 0;
  function syncCounter(control, speak) {
    var counter = document.getElementById(control.id + '-counter');
    if (!counter || !control.maxLength || control.maxLength < 0) return;
    counter.textContent = control.value.length + ' / ' + control.maxLength;
    if (speak !== true) return;
    window.clearTimeout(counterTimer);
    var left = control.maxLength - control.value.length;
    if (left > Math.max(10, Math.round(control.maxLength / 10))) return;
    counterTimer = window.setTimeout(function () { announce(t(':count karakter kaldı.', { count: left })); }, 700);
  }
  document.addEventListener('input', function (event) {
    if (event.target.matches && event.target.matches('input[maxlength], textarea[maxlength]')) syncCounter(event.target, true);
  });

  // Show / hide password. The name says what a press will do ("Şifreyi
  // göster" / "Şifreyi gizle") and the icon follows; no aria-pressed as
  // well, or a screen reader would hear "Şifreyi gizle, basılı".
  document.addEventListener('click', function (event) {
    var toggle = event.target.closest('[data-password-toggle]');
    if (!toggle) return;
    var input = document.getElementById(toggle.getAttribute('data-password-toggle'));
    if (!input) return;
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-label', show ? t('Şifreyi gizle') : t('Şifreyi göster'));
    var use = $('use', toggle);
    if (use) use.setAttribute('href', iconHref(show ? 'eye-off' : 'eye'));
  });

  // Conditionally required: data-required-if="personalize" (that checkbox is
  // ticked), "!billing_same_as_shipping" (that checkbox is not ticked) or
  // "billing_type=corporate" (that radio or select has the value).
  // The field gets required while the condition holds, so the browser checks
  // it only when it is visible. Without JS the server rule (required_if) does.
  function syncRequired(form) {
    $$('[data-required-if]', form).forEach(function (field) {
      var rule = field.getAttribute('data-required-if').split('=');
      var not = rule[0].charAt(0) === '!';
      var control = form.elements[not ? rule[0].slice(1) : rule[0]];
      if (!control) return;
      var on = rule.length > 1 ? control.value === rule[1] : Boolean(control.checked);
      field.required = not ? !on : on;
    });
  }
  document.addEventListener('change', function (event) {
    var form = event.target.form;
    if (form && form.querySelector('[data-required-if]')) syncRequired(form);
  });

  // Suggested value: <button data-fill="field-id" data-value="…"> fills the
  // field ("Bunu mu demek istediniz: elif@gmail.com") and returns focus to it.
  // Without data-value the text comes from the element named by
  // data-fill-from, or from the button's own [data-fill-text] (gift note
  // ideas); data-fill-close closes the dialog the button sits in. A source
  // still waiting in a closed panel (data-lazy="open": the ready messages
  // before their dialog first opens) is read from its <noscript>.
  function fillSource(id) {
    var found = document.getElementById(id);
    $$('[data-lazy] > noscript').some(function (source) {
      if (found) return true;
      var template = document.createElement('template');
      template.innerHTML = source.textContent;
      found = template.content.getElementById(id);
      return !!found;
    });
    return found;
  }
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-fill]');
    if (!button) return;
    var input = document.getElementById(button.getAttribute('data-fill'));
    if (!input) return;
    var value = button.getAttribute('data-value');
    if (value === null) {
      var from = button.hasAttribute('data-fill-from')
        ? fillSource(button.getAttribute('data-fill-from'))
        : $('[data-fill-text]', button);
      if (!from) return;
      value = from.textContent.trim();
    }
    if (button.hasAttribute('data-fill-close')) {
      var dialog = button.closest('dialog');
      if (dialog && dialog.open) dialog.close();
    }
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
    var suggestion = button.closest('.field__suggestion');
    if (suggestion) suggestion.hidden = true;
    input.focus();
    announce(button.hasAttribute('data-value') ? t('Önerilen değer yazıldı.') : t('Mesaj not kartına yazıldı.'));
  });

  // Ready messages (dialog[data-gift-ideas="note-id"], decision 0108): on
  // opening, the message already on the note card is marked and brought into
  // view; the occasion chips jump inside the dialog and follow the scroll.
  function giftSpy(dialog) {
    var body = $('.overlay__body', dialog);
    var chips = $$('[data-gift-jump]', dialog);
    var row = $('.chip-list', dialog);
    var active = null;
    var top = body.getBoundingClientRect().top;
    var current = chips[0];
    chips.forEach(function (chip) {
      var group = document.getElementById(chip.getAttribute('href').slice(1));
      if (group && group.getBoundingClientRect().top - top <= 48) current = chip;
    });
    if (body.scrollTop + body.clientHeight >= body.scrollHeight - 2) current = chips[chips.length - 1];
    if (current === active) return;
    chips.forEach(function (chip) { if (chip === current) chip.setAttribute('aria-current', 'location'); else chip.removeAttribute('aria-current'); });
    active = current;
    // Keep the chip in the row's view without moving the page.
    var left = current.offsetLeft - row.offsetLeft;
    if (left < row.scrollLeft || left + current.offsetWidth > row.scrollLeft + row.clientWidth) row.scrollLeft = left - 8;
  }
  function giftOpen(dialog) {
    var note = document.getElementById(dialog.getAttribute('data-gift-ideas'));
    var body = $('.overlay__body', dialog);
    var text = note ? note.value.trim() : '';
    var match = null;
    $$('.gift-idea', dialog).forEach(function (idea) {
      var same = !!text && $('[data-fill-text]', idea).textContent.trim() === text;
      if (same) { idea.setAttribute('aria-current', 'true'); match = idea; } else idea.removeAttribute('aria-current');
    });
    if (!dialog.hasAttribute('data-gift-ready')) {
      dialog.setAttribute('data-gift-ready', '');
      body.addEventListener('scroll', function () { giftSpy(dialog); }, { passive: true });
    }
    window.requestAnimationFrame(function () {
      var group = match && match.closest('.gift-ideas__group');
      body.scrollTop = group ? Math.max(0, group.offsetTop - body.offsetTop - 16) : 0;
      giftSpy(dialog);
    });
  }
  document.addEventListener('click', function (event) {
    var opener = event.target.closest('[command="show-modal"][commandfor]');
    if (opener) {
      var dialog = document.getElementById(opener.getAttribute('commandfor'));
      if (dialog && dialog.hasAttribute('data-gift-ideas')) window.setTimeout(function () { giftOpen(dialog); }, 0);
      return;
    }
    var chip = event.target.closest('[data-gift-jump]');
    if (!chip) return;
    var group = document.getElementById(chip.getAttribute('href').slice(1));
    var body = group && group.closest('.overlay__body');
    if (!body) return;
    event.preventDefault();
    body.scrollTo({ top: group.offsetTop - body.offsetTop - 16, behavior: reduceMotion.matches ? 'auto' : 'smooth' });
    $('.gift-ideas__title', group).focus({ preventScroll: true });
  });

  // Selection limit: <fieldset data-max="2"> disables the rest when full.
  function syncLimit(group) {
    var max = Number(group.getAttribute('data-max'));
    var boxes = $$('input[type="checkbox"]', group);
    var checked = boxes.filter(function (b) { return b.checked; }).length;
    boxes.forEach(function (b) {
      if (b.hasAttribute('data-unavailable')) return;
      b.disabled = !b.checked && checked >= max;
    });
    var status = $('[data-limit-status]', group);
    if (status) status.textContent = t(':count / :max seçildi.', { count: checked, max: max }) + (checked >= max ? ' ' + t('Değiştirmek için birini kaldırın.') : '');
  }
  document.addEventListener('change', function (event) {
    var group = event.target.closest && event.target.closest('[data-max]');
    if (group) syncLimit(group);
  });

  // Posts a form in the background, the way the browser would (CSRF token
  // and the pressed button's name/value included). Resolves to the Response;
  // the UI changes only after the server said yes.
  function postInBackground(form, submitter) {
    var data = new FormData(form);
    if (submitter && submitter.name) data.append(submitter.name, submitter.value);
    var action = (submitter && submitter.hasAttribute('formaction')) ? submitter.formAction : form.action;
    if (submitter) submitter.setAttribute('aria-busy', 'true');
    return fetch(action, {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      // JSON first: Laravel's expectsJson() is then true, so a guest gets 401
      // (not a redirect to the login page that would look like success)
      // and an expired session 419. A success may still redirect (303).
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json, text/html;q=0.9' }
    }).then(function (response) {
      if (response.status === 401 || response.status === 419) {
        // Sign in (or a fresh token) is needed: send the form the ordinary
        // way, so Laravel takes the shopper there and back again.
        if (submitter && submitter.name) {
          var carry = document.createElement('input');
          carry.type = 'hidden';
          carry.name = submitter.name;
          carry.value = submitter.value;
          form.appendChild(carry);
        }
        if (submitter && submitter.hasAttribute('formaction')) form.action = submitter.formAction;
        HTMLFormElement.prototype.submit.call(form);
        // The page is leaving: neither the success nor the error path runs,
        // so nothing is announced while the browser navigates.
        return new Promise(function () {});
      }
      if (!response.ok) throw new Error(String(response.status));
      return response;
    }).finally(function () {
      if (submitter) submitter.removeAttribute('aria-busy');
    });
  }

  /* ---- 4. Product --------------------------------------------------------- */

  // Favourite and add to cart: without JS the forms post and the page
  // reloads. With JS they post in the background; Livewire forms
  // (wire:submit) are left to Livewire.
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || form.hasAttribute('wire:submit') || form.hasAttribute('wire:submit.prevent')) return;
    var submitter = event.submitter;

    if (submitter && submitter.hasAttribute('data-wishlist')) {
      event.preventDefault();
      if (submitter.getAttribute('aria-busy') === 'true') return;
      var pressed = submitter.getAttribute('aria-pressed') !== 'true';
      postInBackground(form, submitter).then(function () {
        submitter.setAttribute('aria-pressed', String(pressed));
        var item = submitter.closest('[data-wishlist-list] > li');
        if (item) {
          syncWishlist(item, submitter, pressed);
          announce(pressed ? t('Favorilere geri eklendi.') : t('Favorilerden çıkarıldı. Geri almak için kalbe yeniden dokunun.'));
        } else {
          announce(pressed ? t('Favorilere eklendi.') : t('Favorilerden çıkarıldı.'));
        }
      }).catch(function () {
        announce(t('Favoriler güncellenemedi. Yeniden deneyin.'));
      });
      return;
    }

    if (form.matches('form[data-add-to-cart]')) {
      var drawer = document.getElementById('cart-drawer');
      if (!drawer) return;
      event.preventDefault();
      if (submitter && submitter.getAttribute('aria-busy') === 'true') return;
      postInBackground(form, submitter).then(function () {
        // A card's quick add stays marked “in the cart” (a tick); pointed at,
        // it offers “Sepete Ekle” again (decision 0129). Other buttons flash.
        if (submitter && submitter.classList.contains('product-card__quick-add')) submitter.setAttribute('data-in-cart', '');
        else flashDone(submitter);
        // Added from a dialog (quick view): that dialog gives way to the drawer.
        var host = form.closest('dialog');
        if (host && host.open && host !== drawer) host.close();
        openDialog(drawer);
        // Laravel: the drawer's Livewire component refreshes on this event.
        // After opening: the body is drawn on open (data-lazy="open"), so the
        // component exists by the time the event arrives.
        Promise.resolve().then(function () { dispatchToApp('cart:refresh'); });
        announce(t('Ürün sepetinize eklendi.'));
      }).catch(function () {
        announce(t('Ürün sepete eklenemedi. Yeniden deneyin.'));
      });
      return;
    }

    // Forms marked data-submit-once (place order, sign in, register): one
    // submission only. The button shows its busy state until the next page.
    if (form.hasAttribute('data-submit-once')) {
      if (form.hasAttribute('data-submitting')) { event.preventDefault(); return; }
      form.setAttribute('data-submitting', '');
      if (submitter) submitter.setAttribute('aria-busy', 'true');
    }
  });

  // Back from the next page (back/forward cache): the form is usable again.
  window.addEventListener('pageshow', function () {
    $$('form[data-submitting]').forEach(function (form) {
      form.removeAttribute('data-submitting');
      $$('[aria-busy="true"]', form).forEach(function (b) { b.removeAttribute('aria-busy'); });
    });
  });

  // Sticky buy bar: visible once the buy buttons have scrolled away above.
  // The observed area reaches far below the screen, so "still below" counts
  // as in view, and a jump from one side to the other (Home key, a link to
  // the reviews) always fires: the bar never stays over the title.
  function mountStickyBuy(buyActions) {
    var sticky = $('[data-sticky-buy]');
    if (!sticky || !('IntersectionObserver' in window)) return;
    var observer = new IntersectionObserver(function (entries) {
      if (!buyActions.isConnected) { observer.disconnect(); return; }
      sticky.hidden = entries[0].isIntersecting;
    }, { rootMargin: '0px 0px 100000px 0px' });
    observer.observe(buyActions);
  }

  // Cart checkout bar (phones): the total and "Ödemeye Geç" while the
  // summary's own button is out of view, above or below.
  function mountStickyCheckout(bar) {
    var target = document.getElementById(bar.getAttribute('data-sticky-checkout'));
    if (!target || !('IntersectionObserver' in window)) return;
    new IntersectionObserver(function (entries) {
      bar.hidden = entries[0].isIntersecting;
    }).observe(target);
  }

  // Footer link groups: open columns from 768 px, accordions below (closed
  // when the page loads on a phone; without JS they stay open).
  var footerWide = window.matchMedia('(min-width: 768px)');
  function syncFooterGroups(scope) {
    $$('[data-footer-group]', scope && scope.nodeType === 1 ? scope : document).forEach(function (group) { group.open = footerWide.matches; });
  }
  if (footerWide.addEventListener) footerWide.addEventListener('change', function () { syncFooterGroups(); });
  document.addEventListener('click', function (event) {
    var summary = event.target.closest && event.target.closest('[data-footer-group] > summary');
    if (summary && footerWide.matches) event.preventDefault();
  });
  function mountFooterGroups(footer) { syncFooterGroups(footer); }

  // Mega menu, products model: pointing at (after a short pause, so a
  // diagonal move to the products does not switch) or focusing a category
  // shows its best sellers. The link itself still opens the category.
  function mountMegaShowcase(root) {
    var links = $$('[data-mega-show]', root);
    var timer = 0;
    function show(link) {
      links.forEach(function (other) {
        var on = other === link;
        if (on) other.setAttribute('data-active', '');
        else other.removeAttribute('data-active');
        var panel = document.getElementById(other.getAttribute('data-mega-show'));
        if (panel) panel.hidden = !on;
      });
    }
    links.forEach(function (link) {
      link.addEventListener('pointerenter', function (event) {
        if (event.pointerType !== 'mouse') return;
        clearTimeout(timer);
        timer = setTimeout(function () { show(link); }, 120);
      });
      link.addEventListener('pointerleave', function () { clearTimeout(timer); });
      link.addEventListener('focus', function () { show(link); });
    });
  }

  // A link to a closed section ("Taksit Seçenekleri" → #installments):
  // the <details> it names, or that holds it, opens before the jump.
  function openTarget(hash) {
    var id = hash && decodeURIComponent(hash.slice(1));
    var target = id && document.getElementById(id);
    if (!target) return;
    var el = target.closest('details');
    while (el) {
      el.open = true;
      el = el.parentElement && el.parentElement.closest('details');
    }
  }
  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('a[href^="#"]');
    if (link && link.hash.length > 1) openTarget(link.hash);
  });
  window.addEventListener('hashchange', function () { openTarget(location.hash); });
  if (location.hash) openTarget(location.hash);

  /* ---- 5. Scroller previous / next -------------------------------------- */

  // Buttons sit in the section header; the track is in the same <section>.
  function scrollerTrack(button) {
    return $('.scroller__track', button.closest('section') || document);
  }
  function syncScroller(track) {
    var section = track.closest('section') || document;
    var max = track.scrollWidth - track.clientWidth - 2;
    $$('[data-scroll]', section).forEach(function (b) {
      b.disabled = Number(b.getAttribute('data-scroll')) < 0 ? track.scrollLeft <= 2 : track.scrollLeft >= max;
    });
    // Nothing to scroll (four cards on a wide screen): no arrows at all.
    $$('.scroller__controls', section).forEach(function (c) {
      c.toggleAttribute('data-static', max <= 0);
    });
  }
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-scroll]');
    var track = button && scrollerTrack(button);
    if (!track) return;
    track.scrollBy({ left: Number(button.getAttribute('data-scroll')) * track.clientWidth * 0.9, behavior: scrollBehavior() });
  });
  function mountScroller(track) {
    track.addEventListener('scroll', function () { syncScroller(track); }, { passive: true });
    syncScroller(track);
  }
  // Wide tables scroll sideways inside .table-wrap. While they do, the
  // wrapper is a focusable, named region so keyboard users can scroll it.
  function syncScrollArea(area) {
    var scrolls = area.scrollWidth > area.clientWidth + 1;
    if (scrolls === area.hasAttribute('data-scrolls')) return;
    if (scrolls) {
      var caption = $('caption', area);
      area.setAttribute('data-scrolls', '');
      area.setAttribute('tabindex', '0');
      area.setAttribute('role', 'region');
      area.setAttribute('aria-label', caption ? t(':caption tablosu', { caption: caption.textContent.trim() }) : t('Tablo'));
    } else {
      ['data-scrolls', 'tabindex', 'role', 'aria-label'].forEach(function (name) { area.removeAttribute(name); });
    }
  }
  // Content can change width after load (late text, fonts, Livewire): watch it.
  function mountScrollArea(area) {
    syncScrollArea(area);
    if (!('ResizeObserver' in window)) return;
    var observer = new ResizeObserver(function () { syncScrollArea(area); });
    observer.observe(area);
    if (area.firstElementChild) observer.observe(area.firstElementChild);
  }
  // A tab strip wider than its box scrolls sideways (phones). The edge
  // where more tabs wait fades (data-more: start, end or both), and the
  // current tab is brought into the strip's view without moving the page.
  function syncTabStrip(strip) {
    var rest = strip.scrollWidth - strip.clientWidth - strip.scrollLeft;
    var start = strip.scrollLeft > 2, end = rest > 2;
    var more = start && end ? 'both' : start ? 'start' : end ? 'end' : '';
    if (more === (strip.getAttribute('data-more') || '')) return;
    if (more) strip.setAttribute('data-more', more);
    else strip.removeAttribute('data-more');
  }
  function mountTabStrip(strip) {
    // Placed again whenever the strip changes size (late layout, a closed
    // panel opening, rotation); a current tab already in view stays put.
    function sync() {
      var current = $('[aria-current="page"]', strip);
      if (current && strip.scrollWidth > strip.clientWidth) {
        var box = strip.getBoundingClientRect(), tab = current.getBoundingClientRect();
        if (tab.left < box.left || tab.right > box.right) strip.scrollLeft += tab.left - box.left - (box.width - tab.width) / 2;
      }
      syncTabStrip(strip);
    }
    strip.addEventListener('scroll', function () { syncTabStrip(strip); }, { passive: true });
    sync();
    if ('ResizeObserver' in window) new ResizeObserver(sync).observe(strip);
  }
  // Tables inside a closed <details> have no width until it opens.
  document.addEventListener('toggle', function (event) {
    if (event.target.open) $$('.table-wrap', event.target).forEach(syncScrollArea);
  }, true);

  window.addEventListener('resize', function () {
    $$('.scroller__track').forEach(syncScroller);
    $$('.table-wrap').forEach(syncScrollArea);
  });

  /* ---- 6. Copy, share, print, reload ---------------------------------- */

  // The label is read once, so a second click during "Kopyalandı" cannot
  // save "Kopyalandı" as the original.
  var copyState = new WeakMap();
  document.addEventListener('click', function (event) {
    var copy = event.target.closest('[data-copy]');
    if (copy && navigator.clipboard) {
      var label = copy.lastChild;
      var state = copyState.get(copy);
      if (!state) { state = { original: label.textContent, timer: 0 }; copyState.set(copy, state); }
      navigator.clipboard.writeText(copy.getAttribute('data-copy')).then(function () {
        window.clearTimeout(state.timer);
        copy.setAttribute('data-state', 'done');
        label.textContent = t('Kopyalandı');
        announce(t('Kopyalandı.'));
        state.timer = window.setTimeout(function () {
          copy.removeAttribute('data-state');
          label.textContent = state.original;
        }, 2000);
      }).catch(function () {
        announce(t('Kopyalanamadı. Metni seçip kopyalayın.'));
      });
      return;
    }
    var share = event.target.closest('[data-share]');
    if (share) {
      // data-share-url: share that address (an invite link) instead of the page.
      var shareUrl = share.getAttribute('data-share-url') || location.href;
      if (navigator.share) navigator.share({ title: document.title, url: shareUrl }).catch(function () {});
      else if (navigator.clipboard) navigator.clipboard.writeText(shareUrl).then(function () { announce(t('Bağlantı kopyalandı.')); }, function () {});
      return;
    }
    if (event.target.closest('[data-print]')) { window.print(); return; }
    if (event.target.closest('[data-reload]')) location.reload();
  });

  /* ---- Passkey sign-in (WebAuthn) -----------------------------------------
     <button data-passkey-login> on the sign-in page. A browser without
     WebAuthn never shows it (the password and the e-mail code stay). With
     WebAuthn a click sends a cancellable "passkey:login" event; the Laravel
     WebAuthn script listens for it, calls preventDefault() and runs the
     ceremony (options from the server, the device signs, the server signs
     the customer in). When nothing answers (the script did not load), the
     customer is told the other two ways under the button: never a button
     that does nothing. The e-mail field's autocomplete="username webauthn"
     also offers saved passkeys in the browser's own list. */
  function mountPasskey(button) {
    if (!window.PublicKeyCredential) { button.hidden = true; return; }
    button.addEventListener('click', function () {
      var handled = !button.dispatchEvent(new CustomEvent('passkey:login', { bubbles: true, cancelable: true }));
      if (handled) return;
      var note = button.nextElementSibling && button.nextElementSibling.matches('[data-passkey-note]') ? button.nextElementSibling : null;
      if (!note) {
        note = document.createElement('p');
        note.className = 'text-sm text-secondary';
        note.setAttribute('role', 'status');
        note.setAttribute('data-passkey-note', '');
        button.insertAdjacentElement('afterend', note);
      }
      note.textContent = t('Geçiş anahtarıyla giriş şu an yapılamıyor. Şifrenizle ya da e-postanıza gelen kodla girin.');
    });
  }

  /* ---- 7. Cookie consent (KVKK: accept and reject equally prominent) ---- */

  // Stored values: "necessary", "all" or a list such as "analytics,marketing".
  // The settings dialog always opens with the stored choice, so withdrawing
  // consent is as easy as giving it (footer link "Çerez ayarları").
  function storedConsent() {
    try { return localStorage.getItem('cookie-consent'); } catch (e) { return null; }
  }
  function mountCookieBanner(banner) {
    if (!storedConsent()) banner.hidden = false;
  }
  function syncCookieSwitches(dialog) {
    var stored = storedConsent() || 'necessary';
    $$('input[type="checkbox"]:not(:disabled)', dialog).forEach(function (box) {
      box.checked = stored === 'all' || stored.split(',').indexOf(box.name) !== -1;
    });
  }
  document.addEventListener('toggle', function (event) {
    if (event.target.id === 'cookie-settings' && event.target.open) syncCookieSwitches(event.target);
  }, true);
  document.addEventListener('click', function (event) {
    var opener = event.target.closest('[commandfor="cookie-settings"][command="show-modal"]');
    if (opener) syncCookieSwitches(document.getElementById('cookie-settings') || document);
    var choice = event.target.closest('[data-cookie]');
    if (!choice) return;
    var value = choice.getAttribute('data-cookie');
    if (value === 'save') {
      var form = choice.form || choice.closest('form');
      value = form ? $$('input[type="checkbox"]:checked:not(:disabled)', form).map(function (b) { return b.name; }).join(',') || 'necessary' : 'necessary';
    }
    try { localStorage.setItem('cookie-consent', value); } catch (e) {}
    $$('[data-cookie-banner]').forEach(function (banner) { banner.hidden = true; });
    window.dispatchEvent(new CustomEvent('consent:change', { detail: value }));
    $$('[data-cookie-form]').forEach(syncCookieSwitches);
    announce(t('Çerez tercihiniz kaydedildi.'));
  });

  /* ---- 7b. Google Analytics 4 (decision 0081, 0148) --------------------- */

  // The head (shell/head) sets Consent Mode v2 to "denied" before anything and
  // names the measurement id in <meta name="ga4">. gtag.js is fetched only
  // once analytics consent exists; withdrawing consent denies storage again.
  // Pages list their shopping events in <script type="application/json"
  // data-ga-events>: [{"name": "view_item", "params": {...}}]; they are sent
  // once, only while analytics consent stands. Without a measurement id (a
  // documentation page, a shop without GA4) none of this runs.
  var ga = { loaded: false, sent: [] };
  function gaId() {
    var meta = document.querySelector('meta[name="ga4"]');
    return meta ? meta.getAttribute('content') : null;
  }
  function consentHas(kind) {
    var stored = storedConsent() || '';
    return stored === 'all' || stored.split(',').indexOf(kind) !== -1;
  }
  // An address (this page's, the one before it) without what names a person or
  // opens an order: ?t=, a signed link's ?signature=, ?order_number=,
  // ?gift_receipt= and any value that holds an e-mail address.
  function gaAddress(address) {
    var url = new URL(address);
    ['t', 'signature', 'expires', 'order_number', 'gift_receipt', 'added', 'refused'].forEach(function (key) { url.searchParams.delete(key); });
    Array.from(url.searchParams.keys()).forEach(function (key) {
      var value = url.searchParams.get(key) || '';
      if (/@|%40/.test(value) || /@|%40/.test(key)) url.searchParams.delete(key);
    });
    return url.toString();
  }
  function gaTrack(name, params) {
    if (!gaId() || !consentHas('analytics') || typeof window.gtag !== 'function') return;
    window.gtag('event', name, params || {});
  }
  function gaItemOf(node, index) {
    var holder = node && node.closest ? node.closest('[data-ga-item]') : null;
    if (!holder) return null;
    try {
      var item = JSON.parse(holder.getAttribute('data-ga-item'));
      if (typeof index === 'number') item.index = index;
      return item;
    } catch (e) { return null; }
  }
  function gaListOf(node) {
    var list = node && node.closest ? node.closest('[data-ga-list]') : null;
    return list ? { item_list_id: list.getAttribute('data-ga-list') || 'list', item_list_name: list.getAttribute('data-ga-list-name') || list.getAttribute('data-ga-list') || 'list' } : null;
  }
  function gaPromo(node) {
    try { return JSON.parse(node.getAttribute('data-ga-promotion')); } catch (e) { return null; }
  }
  // view_item_list and view_promotion: once, when the list or the banner first
  // enters the screen.
  function gaObserve() {
    if (!('IntersectionObserver' in window)) return;
    var seen = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        seen.unobserve(entry.target);
        var node = entry.target;
        if (node.hasAttribute('data-ga-promotion')) {
          var promo = gaPromo(node);
          if (promo) gaTrack('view_promotion', promo);
          return;
        }
        var items = [];
        $$('[data-ga-item]', node).forEach(function (card, index) {
          var item = gaItemOf(card, index);
          if (item) items.push(item);
        });
        if (items.length) gaTrack('view_item_list', Object.assign(gaListOf(node), { items: items }));
      });
    });
    $$('[data-ga-list], [data-ga-promotion]').forEach(function (node) {
      if (node.__gaSeen) return;
      node.__gaSeen = true;
      seen.observe(node);
    });
  }
  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || !target.closest) return;
    var promo = target.closest('[data-ga-promotion]');
    if (promo && target.closest('a, button')) {
      var data = gaPromo(promo);
      if (data) gaTrack('select_promotion', data);
    }
    var link = target.closest('a[href]');
    var card = link ? link.closest('.product-card[data-ga-item]') : null;
    if (card && !link.closest('form')) {
      var list = gaListOf(card);
      var siblings = list ? $$('[data-ga-item]', card.closest('[data-ga-list]')) : [];
      var item = gaItemOf(card, Math.max(0, siblings.indexOf(card)));
      if (item) gaTrack('select_item', Object.assign(list || {}, { items: [item] }));
    }
    var wish = target.closest('[data-wishlist]');
    if (wish && wish.getAttribute('aria-pressed') !== 'true') {
      var holder = wish.closest('[data-ga-item]');
      var wished = holder ? gaItemOf(holder) : gaPageItem();
      if (wished) gaTrack('add_to_wishlist', { currency: 'TRY', value: wished.price || 0, items: [wished] });
    }
    var remove = target.closest('[data-cart-line] [name="remove"], [data-cart-line] [wire\\:click\\.prevent^="remove"]');
    if (remove) {
      var line = gaItemOf(remove);
      var row = remove.closest('[data-cart-line]');
      var qty = row ? parseInt((row.querySelector('[name$="[quantity]"], [name="quantity"]') || {}).value, 10) || 1 : 1;
      if (line) {
        line.quantity = qty;
        gaTrack('remove_from_cart', { currency: 'TRY', value: (line.price || 0) * qty, items: [line] });
      }
    }
  }, true);
  // add_shipping_info and add_payment_info: the choice in the checkout form.
  document.addEventListener('change', function (event) {
    var input = event.target;
    var form = input && input.form;
    if (!form || !form.matches || !form.matches('[data-ga-checkout]')) return;
    var base;
    try { base = JSON.parse(form.getAttribute('data-ga-checkout')); } catch (e) { return; }
    var params = { currency: 'TRY', value: base.value, items: base.items };
    if (input.name === 'shipping_method') {
      params.shipping_tier = input.value;
      gaTrack('add_shipping_info', params);
    } else if (input.name === 'payment_method') {
      params.payment_type = input.value;
      gaTrack('add_payment_info', params);
    }
  });
  function gaPageItem() {
    var found = null;
    $$('script[data-ga-events]').forEach(function (node) {
      try {
        JSON.parse(node.textContent || '[]').forEach(function (event) {
          if (event.name === 'view_item' && event.params && event.params.items) found = event.params.items[0];
        });
      } catch (e) {}
    });
    return found;
  }
  function gaFlush() {
    $$('script[data-ga-events]').forEach(function (node, index) {
      if (ga.sent.indexOf(index) !== -1) return;
      ga.sent.push(index);
      try {
        JSON.parse(node.textContent || '[]').forEach(function (event) { gaTrack(event.name, event.params); });
      } catch (e) {}
    });
  }
  function gaSync() {
    var id = gaId();
    if (!id || typeof window.gtag !== 'function') return;
    var analytics = consentHas('analytics');
    var marketing = consentHas('marketing') ? 'granted' : 'denied';
    window.gtag('consent', 'update', {
      analytics_storage: analytics ? 'granted' : 'denied',
      ad_storage: marketing, ad_user_data: marketing, ad_personalization: marketing,
      personalization_storage: marketing, functionality_storage: 'granted', security_storage: 'granted'
    });
    if (!analytics) {
      /* Consent withdrawn: the measurement cookies are removed at once, as the cookie policy states. */
      document.cookie.split(';').forEach(function (pair) {
        var name = pair.split('=')[0].trim();
        if (name !== '_ga' && name.indexOf('_ga_') !== 0) return;
        var host = location.hostname.split('.');
        for (var i = 0; i < host.length; i++) {
          document.cookie = name + '=; Max-Age=0; path=/; domain=' + host.slice(i).join('.');
        }
        document.cookie = name + '=; Max-Age=0; path=/';
      });
      return;
    }
    if (!ga.loaded) {
      ga.loaded = true;
      var script = document.createElement('script');
      script.async = true;
      script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
      document.head.appendChild(script);
      window.gtag('js', new Date());
      var who = document.querySelector('meta[name="ga4-user"]');
      /* 13 months, as the cookie policy states (the library's own default is two years). */
      var config = { page_location: gaAddress(window.location.href), cookie_expires: 34128000 };
      if (document.referrer) config.page_referrer = gaAddress(document.referrer);
      if (who && who.getAttribute('content')) config.user_id = who.getAttribute('content');
      window.gtag('config', id, config);
    }
    gaFlush();
    gaObserve();
  }
  window.addEventListener('consent:change', gaSync);
  document.addEventListener('DOMContentLoaded', gaSync);
  // wire:navigate swaps the page without a reload: the new page has its own
  // event scripts, so the list of sent ones starts over.
  document.addEventListener('livewire:navigated', function () { ga.sent = []; gaSync(); });
  // The client id goes with the order, only for a customer who consented, so the
  // server can send the transfer's purchase and the refunds (Measurement Protocol).
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.matches('[data-checkout]') && consentHas('analytics')) {
      var cookie = (document.cookie.match(/(?:^|; )_ga=GA\d\.\d\.([^;]+)/) || [])[1];
      var field = form.querySelector('input[name="ga_client_id"]');
      if (cookie && field) field.value = cookie;
    }
    if (/\/(cart\/add|sepet\/ekle)\/?$/.test(form.getAttribute('action') || '')) {
      var item = gaItemOf(form) || gaPageItem();
      var quantity = parseInt((form.querySelector('[name="quantity"]') || {}).value, 10) || 1;
      if (item) {
        var copy = {}; Object.keys(item).forEach(function (key) { copy[key] = item[key]; });
        copy.quantity = quantity;
        gaTrack('add_to_cart', { currency: 'TRY', value: (item.price || 0) * quantity, items: [copy] });
      }
    }
  }, true);

  /* ---- 8. PWA -------------------------------------------------------- */

  // Service worker: a new version waits; the toast lets the user switch.
  // The page reloads only when the user pressed "Yenile": the first install
  // also changes the controller (clients.claim) and must not reload.
  var swRegistration = null;
  var swCheckedAt = 0;
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    var userAskedReload = false;
    var reloading = false;
    navigator.serviceWorker.addEventListener('controllerchange', function () {
      if (!userAskedReload || reloading) return;
      reloading = true;
      location.reload();
    });
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(function (registration) {
        swRegistration = registration;
        swCheckedAt = Date.now();
        var toast = document.getElementById('update-toast');
        function offer(worker) {
          if (!toast || !navigator.serviceWorker.controller) return;
          // Safari 15.4-16 has no popover: the toast's data-open fallback.
          if (toast.showPopover) toast.showPopover();
          else toast.setAttribute('data-open', '');
          var text = $('.toast__text', toast);
          if (text) announce(text.textContent);
          var button = $('[data-sw-update]', toast);
          if (button) button.onclick = function () {
            userAskedReload = true;
            worker.postMessage({ type: 'SKIP_WAITING' });
          };
        }
        if (registration.waiting) offer(registration.waiting);
        registration.addEventListener('updatefound', function () {
          var worker = registration.installing;
          if (!worker) return;
          worker.addEventListener('statechange', function () {
            if (worker.state === 'installed') offer(worker);
          });
        });
      }).catch(function () { /* offline features stay off */ });
    });
  }

  // Install prompt (Chromium). iOS and Safari use "Add to Home Screen".
  var deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredPrompt = event;
    root.setAttribute('data-installable', '');
  });
  window.addEventListener('appinstalled', function () {
    deferredPrompt = null;
    root.removeAttribute('data-installable');
  });
  document.addEventListener('click', function (event) {
    if (!event.target.closest('[data-install]') || !deferredPrompt) return;
    deferredPrompt.prompt();
    deferredPrompt = null;
    root.removeAttribute('data-installable');
  });

  // Offline banner.
  function syncOnline() {
    $$('[data-offline-banner]').forEach(function (b) { b.hidden = navigator.onLine; });
  }
  window.addEventListener('online', function () {
    syncOnline();
    announce(t('Bağlantı geri geldi.'));
  });
  window.addEventListener('offline', function () {
    syncOnline();
    var banner = $('[data-offline-banner]');
    if (banner) announce(banner.textContent);
  });

  // Dock: toasts sit above the banners and the sticky bar. --dock-height on
  // <html> follows the dock's size (0 when it is empty).
  var dockObserver = null;
  function mountDock(dock) {
    if (!('ResizeObserver' in window)) return;
    if (dockObserver) dockObserver.disconnect();
    dockObserver = new ResizeObserver(function () {
      var height = dock.getBoundingClientRect().height;
      var gap = parseFloat(getComputedStyle(dock).rowGap) || 0;
      root.style.setProperty('--dock-height', height ? (height + gap) + 'px' : '0px');
    });
    dockObserver.observe(dock);
  }

  // Livewire #[On('cart:refresh')] listeners live on window: dispatch there.
  function dispatchToApp(name) {
    if (window.Livewire && typeof window.Livewire.dispatch === 'function') window.Livewire.dispatch(name);
    else window.dispatchEvent(new CustomEvent(name));
  }

  // iOS launch screen: the image must match the device's pixels, so only its
  // own link is added (tools/pwa_assets.mjs draws the set). Safari alone has
  // navigator.standalone; other browsers read the manifest.
  var SPLASH = '1320x2868 1290x2796 1260x2736 1206x2622 1179x2556 1170x2532 1125x2436 1242x2688 828x1792 750x1334 2064x2752 2048x2732 1668x2420 1668x2388 1640x2360 1620x2160 1488x2266';
  if ('standalone' in navigator && !navigator.standalone) {
    var ratio = window.devicePixelRatio || 1;
    var screenSize = Math.round(Math.min(screen.width, screen.height) * ratio) + 'x' + Math.round(Math.max(screen.width, screen.height) * ratio);
    if (SPLASH.split(' ').indexOf(screenSize) !== -1) {
      var splashLink = document.createElement('link');
      splashLink.rel = 'apple-touch-startup-image';
      splashLink.href = '/assets/splash/' + screenSize + '.png';
      document.head.appendChild(splashLink);
    }
  }

  // Back/forward cache: the page may be minutes old. Ask the server for the
  // current cart.
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) dispatchToApp('cart:refresh');
  });

  // The cart links (a[data-cart-link], its value: the badge's class) after a
  // change: the number, and the words a screen reader hears.
  window.addEventListener('cart:count', function (event) {
    var detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
    if (!detail) return;
    $$('a[data-cart-link]').forEach(function (link) {
      var badge = $('.badge--count', link);
      var spoken = $('.visually-hidden', link);
      if (link.hasAttribute('aria-label')) link.setAttribute('aria-label', detail.label);
      else if (spoken) spoken.textContent = detail.suffix;
      if (!detail.count) { if (badge) badge.remove(); return; }
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'badge badge--count ' + link.getAttribute('data-cart-link');
        badge.setAttribute('aria-hidden', 'true');
        link.appendChild(badge);
      }
      badge.textContent = String(detail.count);
    });
  });

  // One cart in every tab: a change here tells the shop's other tabs, which
  // ask the server for it when they are next looked at. Only the fact
  // travels, never the cart. The cart page is a plain form: it reloads.
  if ('BroadcastChannel' in window) {
    var cartChannel = new BroadcastChannel('cart');
    var fromOtherTab = false;
    var cartStale = false;
    window.addEventListener('cart:refresh', function () {
      if (!fromOtherTab) cartChannel.postMessage('changed');
    });
    var catchUp = function () {
      if (!cartStale || document.hidden) return;
      cartStale = false;
      if ($('form[data-cart]')) { window.location.reload(); return; }
      fromOtherTab = true;
      dispatchToApp('cart:refresh');
      fromOtherTab = false;
    };
    cartChannel.addEventListener('message', function () { cartStale = true; catchUp(); });
    document.addEventListener('visibilitychange', catchUp);
  }

  /* ---- 8a. Back-in-stock from lists -------------------------------------
     A sold-out card's "Gelince haber ver" link opens the shared dialog with
     the product filled in; without JS it goes to the form on the product.
     In a buy box the link stands for the sold-out size chosen in its form:
     the dialog carries that size and names it, so the alert waits for it
     (an alert without a size is sent as soon as any size can be bought). */
  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-stock-alert]');
    if (!trigger || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
    var dialog = $('[data-stock-alert-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    event.preventDefault();
    var form = trigger.closest('form');
    var chosen = form && $('.option--unavailable input[name="size"]:checked', form);
    var sizeName = chosen && $('.option__name', chosen.closest('.option'));
    var sizeInput = $('[data-stock-alert-size-input]', dialog);
    var name = trigger.getAttribute('data-stock-alert-name');
    $('[data-stock-alert-input]', dialog).value = trigger.getAttribute('data-stock-alert');
    if (sizeInput) sizeInput.value = chosen ? chosen.value : '';
    $('[data-stock-alert-product]', dialog).textContent = sizeName ? name + ', ' + sizeName.textContent.trim() : name;
    dialog.showModal();
    var email = $('input[type="email"]', dialog);
    if (email) email.focus();
  });

  /* ---- 8b. Top bar and tab bar on scroll (phone and tablet) ---------------
     Scrolling down hides both bars, so the content gets the whole screen;
     scrolling up (or reaching the top or the end of the page) shows them.
     They stay while a menu, dialog or field in them is in use. The page
     state is html[data-chrome="hidden"]; CSS moves the bars. */
  var chromeMedia = window.matchMedia('(max-width: 1023.98px)');

  function showChrome() { document.documentElement.removeAttribute('data-chrome'); }

  function mountChrome() {
    var root = document.documentElement;
    if (!$('.top-bar') || mountChrome.done) return;
    mountChrome.done = true;
    var last = window.scrollY;
    var travel = 0;
    var queued = false;
    var THRESHOLD = 24;

    // Looked up each time: wire:navigate swaps the page under the listeners.
    function inBars(node) {
      var bar = $('.top-bar'), tabs = $('.tab-bar');
      return !!node && !!((bar && bar.contains(node)) || (tabs && tabs.contains(node)));
    }

    function busy() {
      return !!document.querySelector('dialog[open], details.mega[open], details.dropdown[open]') || inBars(document.activeElement);
    }

    // The top bar is part of the page at its top and frosted glass below it.
    function markTop(y) { root.toggleAttribute('data-at-top', y <= 2); }
    markTop(window.scrollY);

    function update() {
      queued = false;
      var y = Math.max(0, window.scrollY);
      markTop(y);
      var delta = y - last;
      last = y;
      if (!chromeMedia.matches) { travel = 0; showChrome(); return; }
      var bar = $('.top-bar'), announcement = $('.announcement-bar');
      var top = (announcement ? announcement.offsetHeight : 0) + (bar ? bar.offsetHeight : 0);
      var end = y + window.innerHeight >= root.scrollHeight - 2;
      if (y <= top || end || busy()) { travel = 0; showChrome(); return; }
      if ((delta > 0 && travel < 0) || (delta < 0 && travel > 0)) travel = 0;
      travel += delta;
      if (travel > THRESHOLD) root.setAttribute('data-chrome', 'hidden');
      else if (travel < -THRESHOLD) showChrome();
    }

    window.addEventListener('scroll', function () {
      if (!queued) { queued = true; window.requestAnimationFrame(update); }
    }, { passive: true });
    // Keyboard users never lose the bars: focus inside shows them.
    document.addEventListener('focusin', function (event) {
      if (inBars(event.target)) showChrome();
    });
    if (chromeMedia.addEventListener) chromeMedia.addEventListener('change', showChrome);
  }

  /* ---- 9. Search palette (Cmd/Ctrl+K, "/") ------------------------------ */

  // The dialog is in the page; this opens it at once and loads js/search.js
  // (data-search-script) the first time. Without JavaScript the trigger is a
  // link to the search page.
  function searchPalette() { return $('[data-search-palette]'); }

  function loadSearch(dialog) {
    if (window.SearchPalette) { window.SearchPalette.attach(dialog); return; }
    if (loadSearch.pending) return;
    var src = dialog.getAttribute('data-search-script');
    if (!src) return;
    loadSearch.pending = true;
    var script = document.createElement('script');
    script.src = src;
    script.async = true;
    script.onerror = function () { loadSearch.pending = false; };
    document.head.appendChild(script);
  }

  var compact = window.matchMedia('(max-width: 1023.98px)');

  function openSearch() {
    var dialog = searchPalette();
    if (!dialog || typeof dialog.showModal !== 'function') return false;
    if (!dialog.open) {
      // Phone and tablet: the panel hangs from the top bar, which stays in view.
      var bar = $('.top-bar');
      if (compact.matches && bar) {
        showChrome();
        dialog.style.setProperty('--search-top', Math.max(0, Math.round(bar.getBoundingClientRect().bottom)) + 'px');
      } else {
        dialog.style.removeProperty('--search-top');
      }
      dialog.showModal();
      document.documentElement.setAttribute('data-searching', '');
      if (!dialog.searchCloseBound) {
        dialog.searchCloseBound = true;
        dialog.addEventListener('close', function () { document.documentElement.removeAttribute('data-searching'); });
      }
    }
    var input = $('[role="combobox"]', dialog);
    if (input) { input.focus(); input.select(); }
    loadSearch(dialog);
    return true;
  }

  function isTyping(el) {
    return !!(el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName)));
  }

  // WCAG 2.1.4: the one-key shortcut ("/") can be turned off on the
  // accessibility statement (data-shortcuts-toggle; localStorage
  // "shortcuts" = "off"). Cmd/Ctrl+K has a modifier and always works.
  function shortcutsOn() {
    try { return localStorage.getItem('shortcuts') !== 'off'; } catch (e) { return true; }
  }
  function mountShortcutsToggle(box) {
    var input = $('input[type="checkbox"]', box);
    if (!input) return;
    input.checked = shortcutsOn();
    box.hidden = false;
    input.addEventListener('change', function () {
      try {
        if (input.checked) localStorage.removeItem('shortcuts');
        else localStorage.setItem('shortcuts', 'off');
      } catch (e) {}
      announce(input.checked ? t('Tek tuş kısayolları açıldı.') : t('Tek tuş kısayolları kapatıldı.'));
    });
  }

  document.addEventListener('keydown', function (event) {
    if (event.defaultPrevented || event.isComposing) return;
    var key = (event.key || '').toLowerCase();
    if (key === 'k' && (event.metaKey || event.ctrlKey) && !event.altKey && !event.shiftKey) {
      if (openSearch()) event.preventDefault();
    } else if (event.key === '/' && !event.metaKey && !event.ctrlKey && !event.altKey && !isTyping(event.target)
               && !document.querySelector('dialog[open]') && shortcutsOn()) {
      if (openSearch()) event.preventDefault();
    }
  });

  document.addEventListener('click', function (event) {
    var trigger = event.target.closest('[data-search-open]');
    if (!trigger || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (openSearch()) event.preventDefault();
  });

  // Shortcut hint in the trigger: ⌘K on Apple devices, Ctrl K elsewhere.
  var apple = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent || '');
  function mountShortcut(key) {
    key.textContent = apple ? '⌘K' : 'Ctrl K';
    key.hidden = false;
  }

  /* ---- 10. Mounting --------------------------------------------------------- */

  // Modules only a few pages need load on first use, next to this file:
  // js/address.js (combobox, province → district → place) on address forms,
  // js/facets.js (live filter counts, price range slider), js/slider.js
  // (hero slider), js/gallery.js (product gallery, lightbox), js/fields.js
  // (password strength, phone, drop zone, label and engraving preview,
  // resend countdown, identity and tax number check digits, one-time code
  // paste, field errors of a novalidate form), js/content.js
  // (read more, helpful, relative time, table of contents, order cut-off
  // countdown), js/quickview.js (product quick view dialog), js/chat.js (live
  // support), js/push.js (web push), js/passkey.js (passkeys) and js/search.js (search palette). They register in window.EnhanceModules and use the
  // helpers below (window.Enhance).
  // Where they live: next to this file by default. Vite gives built files
  // hashed names and loads entries as modules (no currentScript), so the
  // script tag may say it: data-module-urls='{"fields":"/build/fields-9c1d.js"}'
  // (one URL per module, from Vite::asset) or data-modules="/js/modules/"
  // (one folder of unhashed copies).
  var tag = document.currentScript || document.querySelector('script[data-module-urls], script[data-modules]');
  var moduleUrls = {};
  try { moduleUrls = JSON.parse((tag && tag.getAttribute('data-module-urls')) || '{}'); } catch (e) { moduleUrls = {}; }
  var scriptBase = (tag && tag.getAttribute('data-modules')) ||
    ((tag && tag.src) || '/js/enhance.js').split(/[?#]/)[0].replace(/[^\/]*$/, '');
  var waiting = {};
  function lazy(name, scope, selector) {
    if (!(scope.matches && scope.matches(selector)) && !scope.querySelector(selector)) return;
    var ready = window.EnhanceModules && window.EnhanceModules[name];
    if (ready) { ready(scope); return; }
    if (waiting[name]) { waiting[name].push(scope); return; }
    waiting[name] = [scope];
    var script = document.createElement('script');
    script.src = moduleUrls[name] || scriptBase + name + '.js';
    script.async = true;
    script.onload = function () {
      var run = window.EnhanceModules && window.EnhanceModules[name];
      var scopes = waiting[name] || [];
      waiting[name] = null;
      if (run) scopes.forEach(function (one) { if (one.isConnected) run(one); });
    };
    script.onerror = function () { waiting[name] = null; };
    document.head.appendChild(script);
  }

  // Runs fn once per element matching selector inside scope (or scope itself).
  var enhanced = new WeakMap();
  function each(scope, selector, key, fn) {
    var list = $$(selector, scope);
    if (scope.matches && scope.matches(selector)) list.unshift(scope);
    list.forEach(function (el) {
      var done = enhanced.get(el);
      if (!done) { done = {}; enhanced.set(el, done); }
      if (done[key]) return;
      done[key] = true;
      fn(el);
    });
  }

  function mount(scope) {
    scope = scope && scope.nodeType === 1 ? scope : document.body;
    if (!scope) return;
    $$('input[maxlength], textarea[maxlength]', scope).forEach(syncCounter);
    $$('[data-quantity]', scope).forEach(syncStepper);
    $$('[data-indeterminate]', scope).forEach(function (box) { box.indeterminate = true; });
    each(scope, '[data-max]', 'limit', function (group) {
      $$('input[type="checkbox"]:disabled', group).forEach(function (b) { b.setAttribute('data-unavailable', ''); });
      syncLimit(group);
    });
    // Server-side errors (full page or Livewire): the summary the server
    // printed with autofocus takes the focus once. A summary without it (a
    // documentation sample) leaves the page where it is.
    each(scope, '.error-summary[autofocus]', 'summary', function (el) { el.focus(); });
    // Device wallets (decision 0148): the Apple Pay and Google Pay buttons
    // stay hidden until the device can pay with them; Apple Pay on Safari with
    // a card in Wallet, Google Pay on Chrome and Android. Without script the
    // row stays hidden and the ordinary wallets and the card form remain.
    each(scope, '[data-device-wallets]', 'wallets', function (row) {
      var apple = !!(window.ApplePaySession && window.ApplePaySession.canMakePayments && window.ApplePaySession.canMakePayments());
      var google = !apple && !!window.PaymentRequest && /Android|CrOS|Chrome\//.test(navigator.userAgent);
      var shown = 0;
      $$('[data-wallet]', row).forEach(function (button) {
        button.hidden = !(button.getAttribute('data-wallet') === 'applepay' ? apple : google);
        if (!button.hidden) shown++;
      });
      row.hidden = !shown;
    });
    each(scope, '[data-buy-box] .buy-box__actions', 'sticky', mountStickyBuy);
    each(scope, '[data-sticky-checkout]', 'sticky-checkout', mountStickyCheckout);
    lazy('gallery', scope, '.gallery, [data-lightbox]');
    lazy('slider', scope, '[data-slider]');
    each(scope, '[data-mega-showcase]', 'mega', mountMegaShowcase);
    mountChrome();
    each(scope, '.site-footer', 'footer', mountFooterGroups);
    each(scope, '.scroller__track', 'scroller', mountScroller);
    each(scope, '.table-wrap', 'scrollArea', mountScrollArea);
    each(scope, '.tabs', 'tabStrip', mountTabStrip);
    each(scope, '[data-cookie-banner]', 'cookie', mountCookieBanner);
    each(scope, '[data-cookie-form]', 'cookieForm', syncCookieSwitches);
    each(scope, '[data-passkey-login]', 'passkey', mountPasskey);
    each(scope, '[data-dock]', 'dock', mountDock);
    each(scope, '[data-shortcut]', 'shortcut', mountShortcut);
    each(scope, '[data-shortcuts-toggle]', 'shortcutsToggle', mountShortcutsToggle);
    lazy('address', scope, 'select[data-combobox], [data-address]');
    lazy('facets', scope, 'form[data-facet-count], [data-range]');
    $$('[data-lazy]', scope).concat(scope.matches && scope.matches('[data-lazy]') ? [scope] : []).forEach(mountLazy);
    lazy('fields', scope, 'form[data-gift-card], [data-password-strength], input[data-phone], .file-input, .label-preview, [data-engrave], [data-countdown], [data-validate], form[data-checkout], form[data-cart], form[data-live-summary], form[novalidate], [aria-invalid="true"], input[autocomplete="one-time-code"], [data-payment-fields]');
    lazy('content', scope, '[data-read-more], time[data-relative], [data-helpful], [data-cutoff], [data-until], [data-toc]');
    lazy('quickview', scope, 'a[data-quick-view]');
    lazy('chat', scope, '[data-chat]');
    lazy('push', scope, '[data-push]');
    lazy('passkey', scope, '[data-passkey-login], form[data-passkey-add]');
    // The search page (decision 0130): live results need search.js now.
    each(scope, '[data-search-live]', 'searchLive', function (root) {
      if (window.SearchPalette) window.SearchPalette.live(root);
      else loadSearch(root);
    });
    each(scope, 'form', 'required', function (form) { if (form.querySelector('[data-required-if]')) syncRequired(form); });
    syncOnline();
  }

  window.Enhance = { $: $, $$: $$, t: t, announce: announce, each: each, reduceMotion: reduceMotion, scrollBehavior: scrollBehavior,
    openDialog: openDialog, mount: mount, money: money, approx: approx, codeFirst: codeFirst, dateText: dateText };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { mount(); });
  else mount();

  // Livewire: wire:navigate swaps the page without reloading this file. It
  // also replaces the <html> attributes, so the js class comes back here.
  // The first livewire:navigated fires on the initial load: skip the focus
  // move there.
  var navigations = 0;
  document.addEventListener('livewire:navigated', function () {
    root.classList.add('js');
    if (deferredPrompt) root.setAttribute('data-installable', '');
    mount();
    if (navigations++ > 0) {
      var main = document.getElementById('content');
      if (main) main.focus({ preventScroll: true });
      announce(document.title);
    }
    // Long app sessions never reload: look for a new version now and then.
    if (swRegistration && Date.now() - swCheckedAt > 30 * 60 * 1000) {
      swCheckedAt = Date.now();
      swRegistration.update().catch(function () {});
    }
  });

  // Component updates morph parts of the DOM.
  function hookLivewire() {
    if (window.Livewire && typeof window.Livewire.hook === 'function') {
      window.Livewire.hook('morphed', function (payload) { mount(payload && payload.el); });
    }
  }
  if (window.Livewire && typeof window.Livewire.hook === 'function') hookLivewire();
  else document.addEventListener('livewire:init', hookLivewire);
})();
