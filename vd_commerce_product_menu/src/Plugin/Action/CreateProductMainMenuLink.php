<?php

namespace Drupal\vd_commerce_product_menu\Plugin\Action;

use Drupal\commerce_product\Entity\ProductInterface;

/**
 * Creates a main menu link for a Commerce product.
 *
 * @Action(
 *   id = "vd_create_product_main_menu_link",
 *   label = @Translation("Create product link in main menu"),
 *   type = "commerce_product"
 * )
 */
class CreateProductMainMenuLink extends ProductMainMenuLinkActionBase {

  /**
   * {@inheritdoc}
   */
  public function execute($entity = NULL) {
    if (!$entity instanceof ProductInterface) {
      return;
    }

    if ($this->createProductLink($entity)) {
      return $this->t('Menu link created for @product.', [
        '@product' => $entity->label(),
      ]);
    }

    return $this->t('Menu link already exists for @product.', [
      '@product' => $entity->label(),
    ]);
  }

}