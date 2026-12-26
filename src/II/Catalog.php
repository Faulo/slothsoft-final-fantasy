<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMDocument;
use DOMElement;
use DOMException;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\FinalFantasy\I\MenuFont;
use Slothsoft\FinalFantasy\I\NesSpriteSheet;
use Slothsoft\FinalFantasy\I\XmlElements;
use Slothsoft\Savegame\Build\ReadOnlyDataset;
use SplFileInfo;

/** Builds the reference catalog from a parsed, ROM-backed Savegame dataset. */
final class Catalog {
    public const XML_NAMESPACE = 'http://schema.slothsoft.net/final-fantasy/ii';
    public const FIRST_MENU_TILE = 0x6E;
    public const LAST_MENU_TILE = 0xFF;
    private const MENU_TILE_COUNT = self::LAST_MENU_TILE - self::FIRST_MENU_TILE + 1;
    private const MENU_PALETTE = "\x0F\x00\x02\x30";
    private const WEAPON_TYPES = ['unarmed', 'shield', 'knife', 'staff', 'spear', 'sword', 'axe', 'bow'];
    
    private DOMXPath $dataset;
    
    private TextCodec $text;
    
    public function __construct(SplFileInfo $rom, private readonly string $version) {
        $extractor = new NesArchiveExtractor();
        $extractor->readPrg($rom);
        $manifest = new SplFileInfo(dirname(__DIR__, 2) . '/assets/ii/savegame/rom.xml');
        $dataset = ReadOnlyDataset::fromFile($manifest, 'game.nes', $rom, 'NES', $extractor);
        $document = new DOMDocument();
        if (! $document->loadXML(implode('', iterator_to_array($dataset->toChunks(), false)))) {
            throw new RuntimeException('Could not read the Final Fantasy II dataset.');
        }
        $this->dataset = new DOMXPath($document);
        $this->dataset->registerNamespace('sse', 'http://schema.slothsoft.net/savegame/editor');
        $this->text = new TextCodec($this->binary('text-first-tiles'), $this->binary('text-second-tiles'));
    }
    
    /** @throws DOMException */
    public static function createDocument(string $version): DOMDocument {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS(self::XML_NAMESPACE, 'sf2:final-fantasy');
        $root->setAttribute('version', '1.0');
        $root->setAttribute('rom-version', $version);
        $document->appendChild($root);
        return $document;
    }
    
    public function menuFont(): string {
        return MenuFont::encode($this->menuTiles(), TextCodec::fontCharacterMap(), 'Final Fantasy II', self::FIRST_MENU_TILE,
            colorTiles: array_values(TextCodec::privateFontCharacterMap()));
    }
    
    public function itemIconMasks(): string {
        $tiles = $this->menuTiles();
        $privateTiles = array_flip(TextCodec::privateFontCharacterMap());
        $iconTiles = [];
        foreach ($this->nameBytes('item-names') as $bytes) {
            if ($bytes !== '' && isset($privateTiles[ord($bytes[0])])) {
                $iconTiles[ord($bytes[0])] = true;
            }
        }
        ksort($iconTiles, SORT_NUMERIC);
        $maskTiles = '';
        foreach (array_keys($iconTiles) as $tile) {
            $offset = ($tile - self::FIRST_MENU_TILE) * 16;
            $low = substr($tiles, $offset, 8);
            $high = substr($tiles, $offset + 8, 8);
            $light = $low & $high;
            $black = str_repeat("\xFF", 8) ^ ($low | $high);
            // Each source icon occupies one row of three masks.
            foreach ([$light, $low ^ $light, $black] as $mask) {
                $maskTiles .= $mask . str_repeat("\0", 8);
            }
        }
        return NesSpriteSheet::toTileGrid($maskTiles === '' ? str_repeat("\0", 3 * 16) : $maskTiles, "\x0F\x30\x0F\x0F", 3);
    }
    
    public function menuTileSheet(): string {
        return NesSpriteSheet::toTileGrid($this->menuTiles(), self::MENU_PALETTE, 73, transparent: null);
    }
    
    public function menuGlyph(int $id, bool $transparent): string {
        if ($id < self::FIRST_MENU_TILE || $id > self::LAST_MENU_TILE) {
            throw new InvalidArgumentException('The menu glyph ID is outside the tile block.');
        }
        $tile = substr($this->menuTiles(), ($id - self::FIRST_MENU_TILE) * 16, 16);
        return NesSpriteSheet::toTileGrid($tile, self::MENU_PALETTE, 1, transparent: $transparent ? 2 : null);
    }
    
