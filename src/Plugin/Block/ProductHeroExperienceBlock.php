<?php

namespace Drupal\shim_product_hero\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\shim_product_hero\Service\HeroVariantResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\shim_product_hero\Service\ProductImagePresenter;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;

/**
 * Provides Product Hero Experience block.
 *
 * @Block(
 *   id = "product_hero_experience",
 *   admin_label = @Translation("Product Hero Experience"),
 *   category = @Translation("Product")
 * )
 */
class ProductHeroExperienceBlock extends BlockBase implements ContainerFactoryPluginInterface {

  protected $variantResolver;
  protected $routeMatch;
  protected $imagePresenter;
  protected $formBuilder;
  protected $moduleHandler;

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    HeroVariantResolver $variant_resolver,
    RouteMatchInterface $route_match,
    ProductImagePresenter $image_presenter,
    FormBuilderInterface $form_builder,
    ModuleHandlerInterface $module_handler
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->variantResolver = $variant_resolver;
    $this->routeMatch = $route_match;
    $this->imagePresenter = $image_presenter;
    $this->formBuilder = $form_builder;
    $this->moduleHandler = $module_handler;
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('shim_product_hero.hero_variant_resolver'),
      $container->get('current_route_match'),
      $container->get('shim_product_hero.product_image_presenter'),
      $container->get('form_builder'),
      $container->get('module_handler')
    );
  }

  public function build(): array {
    // 只显示在产品页面
    $product = $this->routeMatch->getParameter('commerce_product');
    if (!$product instanceof ProductInterface) {
      return [];
    }

    $variant = $this->variantResolver->resolve();
    $image = $this->imagePresenter->present($product); // 传递 Product 对象
    
    // 获取产品名称
    $model_name = '';
    if ($product->hasField('field_model') && !$product->get('field_model')->isEmpty()) {
      $model_name = $product->get('field_model')->value;
    } else {
      $model_name = $product->label();
    }

    // 根据变体构建不同的内容
    if ($variant === 'B') {
      // Variant B: 只有图片和CTA按钮
      return [
        '#theme' => 'product_hero_variant_b',
        '#product' => [
          'model' => $model_name,
          'title' => $product->label(),
        ],
        '#image' => $image,
        '#cache' => [
          'contexts' => ['route', 'url.query_args:hero', 'user.roles:anonymous'],
          'tags' => $product->getCacheTags(),
          'max-age' => 0,
        ],
      ];
    } else {
      // Variant A: 包含表格形式表单
      $form = $this->formBuilder->getForm('Drupal\shim_product_hero\Form\SmartAddToCartForm', $product);
      
      return [
        '#theme' => 'product_hero_variant_a',
        '#product' => [
          'model' => $model_name,
          'title' => $product->label(),
        ],
        '#image' => $image,
        '#form' => $form,
        '#cache' => [
          'contexts' => ['route', 'url.query_args:hero', 'user.roles:anonymous'],
          'tags' => $product->getCacheTags(),
          'max-age' => 0,
        ],
      ];
    }
  }

  public function getCacheMaxAge() {
    return 0;
  }

}