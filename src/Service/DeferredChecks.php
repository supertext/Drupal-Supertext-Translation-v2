<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\Core\DestructableInterface;
use Psr\Log\LoggerInterface;

/**
 * Checks the Supertext jobs a webhook call announced after the response was sent, so Supertext gets
 * its answer at once and the download and the save happen afterwards (needs_destruction).
 */
final class DeferredChecks implements DestructableInterface {

  /** @var array<string, true> */
  private array $ids = [];

  public function __construct(
    private readonly Jobs $jobs,
    private readonly LoggerInterface $logger,
  ) {}

  public function add(string $supertextId): void {
    $this->ids[$supertextId] = TRUE;
  }

  public function destruct(): void {
    $ids = array_keys($this->ids);
    $this->ids = [];
    foreach ($ids as $id) {
      try {
        $this->jobs->check($id);
      }
      catch (\Throwable $e) {
        $this->logger->error('Supertext job @id could not be checked: @message', ['@id' => $id, '@message' => $e->getMessage()]);
      }
    }
  }

}
