<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use Slothsoft\FinalFantasy\Nes\MapRenderer;

/** Static map atlas: original tile layouts, with rooms revealed and chests closed. */
final class MapGraphics {
    public static function standard(string $layout, string $tiles, string $quadrants, string $attributes, string $palettes): string {
        if (strlen($palettes) !== 48) {
            throw new InvalidArgumentException('Expected outdoor, sprite and indoor palettes.');
        }
        // Palette 0 reveals room contents. Palette 1 contains room boundaries:
        // retain the outdoor wall highlights while revealing their indoor shadows.
        // Palettes 2 and 3 retain the outdoor terrain and menu/sign colors.
        $palette = substr($palettes, 32, 6) . substr($palettes, 6, 10);
        return MapRenderer::render(MapRenderer::decompress($layout, 4096), 64, $tiles, $quadrants, $attributes, $palette);
    }
    
    /** @deprecated 2.3.0 Use \Slothsoft\FinalFantasy\Nes\MapRenderer::decompress(). */
    public static function decompress(string $data, int $size): string {
        return MapRenderer::decompress($data, $size);
    }
    
    /** @deprecated 2.3.0 Use \Slothsoft\FinalFantasy\Nes\MapRenderer::world(). */
    public static function world(string $layout, string $tiles, string $quadrants, string $attributes, string $palette): string {
        return MapRenderer::world($layout, $tiles, $quadrants, $attributes, $palette);
    }
    
    /** @deprecated 2.3.0 Use \Slothsoft\FinalFantasy\Nes\MapRenderer::worldLayout(). */
    public static function worldLayout(string $layout): string {
        return MapRenderer::worldLayout($layout);
    }
    
    /** @deprecated 2.3.0 Use \Slothsoft\FinalFantasy\Nes\MapRenderer::render(). */
    public static function render(string $map, int $width, string $tiles, string $quadrants, string $attributes, string $palette): string {
        return MapRenderer::render($map, $width, $tiles, $quadrants, $attributes, $palette);
    }
}
