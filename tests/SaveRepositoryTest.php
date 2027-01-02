<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * SaveRepositoryTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(SaveRepository::class)]
final class SaveRepositoryTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(SaveRepository::class), 'Failed to load class ' . SaveRepository::class . '.');
    }
}