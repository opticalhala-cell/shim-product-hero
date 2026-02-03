<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_price\Resolver\ChainPriceResolverInterface;
use Drupal\commerce_store\Entity\StoreInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\shim_product_hero\Service\OrderItemChecker;
use Drupal\commerce\Context;
use Drupal\commerce_price\Price;

/**
 * Service: Wholesale Preview and Order Creation.
 */
class WholesalePreviewService {

  protected EntityTypeManagerInterface $entityTypeManager;
  protected ChainPriceResolverInterface $priceResolver;
  protected $currencyFormatter;
  protected StoreInterface $store;
  protected LoggerChannelFactoryInterface $loggerFactory;
  protected $logger;
  protected OrderItemChecker $orderItemChecker;

  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    ChainPriceResolverInterface $price_resolver,
    $currency_formatter,
    LoggerChannelFactoryInterface $logger_factory,
    OrderItemChecker $order_item_checker
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->priceResolver = $price_resolver;
    $this->currencyFormatter = $currency_formatter;
    $this->loggerFactory = $logger_factory;
    $this->orderItemChecker = $order_item_checker;
    $this->logger = $logger_factory->get('shim_product_hero');
    
    // 获取商店存储并加载第一个商店
    $store_storage = $entity_type_manager->getStorage('commerce_store');
    $stores = $store_storage->loadMultiple();
    $this->store = reset($stores);
    
    if (!$this->store) {
      throw new \RuntimeException('Unable to determine current store. No stores available.');
    }
    
