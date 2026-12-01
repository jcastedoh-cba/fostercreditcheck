<?php

/**
 * @file
 * Assembles the homepage's credit report sections using existing CBA layouts.
 */

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\media\Entity\Media;
use Drupal\paragraphs\Entity\Paragraph;

$repository = \Drupal::service('entity.repository');
$homepage = $repository->loadEntityByUuid('node', '0c0ff1ec-f6c3-4b5f-ada7-72d2e99eddf1');
if (!$homepage) {
  throw new RuntimeException('Create the Foster homepage before setting up its paragraphs.');
}
if (!\Drupal::entityTypeManager()->getStorage('paragraphs_type')->load('card_grid')) {
  throw new RuntimeException('Import the Card Grid configuration before setting up the homepage.');
}

$sections = $homepage->get('field_content_sections');
$changed = FALSE;
$intro_reference = $sections->first();
$intro = $intro_reference?->entity;
$item_reference = $intro?->bundle() === 'rich_text' ? $intro->get('field_item')->first() : NULL;
$item = $item_reference?->entity;
$original_heading = 'Start with a credit report review';
$intro_heading = 'How do I access credit reports?';
if ($item?->bundle() === 'item' && in_array($item->get('field_heading')->value, [$original_heading, $intro_heading], TRUE)) {
  $intro_changed = $item->get('field_heading')->value === $original_heading;
  if ($intro_changed) {
    $item->set('field_heading', $intro_heading);
  }

  if ($item->get('field_media')->isEmpty()) {
    $media_uuid = '02ab4f03-dbb4-4faf-b2b2-3c519bf0323a';
    $media = $repository->loadEntityByUuid('media', $media_uuid);
    if (!$media) {
      $source = __DIR__ . '/../web/modules/custom/foster_homepage/assets/person-on-laptop.png';
      $image_size = getimagesize($source);
      $directory = 'public://foster-homepage';
      if (!$image_size || !\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
        throw new RuntimeException('Could not prepare the homepage credit report image.');
      }
      $uri = $directory . '/person-on-laptop.png';
      $files = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $uri]);
      $file = reset($files) ?: \Drupal::service('file.repository')->writeData(file_get_contents($source), $uri, FileExists::Error);
      $media = Media::create([
        'bundle' => 'image',
        'uuid' => $media_uuid,
        'name' => 'Person using a laptop',
        'status' => TRUE,
        'uid' => 1,
        'field_media_image' => [
          'target_id' => $file->id(),
          'alt' => 'Person using a laptop',
          'width' => $image_size[0],
          'height' => $image_size[1],
        ],
      ]);
      $media->save();
    }
    $item->set('field_media', ['target_id' => $media->id()]);
    $item->set('field_media_alignment', 'right');
    $intro_changed = TRUE;
  }

  if ($intro_changed) {
    $item->setNewRevision(TRUE);
    $item->save();
    $item_reference->target_revision_id = $item->getRevisionId();
    $intro->setNewRevision(TRUE);
    $intro->save();
    $intro_reference->target_revision_id = $intro->getRevisionId();
    $changed = TRUE;
  }
}

$grid_uuid = '2d4a8307-e7de-4efe-9021-ddcb7f252dfd';
if (!$repository->loadEntityByUuid('paragraph', $grid_uuid)) {
  $cards = [];
  foreach (['Personal identifying information', 'Credit history', 'Public records', 'Inquiries'] as $heading) {
    $cards[] = ['entity' => Paragraph::create(['type' => 'item', 'field_heading' => $heading])];
  }
  $grid = Paragraph::create([
    'type' => 'card_grid',
    'uuid' => $grid_uuid,
    'status' => TRUE,
    'field_section_title' => 'What’s on a credit report?',
    'field_card_design' => 'vertical',
    'field_item' => $cards,
  ]);

  $position = $sections->count();
  foreach ($sections as $index => $reference) {
    if ($reference->entity?->bundle() === 'slideshow') {
      $position = $index;
      break;
    }
  }
  $values = $sections->getValue();
  array_splice($values, $position, 0, [['entity' => $grid]]);
  $homepage->set('field_content_sections', $values);
  $changed = TRUE;
}

if ($changed) {
  $homepage->setNewRevision(TRUE);
  $homepage->setRevisionLogMessage('Arrange the homepage credit report sections.');
  $homepage->save();
}
