<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\tmgmt\TranslatorInterface;
use Drupal\tmgmt_supertext_v2\Api\Transport;
use Drupal\tmgmt_supertext_v2\Api\TranslationDocument;
use Drupal\tmgmt_supertext_v2\Sdk\V2\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;

/**
 * Builds the SDK's API v2 client for a provider, with Drupal's HTTP client.
 */
final class ClientFactory {

  public function __construct(
    private readonly Settings $settings,
    private readonly ClientInterface $httpClient,
  ) {}

  public function client(TranslatorInterface $translator): Client {
    return $this->forKey(Settings::apiKey($translator), Settings::baseUrl($translator));
  }

  public function forKey(#[\SensitiveParameter] string $apiKey, string $baseUrl): Client {
    return new Client(
      $apiKey,
      $baseUrl,
      requestTimeout: 60.0,
      userAgent: TranslationDocument::PLUGIN . '/' . $this->settings->moduleVersion(),
      transport: new Transport($this->send(...)),
    );
  }

  /**
   * One HTTP request through Drupal's client (proxy settings apply); HTTP errors are returned, not thrown.
   *
   * @param array<string, string> $headers
   *
   * @return array{status: int, body: string, headers: array<string, string>}
   */
  public function send(string $method, string $url, array $headers, ?string $body, float $timeout): array {
    $options = [
      RequestOptions::HEADERS => $headers,
      RequestOptions::TIMEOUT => $timeout,
      RequestOptions::CONNECT_TIMEOUT => min(10.0, $timeout),
      RequestOptions::HTTP_ERRORS => FALSE,
      RequestOptions::ALLOW_REDIRECTS => FALSE,
    ];
    if ($body !== NULL) {
      $options[RequestOptions::BODY] = $body;
    }
    $response = $this->httpClient->request($method, $url, $options);
    $out = [];
    foreach ($response->getHeaders() as $name => $values) {
      $out[strtolower((string) $name)] = implode(', ', $values);
    }
    return ['status' => $response->getStatusCode(), 'body' => (string) $response->getBody(), 'headers' => $out];
  }

}
