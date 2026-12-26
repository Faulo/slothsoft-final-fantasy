<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

/** Resolves merchandise and treasure to the maps that contain them. */
final class MapItemLocations {
    /**
     * @param callable(string): string $read
     * @return array{shops: array<int, list<array<string, int>>>, treasure: array<int, list<array<string, int>>>}
     */
    public static function read(callable $read): array {
        $properties = str_split($read('map-properties'), 16);
        $layoutIds = $read('map-layout-ids');
        $tilesetIds = $read('map-tileset-ids');
        $metatiles = $read('map-metatiles');
        $banks = [$read('map-layout-bank-4'), $read('map-layout-bank-5')];
        $npcGroups = array_merge(str_split($read('map-npcs'), 36), str_split($read('map-single-npcs'), 3));
        $chestItems = $read('treasure-items');
        $shops = [];
        $treasure = [];
        foreach ($properties as $map => $record) {
            $npcId = ord($record[0]);
            foreach (str_split($npcGroups[$npcId & 0x7F], 3) as $npc) {
                $id = ord($npc[0]);
                if ($id >= 0xC0 && $id < 0xDC) {
                    $shops[$id & 0x1F][] = ['map-id' => $map, 'x' => ord($npc[1]) & 31, 'y' => ord($npc[2]) & 31];
                }
            }
            if ($npcId & 0x80) {
                // This map's chests use the gil table (00/9E3B, 0F/EF4D).
                continue;
            }
            $layoutId = ord($layoutIds[$map]);
            $layout = self::decompress($banks[$layoutId >> 7], $layoutId & 0x7F);
            $base = (ord($tilesetIds[$map]) & 1) * 256;
            $trigger = 7;
            for ($y = 0; $y < 32; $y++) {
                for ($x = 0; $x < 32; $x++) {
                    $tile = ord($layout[intdiv($y, 2) * 16 + intdiv($x, 2)]);
                    $quadrant = ($y % 2) * 2 + ($x % 2);
                    $subtile = ord($metatiles[($tile < 64 ? $base : 512) + $quadrant * 64 + ($tile & 63)]);
                    if ($subtile < 0x39 || $subtile > 0x3F || ! isset($record[$trigger])) {
                        continue;
                    }
                    // All trigger tiles consume an ID in scan order, including doors and events.
                    $id = ord($record[$trigger++]);
                    if ($subtile === 0x39) {
                        $item = ord($chestItems[$id]);
                        $location = ['id' => $id, 'map-id' => $map, 'x' => $x, 'y' => $y];
                        $treasure[$item][] = $id < 0xE0 ? $location : $location + ['battle-id' => $id & 0x1F];
                    }
                }
            }
        }
        return ['shops' => $shops, 'treasure' => $treasure];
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
        // A short layout supplies no triggers beyond its terminator.
        return str_pad($layout, 256, "\0");
    }
}
