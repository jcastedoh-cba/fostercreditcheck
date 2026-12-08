<?php

/**
 * @file
 * Loads the Foster privacy policy and retires the old local form pages.
 */

use Drupal\Component\Utility\Xss;
use Drupal\Core\Language\LanguageInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;

$repository = \Drupal::service('entity.repository');
$privacy = $repository->loadEntityByUuid('node', FOSTER_PRIVACY_POLICY_PAGE_UUID);
if (!$privacy instanceof NodeInterface || $privacy->bundle() !== 'page') {
  throw new RuntimeException('Create the Foster Privacy Policy Basic Page before installing its content.');
}
if ($privacy->body->isEmpty() && $privacy->field_content_sections->isEmpty()) {
  $policy = file_get_contents(__DIR__ . '/privacy-policy.html');
  if ($policy === FALSE || trim($policy) === '') {
    throw new RuntimeException('Could not read the Foster privacy policy.');
  }
  $item = Paragraph::create([
    'type' => 'item',
    'field_body' => [
      'value' => Xss::filter($policy, ['a', 'b', 'br', 'em', 'h2', 'i', 'li', 'ol', 'p', 'strong', 'sup', 'ul']),
      'format' => 'full_html',
    ],
  ]);
  $section = Paragraph::create([
    'type' => 'rich_text',
    'field_section_title' => $privacy->label(),
    'field_item' => [['entity' => $item]],
  ]);
  $privacy->set('field_content_sections', [['entity' => $section]]);
  $privacy->setNewRevision(TRUE);
  $privacy->setRevisionLogMessage('Import the published Foster privacy policy.');
  $privacy->save();
}

$contact = 'https://creditbuildersalliance.org/about-cba/contact-us/';
$retired = [
  'feedback' => ['229fb4c5-2311-45d8-92b6-00707ccd1d1e', $contact],
  'feedback-thank-you' => ['386df0e5-c8e5-4cbb-8519-4c02efc84fff', $contact],
  'newsletter' => ['300e7ca1-bee3-4304-b67b-18db83e4e7fd', 'https://creditbuildersalliance.org/cba-newsletter/'],
];
$redirects = \Drupal::entityTypeManager()->getStorage('redirect');
foreach ($retired as $path => [$uuid, $destination]) {
  $node = $repository->loadEntityByUuid('node', $uuid);
  $sources = [$path];
  if ($node instanceof NodeInterface) {
    // Redirect checks the internal node path after resolving an existing alias.
    $sources[] = 'node/' . $node->id();
  }
  foreach ($sources as $source) {
    $existing = $redirects->loadByProperties([
      'redirect_source.path' => $source,
      'language' => LanguageInterface::LANGCODE_NOT_SPECIFIED,
    ]);
    $base_redirects = array_filter($existing, static fn ($redirect): bool => empty($redirect->getSource()['query']));
    $redirect = reset($base_redirects) ?: $redirects->create([
      'language' => LanguageInterface::LANGCODE_NOT_SPECIFIED,
      'uid' => 1,
    ]);
    if ($redirect->isNew()) {
      $redirect->setSource($source);
    }
    if ($redirect->isNew() || $redirect->getRedirect()['uri'] !== $destination || (int) $redirect->getStatusCode() !== 301) {
      $redirect->setRedirect($destination);
      $redirect->setStatusCode(301);
      $redirect->save();
    }
  }

  if ($node instanceof NodeInterface && $node->isPublished()) {
    $node->setUnpublished();
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Retire the local form page in favor of the CBA website.');
    $node->save();
  }
}