    // 验证 currency_formatter 是否有 format 方法
    if (!method_exists($this->currencyFormatter, 'format')) {
      throw new \InvalidArgumentException('Currency formatter must have a format() method');
    }
  }

  /**
   * Get current context.
   */
  protected function getContext(int $quantity = 1): Context {
    return new Context(
      \Drupal::currentUser(),  // 第一个参数：用户账户
      $this->store,            // 第二个参数：商店
      \Drupal::time()->getRequestTime(),  // 第三个参数：时间
      [],                      // 第四个参数：额外数据
      $quantity                // 第五个参数：数量（可选）
    );
  }

  /**
   * Preview order calculation with savings.
   */
  public function preview(ProductInterface $product, array $quantities): array {
    $items = [];
    $subtotal = 0;
    $original_subtotal = 0;
    $total_quantity = 0;
    $total_savings = 0;

    foreach ($product->getVariations() as $variation) {
      $vid = $variation->id();
      $qty = $quantities[$vid] ?? 0;
      if ($qty <= 0) {
        continue;
      }

      // Get original price
      $original_price = $variation->getPrice();
      if (!$original_price) {
        $this->logger->warning('Variation @vid has no price', ['@vid' => $vid]);
        continue;
      }
      
      $original_line_total = $original_price->multiply($qty);
      
      // Get tier price using chain price resolver
      $context = $this->getContext($qty);
      $tier_price = $this->priceResolver->resolve($variation, $qty, $context);
      
      // Fallback to original price if tier price not resolved
      if (!$tier_price) {
        $tier_price = $original_price;
        $this->logger->debug('Using original price for variation @vid, quantity @qty', [
          '@vid' => $vid,
          '@qty' => $qty
        ]);
      }
      
      $tier_line_total = $tier_price->multiply($qty);
      
      // Calculate savings for this line
      $line_savings = $original_line_total->subtract($tier_line_total);
      
      $items[] = [
        'variation_id' => $vid,
        'quantity' => $qty,
        'unit_price' => $tier_price->getNumber(),
        'original_unit_price' => $original_price->getNumber(),
        'line_total' => $tier_line_total->getNumber(),
        'original_line_total' => $original_line_total->getNumber(),
        'line_savings' => $line_savings->getNumber(),
        'currency' => $tier_price->getCurrencyCode(),
        'savings_percentage' => $original_price->getNumber() > 0 ? 
          round((($original_price->getNumber() - $tier_price->getNumber()) / $original_price->getNumber()) * 100, 1) : 0,
      ];

      $subtotal += $tier_line_total->getNumber();
      $original_subtotal += $original_line_total->getNumber();
      $total_savings += $line_savings->getNumber();
      $total_quantity += $qty;
    }

    $currency = !empty($items) ? $items[0]['currency'] : 'USD';
    $savings_percentage = $original_subtotal > 0 ? round(($total_savings / $original_subtotal) * 100, 1) : 0;
    
    return [
      'success' => true,
      'items' => $items,
      'original_subtotal' => $original_subtotal,
      'subtotal' => $subtotal,
      'total' => $subtotal,
      'total_quantity' => $total_quantity,
      'total_savings' => $total_savings,
      'savings_percentage' => $savings_percentage,
      'currency' => $currency,
      'currency_symbol' => $this->getCurrencySymbol($currency),
    ];
  }

  /**
   * Create wholesale order from preview.
   */
  public function createOrder(ProductInterface $product, array $quantities, string $notes = ''): Order {
    $order_storage = $this->entityTypeManager->getStorage('commerce_order');
    $order_item_storage = $this->entityTypeManager->getStorage('commerce_order_item');

    $items = [];

    foreach ($product->getVariations() as $variation) {
      $vid = $variation->id();
      $qty = $quantities[$vid] ?? 0;
      if ($qty <= 0) continue;

      // Get tier price using chain price resolver
      $context = $this->getContext($qty);
      $tier_price = $this->priceResolver->resolve($variation, $qty, $context);
      
      // Fallback to original price
      if (!$tier_price) {
        $tier_price = $variation->getPrice();
      }
      
      // If still no price, skip
      if (!$tier_price) {
        $this->logger->warning('Cannot get price for variation @vid, skipping', ['@vid' => $vid]);
        continue;
      }
      
      // Use wholesale_item order item type
      $order_item_type = 'wholesale_order_item';
      
      // Ensure the order item type exists
      if (!$this->orderItemChecker->orderItemTypeExists($order_item_type)) {
        $this->orderItemChecker->ensureWholesaleOrderItemType();
      }
      
      $order_item = $order_item_storage->create([
        'type' => $order_item_type,
        'purchased_entity' => $variation,
        'quantity' => $qty,
        'unit_price' => $tier_price,
      ]);
      $order_item->save();
      $items[] = $order_item;
    }

    if (empty($items)) {
      throw new \RuntimeException('No valid items to add to order');
    }

    // Use wholesale_order order type
    $order_type = 'wholesale_order';
    
    $order = $order_storage->create([
      'type' => $order_type,
      'store_id' => $this->store->id(),
      'order_items' => $items,
      'uid' => \Drupal::currentUser()->id(),
    ]);

    if ($notes && $order->hasField('field_order_notes')) {
      $order->set('field_order_notes', $notes);
    }

    $order->save();
    return $order;
  }

  /**
   * Calculate line total for a single variation.
   */
  public function calculateLineTotal(ProductVariationInterface $variation, int $quantity): Price {
    if ($quantity <= 0) {
      return $variation->getPrice() ?: new Price('0', 'USD');
    }

    $context = $this->getContext($quantity);
    
    // 使用 chain price resolver 获取实际单价
    $resolved_price = $this->priceResolver->resolve($variation, $quantity, $context);

    if (!$resolved_price) {
      $resolved_price = $variation->getPrice();
    }

    if (!$resolved_price) {
      return new Price('0', 'USD');
    }

    // 返回 line total = resolved_price * quantity
    return $resolved_price->multiply($quantity);
  }

  /**
   * Format price using currency formatter.
   */
  public function formatPrice($amount, string $currency_code = 'USD'): string {
    if ($amount instanceof Price) {
      $currency_code = $amount->getCurrencyCode();
      $amount = $amount->getNumber();
    }
    
    if (method_exists($this->currencyFormatter, 'format')) {
      return $this->currencyFormatter->format($amount, $currency_code, ['currency_display' => 'symbol']);
    }
    
    // Fallback to simple formatting
    return $currency_code . ' ' . number_format($amount, 2);
  }

  /**
   * Get currency symbol.
   */
  protected function getCurrencySymbol(string $currency_code): string {
    $currencies = [
      'USD' => '$',
      'EUR' => '€',
      'GBP' => '£',
      'JPY' => '¥',
      'CAD' => 'C$',
      'AUD' => 'A$',
    ];
    
    return $currencies[$currency_code] ?? $currency_code;
  }
}