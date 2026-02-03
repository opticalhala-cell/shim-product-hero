<?php
namespace Drupal\shim_product_hero\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Ajax\InvokeCommand;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\shim_product_hero\Service\ColorExtractor;
use Drupal\shim_product_hero\Service\WholesaleCartService;
use Drupal\shim_product_hero\Service\WholesalePreviewService;
use Drupal\shim_product_hero\Service\ConfigManager;

/**
 * Smart Wholesale Add to Cart Form
 */
class SmartAddToCartForm extends FormBase {

  protected $product;
  protected ColorExtractor $colorExtractor;
  protected WholesaleCartService $wholesaleCartService;
  protected WholesalePreviewService $wholesalePreviewService;
  protected ConfigManager $configManager;
  
  public function __construct(
    ColorExtractor $color_extractor,
    WholesaleCartService $wholesale_cart_service,
    WholesalePreviewService $wholesale_preview_service,
    ConfigManager $config_manager
  ) {
    $this->colorExtractor = $color_extractor;
    $this->wholesaleCartService = $wholesale_cart_service;
    $this->wholesalePreviewService = $wholesale_preview_service;
    $this->configManager = $config_manager;
  }
  
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('shim_product_hero.color_extractor'),
      $container->get('shim_product_hero.wholesale_cart'),
      $container->get('shim_product_hero.wholesale_preview'),
      $container->get('shim_product_hero.config_manager')
    );
  }
  
  public function getFormId() {
    return 'shim_product_hero_smart_add_to_cart_form';
  }
  
  public function buildForm(array $form, FormStateInterface $form_state, ProductInterface $product = NULL) {
    if (!$product) {
      return $form;
    }
    
    $this->product = $product;
    $product_id = $product->id();
    $step = $this->configManager->getQuantityStep();
    
    // Main container
    $form['#prefix'] = '<div id="wholesale-form-wrapper" class="wholesale-order-form-wrapper" data-product-id="' . $product_id . '" data-quantity-step="' . $step . '">';
    $form['#suffix'] = '</div>';
    $form['#tree'] = TRUE;
    $form['#attached']['library'][] = 'shim_product_hero/hero-styles';
    
    // 添加消息容器
    $form['message_container'] = [
      '#markup' => '<div id="message-container" class="message-container"></div>',
      '#weight' => -100,
    ];
    
    // 添加表单头部
    $form['header'] = [
      '#markup' => '
        <div class="wholesale-form-header">
          <h2 class="wholesale-title">' . $this->t('Wholesale Order') . '</h2>
          <div class="wholesale-instructions">
            <p class="instruction-item">
              <i class="fas fa-info-circle"></i>
              ' . $this->t('Quantity step: <strong>@step items</strong> (use +/- buttons)', ['@step' => $step]) . '
            </p>
            <p class="instruction-item">
              <i class="fas fa-percentage"></i>
              ' . $this->t('Volume discounts are automatically applied') . '
            </p>
          </div>
        </div>
      ',
      '#weight' => -99,
    ];
    
    // Hidden fields
    $form['product_id'] = [
      '#type' => 'hidden',
      '#value' => $product_id,
      '#attributes' => ['id' => 'product-id-field'],
    ];
    
    // Variations table
    $form['variations_section'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['variations-section']],
      '#weight' => 0,
    ];
    
    $form['variations_section']['title'] = [
      '#markup' => '<h3 class="section-title">' . $this->t('Select Quantities') . '</h3>',
    ];
    
    $form['variations_section']['variations_table'] = $this->buildVariationsTable($product, $step);
    
    // Summary section (简化版)
    $form['summary_section'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['summary-section']],
      '#weight' => 20,
    ];
    
    $form['summary_section']['title'] = [
      '#markup' => '<h3 class="section-title">' . $this->t('Order Summary') . '</h3>',
    ];
    
    $form['summary_section']['summary'] = $this->buildSummarySection();
    
    // Actions section
    $form['actions'] = [
      '#type' => 'actions',
      '#attributes' => ['class' => ['form-actions']],
      '#weight' => 30,
    ];
    
    $form['actions']['submit_order'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add to Wholesale Cart'),
      '#attributes' => [
        'class' => ['submit-order', 'button--primary', 'button--large'],
        'id' => 'submit-order-btn',
      ],
    ];
    
    // 添加 AJAX 回调
    $form['#submit'][] = '::submitForm';
    
    $form['#cache']['max-age'] = 0;
    
    return $form;
  }
  
  /**
   * Build variations table
   */
  protected function buildVariationsTable(ProductInterface $product, int $step): array {
    $variations = $product->getVariations();
    
    if (empty($variations)) {
      return [
        '#markup' => '<div class="alert alert-warning">' . $this->t('This product has no available variations.') . '</div>',
      ];
    }
    
    $header = [
      ['data' => $this->t('Image'), 'class' => ['thumb-header']],
      ['data' => $this->t('SKU'), 'class' => ['sku-header']],
      ['data' => $this->t('Color'), 'class' => ['color-header']],
      ['data' => $this->t('Unit Price'), 'class' => ['price-header']],
      ['data' => $this->t('Quantity'), 'class' => ['quantity-header']],
      ['data' => $this->t('Line Total'), 'class' => ['line-total-header']],
    ];
    
    $rows = [];
    foreach ($variations as $variation) {
      if (!$variation->isPublished() || !$variation->access('view')) {
        continue;
      }
      
      $rows[] = $this->buildVariationRow($variation, $step);
    }
    
    if (empty($rows)) {
      return [
        '#markup' => '<div class="alert alert-warning">' . $this->t('No variations available for ordering.') . '</div>',
      ];
    }
    
    return [
      '#type' => 'table',
      '#header' => $header,
      '#rows' => $rows,
      '#empty' => $this->t('No variations available'),
      '#attributes' => [
        'class' => ['wholesale-variations-table', 'table', 'table-hover'],
        'id' => 'wholesale-variations-table',
      ],
      '#prefix' => '<div class="table-responsive">',
      '#suffix' => '</div>',
    ];
  }

  /**
   * Build variation row
   */
  protected function buildVariationRow(ProductVariationInterface $variation, int $step): array {
    $variation_id = $variation->id();
    $sku = $variation->getSku();
    $price = $variation->getPrice();
    $unit_price = $price ? $price->getNumber() : 0;
    $currency = $price ? $price->getCurrencyCode() : 'USD';
    
    // Format price
    $price_formatted = 'N/A';
    if ($price) {
      $price_formatted = \Drupal::service('commerce_price.currency_formatter')
        ->format($unit_price, $currency, ['currency_display' => 'symbol']);
    }
    
    // Thumbnail
    $thumb_html = $this->buildThumbnail($variation, $sku);
    
    // Color attribute
    $color_display = $this->colorExtractor->getColorDisplay($variation);
    
    // Quantity input with increment/decrement buttons
    $quantity_input = $this->buildQuantityInput($variation_id, $step);
    
    // Line total
    $line_total_html = '<span class="line-total" data-variation-id="' . $variation_id . '" id="line-total-' . $variation_id . '">$0.00</span>';
    
    return [
      'data' => [
        ['data' => ['#markup' => $thumb_html], 'class' => ['thumb-cell']],
        ['data' => ['#markup' => '<span class="sku-value">' . $sku . '</span>'], 'class' => ['sku-cell']],
        ['data' => ['#markup' => '<div class="color-cell-content">' . $color_display . '</div>'], 'class' => ['color-cell']],
        ['data' => ['#markup' => '<span class="price-value">' . $price_formatted . '</span>'], 'class' => ['price-cell']],
        ['data' => $quantity_input, 'class' => ['quantity-cell']],
        ['data' => ['#markup' => $line_total_html], 'class' => ['line-total-cell']],
      ],
      'class' => ['variation-row', 'variation-' . $variation_id],
      'data-variation-id' => $variation_id,
    ];
  }
  
  /**
   * Build quantity input with increment/decrement buttons
   */
  protected function buildQuantityInput(string $variation_id, int $step): array {
    // 获取变体的单价
    $unit_price = 0;
    foreach ($this->product->getVariations() as $variation) {
      if ($variation->id() == $variation_id) {
        $price = $variation->getPrice();
        $unit_price = $price ? $price->getNumber() : 0;
        break;
      }
    }
    
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['quantity-input-wrapper']],
      
      'control_wrapper' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['quantity-control']],
        
        'decrement' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => '',
          '#attributes' => [
            'type' => 'button',
            'class' => ['quantity-decrement', 'btn', 'btn-sm', 'btn-outline-secondary'],
            'data-variation-id' => $variation_id,
            'data-step' => $step,
            'aria-label' => $this->t('Decrease quantity'),
          ],
          '#value' => '<i class="fas fa-minus"></i>',
        ],
        
        'input' => [
          '#type' => 'number',
          '#title' => $this->t('Quantity'),
          '#title_display' => 'invisible',
          '#default_value' => 0,
          '#min' => 0,
          '#step' => $step,
          '#attributes' => [
            'class' => ['quantity-input', 'form-control', 'form-control-sm'],
            'data-variation-id' => $variation_id,
            'data-unit-price' => $unit_price,
            'id' => 'quantity-' . $variation_id,
            'style' => 'width: 80px; text-align: center;',
          ],
        ],
        
        'increment' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#value' => '',
          '#attributes' => [
            'type' => 'button',
            'class' => ['quantity-increment', 'btn', 'btn-sm', 'btn-outline-secondary'],
            'data-variation-id' => $variation_id,
            'data-step' => $step,
            'aria-label' => $this->t('Increase quantity'),
          ],
          '#value' => '<i class="fas fa-plus"></i>',
        ],
      ],
      
      'hint' => [
        '#markup' => '<small class="step-hint text-muted d-block mt-1">' . 
                    $this->t('Step: @step', ['@step' => $step]) . 
                    '</small>',
      ],
    ];
  }

  protected function getVariationUnitPrice($variation_id): float {
    foreach ($this->product->getVariations() as $variation) {
      if ($variation->id() == $variation_id) {
        $price = $variation->getPrice();
        return $price ? $price->getNumber() : 0;
      }
    }
    return 0;
  }
  
  /**
   * Build summary section
   */
  protected function buildSummarySection(): array {
    return [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'wholesale-summary', 
        'class' => ['wholesale-summary'],
      ],
      
      'calculations' => [
        '#markup' => '
          <div class="summary-calculations">
            <div class="calculation-row">
              <span class="calculation-label">' . $this->t('Total Items:') . '</span>
              <span class="calculation-value total-quantity">0</span>
            </div>
            <div class="calculation-row">
              <span class="calculation-label">' . $this->t('Original Subtotal:') . '</span>
              <span class="calculation-value original-subtotal">$0.00</span>
            </div>
            <div class="calculation-row savings-row">
              <span class="calculation-label">' . $this->t('Volume Savings:') . '</span>
              <span class="calculation-value savings">-$0.00</span>
              <span class="savings-percentage">(0%)</span>
            </div>
            <div class="calculation-row tier-row">
              <span class="calculation-label">' . $this->t('Applied Tier:') . '</span>
              <span class="calculation-value tier-name">Standard Price</span>
            </div>
            <div class="calculation-row total-row">
              <span class="calculation-label">' . $this->t('Final Total:') . '</span>
              <span class="calculation-value final-total">$0.00</span>
            </div>
          </div>
        ',
      ],
      
      'tier_info' => [
        '#markup' => '
          <div class="tier-info-section">
            <h4 class="tier-info-title">
              <i class="fas fa-chart-line"></i>
              ' . $this->t('Volume Discount Tiers') . '
            </h4>
            <div class="tier-info-content">
              <div class="tier-item">
                <span class="tier-range">1-49 items</span>
                <span class="tier-discount">0% discount</span>
              </div>
              <div class="tier-item">
                <span class="tier-range">50-299 items</span>
                <span class="tier-discount">10% discount</span>
              </div>
              <div class="tier-item">
                <span class="tier-range">300-999 items</span>
                <span class="tier-discount">15% discount</span>
              </div>
              <div class="tier-item">
                <span class="tier-range">1000-4999 items</span>
                <span class="tier-discount">20% discount</span>
              </div>
              <div class="tier-item">
                <span class="tier-range">5000+ items</span>
                <span class="tier-discount">25-30% discount</span>
              </div>
            </div>
          </div>
        ',
      ],
    ];
  }

  /**
   * Build thumbnail
   */
  protected function buildThumbnail(ProductVariationInterface $variation, string $sku): string {
    if (!$variation->hasField('field_photo') || $variation->get('field_photo')->isEmpty()) {
      return '<div class="variation-thumb"><div class="no-image"><i class="fas fa-image"></i><span>No Image</span></div></div>';
    }
    
    $file = $variation->get('field_photo')->entity;
    if (!$file) {
      return '<div class="variation-thumb"><div class="no-image"><i class="fas fa-image"></i><span>No Image</span></div></div>';
    }
    
    $uri = $file->getFileUri();
    $original_url = \Drupal::service('file_url_generator')
      ->generateAbsoluteString($uri);
    
    // Thumbnail with image style
    $image = [
      '#theme' => 'image_style',
      '#style_name' => 'thumbnail',
      '#uri' => $uri,
      '#alt' => $sku,
      '#attributes' => [
        'class' => ['variation-image'],
        'loading' => 'lazy',
        'title' => $sku,
      ],
    ];
    
    $image_html = \Drupal::service('renderer')->renderPlain($image);
    
    return '<div class="variation-thumb">
      <a href="' . $original_url . '" class="image-popup" target="_blank" title="' . $this->t('Click to enlarge') . '">
        ' . $image_html . '
        <div class="image-overlay">
          <i class="fas fa-search-plus"></i>
        </div>
      </a>
    </div>';
  }

  /**
   * Submit form
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // 获取表单中的数量值
    $quantities = $form_state->getValue('quantity', []);
    
    if (empty($quantities)) {
      $this->messenger()->addError($this->t('Please select at least one variation and enter quantity'));
      return;
    }
    
    // 过滤掉数量为0的变体
    $filtered_quantities = [];
    $variations = [];
    
    foreach ($this->product->getVariations() as $variation) {
      $vid = $variation->id();
      $qty = isset($quantities[$vid]) ? (int) $quantities[$vid] : 0;
      
      if ($qty > 0) {
        $filtered_quantities[$vid] = $qty;
        $variations[$vid] = $variation;
      }
    }
    
    if (empty($filtered_quantities)) {
      $this->messenger()->addError($this->t('Please enter quantity for at least one variation'));
      return;
    }
    
    try {
      // 添加到批发购物车
      $order = $this->wholesaleCartService->addToCart($variations, $filtered_quantities);
      
      $this->messenger()->addStatus($this->t('Successfully added to wholesale cart!'));
      
      // 重定向到购物车页面
      $form_state->setRedirect('commerce_cart.page');
      
    } catch (\Exception $e) {
      $this->messenger()->addError($this->t('Failed to add to cart: @error', ['@error' => $e->getMessage()]));
    }
  }
}