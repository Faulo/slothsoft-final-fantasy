<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Slothsoft\FinalFantasy\Nes\IndexedPng;
use Slothsoft\FinalFantasy\Nes\MapRenderer;
use Slothsoft\FinalFantasy\Nes\TileSheet;
use Slothsoft\FinalFantasy\Nes\TrueTypeFont;
use Slothsoft\FinalFantasy\XmlElements;

/** Classes released in the Final Fantasy I namespace keep working after the shared code moved. */
final class DeprecatedNamesTest extends TestCase {
    public function testMovedClassesKeepTheirReleasedNames(): void {
        $released = 'Slothsoft\\FinalFantasy\\I\\XmlElements';
        self::assertTrue(class_exists($released));
        self::assertTrue(is_a($released, XmlElements::class, true));
    }
    
    public function testReleasedMethodsDelegateToTheSharedClasses(): void {
        $tiles = str_repeat("\0", 2048);
        $tiles[0] = "\x80";
        self::assertSame(TrueTypeFont::encode($tiles, [ord('A') => 0x80], 'Test'), MenuFont::encode($tiles, [ord('A') => 0x80], 'Test'));
        $tile = str_repeat("\x81", 16);
        self::assertSame(TileSheet::toTileStrip($tile, "\x0F\0\x01\x30"), NesSpriteSheet::toTileStrip($tile, "\x0F\0\x01\x30"));
        self::assertSame(TileSheet::toTileGrid($tile, "\x0F\0\x01\x30", 1), NesSpriteSheet::toTileGrid($tile, "\x0F\0\x01\x30", 1));
        self::assertSame(IndexedPng::encode(1, 1, "\0\0", "\x0F"), NesSpriteSheet::encodePng(1, 1, "\0\0", "\x0F"));
        self::assertSame(MapRenderer::decompress("\x01\x82\x03\xFF", 4), MapGraphics::decompress("\x01\x82\x03\xFF", 4));
    }
    
    public function testSaveRepositoryStillDefaultsToFinalFantasyISaves(): void {
        $repository = new SaveRepository(temp_dir(__CLASS__));
        self::assertSame(32, strlen(SaveRepository::userId('')));
        $this->expectException(InvalidArgumentException::class);
        $repository->store(SaveRepository::userId(''), 'not a save');
    }
}
