<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use Slothsoft\FinalFantasy\Nes\IndexedPng;
use Slothsoft\FinalFantasy\Nes\TileSheet;

/**
 * Final Fantasy I class sprite sheets: eight 16x24 poses per class.
 *
 * @internal
 */
final class NesSpriteSheet {
    public const WIDTH = 128;
    public const HEIGHT = 24;
    
    public static function toPng(string $tiles, string $palette, string $poses): string {
        if (strlen($tiles) !== 512 || strlen($palette) !== 4 || strlen($poses) !== 32) {
            throw new InvalidArgumentException('Expected 32 NES tiles, four palette entries and eight pose records.');
        }
        $scanlines = '';
        for ($y = 0; $y < self::HEIGHT; $y++) {
            $scanlines .= "\0"; // PNG filter: none.
            for ($pose = 0; $pose < 8; $pose++) {
                $leftTile = ord($poses[$pose * 4 + intdiv($y, 8)]);
                if ($leftTile > 30) {
                    throw new InvalidArgumentException('A pose references a tile outside the class graphics.');
                }
                for ($x = 0; $x < 16; $x++) {
                    $offset = ($leftTile + intdiv($x, 8)) * 16 + $y % 8;
                    $scanlines .= TileSheet::pixel($tiles, $offset, $x % 8);
                }
            }
        }
        return IndexedPng::encode(self::WIDTH, self::HEIGHT, $scanlines, $palette, 0);
    }
}
