<?php

/**
 * Fixture settings.php whose host is already reachable from the host machine.
 *
 * resolveDynamicPort() must return early here without shelling out.
 */

$databases['default']['default'] = [
  'driver' => 'mysql',
  'host' => '127.0.0.1',
  'port' => '3306',
  'database' => 'drupal',
  'username' => 'drupal',
  'password' => 'drupal',
  'prefix' => '',
];

$settings['hash_salt'] = 'fixture';
