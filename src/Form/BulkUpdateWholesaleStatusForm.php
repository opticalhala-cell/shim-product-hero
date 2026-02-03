<?php

namespace Drupal\shim_product_hero\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\commerce_order\Entity\Order;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Symfony\Component\DependencyInjection\ContainerInterface;

class BulkUpdateWholesaleStatusForm extends FormBase {

  protected $tempStoreFactory;

  public function __construct(PrivateTempStoreFactory $temp_store_factory) {
    $this->tempStoreFactory = $temp_store_factory;
  }

  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('tempstore.private')
    );
  }

  public function getFormId() {
    return 'shim_product_hero_bulk_update_status';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $temp_store = $this->tempStoreFactory->get('shim_product_hero_bulk_update');
    $order_ids = $temp_store->get('order_ids');

    if (empty($order_ids)) {
      $this->messenger()->addError($this->t('No orders selected.'));
      return [];
    }

    $form['order_ids'] = [
      '#type' => 'value',
      '#value' => $order_ids,
    ];

    $form['info'] = [
      '#markup' => '<p>' . $this->t('Updating @count order(s).', ['@count' => count($order_ids)]) . '</p>',
    ];

    $form['status'] = [
      '#type' => 'select',
      '#title' => $this->t('Wholesale Status'),
      '#options' => [
        'draft' => $this->t('Draft'),
        'wholesale_draft' => $this->t('Wholesale Draft'),
        'submitted' => $this->t('Submitted'),
        'processed' => $this->t('Processed'),
      ],
      '#required' => TRUE,
    ];

    $form['notes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Notes (optional)'),
      '#description' => $this->t('Add notes about this status change.'),
      '#rows' => 3,
    ];

    $form['actions'] = [
      '#type' => 'actions',
      'submit' => [
        '#type' => 'submit',
        '#value' => $this->t('Update Status'),
        '#button_type' => 'primary',
      ],
      'cancel' => [
        '#type' => 'submit',
        '#value' => $this->t('Cancel'),
        '#op' => 'cancel',
      ],
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $trigger = $form_state->getTriggeringElement();
    
    if ($trigger['#op'] === 'cancel') {
      $this->tempStoreFactory->get('shim_product_hero_bulk_update')->delete('order_ids');
      $this->messenger()->addStatus($this->t('Operation cancelled.'));
      $form_state->setRedirect('view.commerce_orders.page_1');
      return;
    }

    $order_ids = $form_state->getValue('order_ids');
    $status = $form_state->getValue('status');
    $notes = $form_state->getValue('notes');

    $updated = 0;
    foreach ($order_ids as $order_id) {
      $order = Order::load($order_id);
      if ($order && $order->bundle() === 'wholesale_order') {
        $order->set('field_wholesale_status', $status);
        
        if ($notes) {
          $order->addStatusMessage($this->t('Status changed to @status: @notes', [
            '@status' => $status,
            '@notes' => $notes,
          ]));
        }
        
        try {
          $order->save();
          $updated++;
        } catch (\Exception $e) {
          $this->messenger()->addError($this->t('Failed to update order @id: @error', [
            '@id' => $order_id,
            '@error' => $e->getMessage(),
          ]));
        }
      }
    }

    // 清理临时存储
    $this->tempStoreFactory->get('shim_product_hero_bulk_update')->delete('order_ids');

    $this->messenger()->addStatus($this->t('Updated @count order(s) to "@status".', [
      '@count' => $updated,
      '@status' => $status,
    ]));

    $form_state->setRedirect('view.commerce_orders.page_1');
  }

}