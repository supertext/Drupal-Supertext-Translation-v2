<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\tmgmt\TranslatorInterface;

/**
 * Settings of the Supertext providers (each TMGMT provider has its own API key and Supertext API)
 * and the module's own (config `tmgmt_supertext_v2.settings`: callback address, version reports).
 *
 * The server's environment overrides: SUPERTEXT_API_KEY when a provider has no key, SUPERTEXT_API_URL
 * (stand-ins), SUPERTEXT_CALLBACK_URL.
 */
final class Settings {

  /** The plugin id of the TMGMT provider. */
  public const PLUGIN = 'supertext_v2';

  public const SIGNUP_URL = 'https://www.supertext.com/person/en/account/signin';
  public const API_KEY_URL = 'https://www.supertext.com/en/integrations/api';
  public const REPOSITORY_URL = 'https://github.com/supertext/Drupal-Supertext-Translation-v2';

  /** Base URLs of the Supertext API v2 by the provider's `environment` setting. */
  public const BASE_URLS = [
    'live' => 'https://api-platform.supertext.com/v1/',
    'staging' => 'https://api-platform.staging.supertext.com/v1/',
    'testing' => 'https://api-platform.testing.supertext.com/v1/',
  ];

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly ModuleExtensionList $moduleList,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /** The provider's workspace key (`st_live_…`), else SUPERTEXT_API_KEY on the server. */
  public static function apiKey(TranslatorInterface $translator): string {
    $key = self::cleanKey((string) $translator->getSetting('api_key'));
    return $key !== '' ? $key : self::cleanKey((string) getenv('SUPERTEXT_API_KEY'));
  }

  /** A pasted key without a `Bearer ` prefix or spaces. */
  public static function cleanKey(string $key): string {
    return trim((string) preg_replace('/^\s*Bearer\s+/i', '', $key));
  }

  public static function keyFromEnvironment(TranslatorInterface $translator): bool {
    return self::cleanKey((string) $translator->getSetting('api_key')) === '' && self::cleanKey((string) getenv('SUPERTEXT_API_KEY')) !== '';
  }

  public static function baseUrl(?TranslatorInterface $translator): string {
    $override = trim((string) getenv('SUPERTEXT_API_URL'));
    if ($override !== '') {
      return rtrim($override, '/') . '/';
    }
    return self::BASE_URLS[(string) $translator?->getSetting('environment')] ?? self::BASE_URLS['live'];
  }

  /**
   * The Supertext providers (enabled TMGMT translators with this module's plugin).
   *
   * @return array<string, TranslatorInterface>
   */
  public function translators(): array {
    try {
      $translators = $this->entityTypeManager->getStorage('tmgmt_translator')->loadByProperties(['plugin' => self::PLUGIN]);
    }
    catch (\Throwable) {
      return [];
    }
    return array_filter($translators, static fn ($t) => $t instanceof TranslatorInterface);
  }

  /** @return list<string> the different API keys of the Supertext providers */
  public function apiKeys(): array {
    $keys = [];
    foreach ($this->translators() as $translator) {
      $key = self::apiKey($translator);
      if ($key !== '') {
        $keys[$key] = TRUE;
      }
    }
    return array_keys($keys);
  }

  public function versionReports(): bool {
    return (bool) ($this->configFactory->get('tmgmt_supertext_v2.settings')->get('version_reports') ?? TRUE);
  }

  /** The configured public address for callbacks, '' for the request's address. */
  public function callbackBase(): string {
    $url = trim((string) (getenv('SUPERTEXT_CALLBACK_URL') ?: $this->configFactory->get('tmgmt_supertext_v2.settings')->get('callback_url')));
    return $url === '' ? '' : rtrim($url, '/');
  }

  /** The module's version from its info file (the official version source). */
  public function moduleVersion(): string {
    try {
      $info = $this->moduleList->getExtensionInfo('tmgmt_supertext_v2');
      return (string) ($info['version'] ?? 'dev');
    }
    catch (\Throwable) {
      return 'dev';
    }
  }

}
