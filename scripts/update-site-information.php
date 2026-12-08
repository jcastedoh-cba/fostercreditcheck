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

$manager = \Drupal::entityTypeManager();
$aliases = \Drupal::service('path_alias.manager');
$old_policy_alias = '/privacy-policy-2';
$policy_alias = '/privacy-policy';
$policy_path = '/node/' . $privacy->id();
$policy_language = $privacy->language()->getId();

if ($privacy->path->alias === $old_policy_alias) {
  if ($aliases->getPathByAlias($policy_alias, $policy_language) !== $policy_alias) {
    throw new RuntimeException('The clean privacy policy alias is already in use.');
  }
  $alias = $manager->getStorage('path_alias')->load($privacy->path->pid);
  $alias->setAlias($policy_alias)->save();
}

if ($aliases->getPathByAlias($policy_alias, $policy_language) !== $policy_path ||
    $aliases->getPathByAlias($old_policy_alias, $policy_language) !== $old_policy_alias) {
  throw new RuntimeException('The privacy policy aliases do not match the expected paths.');
}

$redirects = $manager->getStorage('redirect');
$policy_redirect = \Drupal::service('redirect.repository')->findMatchingRedirect($old_policy_alias, [], $policy_language)
  ?? $redirects->create(['language' => $policy_language, 'uid' => 1]);
if ($policy_redirect->isNew() || $policy_redirect->getRedirect()['uri'] !== 'internal:' . $policy_path || (int) $policy_redirect->getStatusCode() !== 301) {
  $policy_redirect->setSource($old_policy_alias);
  $policy_redirect->setRedirect($policy_path);
  $policy_redirect->setStatusCode(301);
  $policy_redirect->save();
}

$feedback = 'https://creditbuildersalliance.org/feedback/';
$feedback_pages = [
  'feedback' => ['229fb4c5-2311-45d8-92b6-00707ccd1d1e', $feedback],
  'feedback-thank-you' => ['386df0e5-c8e5-4cbb-8519-4c02efc84fff', $feedback],
];
$retired = $feedback_pages + [
  'newsletter' => ['300e7ca1-bee3-4304-b67b-18db83e4e7fd', 'https://creditbuildersalliance.org/cba-newsletter/'],
];
foreach ($retired as $path => [$uuid, $destination]) {
  $node = $repository->loadEntityByUuid('node', $uuid);
  $remove_feedback_page = isset($feedback_pages[$path]);
  if ($remove_feedback_page && $node instanceof NodeInterface && $node->bundle() !== 'page') {
    throw new RuntimeException('The retired feedback content must be a Basic Page.');
  }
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

  if (!$node instanceof NodeInterface) {
    continue;
  }
  if ($remove_feedback_page) {
    $node->delete();
  }
  elseif ($node->isPublished()) {
    $node->setUnpublished();
    $node->setNewRevision(TRUE);
    $node->setRevisionLogMessage('Retire the local form page in favor of the CBA website.');
    $node->save();
  }
}
