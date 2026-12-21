<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Api;

use Drupal\tmgmt_supertext_v2\PluginHealth\CallableKeyChecker;
use Drupal\tmgmt_supertext_v2\PluginHealth\InstallationReporter;
use Drupal\tmgmt_supertext_v2\PluginHealth\KeyCheck;
use Drupal\tmgmt_supertext_v2\PluginHealth\PingResponse;
use Drupal\tmgmt_supertext_v2\PluginHealth\ReporterResult;
use Drupal\tmgmt_supertext_v2\PluginHealth\ReporterState;
use Drupal\tmgmt_supertext_v2\Sdk\Supertext;
use Drupal\tmgmt_supertext_v2\Sdk\V2\Client;
use Drupal\tmgmt_supertext_v2\Sdk\V2\Protocol;

/**
 * Version reports to Supertext Plugin Health, the automatic API key check and the ping
 * (Commando-Center-Supertext-Translation → docs/DEVELOPER.md → Report protocol). The protocol is
 * Supertext Plugin Health's InstallationReporter (src/PluginHealth) with the SDK's API v2 key check
 * (`GET account`); this class loads the reporter's state, runs one action and stores the new state.
 * Nothing here ever throws: reporting must never break a save or a translation.
 *
 * No Drupal dependencies (Service\ReportingService gives it Drupal's values and storage).
 */
final class Reporting {

  public const PLUGIN_NAME = TranslationDocument::PLUGIN;
  /** The plugin's slug for Supertext Plugin Health: its GitHub repository name in lower case (integrations-demo-assets → DEMOS.md). */
  public const PLUGIN_SLUG = 'drupal-supertext-translation-v2';

  public const SYSTEM_NAME = 'Drupal';

  /** @var callable(string, string, array<string, string>, ?string, float): array{status: int, body: string, headers?: array<string, string>} */
  private $transport;

  /** @var callable(): ?string */
  private $load;

  /** @var callable(string): void */
  private $save;

  /** @var (callable(): float)|null */
  private $now;

  /**
   * @param bool $enabled the setting (SUPERTEXT_VERSION_REPORTS on the server wins, see enabled())
   * @param string|null $siteUrl the site's base URL; NULL: nothing is reported (the key check still runs)
   * @param callable $transport HTTP (see Transport)
   * @param callable(): ?string $load the stored state (JSON)
   * @param callable(string): void $save stores the state (JSON)
   * @param string|null $reportUrl tests: Plugin Health's address (default: SUPERTEXT_REPORT_URL, else Plugin Health's own)
   */
  public function __construct(
    private readonly bool $enabled,
    private readonly ?string $siteUrl,
    private readonly string $pluginVersion,
    private readonly ?string $systemVersion,
    private readonly ?string $callbackUrl,
    private readonly string $apiBaseUrl,
    callable $transport,
    callable $load,
    callable $save,
    private readonly ?string $reportUrl = NULL,
    ?callable $now = NULL,
  ) {
    $this->transport = $transport;
    $this->load = $load;
    $this->save = $save;
    $this->now = $now;
  }

  /** Whether reports are on: SUPERTEXT_VERSION_REPORTS (0/false/off/no or 1/true/on/yes) wins over the setting. */
  public static function enabled(bool $setting): bool {
    return InstallationReporter::reportsEnabled($setting);
  }

  /** Whether SUPERTEXT_VERSION_REPORTS on this server overrides the setting. */
  public static function forcedByEnvironment(): bool {
    return !InstallationReporter::reportsEnabled(TRUE) || InstallationReporter::reportsEnabled(FALSE);
  }

  public static function ping(?string $challenge, bool $enabled): PingResponse {
    return InstallationReporter::pingResponse($challenge, self::PLUGIN_SLUG, $enabled);
  }

  public function afterSettingsSaved(#[\SensitiveParameter] string|array $apiKeys): ?ReporterResult {
    return $this->run(static fn (InstallationReporter $r, ReporterState $s) => $r->afterSettingsSaved($s, $apiKeys));
  }

  public function onRequest(#[\SensitiveParameter] string|array $apiKeys): ?ReporterResult {
    return $this->run(static fn (InstallationReporter $r, ReporterState $s) => $r->onRequest($s, $apiKeys));
  }

  public function authenticationFailed(#[\SensitiveParameter] string|array $apiKeys, int $httpStatus = 401): ?ReporterResult {
    return $this->run(static fn (InstallationReporter $r, ReporterState $s) => $r->authenticationFailed($s, $apiKeys, $httpStatus));
  }

  public function testConnection(#[\SensitiveParameter] string|array $apiKeys): ?ReporterResult {
    return $this->run(static fn (InstallationReporter $r, ReporterState $s) => $r->testConnection($s, $apiKeys));
  }

  public function reportCheck(): ?ReporterResult {
    return $this->run(static fn (InstallationReporter $r, ReporterState $s) => $r->reportCheck($s));
  }

  /**
   * *Send configuration to Supertext*: the installed modules and the language mapping in one
   * `extensions` report, now, but only while reports are on.
   *
   * @param list<array{name: string, version?: string, active?: bool, type?: string}> $extensions
   * @param list<array{code: string, supertext: ?string}> $languages
   */
  public function sendConfiguration(array $extensions, array $languages): ?ReporterResult {
    return $this->run(fn (InstallationReporter $r, ReporterState $s) => $this->reporter(static fn (): array => $languages)->sendExtensions($s, $extensions));
  }

  public function state(): ReporterState {
    try {
      return ReporterState::from(($this->load)());
    }
    catch (\Throwable) {
      return ReporterState::empty();
    }
  }

  public function lastCheck(): ?KeyCheck {
    return $this->state()->keyCheck;
  }

  /** @param (callable(): iterable<mixed>)|null $languages */
  public function reporter(?callable $languages = NULL): InstallationReporter {
    $baseUrl = $this->apiBaseUrl;
    $userAgent = self::PLUGIN_NAME . '/' . $this->pluginVersion;
    $transport = new Transport($this->transport);
    $now = $this->now;
    return new InstallationReporter(
      enabled: $this->enabled && $this->siteUrl !== NULL,
      siteUrl: $this->siteUrl ?? '',
      pluginName: self::PLUGIN_SLUG,
      pluginVersion: $this->pluginVersion,
      systemName: self::SYSTEM_NAME,
      keyChecker: new CallableKeyChecker(
        static fn (string $key) => (new Client($key, $baseUrl, userAgent: $userAgent, transport: $transport, now: $now))->checkApiKey(),
        [Protocol::class, 'apiKeyFingerprint'],
      ),
      systemVersion: $this->systemVersion,
      sdkVersion: Supertext::SDK_VERSION,
      callbackUrl: $this->callbackUrl,
      reportUrl: $this->reportUrl,
      transport: new ReportTransport($this->transport),
      now: $this->now,
      languages: $languages,
    );
  }

  /** @param \Closure(InstallationReporter, ReporterState): ReporterResult $action */
  private function run(\Closure $action): ?ReporterResult {
    try {
      $result = $action($this->reporter(), $this->state());
    }
    catch (\Throwable) {
      return NULL;
    }
    try {
      ($this->save)((string) json_encode($result->state, JSON_UNESCAPED_SLASHES));
    }
    catch (\Throwable) {
      // Not stored: next time again.
    }
    return $result;
  }

}
