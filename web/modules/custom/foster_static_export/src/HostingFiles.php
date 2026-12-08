<?php

declare(strict_types=1);

namespace Drupal\foster_static_export;

use Drupal\Component\Utility\Html;
use GuzzleHttp\Psr7\Uri;

/**
 * Writes the public error and crawler files and describes how to serve them.
 */
final class HostingFiles {

  private const ERRORS = [
    400 => ['Request unavailable', 'The site could not open this request.'],
    403 => ['Access restricted', 'This page is unavailable to visitors.'],
    404 => ['Page not found', 'The page you were looking for may have moved.'],
    500 => ['Something went wrong', 'Please try again in a moment.'],
    503 => ['Site temporarily unavailable', 'Please check back in a few minutes.'],
  ];

  public static function write(AssetMirror $assets, Uri $public, array $pages, string $icons): void {
    $assets->write('favicon.png', file_get_contents($icons . '/foster-favicon.png'));
    $assets->write('favicon.ico', file_get_contents($icons . '/favicon.ico'));
    $sitemap = new \XMLWriter();
    $sitemap->openMemory();
    $sitemap->setIndent(TRUE);
    $sitemap->startDocument('1.0', 'UTF-8');
    $sitemap->startElementNs(NULL, 'urlset', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    foreach ($pages as $directory) {
      $sitemap->startElement('url');
      $sitemap->writeElement('loc', (string) $public->withPath('/' . $directory));
      $sitemap->endElement();
    }
    $sitemap->endDocument();
    $assets->write('sitemap.xml', $sitemap->outputMemory());
    $assets->write('robots.txt', "User-agent: *\nDisallow:\n\nSitemap: " . $public->withPath('/sitemap.xml') . "\n");

    foreach (self::ERRORS as $status => [$title, $message]) {
      $assets->write($status . '.html', self::errorPage($title, $message));
    }
  }

  public static function errorResponses(): array {
    return [
      400 => '400.html',
      403 => '403.html',
      404 => '404.html',
      405 => '400.html',
      414 => '400.html',
      416 => '400.html',
      500 => '500.html',
      501 => '500.html',
      502 => '500.html',
      503 => '503.html',
      504 => '500.html',
    ];
  }

  public static function objectMetadata(string $path, int $size): array {
    $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
      'html' => 'text/html; charset=utf-8',
      'css' => 'text/css; charset=utf-8',
      'js' => 'text/javascript; charset=utf-8',
      'json' => 'application/json; charset=utf-8',
      'xml' => 'application/xml; charset=utf-8',
      'txt' => 'text/plain; charset=utf-8',
      'ico' => 'image/x-icon',
      'svg' => 'image/svg+xml',
      'jpeg', 'jpg' => 'image/jpeg',
      'avif', 'gif', 'png', 'webp' => 'image/' . pathinfo($path, PATHINFO_EXTENSION),
      'woff', 'woff2', 'ttf' => 'font/' . pathinfo($path, PATHINFO_EXTENSION),
      'pdf' => 'application/pdf',
      'mp3' => 'audio/mpeg',
      'mp4', 'webm' => 'video/' . pathinfo($path, PATHINFO_EXTENSION),
      default => 'application/octet-stream',
    };
    $ttl = match (TRUE) {
      in_array($path, self::errorResponses(), TRUE), str_ends_with($path, '.json') => 0,
      (bool) preg_match('#^assets/[a-f0-9]{12}-#', $path) => 86400,
      str_starts_with($path, 'files/'), in_array($path, ['favicon.png', 'favicon.ico'], TRUE) => 3600,
      default => 300,
    };
    return [
      'content_type' => $type,
      'cache_control' => 'public, max-age=' . $ttl . ($ttl === 0 ? ', must-revalidate' : ''),
      'size' => $size,
    ];
  }

  private static function errorPage(string $title, string $message): string {
    $title = Html::escape($title);
    $message = Html::escape($message);
    return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$title} | Foster Credit Check</title>
<base href="/">
<script>if(location.hostname.endsWith('.ddev.site')&&location.pathname.startsWith('/static/'))document.querySelector('base').href='/static/';</script>
<link rel="icon" href="favicon.png" type="image/png">
<style>
body{margin:0;background:#eff2f5;color:#123256;font:1rem/1.6 system-ui,sans-serif}
main{box-sizing:border-box;max-width:40rem;margin:clamp(2rem,10vh,7rem) auto;padding:clamp(1.5rem,6vw,3rem);background:white;border-top:.3rem solid #c58900;border-radius:.5rem}
p{margin:.75rem 0}h1{font-size:clamp(1.75rem,6vw,2.5rem);line-height:1.2;margin:1rem 0}
nav{display:flex;flex-wrap:wrap;gap:1rem;margin-top:1.5rem}nav a{padding:.55rem 1rem;background:#0b537e;color:white;border-radius:.25rem;text-decoration:none}
nav a:hover,nav a:focus-visible{text-decoration:underline}
</style>
</head>
<body>
<main>
<p>Foster Credit Check</p>
<h1>{$title}</h1>
<p>{$message}</p>
<nav aria-label="Continue browsing"><a href="./">Home</a><a href="search/">Search</a></nav>
</main>
</body>
</html>

HTML;
  }

}
