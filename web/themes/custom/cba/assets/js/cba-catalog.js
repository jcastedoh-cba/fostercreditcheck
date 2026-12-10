(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.cbaMasterTrainerChoices = {
    attach: function (context) {
      once('cba-mt-choices', '[data-cba-mt-card]', context).forEach(function (card) {
        var dialog = card.querySelector('dialog.cba-mt-dialog');
        if (!dialog || !dialog.showModal) { return; }
        var opener, mobileDrawer;
        card.querySelectorAll('[data-cba-mt-trigger]').forEach(function (link) {
          link.addEventListener('click', function (event) {
            event.preventDefault(); opener = link;
            mobileDrawer = link.closest('[data-cba-mobile-menu]');
            if (mobileDrawer && mobileDrawer.open) { mobileDrawer.close(); }
            else { mobileDrawer = null; }
            dialog.showModal();
          });
        });
        dialog.querySelector('[data-cba-mt-close]').addEventListener('click', function () { dialog.close(); });
        dialog.addEventListener('click', function (event) {
          var rect = dialog.getBoundingClientRect();
          if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) { dialog.close(); }
        });
        dialog.addEventListener('close', function () {
          if (mobileDrawer && window.matchMedia('(max-width: 991.98px)').matches) {
            card.querySelector('[data-cba-mobile-menu-toggle]').click();
          }
          if (opener) { opener.focus(); }
          mobileDrawer = null;
        });
      });
    }
  };
})(Drupal, once);
