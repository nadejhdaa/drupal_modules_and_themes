<?php

declare(strict_types=1);

namespace Drupal\commerce_product_variation_ui\Form;

use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product_variation_ui\VariationResolver;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\InvokeCommand;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Ajax\HtmlCommand;
use Drupal\Core\Render\RendererInterface;
use Drupal\commerce_product_variation_ui\ProductService;

/**
 *
 */
final class VariationSelectorForm extends FormBase {
  protected $resolver;

  protected $entityTypeManager;

  protected $renderer;


  protected $product;

  protected $productId;

  protected $productService;

  protected $productVariations = [];

  protected $selectedVariation;

  public function __construct(
    VariationResolver $variation_resolver,
    EntityTypeManagerInterface $entity_type_manager,
    RendererInterface $renderer,
    ProductService $product_service,
  ) {
    $this->resolver = $variation_resolver;
    $this->entityTypeManager = $entity_type_manager;
    $this->renderer = $renderer;
    $this->productService = $product_service;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
          $container->get('commerce_product_variation_ui.resolver'),
          $container->get('entity_type.manager'),
          $container->get('renderer'),
          $container->get('commerce_product_variation_ui.product_service'),
      );
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'commerce_product_variation_selector_form';
  }

  /**
   *
   */
  public function setProductVariations(): void {
    $variations_by_id = [];
    foreach ($this->product->getVariations() as $variation) {
      $variations_by_id[$variation->id()] = $variation;
    }
    $this->productVariations = $variations_by_id;
  }

  /**
   *
   */
  public function setProduct($product = NULL): void {
    if ($product) {
      $this->product = $product;
    }
  }

  /**
   *
   */
  protected function getAttributesWrapperId(): string {
    return 'product-' . $this->productId . '-attributes-wrapper';
  }

  /**
   *
   */
  protected function getPriceWrapperId(): string {
    return 'product-' . $this->productId . '-price-wrapper';
  }

  /**
   *
   */
  public function buildForm(
    array $form,
    FormStateInterface $form_state,
    ?ProductInterface $product = NULL,
  ): array {
    $this->setProduct($product);
    $this->setProductVariations();

    $default_attributes = $this->productService->getDefaultAttributes();
    $product_attributes = $this->productService->getProductAttributes($this->product);
    $attribute_names = array_keys($product_attributes);

    $variation_map = $this->getVariationMap();

    // Текущий выбор пользователя (при первой отрисовке пусто).
    $selected = [];
    foreach ($attribute_names as $name) {
      $value = $form_state->getValue($name);
      if ($value !== NULL && $value !== '' && isset($product_attributes[$name][$value])) {
        $selected[$name] = (string) $value;
      }
    }

    // Атрибут, который пользователь изменил только что, имеет приоритет.
    $trigger = $form_state->getTriggeringElement();
    $priority = $trigger['#parents'][0] ?? NULL;

    $selected = $this->normalizeSelection($selected, $variation_map, $priority);

    // Сбрасываем выбор, который перестал быть актуальным.
    $input = $form_state->getUserInput();
    foreach ($attribute_names as $name) {
      if (!isset($selected[$name])) {
        unset($input[$name]);
        $form_state->unsetValue($name);
      }
    }
    $form_state->setUserInput($input);

    // Вариацию и цену определяем после цикла.
    $this->selectedVariation = $this->resolveSelectedVariation($selected, $variation_map);

    $form_classname = $this->buildFormClassName();

    $form['#attributes']['class'] = [
      $form_classname,
    ];

    $form['kbzhu'] = [
      '#prefix' => '<div class="product__full__variation__kbzhu">',
      '#suffix' => '</div>',
      '#type' => 'markup',
    ];

    if (!$this->selectedVariation->get('field_kbzhu')->isEmpty()) {
      $build = $this->selectedVariation->field_kbzhu->view('default');
      $form['kbzhu']['#markup'] = $this->renderer->render($build);
    }

    $form['attributes_wrapper'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => $this->getAttributesWrapperId(),
        'class' => [
          'product__attributes-wrapper',
          'mt-4',
        ],
      ],
    ];

    foreach ($product_attributes as $name => $options) {
      // Значения этого атрибута, совместимые с выбором в ДРУГИХ атрибутах.
      $others = $selected;
      unset($others[$name]);

      $allowed = [];
      foreach ($this->matchingVariations($others, $variation_map) as $attrs) {
        if (isset($attrs[$name])) {
          $allowed[$attrs[$name]] = TRUE;
        }
      }

      $options = array_intersect_key($options, $allowed);
      $form['attributes_wrapper'][$name] = [
        '#type' => 'radios',
        '#options' => $options,
        '#title' => !empty($default_attributes[$name]['name']) ? $default_attributes[$name]['name'] : '',
        '#default_value' => $selected[$name] ?? array_key_first($options),
        '#ajax' => [
          'callback' => '::selectAttributeAjaxCallback',
          'progress' => [
            'type' => 'none', 
          ],
        ],
        '#attributes' => [
          'class' => [
            'bg-transparent',
            'border-0',
          ],
        ],
      ];
    }

    // $form['price_wrapper'] = $this->buildPriceElement();

    return $form;
  }

  /**
   * AJAX callback: обновляет опции, цену и форму добавления в корзину.
   */
  public function selectAttributeAjaxCallback(array &$form, FormStateInterface $form_state): AjaxResponse {
    // Перестраиваем форму с текущими значениями, чтобы buildForm()
    // заново посчитал опции, вариацию и цену.
    $form_state->setRebuild(TRUE);
    $new_form = \Drupal::formBuilder()->rebuildForm($form['#form_id'], $form_state);

    $response = new AjaxResponse();

    $response->addCommand(new ReplaceCommand(
          '#' . $this->getAttributesWrapperId(),
          $new_form['attributes_wrapper']
      ));
    $response->addCommand(new ReplaceCommand(
          '#' . $this->getPriceWrapperId(),
          $new_form['price_wrapper']
      ));

    $selector = '.product-variation-cart-form-' . $this->product->id();

    $values = $form_state->getValues();
    foreach ($values as $name => $value) {
      if (!empty($value) && !str_contains($name, 'form')) {
        $selected[$name] = $value;
      }
    }

    $variation_map = $this->getVariationMap();

    $this->selectedVariation = $this->resolveSelectedVariation($selected, $variation_map);

    if (!$this->selectedVariation->get('field_kbzhu')->isEmpty()) {
      $form_classname = $this->buildFormClassName();
      $selector_kbzhu = '.' . $form_classname . ' .product__full__variation__kbzhu';

      $build = $this->selectedVariation->field_kbzhu->view('default');

      $response->addCommand(new HtmlCommand(
            $selector_kbzhu,
            $build,
        ));
    }

    $response->addCommand(new InvokeCommand(
          $selector . ' input[name="variation_id"]',
          'val',
          [$this->selectedVariation->id()],
      ));

    $response->addCommand(new InvokeCommand(
          $selector . ' input[name="variation_id"]',
          'trigger',
          ['change'],
      ));

    return $response;
  }

  /**
   * Определяет вариацию по текущему выбору.
   */
  protected function resolveSelectedVariation(array $selected, array $variation_map) {
    $default = $this->product->getDefaultVariation();
    $matching = $this->matchingVariations($selected, $variation_map);

    if (!$matching) {
      return $default;
    }

    // Дефолтная вариация подходит под выбор - оставляем её.
    if ($default && isset($matching[$default->id()])) {
      return $default;
    }

    $variation_id = array_key_first($matching);

    return $this->productVariations[$variation_id] ?? $default;
  }

  /**
   * Render array с ценой выбранной вариации.
   */
  protected function buildPriceElement(): array {
    $price = $this->selectedVariation->getPrice();
    $formatter = \Drupal::service('commerce_price.currency_formatter');

    return [
      '#type' => 'container',
      '#attributes' => ['id' => $this->getPriceWrapperId()],
      'price' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#value' => $formatter->format($price->getNumber(), $price->getCurrencyCode()),
        '#attributes' => [
          'data-product-variation-price' => 'product-variation-' . $this->selectedVariation->id() . '-price',
        ],
      ],
    ];
  }

  /**
   * [variation_id => [attribute_id => value_id]].
   */
  protected function getVariationMap(): array {
    $map = [];
    foreach ($this->productVariations as $variation) {
      foreach ($variation->getAttributeValues() as $attr) {
        if ($attr) {
          $map[$variation->id()][$attr->getAttributeId()] = (string) $attr->id();
        }
      }
    }
    return $map;
  }

  /**
   * Вариации, у которых совпадают все выбранные значения.
   */
  protected function matchingVariations(array $selected, array $variation_map): array {
    return array_filter($variation_map, function (array $attrs) use ($selected) {
      foreach ($selected as $name => $value) {
        if (($attrs[$name] ?? NULL) !== (string) $value) {
          return FALSE;
        }
      }
        return TRUE;
    });
  }

  /**
   * Убирает из выбора значения, дающие несуществующую комбинацию.
   */
  protected function normalizeSelection(array $selected, array $variation_map, ?string $priority): array {
    if (!$selected || $this->matchingVariations($selected, $variation_map)) {
      return $selected;
    }

    $keep = isset($selected[$priority]) ? [$priority => $selected[$priority]] : [];
    foreach ($selected as $name => $value) {
      if ($name === $priority) {
        continue;
      }
      $try = $keep + [$name => $value];
      if ($this->matchingVariations($try, $variation_map)) {
        $keep = $try;
      }
    }
    return $keep;
  }

  /**
   *
   */
  public function ajaxUpdateVariation(array &$form, FormStateInterface $form_state): AjaxResponse {
    $response = new AjaxResponse();

    $product_id = (string) $form_state->get('product_id');

    // Replace both radio groups with the newly filtered options.
    $response->addCommand(new ReplaceCommand(
          '#variation-selector-options-' . $product_id,
          $this->renderer->renderInIsolation($form['selector_wrapper']),
      ));

    $diameter_id = (string) $form_state->getValue('diametr', '');
    $dough_id = (string) $form_state->getValue('dough', '');

    $variation_id = '';

    $product = $this->entityTypeManager
      ->getStorage('commerce_product')
      ->load($product_id);

    if ($product instanceof ProductInterface) {
      foreach ($this->resolver->getCombinations($product) as $combination) {
        if (
              (string) $combination['diametr_id'] === $diameter_id &&
              (string) $combination['dough_id'] === $dough_id
          ) {
          $variation_id = (string) $combination['variation_id'];
          break;
        }
      }
    }

    $selector = '.product-variation-cart-form-' . $product_id;
 
    $response->addCommand(new InvokeCommand(
          $selector . ' input[name="variation_id"]',
          'val',
          [$variation_id],
      ));

    $response->addCommand(new InvokeCommand(
          $selector . ' [data-commerce-add-to-cart]',
          'prop',
          ['disabled', $variation_id === ''],
      ));

    return $response;
  }

  /**
   * Gets diameter options compatible with the selected dough.
   */
  private function getDiameterOptions(
    array $combinations,
    string $dough_id,
  ): array {
    $options = [];

    foreach ($combinations as $combination) {
      if ((string) $combination['dough_id'] !== $dough_id) {
        continue;
      }

      $options[(string) $combination['diametr_id']]
            = $combination['diametr_label'];
    }

    return $options;
  }

  /**
   * Gets dough options compatible with the selected diameter.
   */
  private function getDoughOptions(
    array $combinations,
    string $diameter_id,
  ): array {
    $options = [];

    foreach ($combinations as $combination) {
      if ((string) $combination['diametr_id'] !== $diameter_id) {
        continue;
      }

      $options[(string) $combination['dough_id']]
            = $combination['dough_label'];
    }

    return $options;
  }

  /**
   * Checks whether the selected combination exists.
   */
  private function combinationExists(
    array $combinations,
    string $diameter_id,
    string $dough_id,
  ): bool {
    foreach ($combinations as $combination) {
      if (
            (string) $combination['diametr_id'] === $diameter_id &&
            (string) $combination['dough_id'] === $dough_id
        ) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   *
   */
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    // Selection is handled by AJAX.
  }

  /**
   *
   */
  public function buildFormClassName() {
    return 'commerce-product-variation-selector-form-' . $this->product->id();
  }

}
