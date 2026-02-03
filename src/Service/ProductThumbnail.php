<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\file\FileInterface;
use Drupal\image\Entity\ImageStyle;

/**
 * Service to handle product thumbnail generation.
 */
class ProductThumbnail {

  protected $fileUrlGenerator;

  public function __construct($file_url_generator) {
    $this->fileUrlGenerator = $file_url_generator;
  }

  /**
   * Generate thumbnail HTML for variation.
   */
  public function generateThumbnail($variation, $image_style = 'thumbnail'): string {
    if (!$variation->hasField('field_photo') || $variation->get('field_photo')->isEmpty()) {
      return $this->generatePlaceholder();
    }
    
    $file = $variation->get('field_photo')->entity;
    if (!$file) {
      return $this->generatePlaceholder();
    }
    
    $uri = $file->getFileUri();
    $original_url = $this->fileUrlGenerator->generateAbsoluteString($uri);
    
    // Generate image style URL
    $style = ImageStyle::load($image_style);
    if ($style) {
      $image_url = $style->buildUrl($uri);
    } else {
      $image_url = $this->fileUrlGenerator->generateAbsoluteString($uri);
    }
    
    return '
    <div class="product-thumbnail">
      <a href="' . $original_url . '" class="image-popup" data-lightbox="product-gallery">
        <img src="' . $image_url . '" alt="' . htmlspecialchars($variation->getSku()) . '" 
             class="variation-image" loading="lazy">
        <div class="image-overlay">
          <i class="fas fa-search-plus"></i>
        </div>
      </a>
    </div>';
  }

  /**
   * Generate placeholder image.
   */
  protected function generatePlaceholder(): string {
    return '
    <div class="product-thumbnail placeholder">
      <div class="placeholder-content">
        <i class="fas fa-image"></i>
        <span>No Image</span>
      </div>
    </div>';
  }
}