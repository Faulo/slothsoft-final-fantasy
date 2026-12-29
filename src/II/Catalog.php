<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMDocument;
use DOMElement;
use DOMException;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\FinalFantasy\Configuration;
use Slothsoft\FinalFantasy\Nes\PrgArchiveExtractor;
use Slothsoft\FinalFantasy\Nes\TileSheet;
use Slothsoft\FinalFantasy\Nes\TrueTypeFont;
use Slothsoft\FinalFantasy\XmlElements;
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
    private const ARMOR_STATS = ['strength', 'agility', 'stamina', 'intelligence', 'spirit', 'magic'];
    private const PERMANENT_STATUSES = [2 => 'blind', 4 => 'venom', 8 => 'curse', 16 => 'amnesia', 32 => 'toad', 64 => 'stone', 128 => 'death'];
    private const TEMPORARY_STATUSES = [4 => 'poison', 8 => 'sleep', 16 => 'silence', 32 => 'mini', 64 => 'paralyze', 128 => 'confuse'];
    // Field item dispatch order at 0E/A9AA, starting at the first consumable.
    private const FIELD_ITEM_EFFECTS = [
        ['field-use' => 'restore-hp', 'field-min' => 30, 'field-max' => 59],
        ['field-use' => 'cure-venom'],
        ['field-use' => 'cure-stone'],
        ['field-use' => 'cure-curse'],
        ['field-use' => 'cure-toad'],
        ['field-use' => 'cure-amnesia'],
        ['field-use' => 'cure-blind'],
        ['field-use' => 'revive', 'field-min' => 1, 'field-max' => 1],
        ['field-use' => 'restore-all-hp-mp'],
        ['field-use' => 'restore-mp', 'field-min' => 20, 'field-max' => 39],
        ['field-use' => 'restore-hp', 'field-min' => 100, 'field-max' => 199],
        ['field-use' => 'rest-outdoors'],
    ];
    
    private DOMXPath $dataset;
    
    private TextCodec $text;
    
    /** @var array<string, string> */
    private array $binaryFields = [];
    
    public function __construct(SplFileInfo $rom, private readonly string $version) {
        $extractor = new PrgArchiveExtractor();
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
        return TrueTypeFont::encode($this->menuTiles(), TextCodec::fontCharacterMap(), Configuration::getFontFamily('ii', $this->version), self::FIRST_MENU_TILE,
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
        return TileSheet::toTileGrid($maskTiles === '' ? str_repeat("\0", 3 * 16) : $maskTiles, "\x0F\x30\x0F\x0F", 3);
    }
    
    public function menuTileSheet(): string {
        return TileSheet::toTileGrid($this->menuTiles(), self::MENU_PALETTE, 73, transparent: null);
    }
    
    public function menuGlyph(int $id, bool $transparent): string {
        if ($id < self::FIRST_MENU_TILE || $id > self::LAST_MENU_TILE) {
            throw new InvalidArgumentException('The menu glyph ID is outside the tile block.');
        }
        $tile = substr($this->menuTiles(), ($id - self::FIRST_MENU_TILE) * 16, 16);
        return TileSheet::toTileGrid($tile, self::MENU_PALETTE, 1, transparent: $transparent ? 2 : null);
    }
    
    private function menuTiles(): string {
        $tiles = $this->binary('menu-font');
        if (strlen($tiles) !== self::MENU_TILE_COUNT * 16) {
            throw new RuntimeException('The Final Fantasy II menu font dataset is incomplete.');
        }
        return $tiles;
    }
    
    private function binary(string $name, ?DOMElement $group = null): string {
        if ($group === null && isset($this->binaryFields[$name])) {
            return $this->binaryFields[$name];
        }
        $hex = (string) $this->dataset->evaluate('string(.//sse:binary[@name="' . $name . '"]/@value)', $group);
        $bytes = hex2bin(str_replace(' ', '', trim($hex)));
        if ($bytes === false) {
            throw new RuntimeException('The Final Fantasy II binary dataset is invalid.');
        }
        if ($group === null) {
            $this->binaryFields[$name] = $bytes;
        }
        return $bytes;
    }
    
    public function maps(): Maps {
        return new Maps($this->binary(...), $this->itemNames(), $this->names('enemy-names'), array_column($this->numbers('prices'), 'price'));
    }
    
    /** @return array<int, string> */
    private function itemNames(): array {
        $inventory = array_combine(range(1, 0x2E), $this->names('inventory-names'));
        $equipment = array_combine(range(0x30, 0xBF), $this->names('item-names'));
        return $inventory + $equipment;
    }
    
    public function decodeSaveName(string $name): string {
        return trim($this->text->decode(explode("\0", $name, 2)[0]));
    }
    
    /** @throws DOMException */
    public function toDocument(): DOMDocument {
        $document = self::createDocument($this->version);
        $root = $document->documentElement;
        assert($root instanceof DOMElement);
        $items = $this->names('item-names');
        $prices = array_column($this->numbers('prices'), 'price');
        $enemyNames = $this->names('enemy-names');
        $drops = $this->enemyDrops();
        $quest = QuestItems::read($this->binary(...));
        $sources = $this->itemSources($prices, $enemyNames, $drops);
        foreach ($quest['sources'] as $item => $scripted) {
            $sources[$item] = array_merge($sources[$item] ?? [], $scripted);
        }
        $magic = $this->numbers('magic');
        $attackNames = $this->names('attack-names');
        $spellNames = $this->names('spell-names');
        $castNames = array_replace($attackNames, $spellNames);
        $actions = $this->numbers('enemy-attacks');
        $weapons = self::append($root, 'weapons');
        $armor = self::append($root, 'armor');
        foreach ($this->numbers('weapons') as $index => $record) {
            $id = 0x30 + $index;
            $kind = self::WEAPON_TYPES[$record['type']] ?? throw new RuntimeException('The ROM contains an unknown weapon type.');
            $attributes = ['name' => $items[$index], 'id' => $id, 'price' => $prices[$id]];
            if ($kind === 'shield') {
                $item = self::append($armor, 'shield', $attributes + [
                        'attack' => $record['attack'], 'accuracy' => $record['accuracy'],
                        'evasion-factor' => $record['evasion-factor'], 'spell-penalty' => $record['spell-penalty'],
                        'resist-mask' => $record['element-mask'],
                    ]);
            } else {
                $item = self::append($weapons, 'weapon', $attributes + ['kind' => $kind] + $record + self::onHit($record['special-mask']));
            }
            if (isset($actions[$record['cast-id']])) {
                self::setCast($item, $actions[$record['cast-id']], $castNames, $magic);
            }
            self::appendSources($item, $sources[$id] ?? []);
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
            $piece = self::append($armor, 'piece', [
                    'name' => $items[$id - 0x30], 'id' => $id, 'kind' => $kind, 'price' => $prices[$id],
                    'magic-evasion-bonus' => $record['magic-defense'] - $emptySlotMagicDefense,
                ] + $record);
            $stat = self::ARMOR_STATS[$record['stat-boost']] ?? null;
            if ($stat !== null) {
                // 00/BF13 writes base + 10, so two bonuses to one stat do not stack.
                $piece->setAttribute('bonus-stat', $stat);
                $piece->setAttribute('bonus-amount', '10');
            }
            self::appendSources($piece, $sources[$id] ?? []);
        }
        
        $spells = self::append($root, 'spells');
        $targetBits = $this->binary('spell-target-bits');
        foreach (array_slice($magic, 0, 40) as $index => $record) {
            $tome = 0x98 + $index;
            $spell = self::append($spells, 'spell', [
                    'id' => $index + 1, 'name' => $spellNames[$index], 'price' => $prices[$tome],
                    'school' => $index < 20 ? 'black' : 'white',
                    'tome-id' => $tome, 'tome-name' => $items[$tome - 0x30],
                    'default-target' => (ord($targetBits[intdiv($index, 8)]) & (1 << ($index % 8))) ? 'enemies' : 'allies',
                ] + $record + self::magicProperties($record) + AbilityEffects::properties($record));
            self::setCast($spell, $actions[$tome - 0x77], $castNames, $magic);
            self::appendSources($spell, $sources[$tome] ?? []);
        }
        $abilities = self::append($root, 'abilities');
        $enemies = self::append($root, 'enemies');
        $attackIds = $this->appendEnemies($enemies, $enemyNames, $drops, $prices, $this->itemNames());
        foreach ($attackIds as $id) {
            $attack = $actions[$id - 1];
            $magicId = $attack['magic-id'];
            // Some AI actions invoke a physical hit. Only spell actions have a name
            // in the attack-name table.
            if (! isset($attackNames[$magicId - 1])) {
                self::append($abilities, 'ability', ['id' => $id, 'name' => 'Attack', 'level' => $attack['level'], 'accuracy' => $attack['accuracy']]);
                continue;
            }
            self::append($abilities, 'ability', [
                    'id' => $id, 'name' => $attackNames[$magicId - 1], 'magic-id' => $magicId, 'level' => $attack['level'],
                    'accuracy' => $attack['accuracy'], 'effect' => $magic[$magicId - 1]['effect'], 'power' => $magic[$magicId - 1]['power'],
                    'target' => match ($attack['target']) {
                        1 => 'all-opponents',
                        2 => 'random-opponent',
                        5 => 'self',
                        6 => 'all-allies',
                        7 => 'random-ally',
                        default => 'random-combatant',
                    },
                ] + self::magicProperties($magic[$magicId - 1]) + AbilityEffects::properties($magic[$magicId - 1], $attack['level']));
        }
        $inventory = self::append($root, 'items');
        foreach ($this->names('inventory-names') as $index => $name) {
            $id = $index + 1;
            // 0x0F is the unused slot between key items and consumables.
            if ($id === 0x0F) {
                continue;
            }
            $key = $id < 0x0F;
            $item = self::append($inventory, 'item', ['id' => $id, 'name' => $name, 'kind' => $key ? 'key' : 'consumable'] +
                ($key ? [] : ['price' => $prices[$id]]) + (self::FIELD_ITEM_EFFECTS[$id - 0x10] ?? []));
            if ($id >= 0x0E) {
                self::setCast($item, $actions[$id - 0x0E], $castNames, $magic);
            }
            self::appendSources($item, $sources[$id] ?? []);
            foreach ($quest['uses'][$id] ?? [] as $use) {
                self::append($item, 'use', $use);
            }
        }
        return $document;
    }
    
    /** @return array<string, string> */
    private static function onHit(int $flags): array {
        // 0C/B10C prioritizes a permanent status, a temporary status, then a special routine.
        if ($flags & 3) {
            $permanent = (bool) ($flags & 1);
            $mask = $flags & ($permanent ? 0xFE : 0xFD);
            return ['on-hit' => $permanent ? 'permanent-status' : 'temporary-status'] + self::inflictedStatuses($mask, $permanent);
        }
        $effect = match (true) {
            (bool) ($flags & 0x04) => 'drain-hp',
            (bool) ($flags & 0x08) => 'drain-mp',
            (bool) ($flags & 0x10) => 'ripper',
            (bool) ($flags & 0x20) => 'healing',
            default => '',
        };
        return $effect === '' ? [] : ['on-hit' => $effect];
    }
    
    /** @return array<string, string> */
    private static function inflictedStatuses(int $mask, bool $permanent): array {
        $statuses = $permanent ? self::PERMANENT_STATUSES : self::TEMPORARY_STATUSES;
        $inflicted = array_filter($statuses, static fn(int $bit): bool => (bool) ($mask & $bit), ARRAY_FILTER_USE_KEY);
        return $inflicted === [] ? [] : ['inflicts' => implode(' ', $inflicted)];
    }
    
    /**
     * @param array<string, int> $record
     * @return array<string, int|string>
     */
    private static function magicProperties(array $record): array {
        $effect = $record['effect'];
        if ($effect === 0x18) {
            // 0C/BAF3 doubles damage when parameter 2 matches the target's family.
            return ['element-mask' => 0, 'bonus-family-mask' => $record['parameter-2']];
        }
        if ($effect === 0x1F) {
            // The stat setters use parameter 1 as the new value and parameter 2 as the stat offset.
            return ['element-mask' => 0];
        }
        $properties = ['element-mask' => $record['parameter-1']];
        if ($effect === 3 || $effect === 4) {
            $properties += self::inflictedStatuses($record['parameter-2'], $effect === 3);
        }
        return $properties;
    }
    
    /**
     * @param array<string, int> $action
     * @param list<string> $names
     * @param list<array<string, int>> $magic
     * @throws DOMException
     */
    private static function setCast(DOMElement $item, array $action, array $names, array $magic): void {
        $id = $action['magic-id'];
        if (! isset($names[$id - 1])) {
            return;
        }
        // The item routine (0C/A1CD) uses a separate target selector from learned spells.
        $target = match ($action['target']) {
            1 => 'all-enemies',
            5 => 'self',
            6 => 'all-allies',
            default => 'random-combatant',
        };
        $item->setAttribute('cast-magic-id', (string) $id);
        $item->setAttribute('cast-name', $names[$id - 1]);
        $item->setAttribute('cast-level', (string) $action['level']);
        // 0C/B443 reloads the spell table's base accuracy when a player acts.
        $item->setAttribute('cast-accuracy', (string) $action['accuracy']);
        $item->setAttribute('cast-base-accuracy', (string) $magic[$id - 1]['accuracy']);
        $item->setAttribute('cast-power', (string) $magic[$id - 1]['power']);
        $item->setAttribute('cast-effect', (string) $magic[$id - 1]['effect']);
        foreach (self::magicProperties($magic[$id - 1]) + AbilityEffects::properties($magic[$id - 1], $action['level']) as $name => $value) {
            $item->setAttribute('cast-' . $name, (string) $value);
        }
        $item->setAttribute('cast-target', $target);
        $item->setAttribute('break-threshold', (string) $action['break-threshold']);
    }
    
    /**
     * @param list<int> $prices
     * @param list<string> $enemyNames
     * @param list<array<int, int>> $drops
     * @return array<int, list<array<string, int|string>>>
     */
    private function itemSources(array $prices, array $enemyNames, array $drops): array {
        $locations = MapItemLocations::read($this->binary(...));
        $sources = [];
        foreach (str_split($this->binary('shop-stock'), 8) as $shop => $stock) {
            foreach (str_split($stock, 2) as $offer) {
                $source = ['kind' => 'shop', 'id' => $shop, 'price' => $prices[ord($offer[1])]];
                foreach ($locations['shops'][$shop] ?? [[]] as $location) {
                    $sources[ord($offer[0])][] = $source + $location;
                }
            }
        }
        foreach ($locations['treasure'] as $item => $chests) {
            foreach ($chests as $chest) {
                $sources[$item][] = ['kind' => 'treasure'] + $chest;
            }
        }
        foreach ($this->groups('characters') as $id => $character) {
            $name = trim($this->text->decode(strtok($this->binary('character-name', $character), "\0") ?: ''));
            foreach (str_split($this->binary('starting-items', $character)) as $slot => $byte) {
                $source = ['kind' => 'starting-equipment', 'id' => $id, 'slot' => $slot];
                $sources[ord($byte)][] = $name === '' ? $source : $source + ['name' => $name];
            }
        }
        foreach ($drops as $enemy => $rewards) {
            foreach ($rewards as $item => $rolls) {
                if ($item > 0 && $item < 0xC0) {
                    $sources[$item][] = ['kind' => 'drop', 'id' => $enemy, 'name' => $enemyNames[$enemy], 'rolls' => $rolls];
                }
            }
        }
        return $sources;
    }
    
    /** @return list<array<int, int>> */
    private function enemyDrops(): array {
        $thresholds = $this->binary('drop-thresholds');
        $slotRolls = [];
        $lower = -1;
        // 05/A9FE rolls 0–99 once per defeated monster, then searches from the
        // narrowest threshold up and takes the first slot that covers the roll.
        for ($slot = 7; $slot >= 0; $slot--) {
            $upper = max($lower, min(99, ord($thresholds[$slot])));
            $slotRolls[$slot] = $upper - $lower;
            $lower = $upper;
        }
        $sets = [];
        foreach (str_split($this->binary('drop-rewards'), 8) as $set) {
            // Slots are ordered from the most to the least likely. Repeated rewards are merged.
            $byReward = [];
            foreach (str_split($set) as $slot => $byte) {
                $byReward[ord($byte)] = ($byReward[ord($byte)] ?? 0) + $slotRolls[$slot];
            }
            $sets[] = array_filter($byReward, static fn(int $rolls): bool => $rolls > 0);
        }
        return array_map(static fn(string $id): array => $sets[ord($id)], str_split($this->binary('enemy-drop-sets')));
    }
    
    /**
     * @param list<array<string, int|string>> $sources
     * @throws DOMException
     */
    private static function appendSources(DOMElement $item, array $sources): void {
        $prices = array_column($sources, 'price');
        if ($prices !== []) {
            $item->setAttribute('buy-price', (string) min($prices));
        }
        foreach ($sources as $source) {
            if (isset($source['map-id']) && is_int($source['map-id'])) {
                $source['map-name'] = MapNames::get($source['map-id']);
            }
            self::append($item, 'source', $source);
        }
    }
    
    /**
     * @param list<string> $names
     * @param list<array<int, int>> $drops
     * @param list<int> $prices
     * @param array<int, string> $itemNames
     * @return list<int>
     * @throws DOMException
     */
    private function appendEnemies(DOMElement $enemies, array $names, array $drops, array $prices, array $itemNames): array {
        $levels = array_column($this->numbers('enemy-levels'), 'level');
        $vitals = array_column($this->numbers('enemy-vitals'), 'value');
        $stats = array_column($this->numbers('enemy-stat-values'), 'value');
        $gil = array_column($this->numbers('drop-gil'), 'gil');
        $dropSets = $this->binary('enemy-drop-sets');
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
            $dropValue = 0;
            foreach ($drops[$id] as $reward => $rolls) {
                $value = $reward >= 0xF0 ? $gil[$reward & 15] : $prices[$reward];
                $dropValue += $value * $rolls;
            }
            $enemy = self::append($enemies, 'enemy', [
                    'id' => $id, 'name' => $names[$id], 'rank' => $levels[$id], 'drop-set' => ord($dropSets[$id]),
                    'hp' => $vitals[$record['hp-id']], 'mp' => $vitals[$record['mp-id']],
                    'hits' => $stats[$attack >> 4], 'accuracy' => $stats[16 + ($attack & 15)],
                    'attack' => $stats[32 + ($damage >> 4)], 'defense' => $stats[32 + ($defense >> 4)],
                    'evade-level' => $stats[$evade >> 4], 'evade' => $stats[16 + ($evade & 15)],
                    'magic-evade-level' => $stats[$defense & 15], 'magic-evade' => $stats[16 + ($record['magic-evasion-type'] >> 4)],
                    'resist-mask' => $stats[80 + ($elements >> 4)],
                    'weakness-mask' => $stats[96 + ($elements & 15)],
                    'absorb-mask' => $stats[96 + ($record['intellect-absorption'] & 15)],
                    'family-mask' => $stats[64 + ($record['magic-evasion-type'] & 15)],
                    'base-fear' => $stats[32 + ($record['intellect-absorption'] >> 4)] - 170,
                    'average-drop-value' => $dropValue / 100,
                ] + self::onHit($stats[48 + ($damage & 15)]));
            foreach ($scripts[$record['ai-id']] ?? [] as $move) {
                if ($move >= 1 && $move <= 135) {
                    $used[$move] = true;
                    self::append($enemy, 'ability-ref', ['id' => $move]);
                }
            }
            foreach ($drops[$id] as $reward => $rolls) {
                // 05/AA0E adds gil for rewards from $F0 and stores other values as the obtained item.
                $drop = match (true) {
                    $reward >= 0xF0 => ['kind' => 'gil', 'gil' => $gil[$reward & 15]],
                    $reward === 0 => ['kind' => 'none'],
                    default => ['kind' => 'item', 'item-id' => $reward] + (isset($itemNames[$reward]) ? ['name' => $itemNames[$reward]] : []),
                };
                self::append($enemy, 'drop', $drop + ['rolls' => $rolls]);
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
     * @param array<string, int|float|string> $attributes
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
