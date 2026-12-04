<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt_supertext_v2\Unit;

use Drupal\tmgmt_supertext_v2\Api\TranslationDocument;
use PHPUnit\Framework\TestCase;

/**
 * The HTML translation file of a TMGMT job and the import of Supertext's answer.
 */
final class TranslationDocumentTest extends TestCase {

  /** TMGMT's flattened translatable data of a job with one node. */
  private const DATA = [
    '7][title][0][value' => ['#text' => 'Welcome to our bakery', '#translate' => TRUE],
    '7][body][0][value' => ['#text' => '<p>We bake <strong>fresh</strong> bread. <a href="/shop">Shop</a></p>', '#translate' => TRUE, '#format' => 'basic_html'],
    '7][body][0][summary' => ['#text' => '   ', '#translate' => TRUE, '#format' => 'basic_html'],
    '7][field_note][0][value' => ['#text' => 'Plain <text> & more', '#translate' => TRUE, '#format' => 'plain_text'],
  ];

  public function testSegmentsKnowHtml(): void {
    $segments = TranslationDocument::segments(self::DATA);
    $this->assertCount(4, $segments);
    $this->assertFalse($segments[0]->html);
    $this->assertTrue($segments[1]->html);
    $this->assertFalse($segments[3]->html, 'plain_text is sent as text');
    $this->assertTrue(TranslationDocument::hasText($segments));
    $this->assertFalse(TranslationDocument::hasText(TranslationDocument::segments(['1][a' => ['#text' => ' ']])));
  }

  public function testRoundTrip(): void {
    $reference = TranslationDocument::reference(12, 'en', 'de');
    $this->assertSame('tmgmt-job:12:en:de', $reference);
    $segments = TranslationDocument::segments(self::DATA);
    $document = TranslationDocument::build($reference, 'en', 'de-CH', $segments);
    $this->assertStringContainsString('name="supertext:reference" content="tmgmt-job:12:en:de"', $document);
    $this->assertStringContainsString('name="supertext:plugin" content="Drupal-Supertext-Translation-v2"', $document);

    // What Supertext does: translates the text inside each data-st-id element.
    $translated = str_replace(['Welcome to our bakery', 'We bake', 'bread.', 'Plain &lt;text&gt; &amp; more'], ['Willkommen in unserer Bäckerei', 'Wir backen', 'Brot.', 'Einfacher &lt;Text&gt; &amp; mehr'], $document);
    $result = TranslationDocument::import($translated, $document, $reference, $segments);
    $this->assertSame('Willkommen in unserer Bäckerei', $result['texts']['7][title][0][value']);
    $this->assertSame('<p>Wir backen <strong>fresh</strong> Brot. <a href="/shop">Shop</a></p>', $result['texts']['7][body][0][value']);
    $this->assertSame('Einfacher <Text> & mehr', $result['texts']['7][field_note][0][value']);
    $this->assertArrayNotHasKey('7][body][0][summary', $result['texts'], 'blank segments are not sent');
    $this->assertSame(0, TranslationDocument::leftOut($result['counts']));
  }

  public function testLostHeadIsRestored(): void {
    $reference = TranslationDocument::reference(3, 'en', 'fr');
    $segments = TranslationDocument::segments(self::DATA);
    $document = TranslationDocument::build($reference, 'en', 'fr-FR', $segments);
    preg_match('/<body>(.*)<\/body>/s', $document, $m);
    $withoutHead = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . str_replace('We bake', 'Nous cuisons', $m[1]) . '</body></html>';
    $result = TranslationDocument::import($withoutHead, $document, $reference, $segments);
    $this->assertStringContainsString('Nous cuisons', $result['texts']['7][body][0][value']);
  }

  public function testInjectedMarkupIsLeftOut(): void {
    $reference = TranslationDocument::reference(4, 'en', 'de');
    $segments = TranslationDocument::segments(self::DATA);
    $document = TranslationDocument::build($reference, 'en', 'de-DE', $segments);
    $evil = str_replace('<strong>fresh</strong>', '<script>alert(1)</script>', $document);
    $result = TranslationDocument::import($evil, $document, $reference, $segments);
    $this->assertArrayNotHasKey('7][body][0][value', $result['texts']);
    $this->assertSame(1, TranslationDocument::leftOut($result['counts']));
  }

  public function testOtherJobsFileIsRefused(): void {
    $segments = TranslationDocument::segments(self::DATA);
    $document = TranslationDocument::build(TranslationDocument::reference(5, 'en', 'de'), 'en', 'de-DE', $segments);
    $this->expectException(\UnexpectedValueException::class);
    TranslationDocument::import($document, $document, TranslationDocument::reference(6, 'en', 'de'), $segments);
  }

}
