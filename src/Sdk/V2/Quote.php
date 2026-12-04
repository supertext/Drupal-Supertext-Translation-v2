<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Sdk\V2;

/** What a request would cost (a free dry run). */
final class Quote
{
    public function __construct(
        public readonly int $characterCount,
        /** @var array<string, float> keyed by lower-case currency code; not rounded to the cent */
        public readonly array $prices,
    ) {
    }
}
