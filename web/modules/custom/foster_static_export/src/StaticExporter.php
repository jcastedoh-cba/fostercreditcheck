<?php

declare(strict_types=1);

namespace Drupal\foster_static_export;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Routing\RequestContext;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\path_alias\AliasManagerInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Uri;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Builds the public site and refreshes its private database backup.
 */
final class StaticExporter {

  public const BACKUP_FILE = 'backup/latest.sql.gz';

  private const LOCK = 'foster_static_export';
  private const MANIFEST = 'export-manifest.json';

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly AliasManagerInterface $aliases,
    private readonly ClientInterface $httpClient,
    private readonly RequestContext $requestContext,
    private readonly ConfigFactoryInterface $config,
    private readonly LockBackendInterface $lock,
    private readonly ExportPathPolicy $pathPolicy,
    private readonly string $appRoot,
  ) {}

  public function export(): int {
    $run = bin2hex(random_bytes(8));
    if (!$this->lock->acquire(self::LOCK, 900)) {
      return 0;
    }

    $root = dirname($this->appRoot);
    $stage = $root . '/.static-export-' . $run;
    $backupStage = NULL;
    $filesystem = new Filesystem();
    try {
      if (!mkdir($stage, 0755)) {
        throw new \RuntimeException('Could not create the static export workspace.');
      }
      $source = new Uri(getenv('IS_DDEV_PROJECT') === 'true' && getenv('DDEV_PRIMARY_URL')
        ? getenv('DDEV_PRIMARY_URL') : $this->requestContext->getCompleteBaseUrl());
      $settings = $this->config->get('foster_static_export.settings');
      $public = new Uri((string) $settings->get('public_url'));
      foreach ([$source, $public] as $site) {
        if (!in_array($site->getScheme(), ['http', 'https'], TRUE) || $site->getHost() === '' || $site->getUserInfo() !== '' || !in_array($site->getPath(), ['', '/'], TRUE) || $site->getQuery() !== '' || $site->getFragment() !== '') {
          throw new \RuntimeException('The source and public URLs must be site origins.');
        }
      }
      $measurementId = (string) $settings->get('analytics_measurement_id');
      if ($measurementId !== '' && !preg_match('/^G-[A-Z0-9]+$/D', $measurementId)) {
        throw new \RuntimeException('The Google Analytics measurement ID is invalid.');
      }

      [$pages, $routes] = $this->pageRoutes();
      $assets = new AssetMirror($this->httpClient, $source, $public, $stage);
      $transform = new PageTransformer($assets, $source, $public, $routes, $this->pathPolicy, $measurementId);
      $index = [];
      $sitemap = [];
      foreach ($pages as $path => [$directory, $title]) {
        [$html, $record, $indexable] = $transform->page($assets->page($path), $path, $directory, $title);
        $assets->write($directory . 'index.html', $html);
        $index[] = $record;
        if ($indexable) {
          $sitemap[] = $directory;
        }
      }

      foreach (['/search/node' => 'search/', '/search/node/help' => 'search/node/help/'] as $path => $directory) {
        [$html] = $transform->page($assets->page($path), $path, $directory);
        $assets->write($directory . 'index.html', $html);
      }
      $assets->write('assets/search.js', file_get_contents(__DIR__ . '/../js/static-search.js'));
      $assets->write('assets/search-index.js', 'window.fosterSearchIndex = ' . json_encode($index, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . ";\n");
      if ($measurementId !== '') {
        $assets->write('assets/analytics.js', file_get_contents(__DIR__ . '/../js/analytics.js'));
      }
      HostingFiles::write($assets, $public, $sitemap, $this->appRoot . '/themes/custom/cba/assets/icons');
      $this->writeRedirects($assets, $transform, $pages, $routes);

      $files = [];
      $objects = [];
      foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($stage, \FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr($file->getPathname(), strlen($stage) + 1);
        $files[$path] = hash_file('sha256', $file->getPathname());
        $objects[$path] = HostingFiles::objectMetadata($path, $file->getSize());
      }
      ksort($files);
      ksort($objects);
      $assets->write(self::MANIFEST, json_encode([
        'generator' => self::LOCK,
        'pages' => array_keys($pages),
        'sha256' => $files,
        'objects' => $objects,
        'error_responses' => HostingFiles::errorResponses(),
      ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

      $backupStage = $this->createBackupWorkspace($root, $run);
      $archive = $this->dumpDatabase($backupStage, (string) $source);
      $this->replaceOutput($filesystem, $root, $stage, $archive);
      return count($pages);
    }
    finally {
      try {
        $filesystem->remove($backupStage === NULL ? $stage : [$stage, $backupStage]);
      }
      finally {
        $this->lock->release(self::LOCK);
      }
    }
  }

  private function createBackupWorkspace(string $root, string $run): string {
    $directory = dirname($root . '/' . self::BACKUP_FILE);
    if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0700))) {
      throw new \RuntimeException('The database backup must use a real backup directory in the project root.');
    }
    $workspace = $directory . '/.dump-' . $run;
    if (!mkdir($workspace, 0700)) {
      throw new \RuntimeException('Could not create the database backup workspace.');
    }
    return $workspace;
  }

  private function dumpDatabase(string $workspace, string $source): string {
    $dump = $workspace . '/latest.sql';
    $process = new Process([
      dirname($this->appRoot) . '/vendor/bin/drush',
      '--root=' . $this->appRoot,
      '--uri=' . $source,
      '--no-interaction',
      'sql:dump',
      '--gzip',
      '--result-file=' . $dump,
    ], $this->appRoot);
    $process->setTimeout(300);
    $process->disableOutput();
    $process->run();
    $archive = $dump . '.gz';
    if (!$process->isSuccessful() || !is_file($archive) || filesize($archive) <= 20) {
      throw new \RuntimeException('Drush did not create a compressed database backup. Check that the database and dump utilities are available.');
    }
    if (!chmod($archive, 0600)) {
      throw new \RuntimeException('Could not protect the database backup file.');
    }
    return $archive;
  }

  private function pageRoutes(): array {
    $storage = $this->entities->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('type', 'page')->condition('status', 1)->sort('nid')->execute();
    $front = $this->aliases->getPathByAlias((string) $this->config->get('system.site')->get('page.front'));
    $pages = [];
    $routes = ['/search' => 'search/', '/search/node' => 'search/', '/search/node/help' => 'search/node/help/'];
    $anonymous = new AnonymousUserSession();
    foreach ($storage->loadMultiple($ids) as $page) {
      if (!$page->access('view', $anonymous)) {
        continue;
      }
      $nodePath = '/node/' . $page->id();
      $alias = $this->aliases->getAliasByPath($nodePath, $page->language()->getId());
      if ($this->pathPolicy->isPrivate($alias)) {
        continue;
      }
      $path = $nodePath === $front ? '/' : $alias;
      $directory = self::directory($path);
      if (isset($routes[$path])) {
        throw new \RuntimeException('Two public pages use the same export path: ' . $path);
      }
      $pages[$path] = [$directory, $page->label()];
      $routes[$nodePath] = $routes[$alias] = $routes[$path] = $directory;
    }
    if (!isset($pages['/'])) {
      throw new \RuntimeException('Set a published Basic Page as the Drupal homepage before exporting.');
    }
    return [$pages, $routes];
  }

  private function writeRedirects(AssetMirror $assets, PageTransformer $transform, array $pages, array $routes): void {
    $redirects = ['/search/node' => ['/search', 301]];
    foreach ($routes as $path => $directory) {
      if (!isset($pages[$path]) && $directory === '' && !str_starts_with($path, '/node/')) {
        $redirects[$path] = ['/', 301];
      }
    }
    foreach ($this->entities->getStorage('redirect')->loadMultiple() as $redirect) {
      $redirectSource = $redirect->getSource();
      if (empty($redirectSource['path']) || !empty($redirectSource['query'])) {
        continue;
      }
      $source = '/' . trim($redirectSource['path'], '/');
      $target = $redirect->getRedirect()['uri'];
      if (!isset($pages[$source]) && !isset($routes[$source]) && !$this->pathPolicy->isPrivate($source)) {
        $location = str_starts_with($target, 'internal:') ? substr($target, 9) : $target;
        $status = (int) ($redirect->getStatusCode() ?: $this->config->get('redirect.settings')->get('default_status_code'));
        $redirects[$source] = [$location, $status];
      }
    }
    $map = [];
    foreach ($redirects as $path => [$target, $status]) {
      if ($transform->isPrivateLink($target, $path)) {
        continue;
      }
      $directory = self::directory($path);
      $location = $transform->redirectLocation($path, $target);
      $assets->write($directory . 'index.html', $transform->redirect($location, $directory));
      $map[$path] = ['location' => $location, 'status' => $status];
    }
    foreach ($assets->downloadRedirects() as $path => $location) {
      $map[$path] = ['location' => $location, 'status' => 301];
    }
    ksort($map);
    $assets->write('redirects.json', json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
  }

  private static function directory(string $path): string {
    if ($path === '/') {
      return '';
    }
    if (!preg_match('#^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$#D', $path)) {
      throw new \RuntimeException('Unsupported static page path: ' . $path);
    }
    return ltrim($path, '/') . '/';
  }

  private function replaceOutput(Filesystem $filesystem, string $root, string $stage, string $archive): void {
    $target = $root . '/static';
    if (is_link($target)) {
      throw new \RuntimeException('The static output directory must not be a symbolic link.');
    }
    $previous = NULL;
    if (file_exists($target)) {
      $marker = $target . '/' . self::MANIFEST;
      $manifest = is_file($marker) ? json_decode(file_get_contents($marker), TRUE, 512, JSON_THROW_ON_ERROR) : [];
      if (($manifest['generator'] ?? NULL) !== self::LOCK) {
        throw new \RuntimeException('The existing static directory is not an export generated by this module.');
      }
      $previous = $root . '/.static-previous-' . bin2hex(random_bytes(8));
      $filesystem->rename($target, $previous);
    }
    $published = FALSE;
    try {
      $filesystem->rename($stage, $target);
      $published = TRUE;
      $filesystem->rename($archive, $root . '/' . self::BACKUP_FILE, TRUE);
    }
    catch (\Throwable $exception) {
      if ($published) {
        $filesystem->rename($target, $stage);
      }
      if ($previous !== NULL) {
        $filesystem->rename($previous, $target);
      }
      throw $exception;
    }
    if ($previous !== NULL) {
      $filesystem->remove($previous);
    }
  }

}
