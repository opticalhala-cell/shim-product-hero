<?php

namespace Drupal\shim_product_hero\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

class SettingsForm extends ConfigFormBase {

  public function getFormId() {
    return 'shim_product_hero_settings';
  }

  protected function getEditableConfigNames() {
    return ['shim_product_hero.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('shim_product_hero.settings');

    $form['ab_testing'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('A/B Testing Settings'),
    ];

    $form['ab_testing']['default_variant'] = [
      '#type' => 'select',
      '#title' => $this->t('Default Hero Variant'),
      '#options' => [
        'A' => $this->t('Variant A (Split layout)'),
        'B' => $this->t('Variant B (Stacked layout)'),
      ],
      '#default_value' => $config->get('default_variant') ?? 'A',
      '#description' => $this->t('Default hero variant to show. Can be overridden by URL parameter ?hero=A or ?hero=B'),
    ];

    $form['ab_testing']['anonymous_gets_b'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Anonymous users see Variant B'),
      '#default_value' => $config->get('anonymous_gets_b') ?? TRUE,
      '#description' => $this->t('If checked, anonymous users will always see Variant B.'),
    ];

    $form['wholesale'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Wholesale Settings'),
    ];

    $form['wholesale']['moq_multiple'] = [
      '#type' => 'number',
      '#title' => $this->t('Minimum Order Quantity Multiple'),
      '#default_value' => $config->get('moq_multiple') ?? 12,
      '#min' => 1,
      '#description' => $this->t('Orders must be in multiples of this number.'),
    ];

    $form['watermark'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Watermark Settings'),
    ];

    $form['watermark']['brand_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Brand Watermark Text'),
      '#default_value' => $config->get('brand_text') ?? 'SHIM SIGHT',
      '#description' => $this->t('Text displayed as watermark on product images.'),
    ];

    $form['watermark']['opacity'] = [
      '#type' => 'number',
      '#title' => $this->t('Watermark Opacity'),
      '#default_value' => $config->get('watermark_opacity') ?? 0.25,
      '#min' => 0,
      '#max' => 1,
      '#step' => 0.05,
      '#description' => $this->t('Opacity of the watermark (0 = transparent, 1 = opaque).'),
    ];

    $tier_rules = $settings['tier_rules'];

    // Wholesale settings
    $form['wholesale'] = [
      '#type' => 'details',
      '#title' => $this->t('Wholesale Settings'),
      '#open' => TRUE,
    ];

    $form['wholesale']['min_quantity'] = [
      '#type' => 'number',
      '#title' => $this->t('Minimum Quantity'),
      '#default_value' => $settings['min_quantity'],
      '#description' => $this->t('Minimum number of items required for wholesale orders.'),
      '#min' => 1,
      '#required' => TRUE,
    ];

    $form['wholesale']['quantity_step'] = [
      '#type' => 'number',
      '#title' => $this->t('Quantity Step'),
      '#default_value' => $settings['quantity_step'],
      '#description' => $this->t('Quantities must be in multiples of this number.'),
      '#min' => 1,
      '#required' => TRUE,
    ];

    $form['wholesale']['enable_wholesale'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable wholesale ordering'),
      '#default_value' => $settings['enable_wholesale'],
    ];

    // Tier pricing settings
    $form['tier_pricing'] = [
      '#type' => 'details',
      '#title' => $this->t('Tier Pricing Rules'),
      '#open' => TRUE,
    ];

    $form['tier_pricing']['tier_pricing_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable tier pricing'),
      '#default_value' => $settings['tier_pricing_enabled'],
    ];

    $form['tier_pricing']['tier_rules'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Tier Rules'),
      '#prefix' => '<div id="tier-rules-wrapper">',
      '#suffix' => '</div>',
      '#tree' => TRUE,
    ];

    // Add existing tier rules
    $tier_count = $form_state->get('tier_count') ?: count($tier_rules);
    $form_state->set('tier_count', $tier_count);

    for ($i = 0; $i < $tier_count; $i++) {
      $rule = $tier_rules[$i] ?? [
        'min_quantity' => '',
        'max_quantity' => '',
        'discount_type' => 'percentage',
        'discount_value' => '',
        'label' => '',
      ];

      $form['tier_pricing']['tier_rules'][$i] = [
        '#type' => 'fieldset',
        '#title' => $this->t('Tier @number', ['@number' => $i + 1]),
        '#attributes' => ['class' => ['tier-rule']],
      ];

      $form['tier_pricing']['tier_rules'][$i]['label'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Label'),
        '#default_value' => $rule['label'],
        '#description' => $this->t('Display name for this tier (e.g., "Tier 1 (50-299 items)")'),
      ];

      $form['tier_pricing']['tier_rules'][$i]['min_quantity'] = [
        '#type' => 'number',
        '#title' => $this->t('Minimum Quantity'),
        '#default_value' => $rule['min_quantity'],
        '#min' => 0,
        '#required' => TRUE,
      ];

      $form['tier_pricing']['tier_rules'][$i]['max_quantity'] = [
        '#type' => 'number',
        '#title' => $this->t('Maximum Quantity'),
        '#default_value' => $rule['max_quantity'],
        '#min' => 0,
        '#description' => $this->t('Enter 0 for unlimited (last tier only)'),
      ];

      $form['tier_pricing']['tier_rules'][$i]['discount_type'] = [
        '#type' => 'select',
        '#title' => $this->t('Discount Type'),
        '#options' => [
          'percentage' => $this->t('Percentage (%)'),
          'fixed' => $this->t('Fixed amount off'),
          'fixed_price' => $this->t('Fixed price per item'),
        ],
        '#default_value' => $rule['discount_type'],
      ];

      $form['tier_pricing']['tier_rules'][$i]['discount_value'] = [
        '#type' => 'number',
        '#title' => $this->t('Discount Value'),
        '#default_value' => $rule['discount_value'],
        '#step' => 0.01,
        '#min' => 0,
        '#required' => TRUE,
      ];
    }

