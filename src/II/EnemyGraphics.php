<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use DOMDocument;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\DOMHelper;
use Slothsoft\FinalFantasy\Nes\PrgArchiveExtractor;
use Slothsoft\FinalFantasy\Nes\TileSheet;
use Slothsoft\Savegame\Build\ReadOnlyDataset;
use SplFileInfo;

/**
 * Reconstructs battle portraits from the first formation that uses each enemy.
 *
 * @internal
 */
final readonly class EnemyGraphics {
    /** @param array<string, string> $data */
    private function __construct(private array $data) {
    }
    
    public static function fromFile(string $path): self {
        $source = new SplFileInfo($path);
        $extractor = new PrgArchiveExtractor();
        $extractor->readPrg($source);
        $dataset = ReadOnlyDataset::fromFile(new SplFileInfo(dirname(__DIR__, 2) . '/assets/ii/savegame/battle-graphics.xml'),
            'game.nes', $source, 'NES', $extractor);
        $document = new DOMDocument();
        if (! $document->loadXML(implode('', iterator_to_array($dataset->toChunks(), false)))) {
            throw new RuntimeException('Could not read the Final Fantasy II battle graphics dataset.');
        }
        $data = [];
        foreach ($document->getElementsByTagNameNS(DOMHelper::NS_SAVEGAME_EDITOR, 'binary') as $field) {
            $bytes = hex2bin(str_replace(' ', '', trim($field->getAttribute('value'))));
            if ($bytes === false) {
                throw new RuntimeException('Invalid Final Fantasy II battle graphics data.');
            }
            $data[$field->getAttribute('name')] = $bytes;
        }
        return new self($data);
    }
    
    public function getSprite(int $enemy): string {
        if ($enemy < 0 || $enemy > 127) {
            throw new InvalidArgumentException('Choose an enemy ID from 0 to 127.');
        }
        [$formation, $slot] = $this->findFormation($enemy);
        $set = ord($formation[0]) & 7;
        $page = substr($this->field($set < 4 ? 'tiles-1' : 'tiles-2'), ($set & 3) * 0xE00, 0xE00);
        $graphics = ord($formation[1 + intdiv($slot, 2)]);
        $id = ($graphics >> ($slot % 2 === 0 ? 4 : 0)) & 15;
        $width = ord($this->field('widths')[$id]);
        $height = ord($this->field('heights')[$id]);
        if ($id < 9) {
            $paletteSlot = (ord($formation[0]) >> (7 - $slot)) & 1;
            $tile = ord($this->field('first-tiles')[$id]) - 0x20;
            return TileSheet::toTileGrid(substr($page, $tile * 16, $width * $height * 16),
                $this->palette(ord($formation[3 + $paletteSlot])), $width);
        }
        
        $layout = substr($this->field('boss-layouts'), ($id - 9) * 144, $width * $height);
        $attributes = $this->field('boss-palettes');
        $attributeStart = ($id - 9) * 9;
        $tiles = '';
        $tilePalettes = '';
        for ($index = 0; $index < strlen($layout); $index++) {
            $tile = ord($layout[$index]) - 0x20;
            $tiles .= $tile < 0 ? str_repeat("\0", 16) : substr($page, $tile * 16, 16);
            // The game reads a continuous stream of two-bit palettes for 2x2 tile blocks.
            $block = intdiv(intdiv($index, $width), 2) * intdiv($width, 2) + intdiv($index % $width, 2);
            $palette = (ord($attributes[$attributeStart + intdiv($block, 4)]) >> (6 - 2 * ($block % 4))) & 3;
            $tilePalettes .= chr($palette);
        }
        return TileSheet::toTileGrid($tiles, $this->palette(ord($formation[3])) . $this->palette(ord($formation[4])), $width, 0, $tilePalettes);
    }
    
    /** @return array{string, int} */
    private function findFormation(int $enemy): array {
        $sets = $this->field('enemy-sets');
        $counts = $this->field('enemy-counts');
        foreach (str_split($this->field('formations'), 8) as $formation) {
            $set = ord($formation[5]) * 4;
            $countsA = ord($formation[6]) * 4;
            $countsB = ord($formation[7]) * 4;
            for ($slot = 0; $slot < 4; $slot++) {
                if (ord($sets[$set + $slot]) === $enemy && ($counts[$countsA + $slot] !== "\0" || $counts[$countsB + $slot] !== "\0")) {
                    return [$formation, $slot];
                }
            }
        }
        throw new RuntimeException('The ROM has no battle graphics assignment for this enemy.');
    }
    
    private function palette(int $id): string {
        $colors = $this->field('palettes');
        return "\x0F" . $colors[$id] . $colors[128 + $id] . $colors[256 + $id];
    }
    
    private function field(string $name): string {
        return $this->data[$name] ?? throw new RuntimeException("Missing battle graphics field '$name'.");
    }
}
