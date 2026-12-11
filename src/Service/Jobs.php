<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\tmgmt\Data;
use Drupal\tmgmt\JobInterface;
use Drupal\tmgmt\JobItemInterface;
use Drupal\tmgmt\RemoteMappingInterface;
use Drupal\tmgmt_supertext_v2\Api\Languages;
use Drupal\tmgmt_supertext_v2\Api\Quotes;
use Drupal\tmgmt_supertext_v2\Api\TranslationDocument;
use Drupal\tmgmt_supertext_v2\Sdk\V1\Politeness;
use Drupal\tmgmt_supertext_v2\Sdk\V2\FusedQuote;
use Drupal\tmgmt_supertext_v2\Sdk\V2\SupertextException;
use Psr\Log\LoggerInterface;

/**
 * Sends TMGMT jobs to Supertext and adds the delivered translations to them.
 *
 * Every service sends the job's texts as one HTML translation file (the SDK's TranslationFiles: one
 * `<div data-st-id>` per data item, the job's reference and a checksum per segment in the head) and
 * gets the result through Supertext's webhook (WebhookController → DeferredChecks → check()):
 *
 * - `ai`: AI translation (`translate/ai/file`).
 * - `verification`: AI translation checked by a Supertext linguist (`translate/fused/file`, no briefing).
 * - `optimisation`: AI translation improved by a Supertext linguist following a briefing (same
 *   endpoint with a briefing).
 *
 * The Supertext id is kept as a TMGMT remote mapping on the job's first item (remote identifier 1:
 * the file or translation id, 2: the service), with the uploaded file in its remote data.
 * *Fetch translation* on the job page runs check() by hand for sites Supertext can't call.
 */
final class Jobs {

  public const SERVICES = ['ai', 'verification', 'optimisation'];

  public const PERMISSION_REVIEW = 'order supertext verification and optimisation';

