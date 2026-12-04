<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Sdk\V2;

/** One language POST detect-languages found. */
final class DetectedLanguage
{
    public function __construct(
        public readonly string $langCode,
        public readonly ?float $confidence,
        public readonly bool $supportsTranslation,
    ) {
    }
}
