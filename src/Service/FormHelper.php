<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\commerce_price\Price;

/**
 * Helper for form rendering.
 */
class FormHelper {

  /**
   * Get color attribute for variation.
   */
  public function getColorAttribute(ProductVariationInterface $variation): string {
    $fields = ['attribute_color', 'field_color', 'field_color_name'];
    
    foreach ($fields as $field) {
      if ($variation->hasField($field) && !$variation->get($field)->isEmpty()) {
        $value = $variation->get($field);
        if ($value->entity) {
          return $value->entity->label();
        }
        return $value->value;
      }
    }
    
    return t('N/A');
  }

  /**
   * Format price for display.
   */
  public function formatPrice($amount, string $currency_code = 'USD'): string {
    if ($amount instanceof Price) {
      $currency_code = $amount->getCurrencyCode();
      $amount = $amount->getNumber();
    }
    
    $currency_formatter = \Drupal::service('commerce_price.currency_formatter');
    return $currency_formatter->format($amount, $currency_code, ['currency_display' => 'symbol']);
  }

  /**
   * Build thumbnail HTML for variation.
   */
  public function buildThumbnail(ProductVariationInterface $variation, string $sku): string {
    if (!$variation->hasField('field_photo') || $variation->get('field_photo')->isEmpty()) {
      return '<div class="variation-thumb"><div class="no-image"><i class="fas fa-image"></i><span>No Image</span></div></div>';
    }
    
    $file = $variation->get('field_photo')->entity;
    if (!$file) {
      return '<div class="variation-thumb"><div class="no-image"><i class="fas fa-image"></i><span>No Image</span></div></div>';
    }
    
    $uri = $file->getFileUri();
    
    // Original image URL
    $original_url = \Drupal::service('file_url_generator')->generateAbsoluteString($uri);
    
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
      <a href="' . $original_url . '" class="image-popup" target="_blank" title="' . t('Click to enlarge') . '">
        ' . $image_html . '
        <div class="image-overlay">
          <i class="fas fa-search-plus"></i>
        </div>
      </a>
    </div>';
  }
}