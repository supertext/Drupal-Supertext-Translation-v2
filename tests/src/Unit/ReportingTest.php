<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt_supertext_v2\Unit;

use Drupal\tmgmt_supertext_v2\Api\Quotes;
use Drupal\tmgmt_supertext_v2\Api\Reporting;
use Drupal\tmgmt_supertext_v2\Sdk\V2\FusedQuote;
use PHPUnit\Framework\TestCase;

/**
 * Supertext Plugin Health: *Send configuration to Supertext* and the key check.
 */
final class ReportingTest extends TestCase {

  /** @var list<array{method: string, url: string, body: ?string}> */
  private array $requests = [];

  private ?string $state = NULL;

  private function reporting(bool $enabled): Reporting {
    return new Reporting(
      enabled: $enabled,
      siteUrl: 'https://www.example.com',
      pluginVersion: '1.2.3',
      systemVersion: '11.1.0',
      callbackUrl: 'https://www.example.com/tmgmt-supertext/ping',
      apiBaseUrl: 'https://api-platform.supertext.com/v1/',
      transport: function (string $method, string $url, array $headers, ?string $body, float $timeout): array {
        $this->requests[] = ['method' => $method, 'url' => $url, 'body' => $body];
        return str_ends_with($url, '/account')
          ? ['status' => 200, 'body' => '{"workspace_id":"w","workspace_name":"W","api_key_name":"k","api_key_prefix":"st_live_","api_key_expires_at":"2099-01-01T00:00:00Z"}']
          : ['status' => 202, 'body' => '{}'];
      },
      load: fn (): ?string => $this->state,
      save: function (string $json): void {
        $this->state = $json;
      },
      reportUrl: 'https://report.example/report',
    );
  }

  public function testSendConfigurationSendsOneExtensionsReport(): void {
    $result = $this->reporting(TRUE)->sendConfiguration(
      [['name' => 'paragraphs', 'version' => '8.x-1.19', 'active' => TRUE, 'type' => 'module']],
      [['code' => 'de', 'supertext' => 'de-CH'], ['code' => 'xx', 'supertext' => NULL]],
    );
    $this->assertNotNull($result);
    $this->assertTrue($result->sent);
    $reports = array_values(array_filter($this->requests, static fn ($r) => $r['url'] === 'https://report.example/report'));
    $this->assertCount(1, $reports);
    $report = json_decode((string) $reports[0]['body'], TRUE);
    $this->assertSame('extensions', $report['event']);
    $this->assertSame('Drupal-Supertext-Translation-v2', $report['plugin']['name']);
    $this->assertSame('paragraphs', $report['extensions'][0]['name']);
    $this->assertSame('de-CH', $report['languages'][0]['supertext']);
    $this->assertStringNotContainsString('st_live_secret', (string) $reports[0]['body']);
  }

  public function testNothingIsSentWhileReportsAreOff(): void {
    $this->reporting(FALSE)->sendConfiguration([['name' => 'paragraphs']], [['code' => 'de', 'supertext' => 'de-DE']]);
    $this->assertSame([], array_filter($this->requests, static fn ($r) => $r['url'] === 'https://report.example/report'));
  }

  public function testKeyCheckUsesTheAccountEndpoint(): void {
    $result = $this->reporting(TRUE)->testConnection('st_live_secret');
    $this->assertSame('ok', $result?->check?->status);
    $this->assertSame('https://api-platform.supertext.com/v1/account', $this->requests[0]['url']);
    $this->assertStringNotContainsString('st_live_secret', (string) $this->state);
  }

  public function testQuotePrice(): void {
    $this->assertSame(['CHF', 60.5], Quotes::price(new FusedQuote(['chf' => 60.499], 86400, 100, NULL, TRUE, 'Optimisation')));
    $this->assertSame([NULL, NULL], Quotes::price(new FusedQuote([], 0, 0, NULL, FALSE, 'Verification')));
  }

}
