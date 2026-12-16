<?php

declare(strict_types=1);

namespace Drupal\delivery_order\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides a cart summary block.
 */
#[Block(
  id: 'delivery_order_cart_summary',
  admin_label: new TranslatableMarkup('Cart summary'),
  category: new TranslatableMarkup('Custom'),
)]
final class CartSummaryBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $pane_manager = \Drupal::service('plugin.manager.commerce_checkout_pane');
    // $order = \Drupal::service('commerce_cart.cart_provider')->getCart();
    $order_storage = \Drupal::service('entity_type.manager')->getStorage('commerce_order');
    $order = $order_storage->load(8);

    dsm($order);

    $build = [
    '#theme' => 'commerce_checkout_order_summary',
    '#order_entity' => $order,
    '#checkout_step' => 'order_information',
    '#pane_id' => 'my_custom_pane_id', // Уникальный ID для панели.
    '#title' => t('Заголовок панели'),
    '#type' => 'container', // Или 'fieldset', 'details' и т.д.
    '#attributes' => [
      'class' => ['my-custom-pane-class'],
    ],
    // Сюда можно добавить любой контент.
    'content' => [
      '#markup' => t('Это программно отрендеренная панель.'),
    ],
    // Важно: подключаем библиотеки, от которых зависит тема.
    '#attached' => [
      'library' => ['commerce_checkout/checkout'],
    ],
  ];

    // $build['content'] = [
    //   '#markup' => $this->t('It works!'),
    // ];
    return $build;
  }

}
