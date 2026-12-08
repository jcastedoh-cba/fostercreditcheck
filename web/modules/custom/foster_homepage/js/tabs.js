(function (Drupal, once) {
  'use strict';

  let groupId = 0;

  Drupal.behaviors.fosterTabs = {
    attach(context) {
      once('foster-tabs', '[data-foster-tabs]', context).forEach((group) => {
        const tablist = group.querySelector('[data-foster-tablist]');
        const tabs = Array.from(tablist.querySelectorAll('[data-foster-tab]'));
        const panels = Array.from(group.querySelectorAll('[data-foster-tabpanel]'));
        const prefix = 'foster-tabs-' + ++groupId;

        function select(activeIndex) {
          tabs.forEach((tab, index) => {
            const active = index === activeIndex;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            const panel = panels[index];
            panel.hidden = !active;
            panel.inert = !active;
          });
        }

        tabs.forEach((tab, index) => {
          const panel = panels[index];
          tab.id = prefix + '-tab-' + index;
          panel.id = prefix + '-panel-' + index;
          tab.setAttribute('aria-controls', panel.id);
          panel.setAttribute('role', 'tabpanel');
          panel.setAttribute('aria-labelledby', tab.id);
          panel.tabIndex = 0;

          tab.addEventListener('click', () => select(index));
          tab.addEventListener('keydown', (event) => {
            const direction = getComputedStyle(tablist).direction === 'rtl' ? -1 : 1;
            const destinations = {
              ArrowLeft: (index - direction + tabs.length) % tabs.length,
              ArrowRight: (index + direction + tabs.length) % tabs.length,
              Home: 0,
              End: tabs.length - 1,
            };
            if (Object.hasOwn(destinations, event.key)) {
              event.preventDefault();
              const next = destinations[event.key];
              select(next);
              tabs[next].focus();
            }
          });
        });

        select(0);
        tablist.hidden = false;
      });
    },
  };
})(Drupal, once);
