/*
 * Hero slider: arrows, dots, autoplay with pause, video slides.
 * Loaded by js/enhance.js the first time a page needs it; uses its helpers
 * (window.Enhance) and its English strings (t). Strings here are collected
 * into enhance.js's STRINGS block by tools/build.py.
 */
(function () {
  'use strict';
  var E = window.Enhance;
  if (!E) return;
  var $ = E.$, $$ = E.$$, t = E.t, each = E.each;
  var reduceMotion = E.reduceMotion, scrollBehavior = E.scrollBehavior;

  // Hero slider: arrows, dots with a progress line, autoplay and pause.
  // Autoplay pauses while the mouse is over it, while keyboard focus is in it,
  // while the tab is hidden or the slider is off screen; it starts paused with
  // reduced motion. The pause button (aria-pressed) stops it for good (WCAG
  // 2.2.2). Swipe is native scroll snap; only the slide in view is reachable
  // (the others are inert). The turn length is the --duration-slide token.
  function mountSlider(slider) {
    var track = $('.hero-slider__track', slider);
    var slides = $$('[data-slider-slide]', slider);
    var dots = $$('[data-slider-to]', slider);
    var counter = $('[data-slider-counter]', slider);
    var play = $('[data-slider-play]', slider);
    var count = slides.length;
    if (!track || count < 2) return;
    var raw = getComputedStyle(slider).getPropertyValue('--duration-slide').trim();
    var turn = (/ms$/.test(raw) ? parseFloat(raw) : parseFloat(raw) * 1000) || 7000;
    var index = -1, elapsed = 0, last = 0, frame = 0, scrollFrame = 0, wrapTimer = 0;
    var playing = !reduceMotion.matches, hovered = false, offscreen = false;
    // Video slides: a silent loop over the still image. It loads only when
    // it would play (data-src), plays only on the slide in view while the
    // slider rotates; the pause button stops it too (WCAG 2.2.2). Reduced
    // motion and Save-Data keep the still image.
    var videos = $$('video[data-slider-video]', slider);
    var saveData = !!(navigator.connection && navigator.connection.saveData);

    function syncVideos() {
      videos.forEach(function (video) {
        var slide = video.closest('[data-slider-slide]');
        var on = playing && !offscreen && !document.hidden && !reduceMotion.matches && !saveData &&
                 !!slide && slide.hasAttribute('data-active');
        if (on) {
          if (!video.getAttribute('src')) {
            video.addEventListener('playing', function () { video.setAttribute('data-ready', ''); }, { once: true });
            video.setAttribute('src', video.getAttribute('data-src'));
          }
          var started = video.play();
          if (started && started.catch) started.catch(function () { /* autoplay refused: the still stays */ });
        } else if (!video.paused) {
          video.pause();
        }
      });
    }

    function current() {
      return Math.max(0, Math.min(count - 1, Math.round(track.scrollLeft / Math.max(1, track.clientWidth))));
    }
    function show(i) {
      if (i === index) return;
      index = i;
      elapsed = 0;
      slides.forEach(function (slide, n) {
        if (n === i) slide.setAttribute('data-active', '');
        else slide.removeAttribute('data-active');
        slide.inert = n !== i;
      });
      dots.forEach(function (dot, n) {
        if (n === i) dot.setAttribute('aria-current', 'true');
        else dot.removeAttribute('aria-current');
        dot.style.setProperty('--progress', '0');
      });
      if (counter) counter.textContent = (i + 1) + ' / ' + count;
      syncVideos();
    }
    function go(i) {
      var target = (i + count) % count;
      var wraps = (index === count - 1 && target === 0) || (index === 0 && target === count - 1);
      if (wraps && count > 2 && !reduceMotion.matches) {
        // Fade out, jump, fade in: no rewind through every slide.
        slider.setAttribute('data-wrapping', '');
        clearTimeout(wrapTimer);
        wrapTimer = setTimeout(function () {
          track.scrollTo({ left: target * track.clientWidth, behavior: 'auto' });
          show(target);
          slider.removeAttribute('data-wrapping');
        }, 260);
        return;
      }
      track.scrollTo({ left: target * track.clientWidth, behavior: scrollBehavior() });
    }
    function keyboardInside() {
      try { return !!slider.querySelector(':focus-visible'); } catch (e) { return false; }
    }
    function tick(now) {
      frame = 0;
      if (!slider.isConnected || !playing) { last = 0; return; }
      var running = !hovered && !offscreen && !document.hidden && !keyboardInside() && !slider.hasAttribute('data-wrapping');
      if (running && last) elapsed += now - last;
      last = running ? now : 0;
      if (elapsed >= turn) {
        elapsed = 0;
        go(index + 1);
      }
      if (dots[index]) dots[index].style.setProperty('--progress', String(Math.min(1, elapsed / turn)));
      frame = requestAnimationFrame(tick);
    }
    function setPlaying(on) {
      playing = on;
      if (on) slider.setAttribute('data-playing', '');
      else slider.removeAttribute('data-playing');
      if (play) play.setAttribute('aria-pressed', on ? 'true' : 'false');
      // Rotating: changes are not announced; paused: each slide is.
      track.setAttribute('aria-live', on ? 'off' : 'polite');
      last = 0;
      if (on && !frame) frame = requestAnimationFrame(tick);
      syncVideos();
    }

    track.addEventListener('scroll', function () {
      cancelAnimationFrame(scrollFrame);
      scrollFrame = requestAnimationFrame(function () { show(current()); });
    }, { passive: true });
    $$('[data-slider-step]', slider).forEach(function (button) {
      button.addEventListener('click', function () { go(index + Number(button.getAttribute('data-slider-step'))); });
    });
    dots.forEach(function (dot, n) {
      dot.addEventListener('click', function () { go(n); });
      // Left / right between the lines moves the slide and the focus.
      dot.addEventListener('keydown', function (event) {
        var step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
        if (!step) return;
        event.preventDefault();
        var next = (n + step + count) % count;
        go(next);
        dots[next].focus();
      });
    });
    if (play) play.addEventListener('click', function () { setPlaying(!playing); });
    slider.addEventListener('pointerenter', function (event) { if (event.pointerType === 'mouse') hovered = true; });
    slider.addEventListener('pointerleave', function () { hovered = false; });
    // Both stop with the slider (wire:navigate removes it from the page).
    var seen = null;
    function onVisibility() {
      if (!slider.isConnected) { document.removeEventListener('visibilitychange', onVisibility); return; }
      syncVideos();
    }
    if ('IntersectionObserver' in window) {
      seen = new IntersectionObserver(function (entries) {
        if (!slider.isConnected) { seen.disconnect(); return; }
        offscreen = !entries[0].isIntersecting;
        syncVideos();
      });
      seen.observe(slider);
    }
    if (videos.length) document.addEventListener('visibilitychange', onVisibility);

    show(current());
    slider.setAttribute('data-ready', '');
    setPlaying(playing);
  }

  window.EnhanceModules = window.EnhanceModules || {};
  window.EnhanceModules.slider = function (scope) {
    each(scope, '[data-slider]', 'slider', mountSlider);
  };
})();
