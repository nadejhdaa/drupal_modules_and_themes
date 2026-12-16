<?php

declare(strict_types=1);

namespace Drupal\onigiri_utility;

use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\pathauto\AliasCleanerInterface;

/**
 * @todo Add class description.
 */
final class StringGenerator {

  /**
   * Constructs a StringGenerator object.
   */
  public function __construct(
    private readonly LanguageManagerInterface $languageManager,
    private readonly AliasCleanerInterface $pathautoAliasCleaner,
  ) {}

  /**
   * @todo Add method description.
   */
  public function getUrlString($string) {
    $language = $this->languageManager->getCurrentLanguage();
    return $this->pathautoAliasCleaner->cleanString($string, ['language' => $language]);
  }

  public function decodeUrlString($string) {

  }
}
