/**
 * @file
 * JavaScript for wholesale cart functionality with Bootstrap 5.
 */

(function($, Drupal, once) {
  'use strict';

  // CSRF Token helper function (global scope)
  function getWholesaleCartCsrfToken() {
    // Try meta tag first
    const metaTag = document.querySelector('meta[name="csrf-token"]');
    if (metaTag) {
      return metaTag.getAttribute('content');
    }
    
    // Try from drupalSettings
    if (typeof drupalSettings !== 'undefined' && 
        drupalSettings.ajaxPageState && 
        drupalSettings.ajaxPageState.token) {
      return drupalSettings.ajaxPageState.token;
    }
    
    // Try from hidden inputs
    const tokenInput = document.querySelector('input[name="form_token"], input[name="csrf_token"]');
    if (tokenInput) {
      return tokenInput.value;
    }
    
    // Fallback to jQuery Drupal token
    if (typeof Drupal !== 'undefined' && Drupal.token) {
      return Drupal.token;
    }
    
    console.warn('CSRF token not found');
    return '';
  }

  // Helper function to show temporary messages
  function showTemporaryMessage(message, type) {
    const messageClass = type === 'success' ? 'alert-success' : type === 'warning' ? 'alert-warning' : 'alert-danger';
    const icon = type === 'success' ? 'fa-check-circle' : type === 'warning' ? 'fa-exclamation-triangle' : 'fa-exclamation-circle';
    
    // 移除现有的消息
    $('.wholesale-cart-temp-message').remove();
    
    const $message = $(
      '<div class="alert ' + messageClass + ' alert-dismissible fade show wholesale-cart-temp-message position-fixed" style="top: 20px; right: 20px; z-index: 1050; max-width: 400px;">' +
      '<div class="d-flex align-items-center">' +
      '<i class="fas ' + icon + ' me-2"></i>' +
      '<span>' + message + '</span>' +
      '</div>' +
      '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' +
      '</div>'
    );
    
    $('body').append($message);
    
    // 自动关闭
    setTimeout(function() {
      $message.alert('close');
    }, 3000);
  }

  Drupal.behaviors.wholesaleCart = {
    attach: function(context, settings) {
      
      // 移除购物车项目
      $(once('remove-item', '.remove-item', context)).on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const $button = $(this);
        const orderItemId = $button.data('order-item-id');
        const itemTitle = $button.data('title') || $button.closest('tr').find('.product-title').text().trim();
        
        // 确认对话框
        const confirmation = confirm(Drupal.t('Are you sure you want to remove "@item" from your wholesale cart?', {
          '@item': itemTitle
        }));
        
        if (confirmation) {
          // 显示加载状态
          $button.prop('disabled', true);
          const originalHtml = $button.html();
          $button.html('<span class="spinner-border spinner-border-sm"></span>');
          
          // 发送 AJAX 请求
          $.ajax({
            url: Drupal.url('cart/remove-item/' + orderItemId),
            type: 'POST',
            dataType: 'json',
            headers: {
              'X-CSRF-Token': getWholesaleCartCsrfToken()
            },
            success: function(response) {
              if (response.success) {
                // 显示成功消息
                showTemporaryMessage(response.message, 'success');
                
                // 淡出移除项目
                const $row = $button.closest('tr');
                $row.fadeOut(300, function() {
                  $(this).remove();
                  
                  // 如果购物车为空，刷新页面
                  if ($('tbody tr.wholesale-cart-item').length === 0) {
                    setTimeout(() => {
                      location.reload();
                    }, 1000);
                  } else {
                    // 否则刷新页面以更新总计
                    setTimeout(() => {
                      location.reload();
                    }, 1000);
                  }
                });
              } else {
                showTemporaryMessage(response.message, 'error');
                $button.prop('disabled', false).html(originalHtml);
              }
            },
            error: function(xhr, status, error) {
              showTemporaryMessage(Drupal.t('Error removing item. Please try again.'), 'error');
              console.error('Remove item error:', error);
              $button.prop('disabled', false).html(originalHtml);
              
              // 如果 AJAX 失败，使用普通链接
              if (xhr.status === 404) {
                showTemporaryMessage(Drupal.t('Item not found or already removed.'), 'warning');
                const $row = $button.closest('tr');
                $row.fadeOut(300, function() {
                  $(this).remove();
                  setTimeout(() => {
                    location.reload();
                  }, 1000);
                });
              }
            }
          });
        }
      });

      // 数量调整
      $(once('quantity-adjust', '.qty-decrease, .qty-increase', context)).on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const $button = $(this);
        const $quantityValue = $button.closest('.quantity-display').find('.quantity-value');
        const $row = $button.closest('.wholesale-cart-item');
        const variationId = $row.data('variation-id') || $quantityValue.data('variation-id');
        let currentQty = parseInt($quantityValue.data('current')) || 0;
        
        // 确定步长
        const step = $quantityValue.data('step') || 50;
        
        if ($button.hasClass('qty-decrease')) {
          currentQty = Math.max(0, currentQty - step);
        } else {
          currentQty += step;
        }
        
        // 更新显示
        $quantityValue.text(currentQty).data('current', currentQty);
        
        // 如果数量为 0，显示移除选项
        if (currentQty === 0) {
          $row.addClass('to-be-removed');
          if (confirm(Drupal.t('Quantity is zero. Would you like to remove this item from the cart?'))) {
            $row.find('.remove-item').click();
          } else {
            $row.removeClass('to-be-removed');
            $quantityValue.text(step).data('current', step);
          }
        } else {
          // 更新后端
          updateCartQuantity(variationId, currentQty, $row);
        }
      });
      
      // 编辑数量
      $(once('edit-quantity', '.edit-quantity', context)).on('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const $button = $(this);
        const $quantityDisplay = $button.closest('.quantity-display');
        const $quantityValue = $quantityDisplay.find('.quantity-value');
        const $row = $button.closest('.wholesale-cart-item');
        const variationId = $row.data('variation-id') || $quantityValue.data('variation-id');
        const currentQty = parseInt($quantityValue.data('current')) || 0;
        const step = $quantityValue.data('step') || 50;
        
        // 创建编辑模态框
        const modalHtml = `
          <div class="modal fade" id="editQuantityModal" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title">${Drupal.t('Edit Quantity')}</h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                  <div class="mb-3">
                    <label for="quantityInput" class="form-label">${Drupal.t('Enter new quantity')}</label>
                    <input type="number" id="quantityInput" class="form-control" 
                           value="${currentQty}" min="0" step="${step}">
                    <div class="form-text">${Drupal.t('Quantity must be in multiples of @step', {'@step': step})}</div>
                  </div>
                  <div class="btn-group w-100">
                    <button type="button" class="btn btn-outline-secondary set-qty" data-qty="${step}">
                      +${step}
                    </button>
                    <button type="button" class="btn btn-outline-secondary set-qty" data-qty="${step * 2}">
                      +${step * 2}
                    </button>
                    <button type="button" class="btn btn-outline-secondary set-qty" data-qty="${step * 5}">
                      +${step * 5}
                    </button>
                  </div>
                </div>
                <div class="modal-footer">
                  <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    ${Drupal.t('Cancel')}
                  </button>
                  <button type="button" class="btn btn-primary" id="saveQuantity">
                    ${Drupal.t('Save Changes')}
                  </button>
                </div>
              </div>
            </div>
          </div>`;
        
        // 移除现有模态框
        $('#editQuantityModal').remove();
        $('body').append(modalHtml);
        
        // 显示模态框
        const modalElement = document.getElementById('editQuantityModal');
        const modal = new bootstrap.Modal(modalElement);
        modal.show();
        
        // 聚焦输入框
        setTimeout(() => {
          $('#quantityInput').focus().select();
        }, 100);
        
        // 快速设置按钮
        $(modalElement).find('.set-qty').on('click', function() {
          const addQty = parseInt($(this).data('qty'));
          const currentVal = parseInt($('#quantityInput').val()) || 0;
          $('#quantityInput').val(currentVal + addQty).trigger('change');
        });
        
        // 输入验证
        $('#quantityInput').on('change', function() {
          const value = parseInt($(this).val()) || 0;
          if (value < 0) {
            $(this).val(0);
          }
        });
        
        // 保存按钮
        $(modalElement).find('#saveQuantity').on('click', function() {
          const newQty = parseInt($('#quantityInput').val());
          
          if (isNaN(newQty) || newQty < 0) {
            showTemporaryMessage(Drupal.t('Please enter a valid quantity.'), 'error');
            return;
          }
          
          if (newQty % step !== 0) {
            showTemporaryMessage(Drupal.t('Quantity must be in multiples of @step.', {'@step': step}), 'error');
            return;
          }
          
          // 更新显示
          $quantityValue.text(newQty).data('current', newQty);
          
          // 如果数量为 0，询问是否移除
          if (newQty === 0) {
            modal.hide();
            if (confirm(Drupal.t('Quantity is zero. Would you like to remove this item from the cart?'))) {
              $row.find('.remove-item').click();
            } else {
              $quantityValue.text(step).data('current', step);
            }
          } else {
            // 更新后端并关闭模态框
            updateCartQuantity(variationId, newQty, $row);
            modal.hide();
          }
        });
        
        // 模态框隐藏时清理
        $(modalElement).on('hidden.bs.modal', function() {
          $(this).remove();
        });
      });
      
      // 清除购物车按钮
      $(once('clear-cart', '.clear-cart-btn', context)).on('click', function(e) {
        e.preventDefault();
        
        const confirmation = confirm(Drupal.t('Are you sure you want to clear your entire wholesale cart? This action cannot be undone.'));
        
        if (confirmation) {
          const $button = $(this);
          const originalHtml = $button.html();
          $button.html('<span class="spinner-border spinner-border-sm"></span>').prop('disabled', true);
          
          $.ajax({
            url: Drupal.url('cart/clear'),
            type: 'POST',
            dataType: 'json',
            headers: {
              'X-CSRF-Token': getWholesaleCartCsrfToken()
            },
            success: function(response) {
              if (response.success) {
                showTemporaryMessage(response.message, 'success');
                // 等待消息显示后刷新页面
                setTimeout(() => {
                  window.location.reload();
                }, 1500);
              } else {
                showTemporaryMessage(response.message, 'error');
                $button.html(originalHtml).prop('disabled', false);
              }
            },
            error: function(xhr, status, error) {
              showTemporaryMessage(Drupal.t('Error clearing cart. Please try again.'), 'error');
              console.error('Clear cart error:', error);
              $button.html(originalHtml).prop('disabled', false);
              
              // Fallback to non-AJAX method
              const href = $button.attr('href');
              if (href) {
                window.location.href = href;
              }
            }
          });
        }
      });
      
      // 更新购物车数量
      function updateCartQuantity(variationId, quantity, $row) {
        if (!variationId) {
          showTemporaryMessage(Drupal.t('Cannot update quantity: variation ID not found.'), 'error');
          return;
        }
        
        // 显示加载状态
        const $quantityDisplay = $row.find('.quantity-display');
        const originalContent = $quantityDisplay.html();
        $quantityDisplay.html('<span class="spinner-border spinner-border-sm text-primary me-2"></span><span class="small">Updating...</span>');
        
        $.ajax({
          url: Drupal.url('cart/update-quantity'),
          type: 'POST',
          dataType: 'json',
          data: {
            variation_id: variationId,
            quantity: quantity
          },
          headers: {
            'X-CSRF-Token': getWholesaleCartCsrfToken()
          },
          success: function(response) {
            if (response.success) {
              // 更新行总计
              if (response.line_total) {
                $row.find('.wholesale-total').text(response.line_total);
                if ($row.find('.original-total').length) {
                  $row.find('.original-total s').text(response.original_line_total);
                }
                
                // 更新节省信息
                if (response.line_savings) {
                  const $savingsElement = $row.find('.savings');
                  if ($savingsElement.length) {
                    $savingsElement.find('.savings-amount').text('- ' + response.line_savings);
                    $savingsElement.find('.savings-percentage').text('(' + response.savings_percentage + '%)');
                  }
                }
                
                // 更新购物车总计
                if (response.cart_totals) {
                  updateCartTotals(response.cart_totals);
                }
              }
              
              showTemporaryMessage(response.message || Drupal.t('Quantity updated successfully.'), 'success');
              
              // 更新数量显示
              $row.find('.quantity-value').text(quantity).data('current', quantity);
            } else {
              showTemporaryMessage(response.message || Drupal.t('Failed to update quantity.'), 'error');
              
              // 恢复原始数量
              const originalQty = $row.find('.quantity-value').data('original') || 50;
              $row.find('.quantity-value').text(originalQty).data('current', originalQty);
            }
          },
          error: function(xhr, status, error) {
            showTemporaryMessage(Drupal.t('Error updating quantity. Please try again.'), 'error');
            console.error('Update quantity error:', error, xhr.responseText);
            
            // 恢复原始数量
            const originalQty = $row.find('.quantity-value').data('original') || 50;
            $row.find('.quantity-value').text(originalQty).data('current', originalQty);
          },
          complete: function() {
            $quantityDisplay.html(originalContent);
          }
        });
      }
      
      // 更新购物车总计
      function updateCartTotals(totals) {
        if (totals) {
          // 更新总计显示
          if (totals.total_items !== undefined) {
            $('.cart-total-items').text(totals.total_items);
          }
          if (totals.total_quantity !== undefined) {
            $('.cart-total-quantity').text(totals.total_quantity);
          }
          if (totals.original_subtotal !== undefined) {
            $('.cart-original-subtotal').text(totals.original_subtotal);
          }
          if (totals.wholesale_subtotal !== undefined) {
            $('.cart-wholesale-subtotal').text(totals.wholesale_subtotal);
          }
          if (totals.total_savings !== undefined) {
            $('.cart-total-savings').text(totals.total_savings);
          }
          if (totals.savings_percentage !== undefined) {
            $('.cart-savings-percentage').text('(' + totals.savings_percentage + '%)');
          }
        }
      }
    }
  };
  
  // 全局函数供内联 onclick 调用
  window.selectAllItems = function() {
    const $selectAll = $('.select-all-checkbox');
    $selectAll.prop('checked', !$selectAll.prop('checked')).trigger('change');
  };
  
  window.removeSelectedItems = function() {
    $('.remove-selected-btn').click();
  };

})(jQuery, Drupal, once);