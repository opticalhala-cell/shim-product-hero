<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\commerce_product\Entity\ProductVariationInterface;

/**
 * Service to extract color attributes from product variations.
 */
class ColorExtractor {

  /**
   * Extract color value from variation.
   */
  public function extractColor(ProductVariationInterface $variation): string {
    // Try different field names
    $field_names = [
      'attribute_color',
      'field_color',
      'field_color_name',
      'field_product_color',
      'color',
    ];
    
    foreach ($field_names as $field_name) {
      if ($variation->hasField($field_name) && !$variation->get($field_name)->isEmpty()) {
        $field = $variation->get($field_name);
        
        // Handle entity reference fields
        if ($field->entity) {
          return $field->entity->label();
        }
        
        // Handle text fields
        if ($field->value) {
          return $field->value;
        }
      }
    }
    
    return 'N/A';
  }

  /**
   * Get color with swatch if available.
   */
  public function getColorDisplay(ProductVariationInterface $variation): string {
    $color = $this->extractColor($variation);
    
    // Check if we have a color code field
    if ($variation->hasField('field_color_code') && !$variation->get('field_color_code')->isEmpty()) {
      $color_code = $variation->get('field_color_code')->value;
      return '<span class="color-with-swatch">
        <span class="color-swatch" style="background-color: ' . $color_code . '"></span>
        <span class="color-name">' . $color . '</span>
      </span>';
    }
    
    return '<span class="color-name">' . $color . '</span>';
  }
}