    private function menuTiles(): string {
        $tiles = $this->binary('menu-font');
        if (strlen($tiles) !== self::MENU_TILE_COUNT * 16) {
            throw new RuntimeException('The Final Fantasy II menu font dataset is incomplete.');
        }
        return $tiles;
    }
    
    private function binary(string $name): string {
        $hex = (string) $this->dataset->evaluate('string(//sse:binary[@name="' . $name . '"]/@value)');
        $bytes = hex2bin(str_replace(' ', '', trim($hex)));
        if ($bytes === false) {
            throw new RuntimeException('The Final Fantasy II binary dataset is invalid.');
        }
        return $bytes;
    }
    
    /** @throws DOMException */
    public function toDocument(): DOMDocument {
        $document = self::createDocument($this->version);
        $root = $document->documentElement;
        assert($root instanceof DOMElement);
        $items = $this->names('item-names');
        $prices = $this->numbers('prices');
        $weapons = self::append($root, 'weapons');
        $armor = self::append($root, 'armor');
        foreach ($this->numbers('weapons') as $index => $record) {
            $id = 0x30 + $index;
            $kind = self::WEAPON_TYPES[$record['type']] ?? throw new RuntimeException('The ROM contains an unknown weapon type.');
            $attributes = ['name' => $items[$index], 'id' => $id, 'price' => $prices[$id]['price']];
            if ($kind === 'shield') {
                self::append($armor, 'shield', $attributes + [
                        'evasion-factor' => $record['evasion-factor'], 'spell-penalty' => $record['spell-penalty'],
                        'resist-mask' => $record['element-mask'],
                    ]);
            } else {
                self::append($weapons, 'weapon', $attributes + ['kind' => $kind] + $record);
            }
        }
        $armorRecords = $this->numbers('armor');
        $emptySlotMagicDefense = $armorRecords[0]['magic-defense'];
        foreach (array_slice($armorRecords, 1, preserve_keys: true) as $index => $record) {
            $id = 0x6F + $index;
            // Equipment slots are assigned by item ID, even when the name has no icon.
            $kind = match (true) {
                $id <= 0x79 => 'head',
                $id <= 0x8D => 'body',
                default => 'hands',
            };
            self::append($armor, 'piece', [
                    'name' => $items[$id - 0x30], 'id' => $id, 'kind' => $kind, 'price' => $prices[$id]['price'],
                    'magic-evasion-bonus' => $record['magic-defense'] - $emptySlotMagicDefense,
                ] + $record);
        }
        
        $spells = self::append($root, 'spells');
        $spellNames = $this->names('spell-names');
        foreach (array_slice($this->numbers('magic'), 0, 40) as $index => $record) {
            $tome = 0x98 + $index;
            self::append($spells, 'spell', [
                    'id' => $index + 1, 'name' => $spellNames[$index], 'price' => $prices[$tome]['price'],
                    'school' => $index < 20 ? 'black' : 'white',
                ] + $record);
        }
        $abilities = self::append($root, 'abilities');
        $enemies = self::append($root, 'enemies');
        $attackIds = $this->appendEnemies($enemies);
        $magic = $this->numbers('magic');
        $attackNames = $this->names('attack-names');
        $attackRecords = $this->numbers('enemy-attacks');
        foreach ($attackIds as $id) {
            $attack = $attackRecords[$id - 1];
            $magicId = $attack['magic-id'];
            // Some AI actions invoke a physical hit. Only spell actions have a name
            // in the attack-name table.
            if (! isset($attackNames[$magicId - 1])) {
                self::append($abilities, 'ability', ['id' => $id, 'name' => 'Attack', 'level' => $attack['level'], 'accuracy' => $attack['accuracy']]);
                continue;
            }
            self::append($abilities, 'ability', [
                'id' => $id, 'name' => $attackNames[$magicId - 1], 'magic-id' => $magicId, 'level' => $attack['level'],
                'accuracy' => $attack['accuracy'], 'effect' => $magic[$magicId - 1]['effect'],
            ]);
        }
        return $document;
    }
    
