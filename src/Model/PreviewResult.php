<?php
// modules/shim_product_hero/src/Model/PreviewResult.php
namespace Drupal\shim_product_hero\Model;

use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_price\Price;

class PreviewResult {
  public $success;
  public $message;
  public $total_quantity;
  public $subtotal;
  public $subtotal_formatted;
  public $discount_amount;
  public $discount_formatted;
  public $final_total;
  public $final_total_formatted;
  public $applied_promotions;
  public $applied_promotion_names;
  public $available_promotions; // 新增：可用促销

  public function __construct() {
    $this->success = false;
    $this->message = '';
    $this->total_quantity = 0;
    $this->subtotal = new Price('0.00', 'USD');
    $this->subtotal_formatted = '$0.00';
    $this->discount_amount = new Price('0.00', 'USD');
    $this->discount_formatted = '-$0.00';
    $this->final_total = new Price('0.00', 'USD');
    $this->final_total_formatted = '$0.00';
    $this->applied_promotions = [];
    $this->applied_promotion_names = [];
    $this->available_promotions = []; // 初始化
  }

  /**
   * 从订单创建结果（新增可用促销参数）
   */
  public static function fromOrder(Order $order, array $available_promotions = []): self {
    $result = new self();
    $result->success = true;

    // 总数量
    $total_qty = 0;
    foreach ($order->getItems() as $item) {
      $total_qty += $item->getQuantity();
    }
    $result->total_quantity = $total_qty;

    // 小计
    $subtotal = $order->getSubtotalPrice() ?? new Price('0.00', 'USD');
    $result->subtotal = $subtotal;
    $result->subtotal_formatted = \Drupal::service('commerce_price.currency_formatter')
      ->format($subtotal->getNumber(), $subtotal->getCurrencyCode(), ['currency_display' => 'symbol']);

    // 折扣（汇总所有促销调整项）
    $discount_total = 0;
    $applied_promotions = [];
    $applied_names = [];
    foreach ($order->getAdjustments() as $adjustment) {
      if ($adjustment->getType() === 'promotion') {
        $amount = $adjustment->getAmount();
        $discount_total += $amount->getNumber();
        $applied_promotions[] = [
          'id' => $adjustment->getSourceId(),
          'label' => $adjustment->getLabel(),
          'adjustment_formatted' => \Drupal::service('commerce_price.currency_formatter')
            ->format($amount->getNumber(), $amount->getCurrencyCode(), ['currency_display' => 'symbol']),
        ];
        $applied_names[] = $adjustment->getLabel();
      }
    }

    // 处理折扣金额（确保为负数）
    $discount_amount = new Price(abs($discount_total) > 0 ? -abs($discount_total) : '0.00', $subtotal->getCurrencyCode());
    $result->discount_amount = $discount_amount;
    $result->discount_formatted = \Drupal::service('commerce_price.currency_formatter')
      ->format(abs($discount_total), $subtotal->getCurrencyCode(), ['currency_display' => 'symbol']);
    if ($discount_total > 0) {
      $result->discount_formatted = '-' . $result->discount_formatted;
    }

    // 最终总价
    $final_total = $order->getTotalPrice() ?? new Price('0.00', 'USD');
    $result->final_total = $final_total;
    $result->final_total_formatted = \Drupal::service('commerce_price.currency_formatter')
      ->format($final_total->getNumber(), $final_total->getCurrencyCode(), ['currency_display' => 'symbol']);

    // 已应用促销
    $result->applied_promotions = $applied_promotions;
    $result->applied_promotion_names = array_unique($applied_names);

    // 可用促销（新增）
    $result->available_promotions = $available_promotions;

    return $result;
  }

  /**
   * 创建错误结果
   */
  public static function error(string $message): self {
    $result = new self();
    $result->success = false;
    $result->message = $message;
    return $result;
  }

  /**
   * 转换为数组（供AJAX返回）
   */
  public function toArray(): array {
    return [
      'success' => $this->success,
      'message' => $this->message,
      'total_quantity' => $this->total_quantity,
      'subtotal' => $this->subtotal->toArray(),
      'subtotal_formatted' => $this->subtotal_formatted,
      'discount_amount' => $this->discount_amount->toArray(),
      'discount_formatted' => $this->discount_formatted,
      'final_total' => $this->final_total->toArray(),
      'final_total_formatted' => $this->final_total_formatted,
      'applied_promotions' => $this->applied_promotions,
      'applied_promotion_names' => $this->applied_promotion_names,
      'available_promotions' => $this->available_promotions, // 新增
    ];
  }
}