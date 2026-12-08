<?php

/**
 * @file
 * Seeds the Foster footer menus and editable CBA theme blocks.
 */

use Drupal\block\Entity\Block;
use Drupal\block_content\Entity\BlockContent;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\system\Entity\Menu;

$footer_menus = [
  'footer_about' => [
    'label' => 'CBA Websites',
    'links' => [
      1 => ['Credit Builders Alliance®', 'https://www.creditbuildersalliance.org/about-cba/'],
      2 => ['Training Institute', 'https://cbatraininginstitute.org/'],
      3 => ['Rent Reporting Center', 'https://rentreportingcenter.org/'],
      4 => ['CBA Fund', 'https://creditbuildersalliance.org/cba-services/cba-fund/'],
    ],
  ],
  'footer_members' => [
    'label' => 'Policies and Notifications',
    'links' => [
      5 => ['Privacy Policy', 'internal:/privacy-policy'],
      6 => ['Data Security Commitment', 'https://www.creditbuildersalliance.org/about-cba/data-security-commitment/'],
      7 => ['Resources', 'internal:/resources'],
      8 => ['CBA Newsletter Signup', 'https://creditbuildersalliance.org/cba-newsletter/'],
    ],
  ],
];

$footer_entities = \Drupal::entityTypeManager();
$footer_link_storage = $footer_entities->getStorage('menu_link_content');
$footer_uuid = static fn (int $id): string => sprintf('13a97b46-58d0-46b0-8f53-%012d', $id);
$footer_place = static function (string $id, string $region, string $plugin, int $weight, array $settings): void {
  if (!Block::load($id)) {
    Block::create([
      'id' => $id,
      'theme' => 'cba',
      'region' => $region,
      'plugin' => $plugin,
      'weight' => $weight,
      'status' => TRUE,
      'visibility' => [],
      'settings' => ['id' => $plugin] + $settings,
    ])->save();
  }
};

foreach ($footer_menus as $menu_id => $menu) {
  if (!Menu::load($menu_id)) {
    Menu::create(['id' => $menu_id, 'label' => $menu['label']])->save();
  }

  $weight = 0;
  foreach ($menu['links'] as $id => [$title, $uri]) {
    $uuid = $footer_uuid($id);
    $existing_links = $footer_link_storage->loadByProperties(['uuid' => $uuid]);
    $link = reset($existing_links);
    if (!$link) {
      MenuLinkContent::create([
        'uuid' => $uuid,
        'title' => $title,
        'menu_name' => $menu_id,
        'link' => ['uri' => $uri],
        'weight' => $weight,
      ])->save();
    }
    elseif ((str_starts_with($uri, 'internal:') && $link->get('link')->uri === 'https://www.fostercreditcheck.org' . substr($uri, strlen('internal:')) . '/')
      || ($id === 5 && in_array($link->get('link')->uri, ['internal:/privacy-policy-2', 'https://www.fostercreditcheck.org/privacy-policy-2/'], TRUE))
      || ($id === 8 && in_array($link->get('link')->uri, ['internal:/newsletter', 'https://www.fostercreditcheck.org/newsletter/'], TRUE))) {
      $link->get('link')->first()->set('uri', $uri);
      $link->save();
    }
    $weight++;
  }

  $footer_place('cba_' . $menu_id, $menu_id, 'system_menu_block:' . $menu_id, 0, [
    'label' => $menu['label'],
    'label_display' => '1',
    'provider' => 'system',
    'level' => 1,
    'depth' => 1,
    'expand_all_items' => FALSE,
  ]);
}

$contact_links = '<p><a href="https://creditbuildersalliance.org/about-cba/contact-us/">Contact Us</a><br>'
  . '<a href="https://creditbuildersalliance.org/feedback/">Feedback</a></p>';
