<?php

namespace Drupal\shim_product_hero\Price;

use Drupal\commerce\Context;
use Drupal\commerce_price\Resolver\PriceResolverInterface;
use Drupal\commerce\PurchasableEntityInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\shim_product_hero\Service\ConfigManager;
use Drupal\commerce_price\Price;

/**
 * Tier price resolver for wholesale quantities.
 */
class TierPriceResolver implements PriceResolverInterface {

  /**
   * The config manager.
   *
   * @var \Drupal\shim_product_hero\Service\ConfigManager
   */
  protected $configManager;

  /**
   * Constructs a new TierPriceResolver object.
   *
   * @param \Drupal\shim_product_hero\Service\ConfigManager $config_manager
   *   The config manager.
   */
  public function __construct(ConfigManager $config_manager) {
    $this->configManager = $config_manager;
  }

  /**
   * {@inheritdoc}
   */
  public function resolve(PurchasableEntityInterface $entity, $quantity, Context $context) {
    // Only process product variations.
    if (!$entity instanceof ProductVariationInterface) {
      return NULL;
    }
    
    // Check if we should apply tier pricing.
    if (!$this->shouldApplyTierPricing($entity, $quantity, $context)) {
      return NULL;
    }
    
    // Get base price.
    $base_price = $entity->getPrice();
    if (!$base_price) {
      return NULL;
    }
    
    // 获取当前订单或购物车的总数量（不仅仅是当前项目的数量）
    $total_quantity = $this->getTotalQuantityInOrder($context);
    
    // 如果无法获取订单总数量，使用当前项目的数量
    if ($total_quantity === 0) {
      $total_quantity = $quantity;
    }
    
    // Get tier discount rule based on TOTAL quantity in the order
    $tier_rule = $this->configManager->getDiscountForQuantity($total_quantity);
    
    // If no discount, return base price.
    if (empty($tier_rule['discount_value']) || !$tier_rule['discount_value']) {
      return $base_price;
    }

    // Apply discount.
    $discount_value = (float) $tier_rule['discount_value'];
    $discount_type = $tier_rule['discount_type'] ?? 'percentage';
    
    if ($discount_type === 'percentage') {
      // Percentage discount.
      $discount_amount = $base_price->multiply($discount_value / 100);
      $tier_price = $base_price->subtract($discount_amount);
    } elseif ($discount_type === 'fixed_price') {
      // Fixed price per unit - 确保是两位小数
      $formatted_price = number_format($discount_value, 2, '.', '');
      $tier_price = new Price($formatted_price, $base_price->getCurrencyCode());
    } else {
      // Fixed amount discount.
      $tier_price = $base_price->subtract(new Price((string) $discount_value, $base_price->getCurrencyCode()));
    }

    // Ensure discounted price is not negative.
    if ($tier_price->lessThan(new Price('0', $base_price->getCurrencyCode()))) {
      $tier_price = new Price('0', $base_price->getCurrencyCode());
    }

    // 确保价格是两位小数
    $tier_price = new Price(
      number_format($tier_price->getNumber(), 2, '.', ''),
      $tier_price->getCurrencyCode()
    );

    return $tier_price;
  }

  protected function getTotalQuantityInOrder(Context $context): int {
    $order = $context->getData('order');
    
    if ($order instanceof OrderInterface) {
      $total = 0;
      foreach ($order->getItems() as $item) {
        $total += $item->getQuantity();
      }
      return $total;
    }
    
    return 0;
  }

  /**
   * Check if tier pricing should be applied.
   *
   * @param \Drupal\commerce_product\Entity\ProductVariationInterface $variation
   *   The product variation.
   * @param int $quantity
   *   The quantity.
   * @param \Drupal\commerce\Context $context
   *   The context.
   *
   * @return bool
   *   TRUE if tier pricing should be applied.
   */
  protected function shouldApplyTierPricing(ProductVariationInterface $variation, $quantity, Context $context): bool {
    // 从上下文中获取订单
    $order = $context->getData('order');
    $order_item = $context->getData('order_item');
    
    // 方法1：如果上下文中有订单，检查订单类型
    if ($order instanceof OrderInterface) {
      return $order->bundle() === 'wholesale_order';
    }
    
    // 方法2：如果上下文中有订单项，检查订单项类型
    if ($order_item instanceof OrderItemInterface) {
      return $order_item->bundle() === 'wholesale_order_item';
    }
    
    // 方法3：检查当前路径是否包含批发相关
    $current_path = \Drupal::service('path.current')->getPath();
    $wholesale_paths = ['/wholesale', '/cart', '/checkout'];
    foreach ($wholesale_paths as $path) {
      if (strpos($current_path, $path) !== false) {
        return true;
      }
    }
    
    // 方法4：检查上下文中的自定义标志
    return $context->getData('is_wholesale') === TRUE;
  }


  /**
   * Apply discount to amount.
   */
  protected function applyDiscount(float $amount, array $discount_rule): float {
    $discount_type = $discount_rule['discount_type'] ?? 'percentage';
    $discount_value = (float) ($discount_rule['discount_value'] ?? 0);
    
    if ($discount_value <= 0) {
      return $amount;
    }
    
    switch ($discount_type) {
      case 'percentage':
        $discounted = $amount * (1 - ($discount_value / 100));
        break;
        
      case 'fixed':
        $discounted = max(0, $amount - $discount_value);
        break;
        
      case 'fixed_price':
        $discounted = $discount_value;
        break;
        
      default:
        $discounted = $amount;
    }
    
    // Round to 2 decimal places for currency
    return round($discounted, 2);
  }
}