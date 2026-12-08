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
$formatted = static function (array|string $body): array {
  $markup = is_array($body) ? implode("\n", $body) : $body;
  return [
    'value' => Xss::filter($markup, ['p', 'ol', 'ul', 'li', 'h3', 'strong', 'a']),
    'format' => 'full_html',
  ];
};
$item = static function (array|string $body, string $heading = '', array $link = []) use ($formatted): Paragraph {
  $values = [
    'type' => 'item',
    'field_heading' => $heading,
    'field_body' => $formatted($body),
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

$existing_sections = $page->get('field_content_sections');
if (!$existing_sections->isEmpty()) {
  $intro = $existing_sections->first()->entity;
  if ($page->getRevisionLogMessage() !== 'Build the Identity Theft guide with editable paragraphs.'
    || $existing_sections->count() !== 5 || $intro?->bundle() !== 'rich_text' || !$intro->field_section_title->isEmpty()) {
    return;
  }

  [$intro, $step_section, $protection_section, $consideration_section, $experian_section] = $existing_sections->referencedEntities();
  $intro_columns = $intro->field_item->entity;
  $step_columns = $step_section->field_item->get(1)->entity;
  $consideration_columns = $consideration_section->field_item->entity;
  $updates = [
    [$intro_columns->field_left_column->entity, $copy['introduction']],
    [$intro_columns->field_right_column->entity, $chat['body']],
    [$step_section->field_item->entity, $steps['introduction']],
    [$step_columns->field_left_column->entity, $steps['under_18']],
    [$step_columns->field_right_column->entity, $steps['over_18']],
    [$step_section->field_item->get(2)->entity, $steps['note']],
    [$protection_section->field_item->entity, $protection['body']],
    [$protection_section->field_item->get(1)->entity, $protection['freeze']],
    [$consideration_columns->field_left_column->entity, $considerations['no_freeze']],
    [$consideration_columns->field_right_column->entity, $considerations['no_report']],
    [$experian_section->field_item->entity, $experian['body']],
  ];
  foreach ($updates as [$paragraph, $body]) {
    if (!$paragraph instanceof Paragraph || $paragraph->bundle() !== 'item') {
      throw new RuntimeException('Could not find the Items in the original Identity Theft layout.');
    }
    $paragraph->set('field_body', $formatted($body));
    $paragraph->setNeedsSave(TRUE);
  }
  $intro->set('field_section_title', $page->label());
  $intro->setNeedsSave(TRUE);
  $page->setNewRevision(TRUE);
  $page->setRevisionLogMessage('Restore the Identity Theft source copy and add the first section heading.');
  $page->save();
  return;
}

$page->set('body', []);
$page->set('field_content_sections', $references([
  $section($page->label(), [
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
