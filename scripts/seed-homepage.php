<?php

/**
 * @file
 * Adds the initial Foster Credit Check pages and navigation.
 */

use Drupal\Component\Utility\Html;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\media\Entity\Media;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;

$homepage_uuid = '0c0ff1ec-f6c3-4b5f-ada7-72d2e99eddf1';
$asset_directory = __DIR__ . '/../web/modules/custom/foster_homepage/assets';
$public_site = 'https://www.fostercreditcheck.org';
$node_storage = \Drupal::entityTypeManager()->getStorage('node');
$existing = $node_storage->loadByProperties(['uuid' => $homepage_uuid]);

if (!$existing) {
  $site_config = \Drupal::configFactory()->getEditable('system.site');
  if (!in_array($site_config->get('page.front'), ['/node', '/home'], TRUE) || \Drupal::service('path_alias.manager')->getPathByAlias('/home') !== '/home') {
    throw new RuntimeException('The homepage is already assigned. Preserve it before running the seed.');
  }

  $dir = 'public://foster-homepage';
  if (!\Drupal::service('file_system')->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY)) {
    throw new RuntimeException('Could not create the homepage media directory.');
  }
  $image_path = $asset_directory . '/foster-hero.png';
  $image_uri = $dir . '/foster-hero.png';
  $image_size = getimagesize($image_path);
  if (!$image_size) {
    throw new RuntimeException('The homepage hero asset is invalid.');
  }
  $files = \Drupal::entityTypeManager()->getStorage('file')->loadByProperties(['uri' => $image_uri]);
  $file = reset($files);
  if (!$file) {
    $file = \Drupal::service('file.repository')->writeData(file_get_contents($image_path), $image_uri, FileExists::Error);
  }
  $media = Media::create([
    'bundle' => 'image',
    'name' => 'Foster Credit Check homepage hero',
    'status' => TRUE,
    'uid' => 1,
    'field_media_image' => [
      'target_id' => $file->id(),
      'alt' => 'A group of young people sitting together.',
      'width' => $image_size[0],
      'height' => $image_size[1],
    ],
  ]);
  $media->save();

  $item = static function (string $title, string $body, ?array $link = NULL): Paragraph {
    $values = [
      'type' => 'item',
      'field_heading' => $title,
      'field_body' => ['value' => '<p>' . $body . '</p>', 'format' => 'basic_html'],
    ];
    if ($link) {
      $values['field_cta'] = ['uri' => $link[0], 'title' => $link[1]];
    }
    return Paragraph::create($values);
  };
  $section = static function (string $type, array $items, array $values = []): Paragraph {
    return Paragraph::create([
      'type' => $type,
      'field_item' => array_map(static fn (Paragraph $item): array => ['entity' => $item], $items),
    ] + $values);
  };

  $hero = $item('Foster Credit Check', 'Helping you navigate the federal credit check mandate for youth in foster care.');
  $hero->set('field_media', ['target_id' => $media->id()]);

  $intro = $section('rich_text', [
    $item('Start with a credit report review', 'Credit checks can help caseworkers spot errors and possible identity theft before young people leave foster care. How to request a report depends on the young person’s age and your agency’s arrangements.', ['internal:/credit-check-steps', 'Review the credit check steps']),
  ]);
  $ages = $section('accordion', [
    $item('Under 14 years old', 'Ask your agency how it handles requests for younger children and where to get help if you suspect identity theft.'),
    $item('Ages 14 to 17', 'Start with your agency’s process. The credit reporting agencies have channels for authorized child welfare staff.', ['internal:/connect-with-cras', 'Connect with the credit bureaus']),
    $item('Age 18 and older', 'Young adults can request their own credit reports. A caseworker can help them review the results and identify next steps.', ['https://www.annualcreditreport.com/', 'Request a credit report']),
  ]);
  $steps = $section('slideshow', [
    $item('Review', 'Discuss the sections of the credit report together and flag entries that do not look familiar.', ['internal:/credit-check-steps', 'Credit report review']),
    $item('Inventory', 'Keep a list of incorrect or disputed items so you can track each one.', [$public_site . '/wp-content/uploads/2022/12/Dispute-log.pdf', 'Download the dispute log (PDF)']),
    $item('Identify', 'Determine whether the issue appears to be a reporting error or a sign of identity theft.', ['internal:/identity-theft', 'Identity theft resources']),
    $item('Work with the young person', 'Help them dispute inaccurate information and follow up on any suspected identity theft.', ['internal:/disputes', 'Dispute an error']),
  ], ['field_heading' => 'What if there’s a problem?']);
  $resources = $section('hero_banner', [
    $item('Resources for caseworkers and young people', 'Find credit education tools, guidance on protecting credit, and resources for young people preparing for adulthood.', ['internal:/resources', 'Explore resources']),
  ], ['field_banner_background' => 'blue']);

  $homepage = Node::create([
    'type' => 'page',
    'uuid' => $homepage_uuid,
    'title' => 'Foster Credit Check',
    'status' => TRUE,
    'uid' => 1,
    'path' => ['alias' => '/home', 'pathauto' => 0],
    'field_home_hero' => ['entity' => $hero],
    'field_content_sections' => array_map(static fn (Paragraph $section): array => ['entity' => $section], [$intro, $ages, $steps, $resources]),
  ]);
  $homepage->save();
  $site_config->set('page.front', '/home')->save();
}

