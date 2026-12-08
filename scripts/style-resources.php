<?php

/**
 * @file
 * Builds the Foster Resources page as editable Basic Page paragraphs.
 */

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$page = \Drupal::service('entity.repository')->loadEntityByUuid('node', FOSTER_RESOURCES_PAGE_UUID);
if (!$page instanceof NodeInterface || $page->bundle() !== 'page') {
  throw new RuntimeException('Create the Resources Basic Page before building its content.');
}
if (!$page->get('field_content_sections')->isEmpty()) {
  return;
}

$placeholder = '<p>Browse resources for caseworkers and young people in foster care, including credit education, identity protection, and tools for reviewing credit reports.</p>'
  . '<p>The original resource directory includes the CBA toolkit, materials from public agencies, and links to credit education for young people preparing for adulthood.</p>'
  . '<p><a href="https://www.fostercreditcheck.org/resources/">Read the full Foster Credit Check guide</a></p>';
if (!$page->body->isEmpty() && $page->body->value !== $placeholder) {
  throw new RuntimeException('The Resources Body differs from the seeded placeholder. Review that content before replacing it.');
}

$source = file_get_contents(__DIR__ . '/resources-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Resources page copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$references = static fn (array $paragraphs): array => array_map(
  static fn (Paragraph $paragraph): array => ['entity' => $paragraph],
  $paragraphs,
);
$item = static fn (string $markup, string $heading = ''): Paragraph => Paragraph::create([
  'type' => 'item',
  'field_heading' => $heading,
  'field_body' => [
    'value' => Xss::filter($markup, ['p', 'ul', 'li', 'a', 'strong']),
    'format' => 'full_html',
  ],
]);
$section = static fn (string $heading, array $items): Paragraph => Paragraph::create([
  'type' => 'rich_text',
  'field_section_title' => $heading,
  'field_item' => $references($items),
]);
$resource_list = static function (array $group) use ($item): Paragraph {
  $entries = [];
  foreach ($group['links'] as $link) {
    $prefix = isset($link['prefix']) ? '<strong>' . Html::escape($link['prefix']) . '</strong> - ' : '';
    $description = isset($link['description']) ? ' - ' . Html::escape($link['description']) : '';
    $anchor = '<a href="' . Html::escape($link['url']) . '" target="_blank" rel="noopener noreferrer">'
      . Html::escape($link['label']) . '</a>';
    $entries[] = '<li>' . $prefix . $anchor . $description . '</li>';
  }
  return $item('<ul>' . implode("\n", $entries) . '</ul>', $group['heading']);
};

$audience_columns = Paragraph::create([
  'type' => 'two_column_items',
  'field_left_column' => $references([$resource_list($copy['caseworkers'])]),
  'field_right_column' => $references([$resource_list($copy['youth'])]),
]);
$newsletter = Paragraph::create([
  'type' => 'item',
  'field_heading' => $copy['newsletter']['heading'],
  'field_cta' => ['uri' => $copy['newsletter']['url'], 'title' => $copy['newsletter']['label']],
]);

$page->set('body', []);
$page->set('field_content_sections', $references([
  $section($page->label(), [$item(implode("\n", $copy['introduction']))]),
  $section('', [$audience_columns]),
  $section('', [$item(implode("\n", $copy['disclaimer']), 'Disclaimer')]),
  $section('', [$newsletter]),
]));
$page->setNewRevision(TRUE);
$page->setRevisionLogMessage('Build the Resources guide with editable paragraphs.');
$page->save();