  public function __construct(
    private readonly ClientFactory $clients,
    private readonly WebhookManager $webhooks,
    private readonly Messages $messages,
    private readonly ReportingService $reporting,
    private readonly Data $data,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountInterface $currentUser,
    private readonly LockBackendInterface $lock,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /** The job's service: its checkout settings; continuous jobs always use AI translation. */
  public static function service(JobInterface $job): string {
    $service = self::effectiveService((string) $job->getSetting('service'), (bool) $job->getSetting('optimise'));
    return !$job->isContinuous() && in_array($service, self::SERVICES, TRUE) ? $service : 'ai';
  }

  /**
   * The service from the checkout's choices: *Expert review* (`verification`) with *Optimise your
   * review* ticked is `optimisation`. Jobs saved before the checkbox keep `optimisation` as it is.
   */
  public static function effectiveService(string $service, bool $optimise): string {
    $service = $service !== '' ? $service : 'ai';
    return $service === 'verification' && $optimise ? 'optimisation' : $service;
  }

  /** Sends a whole job (TMGMT's requestTranslation()). */
  public function submitJob(JobInterface $job): void {
    $items = $job->getItems();
    $first = reset($items);
    if (!$first instanceof JobItemInterface) {
      $job->rejected('The job has no items.');
      return;
    }
    $reference = TranslationDocument::reference($job->id(), $job->getSourceLangcode(), $job->getTargetLangcode());
    $result = $this->submit($job, $first, $reference, $this->data->filterTranslatable($job->getData()), self::service($job));
    if ($result === NULL) {
      return;
    }
    $job->submitted($result);
  }

  /**
   * Sends items of a continuous job (AI translation), one file per item.
   *
   * @param list<JobItemInterface> $items
   */
  public function submitItems(array $items): void {
    foreach ($items as $item) {
      $job = $item->getJob();
      $reference = 'tmgmt-item:' . $item->id() . ':' . $job->getSourceLangcode() . ':' . $job->getTargetLangcode();
      $result = $this->submit($job, $item, $reference, $this->data->filterTranslatable([$item->id() => $item->getData()]), 'ai');
      if ($result !== NULL) {
        $item->active();
      }
    }
  }

  /**
   * @param array<string, array<string, mixed>> $items TMGMT's flattened translatable data
   *
   * @return string|null the message for submitted(), NULL when the job was rejected
   */
  private function submit(JobInterface $job, JobItemInterface $mappingItem, string $reference, array $items, string $service): ?string {
    $translator = $job->getTranslator();
    try {
      if ($service !== 'ai' && !$this->currentUser->hasPermission(self::PERMISSION_REVIEW)) {
        $job->rejected('You may not order an expert review from Supertext.');
        return NULL;
      }
      $sourceCode = Languages::source($job->getRemoteSourceLanguage());
      $targetCode = Languages::target($job->getRemoteTargetLanguage());
      $politeness = Languages::politeness($targetCode, ((string) $job->getSetting('politeness') ?: Politeness::DEFAULT));
      $segments = TranslationDocument::segments($items);
      if (!TranslationDocument::hasText($segments)) {
        $job->rejected('Nothing to translate.');
        return NULL;
      }
      $document = TranslationDocument::build($reference, $sourceCode, $targetCode, $segments);
      $filename = str_replace(':', '-', explode(':', $reference, 3)[0] . '-' . explode(':', $reference, 3)[1]) . '-' . $job->getTargetLangcode() . '.html';

      $callbacks = $this->webhooks->ensure($translator);
      if ($callbacks === 'not_public') {
        $job->addMessage('Supertext can’t call this site back at @url (it must be a public https address). Use “Fetch translation” on this job when Supertext has finished.', ['@url' => $this->webhooks->callbackUrl()], 'warning');
      }

      $client = $this->clients->client($translator);
      $mapping = ['remote_identifier_2' => $service, 'remote_data' => ['document' => $document, 'reference' => $reference]];
      if ($service === 'ai') {
        $id = $client->submitFile($document, $filename, $targetCode, $sourceCode, $politeness);
        $message = 'Sent to Supertext for AI translation. The translation arrives by itself when it is ready.';
      }
      else {
        $briefing = $service === 'optimisation' ? trim((string) $job->getSetting('briefing')) : '';
        if ($service === 'optimisation' && $briefing === '') {
          $job->rejected('An optimised review needs a briefing for your reviewer.');
          return NULL;
        }
        // The quote records the price and the expected delivery with the order.
        $quote = $client->quoteFusedFile($document, $filename, $sourceCode, $targetCode, $politeness, $briefing !== '' ? $briefing : NULL);
        $order = $client->orderFusedFile($document, $filename, $sourceCode, $targetCode, $politeness, $briefing !== '' ? $briefing : NULL);
        $id = $order->translationId;
        [$currency, $price] = Quotes::price($quote);
        $mapping['word_count'] = $quote->wordCount;
        $mapping['currency'] = $currency;
        $mapping['remote_data'] += [
          'price' => $price,
          'currency' => $currency,
          'due' => $this->time->getRequestTime() + $quote->estimatedDurationSeconds,
          'service_label' => $order->serviceLabel,
        ];
        $message = $service === 'verification'
          ? 'Ordered an expert review from Supertext. The translation arrives by itself when the expert has finished.'
          : 'Ordered an optimised expert review from Supertext. The translation arrives by itself when the expert has finished.';
      }
      $mapping['remote_data']['uid'] = (int) $this->currentUser->id();
      $mappingItem->addRemoteMapping(NULL, $id, $mapping);
      $this->reporting->onRequest();
      return $message;
    }
    catch (\Throwable $e) {
      $this->failed($e);
      $job->rejected('Supertext: @error', ['@error' => $this->messages->of($e)]);
      return NULL;
    }
  }

  /**
   * The price of Verification or Optimisation for a job, for the checkout form.
   */
  public function quote(JobInterface $job, string $service, string $briefing, string $politeness): FusedQuote {
    $sourceCode = Languages::source($job->getRemoteSourceLanguage());
    $targetCode = Languages::target($job->getRemoteTargetLanguage());
    $reference = TranslationDocument::reference($job->id() ?? 'new', $job->getSourceLangcode(), $job->getTargetLangcode());
    $segments = TranslationDocument::segments($this->data->filterTranslatable($job->getData()));
    $document = TranslationDocument::build($reference, $sourceCode, $targetCode, $segments);
    $briefing = $service === 'optimisation' ? trim($briefing) : '';
    return $this->clients->client($job->getTranslator())->quoteFusedFile($document, 'drupal-tmgmt-job.html', $sourceCode, $targetCode, Languages::politeness($targetCode, $politeness), $briefing !== '' ? $briefing : NULL);
  }

  /**
   * Fetches the status of one Supertext job and adds a delivered translation to the TMGMT job.
   * Runs for webhook calls and *Fetch translation*; safe to run twice.
   *
   * @return string `translated`, `in_progress`, `failed`, `error` or `none`
   */
  public function check(string $supertextId): string {
    $mapping = $this->mapping($supertextId);
    $job = $mapping?->getJob();
    if ($mapping === NULL || !$job instanceof JobInterface || $mapping->getRemoteData('written')) {
      return 'none';
    }
    $lockName = 'tmgmt_supertext_v2:' . $supertextId;
    if (!$this->lock->acquire($lockName, 300)) {
      return 'in_progress';
    }
    try {
      $service = (string) $mapping->getRemoteIdentifier2();
      $client = $this->clients->client($job->getTranslator());
      try {
        if ($service === 'ai') {
          $status = $client->getFileStatus($supertextId);
          $done = $status->status === 'done';
          $error = $done ? NULL : SupertextException::forStatusValue('file', $status->status, $status->error);
        }
        else {
          $status = $client->getFusedFileStatus($supertextId);
          $done = $status->status === 'completed';
          $error = $done ? NULL : SupertextException::forStatusValue('fused', $status->status, $status->error);
        }
        if ($error !== NULL) {
          $this->fail($mapping, $job, $this->messages->of($error));
          return 'failed';
        }
        if (!$done) {
          return 'in_progress';
        }
        $file = $service === 'ai' ? $client->downloadFile($supertextId) : $client->downloadFusedFile($supertextId);
      }
      catch (SupertextException $e) {
        $this->failed($e);
        if ($e->errorCode === SupertextException::NOT_FOUND) {
          $this->fail($mapping, $job, $this->messages->of($e));
          return 'failed';
        }
        throw $e;
      }
      if ($file === NULL) {
        return 'in_progress';
      }
      $result = $this->import($mapping, $job, $file->content);
      if ($result === 'translated' && $service === 'ai') {
        $client->deleteFile($supertextId);
      }
      return $result;
    }
    finally {
      $this->lock->release($lockName);
    }
  }

  /**
   * *Fetch translation*: check() for each Supertext job of a TMGMT job.
   *
   * @return list<string>
   */
  public function fetch(JobInterface $job): array {
    $results = [];
    foreach ($job->getRemoteMappings() as $mapping) {
      $id = (string) $mapping->getRemoteIdentifier1();
      if ($id === '' || $mapping->getRemoteData('written')) {
        continue;
      }
      try {
        $results[] = $this->check($id);
      }
      catch (\Throwable $e) {
        $job->addMessage('Supertext: @error', ['@error' => $this->messages->of($e)], 'error');
        $results[] = 'error';
      }
    }
    return $results;
  }

  /** Supertext can't cancel orders; an AI job is dropped at Supertext and aborted here. */
  public function abort(JobInterface $job): bool {
    foreach ($job->getRemoteMappings() as $mapping) {
      if ($mapping->getRemoteIdentifier2() !== 'ai' && !$mapping->getRemoteData('written')) {
        $job->addMessage('An expert review can’t be cancelled here. Please contact Supertext.', [], 'error');
        return FALSE;
      }
    }
    foreach ($job->getRemoteMappings() as $mapping) {
      if (!$mapping->getRemoteData('written') && $job->hasTranslator()) {
        $this->clients->client($job->getTranslator())->deleteFile((string) $mapping->getRemoteIdentifier1());
      }
    }
    $job->aborted();
    return TRUE;
  }

  private function import(RemoteMappingInterface $mapping, JobInterface $job, string $content): string {
    try {
      $reference = (string) $mapping->getRemoteData('reference');
      $item = $mapping->getJobItem();
      $data = str_starts_with($reference, 'tmgmt-item:')
        ? $this->data->filterTranslatable([$item->id() => $item->getData()])
        : $this->data->filterTranslatable($job->getData());
      $imported = TranslationDocument::import($content, (string) $mapping->getRemoteData('document'), $reference, TranslationDocument::segments($data));
      if ($imported['texts'] === []) {
        throw new \RuntimeException('Supertext delivered no translation for this job.');
      }
      $translations = [];
      foreach ($imported['texts'] as $key => $text) {
        $translations[$key] = ['#text' => $text, '#origin' => 'remote'];
      }
      $job->addTranslatedData($this->data->unflatten($translations));
      $mapping->addRemoteData('written', $this->time->getCurrentTime());
      $mapping->save();
      $leftOut = TranslationDocument::leftOut($imported['counts']);
      $job->addMessage('The translation was received from Supertext.');
      if ($leftOut > 0) {
        $job->addMessage('@count texts were left out (they were missing or their markup was changed).', ['@count' => (string) $leftOut], 'warning');
      }
      return 'translated';
    }
    catch (\Throwable $e) {
      $message = $e instanceof \RuntimeException && !$e instanceof SupertextException ? $e->getMessage() : $this->messages->of($e);
      $job->addMessage('Supertext delivered, but the translation couldn’t be added: @error', ['@error' => $message], 'error');
      $this->logger->error('Supertext job @id: the translation couldn’t be added: @message', ['@id' => $mapping->getRemoteIdentifier1(), '@message' => $e->getMessage()]);
      return 'error';
    }
  }

  private function fail(RemoteMappingInterface $mapping, JobInterface $job, string $message): void {
    $mapping->addRemoteData('written', $this->time->getCurrentTime());
    $mapping->addRemoteData('failed', $message);
    $mapping->save();
    $job->rejected('Supertext could not complete the translation: @error', ['@error' => $message]);
  }

  /** The remote mapping of a Supertext id (no access check: the webhook runs anonymously). */
  private function mapping(string $supertextId): ?RemoteMappingInterface {
    $storage = $this->entityTypeManager->getStorage('tmgmt_remote');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('remote_identifier_1', $supertextId)->range(0, 1)->execute();
    $mapping = $ids !== [] ? $storage->load(reset($ids)) : NULL;
    return $mapping instanceof RemoteMappingInterface ? $mapping : NULL;
  }

  /** A rejected key is reported to Supertext Plugin Health (once per change). */
  private function failed(\Throwable $e): void {
    if ($e instanceof SupertextException && ($e->status === 401 || $e->status === 403)) {
      $this->reporting->authenticationFailed($e->status);
    }
  }

}
