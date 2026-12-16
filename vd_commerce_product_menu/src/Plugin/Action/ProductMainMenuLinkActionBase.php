<?php

namespace Drupal\vd_commerce_product_menu\Plugin\Action;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Action\ActionBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\views_bulk_operations\Action\ViewsBulkOperationsActionBase;

/**
 * Base class for product main menu link actions.
 */
abstract class ProductMainMenuLinkActionBase extends ViewsBulkOperationsActionBase {

  /**
   * Menu machine name.
   */
  protected const MENU_NAME = 'main';

  /**
   * Returns product menu link URI.
   */
  protected function getProductUri(ProductInterface $product): string {
    return 'entity:commerce_product/' . $product->id();
  }

  protected function getTermUri($term): string {
    return 'entity:taxonomy_term/' . $term->id();
  }

  /**
   * Creates a menu link for a product.
   */
  protected function createProductLink(ProductInterface $product): bool {
    $storage = \Drupal::entityTypeManager()
      ->getStorage('menu_link_content');

    $uri = $this->getProductUri($product);

    // Avoid duplicate links.
    $existing = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('menu_name', self::MENU_NAME)
      ->condition('link.uri', $uri)
      ->range(0, 1)
      ->execute();

    if ($existing) {
      return FALSE;
    }

    if(!$product->get('field_section')->isEmpty() && $product->hasField('field_section')) {
      $term = $product->field_section->entity;
      $tid = $term->id();
 
      $menu_link_manager = \Drupal::service('plugin.manager.menu.link');

      $links = $menu_link_manager->loadLinksByRoute(
        'entity.taxonomy_term.canonical',
        ['taxonomy_term' => $tid]
      );

      if (!empty($links)) {
        $parent_link = reset($links);
        
        $storage->create([
          'title' => $product->label(),
          'link' => [
            'uri' => $uri,
          ],
          'menu_name' => self::MENU_NAME,
          'enabled' => TRUE,
          'parent' => $parent_link->getPluginId(),
        ])->save();
      }
    }

    return TRUE;
  }

  /**
   * Deletes menu links for a product.
   */
  protected function deleteProductLinks(ProductInterface $product): int {
    $storage = \Drupal::entityTypeManager()
      ->getStorage('menu_link_content');

    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('menu_name', self::MENU_NAME)
      ->condition('link.uri', $this->getProductUri($product))
      ->execute();

    if (!$ids) {
      return 0;
    }

    $links = $storage->loadMultiple($ids);
    $storage->delete($links);

    return count($links);
  }

  /**
   * {@inheritdoc}
   */
  public function access($object, AccountInterface $account = NULL, $return_as_object = FALSE) {
    $access = $object instanceof ProductInterface
      && $object->access('update', $account)
      && $account->hasPermission('administer menu');

    return $return_as_object
      ? \Drupal\Core\Access\AccessResult::allowedIf($access)
      : $access;
  }

}