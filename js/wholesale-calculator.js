// 修正 wholesale-calculator.js 中的消息显示
(function($, Drupal, once) {
  'use strict';
  
  Drupal.behaviors.wholesaleCalculator = {
    attach: function(context, settings) {
      
      // 使用once()函数确保只初始化一次
      const $forms = $(once('wholesale-calculator', '#wholesale-form-wrapper', context));
      if ($forms.length === 0) {
        return;
      }
      
      const $form = $forms.first();
      const productId = $form.data('product-id');
      const step = parseInt($form.data('quantity-step')) || 50;
      const previewUrl = '/wholesale/ajax/preview/' + productId;
      const addToCartUrl = '/wholesale/ajax/add-to-cart/' + productId;
      
      console.log('Initializing wholesale calculator for product:', productId);
      
      // 消息显示函数
      function showMessage(message, type = 'status') {
        const messageWrapper = $('<div class="messages messages--' + type + '">' +
          '<div role="contentinfo" aria-label="' + type + ' message">' +
          '<div role="alert">' + message + '</div>' +
          '</div>' +
          '</div>');
        
        $('#message-container').html(messageWrapper);
        
        // 5秒后自动消失
        setTimeout(function() {
          messageWrapper.fadeOut(500, function() {
            $(this).remove();
          });
        }, 5000);
      }
      
      // 绑定按钮事件
      $(context).on('click', '.quantity-decrement', function(e) {
        e.preventDefault();
        
        const $btn = $(this);
        const vid = $btn.data('variation-id');
        const $input = $('#quantity-' + vid);
        
        if ($input.length) {
          let currentVal = parseInt($input.val()) || 0;
          const newVal = Math.max(0, currentVal - step);
          $input.val(newVal).trigger('input');
        }
      });
      
      $(context).on('click', '.quantity-increment', function(e) {
        e.preventDefault();
        
        const $btn = $(this);
        const vid = $btn.data('variation-id');
        const $input = $('#quantity-' + vid);
        
        if ($input.length) {
          let currentVal = parseInt($input.val()) || 0;
          const newVal = currentVal + step;
          $input.val(newVal).trigger('input');
        }
      });
      
      // 输入框变化
      $(context).on('input', '.quantity-input', function() {
        const $input = $(this);
        const vid = $input.data('variation-id');
        const unitPrice = parseFloat($input.data('unit-price')) || 0;
        const quantity = parseInt($input.val()) || 0;
        const lineTotal = (unitPrice * quantity).toFixed(2);
        
        // 更新行总计
        $('#line-total-' + vid).text('$' + lineTotal);
        
        // 触发预览更新
        updatePreview();
      });
      
      // 键盘快捷键
      $(context).on('keydown', '.quantity-input', function(e) {
        if (e.key === 'ArrowUp') {
          e.preventDefault();
          $(this).val((parseInt($(this).val()) || 0) + step).trigger('input');
        } else if (e.key === 'ArrowDown') {
          e.preventDefault();
          $(this).val(Math.max(0, (parseInt($(this).val()) || 0) - step)).trigger('input');
        }
      });
      
      // 表单提交
      $(context).on('click', '#submit-order-btn', function(e) {
        e.preventDefault();
        
        const quantities = {};
        let hasQuantities = false;
        
        $('.quantity-input').each(function() {
          const $input = $(this);
          const vid = $input.data('variation-id');
          const qty = parseInt($input.val()) || 0;
          
          if (qty > 0) {
            quantities[vid] = qty;
            hasQuantities = true;
          }
        });
        
        if (!hasQuantities) {
          showMessage('Please enter quantity for at least one variation.', 'error');
          return;
        }
        
        console.log('Submitting quantities:', quantities);
        
        // AJAX提交
        $.ajax({
          url: addToCartUrl,
          type: 'POST',
          dataType: 'json',
          contentType: 'application/json',
          data: JSON.stringify({ quantities: quantities }),
          beforeSend: function() {
            const $btn = $('#submit-order-btn');
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm mr-2"></span>Adding...');
          },
          success: function(response) {
            if (response.success) {
              showMessage(response.message || 'Added to wholesale cart successfully!Check <a href="/wholesale/cart" target="_blank">your cart</a> now.', 'status');

              // 更新重定向链接到批发购物车页面
              if (response.redirect_url) {
                // 可以添加一个查看购物车的按钮
                const cartBtn = $('<a>', {
                  href: '/wholesale/cart',
                  class: 'button button--primary mt-3',
                  text: 'View Wholesale Cart',
                  style: 'display: inline-block;'
                });
                
                $('#message-container').append(cartBtn);
              }
              


              // 清空表单
              $('.quantity-input').val(0);
              $('.line-total').text('$0.00');
              updateSummary(0, 0, 0, 0, 'Standard Price', 0);
              
              // 更新购物车计数（如果有此功能）
              if (response.cart_items_count !== undefined) {
                updateCartCount(response.cart_items_count);
              }
            } else {
              showMessage(response.message || 'Failed to add to cart.', 'error');
            }
          },
          error: function(xhr, status, error) {
            console.error('Add to cart error:', error);
            showMessage('Error adding to cart. Please try again.', 'error');
          },
          complete: function() {
            $('#submit-order-btn').prop('disabled', false).text('Add to Wholesale Cart');
          }
        });
      });
      
      // 更新购物车计数显示
      function updateCartCount(count) {
        const $cartCount = $('.cart-count');
        if ($cartCount.length) {
          $cartCount.text(count);
        }
      }
      
      // 更新预览函数
      function updatePreview() {
        const quantities = {};
        let totalQuantity = 0;
        
        $('.quantity-input').each(function() {
          const $input = $(this);
          const vid = $input.data('variation-id');
          const qty = parseInt($input.val()) || 0;
          
          if (qty > 0) {
            quantities[vid] = qty;
            totalQuantity += qty;
          }
        });
        
        if (totalQuantity === 0) {
          updateSummary(0, 0, 0, 0, 'Standard Price', 0);
          return;
        }
        
        // 调用AJAX预览
        $.ajax({
          url: previewUrl,
          type: 'POST',
          dataType: 'json',
          contentType: 'application/json',
          data: JSON.stringify({ quantities: quantities }),
          success: function(data) {
            if (data.success) {
              updateSummary(
                data.total_quantity,
                data.original_subtotal,
                data.total_savings,
                data.total,
                data.applied_tier?.label || 'Standard Price',
                data.savings_percentage
              );
            }
          },
          error: function(xhr, status, error) {
            console.error('Preview error:', error);
          }
        });
      }
      
      // 更新汇总信息
      function updateSummary(totalQty = 0, original = 0, savings = 0, total = 0, tier = 'Standard Price', savingsPct = 0) {
        // 更新总数量
        $('.total-quantity').text(totalQty);
        
        // 更新金额
        const formatCurrency = (amount) => '$' + parseFloat(amount || 0).toFixed(2);
        $('.original-subtotal').text(formatCurrency(original));
        $('.savings').text(savings > 0 ? '-' + formatCurrency(savings) : formatCurrency(0));
        $('.final-total').text(formatCurrency(total));
        $('.tier-name').text(tier);
        $('.savings-percentage').text('(' + (savingsPct || 0).toFixed(1) + '%)');
        
        // 更新按钮状态
        $('#submit-order-btn').prop('disabled', totalQty === 0);
      }
      
      // 初始化
      updateSummary();
      
    }
  };
  
})(jQuery, Drupal, once);