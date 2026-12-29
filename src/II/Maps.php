<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use Closure;
use DOMDocument;
use DOMElement;
use DOMException;
use Slothsoft\FinalFantasy\Nes\MapRenderer;

/** Renders map backgrounds and exposes the connections and objects on the selected map. */
final class Maps {
    private MapLayouts $layouts;
    
    /**
     * @param Closure(string): string $read
     * @param array<int, string> $itemNames
     * @param list<string> $enemyNames
     * @param list<int> $prices
     */
    public function __construct(private readonly Closure $read, private readonly array $itemNames, private readonly array $enemyNames, private readonly array $prices) {
        $this->layouts = new MapLayouts($read);
    }
    
    public function png(string $map): string {
        $read = $this->read;
        if ($map === 'world') {
            return MapRenderer::world($read('world-layout'), $read('world-tiles'), $read('world-quadrants'), $read('world-attributes'), $read('world-palette'));
        }
        $id = (int) $map;
        $properties = $this->layouts->properties($id);
        $tileset = $this->layouts->tileset($id);
        $interior = $tileset & 1;
        $background = $read('map-background-tiles');
        $fill = ord($read('map-entry-positions')[$id]) >> 5;
        // The PPU load at 0F/E528 uses fill, common, small, large, then menu tiles.
        $tiles = substr($background, 0x1EC0 + $fill * 32, 32)
            . substr($background, $interior * 0x240, 0x240)
            . substr($background, 0x480 + (($tileset >> 1) & 15) * 0xC0, 0xC0)
            . substr($background, 0xC00 + ($tileset >> 5) * 0x3C0, 0x3C0)
            . $read('map-shared-tiles');
        $tables = $read('map-quadrants');
        $quadrants = '';
        for ($i = 0; $i < 4; $i++) {
            $quadrants .= substr($tables, $interior * 256 + $i * 64, 64) . substr($tables, 512 + $i * 64, 64);
        }
        $attributes = $read('map-attributes');
        $attributes = substr($attributes, $interior * 64, 64) . substr($attributes, 128);
        $attributes[0x38] = $attributes[0x16] = $read('map-fill-attributes')[$fill];
        $colors = $read('map-palettes');
        $backdrop = $read('world-palette')[0];
        $palette = '';
        for ($i = 1; $i <= 3; $i++) {
            $color = ord($properties[$i]);
            $palette .= $backdrop . $colors[$color] . $colors[$color + 128] . $colors[$color + 256];
        }
        $palette .= $backdrop . "\x00\x02\x30";
        return MapRenderer::render($this->layouts->field($id)['tiles'], 32, $tiles, $quadrants, $attributes, $palette);
    }
    
    /** @throws DOMException */
    public static function createDocument(string $version, string $map): DOMDocument {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:atlas');
        $root->setAttribute('version', '1.0');
        $root->setAttribute('rom-version', $version);
        $root->setAttribute('selected', $map);
        $document->appendChild($root);
        return $document;
    }
    
    /** @throws DOMException */
    public function toDocument(string $version, string $selected): DOMDocument {
        $document = self::createDocument($version, $selected);
        $root = $document->documentElement;
        assert($root instanceof DOMElement);
        $world = self::append($root, 'map', ['id' => 'world', 'name' => 'World Map', 'width' => 256, 'height' => 256]);
        foreach ($this->worldEntrances() as $entry) {
            self::append($world, 'connection', $entry);
        }
        for ($id = 0; $id < 256; $id++) {
            $map = self::append($root, 'map', ['id' => $id, 'name' => MapNames::get($id), 'width' => 32, 'height' => 32]);
            if ((string) $id === $selected) {
                $this->appendField($map, $id);
            }
        }
        return $document;
    }
    
    /** @return list<array<string, int|string>> */
    private function worldEntrances(): array {
        $read = $this->read;
        $properties = $read('world-tile-properties');
        $destinations = $read('world-entrances');
        $layout = MapRenderer::worldLayout($read('world-layout'));
        $entrances = [];
        for ($i = 0; $i < 65536; $i++) {
            $tile = ord($layout[$i]) * 2;
            if (ord($properties[$tile]) & 0x80) {
                $id = ord($properties[$tile + 1]) & 63;
                $map = ord($destinations[128 + $id]);
                $entrances[] = [
                    'kind' => 'entrance', 'x' => $i % 256, 'y' => intdiv($i, 256),
                    'target' => $map, 'target-name' => MapNames::get($map),
                    'target-x' => ord($destinations[$id]), 'target-y' => ord($destinations[64 + $id]),
                ];
            }
        }
        return $entrances;
    }
    
