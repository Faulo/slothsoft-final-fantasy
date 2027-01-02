<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * PageParametersTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(PageParameters::class)]
final class PageParametersTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(PageParameters::class), 'Failed to load class ' . PageParameters::class . '.');
    }
}