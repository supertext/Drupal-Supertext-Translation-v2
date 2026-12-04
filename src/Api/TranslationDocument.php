<?php

declare(strict_types=1);

namespace Drupal\tmgmt_supertext_v2\Api;

use Drupal\tmgmt_supertext_v2\Sdk\Files\FileJob;
use Drupal\tmgmt_supertext_v2\Sdk\Files\FileSegment;
use Drupal\tmgmt_supertext_v2\Sdk\Files\ImportedSegment;
use Drupal\tmgmt_supertext_v2\Sdk\Files\TranslationFiles;

/**
 * The HTML translation file sent to Supertext for every service (AI, Verification, Optimisation) of a TMGMT job and
 * the import of the file Supertext returns. Built on the SDK's TranslationFiles. No Drupal dependencies.
 *
 * Every text is one `<div data-st-id>`, so a whole rich-text field is translated in context. The file's
 * head carries the plugin, a reference and one checksum per segment; the import only accepts
 * translations for the segments of the content as it is now, and only the markup of the source.
 */
final class TranslationDocument {

  /** The plugin name in the file's head and in the version reports (the GitHub repository's name). */
  public const PLUGIN = 'Drupal-Supertext-Translation-v2';

  /** Reference of a TMGMT job's file: `tmgmt-job:<job id>:<source langcode>:<target langcode>`. */
  public static function reference(int|string $jobId, string $source, string $target): string {
    return 'tmgmt-job:' . $jobId . ':' . $source . ':' . $target;
  }

  /**
   * The segments of a TMGMT job: one per translatable data item (TMGMT's flattened key, e.g.
   * `12][body][0][value`). HTML when the item has a text format other than plain_text.
   *
   * @param array<string, array<string, mixed>> $items TMGMT's filterTranslatable() of the job's data
   *
   * @return list<FileSegment>
   */
  public static function segments(array $items): array {
    $out = [];
    foreach ($items as $key => $item) {
      $text = $item['#text'] ?? NULL;
      if (!is_string($text) && !is_numeric($text)) {
        continue;
      }
      $format = $item['#format'] ?? NULL;
      $html = is_string($format) && $format !== '' && $format !== 'plain_text';
      $out[] = new FileSegment((string) $key, (string) $text, $html);
    }
    return $out;
  }

  /** The HTML document for one job. Throws the SDK's TranslationFileError when every segment is blank. */
  public static function build(string $reference, string $sourceCode, string $targetCode, array $segments): string {
    return TranslationFiles::exportHtml(new FileJob(self::PLUGIN, $reference, $sourceCode, $targetCode, array_values($segments)));
  }

  /**
   * Whether at least one segment has text (a file can be built).
   *
   * @param list<FileSegment> $segments
   */
  public static function hasText(array $segments): bool {
    foreach ($segments as $segment) {
      if ($segment instanceof FileSegment && preg_match('/^[ \t\r\n\f]*\z/', $segment->text) !== 1) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Puts the translated body into the head of the uploaded file when Supertext returned the file
   * without its `supertext:` metadata. Leaves a file with metadata as it is.
   */
  public static function restoreHead(string $original, string $translated): string {
    if (str_contains($translated, 'name="supertext:reference"') || !preg_match('/<body\b[^>]*>(.*)<\/body>/is', $translated, $body)) {
      return $translated;
    }
    $start = stripos($original, '<body');
    $end = strripos($original, '</body>');
    if ($start === FALSE || $end === FALSE) {
      return $translated;
    }
    $open = strpos($original, '>', $start);
    if ($open === FALSE || $open > $end) {
      return $translated;
    }
    return substr($original, 0, $open + 1) . $body[1] . substr($original, $end);
  }

  /**
   * Reads a returned file and matches it to the current segments of one entity.
   *
   * @param string $content the file Supertext returned
   * @param string $original the file that was uploaded (to restore a lost head)
   * @param string $reference the reference the file must carry
   * @param list<FileSegment> $current the job's segments now
   *
   * @return array{texts: array<string, string>, counts: array<string, int>}
   *   texts by segment key (`ok` and `source_changed`: the delivered translation is written even if the
   *   source changed since), counts by import status
   *
   * @throws \Drupal\tmgmt_supertext_v2\Sdk\Files\TranslationFileError
   * @throws \UnexpectedValueException wrong_reference
   */
  public static function import(string $content, string $original, string $reference, array $current): array {
    $files = TranslationFiles::read(self::restoreHead($original, $content));
    $file = $files[0];
    if ($file->reference !== $reference || $file->plugin !== self::PLUGIN) {
      throw new \UnexpectedValueException('wrong_reference');
    }
    $texts = [];
    $counts = [];
    foreach (TranslationFiles::importTranslations($file, array_values($current)) as $imported) {
      $counts[$imported->status] = ($counts[$imported->status] ?? 0) + 1;
      if (($imported->status === ImportedSegment::OK || $imported->status === ImportedSegment::SOURCE_CHANGED) && $imported->text !== NULL) {
        $texts[$imported->key] = $imported->text;
      }
    }
    return ['texts' => $texts, 'counts' => $counts];
  }

  /** How many texts an import left out (untranslated, invalid markup, missing). */
  public static function leftOut(array $counts): int {
    return ($counts[ImportedSegment::UNTRANSLATED] ?? 0) + ($counts[ImportedSegment::INVALID_MARKUP] ?? 0) + ($counts[ImportedSegment::MISSING] ?? 0);
  }

}
