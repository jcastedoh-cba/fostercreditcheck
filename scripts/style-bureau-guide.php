<?php

/**
 * @file
 * Builds the bureau contact and reporting guide as editable paragraphs.
 */

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$page = \Drupal::service('entity.repository')->loadEntityByUuid('node', FOSTER_BUREAU_GUIDE_PAGE_UUID);
if (!$page instanceof NodeInterface || $page->bundle() !== 'page') {
  throw new RuntimeException('Create the bureau contact Basic Page before building its content.');
}
if (!$page->get('field_content_sections')->isEmpty()) {
  return;
}

$placeholder = '<p>This guide connects child welfare staff with Equifax, Experian, and TransUnion for questions about foster youth credit reports.</p>'
  . '<p>The original guide lists the bureau contacts and covers agency arrangements, caseworker access, and options for sending individual or batch requests.</p>'
  . '<p><a href="https://www.fostercreditcheck.org/connect-with-cras/">Read the full Foster Credit Check guide</a></p>';
if (!$page->body->isEmpty() && $page->body->value !== $placeholder) {
  throw new RuntimeException('The bureau guide Body differs from the seeded placeholder. Review that content before replacing it.');
}

$source = file_get_contents(__DIR__ . '/bureau-guide-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the bureau guide page copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$formatted = static fn (string $markup): array => [
  'value' => Xss::filter($markup, ['p', 'a', 'strong', 'br']),
  'format' => 'full_html',
];
$references = static fn (array $paragraphs): array => array_map(
  static fn (Paragraph $paragraph): array => ['entity' => $paragraph],
  $paragraphs,
);
$item = static fn (string $markup, string $heading = ''): Paragraph => Paragraph::create([
  'type' => 'item',
  'field_heading' => $heading,
  'field_body' => $formatted($markup),
]);
$section = static fn (string $heading, Paragraph $content): Paragraph => Paragraph::create([
  'type' => 'rich_text',
  'field_section_title' => $heading,
  'field_item' => $references([$content]),
]);

$contact_cards = [];
foreach ($copy['contacts'] as $contact) {
  $email = Html::escape($contact['email']);
  $address = implode('<br>', array_map([Html::class, 'escape'], $contact['address']));
  $body = '<p><strong>Email</strong><br><a href="mailto:' . $email . '">' . $email . '</a></p>'
    . '<p><strong>Mailing address</strong><br>' . $address . '</p>';
  $contact_cards[] = $item($body, $contact['heading']);
}
$contact_grid = Paragraph::create([
  'type' => 'card_grid',
  'field_section_title' => $copy['contact_heading'],
  'field_card_design' => 'vertical',
  'field_item' => $references($contact_cards),
]);

$process = $copy['process'];
$timeline = Paragraph::create([
  'type' => 'timeline',
  'field_heading' => $process['heading'],
  'field_body' => $formatted($process['introduction']),
  'field_item' => $references(array_map(static fn (array $step): Paragraph => $item(implode("\n", $step)), $process['steps'])),
]);

$note = $copy['identifying_information'];
$page->set('body', []);
$page->set('field_content_sections', $references([
  $section($copy['heading'], $item(implode("\n", $copy['introduction']))),
  $contact_grid,
  $timeline,
  $section($note['heading'], $item(implode("\n", $note['body']))),
]));
$page->setNewRevision(TRUE);
$page->setRevisionLogMessage('Build the bureau contact guide with editable paragraphs.');
$page->save();
