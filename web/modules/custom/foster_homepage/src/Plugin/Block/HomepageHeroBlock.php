<?php

declare(strict_types=1);

namespace Drupal\foster_homepage\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\node\NodeInterface;

/**
 * Renders the current Basic Page's hero in the existing CBA hero region.
 */
#[Block(id: 'foster_homepage_hero', admin_label: new TranslatableMarkup('Foster homepage hero'))]
final class HomepageHeroBlock extends BlockBase {

  public function build(): array {
    $node = \Drupal::routeMatch()->getParameter('node');
    if (!$node instanceof NodeInterface || !$node->hasField('field_home_hero')) {
      return [];
    }

    $field = $node->get('field_home_hero');
    $access = $field->access('view', NULL, TRUE);
    $build = $access->isAllowed() && !$field->isEmpty() ? $field->view([
      'type' => 'foster_carousel',
      'label' => 'hidden',
      'settings' => ['hero' => TRUE],
    ]) : [];
    CacheableMetadata::createFromRenderArray($build)
      ->addCacheableDependency($node)
      ->addCacheableDependency($access)
      ->applyTo($build);
    return $build;
  }

  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), ['route']);
  }

}
