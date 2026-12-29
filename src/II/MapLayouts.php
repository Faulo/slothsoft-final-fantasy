<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Closure;

/**
 * Decodes the field maps and their triggers using the scan order at 00/9D97.
 *
 * @internal
 */
final class MapLayouts {
    /** @param Closure(string): string $read */
    public function __construct(private readonly Closure $read) {
    }
    
    /**
     * @return array{tiles: string, triggers: list<array{id: int, tile: int, x: int, y: int}>}
     */
    public function field(int $map): array {
        $layoutId = ord(($this->read)('map-layout-ids')[$map]);
        $bank = ($this->read)('map-layout-bank-' . (4 + ($layoutId >> 7)));
        $layout = self::decompress($bank, $layoutId & 127);
        $metatiles = ($this->read)('map-metatiles');
        $record = $this->properties($map);
        $base = ($this->tileset($map) & 1) * 256;
        $trigger = 7;
        $triggers = [];
        $next = [0x39 => 0x40, 0x3A => 0x50, 0x3B => 0x58, 0x3C => 0x60, 0x3D => 0x68, 0x3E => 0x70, 0x3F => 0x78];
        $tiles = '';
        for ($y = 0; $y < 32; $y++) {
            for ($x = 0; $x < 32; $x++) {
                $index = intdiv($y, 2) * 16 + intdiv($x, 2);
                $tile = ord($layout[$index] ?? "\0");
                $quadrant = ($y % 2) * 2 + ($x % 2);
                $subtile = ord($metatiles[($tile < 64 ? $base : 512) + $quadrant * 64 + ($tile & 63)]);
                if (isset($next[$subtile], $record[$trigger], $layout[$index])) {
                    $subtile = $next[$subtile]++;
                    $triggers[] = ['id' => ord($record[$trigger++]), 'tile' => $subtile, 'x' => $x, 'y' => $y];
                }
                $tiles .= chr($subtile);
            }
        }
        return ['tiles' => $tiles, 'triggers' => $triggers];
    }
    
    public function properties(int $map): string {
        return substr(($this->read)('map-properties'), $map * 16, 16);
    }
    
    public function tileset(int $map): int {
        return ord(($this->read)('map-tileset-ids')[$map]);
    }
    
    /** @return list<array{id: int, x: int, y: int}> */
    public function npcs(int $map): array {
        $group = ord($this->properties($map)[0]) & 127;
        $data = $group < 64
            ? substr(($this->read)('map-npcs'), $group * 36, 36)
            : substr(($this->read)('map-single-npcs'), ($group - 64) * 3, 3);
        $npcs = [];
        foreach (str_split($data, 3) as $record) {
            $id = ord($record[0]);
            if ($id !== 0) {
                $npcs[] = ['id' => $id, 'x' => ord($record[1]) & 31, 'y' => ord($record[2]) & 31];
            }
        }
        return $npcs;
    }
    
    private static function decompress(string $bank, int $index): string {
        $offset = (ord($bank[$index * 2 + 1]) << 8 | ord($bank[$index * 2])) - 0x8000;
        $layout = '';
        while ($offset >= 0 && isset($bank[$offset]) && strlen($layout) < 256) {
            $tile = ord($bank[$offset++]);
            if ($tile === 0xFF) {
                break;
            }
            $count = $tile < 128 ? 1 : (ord($bank[$offset++] ?? "\0") ?: 256);
            $layout .= str_repeat(chr($tile & 127), $count);
        }
        return $layout;
    }
}
