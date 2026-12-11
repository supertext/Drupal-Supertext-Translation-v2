<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Plugin\tmgmt\Translator;

use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\tmgmt\Attribute\TranslatorPlugin;
use Drupal\tmgmt\ContinuousTranslatorInterface;
use Drupal\tmgmt\JobInterface;
use Drupal\tmgmt\Translator\AvailableResult;
use Drupal\tmgmt\TranslatorInterface;
use Drupal\tmgmt\TranslatorPluginBase;
use Drupal\tmgmt_supertext_v2\Api\Languages;
use Drupal\tmgmt_supertext_v2\Service\Jobs;
use Drupal\tmgmt_supertext_v2\Service\Settings;
use Drupal\tmgmt_supertext_v2\SupertextTranslatorUi;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The Supertext provider: AI translation, Verification and Optimisation through the Supertext API v2.
 */
#[TranslatorPlugin(
  id: 'supertext_v2',
  label: new TranslatableMarkup('Supertext'),
  description: new TranslatableMarkup('AI translation by Supertext, optionally with an expert review: a Supertext expert checks and corrects the translation, with a briefing also improves it.'),
  default_settings: [
    'api_key' => '',
    'environment' => 'live',
  ],
  ui: SupertextTranslatorUi::class,
  logo: 'icons/supertext.svg',
)]
final class SupertextTranslator extends TranslatorPluginBase implements ContainerFactoryPluginInterface, ContinuousTranslatorInterface {

  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected Jobs $jobs, protected LanguageManagerInterface $languageManager) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('tmgmt_supertext_v2.jobs'), $container->get('language_manager'));
  }

  public function checkAvailable(TranslatorInterface $translator) {
    if (Settings::apiKey($translator) !== '') {
      return AvailableResult::yes();
    }
    return AvailableResult::no(new TranslatableMarkup('@translator has no Supertext API key yet. Please <a href=:configured>enter it</a>.', [
      '@translator' => $translator->label(),
      ':configured' => $translator->toUrl()->toString(),
    ]));
  }

  public function requestTranslation(JobInterface $job) {
    $this->jobs->submitJob($job);
  }

  public function requestJobItemsTranslation(array $job_items) {
    $this->jobs->submitItems(array_values($job_items));
  }

  public function abortTranslation(JobInterface $job) {
    return $this->jobs->abort($job);
  }

  public function hasCheckoutSettings(JobInterface $job) {
    return TRUE;
  }

  /**
   * Supertext's target codes; TMGMT maps each Drupal language to one of them.
   */
  public function getSupportedRemoteLanguages(TranslatorInterface $translator) {
    return Languages::options();
  }

  /**
   * The suggested mapping: the exact Supertext code of a Drupal language (`de-ch` → `de-CH`), else
   * Supertext's default for the language (`de` → `de-DE`, `en` → `en-US`, `fr` → `fr-FR`).
   */
  public function getDefaultRemoteLanguagesMappings() {
    $out = [];
    foreach (array_keys($this->languageManager->getLanguages()) as $langcode) {
      $code = Languages::suggest($langcode);
      if ($code !== NULL) {
        $out[$langcode] = $code;
      }
    }
    return $out;
  }

  /**
   * The remote target codes for a remote source code: every Supertext target in another language
   * (TMGMT maps them back to the site's languages).
   */
  public function getSupportedTargetLanguages(TranslatorInterface $translator, $source_language) {
    try {
      $source = Languages::source((string) $source_language);
    }
    catch (\Throwable) {
      return [];
    }
    $out = [];
    foreach (array_keys(Languages::options()) as $code) {
      if (strtolower(explode('-', $code)[0]) !== $source) {
        $out[$code] = $code;
      }
    }
    return $out;
  }

}
