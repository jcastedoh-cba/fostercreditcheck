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
if ($repository->loadEntityByUuid('paragraph', $requirement_uuid)) {
  return;
}
if (!\Drupal::entityTypeManager()->getStorage('paragraphs_type')->load('card_grid')
  || !FieldConfig::loadByName('paragraph', 'slideshow', 'field_body')) {
  throw new RuntimeException('Import the homepage paragraph configuration before setting up its content.');
}

$source = file_get_contents(__DIR__ . '/homepage-content.json');
if ($source === FALSE) {
  throw new RuntimeException('Could not read the Foster homepage copy.');
}
$copy = json_decode($source, TRUE, 512, JSON_THROW_ON_ERROR);

$hero_reference = $homepage->get('field_home_hero')->first();
$hero = $hero_reference?->entity;
if ($hero?->bundle() !== 'item') {
  throw new RuntimeException('The Foster homepage is missing the hero item.');
}

$media_uuid = '02ab4f03-dbb4-4faf-b2b2-3c519bf0323a';
$media = $repository->loadEntityByUuid('media', $media_uuid);
if (!$media) {
  $image = __DIR__ . '/../web/modules/custom/foster_homepage/assets/person-on-laptop.png';
  $size = getimagesize($image);
  $directory = 'public://foster-homepage';
  if (!$size || !\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY)) {
    throw new RuntimeException('Could not prepare the homepage credit report image.');
  }
  $uri = $directory . '/person-on-laptop.png';
  $files = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $uri]);
  $file = reset($files) ?: \Drupal::service('file.repository')->writeData(file_get_contents($image), $uri, FileExists::Error);
  $media = Media::create([
    'bundle' => 'image',
    'uuid' => $media_uuid,
    'name' => 'Person using a laptop',
    'status' => TRUE,
    'uid' => 1,
    'field_media_image' => [
      'target_id' => $file->id(),
      'alt' => 'Person using a laptop',
      'width' => $size[0],
      'height' => $size[1],
    ],
  ]);
  $media->save();
}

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

$sections = [
  $section('rich_text', [$item($copy['requirement']['heading'], $copy['requirement']['body'])], ['uuid' => $requirement_uuid]),
  $section('rich_text', [$item($copy['access']['heading'], '<div id="ACCESS_REPORTS">' . $copy['access']['body'] . '</div>', [
    'field_media' => ['target_id' => $media->id()],
    'field_media_alignment' => 'right',
  ])]),
  $section('accordion', array_map(static fn (array $age): Paragraph => $item($age['heading'], $age['body']), $copy['ages'])),
  $section('card_grid', array_map($item, $copy['report']['cards']), [
    'field_section_title' => $copy['report']['heading'],
    'field_card_design' => 'vertical',
  ]),
  $section('rich_text', [$report_cta]),
  $section('slideshow', array_map(static fn (array $step): Paragraph => $item($step['label'] . ' ' . $step['heading'], $step['body']), $copy['problem']['steps']), [
    'field_heading' => $copy['problem']['heading'],
    'field_body' => $formatted($copy['problem']['body']),
  ]),
  $section('rich_text', [$item('', $actions)]),
  $section('rich_text', [$item('', '<blockquote>' . $copy['testimonial']['quote'] . '</blockquote>' . $copy['testimonial']['credit'])]),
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
