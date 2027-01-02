<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * NesArchiveExtractorTest
 *
 * @internal
 *
 * @todo auto-generated
 */
#[CoversClass(NesArchiveExtractor::class)]
final class NesArchiveExtractorTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(NesArchiveExtractor::class), 'Failed to load class ' . NesArchiveExtractor::class . '.');
    }
}