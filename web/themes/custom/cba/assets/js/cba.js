(function (Drupal, once) {
  Drupal.behaviors.cbaResponsiveTables = {
    attach: function (context) {
      once('cba-responsive-table', 'table', context).forEach(function (table) {
        if (!table.closest('.table-responsive')) {
          var wrapper = document.createElement('div');
          wrapper.className = 'table-responsive';
          table.parentNode.insertBefore(wrapper, table);
          wrapper.appendChild(table);
        }
        // Wide data tables scroll instead of squeezing dates and numbers.
        var cells = table.rows.length ? Array.from(table.rows[0].cells) : [];
        if (cells.reduce(function (columns, cell) { return columns + cell.colSpan; }, 0) > 2 && !table.closest('.cba-events__month-grid, .cba-checkout__summary')) {
          table.classList.add('cba-table--wide');
          var region = table.closest('.table-responsive');
          region.tabIndex = 0;
          region.setAttribute('role', 'region');
          region.setAttribute('aria-label', table.caption ? table.caption.textContent.trim() : Drupal.t('Scrollable table'));
        }
      });
    }
  };

  Drupal.behaviors.cbaDismissibleMessages = {
    attach: function (context) {
      once('cba-dismissible-message', '[data-drupal-messages] [data-bs-dismiss="alert"], [data-drupal-messages] .btn-close', context).forEach(function (button) {
        button.addEventListener('click', function (event) {
          event.preventDefault();

          var message = button.closest('.messages');
          var alert = button.closest('.alert');
          var target = message || alert;

          if (!target) {
            return;
          }

          target.classList.remove('show');
          target.classList.add('cba-message-is-dismissing');

          window.setTimeout(function () {
            if (target && target.parentNode) {
              target.parentNode.removeChild(target);
            }
          }, 150);
        });
      });
    }
  };

  Drupal.behaviors.cbaPrintInvoice = {
    attach: function (context) {
      once('cba-print-invoice', '[data-cba-print-invoice]', context).forEach(function (button) {
        button.addEventListener('click', function () {
          window.print();
        });
      });
    }
  };
})(Drupal, once);
