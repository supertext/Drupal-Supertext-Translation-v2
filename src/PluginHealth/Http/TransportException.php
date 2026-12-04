<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\PluginHealth\Http;

/**
 * No HTTP answer (thrown by CurlTransport; the reporter records a failed report).
 */
final class TransportException extends \RuntimeException
{
}
