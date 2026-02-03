<?php

namespace Drupal\shim_product_hero\Plugin\Action;

use Drupal\Core\Action\ActionBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\commerce_order\Entity\OrderInterface;

/**
 * Quick state change action for orders.
 *
 * @Action(
 *   id = "quick_order_state_action",
 *   label = @Translation("Quick State Change"),
 *   type = "commerce_order"
 * )
 */
class QuickOrderStateAction extends ActionBase {

  public function execute($entity = NULL) {
    if (!$entity instanceof OrderInterface) {
      return;
    }

    // 这里可以使用模态框或AJAX来实现快速切换
    // 简化版本：直接链接到编辑页面
    $entity->toUrl('edit-form')->toString();
  }

  public function access($object, AccountInterface $account = NULL, $return_as_object = FALSE) {
    $result = $object->access('update', $account, TRUE)
      ->andIf($object->access('edit', $account, TRUE));
    
    return $return_as_object ? $result : $result->isAllowed();
  }
}