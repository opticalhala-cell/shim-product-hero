<?php

namespace Drupal\shim_product_hero\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Debug log controller - SIMPLE AND SAFE.
 */
class DebugLogController {

  /**
   * Handle debug log submissions - NO DEPENDENCIES.
   */
  public function log(Request $request) {
    // IMMEDIATE JSON RESPONSE - no checks, no dependencies
    return new JsonResponse(['status' => 'disabled'], 200);
  }

}