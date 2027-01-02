<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EquipmentCatalogTest
 *
 * @see EquipmentCatalog
 *
 * @internal
 *
 * @todo auto-generated
 */
final class EquipmentCatalogTest extends TestCase {
    
    #[Test]
    public function testInterfaceExists(): void {
        $this->assertTrue(interface_exists(EquipmentCatalog::class), 'Failed to load interface ' . EquipmentCatalog::class . '.');
    }
}