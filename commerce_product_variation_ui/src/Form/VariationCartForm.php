<?php

// declare(strict_types=1);.
namespace Drupal\commerce_product_variation_ui\Form;

use Drupal\commerce_cart\CartManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\commerce_product\Entity\ProductVariationInterface;
use Drupal\Core\DependencyInjection\DependencySerializationTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\commerce_cart\CartProviderInterface;
use Drupal\commerce\PurchasableEntityInterface;
use Drupal\commerce_store\SelectStoreTrait;
use Drupal\commerce_order\Resolver\OrderTypeResolverInterface;
use Drupal\commerce\Context;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_price\Resolver\ChainPriceResolverInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Ajax\HtmlCommand;
// Use Drupal\Core\Ajax\MessageCommand;
// use Drupal\commerce_price\CurrencyFormatterInterface;.
use Drupal\commerce_price\CurrencyFormatter;
use Drupal\image\Entity\ImageStyle;
use Drupal\custom_product_commerce_utility\CartService;
use Drupal\delivery_constants\ProjectConstants;
use Drupal\views\Views;

/**
 *
 */
final class VariationCartForm extends FormBase {
  protected $product;

  protected $variation;

  protected $orderItem;

  protected $cartService;

  protected CurrencyFormatter $currencyFormatter;

  use SelectStoreTrait;
  use DependencySerializationTrait;


  public function __construct(
    private readonly CartManagerInterface $cartManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly CartProviderInterface $cartProvider,
    protected readonly OrderTypeResolverInterface $orderTypeResolver,
    private readonly ChainPriceResolverInterface $chainPriceResolver,
    private readonly AccountInterface $currentUser,
    private readonly CurrencyFormatter $currency_formatter,
    private readonly CartService $cart_service,
  ) {
    $this->currencyFormatter = $currency_formatter;
    $this->cartService = $cart_service;
  }

  /**
   *
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('commerce_cart.cart_manager'),
      $container->get('entity_type.manager'),
      $container->get('commerce_cart.cart_provider'),
      $container->get('commerce_order.chain_order_type_resolver'),
      $container->get('commerce_price.chain_price_resolver'),
      $container->get('current_user'),
      $container->get('commerce_price.currency_formatter'),
      $container->get('custom_product_commerce_utility.cart_service'),
    );
  }

  /**
   *
   */
  public function getFormId(): string {
    return 'commerce_product_variation_cart_form';
  }

