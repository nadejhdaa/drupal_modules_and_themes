<?php

namespace Drupal\vd_price_import\Form;

use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Drupal\Core\Url;
use Drupal\vd_price_import\Service\CsvParser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\commerce_price\Price;

final class PriceImportForm extends FormBase implements ContainerInjectionInterface {

  /**
   * CSV parser.
   *
   * @var \Drupal\commerce_product_csv_importer\Service\CsvParser
   */
  protected CsvParser $csvParser;

  /**
   * Constructor.
   */
  public function __construct(CsvParser $csv_parser) {
    $this->csvParser = $csv_parser;
  }

  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('vd_price_import.csv_parser')
    );
  }

  public function getFormId(): string {
    return 'price_import_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['help'] = [
      '#markup' => '<p>' . $this->t('Файл CSV, разделитель «;», колонки: <code>code;title;price;category</code>. Кодировка UTF-8.') . '</p>',
    ];

    $form['csv_file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('CSV-файл'),
      '#upload_location' => 'temporary://commerce-product-import/',
      '#upload_validators' => [
        'FileExtension' => [
          'extensions' => 'csv',
        ],
      ],
      '#required' => TRUE,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Импортировать'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $fids = $form_state->getValue('csv_file');
    $file = File::load($fids[0]);
    
    try {
      $rows = $this->csvParser->parse(
        $file->getFileUri()
      );

      $file->delete();

      if (empty($rows)) {
        throw new \RuntimeException('CSV не содержит данных для импорта.');
      }
      
      // Split rows into chunks of 50.
      // $rows = array_slice($rows, 0, 20);
      $chunks = array_chunk($rows, 50);

      $operations = [];

      foreach ($chunks as $chunk) {
        $operations[] = [
          [static::class, 'processBatch'],
          [$chunk],
        ];
      }

      $batch = [
        'title' => $this->t('Импорт услуг'),
        'init_message' => $this->t('Подготовка импорта...'),
        'progress_message' => $this->t(
          'Обработано @current из @total.'
        ),
        'error_message' => $this->t('Ошибка импорта.'),
        'operations' => $operations,
        'finished' => [static::class, 'batchFinished'],
      ];

      batch_set($batch);
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($e->getMessage());
    }
  }

  /**
   * Process batch of rows.
   *
   * @param array $rows
   *   Rows to process.
   * @param array $context
   *   Batch context.
   */
  public static function processBatch(array $rows, array &$context): void {
    $product_storage = \Drupal::entityTypeManager()
      ->getStorage('commerce_product');

    $variation_storage = \Drupal::entityTypeManager()
      ->getStorage('commerce_product_variation');

    $term_storage = \Drupal::entityTypeManager()
      ->getStorage('taxonomy_term');

    // Current category persists between batch operations.
    $current_tid = $context['sandbox']['current_tid'] ?? NULL;

    $context['results']['created'] = $context['results']['created'] ?? 0;
    $context['results']['updated'] = $context['results']['updated'] ?? 0;
    $context['results']['categories'] = $context['results']['categories'] ?? 0;
    $context['results']['skipped'] = $context['results']['skipped'] ?? 0;
    $context['results']['errors'] = $context['results']['errors'] ?? [];

    foreach ($rows as $row) {
      // Based on the attached file:
      // Column 0: empty.
      // Column 1: product/category name.
      // Column 2: price.
      $title = trim($row[1] ?? '');
      $price = trim($row[2] ?? '');

      if ($title === '') {
        $context['results']['skipped']++;
        continue;
      }

      // Check whether this row represents a taxonomy category.
      $term_ids = $term_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('vid', 'services')
        ->condition('field_file_name', $title)
        ->range(0, 1)
        ->execute();

      if ($term_ids) {
        $current_tid = (int) reset($term_ids);

        $context['results']['categories']++;

        continue;
      }

      // A product cannot be created without a category.
      if (!$current_tid) {
        $context['results']['skipped']++;
        continue;
      }

      try {
        $term = Term::load($current_tid);

        if (!$term) {
          throw new \RuntimeException('Категория не найдена.');
        }

        $field_not_performed = FALSE;
        $status = 1;
        $body = '';

        if (stripos($title, '(не проводим пока)') !== FALSE) {
          $field_not_performed = TRUE;
          $title = str_ireplace('(не проводим пока)', '', $title);
          $status = 0;
        }
        else {
          if (preg_match('/\(([^)]*)\)/u', $title, $matches)) {
            if (!empty($matches[1])) {
              $body = $matches[1]; 

              $title = str_ireplace($matches[0], '', $title);
            }
          }
        }

        $title = trim($title);
        $field_type = self::getProductFieldType($term);

        // Find existing product by title and category.
        $existing_products = $product_storage->getQuery()
          ->accessCheck(FALSE)
          ->condition('type', 'service')
          ->condition('field_title_file', $title)
          ->condition('field_section.target_id', $current_tid)
          ->range(0, 1)
          ->execute();

        // If a product with the same title and category already exists, skip creation.
        if ($existing_products) {
          $product = $product_storage->load(reset($existing_products));
          $body = !empty($body) ? [
            'value' => mb_ucfirst($body),
            'format' => 'basic_html',
          ] : NULL;
 
          $product->set('body', $body);
          $product->set('field_title_file', $title);
          $product->set('field_show_on_site', 0);
          $product->save();

          // Find the default variation.
          $variations = $product->getVariations();

          if (!empty($variations)) {
            $variation = reset($variations);

            // Update price if a numeric value is present.
            $normalized_price = self::normalizePrice($price);

            if ($normalized_price !== NULL) {
              $variation->set('price', new Price(
                $normalized_price,
                'RUB'
              ));
            }

            // Update status and field_not_performed.
            $variation->set('status', $status);
            $variation->set('field_not_performed', $field_not_performed);

            $variation->save();
          }

          $context['results']['updated']++;
        }
        else {
          // Create product.
          $product = $product_storage->create([
            'type' => 'service',
            'title' => $title,
            'field_title_file' => $title,
            'field_section' => [
              'target_id' => $current_tid,
            ],
            'field_type' => [
              'value' => $field_type,
            ],
            'status' => $status,
            'body' => !empty($body) ? [
              'value' => mb_ucfirst($body),
              'format' => 'basic_html',
            ] : NULL,
          ]);

          // Create variation.
          $variation_values = [
            'type' => 'service',
            'title' => $title,
            'field_not_performed' => $field_not_performed,
            'status' => $status,
          ];

          // Set price only when a numeric value is present.
          $normalized_price = self::normalizePrice($price);

          if ($normalized_price !== NULL) {
            $variation_values['price'] = new Price(
              $normalized_price,
              'RUB'
            );
          }

          $variation = $variation_storage->create($variation_values);

          $product->addVariation($variation);
          $product->save();

          $context['results']['created']++;
        }

        
      }
      catch (\Throwable $e) {
        $context['results']['errors'][] = [
          'title' => $title,
          'message' => $e->getMessage(),
        ];
      }
    }

    $context['sandbox']['current_tid'] = $current_tid;

    $context['message'] = t(
      'Обработана порция из @count строк. Создано товаров: @created. Обновлено товаров: @updated.',
      [
        '@count' => count($rows),
        '@created' => $context['results']['created'],
        '@updated' => $context['results']['updated'],
      ]
    );
  }

  /**
   * Determine product field_type by taxonomy category.
   *
   * Analysis includes all descendants of "Анализы".
   */
  protected static function getProductFieldType(Term $term): string {
    $analysis_tid = self::getTermIdByName('Анализы');

    $checkup_tid = self::getTermIdByName('CHECK-UP программы');

    // CHECK-UP programs.
    if ($checkup_tid && (int) $term->id() === $checkup_tid) {
      return 'programm';
    }

    // Analysis category and its descendants.
    if ($analysis_tid && self::isTermDescendantOf($term, $analysis_tid)) {
      return 'analysis';
    }

    return 'appointment';
  }

  /**
   * Get taxonomy term ID by name.
   */
  protected static function getTermIdByName(string $name): ?int {
    $ids = \Drupal::entityTypeManager()
      ->getStorage('taxonomy_term')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', 'services')
      ->condition('name', $name)
      ->range(0, 1)
      ->execute();

    return $ids ? (int) reset($ids) : NULL;
  }

  /**
   * Check whether a term is a descendant of another term.
   */
  protected static function isTermDescendantOf(Term $term, int $parent_tid): bool {
    if ((int) $term->id() === $parent_tid) {
      return TRUE;
    }

    $visited = [];

    while ($term) {
      $parents = $term->get('parent')->getValue();

      if (empty($parents)) {
        return FALSE;
      }

      $parent_id = (int) $parents[0]['target_id'];

      if ($parent_id === $parent_tid) {
        return TRUE;
      }

      if (isset($visited[$parent_id]) || $parent_id === 0) {
        return FALSE;
      }

      $visited[$parent_id] = TRUE;

      $term = Term::load($parent_id);
    }

    return FALSE;
  }

  /**
   * Normalize price.
   */
  protected static function normalizePrice(string $price): ?string {
    $price = str_replace(
      ["\xc2\xa0", ' '],
      '',
      $price
    );

    $price = str_replace(',', '.', $price);

    if ($price === '' || !is_numeric($price)) {
      return 0;
    }

    return number_format((float) $price, 2, '.', '');
  }

  /**
   * Batch finished callback.
   */
  public static function batchFinished(
    bool $success,
    array $results,
    array $operations
  ): void {
    if (!$success) {
      \Drupal::messenger()->addError(t('Импорт завершился с ошибкой.'));
      return;
    }

    \Drupal::messenger()->addStatus(t(
      'Импорт завершён. Создано товаров: @created. Категорий обнаружено: @categories. Пропущено строк: @skipped.',
      [
        '@created' => $results['created'] ?? 0,
        '@categories' => $results['categories'] ?? 0,
        '@skipped' => $results['skipped'] ?? 0,
      ]
    ));

    if (!empty($results['errors'])) {
      \Drupal::messenger()->addWarning(t(
        'При импорте возникло ошибок: @count. Подробности доступны в журнале.',
        ['@count' => count($results['errors'])]
      ));

      foreach ($results['errors'] as $error) {
        \Drupal::logger('vd_price_import')->error(
          'Ошибка импорта товара "@title": @message',
          [
            '@title' => $error['title'],
            '@message' => $error['message'],
          ]
        );
      }
    }
  }

}
