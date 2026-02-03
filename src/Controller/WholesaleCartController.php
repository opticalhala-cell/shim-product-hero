<?php

namespace Drupal\shim_product_hero\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_store\CurrentStoreInterface;
use Drupal\shim_product_hero\Service\WholesaleCartDisplay;
use Drupal\shim_product_hero\Service\WholesaleCartService;
use Drupal\shim_product_hero\Service\WholesaleCartItemProcessor;
use Drupal\shim_product_hero\Service\WholesaleCartOperations;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Drupal\Core\Url;
use Drupal\commerce_order\Entity\OrderInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Drupal\commerce_cart\CartManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Controller for wholesale cart pages.
 */
class WholesaleCartController extends ControllerBase {

  /**
   * The cart provider.
   *
   * @var \Drupal\commerce_cart\CartProviderInterface
   */
  protected $cartProvider;

  /**
   * The cart manager.
   *
   * @var \Drupal\commerce_cart\CartManagerInterface
   */
  protected $cartManager;

  /**
   * The current store.
   *
   * @var \Drupal\commerce_store\CurrentStoreInterface
   */
  protected $currentStore;

  /**
   * The cart display service.
   *
   * @var \Drupal\shim_product_hero\Service\WholesaleCartDisplay
   */
  protected $cartDisplay;

  /**
   * The cart service.
   *
   * @var \Drupal\shim_product_hero\Service\WholesaleCartService
   */
  protected $cartService;

  /**
   * The cart item processor service.
   *
   * @var \Drupal\shim_product_hero\Service\WholesaleCartItemProcessor
   */
  protected $cartItemProcessor;

