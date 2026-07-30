<?php

/**
 * Fixture settings.php for PdoAdapter tests.
 *
 * The host is the in-container name Lando writes, which is unreachable from the
 * host machine — the case resolveDynamicPort() exists to rewrite.
 */

$databases['default']['default'] = [
  'driver' => 'mysql',
  'host' => 'database',
  'port' => '3306',
  'database' => 'drupal',
  'username' => 'drupal',
  'password' => 'drupal',
  'prefix' => '',
];

$settings['hash_salt'] = 'fixture';

// Mirrors real projects, which include files that may not exist. readCredentials()
// must survive this rather than failing to find credentials.
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