    // Add/remove tier buttons
    $form['tier_pricing']['actions'] = [
      '#type' => 'actions',
    ];

    $form['tier_pricing']['actions']['add_tier'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add Tier'),
      '#submit' => ['::addTier'],
      '#ajax' => [
        'callback' => '::ajaxTierRules',
        'wrapper' => 'tier-rules-wrapper',
      ],
    ];

    if ($tier_count > 1) {
      $form['tier_pricing']['actions']['remove_tier'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove Tier'),
        '#submit' => ['::removeTier'],
        '#ajax' => [
          'callback' => '::ajaxTierRules',
          'wrapper' => 'tier-rules-wrapper',
        ],
      ];
    }

    // Form display settings
    $form['display'] = [
      '#type' => 'details',
      '#title' => $this->t('Display Settings'),
    ];

    $form['display']['show_color_column'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show color column'),
      '#default_value' => $settings['show_color_column'],
      '#description' => $this->t('Display the color attribute column in the variations table.'),
    ];

    $form['display']['show_image_column'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show image column'),
      '#default_value' => $settings['show_image_column'],
      '#description' => $this->t('Display product images in the variations table.'),
    ];

    $form['display']['show_savings_display'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show savings display'),
      '#default_value' => $settings['show_savings_display'],
      '#description' => $this->t('Display how much the customer is saving with tier pricing.'),
    ];

    // Message settings
    $form['messages'] = [
      '#type' => 'details',
      '#title' => $this->t('Message Settings'),
    ];

    $form['messages']['show_minimum_message'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show minimum quantity message'),
      '#default_value' => $settings['show_minimum_message'],
    ];

    $form['messages']['show_step_message'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show quantity step message'),
      '#default_value' => $settings['show_step_message'],
    ];

    $form['messages']['show_savings_message'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show savings message'),
      '#default_value' => $settings['show_savings_message'],
    ];

    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('shim_product_hero.settings')
      ->set('default_variant', $form_state->getValue('default_variant'))
      ->set('anonymous_gets_b', $form_state->getValue('anonymous_gets_b'))
      ->set('moq_multiple', $form_state->getValue('moq_multiple'))
      ->set('brand_text', $form_state->getValue('brand_text'))
      ->set('watermark_opacity', $form_state->getValue('opacity'))
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * AJAX callback for tier rules.
   */
  public function ajaxTierRules(array &$form, FormStateInterface $form_state) {
    return $form['tier_pricing']['tier_rules'];
  }

  /**
   * Add tier rule.
   */
  public function addTier(array &$form, FormStateInterface $form_state) {
    $tier_count = $form_state->get('tier_count');
    $form_state->set('tier_count', $tier_count + 1);
    $form_state->setRebuild();
  }

  /**
   * Remove tier rule.
   */
  public function removeTier(array &$form, FormStateInterface $form_state) {
    $tier_count = $form_state->get('tier_count');
    if ($tier_count > 1) {
      $form_state->set('tier_count', $tier_count - 1);
    }
    $form_state->setRebuild();
  }

  /**
   * Validate tier rules.
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $tier_rules = $form_state->getValue('tier_rules', []);
    
    // Sort by min_quantity
    usort($tier_rules, function($a, $b) {
      return $a['min_quantity'] <=> $b['min_quantity'];
    });
    
    $prev_max = -1;
    foreach ($tier_rules as $index => $rule) {
      $min = (int) $rule['min_quantity'];
      $max = (int) $rule['max_quantity'];
      
      // Validate min is not negative
      if ($min < 0) {
        $form_state->setErrorByName(
          "tier_rules][$index][min_quantity",
          $this->t('Minimum quantity cannot be negative.')
        );
      }
      
      // Validate max is not negative
      if ($max < 0) {
        $form_state->setErrorByName(
          "tier_rules][$index][max_quantity",
          $this->t('Maximum quantity cannot be negative.')
        );
      }
      
      // Validate max > min (unless max is 0 for unlimited)
      if ($max > 0 && $max <= $min) {
        $form_state->setErrorByName(
          "tier_rules][$index][max_quantity",
          $this->t('Maximum quantity must be greater than minimum quantity.')
        );
      }
      
      // Validate no gaps between tiers
      if ($index > 0 && $min != $prev_max + 1) {
        $form_state->setErrorByName(
          "tier_rules][$index][min_quantity",
          $this->t('Tiers must be continuous. This tier should start at @expected.', [
            '@expected' => $prev_max + 1
          ])
        );
      }
      
      $prev_max = $max > 0 ? $max : PHP_INT_MAX;
    }
  }

}