<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\Core\Site\Settings as SiteSettings;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\tmgmt\TranslatorInterface;
use Drupal\tmgmt_supertext_v2\Api\WebhookSecret;
use Drupal\tmgmt_supertext_v2\Sdk\V2\SupertextException;
use Drupal\tmgmt_supertext_v2\Sdk\V2\WebhookEvent;
use Drupal\tmgmt_supertext_v2\Sdk\V2\WebhookEventTypes;
use Drupal\tmgmt_supertext_v2\Sdk\V2\Webhooks;
use Psr\Log\LoggerInterface;

/**
 * The callback Supertext calls when a translation is finished: one webhook per API key and site
 * address, registered at Supertext before a provider's first job (and when its settings are saved),
 * for AI files and Verification/Optimisation files.
 *
 * Stored in State (`tmgmt_supertext_v2.webhooks`), by a tag of the key (never the key): the webhook
 * id, its address and the signing secret, encrypted with a key derived from the site's hash salt.
 */
final class WebhookManager {

  public const STATE = 'tmgmt_supertext_v2.webhooks';

  public const EVENT_TYPES = [
    WebhookEventTypes::AI_FILE_COMPLETED,
    WebhookEventTypes::AI_FILE_FAILED,
    WebhookEventTypes::FUSED_FILE_COMPLETED,
    WebhookEventTypes::FUSED_FILE_FAILED,
  ];

  public function __construct(
    private readonly Settings $settings,
    private readonly ClientFactory $clients,
    private readonly StateInterface $state,
    private readonly LoggerInterface $logger,
  ) {}

  /** The webhook's address: the configured public address, else the current request's. */
  public function callbackUrl(): string {
    $base = $this->settings->callbackBase();
    if ($base !== '') {
      return $base . '/tmgmt-supertext/webhook';
    }
    return Url::fromRoute('tmgmt_supertext_v2.webhook', [], ['absolute' => TRUE])->toString();
  }

  public function isReachable(): bool {
    return self::reachable($this->callbackUrl());
  }

  /**
   * Whether Supertext can call an address: public https only. SUPERTEXT_ALLOW_PRIVATE_CALLBACK=1 on
   * the server allows any address (tests and the stand-in only).
   */
  public static function reachable(string $url): bool {
    return WebhookSecret::isPublicUrl($url) || in_array(strtolower((string) getenv('SUPERTEXT_ALLOW_PRIVATE_CALLBACK')), ['1', 'true', 'yes', 'on'], TRUE);
  }

  /** Whether the provider's key has a webhook for the current address. */
  public function isRegistered(TranslatorInterface $translator): bool {
    $stored = $this->all()[$this->tag(Settings::apiKey($translator))] ?? NULL;
    return is_array($stored) && ($stored['url'] ?? NULL) === $this->callbackUrl();
  }

  /**
   * Registers the webhook for the provider's key unless it already is for this address.
   *
   * @return string `ok`, `registered`, `not_public` (Supertext can't call this address: *Fetch
   *   translation* only), `no_key` or `failed`
   */
  public function ensure(TranslatorInterface $translator): string {
    $url = $this->callbackUrl();
    if (!self::reachable($url)) {
      return 'not_public';
    }
    $apiKey = Settings::apiKey($translator);
    if ($apiKey === '') {
      return 'no_key';
    }
    $tag = $this->tag($apiKey);
    $all = $this->all();
    $stored = $all[$tag] ?? NULL;
    if (is_array($stored) && ($stored['url'] ?? NULL) === $url && $this->decrypt($stored) !== NULL) {
      return 'ok';
    }
    try {
      $client = $this->clients->client($translator);
      foreach ($client->listWebhooks() as $existing) {
        // An earlier registration of this address (its secret is lost) or this key's old address.
        if ($existing->url === $url || (is_array($stored) && $existing->id === ($stored['id'] ?? NULL))) {
          $client->deleteWebhook($existing->id);
        }
      }
      $webhook = $client->createWebhook($url, self::EVENT_TYPES, 'Drupal TMGMT: Supertext');
      if ($webhook->secret === NULL || $webhook->secret === '') {
        return 'failed';
      }
      $all[$tag] = [
        'id' => $webhook->id,
        'url' => $url,
        'secret' => WebhookSecret::encrypt($webhook->secret, SiteSettings::getHashSalt()),
        'created' => time(),
      ];
      $this->state->set(self::STATE, $all);
      $this->logger->info('Registered the Supertext webhook for @url.', ['@url' => $url]);
      return 'registered';
    }
    catch (\Throwable $e) {
      $this->logger->warning('Could not register the Supertext webhook for @url: @message', ['@url' => $url, '@message' => $e->getMessage()]);
      return 'failed';
    }
  }

  /**
   * The verified event of a webhook call (signed with the secret of one of the registrations).
   *
   * @param array<string, string|list<string>> $headers
   *
   * @throws \RuntimeException `not_registered`, or the SDK's invalid_webhook
   */
  public function verify(array $headers, string $rawBody): WebhookEvent {
    $secrets = array_filter(array_map($this->decrypt(...), $this->all()));
    if ($secrets === []) {
      throw new \RuntimeException('not_registered');
    }
    foreach ($secrets as $secret) {
      try {
        return Webhooks::verify($secret, $headers, $rawBody);
      }
      catch (SupertextException) {
        // Signed with another registration's secret, or not at all: try the next one.
      }
    }
    throw new SupertextException(SupertextException::INVALID_WEBHOOK);
  }

  /** @return array<string, array<string, mixed>> */
  private function all(): array {
    $value = $this->state->get(self::STATE);
    return is_array($value) ? $value : [];
  }

  private function tag(#[\SensitiveParameter] string $apiKey): string {
    return WebhookSecret::keyTag($apiKey, SiteSettings::getHashSalt());
  }

  /** @param array<string, mixed> $stored */
  private function decrypt(array $stored): ?string {
    return is_string($stored['secret'] ?? NULL) ? WebhookSecret::decrypt($stored['secret'], SiteSettings::getHashSalt()) : NULL;
  }

}
