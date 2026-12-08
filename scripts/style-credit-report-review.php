<?php

/**
 * @file
 * Builds the Credit Report Review guide as editable Basic Page paragraphs.
 */

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$page = \Drupal::service('entity.repository')->loadEntityByUuid('node', FOSTER_CREDIT_REPORT_PAGE_UUID);
if (!$page instanceof NodeInterface || $page->bundle() !== 'page') {
  throw new RuntimeException('Create the Credit Report Review Basic Page before building its content.');
}
if (!$page->get('field_content_sections')->isEmpty()) {
  return;
}

$placeholder = '<p>The guide explains how to read a minor’s credit report. It covers personal details, account history, public records, and credit inquiries.</p>'
  . '<p>Use the original guide to identify unfamiliar accounts, spot errors, and find links for disputing information or getting identity theft help.</p>'
  . '<p><a href="https://www.fostercreditcheck.org/credit-check-steps/">Read the full Foster Credit Check guide</a></p>';
if (!$page->body->isEmpty() && $page->body->value !== $placeholder) {
  throw new RuntimeException('The Credit Report Review Body differs from the seeded placeholder. Review that content before replacing it.');
}

$source = file_get_contents(__DIR__ . '/credit-report-review-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Credit Report Review page copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$formatted = static fn (string $markup): array => [
  'value' => Xss::filter($markup, ['p', 'a', 'strong', 'h3', 'ul', 'li', 'small']),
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

$obtaining = $copy['obtaining'];
$introduction = Paragraph::create([
  'type' => 'rich_text',
  'field_section_title' => $copy['heading'],
  'field_item' => $references([$item(implode("\n", $obtaining['body']), $obtaining['heading'])]),
]);
$parts = $copy['parts'];
$part_items = [];
foreach ($parts['items'] as $part) {
  $part_heading = '<h3>' . Html::escape($part['heading']) . '</h3>';
  $part_items[] = $item($part_heading . implode("\n", $part['body']));
}
$timeline = Paragraph::create([
  'type' => 'timeline',
  'field_heading' => $parts['heading'],
  'field_body' => $formatted($parts['introduction']),
  'field_item' => $references($part_items),
]);

$page->set('body', []);
$page->set('field_content_sections', $references([$introduction, $timeline]));
$page->setNewRevision(TRUE);
$page->setRevisionLogMessage('Build the Credit Report Review guide with editable paragraphs.');
$page->save();
