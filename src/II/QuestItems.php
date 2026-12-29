<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Closure;

/**
 * Reads the NPC dispatch routines that use and award items.
 *
 * @internal
 */
final class QuestItems {
    private const NPC_NAMES = [
        0x01 => 'Hilda', 0x08 => 'Minwu', 0x0B => 'Gordon', 0x13 => 'Josef', 0x19 => 'Ricard',
        0x25 => 'Wyvern', 0x2B => 'Goddess’s Bell sign', 0x31 => 'Scott', 0x32 => 'Dreadnought guard',
        0x34 => 'Tobul', 0x38 => 'Sunfire holder', 0x39 => 'Dreadnought core', 0x3A => 'Dragoon remains',
        0x3B => 'Life Spring', 0x40 => 'Doppelganger', 0x45 => 'Ultima orb', 0x46 => 'Castle Fynn mirror',
        0x54 => 'Kashuan Keep door', 0x58 => 'Deist resident', 0x59 => 'Mysidian statue',
    ];
    
    public static function npcName(int $id): ?string {
        return self::NPC_NAMES[$id] ?? null;
    }
    
    /**
     * @param Closure(string): string $read
     * @return array{sources: array<int, list<array<string, int|string>>>, uses: array<int, list<array<string, int|string>>>}
     */
    public static function read(Closure $read): array {
        $gifts = [];
        $uses = [];
        $layouts = new MapLayouts($read);
        $locations = [];
        for ($map = 0; $map < 256; $map++) {
            foreach ($layouts->npcs($map) as ['id' => $npc, 'x' => $x, 'y' => $y]) {
                if ($npc < 0x60) {
                    $locations[$npc][] = ['map-id' => $map, 'x' => $x, 'y' => $y];
                }
            }
        }
        
        foreach (['keyword' => 'npc-keyword-actions', 'item' => 'npc-item-actions'] as $interaction => $field) {
            $dispatch = $read($field);
            // CMP #NPC, BNE next, CPX #selection, BNE reject.
            preg_match_all('/\xC9(.)\xD0.\xE0(.)\xD0./s', $dispatch, $entries, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($entries as $index => [[$instruction, $offset], [$npcByte], [$choice]]) {
                $npc = ord($npcByte);
                $selector = ord($choice);
                $start = $offset + strlen($instruction);
                $end = $entries[$index + 1][0][1] ?? strlen($dispatch);
                $code = substr($dispatch, $start, $end - $start);
                $condition = $interaction === 'item' ? ['requires-item' => $selector] : ['keyword-id' => $selector];
                $giftsForNpc = self::awardItems($code);
                foreach ($giftsForNpc as $item) {
                    $gifts[$item][$npc] = ['interaction' => $interaction] + $condition;
                    if (preg_match('/\xAD([\x1A\x1B])\x60\x29(.)\xF0/s', $code, $flag) === 1) {
                        $required = self::keyFromFlag(ord($flag[1]), ord($flag[2]));
                        if ($required !== null) {
                            $gifts[$item][$npc]['requires-item'] = $required;
                        }
                    }
                }
                if ($interaction === 'item') {
                    $uses[$selector][$npc] = ['interaction' => 'item'];
                }
            }
        }
        
        $pointers = array_map(static fn(string $bytes): int => (ord($bytes[1]) << 8) | ord($bytes[0]), str_split($read('npc-script-pointers'), 2));
        $scripts = $read('npc-scripts');
        $boundaries = array_values(array_unique([...$pointers, 0x9AA3 + strlen($scripts)]));
        sort($boundaries, SORT_NUMERIC);
        $ends = array_combine(array_slice($boundaries, 0, -1), array_slice($boundaries, 1));
        foreach ($pointers as $npc => $pointer) {
            if (! isset($ends[$pointer]) || $pointer < 0x9AA3 || $pointer >= 0x9AA3 + strlen($scripts)) {
                continue;
            }
            $code = substr($scripts, $pointer - 0x9AA3, $ends[$pointer] - $pointer);
            foreach (self::awardItems($code) as $item) {
                $gifts[$item][$npc] ??= ['interaction' => 'talk'];
            }
            // Absolute stores in this window fill the NPC's item response menu.
            preg_match_all('/\x8D([\x31-\x3E])\x7B/', $code, $responses);
            foreach ($responses[1] as $response) {
                $uses[ord($response) - 0x30][$npc] ??= ['interaction' => 'show'];
            }
        }
        
        $sources = self::place($gifts, $locations, 'scripted');
        $uses = self::place($uses, $locations, 'npc');
        foreach (['minimap', 'canoe', 'snowcraft'] as $use) {
            $check = $read("$use-key-check");
            $item = self::keyFromFlag(ord($check[1]), ord($check[4]));
            if ($item !== null) {
                $uses[$item][] = ['kind' => $use];
            }
        }
        return ['sources' => $sources, 'uses' => $uses];
    }
    
    /** @return list<int> */
    private static function awardItems(string $code): array {
        // LDA #item followed by either of the inventory insertion calls.
        preg_match_all('/\xA9(.)\x20\x73[\x95\x98]/s', $code, $matches);
        return array_map(ord(...), $matches[1]);
    }
    
    private static function keyFromFlag(int $address, int $mask): ?int {
        if ($address < 0x1A || $address > 0x1B || $mask === 0 || ($mask & ($mask - 1)) !== 0) {
            return null;
        }
        return ($address - 0x1A) * 8 + (int) log($mask, 2);
    }
    
    /**
     * @param array<int, array<int, array<string, int|string>>> $byItem
     * @param array<int, list<array<string, int>>> $locations
     * @return array<int, list<array<string, int|string>>>
     */
    private static function place(array $byItem, array $locations, string $kind): array {
        $placed = [];
        foreach ($byItem as $item => $npcs) {
            foreach ($npcs as $npc => $attributes) {
                $entry = ['kind' => $kind, 'id' => $npc, 'label' => self::npcName($npc) ?? "NPC $npc"] + $attributes;
                foreach ($locations[$npc] ?? [[]] as $location) {
                    if (isset($location['map-id'])) {
                        $location['map-name'] = MapNames::get($location['map-id']);
                    }
                    $placed[$item][] = $entry + $location;
                }
            }
        }
        return $placed;
    }
}
