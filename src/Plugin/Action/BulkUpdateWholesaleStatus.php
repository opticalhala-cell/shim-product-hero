<?php

namespace Drupal\shim_product_hero\Plugin\Action;

use Drupal\Core\Action\ActionBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Bulk update wholesale status action.
 *
 * @Action(
 *   id = "shim_bulk_update_wholesale_status",
 *   label = @Translation("Bulk update wholesale status"),
 *   type = "commerce_order",
 *   confirm_form_route_name = "shim_product_hero.bulk_update_status"
 * )
 */
class BulkUpdateWholesaleStatus extends ActionBase implements ContainerFactoryPluginInterface {

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static($configuration, $plugin_id, $plugin_definition);
  }

  public function executeMultiple(array $entities) {
    // This is handled by the confirm form
    // Store entity IDs in temp store for the form
    $order_ids = [];
    foreach ($entities as $entity) {
      $order_ids[] = $entity->id();
    }
    
    \Drupal::service('tempstore.private')
      ->get('shim_product_hero_bulk_update')
      ->set('order_ids', $order_ids);
  }

  public function execute($entity = NULL) {
    // Single entity execution
    if ($entity) {
      $this->executeMultiple([$entity]);
    }
  }

  public function access($object, AccountInterface $account = NULL, $return_as_object = FALSE) {
    $access = $object->access('update', $account, TRUE);
    return $return_as_object ? $access : $access->isAllowed();
  }

}