    /**
     * @return list<int>
     * @throws DOMException
     */
    private function appendEnemies(DOMElement $enemies): array {
        $names = $this->names('enemy-names');
        $levels = array_column($this->numbers('enemy-levels'), 'level');
        $vitals = array_column($this->numbers('enemy-vitals'), 'value');
        $stats = array_column($this->numbers('enemy-stat-values'), 'value');
        $scripts = [];
        foreach ($this->groups('enemy-ai') as $script) {
            $scripts[] = array_map(static fn(DOMElement $move): int => (int) $move->getAttribute('value'),
                XmlElements::query($this->dataset, './/sse:integer[@name="id"]', $script));
        }
        $used = [];
        foreach ($this->numbers('enemies') as $id => $record) {
            // The battle loader uses the high and low nibbles to index separate
            // 16-value stat tables. See 0C/9953–0C/9A2C in the disassembly.
            $attack = $record['attack-stats'];
            $damage = $record['attack-power-special'];
            $evade = $record['evasion-stats'];
            $defense = $record['defense-magic-evasion-level'];
            $elements = $record['resistance-weakness'];
            $enemy = self::append($enemies, 'enemy', [
                'id' => $id, 'name' => $names[$id], 'rank' => $levels[$id],
                'hp' => $vitals[$record['hp-id']], 'mp' => $vitals[$record['mp-id']],
                'hits' => $stats[$attack >> 4], 'accuracy' => $stats[16 + ($attack & 15)],
                'attack' => $stats[32 + ($damage >> 4)], 'defense' => $stats[32 + ($defense >> 4)],
                'evade-level' => $stats[$evade >> 4], 'evade' => $stats[16 + ($evade & 15)],
                'magic-evade-level' => $stats[$defense & 15], 'magic-evade' => $stats[16 + ($record['magic-evasion-type'] >> 4)],
                'resist-mask' => $stats[80 + ($elements >> 4)],
                'weakness-mask' => $stats[96 + ($elements & 15)],
                'absorb-mask' => $stats[96 + ($record['intellect-absorption'] & 15)],
            ]);
            foreach ($scripts[$record['ai-id']] ?? [] as $move) {
                if ($move >= 1 && $move <= 135) {
                    $used[$move] = true;
                    self::append($enemy, 'ability-ref', ['id' => $move]);
                }
            }
        }
        $ids = array_keys($used);
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
    
    /** @return list<DOMElement> */
    private function groups(string $name): array {
        return XmlElements::query($this->dataset, '//sse:file/sse:instruction[@name="' . $name . '"]/sse:group');
    }
    
    /** @return list<array<string, int>> */
    private function numbers(string $table): array {
        $rows = [];
        foreach ($this->groups($table) as $group) {
            $fields = [];
            foreach (XmlElements::query($this->dataset, 'sse:integer', $group) as $node) {
                $fields[$node->getAttribute('name')] = (int) $node->getAttribute('value');
            }
            $rows[] = $fields;
        }
        return $rows;
    }
    
    /** @return list<string> */
    private function names(string $table): array {
        $names = [];
        foreach ($this->nameBytes($table) as $bytes) {
            $names[] = $this->text->decode($bytes);
        }
        return $names;
    }
    
    /** @return iterable<string> */
    private function nameBytes(string $table): iterable {
        foreach ($this->groups($table) as $group) {
            $pointer = (int) $this->dataset->evaluate('string(sse:integer[@name="pointer"]/@value)', $group);
            if ($pointer < 0x8000 || $pointer >= 0xC000) {
                throw new RuntimeException('The ROM contains a name pointer outside its text bank.');
            }
            $name = (string) $this->dataset->evaluate('string(sse:string/@value)', $group);
            yield mb_convert_encoding($name, 'ISO-8859-1', 'UTF-8');
        }
    }
    
    /**
     * @param array<string, int|string> $attributes
     * @throws DOMException
     */
    private static function append(DOMElement $parent, string $tag, array $attributes = []): DOMElement {
        $document = $parent->ownerDocument;
        assert($document instanceof DOMDocument);
        $node = $document->createElementNS(self::XML_NAMESPACE, 'sf2:' . $tag);
        $parent->appendChild($node);
        foreach ($attributes as $name => $value) {
            $node->setAttribute($name, (string) $value);
        }
        return $node;
    }
}
