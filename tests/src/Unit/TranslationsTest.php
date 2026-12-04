<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt_supertext_v2\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The German, French and Italian interface translations: every string of the code, the same
 * placeholders and the same links in every language.
 */
final class TranslationsTest extends TestCase {

  private const LANGUAGES = ['de', 'fr', 'it'];

  /**
   * @return array<string, string|list<string>> msgid → msgstr (plural: the forms)
   */
  private static function read(string $langcode): array {
    $content = (string) file_get_contents(dirname(__DIR__, 3) . '/translations/' . $langcode . '.po');
    $entries = [];
    foreach (preg_split('/\n\s*\n/', $content) as $block) {
      if (!preg_match('/^msgid "((?:[^"\\\\]|\\\\.)*)"/m', $block, $id) || $id[1] === '') {
        continue;
      }
      if (preg_match('/^msgid_plural "((?:[^"\\\\]|\\\\.)*)"/m', $block, $plural)) {
        preg_match_all('/^msgstr\[\d\] "((?:[^"\\\\]|\\\\.)*)"/m', $block, $forms);
        $entries[stripcslashes($id[1]) . "\0" . stripcslashes($plural[1])] = array_map('stripcslashes', $forms[1]);
        continue;
      }
      preg_match('/^msgstr "((?:[^"\\\\]|\\\\.)*)"/m', $block, $str);
      $entries[stripcslashes($id[1])] = stripcslashes($str[1] ?? '');
    }
    return $entries;
  }

  /** @return list<string> */
  private static function codeStrings(): array {
    $root = dirname(__DIR__, 3);
    $files = array_merge(glob($root . '/src/*.php'), glob($root . '/src/{Api,Controller,Form,Plugin/tmgmt/Translator,Service}/*.php', GLOB_BRACE), [$root . '/tmgmt_supertext_v2.module']);
    $strings = [];
    foreach ($files as $file) {
      $code = (string) file_get_contents($file);
      preg_match_all("/(?:\\bt|->t|TranslatableMarkup|addMessage|->rejected)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $code, $m);
      foreach ($m[1] as $s) {
        $strings[] = str_replace("\\'", "'", $s);
      }
    }
    return array_values(array_unique($strings));
  }

  public function testEveryCodeStringIsTranslated(): void {
    foreach (self::LANGUAGES as $langcode) {
      $entries = self::read($langcode);
      foreach (self::codeStrings() as $string) {
        $this->assertArrayHasKey($string, $entries, $langcode . ': ' . $string);
        $this->assertNotSame('', $entries[$string], $langcode . ': empty translation of ' . $string);
      }
    }
  }

  public function testSameStringsPlaceholdersAndLinks(): void {
    $reference = array_keys(self::read('de'));
    foreach (self::LANGUAGES as $langcode) {
      $entries = self::read($langcode);
      $this->assertSame($reference, array_keys($entries), $langcode . ' has other strings than de');
      foreach ($entries as $id => $translation) {
        $source = explode("\0", $id);
        foreach (array_values((array) $translation) as $i => $text) {
          // Plural: the first form goes with the singular, the others with the plural.
          $this->assertSame(self::placeholders($source[min($i, count($source) - 1)]), self::placeholders($text), $langcode . ': placeholders of ' . $id);
          $this->assertSame(self::links($source[0]), self::links($text), $langcode . ': links of ' . $id);
        }
      }
    }
  }

  /** @return list<string> */
  private static function placeholders(string $text): array {
    preg_match_all('/[@:%][a-z_]+/', $text, $m);
    $out = array_unique($m[0]);
    sort($out);
    return $out;
  }

  /** @return list<string> */
  private static function links(string $text): array {
    preg_match_all('#https?://[^\s"<)]+|href=["\']?[^"\'\s>]+|target="_blank"|rel="noopener"#', $text, $m);
    $out = $m[0];
    sort($out);
    return $out;
  }

}
