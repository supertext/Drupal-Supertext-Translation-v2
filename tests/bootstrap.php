<?php

/**
 * @file
 * Bootstrap for the module's unit tests without Drupal: the CMS-free classes in src/Api and the
 * bundled SDK and Plugin Health copies (under Drupal's own test runner, Drupal autoloads them).
 */

declare(strict_types=1);

$autoload = getenv('PHPUNIT_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoload)) {
  require_once $autoload;
}

spl_autoload_register(static function (string $class): void {
  $prefix = 'Drupal\\tmgmt_supertext_v2\\';
  if (str_starts_with($class, $prefix)) {
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
      require $file;
    }
  }
});
