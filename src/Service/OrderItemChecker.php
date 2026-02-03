<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * Service to check and manage order item types.
 */
class OrderItemChecker {

  protected EntityTypeManagerInterface $entityTypeManager;

  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * Check if order item type exists.
   */
  public function orderItemTypeExists(string $order_item_type): bool {
    $order_item_types = $this->entityTypeManager->getStorage('commerce_order_item_type')->loadMultiple();
    return isset($order_item_types[$order_item_type]);
  }

  /**
   * Check if order type exists.
   */
  public function orderTypeExists(string $order_type): bool {
    $order_types = $this->entityTypeManager->getStorage('commerce_order_type')->loadMultiple();
    return isset($order_types[$order_type]);
  }

  /**
   * Create wholesale order type if it doesn't exist.
   */
  public function ensureWholesaleOrderType(): bool {
    if ($this->orderTypeExists('wholesale_order')) {
      return true;
    }
    
    try {
      $order_type_storage = $this->entityTypeManager->getStorage('commerce_order_type');
      
      $order_type = $order_type_storage->create([
        'id' => 'wholesale_order',
        'label' => 'Wholesale Order',
        'workflow' => 'order_default',
        'refresh_mode' => 'customer',
        'refresh_frequency' => 300,
      ]);
      
      $order_type->save();
      \Drupal::logger('shim_product_hero')->info('Created wholesale_order order type');
      return true;
    } catch (\Exception $e) {
      \Drupal::logger('shim_product_hero')->error('Failed to create wholesale_order order type: @error', [
        '@error' => $e->getMessage()
      ]);
      return false;
    }
  }

  /**
   * Create wholesale order item type if it doesn't exist.
   */
  public function ensureWholesaleOrderItemType(): bool {
    if ($this->orderItemTypeExists('wholesale_order_item')) {
      return true;
    }
    
    try {
      // First ensure wholesale_order type exists
      $this->ensureWholesaleOrderType();
      
      $order_item_type_storage = $this->entityTypeManager->getStorage('commerce_order_item_type');
      
      $order_item_type = $order_item_type_storage->create([
        'id' => 'wholesale_order_item',
        'label' => 'Wholesale Item',
        'purchasableEntityType' => 'commerce_product_variation',
        'orderType' => 'wholesale_order',
      ]);
      
      $order_item_type->save();
      \Drupal::logger('shim_product_hero')->info('Created wholesale_item order item type');
      return true;
    } catch (\Exception $e) {
      \Drupal::logger('shim_product_hero')->error('Failed to create wholesale_item order item type: @error', [
        '@error' => $e->getMessage()
      ]);
      return false;
    }
  }

  /**
   * Ensure all required order types and item types exist.
   */
  public function ensureAllWholesaleTypes(): bool {
    $success = true;
    
    if (!$this->ensureWholesaleOrderType()) {
      $success = false;
    }
    
    if (!$this->ensureWholesaleOrderItemType()) {
      $success = false;
    }
    
    return $success;
  }

  /**
   * Get available order item types.
   */
  public function getAvailableOrderItemTypes(): array {
    $order_item_types = $this->entityTypeManager->getStorage('commerce_order_item_type')->loadMultiple();
    $options = [];
    
    foreach ($order_item_types as $type) {
      $options[$type->id()] = $type->label();
    }
    
    return $options;
  }

  /**
   * Get available order types.
   */
  public function getAvailableOrderTypes(): array {
    $order_types = $this->entityTypeManager->getStorage('commerce_order_type')->loadMultiple();
    $options = [];
    
    foreach ($order_types as $type) {
      $options[$type->id()] = $type->label();
    }
    
    return $options;
  }
}