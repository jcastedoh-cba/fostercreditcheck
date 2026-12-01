<?php

/**
 * @file
 * Theme settings for the CBA Drupal Bootstrap subtheme.
 */

use Drupal\Core\Form\FormStateInterface;

require_once __DIR__ . '/includes/site-navigation.inc';

/**
 * Implements hook_form_system_theme_settings_alter().
 */
function cba_form_system_theme_settings_alter(array &$form, FormStateInterface $form_state, $form_id = NULL) {
  $form['cba_navigation'] = [
    '#type' => 'details',
    '#title' => t('CBA site navigation'),
    '#open' => TRUE,
  ];
  $options = ['auto' => t('Detect from the site domain')];
  foreach (cba_site_navigation_sites() as $key => $site) {
    $options[$key] = t($site['label']);
  }
  $form['cba_navigation']['cba_current_site'] = [
    '#type' => 'select',
    '#title' => t('Current CBA site'),
    '#default_value' => theme_get_setting('cba_current_site', 'cba') ?: 'auto',
    '#options' => $options,
    '#description' => t('Hide this site from the top utility menu without deleting its link. Choose a site explicitly for local/staging domains and for CBA Fund, which shares the main CBA domain. Other links keep their existing order.'),
  ];

  $form['cba_footer'] = [
    '#type' => 'details',
    '#title' => t('CBA footer'),
    '#open' => TRUE,
  ];

  $form['cba_footer']['cba_footer_variant'] = [
    '#type' => 'select',
    '#title' => t('Footer variation'),
    '#default_value' => theme_get_setting('cba_footer_variant') ?: 'main',
    '#options' => [
      'main' => t('Main CBA footer'),
      'microsite' => t('Microsite footer'),
    ],
    '#description' => t('Use Main CBA footer for creditbuildersalliance.org. Use Microsite footer for related sites such as Foster Credit Check and Rent Reporting Center.'),
  ];
}
