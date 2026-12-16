<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui\Plugin\Block;

use Drupal\commerce_product_variation_ui\Form\VariationCartForm;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a separate product variation cart form block.
 *
 * @Block(
 *   id = "commerce_product_variation_cart",
 *   admin_label = @Translation("Product variation add to cart"),
 *   category = @Translation("Commerce")
 * )
 */
final class VariationCartBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly RouteMatchInterface $routeMatch,
    private readonly FormBuilderInterface $formBuilder,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   *
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): static {
    return new static(
          $configuration,
          $plugin_id,
          $plugin_definition,
          $container->get('current_route_match'),
          $container->get('form_builder'),
      );
  }

  /**
   *
   */
  public function build(): array {
    $product = $this->routeMatch->getParameter('commerce_product');

    if (!$product instanceof ProductInterface) {
      return [];
    }

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['product-variation-cart-block'],
        'data-product-id' => (string) $product->id(),
      ],
      'form' => $this->formBuilder->getForm(
          VariationCartForm::class,
          $product,
      ),
      '#cache' => [
        'contexts' => ['route'],
        'tags' => $product->getCacheTags(),
      ],
    ];
  }

}
