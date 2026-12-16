<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui\Plugin\Field\FieldFormatter;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\Core\Render\RendererInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Render\Markup;
use Drupal\custom_product_commerce_utility\CartService;

/**
 * Renders a link to the product in an AJAX modal.
 *
 * @FieldFormatter(
 *   id = "commerce_product_variation_modal",
 *   label = @Translation("Product modal link"),
 *   field_types = {
 *     "entity_reference"
 *   }
 * )
 */
final class ProductVariationModalFormatter extends FormatterBase {


  public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    string $label,
    string $view_mode,
    array $third_party_settings,
    private readonly RendererInterface $renderer,
    private readonly CartService $cartService,
  ) {
    parent::__construct(
          $plugin_id,
          $plugin_definition,
          $field_definition,
          $settings,
          $label,
          $view_mode,
          $third_party_settings,
      );
  }

  /**
   *
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ) {
    return new static(
          $plugin_id,
          $plugin_definition,
          $configuration['field_definition'],
          $configuration['settings'],
          $configuration['label'],
          $configuration['view_mode'],
          $configuration['third_party_settings'],
          $container->get('renderer'),
          $container->get('custom_product_commerce_utility.cart_service'),
      );
  } 

  /**
   * {@inheritdoc}
   */
  public static function defaultSettings(): array {
    return [
      'link_text' => 'Выбрать',
      'modal_width' => 1160,
    ] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(
    array $form,
    FormStateInterface $form_state,
  ): array {
    $elements = parent::settingsForm($form, $form_state);

    $elements['link_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Link text'),
      '#default_value' => $this->getSetting('link_text'),
      '#required' => TRUE,
    ];

    $elements['modal_width'] = [
      '#type' => 'number',
      '#title' => $this->t('Modal width'),
      '#default_value' => $this->getSetting('modal_width'),
      '#min' => 400,
      '#max' => 1600,
      '#required' => TRUE,
    ];

    return $elements;
  }

  /**
   * {@inheritdoc}
   */
  public function settingsSummary(): array {
    return [
      $this->t('Link: @text', [
        '@text' => $this->getSetting('link_text'),
      ]),
      $this->t('Modal width: @width px', [
        '@width' => $this->getSetting('modal_width'),
      ]),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function viewElements(
    FieldItemListInterface $items,
    $langcode,
  ): array {
    $elements = [];

    // The formatter is intended for a Commerce Product variations field.
    $product = $items->getEntity();

    if ($product->getEntityTypeId() !== 'commerce_product' || $items->isEmpty()) {
      return $elements;
    }

    $variations = $product->getVariations();

    $icon_build = [
      '#type' => 'component',
      '#component' => 'delivery:icon',
      '#props' => [
        'size' => 'btn-sm',
        'icon_size' => 'fs-4', 
        'icon' => 'plus',
        'color' => 'text-white',
      ],
    ];

    $icon = $this->renderer->render($icon_build);

    if(count($variations) > 1) {
      $elements[] = [
        '#type' => 'link',
        '#title' => Markup::create('<span>' . $this->getSetting('link_text') . '</span>'. $icon),
        '#url' => Url::fromRoute(
            'commerce_product_variation_ui.product_modal',
            ['commerce_product' => $product->id()],
        ),
        '#attributes' => [
          'class' => [
            'use-ajax',
            'product-variation-modal-link',
            'align-items-center d-flex gap-2',
            'btn', 'btn-sm', 'btn-primary'
          ],
          'data-dialog-type' => 'modal',
          'data-ajax-progress' => 'none',
          'data-dialog-options' => json_encode([
            'width' => (int) $this->getSetting('modal_width'),
            'classes' => [
              'ui-dialog' => 'product__modal product__modal--without-title rounded-3 py-4 px-5',
              'ui-dialog-titlebar-close' => 'btn-close delivery__btn--close btn-md',
              'ui-dialog-title' => 'd-none',
            ],
            'dialogShowHeader' => FALSE,
            'dialogShowHeaderTitle' => FALSE,
          ]),
        ],
        '#attached' => [
          'library' => [
            'core/drupal.dialog.ajax',
          ],
        ],
      ];
    }
    else {
      $variation = reset($variations);
      $cart_item = $this->cartService->findCartItem($variation);
      
      if(!$cart_item ) {
        $elements[] = [
          '#type' => 'link',
          '#title' => Markup::create('<span>В корзину</span>'. $icon),
          '#url' => Url::fromRoute('commerce_product_variation_ui.product_variation_actions', [], [
            'query' => [
              'variation_id' => $variation->id(),
            ],
          ]),
          '#attributes' => [
            'class' => [ 
              'use-ajax',
              'align-items-center d-flex gap-2',
              'btn', 'btn-sm', 'btn-primary',
            ],
            'data-ajax-progress' => 'fullscreen',
          ],
        ];
      }
      else {
        $quantity = (int) $cart_item->getQuantity();
        $container = [
          '#type' => 'container',
          '#attributes' => [
            'class' => [
              'd-flex',
              'align-items-center',
            ],
          ],
        ];

        $container['decrease'] = [
          '#type' => 'link',
          '#title' => Markup::create('<i class="bi bi-dash d-inline-block"></i>'),
          '#url' => Url::fromRoute('delivery_order.update_quantity', [], [
            'query' => [
              'order_item_id' => $cart_item->id(),
              'quantity' => $quantity - 1,
            ],
          ]),
          '#attributes' => [
            'class' => [ 
              'use-ajax',
              'align-items-center d-flex gap-2',
              'btn', 'btn-sm', 'btn-primary',
            ],
          ],
          '#attached' => [
            'library' => [
              'core/drupal.ajax',
            ],
          ],
        ];

        $container['in_cart']['quantity'] = [
          '#type' => 'html_tag',
          '#value' => $quantity,
          '#tag' => 'div',
          '#attributes' => [
            'class' => [
              'px-2',
            ],
          ],
        ];

        $container['in_cart']['increase'] = [
          '#type' => 'link',
          '#title' => Markup::create($icon),
          '#url' => Url::fromRoute('delivery_order.update_quantity', [], [
            'query' => [
              'order_item_id' => $cart_item->id(),
              'quantity' => $quantity + 1,
            ],
          ]),
          '#attributes' => [
            'class' => [ 
              'use-ajax',
              'align-items-center d-flex gap-2',
              'btn', 'btn-sm', 'btn-primary',
            ],
            'data-ajax-progress' => 'fullscreen',
          ],
        ]; 

        $elements[] = $container;
      }
    }

    return $elements;
  }

}
