<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * QuestItemsTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(QuestItems::class)]
final class QuestItemsTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(QuestItems::class), 'Failed to load class ' . QuestItems::class . '.');
    }
}