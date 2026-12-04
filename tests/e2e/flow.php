<?php

/**
 * @file
 * End-to-end run of one Supertext service (drush php:script flow.php -- <service> <target> [wait]):
 * creates a TMGMT job for node 1, submits it, waits for the translation (the webhook, or check()
 * when WAIT_MODE=fetch) and checks that it arrived in the job. Exits 1 on failure.
 */

declare(strict_types=1);

use Drupal\user\Entity\User;

$service = $extra[0] ?? 'ai';
$target = $extra[1] ?? 'de';
$wait = (int) ($extra[2] ?? 60);
$mode = getenv('WAIT_MODE') ?: 'webhook';

\Drupal::currentUser()->setAccount(User::load(1));
$job = tmgmt_job_create('en', $target, 1);
$job->translator = 'supertext_v2';
$job->settings = ['service' => $service, 'briefing' => $service === 'optimisation' ? 'Warm, friendly tone for families.' : '', 'politeness' => 'more'];
$job->addItem('content', 'node', 1);
$job->save();
$job->requestTranslation();
$id = $job->id();
echo "job $id ($service → $target): state {$job->getState()}\n";
if (!$job->isActive()) {
  foreach ($job->getMessages() as $message) {
    echo '  ' . $message->getMessage() . "\n";
  }
  exit(1);
}

$deadline = time() + $wait;
$storage = \Drupal::entityTypeManager()->getStorage('tmgmt_job');
do {
  sleep(2);
  if ($mode === 'fetch') {
    \Drupal::service('tmgmt_supertext_v2.jobs')->fetch($storage->loadUnchanged($id));
  }
  $job = $storage->loadUnchanged($id);
  $translated = [];
  foreach (array_keys($job->getItems()) as $itemId) {
    $item = \Drupal::entityTypeManager()->getStorage('tmgmt_job_item')->loadUnchanged($itemId);
    foreach (\Drupal::service('tmgmt.data')->filterTranslatable($item->getData()) as $key => $data) {
      if (isset($data['#translation']['#text'])) {
        $translated[$key] = $data['#translation']['#text'];
      }
    }
  }
} while ($translated === [] && time() < $deadline);

foreach ($job->getMessages() as $message) {
  echo '  - ' . $message->getMessage() . "\n";
}
if ($translated === [] || !$job->isActive()) {
  echo "FAILED: no translation within {$wait} s\n";
  exit(1);
}
foreach ($translated as $key => $text) {
  echo "  $key: " . mb_substr(strip_tags($text), 0, 80) . "\n";
}
if (!str_contains(implode(' ', $translated), '<a href="/shop">')) {
  echo "FAILED: the link was lost\n";
  exit(1);
}
foreach (array_keys($job->getItems()) as $itemId) {
  \Drupal::entityTypeManager()->getStorage('tmgmt_job_item')->loadUnchanged($itemId)->acceptTranslation();
}
$node = \Drupal::entityTypeManager()->getStorage('node')->loadUnchanged(1);
if (!$node->hasTranslation($target)) {
  echo "FAILED: the accepted translation isn't on the node\n";
  exit(1);
}
echo "OK: {$node->getTranslation($target)->label()}\n";
