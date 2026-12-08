(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.cbaCertificatePreview = {
    attach(context) {
      const dialogs = once('cba-certificate-dialog', '[data-cba-certificate-dialog]', context);
      if (!dialogs.length) {
        return;
      }

      const dialog = dialogs[0];
      const frame = dialog.querySelector('[data-cba-certificate-frame]');
      const closeDialog = () => {
        if (dialog.open) {
          dialog.close();
        }
      };

      once('cba-certificate-open', '[data-cba-certificate-open]', context).forEach((link) => {
        link.addEventListener('click', (event) => {
          if (typeof dialog.showModal !== 'function' || !frame) {
            return;
          }
          event.preventDefault();
          frame.src = link.dataset.cbaCertificateUrl;
          dialog.showModal();
        });
      });

      once('cba-certificate-close', '[data-cba-certificate-close]', dialog).forEach((button) => {
        button.addEventListener('click', closeDialog);
      });
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
          closeDialog();
        }
      });
      dialog.addEventListener('close', () => {
        if (frame) {
          frame.removeAttribute('src');
        }
      });
    },
  };
})(Drupal, once);
