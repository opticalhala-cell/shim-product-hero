<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Debug gate to control logging behavior.
 */
class DebugGate {

  /**
   * The config factory.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The current user.
   */
  protected AccountInterface $currentUser;

  /**
   * Rate limiting cache.
   */
  protected array $rateLimits = [];

  /**
   * Constructor.
   */
  public function __construct(ConfigFactoryInterface $config_factory, AccountInterface $current_user) {
    $this->configFactory = $config_factory;
    $this->currentUser = $current_user;
  }

  /**
   * Check if logging is allowed at this level.
   */
  public function isAllowed(string $level, string $context = ''): bool {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    // Level 0: 总是允许（前端控制台）
    if ($level === 'frontend') {
      return true;
    }
    
    // Level 1: 业务日志
    if ($level === 'business') {
      // 检查频率限制
      if (!$this->checkRateLimit($context)) {
        return false;
      }
      
      // 检查是否在高频路径
      if ($this->isHighFrequencyContext($context)) {
        return $config->get('debug.enabled') && $this->currentUser->hasPermission('administer commerce');
      }
      
      return $config->get('debug.enabled');
    }
    
    // Level 2: 错误日志
    if ($level === 'error') {
      return true; // 错误总是记录
    }
    
    // Level 3: 审计日志
    if ($level === 'audit') {
      return true; // 审计总是记录
    }
    
    return false;
  }

  /**
   * Check rate limiting.
   */
  protected function checkRateLimit(string $context): bool {
    $key = md5($context . '_' . $this->currentUser->id());
    $now = time();
    
    // 每10秒最多5次
    if (!isset($this->rateLimits[$key])) {
      $this->rateLimits[$key] = [
        'count' => 1,
        'timestamp' => $now,
      ];
      return true;
    }
    
    $limit = &$this->rateLimits[$key];
    
    if ($now - $limit['timestamp'] > 10) {
      // 重置计数器
      $limit['count'] = 1;
      $limit['timestamp'] = $now;
      return true;
    }
    
    if ($limit['count'] >= 5) {
      return false; // 超过频率限制
    }
    
    $limit['count']++;
    return true;
  }

  /**
   * Check if context is high frequency.
   */
  protected function isHighFrequencyContext(string $context): bool {
    $high_frequency_patterns = [
      'quantity_change',
      'input_change',
      'button_state',
      'quick_preview',
      'ajax_update',
    ];
    
    foreach ($high_frequency_patterns as $pattern) {
      if (strpos($context, $pattern) !== false) {
        return true;
      }
    }
    
    return false;
  }

  /**
   * Get debug configuration for frontend.
   */
  public function getFrontendConfig(): array {
    $config = $this->configFactory->get('shim_product_hero.settings');
    
    return [
      'enabled' => $config->get('debug.enabled'),
      'level' => $this->currentUser->hasPermission('administer commerce') ? 'verbose' : 'basic',
      'log_to_console' => true,
      'log_to_dblog' => false, // 前端永远不直接写 dblog
      'buffer_size' => 100,
      'export_on_error' => true,
      'rate_limit' => [
        'quantity_change' => 1000, // ms
        'preview_request' => 2000,
      ],
    ];
  }
}