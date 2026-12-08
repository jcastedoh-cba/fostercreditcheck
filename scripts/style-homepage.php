<?php

/**
 * @file
 * Imports the live homepage copy into editable CBA paragraph layouts.
 */

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\media\Entity\Media;
use Drupal\paragraphs\Entity\Paragraph;

$repository = \Drupal::service('entity.repository');
$homepage = $repository->loadEntityByUuid('node', '0c0ff1ec-f6c3-4b5f-ada7-72d2e99eddf1');
if (!$homepage) {
  throw new RuntimeException('Create the Foster homepage before setting up its paragraphs.');
}
$requirement_uuid = 'd9fe48b7-a459-4d7f-b161-c9d594515cc6';
$access_uuid = '08b97b38-ce01-4726-88db-d730067cf825';
$access_accordion_uuid = 'c7157ef9-9c49-4690-a466-a10af97c05d6';
$report_grid_uuid = '348fe583-7e2e-4239-a02a-8576bf1ba191';
$report_cta_uuid = '3b40a5ca-79b3-4f18-8bd1-a47169bf7985';
$problem_slideshow_uuid = '350e2255-aa31-476e-a544-9c8363924ecb';
$problem_timeline_uuid = 'dfec6f59-0202-41e3-b2cd-c62302ab75c3';
if (!FieldConfig::loadByName('paragraph', 'rich_text', 'field_section_title')) {
  throw new RuntimeException('Import the Section Content title field before setting up the requirement section.');
}
if (!FieldConfig::loadByName('paragraph', 'two_column_items', 'field_left_column')
  || !FieldConfig::loadByName('paragraph', 'tabs', 'field_item')) {
  throw new RuntimeException('Import the Tabs and Two columns paragraph configuration before setting up the credit report section.');
}
if (!FieldConfig::loadByName('paragraph', 'timeline', 'field_item')) {
  throw new RuntimeException('Import the Timeline paragraph configuration before setting up the credit report steps.');
}

$source = file_get_contents(__DIR__ . '/homepage-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Foster homepage copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$formatted = static fn (string $markup): array => [
  'value' => Xss::filter($markup, ['a', 'b', 'blockquote', 'br', 'div', 'em', 'h3', 'i', 'li', 'ol', 'p', 'span', 'strong', 'ul']),
  'format' => 'full_html',
];
$item = static function (string $heading, string $body = '', array $fields = []) use ($formatted): Paragraph {
  $values = ['type' => 'item', 'field_heading' => $heading] + $fields;
  if ($body !== '') {
    $values['field_body'] = $formatted($body);
  }
  return Paragraph::create($values);
};
$references = static fn (array $paragraphs): array => array_map(static fn (Paragraph $paragraph): array => ['entity' => $paragraph], $paragraphs);
$section = static fn (string $type, array $items, array $fields = []): Paragraph => Paragraph::create([
  'type' => $type,
  'status' => TRUE,
  'field_item' => $references($items),
] + $fields);
$access_columns = static fn (array $ages, array $media): Paragraph => Paragraph::create([
  'type' => 'two_column_items',
  'field_left_column' => $references([$section('tabs', $ages)]),
  'field_right_column' => $references([$item('', '', ['field_media' => $media])]),
]);
$image_media = static function (string $uuid, string $filename, string $label, string $alt) use ($repository): Media {
  $media = $repository->loadEntityByUuid('media', $uuid);
  if ($media instanceof Media) {
    return $media;
  }
  $image = __DIR__ . '/../web/modules/custom/foster_homepage/assets/' . $filename;
  $size = getimagesize($image);
  $directory = 'public://foster-homepage';
  if (!$size || !\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
    throw new RuntimeException('Could not prepare homepage image ' . $filename . '.');
  }
  $uri = $directory . '/' . $filename;
  $files = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $uri]);
  $file = reset($files) ?: \Drupal::service('file.repository')->writeData(file_get_contents($image), $uri, FileExists::Error);
  $media = Media::create([
    'bundle' => 'image',
    'uuid' => $uuid,
    'name' => $label,
    'status' => TRUE,
    'uid' => 1,
    'field_media_image' => [
      'target_id' => $file->id(),
      'alt' => $alt,
      'width' => $size[0],
      'height' => $size[1],
    ],
  ]);
  $media->save();
  return $media;
};
$report_icons = array_column($copy['report']['cards'], 'icon', 'heading');
$set_report_icon = static function (Paragraph $card) use ($image_media, $report_icons): bool {
  $heading = strtoupper(trim($card->field_heading->value ?? ''));
  $icon = $report_icons[$heading] ?? NULL;
  if (!$icon || !$card->field_media->isEmpty()) {
    return FALSE;
  }
  $media = $image_media($icon['uuid'], $icon['file'], $icon['label'], $icon['alt']);
  $card->set('field_media', ['target_id' => $media->id()]);
  $card->setNeedsSave(TRUE);
  return TRUE;
};
$requirement_parts = static function (string $markup): array {
  $document = Html::load($markup);
  $nodes = array_values(array_filter(
    iterator_to_array($document->getElementsByTagName('body')->item(0)->childNodes),
    static fn (\DOMNode $node): bool => $node->nodeType !== XML_TEXT_NODE || trim($node->textContent) !== '',
  ));
  if (array_map(static fn (\DOMNode $node): string => $node->nodeName, $nodes) !== ['p', 'p', 'h3', 'p']) {
    throw new RuntimeException('Expected the requirement, agency explanation, and rationale in the existing homepage copy.');
  }
  return [
    $document->saveHTML($nodes[0]),
    $document->saveHTML($nodes[1]),
    trim($nodes[2]->textContent),
    $document->saveHTML($nodes[3]),
  ];
};