$footer_blocks = [
  'brand' => [11, 'footer_brand', 0, 'Footer brand', '0', <<<'HTML'
<p class="cba-footer-brand"><img src="/themes/custom/cba/assets/images/cba-footer-logo.png" alt="Credit Builders Alliance"></p>
HTML
  ],
  'mission' => [12, 'footer_bottom', -20, 'CBA mission', '0', <<<'HTML'
<p>Credit Builders Alliance is a national nonprofit network that helps community organizations connect people with poor or limited credit to the financial mainstream by building credit.</p>
HTML
  ],
  'contact' => [13, 'footer_contact', 0, 'Contact', '1', <<<'HTML'
<p><strong>Credit Builders Alliance<sup>®</sup></strong><br>1701 K Street NW, Suite 1000<br>Washington, DC 20006</p>
<p><a href="tel:+12027309390">202-730-9390</a><br><a href="mailto:info@creditbuildersalliance.org">info@creditbuildersalliance.org</a></p>
HTML
    . "\n" . $contact_links,
  ],
  'social' => [14, 'footer_social', 0, 'Footer social links', '0', <<<'HTML'
<p class="cba-footer-social"><a class="cba-footer-social__link" href="https://www.linkedin.com/company/creditbuildersalliance" aria-label="Connect on LinkedIn"><span class="cba-footer-social__icon cba-footer-social__icon--linkedin" aria-hidden="true">in</span></a><a class="cba-footer-social__link" href="mailto:info@creditbuildersalliance.org" aria-label="Email Credit Builders Alliance"><span class="cba-footer-social__icon cba-footer-social__icon--email" aria-hidden="true">✉</span></a></p>
HTML
  ],
  'disclaimer' => [15, 'footer_bottom', -10, 'Foster Credit Check disclaimer', '0', <<<'HTML'
<p style="text-align: start; margin-bottom: 1rem;"><strong>Disclaimer:</strong> This website is intended for general education and informational purposes only and should not be regarded as legal advice or a legal opinion. Every effort has been made to ensure that the information provided is up-to-date, however it is not intended to be a full and exhaustive explanation or representation of the foster care credit check process, nor should it be used to replace the advice of your own legal counsel for any specific situation. This information may include links or references to third-party resources or content. We do not endorse the third-party or guarantee the accuracy of this third-party information. CBA is not a CRA (Consumer Reporting Agency).</p>
HTML
  ],
  'copyright' => [16, 'footer_bottom', 0, 'Footer copyright', '0', <<<'HTML'
<p>© 2026 CBA - Foster Credit Check. All Rights Reserved.</p>
HTML
  ],
  'sponsor' => [18, 'footer_brand', -10, 'Footer sponsor acknowledgment', '0', <<<'HTML'
<p class="foster-footer-sponsor"><span>Support provided by:</span><img src="/modules/custom/foster_homepage/assets/experian-logo.png" alt="Experian" width="438" height="150" loading="lazy"></p>
HTML
  ],
];

$footer_content_storage = $footer_entities->getStorage('block_content');
foreach ($footer_blocks as $block_id => [$id, , , $label, , $body]) {
  $uuid = $footer_uuid($id);
  $existing_blocks = $footer_content_storage->loadByProperties(['uuid' => $uuid]);
  $block = reset($existing_blocks);
  if (!$block) {
    BlockContent::create([
      'uuid' => $uuid,
      'type' => 'basic',
      'info' => $label,
      'reusable' => TRUE,
      'status' => TRUE,
      'body' => ['value' => $body, 'format' => 'full_html'],
    ])->save();
  }
  elseif ($block_id === 'contact' && ($body_item = $block->get('body')->first())) {
    $updated = str_replace(
      [
        '<p><a href="/feedback">Feedback</a></p>',
        '<p><a href="https://www.fostercreditcheck.org/feedback/">Feedback</a></p>',
        '<p><a href="https://creditbuildersalliance.org/about-cba/contact-us/">Contact Us</a></p>',
      ],
      $contact_links,
      $body_item->value,
    );
    if ($updated !== $body_item->value) {
      $body_item->set('value', $updated);
      $block->setNewRevision(TRUE);
      $block->save();
    }
  }
}

\Drupal::service('plugin.manager.block')->clearCachedDefinitions();
foreach ($footer_blocks as $block_id => [$id, $region, $weight, $label, $label_display]) {
  $footer_place('cba_footer_' . $block_id, $region, 'block_content:' . $footer_uuid($id), $weight, [
    'label' => $label,
    'label_display' => $label_display,
    'provider' => 'block_content',
    'status' => TRUE,
    'view_mode' => 'full',
  ]);
}