$guides = [
  'credit-check-steps' => [
    'Credit Report Review',
    'The guide explains how to read a minor’s credit report. It covers personal details, account history, public records, and credit inquiries.',
    'Use the original guide to identify unfamiliar accounts, spot errors, and find links for disputing information or getting identity theft help.',
  ],
  'identity-theft' => [
    'Identity Theft',
    'The guide covers signs that someone may have used a young person’s identity or credit accounts without permission.',
    'The original guide brings together reporting resources, dispute information, fraud alerts, credit freezes, and privacy tips for handling sensitive documents.',
  ],
  'disputes' => [
    'Disputes',
    'The disputes guide helps caseworkers and young people find the right process when a credit report contains incorrect information.',
    'The original guide links to sample dispute letters, explains which documents may be needed, and lists credit bureau contacts for disputes involving minors and young adults.',
  ],
  'credit-freezes' => [
    'Credit Freezes',
    'A credit freeze limits access to a credit report. This guide introduces freezes and where to find instructions for placing or lifting one.',
    'The original guide organizes Equifax, Experian, and TransUnion resources by age group so caseworkers and young adults can find the relevant instructions.',
  ],
  'resources' => [
    'Resources',
    'Browse resources for caseworkers and young people in foster care, including credit education, identity protection, and tools for reviewing credit reports.',
    'The original resource directory includes the CBA toolkit, materials from public agencies, and links to credit education for young people preparing for adulthood.',
  ],
  'connect-with-cras' => [
    'Connect with the Credit Bureaus',
    'This guide connects child welfare staff with Equifax, Experian, and TransUnion for questions about foster youth credit reports.',
    'The original guide lists the bureau contacts and covers agency arrangements, caseworker access, and options for sending individual or batch requests.',
  ],
];

$aliases = \Drupal::service('path_alias.manager');
$sequence = 1;
foreach ($guides as $slug => [$title, $overview, $contents]) {
  $uuid = sprintf('a8bfe5d1-7432-42a8-ad81-%012d', $sequence++);
  $alias = '/' . $slug;
  if ($node_storage->loadByProperties(['uuid' => $uuid]) || $aliases->getPathByAlias($alias) !== $alias) {
    continue;
  }
  $source = Html::escape($public_site . $alias . '/');
  $body = '<p>' . Html::escape($overview) . '</p>'
    . '<p>' . Html::escape($contents) . '</p>'
    . '<p><a href="' . $source . '">Read the full Foster Credit Check guide</a></p>';
  Node::create([
    'type' => 'page',
    'uuid' => $uuid,
    'title' => $title,
    'status' => TRUE,
    'uid' => 1,
    'path' => ['alias' => $alias, 'pathauto' => 0],
    'body' => ['value' => $body, 'format' => 'basic_html'],
  ])->save();
}

$navigation = [
  'main' => [
    1 => ['Credit Report Review', 'internal:/credit-check-steps', 0],
    2 => ['Identity Theft', 'internal:/identity-theft', 1],
    3 => ['Disputes', 'internal:/disputes', 2],
    4 => ['Credit Freezes', 'internal:/credit-freezes', 3],
    5 => ['Resources', 'internal:/resources', 4],
    6 => ['Connect with the Credit Bureaus', 'internal:/connect-with-cras', 5],
  ],
  'utility-menu' => [
    7 => ['Credit Builders Alliance', 'https://creditbuildersalliance.org/', 0],
    8 => ['Training Institute', 'https://cbatraininginstitute.org/', 1],
    9 => ['CBA Fund', 'https://creditbuildersalliance.org/cba-services/cba-fund/', 2],
    10 => ['Rent Reporting Center', 'https://rentreportingcenter.org/', 3],
    12 => ['Find a Member', 'https://www.creditbuildersalliance.org/find-a-member', 4],
    13 => ['Pay Your Invoice', 'https://creditbuildersalliance.org/pay-your-invoice/', 5],
    14 => ['Marketplace', 'https://creditbuildersalliance.org/cba-marketplace/', 6],
  ],
];

