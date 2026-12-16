<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;

/**
 *
 */
final class VariationResolver {

  /**
   * Returns available attribute combinations for a product.
   */
  public function getCombinations(ProductInterface $product): array {
    $combinations = [];

    foreach ($product->get('variations')->referencedEntities() as $variation) {
      if (
            !$variation instanceof ProductVariationInterface ||
            !$variation->get('status')->value
        ) {
        continue;
      }

      $diameter_id = $variation->getAttributeValueId('attribute_diametr');
      $dough_id = $variation->getAttributeValueId('attribute_dough');

      if (!$diameter_id || !$dough_id) {
        continue;
      }

      $diameter = $variation->getAttributeValue('attribute_diametr');
      $dough = $variation->getAttributeValue('attribute_dough');

      if (!$diameter || !$dough) {
        continue;
      }

      $combinations[] = [
        'variation_id' => (int) $variation->id(),
        'diametr_id' => (string) $diameter_id,
        'diametr_label' => $diameter->label(),
        'dough_id' => (string) $dough_id,
        'dough_label' => $dough->label(),
        'price' => $variation->getPrice()?->getNumber(),
        'currency' => $variation->getPrice()?->getCurrencyCode(),
      ];
    }

    return $combinations;
  }

  /**
   * Finds a variation by selected attribute value IDs.
   */
  public function resolve(
    ProductInterface $product,
    string $diameter_id,
    string $dough_id,
  ): ?ProductVariationInterface {
    foreach ($product->get('variations')->referencedEntities() as $variation) {
      if (
            !$variation instanceof ProductVariationInterface ||
            !$variation->get('status')->value
        ) {
        continue;
      }

      if (
            (string) $variation->getAttributeValueId('attribute_diametr')
            === $diameter_id &&
            (string) $variation->getAttributeValueId('attribute_dough')
            === $dough_id
        ) {
        return $variation;
      }
    }

    return NULL;
  }

  /**
   * Gets the default active variation for a product.
   */
  public function getDefaultVariation(
    ProductInterface $product,
  ): ?ProductVariationInterface {
    $default_variation = $product->getDefaultVariation();

    if (
          $default_variation instanceof ProductVariationInterface &&
          (bool) $default_variation->get('status')->value
      ) {
      return $default_variation;
    }

    // Если вариация по умолчанию отсутствует или неактивна,
    // выбираем первую активную вариацию.
    foreach ($product->get('variations')->referencedEntities() as $variation) {
      if (
            $variation instanceof ProductVariationInterface &&
            (bool) $variation->get('status')->value
        ) {
        return $variation;
      }
    }

    return NULL;
  }

}
