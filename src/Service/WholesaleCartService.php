<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_store\CurrentStoreInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce\Context;
use Drupal\commerce_price\Price;

/**
 * Service to handle wholesale cart operations
 */
class WholesaleCartService {

  protected CartProviderInterface $cartProvider;
  protected CartManagerInterface $cartManager;
  protected CurrentStoreInterface $currentStore;
  protected EntityTypeManagerInterface $entityTypeManager;
  protected $logger;
  protected $priceResolver;

  public function __construct(
    CartProviderInterface $cart_provider,
    CartManagerInterface $cart_manager,
    CurrentStoreInterface $current_store,
    EntityTypeManagerInterface $entity_type_manager
  ) {
    $this->cartProvider = $cart_provider;
    $this->cartManager = $cart_manager;
    $this->currentStore = $current_store;
    $this->entityTypeManager = $entity_type_manager;
    $this->logger = \Drupal::logger('shim_product_hero');
    $this->priceResolver = \Drupal::service('commerce_price.chain_price_resolver');
  }

  protected function getContext(OrderInterface $order, OrderItemInterface $order_item = null): Context {
    $context_data = [
      'order' => $order,
    ];
    
    if ($order_item) {
      $context_data['order_item'] = $order_item;
    }
    
    return new Context(
      \Drupal::currentUser(),
      $this->currentStore->getStore(),
      \Drupal::time()->getRequestTime(),
      $context_data
    );
  }

  /**
   * Add items to the current user's wholesale cart.
   */
  public function addToCart(array $variations, array $quantities, array $context = []): OrderInterface {
    if (empty($variations) || empty($quantities)) {
      throw new \InvalidArgumentException('Variations or quantities missing.');
    }

    // 获取当前商店
    $store = $context['store'] ?? $this->currentStore->getStore();
    
    if (!$store) {
      throw new \RuntimeException('Unable to determine current store.');
    }
    
    // 使用 wholesale_order 类型的购物车
    $cart = $this->cartProvider->getCart('wholesale_order', $store);
    
    // 如果不存在购物车，创建一个
    if (!$cart) {
      $cart = $this->cartProvider->createCart('wholesale_order', $store);
      $cart->save(); // 先保存以获取ID
      $this->logger->info('Created new wholesale cart for store @store', ['@store' => $store->id()]);
    } else {
      $this->logger->info('Using existing wholesale cart @cart_id', ['@cart_id' => $cart->id()]);
    }

    foreach ($variations as $variation) {
      $vid = $variation->id();
      $quantity = $quantities[$vid] ?? 0;
      if ($quantity <= 0) {
        continue;
      }

      // 查找购物车中是否已存在此变体的订单项
      $existing_item = $this->findExistingOrderItem($cart, $variation);
      
      if ($existing_item) {
        // 合并数量
        $new_quantity = $existing_item->getQuantity() + $quantity;
        
        // 创建批发上下文
        $wholesale_context = new Context(
          \Drupal::currentUser(),
          $store,
          \Drupal::time()->getRequestTime(),
          [
            'order' => $cart,
            'is_wholesale' => TRUE,
          ]
        );
        
        // 获取批发价
        $unit_price = $this->priceResolver->resolve($variation, $quantity, $wholesale_context);

        
          if (!$unit_price) {
            $unit_price = $variation->getPrice();
          }
          
          $order_item = $this->entityTypeManager->getStorage('commerce_order_item')->create([
            'type' => 'wholesale_order_item',
            'purchased_entity' => $variation,
            'quantity' => $quantity,
            'unit_price' => $unit_price,
          ]);
          
          $order_item->save();
          $this->cartManager->addOrderItem($cart, $order_item, FALSE);
        
        
        $existing_item->setQuantity($new_quantity);
        $existing_item->setUnitPrice($unit_price);
        $existing_item->save();
        
        $this->logger->info('Updated existing item in wholesale cart: variation @vid, quantity @qty (added @added)', [
          '@vid' => $vid,
          '@qty' => $new_quantity,
          '@added' => $quantity,
        ]);
      } else {
        // 创建新订单项
        $order_item = $this->entityTypeManager->getStorage('commerce_order_item')->create([
          'type' => 'wholesale_order_item',
          'purchased_entity' => $variation,
          'quantity' => $quantity,
        ]);
        
        // 先保存以获取ID
        $order_item->save();
        
        // 使用价格解析器计算价格
        $context = $this->getContext($cart, $order_item);
        $unit_price = $this->priceResolver->resolve($variation, $quantity, $context);
        
        if (!$unit_price) {
          $unit_price = $variation->getPrice();
        }
        
        $order_item->setUnitPrice($unit_price);
        $order_item->save();
        
        $this->cartManager->addOrderItem($cart, $order_item, FALSE);
        
        $this->logger->info('Added new item to wholesale cart: variation @vid, quantity @qty, price @price', [
          '@vid' => $vid,
          '@qty' => $quantity,
          '@price' => $unit_price->__toString(),
        ]);
      }
    }

    $cart->save();
    $this->logger->info('Wholesale cart saved with @count items', [
      '@count' => count($cart->getItems())
    ]);

    return $cart;
  }

  /**
   * Find existing order item for a variation in the cart.
   */
  protected function findExistingOrderItem(OrderInterface $cart, ProductVariationInterface $variation): ?OrderItemInterface {
    foreach ($cart->getItems() as $item) {
      if ($item->getPurchasedEntity() && $item->getPurchasedEntity()->id() === $variation->id()) {
        return $item;
      }
    }
    return null;
  }

  /**
   * Get current user's wholesale cart.
   */
  public function getCurrentWholesaleCart(): ?OrderInterface {
    $store = $this->currentStore->getStore();
    if (!$store) {
      return null;
    }
    return $this->cartProvider->getCart('wholesale_order', $store);
  }

  /**
   * Clear current user's wholesale cart.
   */
  public function clearWholesaleCart(): bool {
    $cart = $this->getCurrentWholesaleCart();
    if ($cart) {
      foreach ($cart->getItems() as $item) {
        $item->delete();
      }
      $cart->save();
      return true;
    }
    return false;
  }
  
  /**
   * Get cart items count.
   */
  public function getCartItemsCount(): int {
    $cart = $this->getCurrentWholesaleCart();
    return $cart ? count($cart->getItems()) : 0;
  }
}