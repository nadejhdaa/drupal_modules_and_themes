//
// (function (Drupal, once) {
//   'use strict';
//
//   Drupal.behaviors.commerceProductVariationCart = {
//     attach(context) {
//       once(
//         'commerce-product-variation-cart',
//         '.product-variation-cart-form',
//         context
//       ).forEach((form) => {
//         const quantity = form.querySelector('.js-product-quantity');
//         const decrease = form.querySelector('.js-quantity-decrease');
//         const increase = form.querySelector('.js-quantity-increase');
//         const variationInput = form.querySelector(
//           'input[name="variation_id"]'
//         );
//         const submit = form.querySelector(
//           '[data-commerce-add-to-cart]'
//         );
//
//         const updateQuantity = (delta) => {
//           const current = Number.parseInt(quantity.value, 10) || 1;
//           const min = Number.parseInt(quantity.min, 10) || 1;
//
//           quantity.value = String(Math.max(min, current + delta));
//           quantity.dispatchEvent(new Event('change', {
//             bubbles: true,
//           }));
//         };
//
//         decrease.addEventListener('click', (event) => {
//           event.preventDefault();
//           updateQuantity(-1);
//         });
//
//         increase.addEventListener('click', (event) => {
//           event.preventDefault();
//           updateQuantity(1);
//         });
//
//         quantity.addEventListener('change', () => {
//           const value = Number.parseInt(quantity.value, 10);
//
//           if (!Number.isInteger(value) || value < 1) {
//             quantity.value = '1';
//           }
//         });
//
//         // The selector formatter synchronizes this field.
//         const syncButton = () => {
//           if (submit) {
//             submit.disabled = !variationInput?.value;
//           }
//         };
//
//         form.addEventListener('commerceVariationChanged', syncButton);
//
//         syncButton();
//       });
//     },
//   };
// })(Drupal, once);
