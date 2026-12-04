<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt_supertext_v2\Unit;

use Drupal\tmgmt_supertext_v2\Api\Languages;
use Drupal\tmgmt_supertext_v2\Sdk\V2\SupertextException;
use PHPUnit\Framework\TestCase;

/**
 * Supertext codes for TMGMT's remote language mapping.
 */
final class LanguagesTest extends TestCase {

  public function testTargets(): void {
    $this->assertSame('de-CH', Languages::target('de-CH'));
    $this->assertSame('de-CH', Languages::target('de-ch'));
    $this->assertSame('de-DE', Languages::target('de'));
    $this->assertSame('en-US', Languages::target('en'));
    $this->assertSame('es', Languages::target('es'));
    $this->assertTrue(Languages::isTarget('fr-FR'));
    $this->assertFalse(Languages::isTarget('xx'));
  }

  public function testSourceIsTheBareLanguage(): void {
    $this->assertSame('en', Languages::source('en-US'));
    $this->assertSame('de', Languages::source('de-CH'));
    $this->assertSame('fr', Languages::source('fr'));
  }

  public function testUnknownLanguage(): void {
    $this->expectException(SupertextException::class);
    Languages::target('xx-YY');
  }

  public function testPoliteness(): void {
    $this->assertSame('more', Languages::politeness('de-DE', 'more'));
    $this->assertSame('default', Languages::politeness('en-US', 'more'), 'English has no formal form');
    $this->assertSame('default', Languages::politeness('de-DE', 'rude'));
  }

  public function testSuggestionsAndOptions(): void {
    $this->assertSame('de-DE', Languages::suggest('de'));
    $this->assertSame('pt-BR', Languages::suggest('pt-br'));
    $options = Languages::options();
    $this->assertArrayHasKey('de-CH', $options);
    $this->assertStringContainsString('(de-CH)', $options['de-CH']);
  }

}
