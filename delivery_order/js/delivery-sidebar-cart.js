(function ($, Drupal, drupalSettings, once) {
  'use strict';
 
  Drupal.behaviors.deliveryOrder = {
    attach: function (context, settings) {

      $(once('quantity-plus-minus', '.delivery__sidebar-cart__item', context)).each(function () {
        const $wrapper = $(this);
        const $input = $wrapper.find('input[type="number"]');
 
        if (!$input.length) { 
          return;
        }
 
        const min = parseInt($input.attr('min'), 10) || 1;
        const max = parseInt($input.attr('max'), 10) || null;
        const step = parseInt($input.attr('step'), 10) || 1;
        const orderItemId = $input.data('order-item-id');

        const updateUrl = drupalSettings.deliveryOrder.updateUrl;
        const deleteUrl = drupalSettings.deliveryOrder.deleteUrl;
        const viewClass = drupalSettings.deliveryOrder.viewClass;
        const cartTopPriceTotalClassname = drupalSettings.deliveryOrder.cartTopBlockPriceTotalClassname;
        const sidebarCartQuantityClassname = drupalSettings.deliveryOrder.sidebarCartQuantityClassname;
 
        // Кнопка "−".
        $wrapper.find('.delivery__quantity-btn').on('click', function (e) {
          e.preventDefault();

          const sidebarCartQuantityElement = $wrapper.find('.' + sidebarCartQuantityClassname);
          
          const currentValue = parseInt($input.val(), 10) || min;
          
          const action = $(this).data('action');
          const newValue = action == 'plus' ? (currentValue + step) : (currentValue - step);

          $(sidebarCartQuantityElement).html(newValue);
          $input.val(newValue).trigger('change');
 
 
          $.ajax({
            url: updateUrl,
            method: 'POST',
            dataType: 'json',
            data: {
              order_item_id: orderItemId,
              quantity: newValue,
            },
            success: function (response) { 
              if (response.block_html) {
                $('.' + viewClass).replaceWith(response.block_html);
                
                $(cartTopPriceTotalClassname).html(response.total_price);
              
                Drupal.attachBehaviors($('.' + viewClass)[0]);
              }
            },
            error: function (xhr) {
              console.error('Ошибка обновления количества:', xhr.responseText);
            }
          }); 
        });

        $wrapper.find('.delivery__sidebar-cart__item__delete-btn').on('click', function (e) {
          const ajax = Drupal.ajax({
            url:  deleteUrl,
            method: 'POST',
            submit: {
              order_item_id: orderItemId,
            },
            progress: {
              type: 'none',
            },
          });

          ajax.execute();
        })

      });
 
       
    }
  };
})(jQuery, Drupal, drupalSettings, once);