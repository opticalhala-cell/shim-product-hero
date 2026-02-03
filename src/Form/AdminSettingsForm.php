<?php
// modules/shim_product_hero/src/Form/AdminSettingsForm.php

namespace Drupal\shim_product_hero\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Admin settings form for Shim Product Hero.
 */
class AdminSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['shim_product_hero.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'shim_product_hero_admin_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('shim_product_hero.settings');

    $form['wholesale'] = [
      '#type' => 'details',
      '#title' => $this->t('Wholesale Settings'),
      '#open' => TRUE,
    ];

    $form['wholesale']['min_quantity'] = [
      '#type' => 'number',
      '#title' => $this->t('Minimum Quantity'),
      '#description' => $this->t('Minimum quantity required for wholesale orders.'),
      '#default_value' => $config->get('wholesale.min_quantity') ?: 12,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];

    $form['wholesale']['default_multiple'] = [
      '#type' => 'number',
      '#title' => $this->t('Default Quantity Multiple'),
      '#description' => $this->t('Default step for quantity increments in the form.'),
      '#default_value' => $config->get('wholesale.default_multiple') ?: 12,
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
    ];

    $form['wholesale']['enable_quantity_suggestions'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Quantity Suggestions'),
      '#description' => $this->t('Show quantity suggestions based on multiples.'),
      '#default_value' => $config->get('wholesale.enable_quantity_suggestions') ?? TRUE,
    ];

    $form['performance'] = [
      '#type' => 'details',
      '#title' => $this->t('Performance Settings'),
    ];

    $form['performance']['cache_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Caching'),
      '#description' => $this->t('Enable caching for temporary orders and preview results.'),
      '#default_value' => $config->get('performance.cache_enabled') ?? TRUE,
    ];

    $form['performance']['cache_duration'] = [
      '#type' => 'number',
      '#title' => $this->t('Cache Duration (seconds)'),
      '#description' => $this->t('How long to cache temporary data (300 = 5 minutes).'),
      '#default_value' => $config->get('performance.cache_duration') ?: 300,
      '#min' => 60,
      '#step' => 60,
      '#states' => [
        'visible' => [
          ':input[name="cache_enabled"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['performance']['preview_timeout'] = [
      '#type' => 'number',
      '#title' => $this->t('Preview Timeout (seconds)'),
      '#description' => $this->t('Maximum time for preview calculations.'),
      '#default_value' => $config->get('performance.preview_timeout') ?: 30,
      '#min' => 5,
      '#step' => 1,
    ];

    $form['debug'] = [
      '#type' => 'details',
      '#title' => $this->t('Debug Settings'),
      '#description' => $this->t('Enable debug mode for troubleshooting.'),
    ];

    $form['debug']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Debug Mode'),
      '#description' => $this->t('Enable detailed logging and debug information.'),
      '#default_value' => $config->get('debug.enabled') ?? FALSE,
    ];

    $form['debug']['log_level'] = [
      '#type' => 'select',
      '#title' => $this->t('Log Level'),
      '#description' => $this->t('Level of detail for debug logging.'),
      '#options' => [
        'debug' => $this->t('Debug'),
        'info' => $this->t('Info'),
        'warning' => $this->t('Warning'),
        'error' => $this->t('Error'),
      ],
      '#default_value' => $config->get('debug.log_level') ?: 'info',
      '#states' => [
        'visible' => [
          ':input[name="enabled"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['debug']['promotion_debug'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Promotion Debug'),
      '#description' => $this->t('Enable detailed debugging for promotion calculations.'),
      '#default_value' => $config->get('debug.promotion_debug') ?? FALSE,
      '#states' => [
        'visible' => [
          ':input[name="enabled"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['debug']['coupon_debug'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Coupon Debug'),
      '#description' => $this->t('Enable detailed debugging for coupon validation.'),
      '#default_value' => $config->get('debug.coupon_debug') ?? FALSE,
      '#states' => [
        'visible' => [
          ':input[name="enabled"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['debug']['show_raw_data'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Raw Data'),
      '#description' => $this->t('Show raw data in debug output (for developers).'),
      '#default_value' => $config->get('debug.show_raw_data') ?? FALSE,
      '#states' => [
        'visible' => [
          ':input[name="enabled"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['ui'] = [
      '#type' => 'details',
      '#title' => $this->t('UI Settings'),
    ];

    $form['ui']['show_savings_percentage'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Savings Percentage'),
      '#description' => $this->t('Display savings percentage in order summary.'),
      '#default_value' => $config->get('ui.show_savings_percentage') ?? TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('shim_product_hero.settings')
      ->set('wholesale.min_quantity', $form_state->getValue('min_quantity'))
      ->set('wholesale.default_multiple', $form_state->getValue('default_multiple'))
      ->set('wholesale.enable_quantity_suggestions', $form_state->getValue('enable_quantity_suggestions'))
      ->set('performance.cache_enabled', $form_state->getValue('cache_enabled'))
      ->set('performance.cache_duration', $form_state->getValue('cache_duration'))
      ->set('performance.preview_timeout', $form_state->getValue('preview_timeout'))
      ->set('debug.enabled', $form_state->getValue('enabled'))
      ->set('debug.log_level', $form_state->getValue('log_level'))
      ->set('debug.promotion_debug', $form_state->getValue('promotion_debug'))
      ->set('debug.coupon_debug', $form_state->getValue('coupon_debug'))
      ->set('debug.show_raw_data', $form_state->getValue('show_raw_data'))
      ->set('ui.show_savings_percentage', $form_state->getValue('show_savings_percentage'))
      ->save();

    parent::submitForm($form, $form_state);
    
    // Invalidate configuration cache
    \Drupal::service('shim_product_hero.config_manager')->invalidateCache();
  }
}