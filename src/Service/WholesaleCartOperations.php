<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_store\CurrentStoreInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_product\Entity\ProductVariationInterface;

/**
 * Service to handle wholesale cart operations.
 */
class WholesaleCartOperations {

  protected $cartProvider;
  protected $cartManager;
  protected $currentStore;
  protected $entityTypeManager;
  protected $messenger;
  protected $logger;
  protected $currentUser;

  public function __construct(
    CartProviderInterface $cart_provider,
    CartManagerInterface $cart_manager,
    CurrentStoreInterface $current_store,
    EntityTypeManagerInterface $entity_type_manager,
    MessengerInterface $messenger,
    LoggerChannelFactoryInterface $logger_factory,
    AccountInterface $current_user
  ) {
    $this->cartProvider = $cart_provider;
    $this->cartManager = $cart_manager;
    $this->currentStore = $current_store;
    $this->entityTypeManager = $entity_type_manager;
    $this->messenger = $messenger;
    $this->logger = $logger_factory->get('shim_product_hero');
    $this->currentUser = $current_user;
  }

  /**
   * Remove item from cart.
   */
  public function removeItem($order_item_id): array {
    try {
      $store = $this->currentStore->getStore();
      if (!$store) {
        throw new \Exception('No active store found.');
      }

      $cart = $this->cartProvider->getCart('wholesale_order', $store);
      
      if (!$cart) {
        return [
          'success' => FALSE,
          'message' => t('No wholesale cart found.'),
        ];
      }

      $order_item = $this->entityTypeManager
        ->getStorage('commerce_order_item')
        ->load($order_item_id);

      if (!$order_item) {
        return [
          'success' => FALSE,
          'message' => t('The item could not be found.'),
        ];
      }

      if ($order_item->getOrderId() != $cart->id()) {
        return [
          'success' => FALSE,
          'message' => t('You do not have permission to remove this item.'),
        ];
      }

      $purchased_entity = $order_item->getPurchasedEntity();
      $product_name = $purchased_entity ? $purchased_entity->label() : t('Unknown product');

      $this->cartManager->removeOrderItem($cart, $order_item);
      $cart->save();

      $this->logger->info('Item removed from wholesale cart: @product', [
        '@product' => $product_name,
      ]);

      return [
        'success' => TRUE,
        'message' => t('"@product" has been removed from your cart.', ['@product' => $product_name]),
        'cart_count' => count($cart->getItems()),
      ];
    }
    catch (\Exception $e) {
      $this->logger->error('Error removing item from cart: @error', ['@error' => $e->getMessage()]);
      
      return [
        'success' => FALSE,
        'message' => t('Unable to remove item from cart. Please try again.'),
        'error' => $e->getMessage(),
      ];
    }
  }

