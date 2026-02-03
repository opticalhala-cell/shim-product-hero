<?php

namespace Drupal\shim_product_hero\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\commerce_product\Entity\ProductInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\shim_product_hero\Service\WholesalePreviewService;
use Drupal\shim_product_hero\Service\WholesaleCartService;
use Drupal\shim_product_hero\Service\ConfigManager;

/**
 * AJAX controller for wholesale operations.
 */
class WholesaleAjaxController extends ControllerBase {

  protected WholesalePreviewService $previewService;
  protected WholesaleCartService $cartService;
  protected ConfigManager $configManager;

  public function __construct(
    WholesalePreviewService $preview_service,
    WholesaleCartService $cart_service,
    ConfigManager $config_manager
  ) {
    $this->previewService = $preview_service;
    $this->cartService = $cart_service;
    $this->configManager = $config_manager;
  }

  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('shim_product_hero.wholesale_preview'),
      $container->get('shim_product_hero.wholesale_cart'),
      $container->get('shim_product_hero.config_manager')
    );
  }

  /**
   * AJAX preview endpoint.
   */
  public function preview($product_id, Request $request): JsonResponse {
    $product = $this->loadProduct($product_id);
    
    if (!$product) {
      return new JsonResponse([
        'error' => 'Product not found',
        'success' => false
      ], 404);
    }

    $content = $request->getContent();
    $data = json_decode($content, TRUE);
    $quantities = $data['quantities'] ?? [];
    
    if (empty($quantities)) {
      return new JsonResponse([
        'success' => true,
        'total_quantity' => 0,
        'original_subtotal' => 0,
        'subtotal' => 0,
        'total' => 0,
        'total_savings' => 0,
        'savings_percentage' => 0,
        'currency' => 'USD',
        'applied_tier' => [
          'label' => 'Standard Price',
          'discount_value' => 0
        ]
      ]);
    }

    try {
      $preview = $this->previewService->preview($product, $quantities);
      
      // Add applied tier info
      $total_quantity = $preview['total_quantity'] ?? 0;
      $applied_tier = $this->configManager->getDiscountForQuantity($total_quantity);
      $preview['applied_tier'] = $applied_tier;
      
      return new JsonResponse($preview);
      
    } catch (\Exception $e) {
      \Drupal::logger('shim_product_hero')->error('Preview error: @error', [
        '@error' => $e->getMessage()
      ]);
      
      return new JsonResponse([
        'success' => false,
        'error' => 'Calculation failed: ' . $e->getMessage()
      ], 400);
    }
  }

  /**
   * AJAX add to cart endpoint.
   */
  public function addToCart($product_id, Request $request): JsonResponse {
    $product = $this->loadProduct($product_id);
    
    if (!$product) {
      return new JsonResponse([
        'success' => false,
        'message' => 'Product not found'
      ], 404);
    }

    $content = $request->getContent();
    $data = json_decode($content, TRUE);
    $quantities = $data['quantities'] ?? [];
    
    if (empty($quantities)) {
      return new JsonResponse([
        'success' => false,
        'message' => 'No quantities selected'
      ]);
    }
    
    try {
      // Get variations
      $variations = [];
      foreach ($product->getVariations() as $variation) {
        $vid = $variation->id();
        if (isset($quantities[$vid]) && $quantities[$vid] > 0) {
          $variations[$vid] = $variation;
        }
      }
      
      if (empty($variations)) {
        return new JsonResponse([
          'success' => false,
          'message' => 'No valid variations selected'
        ]);
      }
      
      // Add to cart
      $order = $this->cartService->addToCart($variations, $quantities);
      
      // 获取购物车项目数量
      $cart_items_count = count($order->getItems());
      
      return new JsonResponse([
        'success' => true,
        'message' => 'Successfully added to wholesale cart!',
        'order_id' => $order->id(),
        'order_number' => $order->getOrderNumber(),
        'item_count' => count($variations),
        'cart_items_count' => $cart_items_count,
        'redirect_url' => \Drupal\Core\Url::fromRoute('commerce_cart.page')->toString()
      ]);
      
    } catch (\Exception $e) {
      \Drupal::logger('shim_product_hero')->error('Add to cart error: @error', [
        '@error' => $e->getMessage()
      ]);
      
      return new JsonResponse([
        'success' => false,
        'message' => 'Failed to add to cart: ' . $e->getMessage()
      ], 500);
    }
  }

  /**
   * Load product entity.
   */
  protected function loadProduct($product_id): ?ProductInterface {
    if ($product_id instanceof ProductInterface) {
      return $product_id;
    }
    
    if (is_numeric($product_id)) {
      $product_storage = \Drupal::entityTypeManager()->getStorage('commerce_product');
      $product = $product_storage->load($product_id);
      
      if ($product instanceof ProductInterface) {
        return $product;
      }
    }
    
    return null;
  }
}