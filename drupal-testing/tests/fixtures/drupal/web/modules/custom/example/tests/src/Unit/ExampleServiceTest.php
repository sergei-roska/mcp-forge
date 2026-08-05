<?php

namespace Drupal\Tests\example\Unit;

use Drupal\example\ExampleService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Drupal\example\ExampleService
 * @group example
 */
class ExampleServiceTest extends TestCase {
    public function testAnswer(): void {
        self::assertSame(42, (new ExampleService())->answer());
    }
}
