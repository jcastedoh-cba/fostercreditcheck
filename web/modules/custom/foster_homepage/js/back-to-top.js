(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.cbaBackToTop = {
    attach(context) {
      once('cba-back-to-top', '#backtotop', context).forEach((button) => {
        button.addEventListener('click', (event) => {
          const keyboard = event.detail === 0;
          const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

          if (keyboard || reduceMotion) {
            event.stopImmediatePropagation();
            if (keyboard) {
              document.querySelector('a[href="#main-content"]')?.focus({ preventScroll: true });
            }
            window.scrollTo({ top: 0, behavior: reduceMotion ? 'instant' : 'smooth' });
          }
        }, true);
      });
    },
  };
})(Drupal, once);
