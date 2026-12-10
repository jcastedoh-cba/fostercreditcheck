<?php

declare(strict_types=1);

namespace Drupal\foster_homepage\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\foster_homepage\Controller\ContentSearchController;
use Symfony\Component\Routing\RouteCollection;

/**
 * Applies the Foster layout to the content search routes.
 */
final class SearchRouteSubscriber extends RouteSubscriberBase {

  protected function alterRoutes(RouteCollection $collection): void {
    $default = $collection->get('search.view');
    $content = $collection->get('search.view_node_search');
    if (!$content) {
      return;
    }

    $controller = ContentSearchController::class . '::view';
    $content->setDefault('_controller', $controller);
    $content->setOption('_foster_content_search', TRUE);
    if ($default && $default->getDefault('entity') === 'node_search') {
      $default->setDefault('_controller', $controller);
      $default->setOption('_foster_content_search', TRUE);
    }

    if ($help = $collection->get('search.help_node_search')) {
      $help->setDefault('_controller', ContentSearchController::class . '::searchHelp');
      $help->setOption('_foster_content_search', TRUE);
    }
  }

}
