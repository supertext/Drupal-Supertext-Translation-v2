<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2;

use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\tmgmt\JobInterface;
use Drupal\tmgmt\TranslatorInterface;
use Drupal\tmgmt\TranslatorPluginUiBase;
use Drupal\tmgmt_supertext_v2\Api\Languages;
use Drupal\tmgmt_supertext_v2\Api\Quotes;
use Drupal\tmgmt_supertext_v2\PluginHealth\KeyCheck;
use Drupal\tmgmt_supertext_v2\Sdk\V1\Politeness;
use Drupal\tmgmt_supertext_v2\Service\Jobs;
use Drupal\tmgmt_supertext_v2\Service\Settings;

/**
 * The Supertext provider's forms: its settings (API key, Supertext API), the checkout settings of a
 * job (service, briefing, form of address, price) and the job's Supertext status.
 */
final class SupertextTranslatorUi extends TranslatorPluginUiBase {

  public function buildConfigurationForm(array $form, FormStateInterface $form_state) {
    $form = parent::buildConfigurationForm($form, $form_state);
    $translator = self::entity($form_state);
    if (!$translator instanceof TranslatorInterface) {
      return $form;
    }
    $links = [':signup' => Settings::SIGNUP_URL, ':apikey' => Settings::API_KEY_URL];
    $hasKey = Settings::cleanKey((string) $translator->getSetting('api_key')) !== '';
    $form['api_key'] = [
      '#type' => 'password',
      '#title' => t('API key'),
      '#description' => t('The key of your Supertext workspace (it starts with <code>st_live_</code>). No Supertext account yet? <a href=":signup" target="_blank" rel="noopener">Create one at supertext.com</a>. Generate your API key at <a href=":apikey" target="_blank" rel="noopener">supertext.com → Integrations → API</a> (requires the Admin role).', $links)
        . ($hasKey ? ' ' . t('A key is saved; leave the field empty to keep it.') : (Settings::keyFromEnvironment($translator) ? ' ' . t('The key is set on the server (@variable).', ['@variable' => Settings::environmentKey(Settings::environment($translator))[0]]) : '')),
      '#attributes' => ['autocomplete' => 'off'],
    ];
    $form['environment'] = [
      '#type' => 'select',
      '#title' => t('Supertext API'),
      '#options' => ['live' => t('Live'), 'staging' => t('Staging'), 'testing' => t('Testing')],
      '#default_value' => $translator->getSetting('environment') ?: 'live',
      '#description' => t('Keep <em>Live</em> unless Supertext asked you to use another environment.'),
    ];
    $form['supertext_info'] = [
      '#prefix' => '<p>',
      '#suffix' => '</p>',
      '#markup' => t('Map your languages to Supertext languages under <em>Remote languages mappings</em> (for example German → German (Switzerland) (de-CH)). Callbacks and version information: <a href=":url">Supertext settings</a>.', [':url' => Url::fromRoute('tmgmt_supertext_v2.settings')->toString()]),
    ];
    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::validateConfigurationForm($form, $form_state);
    $translator = self::entity($form_state);
    if (!$translator instanceof TranslatorInterface) {
      return;
    }
    $settings = $form_state->getValue('settings') ?? [];
    $key = Settings::cleanKey((string) ($settings['api_key'] ?? ''));
    if ($key === '') {
      // Keep the saved key: the password field is always empty.
      $key = Settings::cleanKey((string) $translator->getSetting('api_key'));
    }
    $form_state->setValue(['settings', 'api_key'], $key);
    // The Supertext API chosen in the form decides which server variable holds the key.
    $environment = isset(Settings::BASE_URLS[(string) ($settings['environment'] ?? '')]) ? (string) $settings['environment'] : 'live';
    if ($key === '' && Settings::environmentKey($environment)[1] === '') {
      return;
    }
    $baseUrl = Settings::BASE_URLS[(string) ($settings['environment'] ?? 'live')] ?? Settings::BASE_URLS['live'];
    if (($override = trim((string) getenv('SUPERTEXT_API_URL'))) !== '') {
      $baseUrl = $override;
    }
    $check = \Drupal::service('tmgmt_supertext_v2.client_factory')->forKey($key !== '' ? $key : Settings::environmentKey($environment)[1], $baseUrl)->checkApiKey();
    $message = \Drupal::service('tmgmt_supertext_v2.messages')->keyCheck(new KeyCheck($check->status, $check->checkedAt, $check->httpStatus, $check->errorCode, $check->fingerprint));
    if ($check->status === KeyCheck::INVALID || $check->status === KeyCheck::MISSING) {
      $form_state->setErrorByName('settings][api_key', $message);
    }
    elseif ($check->status === KeyCheck::OK) {
      \Drupal::messenger()->addStatus($message);
    }
    else {
      \Drupal::messenger()->addWarning($message);
    }
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state) {
    parent::submitConfigurationForm($form, $form_state);
    // After the provider is saved: report the key check and register the callback.
    drupal_register_shutdown_function([self::class, 'afterSave'], (string) self::entity($form_state)->id());
  }

