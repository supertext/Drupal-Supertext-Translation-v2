<?php

/**
 * @file
 * Demo settings: everything comes from the environment (see docs/DEVELOPER.md).
 */

$url = parse_url((string) getenv('DATABASE_URL'));
$databases['default']['default'] = [
  'driver' => 'mysql',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
  'host' => $url['host'] ?? 'localhost',
  'port' => $url['port'] ?? 3306,
  'username' => urldecode($url['user'] ?? ''),
  'password' => urldecode($url['pass'] ?? ''),
  'database' => getenv('DRUPAL_DB_NAME') ?: (ltrim($url['path'] ?? '', '/') ?: 'drupal'),
  'collation' => 'utf8mb4_general_ci',
  // Drush's mysql client verifies the server certificate (Railway's MySQL is
  // self-signed); PHP's own connection doesn't use TLS here.
  'pdo' => [
    (defined('Pdo\\Mysql::ATTR_SSL_VERIFY_SERVER_CERT') ? \Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT : \PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT) => FALSE,
  ],
  'init_commands' => [
    'isolation_level' => 'SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED',
  ],
];

// DRUPAL_HASH_SALT (a long random value in the hosting platform's variables) keeps sessions and the
// encrypted Supertext webhook secret valid across redeploys. Without it the salt is derived from
// DATABASE_URL (the entrypoint warns).
$settings['hash_salt'] = getenv('DRUPAL_HASH_SALT') ?: hash('sha256', 'tmgmt-supertext-v2-demo:' . getenv('DATABASE_URL'));
$settings['config_sync_directory'] = '/opt/drupal/config/sync';
$settings['file_private_path'] = '/opt/drupal/private';
$settings['update_free_access'] = FALSE;
$settings['skip_permissions_hardening'] = TRUE;

// Railway terminates TLS in a proxy in front of the container.
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = [$_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'];
// The demo's own address (Railway sets RAILWAY_PUBLIC_DOMAIN), else any host.
$settings['trusted_host_patterns'] = getenv('RAILWAY_PUBLIC_DOMAIN')
  ? ['^' . preg_quote((string) getenv('RAILWAY_PUBLIC_DOMAIN')) . '$', '^localhost$', '^127\\.0\\.0\\.1$']
  : ['.*'];

// The container is rebuilt on every deploy: no module installs from the UI.
$settings['allow_authorize_operations'] = FALSE;
