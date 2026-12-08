<?php

/**
 * @file
 * Builds the Disputes guide as editable Basic Page paragraphs.
 */

use Drupal\Component\Utility\Xss;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$page = \Drupal::service('entity.repository')->loadEntityByUuid('node', FOSTER_DISPUTES_PAGE_UUID);
if (!$page instanceof NodeInterface || $page->bundle() !== 'page') {
  throw new RuntimeException('Create the Disputes Basic Page before building its content.');
}
if (!$page->get('field_content_sections')->isEmpty()) {
  return;
}

$placeholder = '<p>The disputes guide helps caseworkers and young people find the right process when a credit report contains incorrect information.</p>'
  . '<p>The original guide links to sample dispute letters, explains which documents may be needed, and lists credit bureau contacts for disputes involving minors and young adults.</p>'
  . '<p><a href="https://www.fostercreditcheck.org/disputes/">Read the full Foster Credit Check guide</a></p>';
if (!$page->body->isEmpty() && $page->body->value !== $placeholder) {
  throw new RuntimeException('The Disputes Body differs from the seeded placeholder. Review that content before replacing it.');
}

$source = file_get_contents(__DIR__ . '/disputes-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Disputes page copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$references = static fn (array $paragraphs): array => array_map(
  static fn (Paragraph $paragraph): array => ['entity' => $paragraph],
  $paragraphs,
);
$item = static function (array $data): Paragraph {
  $values = [
    'type' => 'item',
    'field_heading' => $data['heading'] ?? '',
  ];
  if (isset($data['body'])) {
    $body = is_array($data['body']) ? implode("\n", $data['body']) : $data['body'];
    $values['field_body'] = [
      'value' => Xss::filter($body, ['p', 'ol', 'li', 'a', 'details', 'summary']),
      'format' => 'full_html',
    ];
  }
  if (isset($data['link'])) {
    $values['field_cta'] = [
      'uri' => $data['link']['url'],
      'title' => $data['link']['label'],
    ];
  }
  return Paragraph::create($values);
};
$section = static fn (string $heading, array $items): Paragraph => Paragraph::create([
  'type' => 'rich_text',
  'field_section_title' => $heading,
  'field_item' => $references($items),
]);

$age_columns = Paragraph::create([
  'type' => 'two_column_items',
  'field_left_column' => $references([$item($copy['under_18'])]),
  'field_right_column' => $references([$item($copy['over_18'])]),
]);

$page->set('body', []);
$page->set('field_content_sections', $references([
  $section($page->label(), [$item(['body' => $copy['introduction']]), $age_columns]),
  $section($copy['resources']['heading'], [$item(['body' => $copy['resources']['body']])]),
  $section('', [$item($copy['experian'])]),
]));
$page->setNewRevision(TRUE);
$page->setRevisionLogMessage('Build the Disputes guide with editable paragraphs.');
$page->save();
