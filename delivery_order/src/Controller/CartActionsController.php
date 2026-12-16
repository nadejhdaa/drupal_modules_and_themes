<?php

declare(strict_types=1);

namespace Drupal\delivery_order\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_product\Entity\Product;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse; 
use Drupal\views\Views;
use Drupal\delivery_constants\ProjectConstants;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand; 
use Drupal\Core\Ajax\HtmlCommand; 
use Drupal\Core\Ajax\RemoveCommand;
use Drupal\commerce_cart\CartManager;
use Drupal\custom_product_commerce_utility\CartService;

/**
 * Controller for custom order summary AJAX operations.
 */
class CartActionsController extends ControllerBase {
  
  public function __construct( 
    protected RendererInterface $renderer,
    protected CartManager $cartManager,
    protected CartService $cartService,
  ) {
    // Dependency injection is used instead of \Drupal::service().
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static( 
      $container->get('renderer'),
      $container->get('commerce_cart.cart_manager'),
      $container->get('custom_product_commerce_utility.cart_service'),
    );
  }

  /**
   * Обновляет количество позиции заказа.
   */
  public function updateQuantity(Request $request)  {
    $ajax = FALSE;
    if ($request->query->has('order_item_id')) { 
      $ajax = TRUE;
      $order_item_id = $request->get('order_item_id');
      $quantity = (int) $request->get('quantity');
    }
    else { 
      $order_item_id = $request->get('order_item_id');
      $quantity = (int) $request->get('quantity');
    }
 
    $update_product_card = $request->request->get('order_item_id');

    if (!$order_item_id) {
      return new JsonResponse(['error' => 'Invalid parameters'], 400);
    }

    /** @var \Drupal\commerce_order\Entity\OrderItemInterface $order_item */
    $order_item = OrderItem::load($order_item_id);
 
    if (!$order_item) {
      return new JsonResponse(['error' => 'Order item not found'], 404);
    }

    $order = $order_item->getOrder();

    if ($quantity > 0) {
      $order_item->setQuantity($quantity);  
      $this->cartManager->updateOrderItem($order, $order_item);
    }
    else {
      $this->cartManager->removeOrderItem($order, $order_item);
    }

    $view = $order->hasItems() ? $this->buildView() : '';
    $total_price = $this->cartService->getTotalPriceFromOrder($order);

    if(!$ajax) {
      $rendered = !empty($view) ? (string) $this->renderer->renderInIsolation($view) : '';
      return new JsonResponse([
        'block_html' => $rendered,
        'total_price' => $total_price,
      ]);
    }
    else {
      $response = new AjaxResponse();

      $selector = '.' . ProjectConstants::DELIVERY_SIDEBAR_CLASS; 
      $response->addCommand(new HtmlCommand($selector, $view));

      $response->addCommand(new HtmlCommand(
        ProjectConstants::DELIVERY_CART_PRICE_TOTAL_CLASSNAME,
        $total_price ? $total_price : 'Корзина'
      ));

      $product = $order_item->getPurchasedEntity()->getProduct();
      $view_builder = $this->entityTypeManager()->getViewBuilder('commerce_product');
      $build = $view_builder->view($product, 'product_card');

      $response->addCommand(new ReplaceCommand(
        '[data-product-id="' . $product->id() . '"]',
        $build
      ));

      return $response;
    }
  }

  /**
   * Удаляет позицию заказа.
   */
  public function deleteOrderItem(Request $request)  {
    $order_item_id = $request->request->get('order_item_id');
    $quantity = (int) $request->request->get('quantity');

    $order_item = $this->entityTypeManager()->getStorage('commerce_order_item')->load($order_item_id);

    $order = $order_item->getOrder();

    $order->removeItem($order_item);
    $order->save();

    $order_item->delete();

    $response = new AjaxResponse();

    $selector = '.' . ProjectConstants::DELIVERY_SIDEBAR_CLASS; 

    $view = $this->buildView();
    $response->addCommand(new HtmlCommand($selector, $view));

    $total_price = $this->cartService->getTotalPrice();

    $response->addCommand(new HtmlCommand(
      ProjectConstants::DELIVERY_CART_PRICE_TOTAL_CLASSNAME,
      $total_price ? $total_price : 'Корзина'
    ));

    $product = $order_item->getPurchasedEntity()->getProduct();
    $view_builder = $this->entityTypeManager()->getViewBuilder('commerce_product');
    $build = $view_builder->view($product, 'product_card');

    $response->addCommand(new ReplaceCommand(
      '[data-product-id="' . $product->id() . '"]',
      $build
    ));

    return $response; 
  }

  public function buildView() {
    // Перестраиваем блок сводки.
    $view = Views::getView(ProjectConstants::VIEW_DELIVERY_SIDEBAR);

    if ($view) {
      $view->setDisplay(ProjectConstants::VIEW_DELIVERY_SIDEBAR_DISPLAY_ID);
      $view->preExecute();
      $view->execute();

      return $view->render();
    }

    return;
  }

  public function renderView() {
    $build = $this->buildView();
    return !empty($build) ? (string) $this->renderer->renderInIsolation($build) : '';
  }

  /**
   * Возвращает full view товара для модального окна.
   */
  public function productModal(Product $commerce_product): AjaxResponse {
    $view_builder = $this->entityTypeManager->getViewBuilder('commerce_product');
    $build = $view_builder->view($commerce_product, 'full');

    $response = new AjaxResponse();
    $response->addCommand(new OpenModalDialogCommand(
      $commerce_product->label(),
      $build,
      ['width' => '800']
    ));

    return $response;
  }

  /**
   * Применяет промокод к заказу.
   */
  public function applyCoupon(Request $request): JsonResponse {
    $coupon_code = $request->request->get('coupon_code');
    $order_id = $request->request->get('order_id');

    if (empty($coupon_code) || empty($order_id)) {
      return new JsonResponse(['error' => 'Не указан промокод или заказ.'], 400);
    }

    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = $this->entityTypeManager->getStorage('commerce_order')->load($order_id);
    if (!$order) {
      return new JsonResponse(['error' => 'Заказ не найден.'], 404);
    }

    try {
      $coupon_storage = $this->entityTypeManager->getStorage('commerce_promotion_coupon');
      $coupons = $coupon_storage->loadByProperties(['code' => $coupon_code]);
      if (empty($coupons)) {
        return new JsonResponse(['error' => 'Промокод не найден.'], 404);
      }

      /** @var \Drupal\commerce_promotion\Entity\CouponInterface $coupon */
      $coupon = reset($coupons);
      $promotion = $coupon->getPromotion();
      if ($promotion) {
        $order->get('coupons')->appendItem($coupon);
        $order->save();
        return new JsonResponse(['message' => 'Промокод применён.']);
      }
    } catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }

    return new JsonResponse(['error' => 'Не удалось применить промокод.'], 400);
  }

}