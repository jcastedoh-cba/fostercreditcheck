(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.cbaMobileNavigation = {
    attach: function (context) {
      once('cba-mobile-navigation', '.cba-header', context).forEach(function (header) {
        var toggle = header.querySelector('[data-cba-mobile-menu-toggle]');
        var panel = header.querySelector('[data-cba-mobile-menu]');
        var primary = header.querySelector('.cba-header__nav');
        var actions = header.querySelector('.cba-header__actions');
        var utility = header.parentElement.querySelector('.cba-utility');
        var media = window.matchMedia('(max-width: 991.98px)');
        if (!toggle || !panel || !primary) {
          return;
        }
        var close = panel.querySelector('[data-cba-mobile-menu-close]');

        // Repeat only the visual brand in the drawer, never the Drupal block IDs.
        var logo = header.querySelector('.cba-header__branding img');
        if (logo && logo.closest('a')) {
          var brand = document.createElement('a');
          brand.href = logo.closest('a').href;
          var brandImage = logo.cloneNode(false);
          brandImage.removeAttribute('id');
          brand.appendChild(brandImage);
          panel.querySelector('[data-cba-mobile-branding]').appendChild(brand);
        }

        // Move the original regions rather than copying links, IDs or forms.
        var regions = [
          [primary, panel.querySelector('[data-cba-mobile-primary]')],
          [actions, panel.querySelector('[data-cba-mobile-actions]')],
          [utility, panel.querySelector('[data-cba-mobile-utility]')]
        ].filter(function (region) { return region[0] && region[1]; });
        regions.forEach(function (region) {
          region[2] = document.createComment('CBA desktop navigation position');
          region[0].before(region[2]);
        });

        var submenus = [];
        function enhanceSubmenu(submenu, id) {
          var link = submenu.previousElementSibling;
          var button = document.createElement('button');
          submenu.id = id;
          button.type = 'button';
          button.className = 'cba-mobile-submenu-toggle';
          button.setAttribute('aria-controls', id);
          button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-label', Drupal.t('Expand') + ' ' + link.textContent.trim());
          button.innerHTML = '<svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>';
          submenu.before(button);
          submenu.parentElement.classList.add('cba-menu__item--mobile-parent');
          button.addEventListener('click', function () {
            var expanded = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', String(expanded));
              button.setAttribute('aria-label', Drupal.t(expanded ? 'Collapse' : 'Expand') + ' ' + link.textContent.trim());
            submenu.hidden = !expanded;
          });
          submenus.push([submenu, button, link]);
        }
        primary.querySelectorAll('.cba-menu__submenu').forEach(function (submenu, index) {
          enhanceSubmenu(submenu, 'cba-mobile-submenu-' + index);
        });
        var accountDropdown = actions && actions.querySelector('.cba-header__account > .cba-header__dropdown');
        if (accountDropdown) {
          enhanceSubmenu(accountDropdown, 'cba-mobile-account-submenu');
        }

        function setOpen(open, returnFocus) {
          if (open && media.matches) {
            if (!panel.open) {
              panel.showModal();
              panel.querySelector('.cba-mobile-menu__body').scrollTop = 0;
              close.focus({ preventScroll: true });
            }
          }
          else if (panel.open) {
            panel.close();
          }
          toggle.setAttribute('aria-expanded', String(panel.open));
          document.body.classList.toggle('cba-mobile-menu-is-open', panel.open);
          if (returnFocus) {
            toggle.focus();
          }
        }

        function updateMode() {
          var focused = document.activeElement;
          var drawerFocused = panel.contains(focused);
          setOpen(false);
          regions.forEach(function (region) {
            if (media.matches) {
              region[1].appendChild(region[0]);
            }
            else {
              region[2].after(region[0]);
            }
          });
          submenus.forEach(function (submenu) {
            submenu[0].hidden = media.matches;
            submenu[1].setAttribute('aria-expanded', 'false');
              submenu[1].setAttribute('aria-label', Drupal.t('Expand') + ' ' + submenu[2].textContent.trim());
          });
          if (media.matches && drawerFocused) {
            toggle.focus();
          }
          if (!media.matches && (focused === toggle || drawerFocused)) {
            var home = header.querySelector('.cba-branding__logo');
            if (home) {
              home.focus();
            }
          }
        }

        toggle.addEventListener('click', function () {
          setOpen(!panel.open);
        });
        close.addEventListener('click', function () { setOpen(false, true); });
        panel.addEventListener('cancel', function (event) {
          event.preventDefault();
          setOpen(false, true);
        });
        panel.addEventListener('close', function () {
          toggle.setAttribute('aria-expanded', 'false');
          document.body.classList.remove('cba-mobile-menu-is-open');
        });
        panel.addEventListener('keydown', function (event) {
          if (event.key !== 'Tab') {
            return;
          }
          var controls = Array.from(panel.querySelectorAll('a[href], button, input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])')).filter(function (element) {
            var bounds = element.getBoundingClientRect();
            return !element.disabled && bounds.width > 0 && bounds.height > 0 && window.getComputedStyle(element).visibility !== 'hidden';
          });
          var first = controls[0];
          var last = controls[controls.length - 1];
          if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
          }
          else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
          }
        });
        panel.addEventListener('click', function (event) {
          var bounds = panel.getBoundingClientRect();
          if (event.target === panel && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
            setOpen(false, true);
          }
        });
        media.addEventListener('change', updateMode);
        header.classList.add('cba-header--mobile-ready');
        updateMode();
      });
    }
  };
})(Drupal, once);
