<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\tmgmt_supertext_v2\Sdk\V2\WebhookEventTypes;
use Drupal\tmgmt_supertext_v2\Service\DeferredChecks;
use Drupal\tmgmt_supertext_v2\Service\WebhookManager;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Supertext's webhook: `POST /supertext-translation/webhook`, called when an AI translation or a
 * Verification/Optimisation is finished or failed.
 *
 * The Supertext id is looked up in TMGMT's remote mappings later; unknown ids do nothing.
 *
 * Only the signature (Standard Webhooks, the secret from the registration) is trusted, and nothing
 * from the call is written: the job's status and file are fetched from Supertext after the response
 * was sent (DeferredChecks), exactly as *Update status* does.
 */
final class WebhookController implements ContainerInjectionInterface {

  use AutowireTrait;

  private const TRANSLATION_EVENTS = [
    WebhookEventTypes::AI_FILE_COMPLETED => 'file_id',
    WebhookEventTypes::AI_FILE_FAILED => 'file_id',
    WebhookEventTypes::FUSED_FILE_COMPLETED => 'translation_id',
    WebhookEventTypes::FUSED_FILE_FAILED => 'translation_id',
  ];

  public function __construct(
    private readonly WebhookManager $webhooks,
    private readonly DeferredChecks $deferred,
  ) {}

  public function receive(Request $request): JsonResponse {
    $body = (string) $request->getContent();
    if (strlen($body) > 65536) {
      return new JsonResponse(['ok' => FALSE], 413);
    }
    try {
      $event = $this->webhooks->verify($request->headers->all(), $body);
    }
    catch (\RuntimeException $e) {
      // not_registered (\RuntimeException) or invalid_webhook (the SDK's exception).
      return new JsonResponse(['ok' => FALSE], $e->getMessage() === 'not_registered' ? 404 : 401);
    }
    $field = self::TRANSLATION_EVENTS[$event->type] ?? NULL;
    $id = $field !== NULL ? ($event->data[$field] ?? NULL) : NULL;
    if (is_string($id) && $id !== '' && strlen($id) <= 128) {
      $this->deferred->add($id);
      return new JsonResponse(['ok' => TRUE, 'queued' => TRUE]);
    }
    return new JsonResponse(['ok' => TRUE]);
  }

}
