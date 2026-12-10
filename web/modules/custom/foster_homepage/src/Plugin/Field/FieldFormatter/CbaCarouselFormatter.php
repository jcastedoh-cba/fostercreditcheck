<?php

declare(strict_types=1);

namespace Drupal\foster_homepage\Plugin\Field\FieldFormatter;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\entity_reference_revisions\Plugin\Field\FieldFormatter\EntityReferenceRevisionsEntityFormatter;
use Drupal\media\MediaInterface;
use Drupal\paragraphs\ParagraphInterface;

/**
 * Presents Paragraph Items with the existing CBA slider styles and behavior.
 */
#[FieldFormatter(
  id: 'foster_carousel',
  label: new TranslatableMarkup('CBA carousel'),
  field_types: ['entity_reference_revisions'],
)]
final class CbaCarouselFormatter extends EntityReferenceRevisionsEntityFormatter {

  public static function defaultSettings(): array {
    return ['hero' => FALSE] + parent::defaultSettings();
  }

  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $slides = [];
    $cache = CacheableMetadata::createFromObject($items->getEntity());
    foreach ($this->getEntitiesToView($items, $langcode) as $item) {
      if (!$item instanceof ParagraphInterface || $item->bundle() !== 'item') {
        continue;
      }
      $cache->addCacheableDependency($item);
      $slide = [
        'title' => $item->get('field_heading')->value,
        'body' => $item->get('field_body')->view(['label' => 'hidden']),
      ];
      $media = $item->get('field_media')->entity;
      if ($media instanceof MediaInterface && $media->bundle() === 'image') {
        $access = $media->access('view', NULL, TRUE);
        $cache->addCacheableDependency($media)->addCacheableDependency($access);
        $image = $media->get('field_media_image')->first();
        if ($access->isAllowed() && $image?->entity) {
          $cache->addCacheableDependency($image->entity);
          $slide['image'] = [
            '#theme' => 'image',
            '#uri' => $image->entity->getFileUri(),
            '#width' => $image->width,
            '#height' => $image->height,
            '#alt' => $image->alt,
            '#attributes' => ['class' => ['cba-slider__image', 'cba-slider__image--right'], 'fetchpriority' => 'high'],
          ];
        }
      }
      $cta = $item->get('field_cta')->first();
      if ($cta) {
        $slide['link'] = [
          '#type' => 'link',
          '#title' => $cta->title ?: $this->t('Learn more'),
          '#url' => $cta->getUrl(),
          '#attributes' => ['class' => ['cba-slider__cta']],
        ];
      }
      $slides[] = $slide;
    }

    $host = $items->getEntity();
    $hero = (bool) $this->getSetting('hero');
    $introduction = !$hero && $host->hasField('field_body') && !$host->get('field_body')->isEmpty()
      ? $host->get('field_body')->view(['label' => 'hidden'])
      : [];
    $build = $slides ? [[
      '#theme' => 'foster_homepage_carousel',
      '#slides' => $slides,
      '#heading' => !$hero && $host->hasField('field_heading') ? $host->get('field_heading')->value : '',
      '#introduction' => $introduction,
      '#hero' => $hero,
      '#attached' => ['library' => ['cba/site-features']],
    ]] : [];
    $cache->applyTo($build);
    return $build;
  }

}
