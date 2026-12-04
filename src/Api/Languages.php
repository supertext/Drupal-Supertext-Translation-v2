<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Api;

use Drupal\tmgmt_supertext_v2\Sdk\V1\Languages as SdkLanguages;
use Drupal\tmgmt_supertext_v2\Sdk\V1\Politeness;
use Drupal\tmgmt_supertext_v2\Sdk\V2\SupertextException;

/**
 * Supertext language codes for TMGMT's remote language mapping. No Drupal dependencies.
 *
 * TMGMT maps each Drupal language to a "remote" language (the provider's *Remote languages mappings*).
 * Supertext wants a bare source (`en`) and a target in its exact form (`de-CH`, `en-US`, `es`), so the
 * mapping holds target codes and the source is the bare language of the mapped code (`de-CH` → `de`).
 */
final class Languages {

  /** The target code to send for a mapped remote language; throws unsupported_language. */
  public static function target(string $remote): string {
    $code = SdkLanguages::matchTarget($remote) ?? SdkLanguages::defaultTarget($remote);
    if ($code === NULL) {
      throw new SupertextException(SupertextException::UNSUPPORTED_LANGUAGE, detail: $remote);
    }
    return $code;
  }

  /** The source code to send (bare language) for a mapped remote language; throws unsupported_language. */
  public static function source(string $remote): string {
    $code = trim($remote) === '' ? NULL : SdkLanguages::matchSource($remote);
    if ($code === NULL) {
      throw new SupertextException(SupertextException::UNSUPPORTED_LANGUAGE, detail: $remote);
    }
    return $code;
  }

  public static function isTarget(string $remote): bool {
    return (SdkLanguages::matchTarget($remote) ?? SdkLanguages::defaultTarget($remote)) !== NULL;
  }

  /** The form of address to send: the wanted one where Supertext offers it for the target, else default. */
  public static function politeness(string $target, string $wanted): string {
    if (!in_array($wanted, Politeness::ALL, TRUE) || $wanted === Politeness::DEFAULT) {
      return Politeness::DEFAULT;
    }
    return SdkLanguages::supportsPoliteness($target) === TRUE ? $wanted : Politeness::DEFAULT;
  }

  public static function supportsPoliteness(string $target): bool {
    return SdkLanguages::supportsPoliteness($target) === TRUE;
  }

  /** The suggested mapping of a Drupal language: an exact Supertext code, else the default (`de` → `de-DE`). */
  public static function suggest(string $langcode): ?string {
    return SdkLanguages::suggestTarget($langcode);
  }

  /**
   * Supertext's target languages: code → "Name (code)", for TMGMT's remote language select lists.
   *
   * @return array<string, string>
   */
  public static function options(): array {
    $out = [];
    foreach (SdkLanguages::TARGETS as $target) {
      $out[$target['code']] = $target['name'] . ' (' . $target['code'] . ')';
    }
    asort($out);
    return $out;
  }

}
