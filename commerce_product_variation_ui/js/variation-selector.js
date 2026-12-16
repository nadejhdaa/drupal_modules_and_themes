//
// (function (Drupal, once, drupalSettings) {
//   'use strict';
//
//   Drupal.behaviors.commerceProductVariationUi = {
//     attach(context) {
//       once(
//         'commerce-product-variation-ui',
//         '.product-variation-selector',
//         context
//       ).forEach((selector) => {
//         const variationInput = selector.querySelector(
//           '.js-selected-variation-id'
//         );
//
//         const settings =
//           drupalSettings.commerceProductVariationUi || {};
//
//         // Берём комбинации именно текущего товара.
//         const productId = selector.dataset.productId;
//         const combinations = (settings.combinations || []).filter(
//           (item) => String(item.product_id ?? productId) === String(productId)
//         );
//
//         const diameterRadios = selector.querySelectorAll(
//           '.js-variation-diametr input[type="radio"]'
//         );
//
//         const doughRadios = selector.querySelectorAll(
//           '.js-variation-dough input[type="radio"]'
//         );
//
//         const updateSelection = () => {
//           console.log('updateSelection')
//           const selectedDiameter = selector.querySelector(
//             '.js-variation-diametr input[type="radio"]:checked'
//           )?.value || '';
//
//           const selectedDough = selector.querySelector(
//             '.js-variation-dough input[type="radio"]:checked'
//           )?.value || '';
//
//           const combination = combinations.find((item) =>
//             String(item.diametr_id) === String(selectedDiameter) &&
//             String(item.dough_id) === String(selectedDough)
//           );
//
//           const defaultVariationId =
//             selector.dataset.defaultVariationId || '';
//
//           const variationId = combination
//             ? String(combination.variation_id)
//             : '';
//
//           // if (variationInput) {
//           //   variationInput.value = variationId;
//           // }
//
//           // Корзина может находиться в другом регионе страницы.
//           document.querySelectorAll(
//             '.product-variation-cart-form[data-product-id="' +
//               productId + '"]'
//           ).forEach((form) => {
//             const input = form.querySelector(
//               'input[name="variation_id"]'
//             );
//
//             const button = form.querySelector(
//               '[data-commerce-add-to-cart]'
//             );
//
//             if (input) {
//               input.value = variationId;
//               input.dispatchEvent(new Event('change', {
//                 bubbles: true,
//               }));
//             }
//
//             if (button) {
//               button.disabled = !variationId;
//             }
//           });
//
//           selector.dispatchEvent(new CustomEvent(
//             'commerceVariationChanged',
//             {
//               bubbles: true,
//               detail: {
//                 variationId,
//                 combination: combination || null,
//               },
//             }
//           ));
//
//           console.log('Selected variation:', variationId);
//         };
//
//         diameterRadios.forEach((radio) => {
//           radio.addEventListener('change', updateSelection);
//         });
//
//         doughRadios.forEach((radio) => {
//           radio.addEventListener('change', updateSelection);
//         });
//
//
//
//         updateSelection();
//       });
//     },
//   };
// })(Drupal, once, drupalSettings);