$pending_pages = [
  '27166177-cbc4-4884-bc2c-e953b33d4a81' => ['Privacy Policy', '/privacy-policy-2'],
  '300e7ca1-bee3-4304-b67b-18db83e4e7fd' => ['CBA Newsletter Signup', '/newsletter'],
  '229fb4c5-2311-45d8-92b6-00707ccd1d1e' => ['Feedback', '/feedback'],
  '386df0e5-c8e5-4cbb-8519-4c02efc84fff' => ['Thank You for Your Feedback', '/feedback-thank-you'],
];
foreach ($pending_pages as $uuid => [$title, $alias]) {
  if (!$node_storage->loadByProperties(['uuid' => $uuid]) && $aliases->getPathByAlias($alias) === $alias) {
    Node::create([
      'type' => 'page',
      'uuid' => $uuid,
      'title' => $title,
      'status' => TRUE,
      'uid' => 1,
      'path' => ['alias' => $alias, 'pathauto' => 0],
    ])->save();
  }
}

$local_guide_links = [];
foreach ($navigation['main'] as [, $uri]) {
  $local_guide_links[$public_site . substr($uri, strlen('internal:')) . '/'] = $uri;
}

// Update existing homepage links while preserving the original revisions.
if ($existing) {
  $homepage = reset($existing);
  $homepage_changed = FALSE;
  foreach ($homepage->get('field_content_sections') as $section_reference) {
    $section = $section_reference->entity;
    if (!$section?->hasField('field_item')) {
      continue;
    }

    $section_changed = FALSE;
    foreach ($section->get('field_item') as $item_reference) {
      $item = $item_reference->entity;
      $cta = $item?->hasField('field_cta') ? $item->get('field_cta')->first() : NULL;
      $local_uri = $local_guide_links[$cta?->uri ?? ''] ?? NULL;
      if ($local_uri === NULL) {
        continue;
      }

      $cta->set('uri', $local_uri);
      $item->setNewRevision(TRUE);
      $item->save();
      $item_reference->target_revision_id = $item->getRevisionId();
      $section_changed = TRUE;
    }

    if ($section_changed) {
      $section->setNewRevision(TRUE);
      $section->save();
      $section_reference->target_revision_id = $section->getRevisionId();
      $homepage_changed = TRUE;
    }
  }

  if ($homepage_changed) {
    $homepage->setNewRevision(TRUE);
    $homepage->setRevisionLogMessage('Point homepage guide links to local pages.');
    $homepage->save();
  }
}

$menu_links = \Drupal::entityTypeManager()->getStorage('menu_link_content');
$menu_uuid = static fn (int $id): string => sprintf('fc52f21b-9356-4810-8d96-%012d', $id);
foreach ($navigation as $menu => $links) {
  foreach ($links as $id => [$title, $uri, $weight]) {
    $uuid = $menu_uuid($id);
    $existing_links = $menu_links->loadByProperties(['uuid' => $uuid, 'menu_name' => $menu]);
    $link = reset($existing_links);
    if (!$link) {
      MenuLinkContent::create([
        'uuid' => $uuid,
        'title' => $title,
        'link' => ['uri' => $uri],
        'menu_name' => $menu,
        'weight' => $weight,
      ])->save();
    }
    elseif ($menu === 'main' && ($local_guide_links[$link->get('link')->uri] ?? NULL) === $uri) {
      $link->get('link')->first()->set('uri', $uri);
      $link->save();
    }
    elseif ($menu === 'utility-menu' && $link->label() === $title && $link->get('link')->uri === $uri) {
      if ((int) $link->getWeight() !== $weight || !$link->isEnabled()) {
        $link->set('weight', $weight)->set('enabled', TRUE)->save();
      }
    }
  }
}

// Keep the earlier Foster-specific LinkedIn seed out of the shared utility bar.
$links = $menu_links->loadByProperties(['uuid' => $menu_uuid(11), 'menu_name' => 'utility-menu']);
$link = reset($links);
if ($link && $link->isEnabled() && $link->label() === 'LinkedIn' && $link->get('link')->uri === 'https://www.linkedin.com/company/creditbuildersalliance') {
  $link->set('enabled', FALSE)->save();
}

require __DIR__ . '/style-homepage.php';

$search = \Drupal::entityTypeManager()->getStorage('search_page')->load('node_search');
if ($search?->status()) {
  $search->getPlugin()->updateIndex();
}

require __DIR__ . '/seed-footer.php';
