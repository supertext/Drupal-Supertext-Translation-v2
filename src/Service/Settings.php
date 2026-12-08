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
 * The server's environment overrides: the key variables (KEY_VARIABLES, by the provider's Supertext API)
 * when a provider has no key, SUPERTEXT_API_URL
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

  /**
   * Server variables that can hold the key, in order, by the provider's Supertext API. The names say
   * which API the key is for, as in the other plugins' demos (SUPERTEXT_API_KEY_V2,
   * SUPERTEXT_API_KEY_V2_STAGING); SUPERTEXT_API_KEY still works for the live API.
   */
  public const KEY_VARIABLES = [
    'live' => ['SUPERTEXT_API_KEY_V2', 'SUPERTEXT_API_KEY'],
    'staging' => ['SUPERTEXT_API_KEY_V2_STAGING'],
    'testing' => ['SUPERTEXT_API_KEY_V2_TESTING'],
  ];

  /** The provider's workspace key (`st_live_…`), else the server's for its Supertext API (see KEY_VARIABLES). */
  public static function apiKey(TranslatorInterface $translator): string {
    $key = self::cleanKey((string) $translator->getSetting('api_key'));
    return $key !== '' ? $key : self::environmentKey(self::environment($translator))[1];
  }

  /** The provider's Supertext API: live, staging or testing. */
  public static function environment(?TranslatorInterface $translator): string {
    $environment = (string) $translator?->getSetting('environment');
    return isset(self::BASE_URLS[$environment]) ? $environment : 'live';
  }

  /**
   * The key from the server's environment for a Supertext API, and the variable it came from.
   *
   * @return array{0: ?string, 1: string} [variable name or NULL, key or '']
   */
  public static function environmentKey(string $environment = 'live'): array {
    foreach (self::KEY_VARIABLES[$environment] ?? self::KEY_VARIABLES['live'] as $name) {
      $key = self::cleanKey((string) getenv($name));
      if ($key !== '') {
        return [$name, $key];
      }
    }
    return [NULL, ''];
  }

  /** A pasted key without a `Bearer ` prefix or spaces. */
  public static function cleanKey(string $key): string {
    return trim((string) preg_replace('/^\s*Bearer\s+/i', '', $key));
  }

  public static function keyFromEnvironment(TranslatorInterface $translator): bool {
    return self::cleanKey((string) $translator->getSetting('api_key')) === '' && self::environmentKey(self::environment($translator))[1] !== '';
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
