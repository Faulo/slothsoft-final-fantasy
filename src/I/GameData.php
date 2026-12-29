<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use DOMXPath;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\FinalFantasy\Nes\MapRenderer;
use Slothsoft\FinalFantasy\Nes\TileSheet;
use Slothsoft\Savegame\Build\ReadOnlyDataset;
use SplFileInfo;

/**
 * Reads game data through the savegame manifest, then transforms it into FF I domain XML.
 *
 * @internal
 */
final class GameData implements EquipmentCatalog {
    public const XML_NAMESPACE = 'http://schema.slothsoft.net/final-fantasy/i';
    public const US_PRG_SHA256 = NesArchiveExtractor::US_PRG_SHA256;
    
    private DOMDocument $dataset;
    
    private Catalog $catalog;
    
    private string $romHash;
    
    /** @throws Exception */
    public function __construct(string|SplFileInfo $contents) {
        $temporary = null;
        $this->dataset = new DOMDocument('1.0', 'UTF-8');
        $extractor = new NesArchiveExtractor();
        try {
            $prg = is_string($contents) ? NesArchiveExtractor::extractPrg($contents) : $extractor->readPrg($contents);
            $this->romHash = hash('sha256', $prg);
            if (is_string($contents)) {
                $temporary = temp_file('final-fantasy-i-data');
                if (file_put_contents($temporary, $contents) !== strlen($contents)) {
                    throw new RuntimeException('Could not prepare the game data source.');
                }
                $contents = new SplFileInfo($temporary);
            }
            $dataset = ReadOnlyDataset::fromFile(new SplFileInfo(dirname(__DIR__, 2) . '/assets/i/savegame/rom.xml'),
                'game.nes', $contents, 'NES', $extractor, uniqid('', true));
            if (! $this->dataset->loadXML(implode('', iterator_to_array($dataset->toChunks(), false)))) {
                throw new RuntimeException('Could not serialize the parsed game data.');
            }
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
    
    /** @throws Exception */
    public static function fromFile(string $path): self {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The Final Fantasy US ROM is not configured or readable.');
        }
        return new self(new SplFileInfo($path));
    }
    
    public function getDatasetDocument(): DOMDocument {
        return clone $this->dataset;
    }
    
    public function toDocument(): DOMDocument {
        return $this->getCatalog()->toDocument();
    }
    
    public function getClassSprite(int $class): string {
        if ($class < 0 || $class > 11) {
            throw new InvalidArgumentException('Choose a class ID from 0 to 11.');
        }
        $tiles = $this->readGraphics('//sse:instruction[@name="class-graphics"]/sse:group[' . ($class + 1) . ']/sse:image');
        $assignments = $this->readGraphics('//sse:binary[@name="class-palettes"]');
        $palettes = $this->readGraphics('//sse:binary[@name="sprite-palettes"]');
        $poses = $this->readGraphics('//sse:binary[@name="class-poses"]');
        return NesSpriteSheet::toPng($tiles, substr($palettes, (ord($assignments[$class]) & 3) * 4, 4), $poses);
    }
    
    /** New-game SRAM blocks, read exclusively through the ROM manifest. */
    public function getNewGameState(): string {
        $state = $this->readGraphics('//sse:binary[@name="initial-state"]') . str_repeat("\0", 256)
            . $this->readGraphics('//sse:binary[@name="initial-flags"]') . str_repeat("\0", 256);
        $stats = $this->readGraphics('//sse:binary[@name="starting-stats"]');
        $party = $this->readGraphics('//sse:binary[@name="starting-party"]');
        $state[0x14] = "\x01"; // On foot, as in GameStart.
        for ($i = 0; $i < 4; $i++) {
            $class = ord($party[$i * 16]);
            $base = 0x100 + $i * 64;
            $state[$base] = chr($class);
            $state = substr_replace($state, substr($party, $i * 16 + 2, 4), $base + 2, 4);
            $state[$base + 0x16] = chr(40);
            foreach ([1 => 0x0A, 2 => 0x10, 3 => 0x11, 4 => 0x12, 5 => 0x13, 6 => 0x14, 7 => 0x20, 8 => 0x21, 9 => 0x23, 10 => 0x25] as $source => $target) {
                $state[$base + $target] = $stats[$class * 16 + $source];
            }
            $state[$base + 0x0C] = $state[$base + 0x0A];
            if ($class >= 3 && $class < 6) {
                $state[0x320 + $i * 64] = "\x02";
                $state[0x328 + $i * 64] = "\x02";
            }
        }
        return $state;
    }
    
    /** @param ?string $version ROM alias for the font name, or null for the unnamed ROM. */
    public function getMenuFont(?string $version = null): string {
        return MenuFont::toTrueType($this->readGraphics('//sse:image[@name="menu-font"]'), $version);
    }
    
    /** Original map IDs 0-60; "world" selects the 256x256 overworld. */
    public function getMap(string $id): string {
        if ($id !== 'world' && ! preg_match('/^(?:[0-9]|[1-5][0-9]|60)$/D', $id)) {
            throw new InvalidArgumentException('Choose world or a map ID from 0 to 60.');
        }
        $read = fn(string $name): string => $this->readGraphics('//sse:binary[@name="' . $name . '"]');
        if ($id === 'world') {
            return MapRenderer::world($read('world-layout'), $read('world-tiles'), $read('world-quadrants'), $read('world-attributes'), $read('world-palette'));
        }
        $map = (int) $id;
        $tileset = ord($read('map-tilesets')[$map]);
        $layouts = $read('map-layouts');
        $pointer = ord($layouts[$map * 2]) | (ord($layouts[$map * 2 + 1]) << 8);
        return MapGraphics::standard(
            substr($layouts, $pointer),
            substr($read('map-tiles'), $tileset * 2048, 2048) . $this->readGraphics('//sse:image[@name="menu-font"]'),
            substr($read('map-quadrants'), $tileset * 512, 512),
            substr($read('map-attributes'), $tileset * 128, 128),
            substr($read('map-palettes'), $map * 48, 48)
        );
    }
    
    public function getItemIcons(): string {
        return TileSheet::toTileStrip(
            $this->readGraphics('//sse:image[@name="item-icons"]'),
            $this->readGraphics('//sse:binary[@name="menu-palette"]'),
            2
        );
    }
    
    public function getMenuCursor(): string {
        return TileSheet::toTileGrid(
            $this->readGraphics('//sse:image[@name="menu-cursor"]'),
            substr($this->readGraphics('//sse:binary[@name="sprite-palettes"]'), 12, 4),
            2
        );
    }
    
    private function readGraphics(string $query): string {
        $xpath = new DOMXPath($this->dataset);
        $xpath->registerNamespace('sse', 'http://schema.slothsoft.net/savegame/editor');
        $hex = (string) $xpath->evaluate('string(' . $query . '/@value)');
        $value = hex2bin(str_replace(' ', '', trim($hex)));
        if ($value === false || $value === '') {
            throw new RuntimeException('The graphics dataset is incomplete.');
        }
        return $value;
    }
    
    /** @return array<int, string> */
    public function getClasses(): array {
        return $this->getCatalog()->getClasses();
    }
    
    /** @return array<int, array<string, mixed>> */
    public function getWeapons(): array {
        return $this->getCatalog()->getWeapons();
    }
    
    /** @return array<int, array<string, mixed>> */
    public function getArmor(): array {
        return $this->getCatalog()->getArmor();
    }
    
    /** @return array<int, array<string, mixed>> */
    public function getSpells(): array {
        return $this->getCatalog()->getSpells();
    }
    
    private function getCatalog(): Catalog {
        return $this->catalog ??= Catalog::fromDataset($this->dataset, $this->romHash);
    }
}
