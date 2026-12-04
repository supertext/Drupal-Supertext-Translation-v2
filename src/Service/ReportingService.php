<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\Core\DestructableInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\tmgmt\TranslatorInterface;
use Drupal\tmgmt_supertext_v2\Api\Languages;
use Drupal\tmgmt_supertext_v2\Api\Reporting;
use Drupal\tmgmt_supertext_v2\PluginHealth\KeyCheck;
use Drupal\tmgmt_supertext_v2\PluginHealth\ReporterResult;

/**
 * Supertext Plugin Health on Drupal: version reports, the automatic key check and *Send configuration
 * to Supertext*. The reporter's state is kept in State (`tmgmt_supertext_v2.reporter`). Reports on
 * ordinary requests run once per request, after the response was sent (needs_destruction).
 */
final class ReportingService implements DestructableInterface {

  public const STATE = 'tmgmt_supertext_v2.reporter';

  private bool $pending = FALSE;

  public function __construct(
    private readonly Settings $settings,
    private readonly ClientFactory $clients,
    private readonly StateInterface $state,
    private readonly ModuleExtensionList $moduleList,
    private readonly LanguageManagerInterface $languageManager,
  ) {}

  public function reporting(): Reporting {
    $siteUrl = NULL;
    $callbackUrl = NULL;
    try {
      $base = $this->settings->callbackBase();
      $siteUrl = $base !== '' ? $base : rtrim(Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(), '/');
      $callbackUrl = $base !== '' ? $base . '/supertext-translation/ping' : Url::fromRoute('tmgmt_supertext_v2.ping', [], ['absolute' => TRUE])->toString();
      if (str_starts_with($siteUrl, 'http://default')) {
        // Drush without --uri: no real address.
        $siteUrl = NULL;
      }
    }
    catch (\Throwable) {
      // No request (e.g. some CLI runs): nothing is reported, the key check still runs.
    }
    $report = trim((string) getenv('SUPERTEXT_REPORT_URL'));
    return new Reporting(
      enabled: Reporting::enabled($this->settings->versionReports()),
      siteUrl: $siteUrl,
      pluginVersion: $this->settings->moduleVersion(),
      systemVersion: \Drupal::VERSION,
      callbackUrl: $callbackUrl,
      apiBaseUrl: Settings::baseUrl($this->firstTranslator()),
      transport: $this->clients->send(...),
      load: fn (): ?string => $this->state->get(self::STATE),
      save: fn (string $json) => $this->state->set(self::STATE, $json),
      reportUrl: $report !== '' ? $report : NULL,
    );
  }

  public function afterSettingsSaved(): ?ReporterResult {
    return $this->reporting()->afterSettingsSaved($this->keys());
  }

  public function testConnection(): ?ReporterResult {
    return $this->reporting()->testConnection($this->keys());
  }

  /** Runs the reporter's `onRequest` once, after this request's response was sent. */
  public function onRequest(): void {
    $this->pending = TRUE;
  }

  public function authenticationFailed(?int $status = 401): void {
    $this->pending = FALSE;
    $this->reporting()->authenticationFailed($this->keys(), $status ?? 401);
  }

  private function firstTranslator(): ?TranslatorInterface {
    $translators = $this->settings->translators();
    return $translators !== [] ? reset($translators) : NULL;
  }

  /** @return list<string>|string the API keys of the Supertext providers ('' without any) */
  private function keys(): array|string {
    $keys = $this->settings->apiKeys();
    return match (count($keys)) {
      0 => '',
      1 => $keys[0],
      default => $keys,
    };
  }

  public function lastCheck(): ?KeyCheck {
    return $this->reporting()->lastCheck();
  }

  /**
   * *Send configuration to Supertext*: the installed modules (core and this module left out) and the
   * language mapping.
   */
  public function sendConfiguration(): ?ReporterResult {
    $extensions = [];
    // Installed modules only (Drupal has no installed-but-disabled state), core and this module left out.
    foreach ($this->moduleList->getAllInstalledInfo() as $name => $info) {
      $path = $this->moduleList->getPath((string) $name);
      if ($name === 'tmgmt_supertext_v2' || ($info['package'] ?? '') === 'Core' || str_starts_with($path, 'core/')) {
        continue;
      }
      $extensions[] = [
        'name' => (string) $name,
        'version' => (string) ($info['version'] ?? ''),
        'active' => TRUE,
        'type' => 'module',
      ];
    }
    $languages = [];
    $translator = $this->firstTranslator();
    foreach ($this->languageManager->getLanguages() as $language) {
      $remote = $translator?->mapToRemoteLanguage($language->getId());
      $languages[] = ['code' => $language->getId(), 'supertext' => is_string($remote) && Languages::isTarget($remote) ? Languages::target($remote) : NULL];
    }
    return $this->reporting()->sendConfiguration($extensions, $languages);
  }

  public function destruct(): void {
    if ($this->pending) {
      $this->pending = FALSE;
      $this->reporting()->onRequest($this->keys());
    }
  }

}
