<?php

namespace Drupal\shim_product_hero\Utility;

use Drupal\Core\Entity\EntityInterface;

/**
 * Safe debug utility to prevent serialization errors.
 */
class SafeDebug {

  /**
   * Sanitize data for logging - removes unserializable objects.
   */
  public static function sanitize($data): mixed {
    if (is_scalar($data) || is_null($data)) {
      return $data;
    }
    
    if (is_array($data)) {
      return array_map([self::class, 'sanitize'], $data);
    }
    
    if (is_object($data)) {
      // For entities, return just ID and type
      if ($data instanceof EntityInterface) {
        return [
          '__entity__' => [
            'id' => $data->id(),
            'type' => $data->getEntityTypeId(),
            'bundle' => $data->bundle(),
          ],
        ];
      }
      
      // For any other object, return class name
      return ['__object__' => get_class($data)];
    }
    
    return $data;
  }

  /**
   * Log safely - ensures no unserializable data.
   */
  public static function log(string $message, $data = [], string $channel = 'shim_product_hero'): void {
    try {
      $sanitized_data = self::sanitize($data);
      
      \Drupal::logger($channel)->debug('@message', [
        '@message' => json_encode([
          'timestamp' => date('Y-m-d H:i:s'),
          'message' => $message,
          'data' => $sanitized_data,
        ], JSON_THROW_ON_ERROR),
      ]);
    } catch (\Throwable $e) {
      // Silently fail - don't let logging cause more errors
    }
  }

  /**
   * Extract safe data from entity for debugging.
   */
  public static function safeEntityData($entity): array {
    if (!$entity || !is_object($entity)) {
      return [];
    }
    
    try {
      if ($entity instanceof EntityInterface) {
        return [
          'id' => $entity->id(),
          'type' => $entity->getEntityTypeId(),
          'bundle' => $entity->bundle(),
          'label' => $entity->label(),
        ];
      }
    } catch (\Throwable $e) {
      // Silently fail
    }
    
    return [];
  }

  /**
   * Check if value is serializable.
   */
  public static function isSerializable($value): bool {
    try {
      serialize($value);
      return true;
    } catch (\Throwable $e) {
      return false;
    }
  }
}