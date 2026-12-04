<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt_supertext_v2\Unit;

use Drupal\tmgmt_supertext_v2\Api\WebhookSecret;
use Drupal\tmgmt_supertext_v2\Sdk\V2\Webhooks;
use PHPUnit\Framework\TestCase;

/**
 * The stored webhook secret, the public address check and the signature check of a call.
 */
final class WebhookSecretTest extends TestCase {

  public function testEncryptDecrypt(): void {
    $stored = WebhookSecret::encrypt('whsec_c2VjcmV0', 'salt-1');
    $this->assertStringNotContainsString('whsec_', $stored);
    $this->assertSame('whsec_c2VjcmV0', WebhookSecret::decrypt($stored, 'salt-1'));
    $this->assertNull(WebhookSecret::decrypt($stored, 'other-salt'));
    $this->assertNull(WebhookSecret::decrypt('garbage', 'salt-1'));
  }

  public function testKeyTagHidesTheKey(): void {
    $tag = WebhookSecret::keyTag('st_live_abc', 'salt');
    $this->assertSame(16, strlen($tag));
    $this->assertStringNotContainsString('abc', $tag);
    $this->assertNotSame($tag, WebhookSecret::keyTag('st_live_abd', 'salt'));
  }

  public function testPublicUrl(): void {
    $this->assertTrue(WebhookSecret::isPublicUrl('https://www.example.com/tmgmt-supertext/webhook'));
    foreach (['http://www.example.com/x', 'https://localhost/x', 'https://127.0.0.1/x', 'https://10.0.0.5/x', 'https://site.test/x', 'https://intranet/x', 'https://shop.local/x'] as $url) {
      $this->assertFalse(WebhookSecret::isPublicUrl($url), $url);
    }
  }

  public function testSignedCallIsVerified(): void {
    $secret = 'whsec_' . base64_encode('0123456789abcdef0123456789abcdef');
    $body = '{"type":"translation.ai_file.completed","timestamp":"2026-12-04T22:00:00Z","data":{"file_id":"file_1"}}';
    $ts = (string) time();
    $signature = base64_encode(hash_hmac('sha256', 'msg_1.' . $ts . '.' . $body, '0123456789abcdef0123456789abcdef', TRUE));
    $event = Webhooks::verify($secret, ['webhook-id' => 'msg_1', 'webhook-timestamp' => $ts, 'webhook-signature' => 'v1,' . $signature], $body);
    $this->assertSame('translation.ai_file.completed', $event->type);
    $this->assertSame('file_1', $event->data['file_id']);

    $this->expectException(\RuntimeException::class);
    Webhooks::verify($secret, ['webhook-id' => 'msg_1', 'webhook-timestamp' => $ts, 'webhook-signature' => 'v1,' . $signature], str_replace('file_1', 'file_2', $body));
  }

}