  /**
   *
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?ProductInterface $product = NULL): array {
    if (!$product) {
      return $form;
    }

    $input = $form_state->getUserInput();

    $this->setProduct($product);

    $form['#attributes']['class'][] = 'product-variation-cart-form-' . $product->id();
    $form['#attributes']['data-product-id'] = (string) $product->id();

    $default_variation = $product->getDefaultVariation();

    $default_variation_id = !empty($input['variation_id']) ? $input['variation_id'] : $default_variation->id();

    if ($default_variation->id() != $default_variation_id) {
      $product_variation_storage = $this->entityTypeManager->getStorage('commerce_product_variation');
      $variation = $product_variation_storage->load($default_variation_id);
    }
    else {
      $variation = $default_variation;
    }
 
    $this->setVariation($variation);

    // Ищем только реально сохранённую позицию в корзине.
    $cart_item = $this->findCartItem($variation);

    // Временный OrderItem нужен для кнопки добавления,
    // но не означает, что товар уже находится в корзине.
    $order_item = $cart_item ?? $this->createTemporaryOrderItem($variation);

    $this->setOrderItem($order_item);

    if (!$variation->get('field_images')->isEmpty()) {
      $style = ImageStyle::load('product_page');

      $uri = $variation->field_images->first()->entity->field_media_image->entity->getFileUri();

      $form['image'] = [
        '#type' => 'html_tag',
        '#tag' => 'img',
        '#attributes' => [
          'class' => [
            'product__variation__image',
          ],
          'src' => $style->buildUrl($uri),
        ],
        '#prefix' => '<div class="product__full__image-wrapper d-flex justify-content-center align-items-center rounded-3">',
        '#suffix' => '</div>',
      ];

    }

    $form['product_id'] = [
      '#type' => 'hidden',
      '#value' => (string) $product->id(),
    ];

    $form['variation_id'] = [
      '#type' => 'textfield',
      '#default_value' => $default_variation_id,
      '#value' => $default_variation_id,
      '#ajax' => [
        'callback' => '::updateFormAjaxCallback',
        'event' => 'change',
      ],
      '#attributes' => [
        'class' => [
          'd-none',
        ],
      ],
    ];

    $form['cart_controls_wrapper'] = [
      '#type' => 'container',
      '#attributes' => [
        'id' => 'product-cart-controls-' . $product->id(),
        'class' => ['d-flex', 'flex-row-reverse', 'gap-3', 'product__controls'],
      ],
    ];

    // Счётчик показываем только при наличии вариации в корзине.
    if ($cart_item) {
      $form['cart_controls_wrapper']['quantity_wrapper'] = [
        '#type' => 'container',
        '#attributes' => [
          'id' => 'product-quantity-wrapper-' . $product->id(),
          'class' => ['product-quantity-control', 'd-flex', 'align-items-center', 'product__quantity-wrapper', 'overflow-hidden'],
        ],
      ];

      $form['cart_controls_wrapper']['quantity_wrapper']['decrease'] = [
        '#type' => 'submit',
        '#value' => '−',
        '#name' => 'cart_minus',
        '#submit' => ['::decreaseQuantity'],
        '#limit_validation_errors' => [],
        '#ajax' => [
          'callback' => '::quantityAjaxCallback',
          'wrapper' => 'product-cart-controls-' . $product->id(),
          'event' => 'click',
          'progress' => [
            'type' => 'none', 
          ],
        ],
        '#attributes' => [
          'class' => ['js-product-quantity', 'cursor-pointer', 'border-0', 'no-btn', 'px-3', 'h-100', 'bg-transparent'],
          'aria-label' => $this->t('Decrease quantity'),
        ],
      ];

      $quantity = (int) $cart_item->getQuantity();

      $form['cart_controls_wrapper']['quantity_wrapper']['quantity'] = [
        '#type' => 'number', 
        '#default_value' => $quantity,
        '#min' => 1,
        '#step' => 1,
        '#required' => TRUE,
        '#size' => 3,
        '#attributes' => [
          'class' => ['js-product-quantity', 'd-none'],
          'min' => 1,
          'inputmode' => 'numeric',
          'disabled'
        ],
      ];
      $form['cart_controls_wrapper']['quantity_wrapper']['quantity_markup'] = [
        '#type' => 'html_tag',
        '#tag' => 'div', 
        '#value' => $quantity,  
        '#attributes' => [
          'class' => ['js-product-quantity', 'px-2'],
          'min' => 1,
          'inputmode' => 'numeric',
          'disabled' => 1,
        ],
      ];

      $form['cart_controls_wrapper']['quantity_wrapper']['increase'] = [
        '#type' => 'submit',
        '#value' => '+',
        '#name' => 'cart_plus',
        '#submit' => ['::increaseQuantity'],
        '#limit_validation_errors' => [],
        '#ajax' => [
          'callback' => '::quantityAjaxCallback',
          'wrapper' => 'product-cart-controls-' . $product->id(),
          'event' => 'click',
          'progress' => [
            'type' => 'none', 
          ],
        ],
        '#attributes' => [
          'class' => ['js-quantity-increase', 'cursor-pointer', 'border-0', 'no-btn', 'px-3', 'h-100', 'bg-transparent'],
          'aria-label' => $this->t('Increase quantity'),
        ],
      ];
    }

    // Кнопка добавления/статус корзины отображается всегда.
    $form['cart_controls_wrapper']['actions']['submit'] =
        $this->buildSubmitForm($order_item, $cart_item !== NULL);

    $form['#attached']['library'][] =
        'commerce_product_variation_ui/variation_cart';

    $form['#attached']['drupalSettings']['commerceProductVariationCart'] = [
      'productId' => (string) $product->id(),
    ];

    // Pass the product entity to validation and submission.
    $form['#product_id'] = (string) $product->id();

    return $form;
  }

  /**
   *
   */
  public function buildSubmitForm(
    OrderItemInterface $order_item,
    bool $in_cart = FALSE,
  ): array {
    $in_cart = $order_item->getOrder() !== NULL;
 
    $value = $this->t('Add to cart');

    if ($in_cart) {
      $price = $order_item->getTotalPrice();
    }
    else {
      $price = $this->variation->getPrice();
    }

    if ($price) {
      $price_formatted = $this->currencyFormatter->format(
        $price->getNumber(),
        $price->getCurrencyCode(),
      );

      $text = $in_cart ? 'В корзине' : 'В корзину';

      $value = $text . ' ' . $price_formatted;
    } 

    return [
      '#type' => 'submit',
      '#value' => $value,
      '#disabled' => $in_cart,
      '#ajax' => [
        'callback' => '::updateFormAjaxCallback',
      ],
      '#name' => 'add_to_cart_submit',
      '#attributes' => [
        'class' => ['flex-grow-1', 'btn-md', 'text-white', 'bg-primary']
      ],
    ];
  }

