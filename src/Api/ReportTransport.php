<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Api;

use Drupal\tmgmt_supertext_v2\PluginHealth\Http\HttpRequest;
use Drupal\tmgmt_supertext_v2\PluginHealth\Http\HttpResponse;
use Drupal\tmgmt_supertext_v2\PluginHealth\Http\HttpTransport;
use Drupal\tmgmt_supertext_v2\PluginHealth\Http\TransportException;

/**
 * Supertext Plugin Health's HTTP transport (version reports) through a callable: Drupal's HTTP client in the module, a fake in tests.
 *
 * The callable gets method, URL, headers, body and timeout (seconds) and returns
 * ['status' => int, 'body' => string, 'headers' => array<string, string>].
 */
final class ReportTransport implements HttpTransport {

  /**
   * @var callable(string, string, array<string, string>, ?string, float): array{status: int, body: string, headers?: array<string, string>}
   */
  private $send;

  public function __construct(callable $send) {
    $this->send = $send;
  }

  public function send(HttpRequest $request): HttpResponse {
    try {
      $response = ($this->send)($request->method, $request->url, $request->headers, $request->body, $request->timeout);
    }
    catch (\Throwable $e) {
      throw new TransportException($e->getMessage(), 0, $e);
    }
    return new HttpResponse($response['status'], $response['body'], $response['headers'] ?? []);
  }

}
