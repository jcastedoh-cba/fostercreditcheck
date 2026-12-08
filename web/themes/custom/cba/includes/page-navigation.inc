<?php

/** @file Shared title/hero → breadcrumb → administrative controls ordering. */

use Drupal\cba_site_features\PageNavigation;

/** Routes whose full content template owns the title or hero. */
function cba_page_navigation_content_heading(): bool {
  $route = \Drupal::routeMatch();
  $node = $route->getParameter('node');
  if ($route->getRouteName() === 'entity.node.canonical' && $node instanceof \Drupal\node\NodeInterface) {
    return in_array($node->bundle(), ['page', 'webinar', 'toolkit_document', 'additional_resource', 'course', 'lesson', 'event', 'organization'], TRUE);
  }
  return in_array($route->getRouteName(), [
    'entity.commerce_product.canonical',
    'cba_site_features.denied', 'cba_site_features.restricted', 'cba_site_features.not_found',
    'cba_training_events.list', 'cba_training_events.calendar',
    'cba_training_content.account_dashboard', 'cba_training_content.account_courses',
    'cba_training_content.account_certificates', 'cba_training_content.account_profile',
    'cba_training_content.account_addresses', 'cba_training_content.account_notifications',
    'cba_training_content.account_password', 'cba_training_content.course_resources',
    'cba_training_content.certificate_verify',
    'cba_training_commerce.account_orders', 'cba_training_commerce.account_order',
  ], TRUE);
}

/** Removes original controls so the title-owning template renders them once. */
function cba_page_navigation_preprocess_page(array &$variables): void {
  if (!class_exists(PageNavigation::class)) {
    $variables['cba_page_navigation'] = [];
    if (!empty($variables['cba_page_heading'])) {
      unset($variables['page']['content']['cba_page_title']);
    }
    return;
  }

  $contentHeading = cba_page_navigation_content_heading();
  // The demo hero is owned by the page shell rather than the node template.
  if (!empty($variables['cba_demo_page_hero'])) $contentHeading = FALSE;
  $variables['cba_page_navigation'] = $contentHeading ? [] : PageNavigation::build();
  foreach (['cba_breadcrumbs', 'cba_primary_local_tasks', 'cba_secondary_local_tasks', 'cba_primary_admin_actions'] as $id) {
    unset($variables['page']['content'][$id]);
  }
  // Routes without a custom content heading use the shared shell heading.
  if (!$contentHeading && !$variables['cba_page_heading'] && empty($variables['cba_demo_page_hero']) && !\Drupal::service('path.matcher')->isFrontPage()) {
    $variables['cba_page_heading'] = \Drupal::service('title_resolver')->getTitle(\Drupal::request(), \Drupal::routeMatch()->getRouteObject());
  }
}

/** Supplies the same configured controls to full-page content templates. */
function cba_preprocess(array &$variables, string $hook): void {
  $variables['cba_page_navigation'] = [];
  if (!class_exists(PageNavigation::class) || !cba_page_navigation_content_heading()) return;
  if ($hook === 'node') {
    $node = $variables['node'] ?? NULL;
    $current = \Drupal::routeMatch()->getParameter('node');
    if (($variables['view_mode'] ?? '') !== 'full' || !$node || !$current || $node->id() !== $current->id()) return;
    if (cba_paragraphs_demo_matches($node) && cba_paragraphs_demo_hero($node)) return;
  }
  elseif ($hook === 'commerce_product') {
    $product = $variables['product_entity'] ?? NULL;
    $current = \Drupal::routeMatch()->getParameter('commerce_product');
    if (!$product || !$current || $product->id() !== $current->id()) return;
  }
  elseif (!in_array($hook, ['cba_error_page', 'cba_events', 'cba_account_dashboard', 'cba_account_courses', 'cba_account_certificates', 'cba_account_orders', 'cba_account_order_invoice', 'cba_course_resources_page', 'cba_certificate_verification'], TRUE)) {
    return;
  }
  $variables['cba_page_navigation'] = PageNavigation::build();
}
