<?php
// modules/shim_product_hero/src/Event/CouponValidationEvent.php

namespace Drupal\shim_product_hero\Event;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Coupon validation event.
 */
class CouponValidationEvent extends Event {

  const BEFORE_VALIDATION = 'shim_product_hero.coupon_validation.before';
  const AFTER_VALIDATION = 'shim_product_hero.coupon_validation.after';

  protected string $couponCode;
  protected $coupon;
  protected bool $isValid = false;
  protected array $validationErrors = [];

  public function __construct(string $coupon_code) {
    $this->couponCode = $coupon_code;
  }

  public function getCouponCode(): string {
    return $this->couponCode;
  }

  public function getCoupon() {
    return $this->coupon;
  }

  public function setCoupon($coupon): void {
    $this->coupon = $coupon;
  }

  public function isValid(): bool {
    return $this->isValid;
  }

  public function setValid(bool $valid): void {
    $this->isValid = $valid;
  }

  public function getValidationErrors(): array {
    return $this->validationErrors;
  }

  public function addValidationError(string $error): void {
    $this->validationErrors[] = $error;
  }
}