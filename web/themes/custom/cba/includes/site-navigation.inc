<?php

/**
 * @file
 * Shared CBA site identity and utility navigation helpers.
 */

use Drupal\Core\Url;

/**
 * Lists the five related sites in the shared navigation order.
 */
function cba_site_navigation_sites(): array {
  return [
    'cba' => ['label' => 'Credit Builders Alliance', 'url' => 'https://creditbuildersalliance.org/'],
    'training_institute' => ['label' => 'Training Institute', 'url' => 'https://cbatraininginstitute.org/'],
    'cba_fund' => ['label' => 'CBA Fund', 'url' => 'https://creditbuildersalliance.org/cba-services/cba-fund/'],
    'rent_reporting' => ['label' => 'Rent Reporting Center', 'url' => 'https://rentreportingcenter.org/'],
    'foster_credit' => ['label' => 'Foster Credit Check', 'url' => 'https://fostercreditcheck.org/'],
  ];
}

/**
 * Detects a known site domain, ignoring the optional www prefix.
 */
function cba_site_navigation_detect_site(string $host): ?string {
  $host = preg_replace('/^www\./', '', strtolower($host));
  foreach (cba_site_navigation_sites() as $key => $site) {
    // CBA Fund currently shares the CBA domain; select it explicitly.
    if (trim((string) parse_url($site['url'], PHP_URL_PATH), '/') !== '') {
      continue;
    }
    if ($host === parse_url($site['url'], PHP_URL_HOST)) {
      return $key;
    }
  }
  return NULL;
}

/**
 * Resolves the configured site, with domain detection as a fallback.
 */
function cba_site_navigation_current_site(): ?string {
  $configured = theme_get_setting('cba_current_site', 'cba') ?: 'auto';
  if (isset(cba_site_navigation_sites()[$configured])) {
    return $configured;
  }
  return cba_site_navigation_detect_site(\Drupal::request()->getHost());
}

/**
 * Identifies site links by their label or exact canonical destination.
 */
function cba_site_navigation_menu_site(array $item): ?string {
  $title = trim(str_replace('®', '', strip_tags((string) $item['title'])));
  $uri = $item['url']->toString();
  $host = preg_replace('/^www\./', '', strtolower((string) parse_url($uri, PHP_URL_HOST)));
  $path = trim((string) parse_url($uri, PHP_URL_PATH), '/');
  foreach (cba_site_navigation_sites() as $key => $site) {
    if (strcasecmp($title, $site['label']) === 0
      || ($host === parse_url($site['url'], PHP_URL_HOST)
        && $path === trim((string) parse_url($site['url'], PHP_URL_PATH), '/'))) {
      return $key;
    }
  }
  return NULL;
}

/**
 * Hides only the current site while preserving the order and stored links.
 */
function cba_site_navigation_filter_items(array $items, ?string $currentSite): array {
  foreach ($items as $key => &$item) {
    $site = cba_site_navigation_menu_site($item);
    if ($site !== NULL && $site === $currentSite) {
      unset($items[$key]);
      continue;
    }
    $item['cba_site'] = $site;
    // The original Training Institute link uses internal:/ on this site.
    // When this theme is reused elsewhere it must point to the Institute.
    if ($site === 'training_institute' && !$item['url']->isExternal()
      && ($item['url']->toString() === '/'
        || ($item['url']->isRouted() && $item['url']->getRouteName() === '<front>'))) {
      $item['url'] = Url::fromUri(cba_site_navigation_sites()['training_institute']['url']);
    }
  }
  unset($item);
  return $items;
}

/**
 * Uses the custom resource search when available, otherwise Drupal core search.
 */
function cba_site_navigation_search_url(): ?string {
  if (\Drupal::moduleHandler()->moduleExists('cba_training_search')) {
    return Url::fromRoute('view.cba_resource_search.page_1')->toString();
  }
  if (\Drupal::moduleHandler()->moduleExists('search')) {
    return Url::fromRoute('search.view')->toString();
  }
  return NULL;
}

/**
 * Provides a shared search form label for all CBA sites.
 */
function cba_site_navigation_search_label(): string {
  return (string) t('Search the Site');
}
