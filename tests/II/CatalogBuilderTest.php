<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * CatalogBuilderTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(CatalogBuilder::class)]
final class CatalogBuilderTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(CatalogBuilder::class), 'Failed to load class ' . CatalogBuilder::class . '.');
    }
}