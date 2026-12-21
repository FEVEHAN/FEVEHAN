/*
 * Search palette (Cmd/Ctrl+K, "/", or any [data-search-open] link).
 * enhance.js opens the server-rendered <dialog> at once and loads this file
 * the first time; until it arrives the field already works as a plain search
 * form (Enter submits to the results page).
 *
 * Pattern: dialog + combobox (focus stays in the field) + grouped listbox,
 * the active option set with aria-activedescendant (WAI-ARIA APG).
 *   ↑ ↓        move through the options (wraps)
 *   Enter      open the active option, or search for the typed text
 *   Esc        clear the field; again closes the dialog
 *
 * Matching runs on the index (data-search-palette = JSON URL), in the
 * browser, so every key press answers at once and offline after one load:
 *   - Turkish folding: "gul", "GÜL" and "gül" are the same word
 *   - every typed word must match: a word start (best), inside a word, or
 *     within 1 typo (2 from 7 letters; transposed letters count as one)
 *   - plural and case endings dropped (mumlar → mum) and synonyms (index
 *     "synonyms": "oda kokusu" finds sprays and diffusers, "buhur" incense)
 *   - nothing found: "Bunu mu demek istediniz" with the closest known word
 * Recent searches: localStorage "search:recent" (5, newest first), never
 * sent anywhere; a "clear" option removes them.
 *
 * Every string comes from the index (text), already in the page's language.
 *
 * The search page (decision 0130, [data-search-live]) uses the same index
 * and matching: its field rewrites the result groups under it as the
 * shopper types (links, not a listbox: Tab moves through them), says the
 * count in words, keeps “see every result” pointing at the typed text and
 * lists this device's recent searches beside them.
 */