    /** @throws DOMException */
    private function appendField(DOMElement $map, int $id): void {
        $read = $this->read;
        $gil = (bool) (ord($this->layouts->properties($id)[0]) & 0x80);
        $entries = $read('map-entry-positions');
        $exits = $read('world-exits');
        $treasure = $read('treasure-items');
        $flags = $read('map-tile-properties');
        $encounters = [];
        foreach ($this->layouts->field($id)['triggers'] as ['id' => $target, 'tile' => $tile, 'x' => $x, 'y' => $y]) {
            $location = ['x' => $x, 'y' => $y];
            $type = ord($flags[$tile * 2]) & 0xF0;
            if ($type === 0x10) {
                if ($gil) {
                    self::append($map, 'chest', $location + ['id' => $target, 'gil' => $this->prices[$target]]);
                    continue;
                }
                $item = ord($treasure[$target]);
                $content = ['id' => $target, 'item-id' => $item, 'name' => $this->itemNames[$item] ?? ''];
                if ($target >= 0xE0) {
                    $battle = $target & 31;
                    $content['battle-id'] = $battle;
                    $encounters[$battle] = 'set';
                }
                self::append($map, 'chest', $location + $content);
            } elseif (in_array($type, [0x20, 0x30, 0x80], true)) {
                self::append($map, 'connection', $location + [
                        'kind' => $type === 0x30 ? 'locked-door' : ($type === 0x20 ? 'door' : 'entrance'),
                        'target' => $target, 'target-name' => MapNames::get($target),
                        'target-x' => ord($entries[$target]) & 31, 'target-y' => ord($entries[256 + $target]),
                    ]);
            } elseif ($type === 0xC0) {
                self::append($map, 'connection', $location + [
                        'kind' => 'exit', 'target' => 'world', 'target-name' => 'World Map',
                        'target-x' => ord($exits[$target & 31]), 'target-y' => ord($exits[32 + ($target & 31)]),
                    ]);
            }
        }
        foreach ($this->layouts->npcs($id) as $npc) {
            $npcId = $npc['id'];
            $attributes = $npc + ['kind' => match (true) {
                    $npcId >= 0xC0 && $npcId < 0xDC => 'shop',
                    $npcId === 0xDE => 'inn',
                    $npcId === 0xDF => 'sanctuary',
                    default => 'npc',
                }];
            $name = QuestItems::npcName($npcId);
            self::append($map, 'npc', $name === null ? $attributes : $attributes + ['name' => $name]);
        }
        if (ord($read('map-encounter-rates')[$id]) !== 0) {
            $group = ord($read('map-encounter-groups')[$id]);
            foreach (str_split(substr($read('encounter-groups'), $group * 8, 8)) as $battle) {
                $encounters[ord($battle)] ??= 'random';
            }
        }
        ksort($encounters);
        foreach ($encounters as $battle => $kind) {
            $this->appendEncounter($map, $battle, $kind);
        }
    }
    
    /** @throws DOMException */
    private function appendEncounter(DOMElement $map, int $battle, string $kind): void {
        $read = $this->read;
        $formation = substr($read('encounter-formations'), ($battle & 127) * 8, 8);
        $enemies = substr($read('encounter-enemies'), ord($formation[5]) * 4, 4);
        $counts = substr($read('encounter-counts'), ord($formation[6 + ($battle >> 7)]) * 4, 4);
        $node = self::append($map, 'encounter', ['id' => $battle, 'kind' => $kind]);
        foreach (str_split($counts) as $slot => $count) {
            $enemy = ord($enemies[$slot]);
            if (isset($this->enemyNames[$enemy]) && $count !== "\0") {
                self::append($node, 'enemy', ['id' => $enemy, 'name' => $this->enemyNames[$enemy], 'min' => ord($count) & 15, 'max' => ord($count) >> 4]);
            }
        }
    }
    
    /**
     * @param array<string, int|string> $attributes
     * @throws DOMException
     */
    private static function append(DOMElement $parent, string $tag, array $attributes): DOMElement {
        $document = $parent->ownerDocument;
        assert($document instanceof DOMDocument);
        $node = $document->createElementNS(Catalog::XML_NAMESPACE, 'sf2:' . $tag);
        foreach ($attributes as $name => $value) {
            $node->setAttribute($name, (string) $value);
        }
        $parent->appendChild($node);
        return $node;
    }
}
