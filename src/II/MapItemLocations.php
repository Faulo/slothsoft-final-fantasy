<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Closure;

/**
 * Resolves merchandise and treasure to the maps that contain them.
 *
 * @internal
 */
final class MapItemLocations {
    /**
     * @param Closure(string): string $read
     * @return array{shops: array<int, list<array<string, int>>>, treasure: array<int, list<array<string, int>>>}
     */
    public static function read(Closure $read): array {
        $layouts = new MapLayouts($read);
        $chestItems = $read('treasure-items');
        $shops = [];
        $treasure = [];
        for ($map = 0; $map < 256; $map++) {
            $npcId = ord($layouts->properties($map)[0]);
            foreach ($layouts->npcs($map) as ['id' => $id, 'x' => $x, 'y' => $y]) {
                if ($id >= 0xC0 && $id < 0xDC) {
                    $shops[$id & 0x1F][] = ['map-id' => $map, 'x' => $x, 'y' => $y];
                }
            }
            if ($npcId & 0x80) {
                // This map's chests use the gil table (00/9E3B, 0F/EF4D).
                continue;
            }
            foreach ($layouts->field($map)['triggers'] as ['id' => $id, 'tile' => $tile, 'x' => $x, 'y' => $y]) {
                if ($tile >= 0x40 && $tile < 0x50) {
                    $item = ord($chestItems[$id]);
                    $location = ['id' => $id, 'map-id' => $map, 'x' => $x, 'y' => $y];
                    $treasure[$item][] = $id < 0xE0 ? $location : $location + ['battle-id' => $id & 0x1F];
                }
            }
        }
        return ['shops' => $shops, 'treasure' => $treasure];
    }
}
