<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_price\Price;

/**
 * Service to display wholesale discounts in cart.
 */
class WholesaleCartDisplay {

  /**
   * Get detailed cart summary with savings.
   */
    public function getCartSummaryWithSavings(OrderInterface $cart): array {
    if ($cart->bundle() !== 'wholesale_order') {
      return [];
    }
    
    $items = [];
    $original_subtotal = new Price('0', 'USD');
    $wholesale_subtotal = new Price('0', 'USD');
    
    // 收集缓存标签
    $cache_tags = $cart->getCacheTags();
    
    foreach ($cart->getItems() as $item) {
      $purchased_entity = $item->getPurchasedEntity();
      if (!$purchased_entity) {
        continue;
      }
      
      $quantity = $item->getQuantity();
      $current_price = $item->getUnitPrice();
      $original_price = $purchased_entity->getPrice() ?: $current_price;
      
      // 计算原始总额
      $original_line_total = $original_price->multiply($quantity);
      $original_subtotal = $original_subtotal->add($original_line_total);
      
      // 计算批发总额
      $wholesale_line_total = $current_price->multiply($quantity);
      $wholesale_subtotal = $wholesale_subtotal->add($wholesale_line_total);
      
      // 计算节省金额
      $line_savings = $original_line_total->subtract($wholesale_line_total);
      
      // 保存项目详情
      $item_data = [
        'order_item_id' => $item->id(),
        'title' => $item->getTitle(),
        'quantity' => $quantity,
        'original_unit_price' => $original_price,
        'wholesale_unit_price' => $current_price,
        'original_line_total' => $original_line_total,
        'wholesale_line_total' => $wholesale_line_total,
        'line_savings' => $line_savings,
        'savings_percentage' => $original_line_total->getNumber() > 0 ?
          round(($line_savings->getNumber() / $original_line_total->getNumber()) * 100, 1) : 0,
      ];
      
      // 获取产品变体信息
      if ($purchased_entity) {
        $item_data['variation_id'] = $purchased_entity->id();
        $item_data['sku'] = $purchased_entity->getSku();
        
        // 添加缓存标签
        $cache_tags = array_merge($cache_tags, $purchased_entity->getCacheTags());
        
        // 如果是变体，获取产品ID
        if ($purchased_entity->getEntityTypeId() === 'commerce_product_variation') {
          $product = $purchased_entity->getProduct();
          if ($product) {
            $item_data['product_id'] = $product->id();
            $item_data['product_title'] = $product->label();
            // 添加产品缓存标签
            $cache_tags = array_merge($cache_tags, $product->getCacheTags());
          }
        }
      }
      
      // 添加订单项缓存标签
      $cache_tags = array_merge($cache_tags, $item->getCacheTags());
      
      $items[] = $item_data;
    }
    
    // 计算总节省金额
    $total_savings = $original_subtotal->subtract($wholesale_subtotal);
    $savings_percentage = $original_subtotal->getNumber() > 0 ?
      round(($total_savings->getNumber() / $original_subtotal->getNumber()) * 100, 1) : 0;
    
    return [
      'items' => $items,
      'original_subtotal' => $original_subtotal,
      'wholesale_subtotal' => $wholesale_subtotal,
      'total_savings' => $total_savings,
      'savings_percentage' => $savings_percentage,
      'item_count' => count($items),
      'total_quantity' => array_sum(array_column($items, 'quantity')),
      '#cache' => [
        'tags' => array_unique($cache_tags),
        'contexts' => ['user', 'session'],
      ],
    ];
  }
  
  /**
   * Format price with currency symbol.
   */
  public function formatPrice(Price $price, bool $show_currency = true): string {
    $formatted = number_format($price->getNumber(), 2, '.', ',');
    
    if ($show_currency) {
      $currency_code = $price->getCurrencyCode();
      $symbols = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
      ];
      
      $symbol = $symbols[$currency_code] ?? $currency_code . ' ';
      return $symbol . $formatted;
    }
    
    return $formatted;
  }
  
  /**
   * Get savings display HTML.
   */
  public function getSavingsDisplay(Price $savings, float $percentage): string {
    if ($savings->getNumber() <= 0) {
      return '';
    }
    
    $formatted_savings = $this->formatPrice($savings);
    
    return '<div class="wholesale-savings-display">
      <span class="savings-label">' . t('You Save:') . '</span>
      <span class="savings-amount">-' . $formatted_savings . '</span>
      <span class="savings-percentage">(' . number_format($percentage, 1) . '%)</span>
    </div>';
  }

}