(function () {
  'use strict';

  var RECENT_KEY = 'search:recent';
  var RECENT_MAX = 5;
  var FOLD = { 'ç': 'c', 'ğ': 'g', 'ı': 'i', 'ö': 'o', 'ş': 's', 'ü': 'u', 'â': 'a', 'î': 'i', 'û': 'u', 'é': 'e' };

  function fold(text) {
    return String(text || '').toLocaleLowerCase('tr').replace(/[çğıöşüâîûé]/g, function (c) { return FOLD[c]; });
  }

  function words(text) {
    return fold(text).split(/[^a-z0-9]+/).filter(Boolean);
  }

  // Turkish endings a shopper adds to a product word: plural, then case or
  // possessive (mumlar, mumlari, difuzorlerde). Only from five letters on,
  // so short words ("lale") keep their letters.
  function stem(word) {
    if (word.length < 5) return word;
    var cut = word.replace(/(lar|ler)(i|in|e|a|da|de|dan|den|im|imiz)?$/, '');
    return cut.length >= 3 ? cut : word;
  }

  // Optimal string alignment distance (Damerau-Levenshtein with adjacent
  // transpositions), stopped early once it passes max.
  function distance(a, b, max) {
    if (Math.abs(a.length - b.length) > max) return max + 1;
    var prev2 = [], prev = [], row, i, j;
    for (j = 0; j <= b.length; j++) prev[j] = j;
    for (i = 1; i <= a.length; i++) {
      row = [i];
      var best = i;
      for (j = 1; j <= b.length; j++) {
        var cost = a.charAt(i - 1) === b.charAt(j - 1) ? 0 : 1;
        var v = Math.min(prev[j] + 1, row[j - 1] + 1, prev[j - 1] + cost);
        if (i > 1 && j > 1 && a.charAt(i - 1) === b.charAt(j - 2) && a.charAt(i - 2) === b.charAt(j - 1)) {
          v = Math.min(v, prev2[j - 2] + 1);
        }
        row[j] = v;
        if (v < best) best = v;
      }
      if (best > max) return max + 1;
      prev2 = prev;
      prev = row;
    }
    return prev[b.length];
  }

  function allowedTypos(word) {
    return word.length >= 7 ? 2 : word.length >= 4 ? 1 : 0;
  }

  function format(text, values) {
    return String(text || '').replace(/:(\w+)/g, function (all, key) {
      return Object.prototype.hasOwnProperty.call(values, key) ? values[key] : all;
    });
  }

  function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function readRecent() {
    try {
      var list = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
      return Array.isArray(list) ? list.filter(function (q) { return typeof q === 'string' && q; }).slice(0, RECENT_MAX) : [];
    } catch (e) { return []; }
  }

  function writeRecent(list) {
    try {
      if (list.length) localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
      else localStorage.removeItem(RECENT_KEY);
    } catch (e) { /* private mode or full storage: recent searches are optional */ }
  }

  function remember(query) {
    query = query.trim();
    if (!query) return;
    var key = fold(query);
    writeRecent([query].concat(readRecent().filter(function (q) { return fold(q) !== key; })));
  }

  // Mark the matched word starts in the title. Folding keeps one character
  // per character, so positions in the folded text are positions in the title.
  function highlight(title, queryWords) {
    var folded = fold(title);
    var marks = [];
    queryWords.forEach(function (w) {
      var re = new RegExp('(^|[^a-z0-9])(' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'g');
      var m;
      while ((m = re.exec(folded))) {
        var start = m.index + m[1].length;
        marks.push([start, start + w.length]);
        if (re.lastIndex === m.index) re.lastIndex++;
      }
    });
    if (!marks.length || folded.length !== title.length) return escapeHtml(title);
    marks.sort(function (a, b) { return a[0] - b[0]; });
    var out = '', at = 0;
    marks.forEach(function (r) {
      if (r[0] < at) return;
      out += escapeHtml(title.slice(at, r[0])) + '<mark>' + escapeHtml(title.slice(r[0], r[1])) + '</mark>';
      at = r[1];
    });
    return out + escapeHtml(title.slice(at));
  }

  // The row's picture: the design system's stand-in (v: "jar clay") or
  // the product image (i, what Laravel sends).
  function pictureHtml(item) {
    if (item.v) {
      var v = item.v.split(' ');
      return '<span class="media media--4x5 search-option__media" aria-hidden="true"><span class="mockup mockup--'
        + escapeHtml(v[0]) + ' mockup--' + escapeHtml(v[1] || '') + '"><i></i></span></span>';
    }
    return '<img class="search-option__media" src="' + escapeHtml(item.i) + '" alt="" width="40" height="50" loading="lazy">';
  }

  function Palette(dialog) {
    this.dialog = dialog;
    this.form = dialog.querySelector('form');
    this.input = dialog.querySelector('[role="combobox"]');
    this.list = dialog.querySelector('[data-search-results]');
    this.status = dialog.querySelector('[data-search-status]');
    this.initial = this.list.innerHTML;
    this.index = null;
    // Shown while the index loads, or when it cannot: from enhance.js's
    // dictionary; the index's own text replaces them once it arrives.
    var t = window.Enhance && window.Enhance.t ? window.Enhance.t : function (s) { return s; };
    this.text = {
      recent: t('Son Aramalar'),
      clear_recent: t('Son aramaları temizle'),
      recent_cleared: t('Son aramalar temizlendi.'),
      loading: t('Yükleniyor…'),
      load_failed: t('Öneriler yüklenemedi. Aramak için Enter’a basın.')
    };
    this.active = -1;
    this.timer = 0;
    this.load();
    this.bind();
    this.render();
  }

  Palette.prototype.load = function () {
    var self = this;
    var url = this.dialog.getAttribute('data-search-palette') || this.dialog.getAttribute('data-search-live');
    if (!url || !window.fetch) return;
    fetch(url, { credentials: 'same-origin' }).then(function (response) {
      if (!response.ok) throw new Error(response.status);
      return response.json();
    }).then(function (data) {
      var text = data.text || {};
      Object.keys(text).forEach(function (key) { self.text[key] = text[key]; });
      self.groups = data.groups || [];
      // Synonyms: every folded word or phrase points at its whole group.
      self.synonyms = {};
      (data.synonyms || []).forEach(function (group) {
        var folded = group.map(function (s) { return words(s).join(' '); });
        folded.forEach(function (key) {
          self.synonyms[key] = (self.synonyms[key] || []).concat(folded.filter(function (other) { return other !== key; }));
        });
      });
      self.index = (data.items || []).map(function (item) {
        return {
          item: item,
          title: words(item.t),
          all: words([item.t, item.m, item.s].join(' '))
        };
      });
      self.vocabulary = {};
      self.index.forEach(function (entry) {
        entry.all.forEach(function (w) { if (w.length > 2) self.vocabulary[w] = true; });
      });
      self.render();
    }).catch(function () {
      self.failed = true;
      self.render();
    });
  };

  Palette.prototype.bind = function () {
    var self = this;
    this.input.addEventListener('input', function () { self.render(); });
    this.form.addEventListener('change', function (event) {
      if (event.target.matches('[data-search-scope]')) { self.render(); self.input.focus(); }
    });
    this.input.addEventListener('keydown', function (event) {
      if (event.isComposing) return;
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        self.move(event.key === 'ArrowDown' ? 1 : -1);
      } else if (event.key === 'Enter') {
        var option = self.options()[self.active];
        if (option) { event.preventDefault(); self.choose(option); }
      }
    });
    // Esc: first clear the field, then close (the dialog's own cancel).
    this.dialog.addEventListener('cancel', function (event) {
      if (self.input.value) {
        event.preventDefault();
        self.input.value = '';
        self.render();
        self.input.focus();
      }
    });
    this.dialog.addEventListener('close', function () { self.setActive(-1); });
    this.form.addEventListener('submit', function () { remember(self.input.value); });
    // Pointer: keep focus in the field, choose on click.
    this.list.addEventListener('mousedown', function (event) {
      if (event.target.closest('[role="option"]')) event.preventDefault();
    });
    this.list.addEventListener('click', function (event) {
      var option = event.target.closest('[role="option"]');
      if (option) self.choose(option);
    });
    this.list.addEventListener('mousemove', function (event) {
      var option = event.target.closest('[role="option"]');
      if (option) self.setActive(self.options().indexOf(option), true);
    });
  };

  Palette.prototype.options = function () {
    return Array.prototype.slice.call(this.list.querySelectorAll('[role="option"]'));
  };

  Palette.prototype.setActive = function (n, fromPointer) {
    var options = this.options();
    this.active = n;
    options.forEach(function (o, i) { o.setAttribute('aria-selected', i === n ? 'true' : 'false'); });
    if (options[n]) {
      this.input.setAttribute('aria-activedescendant', options[n].id);
      if (!fromPointer) options[n].scrollIntoView({ block: 'nearest' });
    } else {
      this.input.removeAttribute('aria-activedescendant');
    }
  };

  Palette.prototype.move = function (step) {
    var count = this.options().length;
    if (!count) return;
    var n = this.active + step;
    if (n >= count) n = 0;
    if (n < 0) n = count - 1;
    this.setActive(n);
  };

  Palette.prototype.choose = function (option) {
    var action = option.getAttribute('data-action');
    if (action === 'clear-recent') {
      writeRecent([]);
      this.render();
      this.announce(this.text.recent_cleared);
      return;
    }
    var href = option.getAttribute('data-href');
    if (href) {
      if (this.input.value.trim()) remember(this.input.value);
      location.href = href;
      return;
    }
    var query = option.getAttribute('data-query');
    if (query) {
      this.input.value = query;
      remember(query);
      if (typeof this.form.requestSubmit === 'function') this.form.requestSubmit();
      else this.form.submit();
    }
  };

  Palette.prototype.scope = function () {
    var checked = this.form.querySelector('[data-search-scope]:checked');
    return checked ? checked.value : 'all';
  };

  // Query terms with what else they may match: the word, its stem and its
  // synonyms (a two-word synonym such as "oda kokusu" counts as one term).
  Palette.prototype.terms = function (query) {
    var list = words(query).map(stem), terms = [], syn = this.synonyms || {};
    for (var i = 0; i < list.length; i++) {
      var pair = i + 1 < list.length ? list[i] + ' ' + list[i + 1] : null;
      if (pair && syn[pair]) { terms.push([pair].concat(syn[pair])); i++; continue; }
      terms.push([list[i]].concat(syn[list[i]] || []));
    }
    return terms;
  };

  Palette.prototype.search = function (query) {
    var terms = this.terms(query);
    var queryWords = words(query);
    var scope = this.scope();
    var groupScope = {};
    (this.groups || []).forEach(function (g) { groupScope[g[0]] = g[2]; });
    var found = [];
    var phrase = queryWords.join(' ');
    this.index.forEach(function (entry) {
      if (scope !== 'all' && groupScope[entry.item.k] !== scope) return;
      var score = 0;
      var text = ' ' + entry.all.join(' ') + ' ';
      var titleText = ' ' + entry.title.join(' ') + ' ';
      for (var q = 0; q < terms.length; q++) {
        var best = 0;
        for (var a = 0; a < terms[q].length && best < 4; a++) {
          var w = terms[q][a];
          var exact = a === 0 ? 1 : 0.9;   // a synonym ranks a little below the typed word
          if (w.indexOf(' ') > 0) {
            if (titleText.indexOf(' ' + w) >= 0) best = Math.max(best, 4 * exact);
            else if (text.indexOf(' ' + w) >= 0) best = Math.max(best, 2 * exact);
            continue;
          }
          for (var i = 0; i < entry.all.length && best < 4; i++) {
            var word = entry.all[i];
            var inTitle = i < entry.title.length;
            if (word.indexOf(w) === 0) best = Math.max(best, (inTitle ? 4 : 2) * exact);
            else if (w.length > 2 && word.indexOf(w) > 0) best = Math.max(best, (inTitle ? 2 : 1) * exact);
            else if (a === 0) {
              var max = allowedTypos(w);
              if (max && best < 1 && distance(w, word.slice(0, w.length + 1), max) <= max) best = inTitle ? 1.5 : 0.75;
            }
          }
        }
        if (!best) return;
        score += best;
      }
      if (entry.title.join(' ').indexOf(phrase) === 0) score += 3;
      found.push({ entry: entry, score: score });
    });
    found.sort(function (a, b) { return b.score - a.score || a.entry.item.t.length - b.entry.item.t.length; });
    return found;
  };

  Palette.prototype.suggest = function (query) {
    var self = this;
    var fixed = words(query).map(function (w) {
      if (self.vocabulary[w]) return w;
      var best = null, bestD = 3;
      Object.keys(self.vocabulary).forEach(function (v) {
        var d = distance(w, v, 2);
        if (d < bestD) { bestD = d; best = v; }
      });
      return best || w;
    }).join(' ');
    return fixed !== words(query).join(' ') ? fixed : null;
  };

  Palette.prototype.option = function (id, html, attrs) {
    return '<div class="search-option" role="option" id="' + id + '" aria-selected="false" ' + attrs + '>' + html + '</div>';
  };

  Palette.prototype.group = function (id, label, body) {
    return '<div role="group" aria-labelledby="' + id + '"><p class="search-palette__group" id="' + id + '" role="none">'
      + escapeHtml(label) + '</p>' + body + '</div>';
  };

  Palette.prototype.render = function () {
    var self = this;
    var query = this.input.value.trim();
    var html = '';
    var count = 0;
    if (!query) {
      var recent = readRecent();
      if (recent.length) {
        html += this.group('sp-g-recent', this.text.recent || '', recent.map(function (q, i) {
          return self.option('sp-recent-' + i, self.iconHtml('history') + '<span class="search-option__title">' + escapeHtml(q) + '</span>',
            'data-query="' + escapeHtml(q) + '"');
        }).join('') + this.option('sp-recent-clear', '<span class="search-option__title">'
          + escapeHtml(this.text.clear_recent || '') + '</span>', 'data-action="clear-recent"'));
      }
      this.list.innerHTML = html + this.initial;
      this.setActive(-1);
      this.announce('');
      return;
    }
    if (!this.index) {
      this.list.innerHTML = '<p class="search-palette__empty">' + escapeHtml(this.failed ? this.text.load_failed || '' : this.text.loading || '') + '</p>';
      this.setActive(-1);
      return;
    }
    var found = this.search(query);
    var queryWords = words(query);
    (this.groups || []).forEach(function (g) {
      var rows = found.filter(function (f) { return f.entry.item.k === g[0]; }).slice(0, g[3]);
      if (!rows.length) return;
      html += self.group('sp-g-' + g[0], g[1], rows.map(function (f, i) {
        var item = f.entry.item;
        count++;
        var media = item.v || item.i
          ? pictureHtml(item)
          : self.iconHtml({ collection: 'grid', note: 'leaf', article: 'book', help: 'help' }[item.k] || 'search');
        return self.option('sp-' + g[0] + '-' + i,
          media + '<span class="search-option__text"><span class="search-option__title">' + highlight(item.t, queryWords) + '</span>'
          + (item.m ? '<span class="search-option__meta">' + escapeHtml(item.m) + '</span>' : '') + '</span>'
          + (item.e ? '<span class="search-option__end">' + escapeHtml(item.e) + '</span>' : ''),
          'data-href="' + escapeHtml(item.u) + '"');
      }).join(''));
    });
    var suggestion = count ? null : this.suggest(query);
    var empty = count ? '' : '<p class="search-palette__empty">' + escapeHtml(format(this.text.no_results, { query: query })) + '</p>';
    var tail = '';
    if (suggestion) {
      tail += this.option('sp-suggest', this.iconHtml('search') + '<span class="search-option__title">'
        + escapeHtml(format(this.text.did_you_mean, { suggestion: suggestion })) + '</span>', 'data-query="' + escapeHtml(suggestion) + '"');
    }
    tail += this.option('sp-all', this.iconHtml('arrow-right') + '<span class="search-option__title">'
      + escapeHtml(format(this.text.see_all, { query: query })) + '</span>', 'data-query="' + escapeHtml(query) + '"');
    this.list.innerHTML = empty + html + '<div role="group" aria-label="' + escapeHtml(format(this.text.see_all, { query: query })) + '">' + tail + '</div>';
    this.setActive(count ? 0 : -1);
    this.announce(count === 1 ? this.text.one_result : count ? format(this.text.results, { count: count }) : format(this.text.no_results, { query: query }));
  };

  Palette.prototype.iconHtml = function (name) {
    var use = this.dialog.querySelector('.search-palette__icon use');
    var sprite = use ? (use.getAttribute('href') || '').split('#')[0] : '';
    return '<svg class="icon search-option__icon" aria-hidden="true" focusable="false"><use href="' + escapeHtml(sprite) + '#' + name + '"></use></svg>';
  };

  // Polite and debounced: one announcement after typing stops, not one per key.
  Palette.prototype.announce = function (message) {
    var status = this.status;
    if (!status) return;
    clearTimeout(this.timer);
    this.timer = setTimeout(function () { status.textContent = message || ''; }, 500);
  };


  /* ---- The search page: live results under the field ------------------- */
  function Live(root) {
    var main = root.querySelector('.search-page__results');
    this.dialog = root;
    this.input = main && main.id ? document.querySelector('[aria-controls="' + main.id + '"]') : null;
    if (!this.input || !this.input.form) return;
    this.form = this.input.form;
    this.groupsBox = root.querySelector('[data-search-groups]');
    this.summary = root.querySelector('[data-search-summary]');
    this.all = root.querySelector('[data-search-all]');
    this.status = root.querySelector('[data-search-status]');
    var idle = root.querySelector('template[data-search-idle]');
    this.idle = idle ? idle.innerHTML : '';
    this.recentBox = root.querySelector('[data-search-recent]');
    var t = window.Enhance && window.Enhance.t ? window.Enhance.t : function (x) { return x; };
    this.text = { recent_cleared: t('Son aramalar temizlendi.') };
    this.timer = 0;
    this.showRecent();
    this.load();
    this.bind();
  }

  Live.prototype = Object.create(Palette.prototype);

  Live.prototype.svg = function (name, cls) {
    var use = document.querySelector('svg use[href*="#"]');
    var sprite = use ? (use.getAttribute('href') || '').split('#')[0] : '';
    return '<svg class="' + cls + '" aria-hidden="true" focusable="false"><use href="' + escapeHtml(sprite) + '#' + name + '"></use></svg>';
  };

  Live.prototype.iconHtml = function (name) { return this.svg(name, 'icon search-option__icon'); };

  Live.prototype.url = function (query) {
    return (this.form.getAttribute('action') || '') + '?q=' + encodeURIComponent(query).replace(/%20/g, '+');
  };

  Live.prototype.bind = function () {
    var self = this;
    this.input.addEventListener('input', function () { self.render(); });
    this.form.addEventListener('submit', function () { remember(self.input.value); });
    var clear = this.recentBox && this.recentBox.querySelector('form[data-search-clear]');
    if (clear) {
      clear.addEventListener('submit', function (event) {
        event.preventDefault();
        writeRecent([]);
        self.recentBox.hidden = true;
        self.input.focus();
        self.announce(self.text.recent_cleared);
      });
    }
  };

  // This device's recent searches, when there are any, replace the sample.
  Live.prototype.showRecent = function () {
    var list = this.recentBox && this.recentBox.querySelector('[data-search-recent-list]');
    var recent = readRecent();
    if (!list || !recent.length) return;
    var self = this;
    list.innerHTML = recent.map(function (q) {
      return '<li><a class="chip" href="' + escapeHtml(self.url(q)) + '">' + self.svg('history', 'icon icon--sm') + escapeHtml(q) + '</a></li>';
    }).join('');
  };

  Live.prototype.row = function (item, queryWords) {
    var media = item.v || item.i
      ? pictureHtml(item)
      : this.iconHtml({ collection: 'grid', note: 'leaf', article: 'book', help: 'help' }[item.k] || 'search');
    var title = highlight(item.t, queryWords);
    var why = '';
    if (item.n && title.indexOf('<mark>') < 0) {
      var notes = highlight(item.n, queryWords);
      if (notes.indexOf('<mark>') >= 0) why = '<span class="search-option__why">' + escapeHtml(this.text.why_notes || '') + ' ' + notes + '</span>';
    }
    return '<li><a class="search-option search-option--lg" href="' + escapeHtml(item.u) + '">' + media
      + '<span class="search-option__text"><span class="search-option__title">' + title + '</span>'
      + (item.m ? '<span class="search-option__meta">' + escapeHtml(item.m) + '</span>' : '') + why + '</span>'
      + (item.e ? '<span class="search-option__end">' + escapeHtml(item.e) + '</span>' : '') + '</a></li>';
  };

  Live.prototype.render = function () {
    var self = this;
    var query = this.input.value.trim();
    // The server draws the groups, the summary and the link to every result only
    // when it has results: on the empty page there is nothing to redraw.
    if (!this.groupsBox || !this.summary || !this.all) return;
    if (!query) {
      this.groupsBox.innerHTML = this.idle;
      this.summary.hidden = true;
      this.all.hidden = true;
      this.announce('');
      return;
    }
    // Until the index arrives (or if it cannot), the server's rows stay.
    if (!this.index) return;
    var found = this.search(query);
    var queryWords = words(query);
    var html = '', total = 0;
    (this.groups || []).forEach(function (g) {
      var rows = found.filter(function (f) { return f.entry.item.k === g[0]; });
      if (!rows.length) return;
      total += rows.length;
      html += '<section class="search-group" aria-labelledby="sl-' + g[0] + '"><h2 class="search-group__title" id="sl-' + g[0] + '">'
        + escapeHtml(g[1]) + ' <span class="search-group__count">' + rows.length + '</span></h2><ul class="search-group__list" role="list">'
        + rows.slice(0, g[3]).map(function (f) { return self.row(f.entry.item, queryWords); }).join('') + '</ul></section>';
    });
    if (!total) {
      var suggestion = this.suggest(query);
      html = '<p class="search-page__summary">' + escapeHtml(format(this.text.no_results, { query: query })) + '</p>'
        + (suggestion ? '<p><a class="link-arrow" href="' + escapeHtml(this.url(suggestion)) + '">'
          + escapeHtml(format(this.text.did_you_mean, { suggestion: suggestion })) + this.svg('arrow-right', 'icon icon--sm') + '</a></p>' : '')
        // Never a dead end: the best sellers stay under the message.
        + this.idle;
    }
    this.groupsBox.innerHTML = html;
    this.summary.hidden = !total;
    this.summary.textContent = format(this.text.summary, { query: query, count: total });
    this.all.hidden = !total;
    this.all.setAttribute('href', this.url(query));
    var label = format(total === 1 ? this.text.all_one : this.text.all_results, { query: query, count: total });
    var textNode = Array.prototype.filter.call(this.all.childNodes, function (n) { return n.nodeType === 3; })[0];
    if (textNode) textNode.nodeValue = label;
    this.announce(total ? this.summary.textContent : format(this.text.no_results, { query: query }));
  };

  var instances = typeof WeakMap === 'function' ? new WeakMap() : null;
  window.SearchPalette = {
    attach: function (dialog) {
      if (!dialog || !instances || instances.has(dialog)) return;
      instances.set(dialog, new Palette(dialog));
    },
    live: function (root) {
      if (!root || !instances || instances.has(root)) return;
      instances.set(root, new Live(root));
    }
  };
  window.SearchPalette.attach(document.querySelector('[data-search-palette]'));
  Array.prototype.forEach.call(document.querySelectorAll('[data-search-live]'), window.SearchPalette.live);
})();