  /**
   * Update order item quantity.
   */
  public function updateQuantity($variation_id, $quantity): array {
    try {
      $store = $this->currentStore->getStore();
      if (!$store) {
        throw new \Exception('No active store found.');
      }

      $cart = $this->cartProvider->getCart('wholesale_order', $store);
      
      if (!$cart) {
        return [
          'success' => FALSE,
          'message' => t('No wholesale cart found.'),
        ];
      }

      // Find the order item for this variation
      $order_item = null;
      foreach ($cart->getItems() as $item) {
        $purchased_entity = $item->getPurchasedEntity();
        if ($purchased_entity && $purchased_entity->id() == $variation_id) {
          $order_item = $item;
          break;
        }
      }

      if (!$order_item) {
        return [
          'success' => FALSE,
          'message' => t('Item not found in cart.'),
        ];
      }

      if ($quantity <= 0) {
        // Remove item if quantity is 0
        $this->cartManager->removeOrderItem($cart, $order_item);
        $message = t('Item removed from cart.');
        
        // Get cart summary without this item
        $cart_display = \Drupal::service('shim_product_hero.wholesale_cart_display');
        $summary = $cart_display->getCartSummaryWithSavings($cart);
      } else {
        // Update quantity
        $order_item->setQuantity($quantity);
        
        // Recalculate price based on new quantity
        $this->cartManager->updateOrderItem($cart, $order_item, FALSE);
        
        $message = t('Quantity updated successfully.');
        
        // Get updated cart summary
        $cart_display = \Drupal::service('shim_product_hero.wholesale_cart_display');
        $summary = $cart_display->getCartSummaryWithSavings($cart);
        
        // Find the updated item in summary
        $line_total = null;
        $original_line_total = null;
        $line_savings = null;
        $savings_percentage = 0;
        
        foreach ($summary['items'] ?? [] as $item) {
          if (isset($item['variation_id']) && $item['variation_id'] == $variation_id) {
            $line_total = $cart_display->formatPrice($item['wholesale_line_total']);
            $original_line_total = $cart_display->formatPrice($item['original_line_total']);
            $line_savings = $cart_display->formatPrice($item['line_savings']);
            $savings_percentage = $item['savings_percentage'];
            break;
          }
        }
      }

      $cart->save();

      return [
        'success' => TRUE,
        'message' => $message,
        'line_total' => $line_total ?? '',
        'original_line_total' => $original_line_total ?? '',
        'line_savings' => $line_savings ?? '',
        'savings_percentage' => $savings_percentage,
        'cart_totals' => $this->getCartTotalsData($summary),
      ];
    }
    catch (\Exception $e) {
      $this->logger->error('Error updating quantity: @error', ['@error' => $e->getMessage()]);
      
      return [
        'success' => FALSE,
        'message' => t('Unable to update quantity. Please try again.'),
        'error' => $e->getMessage(),
      ];
    }
  }

  /**
   * Get cart totals data for JSON response.
   */
  protected function getCartTotalsData($summary): array {
    if (empty($summary)) {
      return [];
    }
    
    $cart_display = \Drupal::service('shim_product_hero.wholesale_cart_display');
    
    return [
      'total_items' => $summary['item_count'] ?? 0,
      'total_quantity' => $summary['total_quantity'] ?? 0,
      'original_subtotal' => $cart_display->formatPrice($summary['original_subtotal'] ?? new Price('0', 'USD')),
      'wholesale_subtotal' => $cart_display->formatPrice($summary['wholesale_subtotal'] ?? new Price('0', 'USD')),
      'total_savings' => $cart_display->formatPrice($summary['total_savings'] ?? new Price('0', 'USD')),
      'savings_percentage' => $summary['savings_percentage'] ?? 0,
    ];
  }

  /**
   * Clear the entire wholesale cart.
   */
  public function clearCart(): array {
    try {
      $store = $this->currentStore->getStore();
      if (!$store) {
        throw new \Exception('No active store found.');
      }

      $cart = $this->cartProvider->getCart('wholesale_order', $store);
      
      if (!$cart) {
        return [
          'success' => FALSE,
          'message' => t('No wholesale cart found.'),
        ];
      }

      foreach ($cart->getItems() as $item) {
        $this->cartManager->removeOrderItem($cart, $item);
      }
      
      $cart->save();
      $this->cartProvider->clearCaches();

      $this->logger->info('Wholesale cart cleared by user @uid', [
        '@uid' => $this->currentUser->id(),
      ]);

      return [
        'success' => TRUE,
        'message' => t('Your wholesale cart has been cleared.'),
      ];
    }
    catch (\Exception $e) {
      $this->logger->error('Error clearing cart: @error', ['@error' => $e->getMessage()]);
      
      return [
        'success' => FALSE,
        'message' => t('Unable to clear your wholesale cart. Please try again.'),
        'error' => $e->getMessage(),
      ];
    }
  }

  /**
   * Get current wholesale cart.
   */
  public function getCurrentCart(): ?OrderInterface {
    try {
      $store = $this->currentStore->getStore();
      if (!$store) {
        return null;
      }
      
      return $this->cartProvider->getCart('wholesale_order', $store);
    }
    catch (\Exception $e) {
      $this->logger->error('Error getting current cart: @error', ['@error' => $e->getMessage()]);
      return null;
    }
  }
}