  /** Reports the settings and registers the webhook for the saved provider. */
  public static function afterSave(string $translatorId): void {
    try {
      \Drupal::service('tmgmt_supertext_v2.reporting')->afterSettingsSaved();
      $translator = \Drupal::entityTypeManager()->getStorage('tmgmt_translator')->load($translatorId);
      if ($translator instanceof TranslatorInterface) {
        \Drupal::service('tmgmt_supertext_v2.webhooks')->ensure($translator);
      }
    }
    catch (\Throwable) {
      // Never breaks saving the provider; the webhook is registered with the next job anyway.
    }
  }

  /** The provider or job the form edits. */
  private static function entity(FormStateInterface $form_state): EntityInterface {
    $object = $form_state->getFormObject();
    if (!$object instanceof EntityFormInterface) {
      throw new \LogicException('The Supertext forms belong to an entity form.');
    }
    return $object->getEntity();
  }

  public function checkoutSettingsForm(array $form, FormStateInterface $form_state, JobInterface $job) {
    $account = \Drupal::currentUser();
    // The user's input: the price button submits no values (#limit_validation_errors).
    $input = $form_state->getUserInput()['settings'] ?? NULL;
    $settings = is_array($input) ? $input : (array) $form_state->getValue('settings', []);
    $choice = (string) ($settings['service'] ?? ($job->getSetting('service') ?: 'ai'));
    // Unticked checkboxes are missing from the input, so once there is input it decides.
    $optimise = is_array($input) ? !empty($input['optimise']) : ($choice === 'optimisation' || (bool) $job->getSetting('optimise'));
    if ($choice === 'optimisation') {
      $choice = 'verification';
    }
    $mayOrder = $account->hasPermission(Jobs::PERMISSION_REVIEW) && !$job->isContinuous();
    if (!$mayOrder || !in_array($choice, ['ai', 'verification'], TRUE)) {
      $choice = 'ai';
    }
    $service = Jobs::effectiveService($choice, $optimise);

    $options = ['ai' => t('AI translation')];
    if ($mayOrder) {
      $options['verification'] = t('Expert review');
    }
    $ajax = [
      'callback' => [self::class, 'ajaxSettings'],
      'wrapper' => 'tmgmt-ui-translator-settings',
    ];
    $form['service'] = [
      '#type' => 'radios',
      '#title' => t('Supertext service'),
      '#options' => $options,
      '#default_value' => $choice,
      '#ajax' => $ajax,
    ];
    $form['service']['ai']['#description'] = t('Supertext’s AI translates the texts. Ready in a few minutes.');
    if ($mayOrder) {
      $form['service']['verification']['#description'] = t('A Supertext expert checks and corrects your translation.');
    }
    if ($choice === 'verification') {
      // Supertext's Optimisation, presented like on Supertext's platform: an additional service.
      $form['optimise'] = [
        '#type' => 'checkbox',
        '#title' => t('Optimise your review'),
        '#description' => t('A more detailed review with stylistic fixes.'),
        '#default_value' => $optimise,
        '#ajax' => $ajax,
      ];
    }
    if ($service === 'optimisation') {
      $form['briefing'] = [
        '#type' => 'textarea',
        '#title' => t('Briefing'),
        '#title_display' => 'invisible',
        '#placeholder' => t('Brief your reviewer on your tone, audience or brand voice'),
        '#default_value' => (string) ($settings['briefing'] ?? $job->getSetting('briefing')),
        '#rows' => 4,
        '#maxlength' => 5000,
        '#required' => TRUE,
      ];
    }

    $target = NULL;
    try {
      $target = $job->getTargetLangcode() ? Languages::target((string) $job->getRemoteTargetLanguage()) : NULL;
    }
    catch (\Throwable) {
    }
    if ($target === NULL || Languages::supportsPoliteness($target)) {
      $form['politeness'] = [
        '#type' => 'select',
        '#title' => t('Form of address'),
        '#options' => [Politeness::DEFAULT => t('Default'), Politeness::MORE => t('Formal'), Politeness::LESS => t('Informal')],
        '#default_value' => (string) ($settings['politeness'] ?? ($job->getSetting('politeness') ?: Politeness::DEFAULT)),
      ];
    }

    if ($service !== 'ai') {
      $form['price'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['tmgmt-supertext-price']],
      ];
      $trigger = $form_state->getTriggeringElement();
      if (in_array($trigger['#name'] ?? '', ['supertext_get_price', 'settings[service]', 'settings[optimise]'], TRUE)) {
        $form['price']['result'] = self::priceMarkup($job, $service, (string) ($settings['briefing'] ?? ''), (string) ($settings['politeness'] ?? Politeness::DEFAULT));
      }
      $form['price']['get'] = [
        '#type' => 'button',
        '#value' => t('Get price'),
        '#name' => 'supertext_get_price',
        '#limit_validation_errors' => [],
        '#ajax' => [
          'callback' => [self::class, 'ajaxSettings'],
          'wrapper' => 'tmgmt-ui-translator-settings',
        ],
      ];
      $form['confirm'] = [
        '#type' => 'checkbox',
        '#title' => t('I order this from Supertext. It is paid from our Supertext workspace.'),
        '#element_validate' => [[self::class, 'validateConfirm']],
      ];
      if (\Drupal::service('tmgmt.queue')->count() > 1) {
        $form['price']['note'] = ['#markup' => '<p>' . t('The price is for this job; every job you submit with the same settings is a separate order.') . '</p>'];
      }
    }
    return parent::checkoutSettingsForm($form, $form_state, $job);
  }

  public static function ajaxSettings(array $form, FormStateInterface $form_state): array {
    return $form['translator_wrapper']['settings'];
  }

  public static function validateConfirm(array $element, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    if (in_array($trigger['#name'] ?? '', ['supertext_get_price', 'settings[service]', 'settings[optimise]'], TRUE)) {
      return;
    }
    if (in_array($form_state->getValue(['settings', 'service']), ['verification', 'optimisation'], TRUE) && !$element['#value'] && ($trigger['#button_type'] ?? '') === 'primary') {
      $form_state->setError($element, t('Please confirm the order.'));
    }
  }

  /** The price of the job for the checkout form. */
  private static function priceMarkup(JobInterface $job, string $service, string $briefing, string $politeness): array {
    if ($service === 'optimisation' && trim($briefing) === '') {
      return ['#markup' => '<p>' . t('Enter the briefing to get the price.') . '</p>'];
    }
    try {
      $quote = \Drupal::service('tmgmt_supertext_v2.jobs')->quote($job, $service, $briefing, $politeness);
      [$currency, $price] = Quotes::price($quote);
      $due = \Drupal::service('date.formatter')->format(\Drupal::time()->getRequestTime() + $quote->estimatedDurationSeconds, 'short');
      return [
        '#markup' => '<p><strong>' . t('Price: @price', ['@price' => $price !== NULL ? trim($currency . ' ' . number_format($price, 2)) : '—']) . '</strong> · '
          . \Drupal::translation()->formatPlural($quote->wordCount, '1 word', '@count words') . ' · '
          . t('expected delivery @date', ['@date' => $due]) . '</p>',
      ];
    }
    catch (\Throwable $e) {
      return ['#markup' => '<p class="messages messages--error">' . htmlspecialchars(\Drupal::service('tmgmt_supertext_v2.messages')->of($e)) . '</p>'];
    }
  }

  /**
   * The job page: what Supertext is doing, the price and *Fetch translation*.
   */
  public function checkoutInfo(JobInterface $job) {
    $form = [];
    $formatter = \Drupal::service('date.formatter');
    $rows = [];
    $services = ['ai' => t('AI translation'), 'verification' => t('Expert review'), 'optimisation' => t('Expert review, optimised')];
    $open = FALSE;
    foreach ($job->getRemoteMappings() as $mapping) {
      $service = (string) $mapping->getRemoteIdentifier2();
      $written = $mapping->getRemoteData('written');
      $failed = $mapping->getRemoteData('failed');
      $open = $open || !$written;
      $price = $mapping->getRemoteData('price');
      $due = $mapping->getRemoteData('due');
      $rows[] = [
        (string) ($services[$service] ?? $service),
        $failed ? t('Failed: @error', ['@error' => $failed]) : ($written ? t('Delivered @date', ['@date' => $formatter->format((int) $written, 'short')]) : t('In progress')),
        $price !== NULL ? trim($mapping->getRemoteData('currency') . ' ' . number_format((float) $price, 2)) : '',
        !$written && $due ? $formatter->format((int) $due, 'short') : '',
      ];
    }
    if ($rows === []) {
      return $form;
    }
    $form['supertext'] = [
      '#type' => 'table',
      '#header' => [t('Supertext service'), t('Status'), t('Price'), t('Expected')],
      '#rows' => $rows,
    ];
    if ($open && $job->isActive()) {
      $webhooks = \Drupal::service('tmgmt_supertext_v2.webhooks');
      $form['callback_note'] = [
        '#markup' => '<p>' . ($webhooks->isReachable()
          ? t('Supertext calls this site when the translation is finished; it then appears here for review.')
          : t('Supertext can’t call this site back at @url (it must be a public https address). Click <em>Fetch translation</em> when Supertext has finished.', ['@url' => $webhooks->callbackUrl()])) . '</p>',
      ];
      $form['actions']['fetch'] = [
        '#type' => 'submit',
        '#value' => t('Fetch translation'),
        '#submit' => [[self::class, 'submitFetch']],
        '#weight' => -10,
      ];
    }
    // Open while Supertext is working, so *Fetch translation* is at hand.
    return $this->checkoutInfoWrapper($job, $form + ['#open' => $open && $job->isActive()]);
  }

  public static function submitFetch(array $form, FormStateInterface $form_state): void {
    $job = self::entity($form_state);
    if (!$job instanceof JobInterface) {
      return;
    }
    $results = \Drupal::service('tmgmt_supertext_v2.jobs')->fetch($job);
    $messenger = \Drupal::messenger();
    if (in_array('translated', $results, TRUE)) {
      $messenger->addStatus(t('The translation was received from Supertext.'));
    }
    elseif (in_array('in_progress', $results, TRUE)) {
      $messenger->addStatus(t('Supertext is still working on it.'));
    }
    elseif ($results === [] || in_array('none', $results, TRUE)) {
      $messenger->addStatus(new TranslatableMarkup('Nothing to fetch.'));
    }
  }

}
