<?php

/** @file Template selection and data for the approved Paragraphs Demo only. */

use Drupal\node\NodeInterface;

/** Matches a stable content identity, independent of aliases or numeric IDs. */
function cba_paragraphs_demo_matches(mixed $node): bool {
  return $node instanceof NodeInterface && $node->bundle() === 'page'
    && $node->uuid() === 'c6621ba1-7279-4d77-b0cf-177aa8488daf';
}

/** Selects the demo page shell only on canonical views and node previews. */
function cba_theme_suggestions_page_alter(array &$suggestions, array $variables): void {
  $route = \Drupal::routeMatch();
  $node = $route->getParameter('node') ?? $route->getParameter('node_preview');
  if (in_array($route->getRouteName(), ['entity.node.canonical', 'entity.node.preview'], TRUE) && cba_paragraphs_demo_matches($node)) {
    $suggestions[] = 'page__paragraphs_demo';
  }
}

/** Selects demo section labels only for its full node rendering. */
function cba_theme_suggestions_node_alter(array &$suggestions, array $variables): void {
  if (($variables['elements']['#view_mode'] ?? '') === 'full' && cba_paragraphs_demo_matches($variables['elements']['#node'] ?? NULL)) {
    $suggestions[] = 'node__page__paragraphs_demo';
  }
}

/** Prepares the demo hero for the page shell extension. */
function cba_paragraphs_demo_preprocess_page(array &$variables): void {
  $variables['cba_demo_page_hero'] = NULL;
  $route = \Drupal::routeMatch();
  $node = $route->getParameter('node') ?? $route->getParameter('node_preview');
  if (in_array($route->getRouteName(), ['entity.node.canonical', 'entity.node.preview'], TRUE) && cba_paragraphs_demo_matches($node)) {
    $variables['cba_demo_page_hero'] = cba_paragraphs_demo_hero($node);
  }
}

/** Prepares Paragraph labels and their cache dependencies on the demo node. */
function cba_paragraphs_demo_preprocess_node(array &$variables, NodeInterface $node): void {
  // Demo labels follow the Paragraph type names without changing page copy
  // or adding component labels to ordinary editorial pages.
  if (cba_paragraphs_demo_matches($node) && $node->hasField('field_content_sections')) {
    $variables['cba_demo_has_hero'] = cba_paragraphs_demo_hero($node) !== NULL;
    $variables['cba_demo_sections'] = [];
    foreach ($node->get('field_content_sections')->referencedEntities() as $delta => $section) {
      $type = $section->getParagraphType();
      $variables['cba_demo_sections'][$delta] = $type->label();
      if (isset($variables['content']['field_content_sections'][$delta])) {
        \Drupal\Core\Cache\CacheableMetadata::createFromRenderArray($variables['content']['field_content_sections'][$delta])
          ->addCacheableDependency($type)->applyTo($variables['content']['field_content_sections'][$delta]);
      }
    }
  }
}

/** Builds the image/title/explicit-summary hero for the approved demo only. */
function cba_paragraphs_demo_hero(NodeInterface $node): ?array {
  if (!cba_paragraphs_demo_matches($node) || !$node->hasField('field_hero') || $node->get('field_hero')->isEmpty()) {
    return NULL;
  }
  $item = $node->get('field_hero')->first();
  $file = $item->entity;
  if (!$file || !is_file($file->getFileUri())) {
    return NULL;
  }
  $image = [
    '#theme' => 'image', '#uri' => $file->getFileUri(), '#alt' => '',
    '#width' => $item->width, '#height' => $item->height,
    '#attributes' => ['class' => ['cba-demo-page-hero__image'], 'fetchpriority' => 'high'],
  ];
  (new \Drupal\Core\Cache\CacheableMetadata())->addCacheableDependency($node)->addCacheableDependency($file)->applyTo($image);
  $body = $node->get('body')->first();
  $summary = $body && trim((string) $body->summary) !== '' ? [
    '#type' => 'processed_text', '#text' => $body->summary, '#format' => $body->format,
    '#langcode' => $node->language()->getId(),
  ] : [];
  return ['image' => $image, 'title' => $node->label(), 'summary' => $summary];
}

