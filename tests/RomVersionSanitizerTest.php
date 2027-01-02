<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RomVersionSanitizerTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(RomVersionSanitizer::class)]
final class RomVersionSanitizerTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(RomVersionSanitizer::class), 'Failed to load class ' . RomVersionSanitizer::class . '.');
    }
}