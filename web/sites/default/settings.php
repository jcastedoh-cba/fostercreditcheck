<?php

$databases = [];
$settings['update_free_access'] = FALSE;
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
if (in_array($environment, ['local', 'dev', 'stage', 'prod'], TRUE)) {
  $environment_settings = __DIR__ . "/settings.$environment.php";
  if (is_readable($environment_settings)) {
    require $environment_settings;
  }
}
