/**
 * @file
 * Hero behaviors for shim_product_hero module.
 */

(function ($, Drupal, once) {
  'use strict';

  Drupal.behaviors.shimProductHero = {
    attach: function (context, settings) {
      // 图片Modal功能
      this.initImageModal(context);
      
      // 表格数量计算（使用实际促销）
      this.initTableCalculations(context);
    },

    /**
     * 初始化图片Modal
     */
    initImageModal: function (context) {
      // 创建Modal容器
      if ($('#image-modal').length === 0) {
        $('body').append(`
          <div id="image-modal" class="image-modal">
            <span class="modal-close">&times;</span>
            <div class="modal-content">
              <img class="modal-image" src="" alt="">
              <div class="modal-caption"></div>
            </div>
          </div>
        `);
      }

      // 绑定点击事件
      $(once('image-modal-trigger', '.image-modal-trigger', context)).click(function (e) {
        e.preventDefault();
        var $trigger = $(this);
        var imageUrl = $trigger.data('image') || $trigger.attr('href');
        var title = $trigger.data('title') || '';
        
        $('#image-modal .modal-image').attr('src', imageUrl);
        $('#image-modal .modal-caption').text(title);
        $('#image-modal').addClass('active');
        $('body').css('overflow', 'hidden');
      });

      // 关闭Modal
      $(once('modal-close', '.modal-close', context)).click(function () {
        $('#image-modal').removeClass('active');
        $('body').css('overflow', '');
      });

      // 点击Modal背景关闭
      $(once('image-modal', '#image-modal', context)).click(function (e) {
        if (e.target.id === 'image-modal') {
          $(this).removeClass('active');
          $('body').css('overflow', '');
        }
      });

      // ESC键关闭
      $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && $('#image-modal').hasClass('active')) {
          $('#image-modal').removeClass('active');
          $('body').css('overflow', '');
        }
      });
    },

    /**
     * 初始化表格计算（使用促销数据）
     */
    initTableCalculations: function (context) {
      var $form = $(once('wholesale-table-form', '.wholesale-order-table-form', context));
      if ($form.length === 0) return;

      var formatter = new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD'
      });

      // 存储促销信息
      var promotionData = {};
      
      // 收集每个变体的促销信息
      $form.find('.variant-quantity').each(function () {
        var $input = $(this);
        var variationId = $input.data('variation-id');
        var unitPrice = parseFloat($input.data('unit-price')) || 0;
        var originalPrice = parseFloat($input.data('original-price')) || unitPrice;
        
        promotionData[variationId] = {
          unitPrice: unitPrice,
          originalPrice: originalPrice,
          hasDiscount: unitPrice < originalPrice,
          discountPercent: unitPrice < originalPrice ? 
            ((originalPrice - unitPrice) / originalPrice * 100).toFixed(1) : 0
        };
      });

      function updateCalculations() {
        var totalItems = 0;
        var subtotal = 0;
        var totalDiscount = 0;
        var appliedPromotions = new Set();
        var currency = 'USD';
        
        // 计算每行
        $form.find('.variant-quantity').each(function () {
          var $input = $(this);
          var quantity = parseInt($input.val()) || 0;
          var variationId = $input.data('variation-id');
          var rowCurrency = $input.data('currency') || 'USD';
          currency = rowCurrency;
          
          if (quantity > 0 && promotionData[variationId]) {
            var data = promotionData[variationId];
            totalItems += quantity;
            
            // 计算原价小计
            var originalRowTotal = data.originalPrice * quantity;
            subtotal += originalRowTotal;
            
            // 计算折扣金额
            if (data.hasDiscount) {
              var discountRowTotal = data.unitPrice * quantity;
              var rowDiscount = originalRowTotal - discountRowTotal;
              totalDiscount += rowDiscount;
              
              // 标记应用了促销
              appliedPromotions.add(variationId + ':' + data.discountPercent + '%');
            }
            
            // 更新行小计（显示折扣后价格）
            var rowTotal = data.unitPrice * quantity;
            $form.find('.variant-subtotal[data-variation-id="' + variationId + '"]')
              .text(formatter.format(rowTotal));
          } else if (quantity > 0) {
            // 没有促销的情况
            var unitPrice = parseFloat($input.data('unit-price')) || 0;
            totalItems += quantity;
            var rowTotal = unitPrice * quantity;
            subtotal += rowTotal;
            
            $form.find('.variant-subtotal[data-variation-id="' + variationId + '"]')
              .text(formatter.format(rowTotal));
          } else {
            var variationId = $input.data('variation-id');
            $form.find('.variant-subtotal[data-variation-id="' + variationId + '"]')
              .text('--');
          }
        });
        
        var total = subtotal - totalDiscount;
        
        // 更新汇总
        $('#total-items').text(totalItems);
        $('#order-subtotal').text(formatter.format(subtotal));
        $('#order-discount').text('-' + formatter.format(totalDiscount));
        $('#order-total').text(formatter.format(total));
        
        // 显示促销信息
        var promotionDetails = '';
        if (appliedPromotions.size > 0) {
          promotionDetails = '<span class="promotion-applied">(' + Array.from(appliedPromotions).join(', ') + ' discount applied)</span>';
        }
        $('#promotion-details').html(promotionDetails);
        
        // 更新按钮状态
        var $button = $form.find('.wholesale-cta-button');
        if (totalItems > 0) {
          $button.prop('disabled', false);
          if (totalDiscount > 0) {
            $button.addClass('has-discount');
            var discountPercent = Math.round((totalDiscount / subtotal) * 100);
            $button.val(Drupal.t('Add to Cart - Save :percent%', {':percent': discountPercent}));
          } else {
            $button.removeClass('has-discount');
            $button.val(Drupal.t('Add to Wholesale Cart'));
          }
        } else {
          $button.prop('disabled', true);
          $button.val(Drupal.t('Add to Wholesale Cart'));
        }
      }

      // 绑定输入事件
      $form.find('.variant-quantity').on('input change', function () {
        var $input = $(this);
        var quantity = parseInt($input.val()) || 0;
        var step = parseInt($input.data('step')) || 12;
        
        // 验证12的倍数
        if (quantity > 0 && quantity % step !== 0) {
          $input.addClass('error');
          $input[0].setCustomValidity(Drupal.t('Must be multiple of :step', {':step': step}));
        } else {
          $input.removeClass('error');
          $input[0].setCustomValidity('');
        }
        
        updateCalculations();
      });

      // 初始计算
      updateCalculations();
    }
  };

})(jQuery, Drupal, once);