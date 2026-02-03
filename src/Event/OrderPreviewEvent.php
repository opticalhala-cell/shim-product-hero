<?php
// modules/shim_product_hero/src/Event/OrderPreviewEvent.php

namespace Drupal\shim_product_hero\Event;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\shim_product_hero\Model\PreviewResult;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Order preview event - 确保所有属性都是可序列化的
 */
class OrderPreviewEvent extends Event {

  const BEFORE_PREVIEW = 'shim_product_hero.order_preview.before';
  const AFTER_PREVIEW = 'shim_product_hero.order_preview.after';
  const PREVIEW_ERROR = 'shim_product_hero.order_preview.error';

  /**
   * The product ID.
   */
  protected int $productId;

  /**
   * The quantities.
   */
  protected array $quantities;

  /**
   * The coupon code.
   */
  protected ?string $couponCode;

  /**
   * The preview result.
   */
  protected ?PreviewResult $result;

  /**
   * The error message.
   */
  protected ?string $errorMessage;

  /**
   * Constructor.
   */
  public function __construct(ProductInterface $product, array $quantities, ?string $coupon_code = null) {
    $this->productId = $product->id();
    $this->quantities = $quantities;
    $this->couponCode = $coupon_code;
    $this->result = null;
    $this->errorMessage = null;
  }

  /**
   * Get the product ID.
   */
  public function getProductId(): int {
    return $this->productId;
  }

  /**
   * Get the product (需要时加载，不存储在事件中).
   */
  public function getProduct(): ?ProductInterface {
    return \Drupal::entityTypeManager()
      ->getStorage('commerce_product')
      ->load($this->productId);
  }

  /**
   * Get the quantities.
   */
  public function getQuantities(): array {
    return $this->quantities;
  }

  /**
   * Get the coupon code.
   */
  public function getCouponCode(): ?string {
    return $this->couponCode;
  }

  /**
   * Set the preview result.
   */
  public function setResult(PreviewResult $result): void {
    $this->result = $result;
  }

  /**
   * Get the preview result.
   */
  public function getResult(): ?PreviewResult {
    return $this->result;
  }

  /**
   * Set the error.
   */
  public function setError(\Throwable $error): void {
    $this->errorMessage = $error->getMessage();
  }

  /**
   * Get the error message.
   */
  public function getErrorMessage(): ?string {
    return $this->errorMessage;
  }

  /**
   * Get debug data.
   */
  public function getDebugData(): array {
    return [
      'product_id' => $this->productId,
      'quantities' => $this->quantities,
      'coupon_code' => $this->couponCode,
      'result_available' => !is_null($this->result),
      'error_available' => !is_null($this->errorMessage),
    ];
  }
}