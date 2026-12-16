<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_product\Entity\ProductInterface;

/**
 * @todo Add class description.
 */
final class ProductService {

  /**
   * Constructs a Product object.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * @todo Add method description.
   */
  public function getProductAttributes(ProductInterface $product) {
    $attributes = [];

    $product_variations = $product->getVariations();

    foreach ($product_variations as $product_variation) {
      $attr_values = $product_variation->getAttributeValues();

      if (!empty($attr_values)) {
        foreach ($attr_values as $attr_value) {
          $attributes[$attr_value->getAttributeId()][$attr_value->id()] = $attr_value->getName();
        }
      }
    }

    return $attributes;
  }

  /**
   *
   */
  public function getDefaultAttributes() {
    $default_attributes = [];
    $product_attributes = $this->entityTypeManager->getStorage('commerce_product_attribute')->loadByProperties([]);

    if (!empty($product_attributes)) {
      foreach ($product_attributes as $id => $product_attribute) {
        if (empty($default_attributes[$id]['name'])) {
          $default_attributes[$id]['name'] = $product_attribute->label();
        }

        $values = $product_attribute->getValues();
        if (!empty($values)) {
          foreach ($values as $value_id => $value) {
            $default_attributes[$id]['options'][$value_id] = $value->getName();
          }
        }
      }
    }

    return $default_attributes;
  }

}
