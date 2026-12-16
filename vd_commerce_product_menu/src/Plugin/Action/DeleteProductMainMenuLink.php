<?php

namespace Drupal\vd_commerce_product_menu\Plugin\Action;

use Drupal\commerce_product\Entity\ProductInterface;

/**
 * Deletes a main menu link for a Commerce product.
 *
 * @Action(
 *   id = "vd_delete_product_main_menu_link",
 *   label = @Translation("Delete product link from main menu"),
 *   type = "commerce_product"
 * )
 */
class DeleteProductMainMenuLink extends ProductMainMenuLinkActionBase {

  /**
   * {@inheritdoc}
   */
  public function execute($entity = NULL) {
    if (!$entity instanceof ProductInterface) {
      return;
    }

    $deleted = $this->deleteProductLinks($entity);

    return $this->formatPlural(
      $deleted,
      'Deleted 1 menu link for @product.',
      'Deleted @count menu links for @product.',
      [
        '@product' => $entity->label(),
        '@count' => $deleted,
      ]
    );
  }

}