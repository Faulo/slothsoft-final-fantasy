<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\Nes\TrueTypeFont;

/** Builds the Final Fantasy I menu font from the ROM's menu tiles. */
final class MenuFont {
    public static function toTrueType(string $tiles, ?string $version = null): string {
        return TrueTypeFont::encode($tiles, TextCodec::getFontCharacterMap(), Configuration::getFontFamily('i', $version));
    }
    
    /**
     * @param array<int, int> $characterMap
     * @param list<int> $colorTiles
     * @deprecated 2.3.0 Use \Slothsoft\FinalFantasy\Nes\TrueTypeFont::encode().
     */
    public static function encode(string $tiles, array $characterMap, string $family, int $firstTile = 0x80, bool $includeSecondaryInk = false, array $colorTiles = []): string {
        return TrueTypeFont::encode($tiles, $characterMap, $family, $firstTile, $includeSecondaryInk, $colorTiles);
    }
}
