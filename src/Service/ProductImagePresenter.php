<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\image\Entity\ImageStyle;

class ProductImagePresenter {

  protected ConfigFactoryInterface $configFactory;
  protected FileUrlGeneratorInterface $fileUrlGenerator;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    FileUrlGeneratorInterface $file_url_generator
  ) {
    $this->configFactory = $config_factory;
    $this->fileUrlGenerator = $file_url_generator;
  }

  /**
   * 显示产品图片，支持 Product 或 ProductVariation
   */
  public function present($entity): array {
    $config = $this->configFactory->get('shim_product_hero.settings');
    $watermark_text = $config->get('brand_text') ?? 'SHIM SIGHT';
    
    $image = [
      'url' => '',
      'raw_url' => '',
      'alt' => '',
      'watermark' => $watermark_text,
    ];

    // 如果是 ProductVariation
    if ($entity instanceof ProductVariationInterface) {
      $image['alt'] = $entity->label();
      $image = $this->getVariationImage($entity, $image);
    }
    // 如果是 Product
    elseif ($entity instanceof ProductInterface) {
      $image['alt'] = $entity->label();
      $image = $this->getProductImage($entity, $image);
    }

    // 如果没有图片，使用本地占位符
    if (empty($image['url'])) {
      $image = $this->getLocalPlaceholder($image);
    }

    return $image;
  }

  /**
   * 获取变体图片 - 专门从 field_photo 字段获取
   */
  protected function getVariationImage(ProductVariationInterface $variation, array $image): array {
    // 专门从 field_photo 字段获取图片
    if ($variation->hasField('field_photo') && !$variation->get('field_photo')->isEmpty()) {
      $file = $variation->get('field_photo')->entity;
      if ($file) {
        $uri = $file->getFileUri();
        
        // 主图使用 large 样式
        if ($image_style = ImageStyle::load('large')) {
          $image['url'] = $image_style->buildUrl($uri);
        } else {
          $image['url'] = $this->fileUrlGenerator->generateAbsoluteString($uri);
        }
        
        // 原图用于背景模糊
        $image['raw_url'] = $this->fileUrlGenerator->generateAbsoluteString($uri);
        return $image;
      }
    }
    
    return $image;
  }

  /**
   * 获取产品图片 - 从默认变体的 field_photo 获取
   */
  protected function getProductImage(ProductInterface $product, array $image): array {
    // 优先从默认变体获取图片
    $default_variation = $product->getDefaultVariation();
    if ($default_variation) {
      $result = $this->getVariationImage($default_variation, $image);
      if (!empty($result['url'])) {
        return $result;
      }
    }
    
    // 如果默认变体没有图片，从任意变体获取
    $variations = $product->getVariations();
    foreach ($variations as $variation) {
      $result = $this->getVariationImage($variation, $image);
      if (!empty($result['url'])) {
        return $result;
      }
    }

    return $image;
  }

  /**
   * 获取本地占位符图片（避免外部请求）
   */
  protected function getLocalPlaceholder(array $image): array {
    // 创建简单的SVG占位符
    $product_name = $image['alt'] ?: 'Product';
    $display_name = strlen($product_name) > 30 ? substr($product_name, 0, 27) . '...' : $product_name;
    
    $svg = '<?xml version="1.0" encoding="UTF-8"?>
    <svg width="400" height="500" xmlns="http://www.w3.org/2000/svg">
      <rect width="100%" height="100%" fill="#f5f5f5"/>
      <rect x="50" y="50" width="300" height="300" fill="#e0e0e0" stroke="#ccc" stroke-width="1"/>
      <text x="200" y="200" text-anchor="middle" font-family="Arial, sans-serif" font-size="18" fill="#666">' 
      . htmlspecialchars($display_name) . '</text>
      <text x="200" y="230" text-anchor="middle" font-family="Arial, sans-serif" font-size="14" fill="#999">No Image</text>
      <text x="200" y="450" text-anchor="middle" font-family="Arial, sans-serif" font-size="12" fill="#ccc" letter-spacing="2">SHIM SIGHT</text>
    </svg>';
    
    $data_uri = 'data:image/svg+xml;base64,' . base64_encode($svg);
    
    $image['url'] = $data_uri;
    $image['raw_url'] = $data_uri;
    
    return $image;
  }

}