  /**
   *
   */
  public function updateFormAjaxCallback(
    array &$form,
    FormStateInterface $form_state,
  ): AjaxResponse {
    $response = new AjaxResponse();
 
    $trigger = $form_state->getTriggeringElement();

    // Форма после успешного добавления уже должна быть перестроена.
    $response->addCommand(new ReplaceCommand(
          '.product-variation-cart-form-' . $this->product->id(),
          $form,
      ));

    // Обновляем количество товаров в блоке корзины
    // только при добавлении товара.
    if (($trigger['#name'] ?? '') === 'add_to_cart_submit') {
      $total_price = $this->cartService->getTotalPrice();

      $response->addCommand(new HtmlCommand(
        '.cart-block--summary__total-price span',
        $total_price
      ));
    }

    $view = Views::getView(ProjectConstants::VIEW_DELIVERY_SIDEBAR);

    if ($view) {
      $view->setDisplay(ProjectConstants::VIEW_DELIVERY_SIDEBAR_DISPLAY_ID);
      $view->execute();

      $response->addCommand(new HtmlCommand(
        '.' . ProjectConstants::DELIVERY_SIDEBAR_CLASS,
        $view->render()
      ));
    }

    return $response;
  }

  /**
   *
   */
  public function increaseQuantity(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $this->setQuantity($form_state, 1);
  }

  /**
   *
   */
  public function decreaseQuantity(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $this->setQuantity($form_state, -1);
  }

  /**
   * Changes the quantity and synchronizes the cart.
   */
  private function setQuantity(
    FormStateInterface $form_state,
    int $delta,
  ): void {
    // $variation = $this->getVariation($form_state);
    $variation = $this->variation;

    if (!$variation) {
      return;
    }

    // Ищем именно сохранённую позицию в корзине.
    $cart_item = $this->findCartItem($variation);

    // Если позиции нет, используем временный OrderItem.
    $order_item = $cart_item ?? $this->findOrderItem($variation);

    $current_quantity = $cart_item
        ? (int) $cart_item->getQuantity()
        : 0;
    
          
    $new_quantity = max(0, $current_quantity + $delta);

    if ($new_quantity === 0) {
      if ($cart_item && $cart_item->getOrder()) {
        $this->cartManager->removeOrderItem(
              $cart_item->getOrder(),
              $cart_item,
          );

        // После удаления создаём временную позицию.
        $order_item = $this->createTemporaryOrderItem($variation);
      }
      else {
        $order_item->setQuantity('0');
      }
    }
    elseif ($cart_item) {
      // Обновляем существующую позицию в корзине.
      $cart_item->setQuantity((string) $new_quantity);

      $this->cartManager->updateOrderItem(
            $cart_item->getOrder(),
            $cart_item,
            );

      $order_item = $cart_item;
    }
    else {
      // Новая позиция: рассчитываем цену и добавляем в корзину.
      $order_item->setQuantity((string) $new_quantity);
      $this->prepareOrderItem($order_item);

      $cart = $this->getCart($variation, $order_item);

      $this->cartManager->addOrderItem(
            $cart,
            $order_item,
            TRUE,
            );

      // Получаем сохранённую позицию после добавления.
      $order_item = $this->findCartItem($variation);
    }

    $this->setOrderItem($order_item);

    // Синхронизируем значение поля для следующей сборки формы.
    $input = $form_state->getUserInput();
    $input['cart_controls_wrapper']['quantity_wrapper']['quantity'] = $new_quantity == 0 ? 1 : $new_quantity;
    $form_state->setUserInput($input);

    $form_state->setRebuild(TRUE);
  }

