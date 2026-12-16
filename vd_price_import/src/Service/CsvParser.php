<?php

namespace Drupal\vd_price_import\Service;

/**
 * Parses CSV files.
 */
class CsvParser {

  /**
   * Parse CSV file.
   *
   * @param string $filepath
   *   Absolute path to CSV file.
   *
   * @return array
   *   Parsed CSV rows.
   *
   * @throws \RuntimeException
   *   When CSV file is invalid.
   */
  public function parse(string $filepath): array {
    if (!is_readable($filepath)) {
      throw new \RuntimeException('Файл недоступен для чтения.');
    }

    $content = file_get_contents($filepath);

    if ($content === FALSE || trim($content) === '') {
      throw new \RuntimeException('Файл пустой.');
    }

    // Remove BOM.
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

    // Convert encoding.
    if (!mb_check_encoding($content, 'UTF-8')) {
      $content = mb_convert_encoding(
        $content,
        'UTF-8',
        'Windows-1251'
      );
    }

    $delimiter = $this->detectDelimiter($content);

    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $content);
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== FALSE) {
      $row = array_map(
        static fn($value) => trim((string) $value),
        $row
      );

      // Skip empty rows.
      if (count(array_filter($row, static fn($value) => $value !== '')) === 0) {
        continue;
      }

      $rows[] = $row;
    }

    fclose($stream);

    return $rows;
  }

  /**
   * Detect delimiter.
   */
  protected function detectDelimiter(string $content): string {
    $firstLine = strtok($content, "\n");

    $delimiters = [
      ';',
      "\t",
      ',',
      '|',
    ];

    $counts = [];

    foreach ($delimiters as $delimiter) {
      $counts[$delimiter] = substr_count($firstLine, $delimiter);
    }

    arsort($counts);

    $delimiter = array_key_first($counts);

    if ($counts[$delimiter] === 0) {
      throw new \RuntimeException('Не удалось определить разделитель CSV.');
    }

    return $delimiter;
  }

}