<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * CatalogTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(Catalog::class)]
final class CatalogTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(Catalog::class), 'Failed to load class ' . Catalog::class . '.');
    }
}