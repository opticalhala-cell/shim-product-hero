<?php

namespace Drupal\shim_product_hero\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\HttpFoundation\RequestStack;

class HeroVariantResolver {

  protected ConfigFactoryInterface $configFactory;
  protected AccountProxyInterface $currentUser;
  protected RequestStack $requestStack;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    AccountProxyInterface $current_user,
    RequestStack $request_stack
  ) {
    $this->configFactory = $config_factory;
    $this->currentUser = $current_user;
    $this->requestStack = $request_stack;
  }

  /**
   * Decide which hero variant to use.
   *
   * @return string
   *   'A' or 'B'
   */
  public function resolve(): string {
    $request = $this->requestStack->getCurrentRequest();

    // 1️⃣ URL override (for manual testing)
    if ($request && $request->query->has('hero')) {
      $hero = strtoupper($request->query->get('hero'));
      if (in_array($hero, ['A', 'B'], TRUE)) {
        return $hero;
      }
    }

    // 2️⃣ Config default (manual switch)
    $config = $this->configFactory->get('shim_product_hero.settings');
    $default = strtoupper($config->get('default_variant') ?? 'A');

    // 3️⃣ Optional: simple smart logic
    if ($this->currentUser->isAnonymous()) {
      return 'B';
    }

    return in_array($default, ['A', 'B'], TRUE) ? $default : 'A';
  }

}
