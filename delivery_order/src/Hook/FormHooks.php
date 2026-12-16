<?php

declare(strict_types=1);

namespace Drupal\delivery_order\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\delivery_constants\ProjectConstants;
use Drupal\Core\Url; 

/**
 * Класс для реализации хуков, связанных с формами.
 */
final class FormHooks {

  /**
   * Внедряем необходимые сервисы через конструктор.
   */
  public function __construct(
    protected readonly MessengerInterface $messenger,
    protected readonly AccountProxyInterface $currentUser, 
  ) {}

  /**
   * Реализует hook_form_alter().
   */
  #[Hook('form_alter')]
  public function formAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    // Изменяем только форму редактирования статьи.

    if (str_contains($form_id, 'views_form_delivery_cart_sidebar_block')) {

      $view = $form_state->getBuildInfo()['args'][0];
      $result = $view->result;

      $route_name_upd = 'delivery_order.update_quantity';
      $route_upd = \Drupal::service('router.route_provider')->getRouteByName($route_name_upd);
      $path_upd = $route_upd->getPath();
      $token_upd = \Drupal::csrfToken()->get($path_upd);

      $route_name_del = 'delivery_order.delete_order_item';
      $route_del = \Drupal::service('router.route_provider')->getRouteByName($route_name_del);
      $path_del = $route_upd->getPath();
      $token_del = \Drupal::csrfToken()->get($path_del);

      $form['#attached']['drupalSettings']['deliveryOrder'] = [
        'updateUrl'    => Url::fromRoute($route_name_upd, [],  ['query' => ['token' => $token_upd]])->toString(),
        'deleteUrl'    => Url::fromRoute($route_name_del, [],  ['query' => ['token' => $token_del]])->toString(),
        'viewClass'   => ProjectConstants::VIEW_DELIVERY_SIDEBAR_CLASS,
        'sidebarClass'   => ProjectConstants::DELIVERY_SIDEBAR_CLASS,
        'cartTopBlockPriceTotalClassname' => ProjectConstants::DELIVERY_CART_PRICE_TOTAL_CLASSNAME,
        'sidebarCartQuantityClassname' => ProjectConstants::SIDEBAR_CART_QUANTITY_CLASSNAME,
      ];
 
      $form['#attached']['library'][] = 'delivery_order/delivery-sidebar-cart';
 
      if (!empty($form['edit_quantity'])) {
        foreach ($form['edit_quantity'] as $key => &$quantity_element) {
          // Пропускаем служебные элементы (начинаются с '#').
          if (is_numeric($key) && is_array($quantity_element)) {
            $quantity_element['#attributes']['class'][] = 'd-none';
            $quantity_element['#disabled'] = 1;
            $quantity_element['#attributes']['data-order-item-id'] = $result[$key]->commerce_order_item_commerce_order__order_items_order_item_i;
            $quantity_element['#attached']['library'][] = 'delivery_order/quantity-widget';

            $prefix = '<div class="delivery__quantity-plus-minus-wrapper quantity-plus-minus-wrapper d-flex px-2"><button type="button" data-action="minus" class="delivery__quantity-btn btn quantity-minus px-2 text-white" aria-label="Уменьшить количество">&minus;</button>';
            $prefix .= '<div class="' . ProjectConstants::SIDEBAR_CART_QUANTITY_CLASSNAME . ' px-2 d-flex align-items-center fs-5 fw-semibold" data-content="count">' . $quantity_element['#default_value']. '</div>';
            $quantity_element['#prefix'] = Markup::create($prefix);

            $suffix = '<button type="button" data-action="plus" class="delivery__quantity-btn btn quantity-plus px-2 text-white" aria-label="Увеличить количество">&plus;</button></div>';
            $quantity_element['#suffix'] = Markup::create($suffix);
          }
        }
      } 
 
      $original_callback = $form['coupon_redemption']['apply']['#ajax']['callback'];
      $form_state->set('delivery_order_apply_original_callback', $original_callback);

      $form['coupon_redemption']['#attributes']['class'][] = 'px-3';
      $form['actions']['#access'] = FALSE;
      $form['coupon_redemption']['apply']['#ajax']['callback'] = [static::class, 'ajaxRefreshSummary'];
  
      if(!empty($form['coupon_redemption']['coupons'])) {
        foreach ($form['coupon_redemption']['coupons'] as $key => $item) {
          $original_callback = $form['coupon_redemption']['coupons'][$key]['remove_button']['#ajax']['callback'];
          $form_state->set('delivery_order_remove_original_callback', $original_callback);

          $form['coupon_redemption']['coupons'][$key]['remove_button']['#ajax']['callback'] = [static::class, 'ajaxRefreshSummary'];
        }
      } 

      $form['coupon_redemption']['code']['#prefix'] = '<div class="d-flex py-3 align-items-center gap-2">';
      $form['coupon_redemption']['code']['#attributes']['class'] = [
        'mb-0',
        'me-2',
        'mt-2',
      ];

      $form['coupon_redemption']['apply']['#suffix'] = '</div>';
      $form['coupon_redemption']['apply']['#attributes']['class'] = [
        'btn',
        'btn-sm',
        'btn-secondary',
        'mt-3',
        'rounded-2'
      ];
    }
  } 


  public static function ajaxRefreshSummary(array $form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();

    if (!empty($triggering_element['#name'])) {
      if ($triggering_element['#name'] == 'apply_coupon') {
        $original_callback = $form_state->get('delivery_order_apply_original_callback');
      }
      elseif (str_starts_with($triggering_element['#name'], 'remove_coupon')) {
        $original_callback = $form_state->get('delivery_order_remove_original_callback');
      }
    }

    if (is_callable($original_callback)) {
      $original_response = call_user_func_array($original_callback, [&$form, $form_state]);
    }

    $selector = ProjectConstants::DELIVERY_CART_PRICE_TOTAL_CLASSNAME;
    $cart_service = \Drupal::service('custom_product_commerce_utility.cart_service');
    $total_price = $cart_service->getTotalPrice();

    if ($original_response instanceof AjaxResponse) {
      $original_response->addCommand(new HtmlCommand($selector, $total_price));
      return $original_response;
    }

    $response = new AjaxResponse();
 
    $response->addCommand(new HtmlCommand(
      $selector, $total_price
    ));

    return $response;
  }
}