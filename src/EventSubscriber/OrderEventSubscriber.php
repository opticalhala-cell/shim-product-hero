<?php
// modules/shim_product_hero/src/EventSubscriber/OrderEventSubscriber.php

namespace Drupal\shim_product_hero\EventSubscriber;

use Drupal\shim_product_hero\Event\OrderPreviewEvent;
use Drupal\shim_product_hero\Event\CouponValidationEvent;
use Drupal\Core\Config\ConfigFactoryInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Order event subscriber.
 */
class OrderEventSubscriber implements EventSubscriberInterface {

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Constructor.
   */
  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->configFactory = $config_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    return [
      OrderPreviewEvent::BEFORE_PREVIEW => ['onBeforePreview', 100],
      OrderPreviewEvent::AFTER_PREVIEW => ['onAfterPreview', 100],
      OrderPreviewEvent::PREVIEW_ERROR => ['onPreviewError', 100],
      CouponValidationEvent::BEFORE_VALIDATION => ['onBeforeCouponValidation', 100],
      CouponValidationEvent::AFTER_VALIDATION => ['onAfterCouponValidation', 100],
    ];
  }

  /**
   * Handle before preview event.
   */
  public function onBeforePreview(OrderPreviewEvent $event): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if ($config->get('debug.promotion_debug')) {
      \Drupal::logger('shim_product_hero_debug')->debug('Before preview event triggered: @data', [
        '@data' => json_encode($event->getDebugData()),
      ]);
    }
  }

  /**
   * Handle after preview event.
   */
  public function onAfterPreview(OrderPreviewEvent $event): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if ($config->get('debug.promotion_debug')) {
      $result = $event->getResult();
      $data = [
        'product_id' => $event->getProduct()->id(),
        'result_summary' => $result ? ($result->summary ?? []) : null,
        'applied_promotions_count' => $result ? count($result->appliedPromotions ?? []) : 0,
        'available_promotions_count' => $result ? count($result->availablePromotions ?? []) : 0,
      ];
      
      \Drupal::logger('shim_product_hero_debug')->debug('After preview event triggered: @data', [
        '@data' => json_encode($data),
      ]);
    }
  }

  /**
   * Handle preview error event.
   */
  public function onPreviewError(OrderPreviewEvent $event): void {
    $error = $event->getError();
    if ($error) {
      \Drupal::logger('shim_product_hero')->error('Preview error: @error', [
        '@error' => $error->getMessage(),
      ]);
    }
  }

  /**
   * Handle before coupon validation.
   */
  public function onBeforeCouponValidation(CouponValidationEvent $event): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if ($config->get('debug.coupon_debug')) {
      \Drupal::logger('shim_product_hero_debug')->debug('Before coupon validation: @code', [
        '@code' => $event->getCouponCode(),
      ]);
    }
  }

  /**
   * Handle after coupon validation.
   */
  public function onAfterCouponValidation(CouponValidationEvent $event): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if ($config->get('debug.coupon_debug')) {
      $data = [
        'coupon_code' => $event->getCouponCode(),
        'is_valid' => $event->isValid(),
        'validation_errors' => $event->getValidationErrors(),
      ];
      
      \Drupal::logger('shim_product_hero_debug')->debug('After coupon validation: @data', [
        '@data' => json_encode($data),
      ]);
    }
  }
}