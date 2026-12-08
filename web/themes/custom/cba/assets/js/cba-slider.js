(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.cbaSlider = {
    attach: function (context) {
      once('cba-slider', '[data-cba-slider]', context).forEach(function (slider) {
        var slides = Array.from(slider.querySelectorAll('[data-cba-slide]'));
        var controls = slider.querySelector('[data-cba-slider-controls]');
        if (slides.length < 2 || !controls) return;
        var dots = Array.from(controls.querySelectorAll('[data-cba-slide-to]'));
        var pause = controls.querySelector('[data-cba-slide-pause]');
        var status = controls.querySelector('[data-cba-slide-status]');
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        var current = 0;
        var playing = slider.dataset.autoplay === 'true' && !reduced.matches;
        var hovered = false;
        var focused = false;
        var timer;
        controls.hidden = false;
        function schedule() {
          window.clearTimeout(timer);
          pause.textContent = playing ? Drupal.t('Pause slides') : Drupal.t('Play slides');
          if (playing && !hovered && !focused && !document.hidden && !reduced.matches) {
            timer = window.setTimeout(function () { show(current + 1, false); }, Math.max(5, Math.min(30, Number(slider.dataset.interval) || 8)) * 1000);
          }
        }
        function show(index, manual) {
          current = (index + slides.length) % slides.length;
          slides.forEach(function (slide, i) { slide.hidden = i !== current; slide.classList.toggle('is-active', i === current); });
          dots.forEach(function (dot, i) { if (i === current) dot.setAttribute('aria-current', 'true'); else dot.removeAttribute('aria-current'); });
          if (manual) {
            status.textContent = Drupal.t('Slide @current of @total', {'@current': current + 1, '@total': slides.length});
          }
          schedule();
        }
        dots.forEach(function (dot, i) {
          dot.addEventListener('click', function () {
            // Touch/click selection restarts the interval; keyboard focus pauses
            // rotation until the visitor moves out of the carousel.
            focused = dot.matches(':focus-visible');
            show(i, true);
          });
        });
        pause.addEventListener('click', function () { playing = !playing; schedule(); });
        slider.addEventListener('mouseenter', function () { hovered = true; schedule(); });
        slider.addEventListener('mouseleave', function () { hovered = false; schedule(); });
        slider.addEventListener('focusin', function () { focused = true; schedule(); });
        slider.addEventListener('focusout', function (event) { focused = slider.contains(event.relatedTarget); schedule(); });
        document.addEventListener('visibilitychange', schedule);
        reduced.addEventListener('change', function () { if (reduced.matches) playing = false; schedule(); });
        schedule();
      });
    }
  };
})(Drupal, once);
