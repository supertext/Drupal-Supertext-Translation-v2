<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Sdk\Http;

/**
 * No HTTP answer (thrown by CurlTransport; the client reports it as `transport_error`).
 */
final class TransportException extends \RuntimeException
{
}
