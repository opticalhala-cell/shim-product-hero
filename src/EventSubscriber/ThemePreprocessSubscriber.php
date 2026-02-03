<?php

namespace Drupal\shim_product_hero\EventSubscriber;

use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_store\CurrentStoreInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;

/**
 * Theme preprocess subscriber for wholesale cart.
 */
class ThemePreprocessSubscriber implements EventSubscriberInterface {

  protected $cartProvider;
  protected $currentStore;
  protected $routeMatch;

  public function __construct(
    CartProviderInterface $cart_provider,
    CurrentStoreInterface $current_store,
    RouteMatchInterface $route_match
  ) {
    $this->cartProvider = $cart_provider;
    $this->currentStore = $current_store;
    $this->routeMatch = $route_match;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    return [
      'theme_preprocess_commerce_order_item' => ['onPreprocessOrderItem'],
    ];
  }

  /**
   * Preprocess order item for wholesale display.
   */
  public function onPreprocessOrderItem(&$variables) {
    $order_item = $variables['order_item'];
    
    // 只处理批发订单项
    if ($order_item->bundle() !== 'wholesale_item') {
      return;
    }
    
    $purchased_entity = $order_item->getPurchasedEntity();
    if (!$purchased_entity instanceof ProductVariationInterface) {
      return;
    }
    
    // 获取原始价格
    $original_price = $purchased_entity->getPrice();
    
    // 获取当前批发价格
    $wholesale_price = $order_item->getUnitPrice();
    
    // 计算节省金额
    if ($original_price && $wholesale_price) {
      $line_savings = $original_price->multiply($order_item->getQuantity())
        ->subtract($wholesale_price->multiply($order_item->getQuantity()));
      
      $variables['original_price'] = $original_price;
      $variables['wholesale_price'] = $wholesale_price;
      $variables['line_savings'] = $line_savings;
      
      // 添加批发订单项类
      $variables['attributes']['class'][] = 'commerce-order-item--wholesale';
    }
  }
}