/*
 * Product gallery (counter, thumbnails) and the full screen lightbox.
 * Loaded by js/enhance.js the first time a page needs it; uses its helpers
 * (window.Enhance) and its English strings (t). Strings here are collected
 * into enhance.js's STRINGS block by tools/build.py.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, t = E.t, each = E.each;
  var scrollBehavior = E.scrollBehavior;

  // Gallery: counter and thumbnails follow the swipe; thumbnails scroll the track.
  function mountGallery(gallery) {
    var track = $('.gallery__track', gallery);
    var counter = $('[data-gallery-counter]', gallery);
    var thumbs = $$('.gallery__thumb', gallery);
    var slides = $$('.gallery__slide', gallery);
    if (!track || !slides.length) return;
    var frame = 0;
    track.addEventListener('scroll', function () {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(function () {
        var index = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
        index = Math.max(0, Math.min(slides.length - 1, index));
        if (counter) counter.textContent = (index + 1) + ' / ' + slides.length;
        thumbs.forEach(function (t, i) {
          if (i === index) t.setAttribute('aria-current', 'true');
          else t.removeAttribute('aria-current');
        });
      });
    }, { passive: true });
    function current() {
      return Math.max(0, Math.min(slides.length - 1, Math.round(track.scrollLeft / Math.max(1, track.clientWidth))));
    }
    function go(i) {
      track.scrollTo({ left: slides[i].offsetLeft - track.offsetLeft, behavior: scrollBehavior() });
    }
    thumbs.forEach(function (thumb, i) {
      thumb.addEventListener('click', function (event) {
        event.preventDefault();
        go(i);
      });
    });
    // Previous / next (thumbnail-rail layout): wraps at the ends.
    $$('[data-gallery-step]', gallery).forEach(function (button) {
      button.addEventListener('click', function () {
        var n = current() + Number(button.getAttribute('data-gallery-step'));
        go((n + slides.length) % slides.length);
      });
    });
  }

  // Full screen viewer: opens at the image that was chosen (data-gallery-index
  // on the gallery button), counter and previous / next follow the strip.
  function lightboxGo(box, index, smooth) {
    var items = $$('.lightbox__item', box);
    var body = $('.lightbox__body', box);
    if (!items[index] || !body) return;
    var item = items[index];
    body.scrollTo({ left: item.offsetLeft - body.offsetLeft - (body.clientWidth - item.offsetWidth) / 2,
                    behavior: smooth ? scrollBehavior() : 'auto' });
  }

  function lightboxIndex(box) {
    var body = $('.lightbox__body', box);
    var items = $$('.lightbox__item', box);
    var middle = body.scrollLeft + body.clientWidth / 2;
    var best = 0;
    items.forEach(function (item, i) {
      var centre = item.offsetLeft - body.offsetLeft + item.offsetWidth / 2;
      var bestCentre = items[best].offsetLeft - body.offsetLeft + items[best].offsetWidth / 2;
      if (Math.abs(centre - middle) < Math.abs(bestCentre - middle)) best = i;
    });
    return best;
  }

  function mountLightbox(box) {
    var body = $('.lightbox__body', box);
    var counter = $('[data-lightbox-counter]', box);
    var count = $$('.lightbox__item', box).length;
    if (!body) return;
    var frame = 0;
    // A video plays only while it is the one on the screen; it has no zoom.
    function current() {
      var index = lightboxIndex(box);
      if (counter) counter.textContent = (index + 1) + ' / ' + count;
      $$('.lightbox__item', box).forEach(function (item, i) {
        var video = $('video', item);
        if (video && i !== index) video.pause();
        if (i === index && zoom) zoom.hidden = !!video;
      });
    }
    body.addEventListener('scroll', function () {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(current);
    }, { passive: true });
    // Zoom: twice the size, centred; another picture or closing ends it.
    var zoom = $('[data-lightbox-zoom]', box);
    function setZoom(on) {
      if (!zoom || on === box.classList.contains('lightbox--zoomed')) return;
      var index = lightboxIndex(box);
      box.classList.toggle('lightbox--zoomed', on);
      zoom.setAttribute('aria-pressed', String(on));
      var item = $$('.lightbox__item', box)[index];
      item.tabIndex = on ? 0 : -1;
      if (on) {
        item.scrollTo((item.scrollWidth - item.clientWidth) / 2, (item.scrollHeight - item.clientHeight) / 2);
        item.focus({ preventScroll: true });
      } else {
        item.removeAttribute('tabindex');
      }
      lightboxGo(box, index, false);
    }
    if (zoom) zoom.addEventListener('click', function () { setZoom(!box.classList.contains('lightbox--zoomed')); });
    box.addEventListener('close', function () {
      setZoom(false);
      $$('video', box).forEach(function (video) { video.pause(); });
    });
    $$('[data-lightbox-step]', box).forEach(function (button) {
      button.addEventListener('click', function () {
        setZoom(false);
        var n = lightboxIndex(box) + Number(button.getAttribute('data-lightbox-step'));
        lightboxGo(box, (n + count) % count, true);
      });
    });
  }

  document.addEventListener('click', function (event) {
    var opener = event.target.closest('[data-gallery-index]');
    if (!opener) return;
    var box = document.getElementById(opener.getAttribute('commandfor'));
    if (!box) return;
    var index = Number(opener.getAttribute('data-gallery-index'));
    // The dialog opens after this click (invoker command): place the strip then.
    requestAnimationFrame(function () {
      lightboxGo(box, index, false);
      // Chosen by its play mark: the video starts (a click allows the sound).
      var item = $$('.lightbox__item', box)[index];
      var video = item && $('video', item);
      var zoom = $('[data-lightbox-zoom]', box);
      if (zoom) zoom.hidden = !!video;
      if (video) {
        var started = video.play();
        if (started) started.catch(function () { /* the controls stay */ });
      }
    });
  });

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.gallery = function (scope) {
    each(scope, '.gallery', 'gallery', mountGallery);
    each(scope, '[data-lightbox]', 'lightbox', mountLightbox);
  };
})();
