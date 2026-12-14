<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Plugin\Action;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Action\Attribute\Action;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Bulk action on the Content list: request a translation of the selected content.
 *
 * Remembers the selected nodes and opens a form that asks for the target
 * languages; that form creates the TMGMT jobs (one per source and target
 * language, all selected items in one job) and starts TMGMT's checkout.
 */
#[Action(
  id: 'tmgmt_supertext_v2_request_translation',
  label: new TranslatableMarkup('Request translation'),
  confirm_form_route_name: 'tmgmt_supertext_v2.request_translation',
  type: 'node',
)]
final class RequestTranslation extends ActionBase implements ContainerFactoryPluginInterface {

  public const TEMPSTORE = 'tmgmt_supertext_v2_request_translation';

  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected PrivateTempStoreFactory $tempStoreFactory, protected AccountInterface $currentUser) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new self($configuration, $plugin_id, $plugin_definition, $container->get('tempstore.private'), $container->get('current_user'));
  }

  public function executeMultiple(array $entities): void {
    $ids = [];
    foreach ($entities as $entity) {
      if ($entity instanceof ContentEntityInterface) {
        $ids[$entity->id()] = $entity->id();
      }
    }
    $this->tempStoreFactory->get(self::TEMPSTORE)->set((string) $this->currentUser->id(), array_values($ids));
  }

  public function execute($entity = NULL): void {
    if ($entity !== NULL) {
      $this->executeMultiple([$entity]);
    }
  }

  public function access($object, ?AccountInterface $account = NULL, $return_as_object = FALSE) {
    $account ??= $this->currentUser;
    $result = AccessResult::allowedIfHasPermission($account, 'create translation jobs');
    if ($object instanceof ContentEntityInterface) {
      $result = $result->andIf($object->access('view', $account, TRUE));
    }
    return $return_as_object ? $result : $result->isAllowed();
  }

}
