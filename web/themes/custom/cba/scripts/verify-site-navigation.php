<?php

/**
 * @file
 * Read-only checks for the five-site utility navigation.
 *
 * Run: ddev drush php:script web/themes/custom/cba/scripts/verify-site-navigation.php
 */

use Drupal\Core\Config\Schema\SchemaCheckTrait;
use Drupal\Core\Menu\MenuTreeParameters;

require_once dirname(__DIR__) . '/includes/site-navigation.inc';

$check = static function (bool $passed, string $message): void {
  if (!$passed) {
    throw new RuntimeException($message);
  }
};
$tree = \Drupal::menuTree();
$menu = $tree->load('utility-menu', (new MenuTreeParameters())->setMaxDepth(1));
$menu = $tree->transform($menu, [['callable' => 'menu.default_tree_manipulators:generateIndexAndSort']]);
$items = $tree->build($menu)['#items'];
$titles = array_map(static fn($item) => (string) $item['title'], $items);
$sites = [
  'cba' => 'Credit Builders Alliance',
  'training_institute' => 'Training Institute',
  'cba_fund' => 'CBA Fund',
  'rent_reporting' => 'Rent Reporting Center',
  'foster_credit' => 'Foster Credit Check',
];
foreach ($sites as $site => $label) {
  $check(in_array($label, $titles, TRUE), $label . ' must remain stored in the utility menu.');
  $filtered = cba_site_navigation_filter_items($items, $site);
  $actual = array_values(array_map(static fn($item) => (string) $item['title'], $filtered));
  $expected = array_values(array_filter($titles, static fn($title) => $title !== $label));
  $check($actual === $expected, 'Only the current site must be hidden; all other links must retain their relative order.');
  if ($site !== 'training_institute') {
    foreach ($filtered as $item) {
      if ((string) $item['title'] === 'Training Institute') {
        $check($item['url']->toString() === 'https://cbatraininginstitute.org/', 'Training Institute must point to its own site when shown elsewhere.');
      }
    }
  }
  echo 'PASS: ', $label, " hides only itself and preserves menu order.\n";
}
$check(count(cba_site_navigation_filter_items($items, NULL)) === count($items), 'Unknown domains must not hide unrelated links.');
foreach ([
  'www.creditbuildersalliance.org' => 'cba',
  'cbatraininginstitute.org' => 'training_institute',
  'www.rentreportingcenter.org' => 'rent_reporting',
  'www.fostercreditcheck.org' => 'foster_credit',
  'unknown.example.test' => NULL,
] as $host => $expected) {
  $check(cba_site_navigation_detect_site($host) === $expected, 'Incorrect domain detection for ' . $host);
}
echo "PASS: known domains, www aliases, and unknown-domain behavior.\n";
$links = \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['menu_name' => 'utility-menu', 'title' => 'Training Institute']);
$check(count($links) > 0 && reset($links)->isEnabled(), 'The Training Institute menu link must remain enabled and editable.');
$schemaChecker = new class {
  use SchemaCheckTrait;
};
$data = ['cba_current_site' => \Drupal::config('cba.settings')->get('cba_current_site')];
$schema = $schemaChecker->checkConfigSchema(\Drupal::service('config.typed'), 'cba.settings', $data);
$check($schema === TRUE, 'Site identity configuration schema errors: ' . json_encode($schema));
echo "PASS: retained Training Institute link and site identity configuration schema.\n";
