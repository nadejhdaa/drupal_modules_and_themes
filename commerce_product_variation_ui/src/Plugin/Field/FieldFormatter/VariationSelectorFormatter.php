<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui\Plugin\Field\FieldFormatter;

use Drupal\commerce_product_variation_ui\VariationResolver;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Field\FormatterInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\commerce_product_variation_ui\Form\VariationSelectorForm;

/**
 * Displays product variation attribute selectors.
 *
 * @FieldFormatter(
 *   id = "commerce_product_variation_selector",
 *   label = @Translation("Product variation selector (diametr / dough)"),
 *   field_types = {
 *     "entity_reference"
 *   }
 * )
 */
final class VariationSelectorFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  public function __construct(
    string $plugin_id,
    mixed $plugin_definition,
    FieldDefinitionInterface $field_definition,
    array $settings,
    string $label,
    string $view_mode,
    array $third_party_settings,
    private readonly VariationResolver $resolver,
    private readonly FormBuilderInterface $formBuilder,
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
  ): FormatterInterface {
    return new static(
          $plugin_id,
          $plugin_definition,
          $configuration['field_definition'],
          $configuration['settings'],
          $configuration['label'],
          $configuration['view_mode'],
          $configuration['third_party_settings'],
          $container->get('commerce_product_variation_ui.resolver'),
          $container->get('form_builder'),
      );
  }

  /**
   *
   */
  public static function isApplicable(FieldDefinitionInterface $field_definition): bool {
    return $field_definition->getTargetEntityTypeId() === 'commerce_product'
        && $field_definition->getName() === 'variations';
  }

  /**
   *
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $product = $items->getEntity();

    if (!$product instanceof ProductInterface) {
      return [];
    }

    return [
      $this->formBuilder->getForm(
          VariationSelectorForm::class,
          $product,
      ),
    ];
  }
}
