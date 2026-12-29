<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\Nes\TrueTypeFont;

/**
 * Builds the Final Fantasy I menu font from the ROM's menu tiles.
 *
 * @internal
 */
final class MenuFont {
    public static function toTrueType(string $tiles, ?string $version = null): string {
        return TrueTypeFont::encode($tiles, TextCodec::getFontCharacterMap(), Configuration::getFontFamily('i', $version));
    }
}