if ($repository->loadEntityByUuid('paragraph', $requirement_uuid)) {
  foreach ($homepage->get('field_content_sections') as $reference) {
    $requirement = $reference->entity;
    if ($requirement?->uuid() !== $requirement_uuid) {
      continue;
    }

    $items = $requirement->get('field_item');
    if ($requirement->get('field_section_title')->isEmpty() && $items->count() === 1) {
      $first_item = $items->first()->entity;
      if ($first_item?->bundle() !== 'item') {
        throw new RuntimeException('The homepage requirement section is missing its original Item.');
      }
      [$notice, $agencies, $rationale_heading, $rationale] = $requirement_parts($first_item->get('field_body')->value ?? '');
      $first_item->set('field_heading', NULL);
      $first_item->set('field_body', $formatted($notice));
      $first_item->setNewRevision(TRUE);
      $first_item->save();
      $requirement->set('field_section_title', $copy['requirement']['heading']);
      $requirement->set('field_item', $references([$first_item, $item('', $agencies), $item($rationale_heading, $rationale)]));
    }
    else {
      $rationale_reference = $items->get(2);
      $rationale_item = $rationale_reference?->entity;
      if ($items->count() !== 3 || $rationale_item?->bundle() !== 'item' || !$rationale_item->get('field_heading')->isEmpty()) {
        break;
      }
      $body = $rationale_item->get('field_body')->first();
      $document = Html::load($body?->value ?? '');
      $heading = $document->getElementsByTagName('body')->item(0)->firstElementChild;
      if ($heading?->tagName !== 'h3' || trim($heading->textContent) === '') {
        break;
      }
      $rationale_item->set('field_heading', trim($heading->textContent));
      $heading->parentNode->removeChild($heading);
      $body->set('value', trim(Html::serialize($document)));
      $rationale_item->setNewRevision(TRUE);
      $rationale_item->save();
      $rationale_reference->target_revision_id = $rationale_item->getRevisionId();
    }
    $requirement->setNewRevision(TRUE);
    $requirement->save();
    $reference->target_revision_id = $requirement->getRevisionId();
    $homepage->setNewRevision(TRUE);
    $homepage->setRevisionLogMessage('Set the requirement section and Item headings.');
    $homepage->save();
    break;
  }

  $sections = $homepage->get('field_content_sections');
  foreach ($sections as $delta => $reference) {
    $access = $reference->entity;
    if ($access?->uuid() !== $access_uuid) {
      continue;
    }
    $accordion = $sections->get($delta + 1)?->entity;
    if ($accordion?->uuid() !== $access_accordion_uuid) {
      break;
    }

    $original = $access->field_item->first()?->entity;
    if ($access->field_item->count() !== 1 || $original?->bundle() !== 'item' || $original->field_media->isEmpty() || $accordion->field_item->isEmpty()) {
      throw new RuntimeException('Expected the credit report intro, image, and age Items in the existing homepage sections.');
    }

    $transaction = \Drupal::database()->startTransaction();
    try {
      $intro = $original->createDuplicate();
      $intro->set('field_heading', NULL);
      $intro->set('field_media', NULL);
      $intro->set('field_media_alignment', NULL);
      $ages = array_map(static fn (Paragraph $age): Paragraph => $age->createDuplicate(), $accordion->field_item->referencedEntities());
      $access->set('field_section_title', $access->field_section_title->value ?: $original->field_heading->value ?: $copy['access']['heading']);
      $access->set('field_item', $references([$intro, $access_columns($ages, $original->field_media->getValue())]));
      $access->setNewRevision(TRUE);
      $access->save();
      $reference->target_revision_id = $access->getRevisionId();
      $sections->removeItem($delta + 1);
      $homepage->setNewRevision(TRUE);
      $homepage->setRevisionLogMessage('Group credit report access information into an intro and two columns with age tabs.');
      $homepage->save();
    }
    catch (\Throwable $exception) {
      $transaction->rollBack();
      throw $exception;
    }
    break;
  }

  foreach ($sections as $delta => $reference) {
    $slideshow = $reference->entity;
    if ($slideshow?->bundle() !== 'slideshow'
      || ($slideshow->uuid() !== $problem_slideshow_uuid && $slideshow->field_heading->value !== $copy['problem']['heading'])) {
      continue;
    }
    $steps = [];
    foreach ($slideshow->field_item->referencedEntities() as $original_step) {
      $step = $original_step->createDuplicate();
      $step->set('field_heading', preg_replace('/^STEP\s+\d+\s+/i', '', $original_step->field_heading->value ?? ''));
      $steps[] = $step;
    }
    $timeline = $section('timeline', $steps, [
      'uuid' => $problem_timeline_uuid,
      'field_heading' => $slideshow->field_heading->getValue(),
      'field_body' => $slideshow->field_body->getValue(),
    ]);
    $sections->set($delta, ['entity' => $timeline]);
    $homepage->setNewRevision(TRUE);
    $homepage->setRevisionLogMessage('Present the credit report steps as a timeline.');
    $homepage->save();
    break;
  }
  foreach ($sections as $reference) {
    $grid = $reference->entity;
    if ($grid?->uuid() !== $report_grid_uuid) {
      continue;
    }
    $updated = FALSE;
    foreach ($grid->field_item->referencedEntities() as $card) {
      if ($set_report_icon($card)) {
        $updated = TRUE;
      }
    }
    if ($updated) {
      $grid->setNeedsSave(TRUE);
      $homepage->setNewRevision(TRUE);
      $homepage->setRevisionLogMessage('Add Media icons to the credit report cards.');
      $homepage->save();
    }
    break;
  }
  return;
}

