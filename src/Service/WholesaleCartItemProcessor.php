<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Url;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Render\RendererInterface;

/**
 * Service to process wholesale cart items for display.
 */
class WholesaleCartItemProcessor {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected $loggerFactory;

  /**
   * The renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * Constructs a new WholesaleCartItemProcessor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger_factory
   *   The logger factory.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    LoggerChannelFactoryInterface $logger_factory,
    RendererInterface $renderer
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->loggerFactory = $logger_factory;
    $this->renderer = $renderer;
  }

  /**
   * Process cart items for template display.
   *
   * @param array $items
   *   The cart items.
   *
   * @return array
   *   Processed items with additional data.
   */
  public function processCartItems(array $items) {
    $processed_items = [];
    
    foreach ($items as $item) {
      $processed_item = $item;
      
      // 使用正确的产品标题
      if (isset($item['product_title'])) {
        $processed_item['product_title'] = $item['product_title'];
      } elseif (isset($item['title'])) {
        $processed_item['product_title'] = $item['title'];
      }
      
      // Add remove URL
      if (isset($item['order_item_id'])) {
        $processed_item['remove_url'] = Url::fromRoute('shim_product_hero.cart_remove_item', [
          'order_item_id' => $item['order_item_id'],
        ])->toString();
      }
      
      // Add product image and URL
      if (isset($item['variation_id'])) {
        $this->addProductData($processed_item, $item['variation_id']);
      }
      elseif (isset($item['product_id'])) {
        $this->addProductData($processed_item, NULL, $item['product_id']);
      }
      
      $processed_items[] = $processed_item;
    }
    
    return $processed_items;
  }

  /**
   * Add product data to item.
   *
   * @param array &$item
   *   The item to modify.
   * @param int|null $variation_id
   *   The variation ID.
   * @param int|null $product_id
   *   The product ID.
   */
  protected function addProductData(array &$item, $variation_id = NULL, $product_id = NULL) {
    $item['step'] = 50;
    try {
      // First try to get variation to access its field_photo
      if ($variation_id) {
        $variation = $this->entityTypeManager->getStorage('commerce_product_variation')->load($variation_id);
        if ($variation) {
          // Get product from variation
          $product = $variation->getProduct();
          
          // 确保有产品标题
          if ($product && empty($item['product_title'])) {
            $item['product_title'] = $product->label();
          }
          
          // 添加变体标题（如果有）
          if ($variation->label() && $variation->label() != $product->label()) {
            $item['variation_title'] = $variation->label();
          }
          
          // Get image from variation's field_photo
          if ($variation->hasField('field_photo') && !$variation->get('field_photo')->isEmpty()) {
            $image_field = $variation->get('field_photo')->first();
            $item['product_image'] = [
              '#theme' => 'image',
              '#uri' => $image_field->entity->getFileUri(),
              '#alt' => $image_field->alt ?: $item['product_title'],
              '#title' => $image_field->title ?: $item['product_title'],
              '#attributes' => [
                'class' => ['product-thumb'],
                'width' => 80,
                'height' => 80,
              ],
            ];
          }
          
          // Add product URL
          $item['product_url'] = $product->toUrl()->toString();
        }
      }
      // Fallback to product if no variation
      elseif ($product_id) {
        $product = $this->entityTypeManager->getStorage('commerce_product')->load($product_id);
        if ($product) {
          // 确保有产品标题
          if (empty($item['product_title'])) {
            $item['product_title'] = $product->label();
          }
          
          // Try to get first variation with image
          $variations = $product->getVariations();
          foreach ($variations as $variation) {
            if ($variation->hasField('field_photo') && !$variation->get('field_photo')->isEmpty()) {
              $image_field = $variation->get('field_photo')->first();
              $item['product_image'] = [
                '#theme' => 'image',
                '#uri' => $image_field->entity->getFileUri(),
                '#alt' => $image_field->alt ?: $item['product_title'],
                '#title' => $image_field->title ?: $item['product_title'],
                '#attributes' => [
                  'class' => ['product-thumb'],
                  'width' => 80,
                  'height' => 80,
                ],
              ];
              break;
            }
          }
          
          // Add product URL
          $item['product_url'] = $product->toUrl()->toString();
        }
      }
      
      // If no image found, add placeholder
      if (!isset($item['product_image'])) {
        $item['product_image'] = [
          '#markup' => '<div class="product-thumb placeholder">
            <i class="fas fa-image"></i>
          </div>',
        ];
      }
      
      // Render the image to HTML
      if (is_array($item['product_image'])) {
        $item['product_image_rendered'] = $this->renderer->renderPlain($item['product_image']);
      }
      
    }
    catch (\Exception $e) {
      $this->loggerFactory->get('shim_product_hero')->error('Error processing product data: @error', ['@error' => $e->getMessage()]);
      
      // Add placeholder on error
      $item['product_image_rendered'] = '<div class="product-thumb placeholder">
        <i class="fas fa-image"></i>
      </div>';
      
      // 确保至少有标题
      if (empty($item['product_title']) && isset($item['title'])) {
        $item['product_title'] = $item['title'];
      }
    }
  }

}