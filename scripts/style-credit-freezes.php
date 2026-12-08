<?php

/**
 * @file
 * Builds the Credit Freezes guide as editable Basic Page paragraphs.
 */

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$page = \Drupal::service('entity.repository')->loadEntityByUuid('node', FOSTER_CREDIT_FREEZES_PAGE_UUID);
if (!$page instanceof NodeInterface || $page->bundle() !== 'page') {
  throw new RuntimeException('Create the Credit Freezes Basic Page before building its content.');
}
if (!$page->get('field_content_sections')->isEmpty()) {
  return;
}

$placeholder = '<p>A credit freeze limits access to a credit report. This guide introduces freezes and where to find instructions for placing or lifting one.</p>'
  . '<p>The original guide organizes Equifax, Experian, and TransUnion resources by age group so caseworkers and young adults can find the relevant instructions.</p>'
  . '<p><a href="https://www.fostercreditcheck.org/credit-freezes/">Read the full Foster Credit Check guide</a></p>';
if (!$page->body->isEmpty() && $page->body->value !== $placeholder) {
  throw new RuntimeException('The Credit Freezes Body differs from the seeded placeholder. Review that content before replacing it.');
}

$source = file_get_contents(__DIR__ . '/credit-freezes-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Credit Freezes page copy.');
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
    'value' => Xss::filter($markup, ['p', 'a']),
    'format' => 'full_html',
  ],
]);
$section = static fn (string $heading, array $items): Paragraph => Paragraph::create([
  'type' => 'rich_text',
  'field_section_title' => $heading,
  'field_item' => $references($items),
]);
$bureau_item = static function (array $group) use ($item): Paragraph {
  $buttons = [];
  foreach ($group['links'] as [$label, $url]) {
    $buttons[] = '<a class="cba-component-button" href="' . Html::escape($url) . '" target="_blank" rel="noopener noreferrer">'
      . Html::escape($label) . '</a>';
  }
  return $item('<p class="foster-credit-freezes__bureaus">' . implode("\n", $buttons) . '</p>', $group['heading']);
};

$bureaus = $copy['bureaus'];
$age_columns = Paragraph::create([
  'type' => 'two_column_items',
  'field_left_column' => $references([$bureau_item($bureaus['under_18'])]),
  'field_right_column' => $references([$bureau_item($bureaus['over_18'])]),
]);
$page->set('body', []);
$page->set('field_content_sections', $references([
  $section($page->label(), [$item(implode("\n", $copy['introduction']))]),
  $section($bureaus['heading'], [$item($bureaus['introduction']), $age_columns]),
]));
$page->setNewRevision(TRUE);
$page->setRevisionLogMessage('Build the Credit Freezes guide with editable paragraphs.');
$page->save();