if (!\Drupal::entityTypeManager()->getStorage('paragraphs_type')->load('card_grid')) {
  throw new RuntimeException('Import the homepage paragraph configuration before setting up its content.');
}

$hero_reference = $homepage->get('field_home_hero')->first();
$hero = $hero_reference?->entity;
if ($hero?->bundle() !== 'item') {
  throw new RuntimeException('The Foster homepage is missing the hero item.');
}

$media = $image_media('02ab4f03-dbb4-4faf-b2b2-3c519bf0323a', 'person-on-laptop.png', 'Person using a laptop', 'Person using a laptop');

$report_cards = [];
foreach ($copy['report']['cards'] as $definition) {
  $card = $item($definition['heading']);
  $set_report_icon($card);
  $report_cards[] = $card;
}

$report_link = $copy['report']['link'];
$report_url = str_starts_with($report_link['url'], '/') ? 'internal:' . $report_link['url'] : $report_link['url'];
$report_cta = $item('', '', [
  'field_cta' => [
    'uri' => $report_url,
    'title' => $report_link['label'],
    'options' => $report_link['new_tab'] ? ['attributes' => ['target' => '_blank', 'rel' => 'noopener noreferrer']] : [],
  ],
]);
$buttons = [];
foreach ($copy['actions'] as $link) {
  $target = $link['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '';
  $buttons[] = '<a class="cba-component-button" href="' . Html::escape($link['url']) . '"' . $target . '>' . Html::escape($link['label']) . '</a>';
}
$actions = '<p class="d-flex flex-wrap gap-3">' . implode(' ', $buttons) . '</p>' . $copy['follow_up'];

[$notice, $agencies, $rationale_heading, $rationale] = $requirement_parts($copy['requirement']['body']);
$ages = array_map(static fn (array $age): Paragraph => $item($age['heading'], $age['body']), $copy['ages']);
$sections = [
  $section('rich_text', [$item('', $notice), $item('', $agencies), $item($rationale_heading, $rationale)], [
    'uuid' => $requirement_uuid,
    'field_section_title' => $copy['requirement']['heading'],
  ]),
  $section('rich_text', [
    $item('', '<div id="ACCESS_REPORTS">' . $copy['access']['body'] . '</div>'),
    $access_columns($ages, [['target_id' => $media->id()]]),
  ], [
    'uuid' => $access_uuid,
    'field_section_title' => $copy['access']['heading'],
  ]),
  $section('card_grid', $report_cards, [
    'uuid' => $report_grid_uuid,
    'field_section_title' => $copy['report']['heading'],
    'field_card_design' => 'vertical',
  ]),
  $section('rich_text', [$report_cta], ['uuid' => $report_cta_uuid]),
  $section('timeline', array_map(static fn (array $step): Paragraph => $item($step['heading'], $step['body']), $copy['problem']['steps']), [
    'uuid' => $problem_timeline_uuid,
    'field_heading' => $copy['problem']['heading'],
    'field_body' => $formatted($copy['problem']['body']),
  ]),
  $section('rich_text', [$item('', $actions)], ['uuid' => 'a566d5d3-4246-4194-b5fd-77bf568274c4']),
  $section('rich_text', [$item('', '<blockquote>' . $copy['testimonial']['quote'] . '</blockquote>' . $copy['testimonial']['credit'])], [
    'uuid' => '5c603bf2-9753-4642-8448-1278727fbc86',
  ]),
];

$hero->set('field_heading', $copy['hero']['heading']);
$hero->set('field_body', $formatted($copy['hero']['body']));
$hero->setNewRevision(TRUE);
$hero->save();
$hero_reference->target_revision_id = $hero->getRevisionId();
$homepage->set('field_content_sections', $references($sections));
$homepage->setNewRevision(TRUE);
$homepage->setRevisionLogMessage('Import the live homepage copy into CBA paragraphs.');
$homepage->save();
