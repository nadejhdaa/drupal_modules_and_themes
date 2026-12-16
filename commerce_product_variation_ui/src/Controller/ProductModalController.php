<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui\Controller;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Controller\ControllerBase;

/**
 * Returns product content for the AJAX modal.
 */
final class ProductModalController extends ControllerBase {

  /**
   * Displays the product in the modal.
   */
  public function view(ProductInterface $commerce_product): array {
    return $this->entityTypeManager()
      ->getViewBuilder('commerce_product')
      ->view($commerce_product, 'product_modal');
  }

}
