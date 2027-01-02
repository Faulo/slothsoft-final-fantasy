<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * VersionParametersTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(VersionParameters::class)]
final class VersionParametersTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(VersionParameters::class), 'Failed to load class ' . VersionParameters::class . '.');
    }
}