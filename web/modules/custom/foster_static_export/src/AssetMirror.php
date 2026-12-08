<?php

declare(strict_types=1);

namespace Drupal\foster_static_export;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\UriInterface;
use Wikimedia\Minify\CSSMin;
use Wikimedia\Minify\JavaScriptMinifier;
use Wikimedia\Minify\ParseError;

/**
 * Copies public assets and resolves dependencies in stylesheets and icons.
 */
final class AssetMirror {

  private const FOSTER_DOWNLOADS = [
    '/wp-content/uploads/2022/12/Dispute-log.pdf' => 'files/dispute-log.pdf',
    '/wp-content/uploads/2023/05/Achieving-Credit-Strength-Young-People-Toolkit-1.pdf' => 'files/credit-strength-toolkit.pdf',
  ];

  private const TRAINING_DOWNLOADS = [
    '/wp-content/uploads/Credit-and-My-Future_Final.pdf' => 'files/credit-and-my-future.pdf',
    '/wp-content/uploads/How-to-Get-Your-Free-Credit-Report-1.pdf' => 'files/how-to-get-your-free-credit-report.pdf',
    '/wp-content/uploads/Protecting-Your-Identity-1.pdf' => 'files/protecting-your-identity.pdf',
  ];

  private array $files = [];
  private array $downloadRedirects = [];

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly UriInterface $source,
    private readonly UriInterface $publicSite,
    private readonly string $output,
  ) {}

  public function page(string $path): string {
    return $this->fetch($this->source->withPath($path));
  }

  public function isLocal(UriInterface $url): bool {
    return $this->matchesSite($url, $this->source) || $this->matchesSite($url, $this->publicSite);
  }

  public function isLegacyDocument(UriInterface $url): bool {
    return $this->legacyDestination($url) !== NULL;
  }

  public function downloadRedirects(): array {
    return $this->downloadRedirects;
  }

  public function isPublicAsset(UriInterface $url): bool {
    $path = rawurldecode($url->getPath());
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return $this->isLocal($url)
      && (bool) preg_match('#^/(?:core|themes|modules|libraries|sites/default/files)/#', $path)
      && !preg_match('#(?:^|/)\.|[\\\\\x00-\x1f]#', $path)
      && in_array($extension, ['avif', 'css', 'gif', 'ico', 'jpeg', 'jpg', 'js', 'json', 'mp3', 'mp4', 'pdf', 'png', 'svg', 'ttf', 'webm', 'webp', 'woff', 'woff2', 'xml'], TRUE);
  }

  public function copy(UriInterface $url): string {
    $download = $this->legacyDestination($url);
    if ($download === NULL && !$this->isPublicAsset($url)) {
      throw new \RuntimeException('The export cannot copy this asset: ' . $url->getPath());
    }

    $path = $url->getPath();
    if ($download !== NULL && $this->matchesSite($url, $this->publicSite)) {
      $this->downloadRedirects[$path] = '/' . $download;
    }
    $name = basename(rawurldecode($path));
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $key = $download === NULL ? $path : $download;
    if ($download === NULL && !preg_match('/^(?:css|js)_[A-Za-z0-9_-]+\.(?:css|js)$/', $name)) {
      $key .= '?' . $url->getQuery();
    }
    if (isset($this->files[$key])) {
      return $this->files[$key];
    }

    $directory = $extension === 'pdf' ? 'files/' : 'assets/';
    $file = $download ?? $directory . substr(hash('sha256', $key), 0, 12) . '-' . preg_replace('/[^a-zA-Z0-9._-]/', '-', $name);
    $this->files[$key] = $file;
    $link = $download === NULL ? $this->source->withPath($path)->withQuery($url->getQuery()) : $url;
    $data = ($download === NULL ? NULL : $this->previousPdf($file, ltrim($path, '/'))) ?? $this->fetch($link);
    if ($extension === 'pdf' && !str_starts_with($data, '%PDF-')) {
      throw new \RuntimeException('The original download is not a PDF: ' . $path);
    }

    $relative = fn (string $reference): string => $this->assetReference($reference, $link, 'assets/');
    if ($extension === 'css') {
      $data = $this->rewriteCss($data, $relative);
    }
    elseif ($name === 'manifest.json') {
      $manifest = json_decode($data, TRUE, 512, JSON_THROW_ON_ERROR);
      $manifest['start_url'] = '../';
      $manifest['scope'] = '../';
      foreach ($manifest['icons'] ?? [] as $index => $icon) {
        $manifest['icons'][$index]['src'] = $relative($this->iconSource($icon['src'], $path));
      }
      $data = json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }
    elseif ($name === 'browserconfig.xml') {
      $data = preg_replace_callback('/\bsrc="([^"]+)"/', fn (array $match): string => 'src="' . $relative($this->iconSource($match[1], $path)) . '"', $data);
    }

    $this->write($file, $data);
    return $file;
  }

  public function assetReference(string $reference, UriInterface $base, string $directory): string {
    if ($reference === '' || str_starts_with($reference, '#') || str_starts_with($reference, 'data:')) {
      return $reference;
    }
    $url = UriResolver::resolve($base, new Uri($reference));
    if (!$this->isLocal($url) && !$this->isLegacyDocument($url)) {
      return $reference;
    }
    $file = self::relative($directory, $this->copy($url));
    return $url->getFragment() === '' ? $file : $file . '#' . $url->getFragment();
  }

  public function rewriteCss(string $content, callable $reference): string {
    $content = preg_replace_callback('~url\(\s*(?:(["\'])(.*?)\1|([^)]*))\s*\)~is', static function (array $match) use ($reference): string {
      $url = $match[2] !== '' ? $match[2] : trim($match[3] ?? '');
      $replacement = $reference($url);
      return $replacement === $url ? $match[0] : 'url("' . $replacement . '")';
    }, $content);
    return preg_replace_callback('~(@import\s+)(["\'])(.*?)\2~is', static function (array $match) use ($reference): string {
      return $match[1] . $match[2] . $reference($match[3]) . $match[2];
    }, $content);
  }

  public function write(string $file, string $contents): void {
    $extension = pathinfo($file, PATHINFO_EXTENSION);
    if (in_array($extension, ['css', 'js'], TRUE) && !str_ends_with($file, '.min.' . $extension)) {
      $contents = $this->minify($contents, $file, $extension);
    }
    $target = $this->output . '/' . $file;
    $parent = dirname($target);
    if (!is_dir($parent) && !mkdir($parent, 0755, TRUE) && !is_dir($parent)) {
      throw new \RuntimeException('Could not create the export directory for ' . $file);
    }
    if (file_put_contents($target, $contents) !== strlen($contents)) {
      throw new \RuntimeException('Could not write ' . $file);
    }
  }

  private function minify(string $contents, string $file, string $extension): string {
    $minified = $extension === 'css'
      ? CSSMin::minify($contents)
      : JavaScriptMinifier::minify($contents, static function (ParseError $error) use ($file): void {
        throw new \RuntimeException(sprintf('Could not minify %s at byte %d: %s', $file, $error->getOffset(), $error->getMessage()));
      });

    preg_match_all('~/\*[\s\S]*?\*/~', $contents, $comments);
    foreach ($comments[0] as $comment) {
      if (preg_match('/^\/\*!|@license\b|@preserve\b|\bcopyright\b/i', $comment) && !str_contains($minified, $comment)) {
        $minified .= "\n" . $comment;
      }
    }
    return strlen($minified) < strlen($contents) ? $minified : $contents;
  }

  public static function relative(string $fromDirectory, string $target): string {
    return (str_repeat('../', substr_count($fromDirectory, '/')) . $target) ?: './';
  }

  private function legacyDestination(UriInterface $url): ?string {
    $path = $url->getPath();
    if ($this->matchesSite($url, $this->publicSite)
        && preg_match('#^/wp-content/uploads/(\d{4}/\d{2}/[A-Za-z0-9._-]+\.pdf)$#i', $path, $matches)) {
      return self::FOSTER_DOWNLOADS[$path] ?? 'files/' . $matches[1];
    }
    if ($url->getScheme() === 'https' && $url->getHost() === 'cbatraininginstitute.org' && $url->getPort() === NULL) {
      return self::TRAINING_DOWNLOADS[$path] ?? NULL;
    }
    return NULL;
  }

  private function previousPdf(string $file, string $oldFile): ?string {
    $previous = dirname($this->output) . '/static/';
    foreach ([$file, $oldFile] as $candidate) {
      $cached = realpath($previous . $candidate);
      if ($cached && str_starts_with($cached, $previous) && is_file($cached)) {
        $data = file_get_contents($cached);
        if ($data !== FALSE && str_starts_with($data, '%PDF-')) {
          return $data;
        }
      }
    }
    return NULL;
  }

  private function matchesSite(UriInterface $url, UriInterface $site): bool {
    return in_array($url->getScheme(), ['http', 'https'], TRUE)
      && preg_replace('/^www\./i', '', $url->getHost()) === preg_replace('/^www\./i', '', $site->getHost())
      && $url->getPort() === $site->getPort();
  }

  private function fetch(UriInterface $url): string {
    $options = ['allow_redirects' => FALSE, 'cookies' => FALSE, 'connect_timeout' => 5, 'timeout' => 20];
    $endpoint = $url->withFragment('');
    if ($this->matchesSite($url, $this->source) && getenv('IS_DDEV_PROJECT') === 'true') {
      $endpoint = $endpoint->withScheme('http')->withHost('127.0.0.1')->withPort(NULL);
      $options['headers'] = ['Host' => $this->source->getHost(), 'X-Forwarded-Proto' => $this->source->getScheme()];
      $options['proxy'] = '';
    }
    $response = $this->httpClient->request('GET', $endpoint, $options);
    if ($response->getStatusCode() !== 200) {
      throw new \RuntimeException('Unexpected response while exporting ' . $url->getPath());
    }
    return (string) $response->getBody();
  }

  private function iconSource(string $reference, string $assetPath): string {
    return preg_match('#^/[A-Za-z0-9._-]+$#', $reference) ? dirname($assetPath) . $reference : $reference;
  }

}
