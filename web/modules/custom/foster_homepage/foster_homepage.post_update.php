<?php

declare(strict_types=1);

/**
 * @file
 * Content updates for the Foster Credit Check site.
 */

use Drupal\Component\Utility\Html;

/**
 * Updates the footer copy and applies the shared buttons to the dispute options.
 */
function foster_homepage_post_update_site_review(): void {
  $repository = \Drupal::service('entity.repository');
  $transaction = \Drupal::database()->startTransaction();
  try {
    $mission = $repository->loadEntityByUuid('block_content', '13a97b46-58d0-46b0-8f53-000000000012');
    if ($body = $mission?->get('body')->first()) {
      $copy = <<<'HTML'
<p>Credit Builders Alliance<sup>®</sup> (CBA) is an innovative national nonprofit network dedicated to building the capacity of a diverse and growing network of hundreds of nonprofits across the country.</p>
<p>CBA was created by and for our nonprofit members as a bridge to the modern credit reporting system to help millions of individuals with poor or no credit participate in the mainstream financial system by building credit.</p>
HTML;
      if ($body->value !== $copy) {
        $body->set('value', $copy);
        $mission->setNewRevision(TRUE);
        $mission->setRevisionLogMessage('Update the CBA mission copy.');
        $mission->save();
      }
    }

    $footer_blocks = [
      '13a97b46-58d0-46b0-8f53-000000000013' => '//a[@href="https://creditbuildersalliance.org/about-cba/contact-us/" or @href="mailto:info@creditbuildersalliance.org"]',
      '13a97b46-58d0-46b0-8f53-000000000014' => '//a[@href="mailto:info@creditbuildersalliance.org"]',
    ];
    foreach ($footer_blocks as $uuid => $links_query) {
      $block = $repository->loadEntityByUuid('block_content', $uuid);
      if (!$body = $block?->get('body')->first()) {
        continue;
      }
      $document = Html::load($body->value);
      $links = (new \DOMXPath($document))->query($links_query);
      if (!$links->length) {
        continue;
      }
      foreach ($links as $link) {
        $break = $link->previousElementSibling;
        if ($break?->tagName !== 'br') {
          $break = $link->nextElementSibling;
        }
        if ($break?->tagName === 'br') {
          $break->remove();
        }
        $link->remove();
      }
      $body->set('value', Html::serialize($document));
      $block->setNewRevision(TRUE);
      $block->setRevisionLogMessage('Remove the general contact and email links from the footer.');
      $block->save();
    }

    $disputes = $repository->loadEntityByUuid('node', FOSTER_DISPUTES_PAGE_UUID);
    $intro = $disputes?->get('field_content_sections')->first()?->entity;
    if ($intro?->bundle() === 'rich_text') {
      foreach ($intro->get('field_item')->referencedEntities() as $paragraph) {
        if ($paragraph->bundle() !== 'two_column_items') {
          continue;
        }
        foreach ($paragraph->get('field_left_column')->referencedEntities() as $item) {
          if ($item->bundle() !== 'item') {
            continue;
          }
          $body = $item->get('field_body')->first();
          if (!$body || !str_contains($body->value, 'foster-disputes__bureaus')) {
            continue;
          }
          $document = Html::load($body->value);
          $controls = (new \DOMXPath($document))->query(
            '//p[@class="foster-disputes__bureaus"]/a | //details[@class="foster-disputes__equifax"]/summary'
          );
          $changed = FALSE;
          foreach ($controls as $control) {
            $classes = preg_split('/\s+/', $control->getAttribute('class'), -1, PREG_SPLIT_NO_EMPTY);
            if (!in_array('cba-component-button', $classes, TRUE)) {
              $classes[] = 'cba-component-button';
              $control->setAttribute('class', implode(' ', $classes));
              $changed = TRUE;
            }
          }
          if ($changed) {
            $body->set('value', Html::serialize($document));
            $item->setNeedsSave(TRUE);
            $paragraph->setNeedsSave(TRUE);
            $intro->setNeedsSave(TRUE);
            $disputes->setNewRevision(TRUE);
            $disputes->setRevisionLogMessage('Use the shared button style for the bureau dispute options.');
            $disputes->save();
            break 2;
          }
        }
      }
    }
  }
  catch (\Throwable $exception) {
    $transaction->rollBack();
    throw $exception;
  }
}

/**
 * Points the footer and legacy feedback redirects to the new CBA feedback page.
 */
function foster_homepage_post_update_feedback_destination(): void {
  $previous = 'https://creditbuildersalliance.org/feedback/';
  $destination = 'https://creditbuildersalliance.org/about-cba/feedback/';
  $entities = \Drupal::entityTypeManager();
  $transaction = \Drupal::database()->startTransaction();

  try {
    $contact = \Drupal::service('entity.repository')
      ->loadEntityByUuid('block_content', '13a97b46-58d0-46b0-8f53-000000000013');
    if ($body = $contact?->get('body')->first()) {
      $document = Html::load($body->value);
      $links = (new \DOMXPath($document))->query('//a[@href="' . $previous . '"]');
      if ($links->length) {
        foreach ($links as $link) {
          $link->setAttribute('href', $destination);
        }
        $body->set('value', Html::serialize($document));
        $contact->setNewRevision(TRUE);
        $contact->setRevisionLogMessage('Link to the new CBA feedback page.');
        $contact->save();
      }
    }

    if ($entities->hasDefinition('redirect')) {
      $redirects = $entities->getStorage('redirect')->loadByProperties(['redirect_redirect.uri' => $previous]);
      foreach ($redirects as $redirect) {
        $redirect->get('redirect_redirect')->first()->set('uri', $destination);
        $redirect->save();
      }
    }
  }
  catch (\Throwable $exception) {
    $transaction->rollBack();
    throw $exception;
  }
}
