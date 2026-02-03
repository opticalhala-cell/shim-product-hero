<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Component\Serialization\Json;

/**
 * Debug logger with promotion and coupon specific logging.
 */
class DebugLogger {

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Constructor.
   */
  public function __construct(ConfigFactoryInterface $config_factory) {
    $this->configFactory = $config_factory;
  }

  /**
   * L0: 纯前端日志（不记录到后端）
   */
  public function logFrontend(string $message, array $data = []): void {
    // 只输出到前端控制台，不记录到任何后端存储
    // 这个方法只供前端调用，实际无操作
  }

  /**
   * L1: 业务逻辑日志（低频，关键路径）
   */
  public function logBusiness(string $message, array $data = [], string $channel = 'shim_product_hero'): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if (!$config->get('debug.enabled')) {
      return;
    }

    // 检查是否在高频路径中
    if ($this->isHighFrequencyPath()) {
      // 高频路径：只记录到文件，不写数据库
      $this->logToFileOnly([
        'timestamp' => date('Y-m-d H:i:s'),
        'level' => 'business',
        'channel' => $channel,
        'message' => $message,
        'data' => $data,
        'high_frequency' => true,
      ]);
      return;
    }

    // 低频路径：正常记录
    \Drupal::logger($channel)->info('@message', [
      '@message' => Json::encode([
        'timestamp' => date('Y-m-d H:i:s'),
        'message' => $message,
        'data' => $data,
      ]),
    ]);
  }

  /**
   * L2: 错误和异常日志
   */
  public function logError(\Throwable $exception, string $context = '', array $data = []): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    $log_data = [
      'timestamp' => date('Y-m-d H:i:s'),
      'context' => $context,
      'exception' => [
        'message' => $exception->getMessage(),
        'code' => $exception->getCode(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
      ],
      'data' => $data,
    ];

    // 错误总是记录到数据库
    \Drupal::logger('shim_product_hero_error')->error(
      'Error in @context: @message',
      [
        '@context' => $context,
        '@message' => Json::encode($log_data),
      ]
    );

    // 同时记录到文件
    if ($config->get('debug.log_to_file')) {
      $this->logToFile($log_data);
    }
  }

  /**
   * L3: 审计日志（极低频）
   */
  public function logAudit(string $action, array $details): void {
    // 审计日志永远记录到数据库
    \Drupal::logger('shim_product_hero_audit')->notice('@action: @details', [
      '@action' => $action,
      '@details' => Json::encode([
        'timestamp' => date('Y-m-d H:i:s'),
        'user' => \Drupal::currentUser()->id(),
        'details' => $details,
      ]),
    ]);
  }

  /**
   * 只记录到文件，不写数据库
   */
  protected function logToFileOnly(array $data): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    $file_path = $config->get('debug.debug_file') . '.high_freq';
    
    if (empty($file_path)) {
      return;
    }
    
    try {
      $log_line = sprintf(
        "[%s] %s\n",
        date('Y-m-d H:i:s'),
        Json::encode($data)
      );
      
      $directory = dirname($file_path);
      if (!file_exists($directory)) {
        mkdir($directory, 0775, true);
      }
      
      // 限制高频日志文件大小（1MB）
      if (file_exists($file_path) && filesize($file_path) > 1048576) {
        $this->rotateLogFile($file_path);
      }
      
      file_put_contents($file_path, $log_line, FILE_APPEND | LOCK_EX);
      
    } catch (\Exception $e) {
      // 文件日志失败时静默处理
    }
  }

  /**
   * 日志文件轮转
   */
  protected function rotateLogFile(string $file_path): void {
    $backup_path = $file_path . '.' . date('YmdHis');
    if (file_exists($file_path)) {
      rename($file_path, $backup_path);
    }
  }

  /**
   * 处理前端调试缓冲区数据
   */
  public function processFrontendDebug(array $buffer_data): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if (!$config->get('debug.enabled')) {
      return;
    }
    
    // 只记录到文件，不写数据库
    $this->logToFileOnly([
      'timestamp' => date('Y-m-d H:i:s'),
      'type' => 'frontend_buffer',
      'data' => $buffer_data,
    ]);
    
    // 只有在真正需要调试时才记录到数据库
    if ($config->get('debug.promotion_debug')) {
      \Drupal::logger('shim_product_hero_frontend')->debug(
        'Frontend buffer: @data',
        ['@data' => Json::encode($buffer_data)]
      );
    }
  }


  /**
   * 检查是否在高频路径中
   */
  protected function isHighFrequencyPath(): bool {
    $request = \Drupal::request();
    
    // 检查是否是AJAX请求
    if ($request->isXmlHttpRequest()) {
      return true;
    }
    
    // 检查是否是数量更新相关的路由
    $route_name = \Drupal::routeMatch()->getRouteName();
    $high_frequency_routes = [
      'shim_product_hero.ajax_update',
      'shim_product_hero.quick_preview',
      'shim_product_hero.update_promotion',
    ];
    
    if (in_array($route_name, $high_frequency_routes)) {
      return true;
    }
    
    // 检查是否是表单提交
    $form_id = $request->request->get('form_id');
    if (strpos($form_id ?? '', 'shim_smart_add_to_cart_form') !== false) {
      return true;
    }
    
    return false;
  }


  /**
   * Log promotion debug information.
   */
  public function logPromotionDebug(\Throwable $exception, string $context, array $data): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    $log_data = [
      'timestamp' => date('Y-m-d H:i:s'),
      'type' => 'promotion_debug',
      'context' => $context,
      'exception' => [
        'message' => $exception->getMessage(),
        'code' => $exception->getCode(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
      ],
    ];
    
    // Add promotion-specific data
    if (isset($data['product'])) {
      $log_data['product'] = [
        'id' => $data['product']->id(),
        'title' => $data['product']->label(),
      ];
    }
    
    if (isset($data['quantities'])) {
      $log_data['quantities'] = $data['quantities'];
    }
    
    if (isset($data['coupon_code'])) {
      $log_data['coupon_code'] = $data['coupon_code'];
    }
    
    // Log to Drupal logger with promotion channel
    \Drupal::logger('shim_product_hero_promotion')->debug(
      'Promotion debug: @message',
      ['@message' => Json::encode($log_data)]
    );
    
    // Log to file if enabled
    if ($config->get('debug.log_to_file')) {
      $this->logToFile($log_data);
    }
  }

  /**
   * Log coupon debug information.
   */
  public function logCouponDebug(\Throwable $exception, string $context, array $data): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    $log_data = [
      'timestamp' => date('Y-m-d H:i:s'),
      'type' => 'coupon_debug',
      'context' => $context,
      'exception' => [
        'message' => $exception->getMessage(),
        'code' => $exception->getCode(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
      ],
    ];
    
    // Add coupon-specific data
    if (isset($data['coupon_code'])) {
      $log_data['coupon_code'] = $data['coupon_code'];
    }
    
    if (isset($data['order_id'])) {
      $log_data['order_id'] = $data['order_id'];
    }
    
    // Log to Drupal logger with coupon channel
    \Drupal::logger('shim_product_hero_coupon')->debug(
      'Coupon debug: @message',
      ['@message' => Json::encode($log_data)]
    );
    
    // Log to file if enabled
    if ($config->get('debug.log_to_file')) {
      $this->logToFile($log_data);
    }
  }

  /**
   * General logging method.
   */
  public function log(string $message, array $data = [], string $type = 'info'): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    if (!$config->get('debug.enabled')) {
      return;
    }
    
    $log_entry = [
      'timestamp' => date('Y-m-d H:i:s'),
      'type' => $type,
      'message' => $message,
      'data' => $data,
    ];
    
    // Determine log level
    $log_level = $config->get('debug.log_level') ?: 'info';
    
    // Log to Drupal
    \Drupal::logger('shim_product_hero_debug')->$log_level('@message', [
      '@message' => Json::encode($log_entry),
    ]);
    
    // Log to file if enabled
    if ($config->get('debug.log_to_file')) {
      $this->logToFile($log_entry);
    }
  }

  /**
   * Log to file.
   */
  public function logToFile(array $data): void {
    $config = $this->configFactory->get('shim_product_hero.settings');
    $file_path = $config->get('debug.debug_file');
    
    if (empty($file_path)) {
      return;
    }
    
    try {
      // Prepare log line
      $log_line = sprintf(
        "[%s] %s\n",
        date('Y-m-d H:i:s'),
        Json::encode($data)
      );
      
      // Write to file
      $directory = dirname($file_path);
      if (!file_exists($directory)) {
        mkdir($directory, 0775, true);
      }
      
      file_put_contents($file_path, $log_line, FILE_APPEND | LOCK_EX);
      
    } catch (\Exception $e) {
      // Silently fail if file logging fails
    }
  }

  /**
   * Generate debug report for promotions.
   */
  public function generatePromotionDebugReport($order, $context = ''): array {
    $report = [
      'timestamp' => date('Y-m-d H:i:s'),
      'context' => $context,
      'order_info' => [],
      'promotion_analysis' => [],
      'adjustments' => [],
    ];
    
    if ($order) {
      // Order information
      $report['order_info'] = [
        'id' => $order->id(),
        'type' => $order->bundle(),
        'store_id' => $order->getStoreId(),
        'state' => $order->getState()->getId(),
        'total' => $order->getTotalPrice() ? $order->getTotalPrice()->toArray() : null,
        'subtotal' => $order->getSubtotalPrice() ? $order->getSubtotalPrice()->toArray() : null,
        'item_count' => count($order->getItems()),
      ];
      
      // Load all promotions
      $promotion_storage = \Drupal::entityTypeManager()->getStorage('commerce_promotion');
      $promotions = $promotion_storage->loadMultiple();
      
      foreach ($promotions as $promotion) {
        if (!$promotion->isEnabled()) {
          continue;
        }
        
        $analysis = [
          'promotion_id' => $promotion->id(),
          'label' => $promotion->label(),
          'conditions_met' => false,
          'offer_type' => $promotion->getOffer()->getPluginId(),
          'conditions' => [],
        ];
        
        // Check conditions
        $conditions = $promotion->getConditions();
        foreach ($conditions as $condition) {
          $analysis['conditions'][] = [
            'plugin' => $condition->getPluginId(),
            'configuration' => $condition->getConfiguration(),
          ];
        }
        
        $report['promotion_analysis'][] = $analysis;
      }
      
      // Current adjustments
      foreach ($order->getAdjustments() as $adjustment) {
        $report['adjustments'][] = [
          'type' => $adjustment->getType(),
          'label' => $adjustment->getLabel(),
          'amount' => $adjustment->getAmount()->toArray(),
          'source_id' => $adjustment->getSourceId(),
        ];
      }
    }
    
    return $report;
  }

  /**
   * Generate debug report for coupons.
   */
  public function generateCouponDebugReport($coupon_code, $coupon = null, $context = ''): array {
    $report = [
      'timestamp' => date('Y-m-d H:i:s'),
      'context' => $context,
      'coupon_code' => $coupon_code,
      'coupon_info' => [],
      'validation_result' => [],
    ];
    
    if ($coupon) {
      $report['coupon_info'] = [
        'id' => $coupon->id(),
        'promotion_id' => $coupon->getPromotionId(),
        'usage_limit' => $coupon->getUsageLimit(),
        'usage_count' => $coupon->getUsageCount(),
        'enabled' => $coupon->isEnabled(),
      ];
      
      // Load associated promotion
      $promotion_storage = \Drupal::entityTypeManager()->getStorage('commerce_promotion');
      $promotion = $promotion_storage->load($coupon->getPromotionId());
      
      if ($promotion) {
        $report['coupon_info']['promotion'] = [
          'id' => $promotion->id(),
          'label' => $promotion->label(),
          'enabled' => $promotion->isEnabled(),
          'conditions' => $promotion->getConditions()->getConfiguration(),
          'offer' => $promotion->getOffer()->getConfiguration(),
        ];
      }
    }
    
    return $report;
  }
}