  /**
   *
   */
  public function getCart($variation, $order_item) {
    $store = $this->selectStore($variation);
    $order_type_id = $this->orderTypeResolver->resolve($order_item);

    $cart = $this->cartProvider->getCart($order_type_id, $store);

    if (!$cart) {
      $cart = $this->cartProvider->createCart(
            $order_type_id,
            $store,
        );
    }

    return $cart;
  }

  /**
   * Gets the current quantity from Form API state.
   */
  private function getCurrentQuantity(FormStateInterface $form_state): int {
    // $variation = $this->getVariation($form_state);
    $variation = $this->variation;

    if (!empty($this->orderItem) && $this->orderItem->getPurchasedEntityId() == $variation->id()) {
      $quantity = $this->orderItem->getQuantity();
      return $quantity == 0 ? 1 : $quantity;
    }
  }

  /**
   *
   */
  private function createTemporaryOrderItem(
    PurchasableEntityInterface $variation,
  ): OrderItemInterface {
    $storage = $this->entityTypeManager
      ->getStorage('commerce_order_item');

    $order_item = $storage->createFromPurchasableEntity(
          $variation,
          ['quantity' => '0'],
      );

    $order_item->setTitle($variation->getOrderItemTitle());

    return $order_item;
  }

  /**
   * Returns the quantity wrapper for AJAX replacement.
   */
  public function quantityAjaxCallback(
    array &$form,
    FormStateInterface $form_state,
  ): ?AjaxResponse {
    $response = new AjaxResponse();

    $cart_controls_wrapper_selector = 'form[data-product-id="' . $this->product->id() . '"] div[data-drupal-selector="edit-cart-controls-wrapper"]';

    $trigger = $form_state->getTriggeringElement();

    $delta = $trigger['#value'] == '+' ? 1 : -1;
    $quantity = (int) $form_state->getValue('quantity');
    $new_quantity = $quantity + $delta;

    $form['cart_controls_wrapper']['quantity_wrapper']['quantity']['#value'] = $new_quantity + 7;

    $response->addCommand(new ReplaceCommand(
          $cart_controls_wrapper_selector,
          $form['cart_controls_wrapper']
      ));

    // $total_quantity = $this->getCartTotalQuantity();
    // $total_quantity_str = $this->formatPlural($total_quantity, '@count item', '@count items');
    $total_price = $this->cartService->getTotalPrice();

    $response->addCommand(new HtmlCommand(
        '.cart-block--summary__total-price span',
        $total_price
    ));

    $view = Views::getView(ProjectConstants::VIEW_DELIVERY_SIDEBAR);

    if ($view) {
      $view->setDisplay(ProjectConstants::VIEW_DELIVERY_SIDEBAR_DISPLAY_ID);
      $view->execute();

      $response->addCommand(new HtmlCommand(
        '.' . ProjectConstants::DELIVERY_SIDEBAR_CLASS,
        $view->render()
      ));
    }

    return $response;
  }

