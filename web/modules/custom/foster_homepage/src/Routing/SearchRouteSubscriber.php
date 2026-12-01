<?php

declare(strict_types=1);

namespace Drupal\foster_homepage\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Runs the default content search without dropping the CBA form query.
 */
final class SearchRouteSubscriber extends RouteSubscriberBase {

  protected function alterRoutes(RouteCollection $collection): void {
    $default = $collection->get('search.view');
    $content = $collection->get('search.view_node_search');
    if ($default && $content && $default->getDefault('entity') === 'node_search') {
      $default->setDefault('_controller', $content->getDefault('_controller'));
    }
  }

}
