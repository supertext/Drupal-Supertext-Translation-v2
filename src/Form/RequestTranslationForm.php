<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Form;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\tmgmt\JobCheckoutManager;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\tmgmt_supertext_v2\Plugin\Action\RequestTranslation;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Target languages for the content picked with the bulk action, then TMGMT's checkout.
 *
 * Like TMGMT's own Sources page: one job per source and target language with
 * all selected items, so Supertext gets one file and one order per language.
 */
class RequestTranslationForm extends FormBase {

  public function __construct(protected PrivateTempStoreFactory $tempStoreFactory, protected EntityTypeManagerInterface $entityTypeManager, protected JobCheckoutManager $checkout) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('tempstore.private'), $container->get('entity_type.manager'), $container->get('tmgmt.job_checkout_manager'));
  }

  public function getFormId(): string {
    return 'tmgmt_supertext_v2_request_translation';
  }

  /** @return \Drupal\Core\Entity\ContentEntityInterface[] */
  protected function selected(): array {
    $ids = (array) $this->tempStoreFactory->get(RequestTranslation::TEMPSTORE)->get((string) $this->currentUser()->id());
    $nodes = $ids ? $this->entityTypeManager->getStorage('node')->loadMultiple($ids) : [];
    return array_filter($nodes, fn($node) => $node instanceof ContentEntityInterface && $node->access('view'));
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $nodes = $this->selected();
    if (!$nodes) {
      $this->messenger()->addWarning($this->t('Select the content to translate on the Content page first.'));
      $form['back'] = ['#type' => 'link', '#title' => $this->t('Back to the content'), '#url' => Url::fromRoute('system.admin_content')];
      return $form;
    }
    // Not the language that every selected item is written in: nothing to translate there.
    $sources = array_unique(array_map(fn(ContentEntityInterface $node) => $node->getUntranslated()->language()->getId(), $nodes));
    $languages = tmgmt_available_languages();
    if (count($sources) === 1) {
      unset($languages[reset($sources)]);
    }
    $form['items'] = [
      '#theme' => 'item_list',
      '#title' => $this->t('Content to translate'),
      '#items' => array_map(fn(ContentEntityInterface $node) => $node->getUntranslated()->label() . ' (' . $node->getUntranslated()->language()->getName() . ')', array_values($nodes)),
    ];
    $form['target_languages'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Translate into'),
      '#options' => $languages,
      '#required' => TRUE,
      '#description' => $this->t('One translation job is created per language, with all the content above. You choose the provider and its settings on the next page.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Request translation'), '#button_type' => 'primary'];
    $form['actions']['cancel'] = ['#type' => 'link', '#title' => $this->t('Cancel'), '#url' => Url::fromRoute('system.admin_content')];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $targets = array_filter((array) $form_state->getValue('target_languages'));
    $bySource = [];
    foreach ($this->selected() as $node) {
      $bySource[$node->getUntranslated()->language()->getId()][] = $node;
    }
    $jobs = [];
    $skipped = 0;
    foreach ($targets as $target) {
      foreach ($bySource as $source => $nodes) {
        if ($source === $target) {
          continue;
        }
        $job = tmgmt_job_create($source, $target, $this->currentUser()->id());
        foreach ($nodes as $node) {
          try {
            $job->addItem('content', 'node', $node->id());
          }
          catch (\Throwable) {
            $skipped++;
          }
        }
        if ($job->getItems()) {
          $jobs[] = $job;
        }
        elseif (!$job->isNew()) {
          $job->delete();
        }
      }
    }
    $this->tempStoreFactory->get(RequestTranslation::TEMPSTORE)->delete((string) $this->currentUser()->id());
    if ($skipped) {
      $this->messenger()->addWarning($this->formatPlural($skipped, 'One item could not be added to a job.', '@count items could not be added to a job.'));
    }
    if (!$jobs) {
      $this->messenger()->addError($this->t('No translation job was created: the content is already in the chosen languages.'));
      $form_state->setRedirect('system.admin_content');
      return;
    }
    $this->getRequest()->query->set('destination', Url::fromRoute('system.admin_content')->toString());
    $this->checkout->checkoutAndRedirect($form_state, $jobs);
  }

}
