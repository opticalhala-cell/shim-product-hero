<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Configuration manager for Shim Product Hero.
 */
class ConfigManager {

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Cache for settings.
   */
  protected ?array $settingsCache = null;

  /**
   * Constructor.
   */
  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->configFactory = $config_factory;
  }

  /**
   * Get all settings with defaults.
   */
  public function getSettings(): array {
    if ($this->settingsCache !== null) {
      return $this->settingsCache;
    }

    $config = $this->configFactory->get('shim_product_hero.settings');
    
    $settings = [
      // 批发设置
      'wholesale' => [
        'quantity_step' => $config->get('wholesale.quantity_step') ?: 50,
        'enable_wholesale' => $config->get('wholesale.enable_wholesale') ?? true,
        'max_quantity' => $config->get('wholesale.max_quantity') ?: 30000,
      ],
      
      // 阶梯价格设置
      'tier_pricing' => [
        'enabled' => $config->get('tier_pricing.enabled') ?? true,
        'rules' => $config->get('tier_pricing.rules') ?: $this->getDefaultTierRules(),
        'display_savings' => $config->get('tier_pricing.display_savings') ?? true,
      ],
      
      // 表单显示设置
      'form_display' => [
        'show_color_column' => $config->get('form_display.show_color_column') ?? true,
        'show_image_column' => $config->get('form_display.show_image_column') ?? true,
        'show_savings_column' => $config->get('form_display.show_savings_column') ?? true,
      ],
    ];

    $this->settingsCache = $settings;
    return $settings;
  }

  /**
   * Get default tier pricing rules.
   */
  public function getDefaultTierRules(): array {
    return [
      [
        'min_quantity' => 1,
        'max_quantity' => 49,
        'discount_type' => 'percentage',
        'discount_value' => 0,
        'label' => 'Standard Price',
        'enabled' => true,
      ],
      [
        'min_quantity' => 50,
        'max_quantity' => 299,
        'discount_type' => 'percentage',
        'discount_value' => 10,
        'label' => 'Tier 1 (50-299 items)',
        'enabled' => true,
      ],
      [
        'min_quantity' => 300,
        'max_quantity' => 999,
        'discount_type' => 'percentage',
        'discount_value' => 15,
        'label' => 'Tier 2 (300-999 items)',
        'enabled' => true,
      ],
      [
        'min_quantity' => 1000,
        'max_quantity' => 4999,
        'discount_type' => 'percentage',
        'discount_value' => 20,
        'label' => 'Tier 3 (1000-4999 items)',
        'enabled' => true,
      ],
      [
        'min_quantity' => 5000,
        'max_quantity' => 9999,
        'discount_type' => 'percentage',
        'discount_value' => 25,
        'label' => 'Tier 4 (5000-9999 items)',
        'enabled' => true,
      ],
      [
        'min_quantity' => 10000,
        'max_quantity' => 0, // 0 means unlimited
        'discount_type' => 'percentage',
        'discount_value' => 30,
        'label' => 'Tier 5 (10000+ items)',
        'enabled' => true,
      ],
    ];
  }

  /**
   * Get quantity step.
   */
  public function getQuantityStep(): int {
    return $this->getSetting('wholesale.quantity_step', 50);
  }

  /**
   * Check if wholesale is enabled.
   */
  public function isWholesaleEnabled(): bool {
    return $this->getSetting('wholesale.enable_wholesale', true);
  }

  /**
   * Check if tier pricing is enabled.
   */
  public function isTierPricingEnabled(): bool {
    return $this->getSetting('tier_pricing.enabled', true);
  }

  /**
   * Get tier pricing rules.
   */
  public function getTierRules(): array {
    $settings = $this->getSettings();
    return $settings['tier_pricing']['rules'];
  }

  /**
   * Get discount for a specific quantity.
   */
  public function getDiscountForQuantity(int $quantity): array {
    $rules = $this->getTierRules();
    
    foreach ($rules as $rule) {
      if (!($rule['enabled'] ?? true)) {
        continue;
      }
      
      $min = (int) $rule['min_quantity'];
      $max = (int) $rule['max_quantity'];
      
      // If max is 0, it means unlimited
      if ($quantity >= $min && ($max === 0 || $quantity <= $max)) {
        return $rule;
      }
    }
    
    // Fallback
    return [
      'discount_type' => 'percentage',
      'discount_value' => 0,
      'label' => 'Standard Price',
      'enabled' => true,
    ];
  }

  /**
   * Get specific setting.
   */
  public function getSetting(string $key, $default = null) {
    $keys = explode('.', $key);
    $settings = $this->getSettings();
    
    $current = $settings;
    foreach ($keys as $key_part) {
      if (isset($current[$key_part])) {
        $current = $current[$key_part];
      } else {
        return $default;
      }
    }
    
    return $current;
  }

  /**
   * Invalidate cache.
   */
  public function invalidateCache(): void {
    $this->settingsCache = null;
  }
}