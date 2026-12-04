<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Sdk;

/**
 * Version-neutral facts about this SDK. Everything that talks to the API lives in a versioned namespace:
 * Drupal\tmgmt_supertext_v2\Sdk\V1 (a later API version gets Drupal\tmgmt_supertext_v2\Sdk\V2 next to it).
 */
final class Supertext
{
    /** This SDK's version (plugins pass it to Supertext Plugin Health as sdkVersion). The same number in every Supertext SDK. */
    public const SDK_VERSION = '0.8.2';

    private function __construct()
    {
    }
}