  /**
   *
   */
  public function getCartTotalQuantity($cart = NULL) {
    $total_quantity = 0;

    if (empty($cart)) {
      $cart = $this->getCart($this->variation, $this->orderItem);
    }

    if ($cart) {
      $cart_items = $cart->getItems();

      foreach ($cart_items as $cart_item) {
        $total_quantity += $cart_item->getQuantity();
      }
    }

    return (int) $total_quantity;
  }

  /**
   * Ищет позицию с этой вариацией в корзине текущего пользователя.
   */
  protected function findCartItem(
    PurchasableEntityInterface $variation,
  ): ?OrderItemInterface {
    $store = $this->selectStore($variation);

    // Создаём временную позицию, чтобы определить тип заказа
    // стандартным Commerce resolver.
    $probe = $this->createTemporaryOrderItem($variation);
    $order_type_id = $this->orderTypeResolver->resolve($probe);

    $cart = $this->cartProvider->getCart($order_type_id, $store);

    if (!$cart) {
      return NULL;
    }

    foreach ($cart->getItems() as $item) {
      if ((string) $item->getPurchasedEntityId() === (string) $variation->id()) {
        return $item;
      }
    }

    return NULL;
  }

  /**
   *
   */
  public function findOrderItem(
    PurchasableEntityInterface $variation,
  ): OrderItemInterface {
    return $this->findCartItem($variation)
        ?? $this->createTemporaryOrderItem($variation);
  }

  /**
   * Текущая вариация: принудительная, выбранная виджетом или из order item.
   */
  protected function getVariation(FormStateInterface $form_state): ?PurchasableEntityInterface {
    $variation_id = $form_state->getValue('variation_id');
    if ($variation_id) {
      $variation = $this->entityTypeManager
        ->getStorage('commerce_product_variation')
        ->load($variation_id);
      if ($variation) {
        return $variation;
      }
    }
    return $this->orderItem->getPurchasedEntity();
  }

  /**
   *
   */
  public function validateForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $trigger = $form_state->getTriggeringElement();

    if (in_array($trigger['#name'] ?? '', ['cart_plus', 'cart_minus'], TRUE)) {
      return;
    }

    $product_id = (string) $form_state->getValue('product_id', '');
    $variation_id = (string) $form_state->getValue('variation_id', '');
    $quantity = $form_state->getValue(
          ['cart_controls_wrapper', 'quantity_wrapper', 'quantity'],
          1,
      );

    if ($variation_id === '') {
      $form_state->setErrorByName(
            'variation_id',
            $this->t('Please select a product variation.'),
        );
      return;
    }

    if (
          !is_numeric($quantity) ||
          (float) $quantity < 1 ||
          (float) $quantity !== floor((float) $quantity)
      ) {
      $form_state->setErrorByName(
            'quantity',
            $this->t('Quantity must be a positive whole number.'),
        );
      return;
    }

    $product = $this->entityTypeManager
      ->getStorage('commerce_product')
      ->load($product_id);

    $variation = $this->entityTypeManager
      ->getStorage('commerce_product_variation')
      ->load($variation_id);

