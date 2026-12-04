<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\tmgmt_supertext_v2\Api\Reporting;
use Drupal\tmgmt_supertext_v2\PluginHealth\KeyCheck;
use Drupal\tmgmt_supertext_v2\Sdk\Supertext;
use Drupal\tmgmt_supertext_v2\Service\Messages;
use Drupal\tmgmt_supertext_v2\Service\ReportingService;
use Drupal\tmgmt_supertext_v2\Service\Settings;
use Drupal\tmgmt_supertext_v2\Service\WebhookManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Translation → Settings → Supertext: the Supertext providers, callbacks, Plugin Health.
 */
final class SettingsForm extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    private readonly Settings $settings,
    private readonly ReportingService $reporting,
    private readonly WebhookManager $webhooks,
    private readonly Messages $messages,
  ) {
    parent::__construct($configFactory, $typedConfigManager);
  }

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('tmgmt_supertext_v2.settings'),
      $container->get('tmgmt_supertext_v2.reporting'),
      $container->get('tmgmt_supertext_v2.webhooks'),
      $container->get('tmgmt_supertext_v2.messages'),
    );
  }

  public function getFormId(): string {
    return 'tmgmt_supertext_v2_settings';
  }

  protected function getEditableConfigNames(): array {
    return ['tmgmt_supertext_v2.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('tmgmt_supertext_v2.settings');
    $form['#attached']['library'][] = 'tmgmt_supertext_v2/admin';

    $version = $this->settings->moduleVersion();
    $versionText = preg_match('/^\d+\.\d+\.\d+$/', $version) === 1
      ? $this->t('Version <a href=":url" target="_blank" rel="noopener">@version</a>', [':url' => Settings::REPOSITORY_URL . '/releases/tag/v' . $version, '@version' => $version])
      : $this->t('Version @version', ['@version' => $version]);
    $form['version'] = ['#type' => 'item', '#markup' => $versionText . ' · ' . $this->t('Supertext SDK @sdk', ['@sdk' => Supertext::SDK_VERSION])];

    $items = [];
    foreach ($this->settings->translators() as $translator) {
      $state = Settings::apiKey($translator) === '' ? $this->t('no API key yet') : ($this->webhooks->isRegistered($translator) ? $this->t('callback registered') : $this->t('callback registered with the first job'));
      $items[] = ['#markup' => Link::fromTextAndUrl($translator->label(), $translator->toUrl('edit-form'))->toString() . ' — ' . $state];
    }
    $form['providers'] = [
      '#type' => 'details',
      '#title' => $this->t('Supertext providers'),
      '#open' => TRUE,
      'list' => $items !== []
        ? ['#theme' => 'item_list', '#items' => $items]
        : ['#markup' => '<p>' . $this->t('No Supertext provider yet. <a href=":url">Add a provider</a> with the plugin <em>Supertext</em> and enter your API key there.', [':url' => Url::fromRoute('entity.tmgmt_translator.add_form')->toString()]) . '</p>'],
    ];
    $check = $this->reporting->lastCheck();
    if ($check !== NULL) {
      $form['providers']['check'] = [
        '#type' => 'item',
        '#title' => $this->t('Last key check'),
        '#markup' => '<span class="tmgmt-supertext-status tmgmt-supertext-status--' . ($check->status === KeyCheck::OK ? 'ok' : 'error') . '">' . $this->messages->keyCheck($check) . '</span>',
      ];
    }
    $form['providers']['test'] = [
      '#type' => 'submit',
      '#value' => $this->t('Test connection'),
      '#submit' => ['::testConnection'],
      '#limit_validation_errors' => [],
      '#access' => $items !== [],
    ];

    $callbackUrl = $this->webhooks->callbackUrl();
    $form['callbacks'] = ['#type' => 'details', '#title' => $this->t('Callbacks'), '#open' => TRUE];
    $form['callbacks']['status'] = [
      '#type' => 'item',
      '#title' => $this->t('Callback address'),
      '#markup' => '<code>' . htmlspecialchars($callbackUrl) . '</code><br>' . ($this->webhooks->isReachable()
        ? $this->t('Supertext calls this address when a translation is finished, and the translation is added to the job by itself.')
        : $this->t('Supertext can’t call this address (it must be a public https address). Finished translations then arrive only when you click <em>Fetch translation</em> on the job.')),
    ];
    $form['callbacks']['callback_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Public address of this site'),
      '#default_value' => $config->get('callback_url'),
      '#description' => $this->t('Only needed when Supertext must reach this site under another address than the one in your browser (e.g. behind a proxy), like <code>https://www.example.com</code>. Empty: the address of this site.'),
    ];

    $form['reports'] = ['#type' => 'details', '#title' => $this->t('Supertext Plugin Health'), '#open' => TRUE];
    $form['reports']['version_reports'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Send version information to Supertext'),
      '#default_value' => $this->settings->versionReports(),
      '#description' => $this->t('Sends the site address, the versions of Drupal, PHP and this module, and the result of the API key check to Supertext, so Supertext can tell you about updates and problems. Never the API key or any content.')
        . (Reporting::forcedByEnvironment() ? ' ' . $this->t('SUPERTEXT_VERSION_REPORTS on the server overrides this setting.') : ''),
      '#disabled' => Reporting::forcedByEnvironment(),
    ];
    $form['reports']['send_configuration'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send configuration to Supertext'),
      '#submit' => ['::sendConfiguration'],
      '#limit_validation_errors' => [],
    ];
    $form['reports']['send_help'] = ['#markup' => '<div class="description">' . $this->t('Sends the installed modules and the language mapping to Supertext, to help with support.') . '</div>'];
    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('tmgmt_supertext_v2.settings')
      ->set('callback_url', trim((string) $form_state->getValue('callback_url')))
      ->set('version_reports', (bool) $form_state->getValue('version_reports'))
      ->save();
    parent::submitForm($form, $form_state);
    $this->reporting->afterSettingsSaved();
    foreach ($this->settings->translators() as $translator) {
      $this->webhooks->ensure($translator);
    }
  }

  public function testConnection(array &$form, FormStateInterface $form_state): void {
    $check = $this->reporting->testConnection()?->check;
    if ($check === NULL) {
      $this->messenger()->addError($this->t('The API key couldn’t be checked.'));
      return;
    }
    $check->status === KeyCheck::OK
      ? $this->messenger()->addStatus($this->messages->keyCheck($check))
      : $this->messenger()->addError($this->messages->keyCheck($check));
  }

  public function sendConfiguration(array &$form, FormStateInterface $form_state): void {
    if (!Reporting::enabled($this->settings->versionReports())) {
      $this->messenger()->addWarning($this->t('Nothing was sent: version information is turned off.'));
      return;
    }
    if ($this->reporting->sendConfiguration()?->sent) {
      $this->messenger()->addStatus($this->t('The configuration was sent to Supertext.'));
    }
    else {
      $this->messenger()->addError($this->t('The configuration couldn’t be sent to Supertext. Please try again later.'));
    }
  }

}
