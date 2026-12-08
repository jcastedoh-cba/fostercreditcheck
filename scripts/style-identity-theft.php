<?php

/**
 * @file
 * Builds the Identity Theft guide as editable Basic Page paragraphs.
 */

use Drupal\Component\Utility\Xss;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$page = \Drupal::service('entity.repository')->loadEntityByUuid('node', FOSTER_IDENTITY_THEFT_PAGE_UUID);
if (!$page instanceof NodeInterface || $page->bundle() !== 'page') {
  throw new RuntimeException('Create the Identity Theft Basic Page before building its content.');
}
if (!$page->get('field_content_sections')->isEmpty()) {
  return;
}

$placeholder = '<p>The guide covers signs that someone may have used a young person’s identity or credit accounts without permission.</p>'
  . '<p>The original guide brings together reporting resources, dispute information, fraud alerts, credit freezes, and privacy tips for handling sensitive documents.</p>'
  . '<p><a href="https://www.fostercreditcheck.org/identity-theft/">Read the full Foster Credit Check guide</a></p>';
if (!$page->body->isEmpty() && $page->body->value !== $placeholder) {
  throw new RuntimeException('The Identity Theft Body differs from the seeded placeholder. Review that content before replacing it.');
}

$source = file_get_contents(__DIR__ . '/identity-theft-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Identity Theft page copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$references = static fn (array $paragraphs): array => array_map(
  static fn (Paragraph $paragraph): array => ['entity' => $paragraph],
  $paragraphs,
);
$item = static function (array|string $body, string $heading = '', array $link = []): Paragraph {
  $markup = is_array($body) ? implode("\n", $body) : $body;
  $values = [
    'type' => 'item',
    'field_heading' => $heading,
    'field_body' => [
      'value' => Xss::filter($markup, ['p', 'ol', 'ul', 'li', 'h3', 'strong', 'a']),
      'format' => 'full_html',
    ],
  ];
  if ($link) {
    $values['field_cta'] = [
      'uri' => $link['url'],
      'title' => $link['label'],
    ];
  }
  return Paragraph::create($values);
};
$columns = static fn (Paragraph $left, Paragraph $right): Paragraph => Paragraph::create([
  'type' => 'two_column_items',
  'field_left_column' => $references([$left]),
  'field_right_column' => $references([$right]),
]);
$section = static fn (string $heading, array $items): Paragraph => Paragraph::create([
  'type' => 'rich_text',
  'field_section_title' => $heading,
  'field_item' => $references($items),
]);

$chat = $copy['chat'];
$steps = $copy['steps'];
$protection = $copy['protection'];
$considerations = $copy['considerations'];
$experian = $copy['experian'];
$page->set('body', []);
$page->set('field_content_sections', $references([
  $section('', [
    $columns($item($copy['introduction']), $item($chat['body'], $chat['heading'], $chat['link'])),
  ]),
  $section($steps['heading'], [
    $item($steps['introduction']),
    $columns($item($steps['under_18']), $item($steps['over_18'])),
    $item($steps['note']),
  ]),
  $section($protection['heading'], [
    $item($protection['body']),
    $item($protection['freeze']),
  ]),
  $section($considerations['heading'], [
    $columns($item($considerations['no_freeze']), $item($considerations['no_report'])),
  ]),
  $section($experian['heading'], [
    $item($experian['body'], '', $experian['link']),
  ]),
]));
$page->setNewRevision(TRUE);
$page->setRevisionLogMessage('Build the Identity Theft guide with editable paragraphs.');
$page->save();
