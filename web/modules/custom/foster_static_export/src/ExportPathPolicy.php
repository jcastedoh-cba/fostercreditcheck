<?php

declare(strict_types=1);

namespace Drupal\foster_static_export;

use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Routing\RouteProviderInterface;

/**
 * Keeps Drupal administration and account paths out of the static site.
 */
final class ExportPathPolicy {

  private array $private = [];

  public function __construct(
    private readonly PathValidatorInterface $pathValidator,
    private readonly RouteProviderInterface $routes,
  ) {}

  public function isPrivate(string $path): bool {
    $path = '/' . trim(rawurldecode($path), '/');
    if (preg_match('~^/(?:admin|user|login|logout|register|batch|devel|session|system|oauth|jsonapi|node/add|node/\d+/(?:edit|delete|revisions)|update\.php|core/install\.php)(?:/|$)~i', $path)) {
      return TRUE;
    }

    return $this->private[$path] ??= $this->isPrivateRoute($path);
  }

  private function isPrivateRoute(string $path): bool {
    $url = $this->pathValidator->getUrlIfValidWithoutAccessCheck($path);
    if (!$url || !$url->isRouted()) {
      return FALSE;
    }

    $route = $url->getRouteName();
    return str_starts_with($route, 'user.')
      || str_starts_with($route, 'entity.user.')
      || (bool) $this->routes->getRouteByName($route)->getOption('_admin_route');
  }

}