  /**
   * The cart operations service.
   *
   * @var \Drupal\shim_product_hero\Service\WholesaleCartOperations
   */
  protected $cartOperations;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Constructs a new WholesaleCartController.
   */
  public function __construct(
    CartProviderInterface $cart_provider,
    CartManagerInterface $cart_manager,
    CurrentStoreInterface $current_store,
    WholesaleCartDisplay $cart_display,
    WholesaleCartService $cart_service,
    WholesaleCartItemProcessor $cart_item_processor,
    WholesaleCartOperations $cart_operations,
    RendererInterface $renderer,
    EntityTypeManagerInterface $entity_type_manager,
    LoggerInterface $logger
  ) {
    $this->cartProvider = $cart_provider;
    $this->cartManager = $cart_manager;
    $this->currentStore = $current_store;
    $this->cartDisplay = $cart_display;
    $this->cartService = $cart_service;
    $this->cartItemProcessor = $cart_item_processor;
    $this->cartOperations = $cart_operations;
    $this->renderer = $renderer;
    $this->entityTypeManager = $entity_type_manager;
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('commerce_cart.cart_provider'),
      $container->get('commerce_cart.cart_manager'),
      $container->get('commerce_store.current_store'),
      $container->get('shim_product_hero.wholesale_cart_display'),
      $container->get('shim_product_hero.wholesale_cart'),
      $container->get('shim_product_hero.wholesale_cart_item_processor'),
      $container->get('shim_product_hero.wholesale_cart_operations'),
      $container->get('renderer'),
      $container->get('entity_type.manager'),
      $container->get('logger.factory')->get('shim_product_hero')
    );
  }

  /**
   * Access control for wholesale cart.
   */
  public function access(AccountInterface $account) {
    // Check if user has the general permission to access wholesale cart.
    if (!$account->hasPermission('access wholesale cart')) {
      return AccessResult::forbidden()->cachePerPermissions();
    }

    try {
      $store = $this->currentStore->getStore();
      if (!$store || !$store->access('view', $account)) {
        return AccessResult::forbidden()->cachePerPermissions();
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error accessing store: @error', ['@error' => $e->getMessage()]);
      return AccessResult::forbidden()->cachePerPermissions();
    }

    return AccessResult::allowed()->cachePerPermissions();
  }

  /**
   * Display wholesale cart page.
   */
  public function viewCart() {
    try {
      $store = $this->currentStore->getStore();
      if (!$store) {
        throw new \Exception('No active store found.');
      }

      $cart = $this->cartProvider->getCart('wholesale_order', $store);
    }
    catch (\Exception $e) {
      $this->logger->error('Error loading wholesale cart: @error', ['@error' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Unable to load your wholesale cart. Please try again later.'));
      
      return [
        '#markup' => '<div class="container-fluid"><div class="wholesale-cart-error"><p>' . $this->t('Sorry, there was an error loading your cart.') . '</p></div></div>',
        '#attached' => ['library' => ['shim_product_hero/wholesale_cart']],
      ];
    }

    if (!$cart) {
      return $this->buildEmptyCart();
    }

    try {
      // 获取购物车摘要
      $summary = $this->cartDisplay->getCartSummaryWithSavings($cart);
      
      // 调试日志
      $this->logger->debug('Cart ID: @id, Items count: @count', [
        '@id' => $cart->id(),
        '@count' => count($cart->getItems())
      ]);
      
      if (!empty($summary['items'])) {
        // 正确处理订单项数据
        $processed_items = [];
        $cart_items = $cart->getItems();
        
        $this->logger->debug('Summary items count: @count', ['@count' => count($summary['items'])]);
        
        foreach ($summary['items'] as $index => $summary_item) {
          // 确保每个订单项都有正确的ID
          if (isset($cart_items[$index])) {
            $cart_item = $cart_items[$index];
            $summary_item['order_item_id'] = $cart_item->id();
            
            // 确保有产品标题
            if (empty($summary_item['title'])) {
              $summary_item['title'] = $cart_item->getTitle();
            }
            
            // 确保有变体ID
            $purchased_entity = $cart_item->getPurchasedEntity();
            if ($purchased_entity) {
              $summary_item['variation_id'] = $purchased_entity->id();
              $summary_item['sku'] = $purchased_entity->getSku();
              
              // 如果是变体，获取产品
              if ($purchased_entity->getEntityTypeId() === 'commerce_product_variation') {
                $product = $purchased_entity->getProduct();
                if ($product) {
                  $summary_item['product_id'] = $product->id();
                  if (empty($summary_item['product_title'])) {
                    $summary_item['product_title'] = $product->label();
                  }
                }
              }
            }
          }
          
          $processed_items[] = $summary_item;
        }
        
        // 处理购物车项目
        $summary['items'] = $this->cartItemProcessor->processCartItems($processed_items);
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error generating cart summary: @error', ['@error' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Unable to calculate cart summary.'));
      $summary = ['items' => []];
    }

    return $this->buildCartPage($cart, $summary);
  }

  /**
   * Build empty cart page.
   */
  protected function buildEmptyCart() {
    $build = [
      'container' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['container']],
        'empty' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['wholesale-cart-empty', 'my-5']],
          'content' => [
            '#markup' => '
            <div class="empty-content text-center py-5">
              <div class="empty-icon mb-3">
                <i class="fas fa-shopping-cart fa-3x text-muted"></i>
              </div>
              <h3 class="mb-3">' . $this->t('Your wholesale cart is empty') . '</h3>
              <p class="text-muted mb-4">' . $this->t('Start adding wholesale items to see your volume discounts.') . '</p>
              <div class="empty-actions">
                <a href="' . Url::fromRoute('<front>')->toString() . '" class="btn btn-primary">
                  ' . $this->t('Browse Products') . '
                </a>
              </div>
            </div>',
          ],
        ],
      ],
      '#attached' => ['library' => ['shim_product_hero/wholesale_cart']],
    ];
    
    return $build;
  }

  /**
   * Build cart page with items.
   */
  protected function buildCartPage(OrderInterface $cart, array $summary) {
    $build = [];
    
    $build['container'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['container-fluid', 'wholesale-cart-page', 'py-4']],
      '#weight' => 0,
    ];
    
    $build['container']['title'] = [
      '#type' => 'html_tag',
      '#tag' => 'h1',
      '#value' => $this->t('Wholesale Cart'),
      '#attributes' => ['class' => ['mb-4', 'fw-bold']],
    ];
    
    if (!empty($summary) && isset($summary['items'])) {
      // Cart stats
      $build['container']['stats'] = [
        '#theme' => 'wholesale_cart_stats',
        '#summary' => $summary,
        '#cart' => $cart,
        '#weight' => 0,
        '#prefix' => '<div class="row mb-4"><div class="col-12">',
        '#suffix' => '</div></div>',
      ];
      
      // Cart items table
      if (!empty($summary['items'])) {
        $build['container']['items'] = [
          '#theme' => 'wholesale_cart_table',
          '#items' => $summary['items'],
          '#cart' => $cart,
          '#weight' => 10,
          '#prefix' => '<div class="row mb-4"><div class="col-12">',
          '#suffix' => '</div></div>',
        ];
      }
      
      // Cart totals
      $build['container']['totals'] = [
        '#theme' => 'wholesale_cart_totals',
        '#summary' => $summary,
        '#cart' => $cart,
        '#weight' => 20,
        '#prefix' => '<div class="row"><div class="col-12 col-lg-8"><div class="card"><div class="card-body">',
        '#suffix' => '</div></div></div></div>',
      ];
    } else {
      // Fallback if summary is empty
      $build['container']['no_items'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['wholesale-cart-no-items', 'alert', 'alert-warning']],
        '#markup' => '<p class="mb-0">' . $this->t('No items in your wholesale cart.') . '</p>',
        '#weight' => 10,
      ];
    }
    
    // Cart actions
    $build['container']['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['wholesale-cart-actions', 'mt-4', 'pt-3', 'border-top']],
      '#weight' => 30,
    ];
    
    if ($cart->hasItems()) {
      $build['container']['actions']['row'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['d-flex', 'flex-wrap', 'gap-2', 'justify-content-between']],
      ];
      
      $build['container']['actions']['row']['continue'] = [
        '#type' => 'link',
        '#title' => $this->t('← Continue Shopping'),
        '#url' => Url::fromRoute('<front>'),
        '#attributes' => ['class' => ['btn', 'btn-outline-secondary']],
      ];
      
      $build['container']['actions']['row']['checkout'] = [
        '#type' => 'link',
        '#title' => $this->t('Proceed to Checkout'),
        '#url' => Url::fromRoute('commerce_checkout.form', ['commerce_order' => $cart->id()]),
        '#attributes' => ['class' => ['btn', 'btn-primary']],
      ];
      
      $build['container']['actions']['row']['clear'] = [
        '#type' => 'link',
        '#title' => $this->t('Clear Cart'),
        '#url' => Url::fromRoute('shim_product_hero.wholesale_cart_clear'),
        '#attributes' => [
          'class' => ['btn', 'btn-outline-danger', 'clear-cart-btn'],
        ],
      ];
    } else {
      // When cart exists but has no items
      $build['container']['actions']['browse'] = [
        '#type' => 'link',
        '#title' => $this->t('Browse Products'),
        '#url' => Url::fromRoute('<front>'),
        '#attributes' => ['class' => ['btn', 'btn-primary']],
      ];
    }
    
    // Attach libraries
    $build['#attached']['library'][] = 'shim_product_hero/wholesale_cart';
    $build['#attached']['library'][] = 'core/jquery';
    $build['#attached']['library'][] = 'core/drupal.dialog.ajax';
    
    // Add CSRF token to drupalSettings
    $build['#attached']['drupalSettings']['ajaxPageState']['token'] = \Drupal::csrfToken()->get();
    
    return $build;
  }

  /**
   * Remove an item from wholesale cart.
   */
  public function removeItem(Request $request, $order_item_id) {
    // 确保 order_item_id 是整数
    $order_item_id = (int) $order_item_id;
    
    $redirect_url = Url::fromRoute('shim_product_hero.wholesale_cart');
    
    try {
      $store = $this->currentStore->getStore();
      if (!$store) {
        throw new \Exception('No active store found.');
      }

      $cart = $this->cartProvider->getCart('wholesale_order', $store);
      
      if (!$cart) {
        $message = $this->t('No wholesale cart found.');
        
        if ($request->isXmlHttpRequest()) {
          return new JsonResponse([
            'success' => FALSE,
            'message' => $message,
          ]);
        }
        
        $this->messenger()->addWarning($message);
        return new RedirectResponse($redirect_url->toString());
      }

      // 使用实体类型管理器加载订单项
      $order_item = $this->entityTypeManager
        ->getStorage('commerce_order_item')
        ->load($order_item_id);

      if (!$order_item) {
        $message = $this->t('The item could not be found.');
        
        if ($request->isXmlHttpRequest()) {
          return new JsonResponse([
            'success' => FALSE,
            'message' => $message,
          ]);
        }
        
        $this->messenger()->addError($message);
        return new RedirectResponse($redirect_url->toString());
      }

      // 验证订单项是否属于当前用户的购物车
      if ($order_item->getOrderId() != $cart->id()) {
        $message = $this->t('You do not have permission to remove this item.');
        
        if ($request->isXmlHttpRequest()) {
          return new JsonResponse([
            'success' => FALSE,
            'message' => $message,
          ]);
        }
        
        $this->messenger()->addError($message);
        return new RedirectResponse($redirect_url->toString());
      }

      // 获取产品名称用于消息
      $purchased_entity = $order_item->getPurchasedEntity();
      $product_name = $purchased_entity ? $purchased_entity->label() : $this->t('Unknown product');
      
      // 使用购物车管理器移除项目
      $this->cartManager->removeOrderItem($cart, $order_item);
      $cart->save();

      // 记录日志
      $this->logger->info('Item removed from wholesale cart: @product (Order Item ID: @id)', [
        '@product' => $product_name,
        '@id' => $order_item_id,
      ]);

      $success_message = $this->t('"@product" has been removed from your cart.', ['@product' => $product_name]);
      
      // AJAX 请求返回 JSON
      if ($request->isXmlHttpRequest()) {
        return new JsonResponse([
          'success' => TRUE,
          'message' => $success_message,
          'cart_count' => count($cart->getItems()),
        ]);
      }
      
      $this->messenger()->addStatus($success_message);
    }
    catch (\Exception $e) {
      $this->logger->error('Error removing item from cart: @error', ['@error' => $e->getMessage()]);
      
      $error_message = $this->t('Unable to remove item from cart. Please try again.');
      
      if ($request->isXmlHttpRequest()) {
        return new JsonResponse([
          'success' => FALSE,
          'message' => $error_message,
        ], 500);
      }
      
      $this->messenger()->addError($error_message);
    }

    return new RedirectResponse($redirect_url->toString());
  }

  /**
   * Update cart quantity via AJAX.
   */
  public function updateQuantity(Request $request) {
    $variation_id = $request->request->get('variation_id');
    $quantity = (int) $request->request->get('quantity');
    
    $result = $this->cartOperations->updateQuantity($variation_id, $quantity);
    
    return new JsonResponse($result);
  }

  /**
   * Remove multiple items from cart.
   */
  public function removeMultiple(Request $request) {
    $variation_ids = $request->request->get('variation_ids', []);
    
    $result = [
      'success' => true,
      'message' => $this->t('Selected items removed successfully.'),
      'removed_count' => 0
    ];
    
    foreach ($variation_ids as $variation_id) {
      $item_result = $this->cartOperations->updateQuantity($variation_id, 0);
      if ($item_result['success']) {
        $result['removed_count']++;
      }
    }
    
    if ($result['removed_count'] === 0) {
      $result['success'] = false;
      $result['message'] = $this->t('No items were removed.');
    }
    
    return new JsonResponse($result);
  }

  /**
   * Clear wholesale cart.
   */
  public function clearCart(Request $request) {
    try {
      $result = $this->cartOperations->clearCart();
      
      if ($result['success']) {
        $this->messenger()->addStatus($result['message']);
      } else {
        $this->messenger()->addError($result['message']);
      }
      
      // 如果是AJAX请求，返回JSON
      if ($request->isXmlHttpRequest()) {
        return new JsonResponse($result);
      }
    }
    catch (\Exception $e) {
      $this->logger->error('Error clearing cart: @error', ['@error' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Unable to clear your wholesale cart. Please try again.'));
      
      if ($request->isXmlHttpRequest()) {
        return new JsonResponse([
          'success' => FALSE,
          'message' => $this->t('Unable to clear your wholesale cart. Please try again.'),
        ], 500);
      }
    }
    
    return $this->redirect('shim_product_hero.wholesale_cart');
  }

}