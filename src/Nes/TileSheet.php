<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use InvalidArgumentException;

/**
 * NES 8x8 two-bitplane tiles rendered as indexed PNG grids.
 *
 * @internal
 */
final class TileSheet {
    public static function toTileStrip(string $tiles, string $palette, int $transparent = 2): string {
        return self::toTileGrid($tiles, $palette, intdiv(strlen($tiles), 16), $transparent);
    }
    
    /** Row-major tiles. Palette assignments optionally select a four-color palette for each tile. */
    public static function toTileGrid(string $tiles, string $palette, int $columns, ?int $transparent = 0, ?string $tilePalettes = null): string {
        $paletteColors = strlen($palette);
        if ($tiles === '' || strlen($tiles) % 16 !== 0 || strlen($tiles) > 4096
            || $paletteColors < 4 || $paletteColors > 256 || $paletteColors % 4 !== 0
            || ($tilePalettes === null && $paletteColors !== 4) || ($transparent !== null && ($transparent < 0 || $transparent > 3))) {
            throw new InvalidArgumentException('Expected complete NES tiles, four-color palettes and a transparency index from 0 to 3.');
        }
        $count = intdiv(strlen($tiles), 16);
        if ($columns < 1 || $columns > $count || $count % $columns !== 0) {
            throw new InvalidArgumentException('Expected a whole number of tile rows.');
        }
        $tilePalettes ??= str_repeat("\0", $count);
        if (strlen($tilePalettes) !== $count) {
            throw new InvalidArgumentException('Expected one palette assignment per tile.');
        }
        $paletteIndices = [];
        for ($base = 0; $base < $paletteColors; $base += 4) {
            $indices = pack('C4', $base, $base + 1, $base + 2, $base + 3);
            if ($transparent !== null) {
                $indices[$transparent] = chr($transparent);
            }
            $paletteIndices[] = $indices;
        }
        $tileIndices = [];
        foreach (str_split($tilePalettes) as $assignment) {
            $tileIndices[] = $paletteIndices[ord($assignment)]
                ?? throw new InvalidArgumentException('A tile references a missing palette.');
        }
        $height = intdiv($count, $columns) * 8;
        $scanlines = '';
        for ($y = 0; $y < $height; $y++) {
            $scanlines .= "\0";
            for ($column = 0; $column < $columns; $column++) {
                $tile = intdiv($y, 8) * $columns + $column;
                $indices = $tileIndices[$tile];
                for ($x = 0; $x < 8; $x++) {
                    $scanlines .= $indices[ord(self::pixel($tiles, $tile * 16 + $y % 8, $x))];
                }
            }
        }
        return IndexedPng::encode($columns * 8, $height, $scanlines, $palette, $transparent);
    }
    
    /** Palette index (0–3) of pixel $x in the tile row at $offset, as a byte. */
    public static function pixel(string $tiles, int $offset, int $x): string {
        $shift = 7 - $x;
        return chr(((ord($tiles[$offset]) >> $shift) & 1)
            | (((ord($tiles[$offset + 8]) >> $shift) & 1) << 1));
    }
    
}
