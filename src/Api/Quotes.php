<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Api;

use Drupal\tmgmt_supertext_v2\Sdk\V2\FusedQuote;

/**
 * The price of a Verification or Optimisation quote. No Drupal dependencies.
 */
final class Quotes {

  /**
   * The quote's price in the workspace's currency (the first and usually only one).
   *
   * @return array{0: ?string, 1: ?float}
   */
  public static function price(FusedQuote $quote): array {
    foreach ($quote->prices as $currency => $amount) {
      return [strtoupper((string) $currency), round((float) $amount, 2)];
    }
    return [NULL, NULL];
  }

}
