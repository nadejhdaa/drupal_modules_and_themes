<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\commerce_cart\CartManagerInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce_order\Resolver\ChainOrderTypeResolverInterface;
use Drupal\commerce_price\CurrencyFormatter;
use Drupal\commerce_price\Resolver\ChainPriceResolverInterface;
use Drupal\custom_product_commerce_utility\CartService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\delivery_constants\ProjectConstants;
use Drupal\views\Views;

/**
 * Returns responses for Commerce Product Variation UI routes.
 */
final class CommerceProductVariationUiController extends ControllerBase {

  /**
   * The controller constructor.
   */
  public function __construct(
    private readonly CartManagerInterface $commerceCartCartManager,
    private readonly CartProviderInterface $commerceCartCartProvider,
    private readonly ChainOrderTypeResolverInterface $commerceOrderChainOrderTypeResolver,
    private readonly ChainPriceResolverInterface $commercePriceChainPriceResolver,
    private readonly CurrencyFormatter $commercePriceCurrencyFormatter,
    private readonly CartService $cartService,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('commerce_cart.cart_manager'),
      $container->get('commerce_cart.cart_provider'),
      $container->get('commerce_order.chain_order_type_resolver'),
      $container->get('commerce_price.chain_price_resolver'),
      $container->get('commerce_price.currency_formatter'),
      $container->get('custom_product_commerce_utility.cart_service'),
      $container->get('renderer'),
    );
  }

  /**
   * Builds the response.
   */
  public function __invoke(Request $request): AjaxResponse {
    $response = new AjaxResponse();
    $variation_id = $request->get('variation_id');
    $variation = $this->entityTypeManager()
      ->getStorage('commerce_product_variation')
      ->load($variation_id);
    
    $order_item = $this->cartService->addToCart($variation);

    $total_price = $this->cartService->getTotalPrice();

    $response->addCommand(new HtmlCommand(
      ProjectConstants::DELIVERY_CART_PRICE_TOTAL_CLASSNAME ,
      $total_price ? $total_price : 'Корзина'
    ));

    $view = Views::getView(ProjectConstants::VIEW_DELIVERY_SIDEBAR);

    if ($view) {
      $view->setDisplay(ProjectConstants::VIEW_DELIVERY_SIDEBAR_DISPLAY_ID);
      $view->execute();

      $response->addCommand(new HtmlCommand(
        '.' . ProjectConstants::DELIVERY_SIDEBAR_CLASS,
        $view->render()
      ));
    }

    $product = $variation->getProduct();
    $view_builder = $this->entityTypeManager()->getViewBuilder('commerce_product');
    $build = $view_builder->view($product, 'product_card');

    $response->addCommand(new ReplaceCommand(
      '[data-product-id="' . $product->id() . '"]',
      $build
    )); 
    return $response;
  }

}