    if (
          !$product instanceof ProductInterface ||
          !$variation instanceof ProductVariationInterface ||
          // !$variation->isActive() ||
          !$this->belongsToProduct($product, $variation)
      ) {
      $form_state->setErrorByName(
            'variation_id',
            $this->t('The selected product variation is invalid.'),
        );
    }
  }

  /**
   *
   */
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $product_id = (string) $form_state->getValue('product_id', '');
    $variation_id = (string) $form_state->getValue('variation_id', '');
    $quantity = (int) $form_state->getValue(
          ['cart_controls_wrapper', 'quantity_wrapper', 'quantity'],
          1,
      );

    // Повторная проверка перед изменением корзины.
    $product = $this->entityTypeManager
      ->getStorage('commerce_product')
      ->load($product_id);

    $variation = $this->entityTypeManager
      ->getStorage('commerce_product_variation')
      ->load($variation_id);

    if (
          !$product instanceof ProductInterface ||
          !$variation instanceof ProductVariationInterface ||
          // !$variation->isActive() ||
          !$this->belongsToProduct($product, $variation) ||
          $quantity < 1
      ) {
      $this->messenger()->addError(
            $this->t('The selected product variation or quantity is invalid.'),
        );
      return;
    }

    // Выбираем магазин по правилам Commerce.
    $store = $this->selectStore($variation);

    if (!$store) {
      $this->messenger()->addError(
            $this->t('Unable to determine the current store.'),
        );
      return;
    }

    // Создаём OrderItem на основе выбранной покупаемой вариации.
    $order_item_storage = $this->entityTypeManager
      ->getStorage('commerce_order_item');

    $order_item = $order_item_storage->createFromPurchasableEntity(
          $variation,
          [
            'quantity' => (string) $quantity,
          ],
      );

    $order_item->setTitle($variation->getOrderItemTitle());

    // Рассчитываем цену через стандартный Commerce price resolver.
    if (!$order_item->isUnitPriceOverridden()) {
      $context = new Context($this->currentUser, $store);

      $resolved_price = $this->chainPriceResolver->resolve(
            $variation,
            $quantity,
            $context,
        );

      if ($resolved_price === NULL) {
        $this->messenger()->addError(
            $this->t('Unable to calculate the product price.'),
            );
        return;
      }

      $order_item->setUnitPrice($resolved_price);
    }

    // Определяем тип заказа через Commerce resolver.
    $order_type_id = $this->orderTypeResolver->resolve($order_item);

    // Получаем текущую корзину или создаём новую.
    $cart = $this->cartProvider->getCart($order_type_id, $store);

    if (!$cart) {
      $cart = $this->cartProvider->createCart($order_type_id, $store);
    }

    // Добавляем OrderItem через CartManager.
    // TRUE позволяет Commerce объединять одинаковые позиции.
    $this->cartManager->addOrderItem($cart, $order_item, TRUE);

    $this->messenger()->addStatus(
          $this->t('The product has been added to your cart.'),
      );

    $form_state->setRebuild(TRUE);
  }

  /**
   *
   */
  private function belongsToProduct(
    ProductInterface $product,
    ProductVariationInterface $variation,
  ): bool {
    foreach ($product->get('variations')->referencedEntities() as $item) {
      if ((string) $item->id() === (string) $variation->id()) {
        return TRUE;
      }
    }

    return FALSE;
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
  public function setOrderItem($order_item = NULL): void {
    if ($order_item) {
      $this->orderItem = $order_item;
    }
  }

  /**
   *
   */
  public function setVariation($variation = NULL): void {
    if ($variation) {
      $this->variation = $variation;
    }
  }

  /**
   * Helper function used to prepare the order item for add to cart.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface $order_item
   *   The order item to prepare.
   */
  protected function prepareOrderItem(OrderItemInterface $order_item) {
    // Now that the purchased entity is set, populate the title and price.
    $purchased_entity = $order_item->getPurchasedEntity();
    $order_item->setTitle($purchased_entity->getOrderItemTitle());
    if (!$order_item->isUnitPriceOverridden()) {
      $store = $this->selectStore($purchased_entity);
      $context = new Context($this->currentUser, $store);
      $resolved_price = $this->chainPriceResolver->resolve($purchased_entity, $order_item->getQuantity(), $context);
      $order_item->setUnitPrice($resolved_price);
    }
    $order_type_id = $this->orderTypeResolver->resolve($order_item);
    $store = $this->selectStore($purchased_entity);
    $cart = $this->cartProvider->getCart($order_type_id, $store);
    if ($cart) {
      $order_item->set('order_id', $cart->id());
    }
  }

  /**
   * Пустой валидатор: степпер не должен гонять валидацию entity-формы.
   */
  public function skipValidation(array &$form, FormStateInterface $form_state): void {
  }

}
