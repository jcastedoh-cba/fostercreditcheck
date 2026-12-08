<?php

declare(strict_types=1);

namespace Drupal\foster_static_export;

use Drupal\Component\Utility\Html;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Masterminds\HTML5;
use Psr\Http\Message\UriInterface;

/**
 * Makes anonymous Drupal markup portable across static hosts and subfolders.
 */
final class PageTransformer {

  private readonly HTML5 $parser;

  public function __construct(
    private readonly AssetMirror $assets,
    private readonly UriInterface $source,
    private readonly UriInterface $publicSite,
    private readonly array $routes,
    private readonly ExportPathPolicy $pathPolicy,
    private readonly string $measurementId,
  ) {
    $this->parser = new HTML5(['disable_html_ns' => TRUE]);
  }

  public function page(string $html, string $path, string $directory, ?string $title = NULL): array {
    $base = $this->source->withPath($path);
    $dom = $this->parser->loadHTML($html);
    $xpath = new \DOMXPath($dom);
    $main = $xpath->query('//main[@id="main-content"]')->item(0);
    if (!$main || $xpath->query('//*[@id="toolbar-administration"]')->length > 0) {
      throw new \RuntimeException('Expected a public Foster page at ' . $path);
    }
    $record = NULL;
    if ($title !== NULL) {
      $text = array_map(
        static fn (\DOMNode $node): string => $node->textContent,
        iterator_to_array($xpath->query('.//text()[not(ancestor::script or ancestor::style)]', $main)),
      );
      $record = [
        'title' => $this->normalizeText($title),
        'path' => $directory,
        'text' => $this->normalizeText(implode(' ', $text)),
      ];
    }

    foreach ($xpath->query('//*[contains(concat(" ", @class, " "), " cba-header__actions ") or @data-cba-mobile-actions]') as $actions) {
      $actions->parentNode->removeChild($actions);
    }
    foreach ($xpath->query('//a[@href] | //area[@href]') as $link) {
      $href = $link->getAttribute('href');
      if ($this->isPrivateLink($href, $path)) {
        $link->removeAttribute('href');
      }
      else {
        $link->setAttribute('href', $this->navigation($href, $base, $directory));
      }
    }
    foreach ($xpath->query('//form') as $form) {
      if ($form->getAttribute('role') !== 'search') {
        throw new \RuntimeException('An interactive Drupal form needs a static equivalent on ' . $path);
      }
      $form->setAttribute('action', AssetMirror::relative($directory, 'search/'));
      $form->setAttribute('method', 'get');
      foreach ($xpath->query('.//input[@type="hidden"]', $form) as $input) {
        $input->parentNode->removeChild($input);
      }
      foreach ($xpath->query('.//*[@name="op"]', $form) as $submit) {
        $submit->removeAttribute('name');
      }
    }
    foreach ($xpath->query('//*[@src or @poster or @srcset or @style]') as $element) {
      foreach (['src', 'poster'] as $attribute) {
        if ($element->hasAttribute($attribute)) {
          $element->setAttribute($attribute, $this->assets->assetReference($element->getAttribute($attribute), $base, $directory));
        }
      }
      if ($element->hasAttribute('srcset')) {
        $srcset = preg_replace_callback('/(^|,\s*)([^\s,]+)(?=\s|,|$)/', function (array $match) use ($base, $directory): string {
          return $match[1] . $this->assets->assetReference($match[2], $base, $directory);
        }, $element->getAttribute('srcset'));
        $element->setAttribute('srcset', $srcset);
      }
      if ($element->hasAttribute('style')) {
        $element->setAttribute('style', $this->css($element->getAttribute('style'), $base, $directory));
      }
    }
    foreach ($xpath->query('//style') as $style) {
      $style->textContent = $this->css($style->textContent, $base, $directory);
    }
    foreach ($xpath->query('//head/link[@href]') as $link) {
      $rel = $link->getAttribute('rel');
      $target = $link->getAttribute('href');
      $replacement = in_array($rel, ['canonical', 'shortlink', 'alternate'], TRUE)
        ? $this->publicReference($target, $base, $directory)
        : $this->assets->assetReference($target, $base, $directory);
      $link->setAttribute('href', $replacement);
    }
    foreach ($xpath->query('//head/meta[@content]') as $meta) {
      $property = $meta->getAttribute('property') ?: $meta->getAttribute('name');
      if (strtolower($property) === 'generator') {
        $meta->parentNode->removeChild($meta);
      }
      elseif (in_array(strtolower($property), ['msapplication-config', 'msapplication-tileimage'], TRUE)) {
        $meta->setAttribute('content', $this->assets->assetReference($meta->getAttribute('content'), $base, $directory));
      }
      elseif (preg_match('/^(?:og|twitter):(?:url|image(?::(?:url|secure_url))?)$/D', $property)) {
        $meta->setAttribute('content', $this->publicReference($meta->getAttribute('content'), $base, $directory));
      }
    }
    foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
      $structured = json_decode($script->textContent, TRUE, 512, JSON_THROW_ON_ERROR);
      array_walk_recursive($structured, function (mixed &$value) use ($base, $directory): void {
        if (is_string($value) && preg_match('#^https?://#', $value)) {
          $value = $this->publicReference($value, $base, $directory);
        }
      });
      $script->textContent = json_encode($structured, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    foreach ($xpath->query('//script[@data-drupal-selector="drupal-settings-json"]') as $script) {
      $settings = json_decode($script->textContent, TRUE, 512, JSON_THROW_ON_ERROR);
      $settings['path']['baseUrl'] = AssetMirror::relative($directory, '');
      $script->textContent = json_encode($settings, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    if ($directory === 'search/') {
      $this->enableStaticSearch($dom, $xpath, $directory);
    }
    $head = $dom->getElementsByTagName('head')->item(0);
    if ($title === NULL) {
      $robots = $dom->createElement('meta');
      $robots->setAttribute('name', 'robots');
      $robots->setAttribute('content', 'noindex');
      $head->appendChild($robots);
    }
    if ($this->measurementId !== '') {
      $analytics = $dom->createElement('script');
      $analytics->setAttribute('src', AssetMirror::relative($directory, 'assets/analytics.js'));
      $analytics->setAttribute('defer', '');
      $analytics->setAttribute('data-analytics-origin', rtrim((string) $this->publicSite, '/'));
      $analytics->setAttribute('data-measurement-id', $this->measurementId);
      $head->appendChild($analytics);
    }
    $indexable = !preg_match('/\b(?:noindex|none)\b/i', $xpath->evaluate('string(//head/meta[translate(@name, "ROBOTS", "robots")="robots"]/@content)'));
    foreach ($xpath->query('//comment()') as $comment) {
      $comment->parentNode->removeChild($comment);
    }
    foreach ($xpath->query('//text()[not(normalize-space()) and not(ancestor::pre or ancestor::textarea or ancestor::script or ancestor::style or ancestor::template or ancestor::svg or ancestor::math)]') as $space) {
      // Keep one separator so inline elements still have spaces between them.
      $space->nodeValue = ' ';
    }
    return [trim($this->parser->saveHTML($dom)) . "\n", $record, $indexable];
  }

  public function isPrivateLink(string $reference, string $pagePath): bool {
    if ($reference === '' || str_starts_with($reference, '#')) {
      return FALSE;
    }
    $url = UriResolver::resolve($this->source->withPath($pagePath), new Uri($reference));
    return $this->assets->isLocal($url) && $this->pathPolicy->isPrivate($url->getPath());
  }

  public function redirectLocation(string $path, string $target): string {
    $base = $this->source->withPath($path);
    if (!in_array(UriResolver::resolve($base, new Uri($target))->getScheme(), ['http', 'https'], TRUE)) {
      throw new \RuntimeException('Unsupported static redirect destination for ' . $path);
    }
    $destination = $this->navigation($target, $base, '');
    return (string) UriResolver::resolve(new Uri('/'), new Uri($destination));
  }

  public function redirect(string $location, string $directory): string {
    $destination = str_starts_with($location, '/') && !str_starts_with($location, '//')
      ? AssetMirror::relative($directory, ltrim($location, '/'))
      : $location;
    $escaped = Html::escape($destination);
    $literal = json_encode($destination, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
      . '<title>Page moved</title><noscript><meta http-equiv="refresh" content="0; url=' . $escaped . '"></noscript></head>'
      . '<body><p><a href="' . $escaped . '">Continue to the new page</a></p>'
      . '<script>const destination = new URL(' . $literal . ', location.href);'
      . 'for (const [key, value] of new URLSearchParams(location.search)) { if (!destination.searchParams.has(key)) destination.searchParams.append(key, value); }'
      . 'if (!destination.hash) destination.hash = location.hash; location.replace(destination.href);</script></body></html>' . "\n";
  }

  private function enableStaticSearch(\DOMDocument $dom, \DOMXPath $xpath, string $directory): void {
    $results = $xpath->query('//*[contains(concat(" ", @class, " "), " cba-resource-search__results ")]')->item(0);
    $form = $xpath->query('//form[@id="search-form"]')->item(0);
    if (!$results || !$form) {
      throw new \RuntimeException('The source search page is missing its form or results container.');
    }
    $results->setAttribute('data-static-search-results', '');
    $results->setAttribute('aria-live', 'polite');
    $clear = $dom->createElement('a', 'Clear search');
    $clear->setAttribute('href', './');
    $clear->setAttribute('class', 'cba-search-form__clear');
    $clear->setAttribute('data-static-search-clear', '');
    $clear->setAttribute('hidden', '');
    $form->appendChild($clear);
    foreach (['search-index.js', 'search.js'] as $file) {
      $script = $dom->createElement('script');
      $script->setAttribute('src', AssetMirror::relative($directory, 'assets/' . $file));
      $script->setAttribute('defer', '');
      $dom->getElementsByTagName('body')->item(0)->appendChild($script);
    }
  }

  private function navigation(string $reference, UriInterface $base, string $directory): string {
    if ($reference === '' || str_starts_with($reference, '#')) {
      return $reference;
    }
    $url = UriResolver::resolve($base, new Uri($reference));
    if ($this->assets->isLegacyDocument($url) || $this->assets->isPublicAsset($url)) {
      return $this->assets->assetReference($reference, $base, $directory);
    }
    if (!$this->assets->isLocal($url)) {
      return $reference;
    }
    $path = rtrim($url->getPath(), '/') ?: '/';
    if (!isset($this->routes[$path])) {
      throw new \RuntimeException('A public page links to an unexported path: ' . $path);
    }
    $query = $url->getQuery() === '' ? '' : '?' . $url->getQuery();
    $fragment = $url->getFragment() === '' ? '' : '#' . $url->getFragment();
    return AssetMirror::relative($directory, $this->routes[$path]) . $query . $fragment;
  }

  private function publicReference(string $reference, UriInterface $base, string $directory): string {
    $url = UriResolver::resolve($base, new Uri($reference));
    if (!$this->assets->isLocal($url) && !$this->assets->isLegacyDocument($url)) {
      return $reference;
    }
    return (string) UriResolver::resolve($this->publicSite->withPath('/' . $directory), new Uri($this->navigation($reference, $base, $directory)));
  }

  private function css(string $css, UriInterface $base, string $directory): string {
    return $this->assets->rewriteCss($css, fn (string $url): string => $this->assets->assetReference($url, $base, $directory));
  }

  private function normalizeText(string $text): string {
    return trim(preg_replace('/\s+/u', ' ', $text));
  }

}
