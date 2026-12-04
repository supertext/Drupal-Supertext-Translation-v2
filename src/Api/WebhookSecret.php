<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Api;

/**
 * Encrypts the webhook's signing secret before it is stored (sodium secretbox with a key derived from
 * the site's hash salt), so a database dump alone doesn't reveal it. No Drupal dependencies.
 */
final class WebhookSecret {

  public static function encrypt(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $salt): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, self::key($salt)));
  }

  /** The secret, or NULL when the value can't be decrypted (e.g. the hash salt changed). */
  public static function decrypt(string $stored, #[\SensitiveParameter] string $salt): ?string {
    $raw = base64_decode($stored, TRUE);
    if ($raw === FALSE || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
      return NULL;
    }
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key($salt));
    return $plain === FALSE ? NULL : $plain;
  }

  /** A short tag of an API key (to notice a new key) that doesn't reveal it. */
  public static function keyTag(#[\SensitiveParameter] string $apiKey, #[\SensitiveParameter] string $salt): string {
    return substr(hash_hmac('sha256', $apiKey, 'supertext-key-tag:' . $salt), 0, 16);
  }

  /**
   * Whether Supertext can call this address back: https, a public host name or IP (no localhost,
   * private ranges, .local, .test …).
   */
  public static function isPublicUrl(string $url): bool {
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || !isset($parts['host'])) {
      return FALSE;
    }
    $host = strtolower(trim($parts['host'], '[]'));
    if ($host === '' || $host === 'localhost' || (!str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_IP) === FALSE)) {
      return FALSE;
    }
    if (filter_var($host, FILTER_VALIDATE_IP) !== FALSE) {
      return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== FALSE;
    }
    foreach (['.localhost', '.local', '.test', '.internal', '.lan', '.home.arpa', '.example', '.invalid'] as $suffix) {
      if (str_ends_with($host, $suffix)) {
        return FALSE;
      }
    }
    return TRUE;
  }

  private static function key(string $salt): string {
    return hash('sha256', 'supertext-webhook-secret:' . $salt, TRUE);
  }

}
