<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Form\FormStateInterface;

/**
 * Collects quantity data from form.
 */
class QuantityCollector {

  /**
   * Collect quantities from form state.
   */
  public function collectFromFormState(FormStateInterface $form_state): array {
    $quantities = [];
    
    // Collect from wholesale form
    $wholesale_quantities = $form_state->getValue('wholesale_quantities', []);
    foreach ($wholesale_quantities as $variation_id => $quantity) {
      $quantity = (int) $quantity;
      if ($quantity > 0) {
        $quantities[$variation_id] = $quantity;
      }
    }
    
    // Also check for direct quantity inputs
    $values = $form_state->getValues();
    foreach ($values as $key => $value) {
      if (strpos($key, 'quantity-') === 0 || strpos($key, 'variation_') === 0) {
        $quantity = (int) $value;
        if ($quantity > 0) {
          // Extract variation ID
          if (preg_match('/\d+$/', $key, $matches)) {
            $variation_id = $matches[0];
            $quantities[$variation_id] = $quantity;
          }
        }
      }
    }
    
    return $quantities;
  }

  /**
   * Validate quantities are in steps.
   */
  public function validateQuantities(array $quantities): bool {
    $config_manager = \Drupal::service('shim_product_hero.config_manager');
    $step = $config_manager->getQuantityStep();
    
    foreach ($quantities as $quantity) {
      if ($quantity > 0 && $quantity % $step !== 0) {
        return false;
      }
    }
    return true;
  }
}