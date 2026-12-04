<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Controller;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\tmgmt_supertext_v2\Api\Reporting;
use Drupal\tmgmt_supertext_v2\Service\Settings;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public ping endpoint of Supertext Plugin Health (`GET /supertext-translation/ping?challenge=…`):
 * proves the installation is reachable; 404 while version reports are off.
 */
final class PingController implements ContainerInjectionInterface {

  use AutowireTrait;

  public function __construct(private readonly Settings $settings) {}

  public function ping(Request $request): Response {
    $challenge = $request->query->get('challenge');
    $answer = Reporting::ping(is_string($challenge) ? $challenge : NULL, Reporting::enabled($this->settings->versionReports()));
    $response = new Response($answer->body, $answer->status, $answer->headers);
    $response->setPrivate();
    $response->setMaxAge(0);
    return $response;
  }

}
