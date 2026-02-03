<?php

namespace Drupal\shim_product_hero\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_store\CurrentStoreInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a wholesale cart summary block.
 *
 * @Block(
 *   id = "wholesale_cart_summary",
 *   admin_label = @Translation("Wholesale Cart Summary"),
 *   category = @Translation("Commerce")
 * )
 */
class WholesaleCartSummaryBlock extends BlockBase implements ContainerFactoryPluginInterface {

  protected $cartProvider;
  protected $currentStore;

  public function __construct(array $configuration, $plugin_id, $plugin_definition, CartProviderInterface $cart_provider, CurrentStoreInterface $current_store) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->cartProvider = $cart_provider;
    $this->currentStore = $current_store;
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('commerce_cart.cart_provider'),
      $container->get('commerce_store.current_store')
    );
  }

  public function build() {
    $store = $this->currentStore->getStore();
    $cart = $this->cartProvider->getCart('wholesale_order', $store);
    
    if (!$cart) {
      return [
        '#markup' => '<div class="wholesale-cart-empty">' . $this->t('Your wholesale cart is empty.') . '</div>',
        '#cache' => [
          'contexts' => ['user', 'session'],
        ],
      ];
    }
    
    $total_quantity = 0;
    $original_subtotal = 0;
    $wholesale_subtotal = 0;
    $total_savings = 0;
    
    foreach ($cart->getItems() as $item) {
      $quantity = $item->getQuantity();
      $total_quantity += $quantity;
      
      // 获取原价
      $purchased_entity = $item->getPurchasedEntity();
      if ($purchased_entity && $purchased_entity->hasField('price')) {
        $original_price = $purchased_entity->getPrice();
        if ($original_price) {
          $original_subtotal += $original_price->multiply($quantity)->getNumber();
        }
      }
      
      // 获取当前批发价
      $current_price = $item->getUnitPrice();
      if ($current_price) {
        $wholesale_subtotal += $current_price->multiply($quantity)->getNumber();
      }
    }
    $cartDisplay = \Drupal::service('shim_product_hero.wholesale_cart_display');
    $summary = $cartDisplay->getCartSummaryWithSavings($cart);
    
    if (empty($summary)) {
      return [];
    }
    
    $total_savings = $original_subtotal - $wholesale_subtotal;
    $savings_percentage = $original_subtotal > 0 ? 
      round(($total_savings / $original_subtotal) * 100, 1) : 0;
    
    return [
      '#theme' => 'wholesale_cart_summary',
      '#summary' => $summary,
      '#total_quantity' => $total_quantity,
      '#original_subtotal' => $original_subtotal,
      '#wholesale_subtotal' => $wholesale_subtotal,
      '#total_savings' => $total_savings,
      '#savings_percentage' => $savings_percentage,
      '#cart' => $cart,
      '#attached' => [
        'library' => ['shim_product_hero/wholesale_cart'],
      ],
      '#cache' => [
        'contexts' => ['user', 'session'],
        'tags' => $cart->getCacheTags(),
      ],
    ];
  }

  public function getCacheContexts() {
    return Cache::mergeContexts(parent::getCacheContexts(), ['user', 'session']);
  }
}