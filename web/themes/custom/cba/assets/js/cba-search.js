(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.cbaHeaderSearch = {
    attach: function (context) {
      once('cba-header-search', '[data-cba-header-search]', context).forEach(function (details) {
        var trigger = details.querySelector('summary');
        var input = details.querySelector('input[type="search"]');
        var panel = details.querySelector('.cba-header__search-panel');
        var utility = details.closest('.cba-utility');
        var drawer;
        var mobile = window.matchMedia('(max-width: 991.98px)');

        // Keep the native disclosure as the fallback; enhance it with a full-width
        // row in the utility bar so opening search moves the header below it.
        if (utility) {
          drawer = document.createElement('div');
          drawer.className = 'cba-header__search-drawer';
          drawer.appendChild(panel);
          utility.appendChild(drawer);
        }

        function updateDisclosure() {
          trigger.setAttribute('aria-expanded', String(details.open));
          if (drawer) {
            var inline = mobile.matches && !!utility.closest('[data-cba-mobile-menu]');
            drawer.classList.toggle('is-open', details.open || inline);
            drawer.setAttribute('aria-hidden', String(!details.open && !inline));
            drawer.inert = !details.open && !inline;
          }
          if (details.open && !mobile.matches) {
            // Wait until the collapsed row is visible before moving focus.
            window.requestAnimationFrame(function () {
              window.requestAnimationFrame(function () {
                if (details.open) {
                  input.focus({ preventScroll: true });
                }
              });
            });
          }
        }

        updateDisclosure();
        details.addEventListener('toggle', updateDisclosure);
        mobile.addEventListener('change', function () {
          details.open = false;
          updateDisclosure();
        });

        function closeOnEscape(event) {
          if (event.key === 'Escape' && details.open) {
            details.open = false;
            trigger.focus();
            event.preventDefault();
          }
        }

        details.addEventListener('keydown', closeOnEscape);
        panel.addEventListener('keydown', closeOnEscape);

        document.addEventListener('click', function (event) {
          if (details.open && !details.contains(event.target) && !panel.contains(event.target)) {
            details.open = false;
          }
        });
      });
    }
  };
})(Drupal, once);
