<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * PageDataBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(PageDataBuilder::class)]
final class PageDataBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(PageDataBuilder::class), 'Failed to load class ' . PageDataBuilder::class . '.');
    }
}