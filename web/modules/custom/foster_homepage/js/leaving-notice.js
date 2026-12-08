(function (Drupal, once) {
  'use strict';

  function siteHost(url) {
    return url.host.replace(/^www\./, '');
  }

  Drupal.behaviors.fosterLeavingNotice = {
    attach(context) {
      once('foster-leaving-notice', '[data-foster-leaving-notice]', context).forEach((dialog) => {
        if (typeof dialog.showModal !== 'function') {
          return;
        }

        const title = dialog.querySelector('h2');
        const copy = dialog.querySelector('[data-foster-leaving-copy]');
        const continueLink = dialog.querySelector('[data-foster-leaving-continue]');
        const host = dialog.querySelector('[data-foster-leaving-host]');
        let trigger = null;

        function confirmLeaving(event) {
          const button = event.type === 'auxclick' ? 1 : 0;
          if (event.defaultPrevented || event.button !== button || event.altKey) {
            return;
          }

          const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
          if (!link || dialog.contains(link) || link.hasAttribute('download')) {
            return;
          }

          let destination;
          try {
            destination = new URL(link.getAttribute('href'), document.baseURI);
          }
          catch {
            return;
          }
          if (!['https:', 'http:'].includes(destination.protocol) || siteHost(destination) === siteHost(window.location)) {
            return;
          }

          event.preventDefault();
          if (dialog.open) {
            return;
          }

          trigger = link;
          continueLink.href = destination.href;
          host.textContent = destination.host;
          dialog.showModal();
          copy.scrollTop = 0;
          title.focus({ preventScroll: true });
        }

        for (const button of dialog.querySelectorAll('[data-foster-leaving-dismiss]')) {
          button.addEventListener('click', () => dialog.close());
        }
        continueLink.addEventListener('click', () => dialog.close());
        continueLink.addEventListener('auxclick', (event) => {
          if (event.button === 1) {
            dialog.close();
          }
        });
        dialog.addEventListener('close', () => {
          if (dialog.open) {
            return;
          }
          continueLink.removeAttribute('href');
          host.textContent = '';
          if (trigger?.isConnected) {
            trigger.focus({ preventScroll: true });
          }
          trigger = null;
        });

        document.addEventListener('click', confirmLeaving);
        document.addEventListener('auxclick', confirmLeaving);
      });
    },
  };
})(Drupal, once);
