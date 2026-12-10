<?php

$databases = [];
$settings['update_free_access'] = FALSE;
$settings['enable_html5_validation'] = FALSE;
$settings['container_yamls'][] = __DIR__ . '/services.yml';
$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];
$settings['entity_update_batch_size'] = 50;
$settings['entity_update_backup'] = TRUE;
$settings['state_cache'] = TRUE;

$is_ddev = getenv('IS_DDEV_PROJECT') === 'true';
if ($is_ddev && is_readable(__DIR__ . '/settings.ddev.php')) {
  require __DIR__ . '/settings.ddev.php';
  $settings['trusted_host_patterns'] = ['^fostercreditcheck\.ddev\.site$'];
}

$settings['config_sync_directory'] = dirname($app_root) . '/config/sync';
$settings['file_private_path'] = dirname($app_root) . '/private/files';

$environment = $is_ddev ? 'local' : getenv('DRUPAL_ENV');
$split_environments = ['local', 'dev', 'stage', 'prod'];
if (in_array($environment, $split_environments, TRUE)) {
  $environment_settings = __DIR__ . "/settings.$environment.php";
  if (is_readable($environment_settings)) {
    require $environment_settings;
  }
}

foreach ($split_environments as $split) {
  $config["config_split.config_split.$split"]['status'] = $environment === $split;
}

if ($environment === 'local') {
  $config['environment_indicator.indicator'] = ($config['environment_indicator.indicator'] ?? []) + [
    'name' => 'Local',
    'bg_color' => '#006400',
    'fg_color' => '#ffffff',
  ];
}
elseif ($environment === 'stage') {
  // An empty reroute address suppresses delivery until a test recipient is set.
  $mail_recipient = trim((string) getenv('DRUPAL_REROUTE_EMAIL_ADDRESS'));
  $config['reroute_email.settings']['address'] =
    filter_var($mail_recipient, FILTER_VALIDATE_EMAIL) !== FALSE ? $mail_recipient : '';
}
