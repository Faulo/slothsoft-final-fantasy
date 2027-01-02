<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AbilityEffectsTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(AbilityEffects::class)]
final class AbilityEffectsTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbilityEffects::class), 'Failed to load class ' . AbilityEffects::class . '.');
    }
}