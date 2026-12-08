<?php

declare(strict_types=1);

namespace Drupal\Tests\tmgmt_supertext_v2\Unit;

use Drupal\tmgmt_supertext_v2\Service\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Which server variable holds the key for which Supertext API.
 */
final class EnvironmentKeyTest extends TestCase {

  private const NAMES = ['SUPERTEXT_API_KEY_V2', 'SUPERTEXT_API_KEY', 'SUPERTEXT_API_KEY_V2_STAGING', 'SUPERTEXT_API_KEY_V2_TESTING'];

  protected function tearDown(): void {
    foreach (self::NAMES as $name) {
      putenv($name);
    }
  }

  public function testLiveUsesTheV2NameFirst(): void {
    putenv('SUPERTEXT_API_KEY=st_live_old');
    $this->assertSame(['SUPERTEXT_API_KEY', 'st_live_old'], Settings::environmentKey('live'));
    putenv('SUPERTEXT_API_KEY_V2=Bearer st_live_new');
    $this->assertSame(['SUPERTEXT_API_KEY_V2', 'st_live_new'], Settings::environmentKey('live'));
  }

  public function testStagingUsesOnlyTheStagingKey(): void {
    putenv('SUPERTEXT_API_KEY_V2=st_live_new');
    $this->assertSame([NULL, ''], Settings::environmentKey('staging'), 'a live key does not work on staging');
    putenv('SUPERTEXT_API_KEY_V2_STAGING=st_live_staging');
    $this->assertSame(['SUPERTEXT_API_KEY_V2_STAGING', 'st_live_staging'], Settings::environmentKey('staging'));
    $this->assertSame(['SUPERTEXT_API_KEY_V2', 'st_live_new'], Settings::environmentKey('live'));
  }

  public function testTestingAndUnknown(): void {
    putenv('SUPERTEXT_API_KEY_V2_TESTING=st_live_testing');
    $this->assertSame(['SUPERTEXT_API_KEY_V2_TESTING', 'st_live_testing'], Settings::environmentKey('testing'));
    putenv('SUPERTEXT_API_KEY_V2=st_live_new');
    $this->assertSame(['SUPERTEXT_API_KEY_V2', 'st_live_new'], Settings::environmentKey('other'));
  }

}
