<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\DOMHelper;
use Slothsoft\FinalFantasy\Nes\TileSheet;
use Slothsoft\Savegame\Build\ReadOnlyDataset;
use SplFileInfo;

/**
 * Renders the enemy graphics and palette assigned by the original battle formations.
 *
 * @internal
 */
final readonly class EnemyGraphics {
    /** @param array<string, string> $data */
    private function __construct(private array $data) {
    }
    
    /** @throws Exception */
    public static function fromFile(string $path): self {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Could not prepare the battle graphics source.');
        }
        $dataset = ReadOnlyDataset::fromFile(new SplFileInfo(dirname(__DIR__, 2) . '/assets/i/savegame/battle-graphics.xml'),
            'game.nes', new SplFileInfo($path), 'NES', new NesArchiveExtractor());
        $document = new DOMDocument();
        if (! $document->loadXML(implode('', iterator_to_array($dataset->toChunks(), false)))) {
            throw new RuntimeException('Could not read the battle graphics dataset.');
        }
        $data = [];
        foreach ($document->getElementsByTagNameNS(DOMHelper::NS_SAVEGAME_EDITOR, 'binary') as $field) {
            $bytes = hex2bin(str_replace(' ', '', trim($field->getAttribute('value'))));
            if ($bytes === false) {
                throw new RuntimeException('Invalid battle graphics data.');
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
        $type = ord($formation[0]) >> 4;
        $page = substr($this->readField('battle-tiles'), (ord($formation[0]) & 15) * 0x800, 0x800);
        $palettes = $this->readField('palettes');
        if ($type >= 3) {
            $bossPalettes = substr($palettes, ord($formation[10]) * 4, 4) . substr($palettes, ord($formation[11]) * 4, 4);
            // The attribute block starts at nametable (0, 4). Fiends start at (4, 8), and Chaos starts at (2, 6).
            if ($type === 3) {
                $layout = substr($this->readField('fiend-layouts'), ord($formation[1]) * 0x50, 0x50);
                return self::bossSprite($page, $layout, $bossPalettes, 8, 8, 4);
            }
            $layout = $this->readField('chaos-layout');
            return self::bossSprite($page, $layout, $bossPalettes, 14, 12, 2);
        }
        
        $graphic = (ord($formation[1]) >> (2 * $slot)) & 3;
        // The third group in a mixed formation uses the second group's palette bit.
        $paletteBit = $type === 2 && $slot === 2 ? 6 : 7 - $slot;
        $paletteId = ord($formation[10 + ((ord($formation[13]) >> $paletteBit) & 1)]);
        $columns = ($graphic & 1) === 0 ? 4 : 6;
        $firstTile = ($columns === 4 ? [0x12, 0x22] : [0x32, 0x56])[$graphic >> 1];
        $tiles = substr($page, $firstTile * 16, $columns * $columns * 16);
        return TileSheet::toTileGrid($tiles, substr($palettes, $paletteId * 4, 4), $columns);
    }
    
    /** @return array{string, int} */
    private function findFormation(int $enemy): array {
        $formations = $this->readField('formations');
        foreach (str_split($formations, 16) as $formation) {
            if ((ord($formation[0]) >> 4) >= 3) {
                if (ord($formation[2]) === $enemy) {
                    return [$formation, 0];
                }
                continue;
            }
            for ($slot = 0; $slot < 4; $slot++) {
                $maxA = ord($formation[6 + $slot]) & 15;
                $maxB = $slot < 2 ? ord($formation[14 + $slot]) & 15 : 0;
                if (ord($formation[2 + $slot]) === $enemy && ($maxA !== 0 || $maxB !== 0)) {
                    return [$formation, $slot];
                }
            }
        }
        throw new RuntimeException('The ROM has no battle graphics assignment for this enemy.');
    }
    
    private function readField(string $name): string {
        return $this->data[$name] ?? throw new RuntimeException("Missing battle graphics field '$name'.");
    }
    
    private static function bossSprite(string $page, string $layout, string $palettes, int $columns, int $rows, int $origin): string {
        $count = $columns * $rows;
        $attributes = substr($layout, $count);
        $tiles = '';
        $tilePalettes = '';
        for ($index = 0; $index < $count; $index++) {
            $tile = ord($layout[$index]);
            if ($tile === 0) {
                $tiles .= str_repeat("\0", 16);
                $tilePalettes .= "\0";
                continue;
            }
            $x = $index % $columns + $origin;
            $y = intdiv($index, $columns) + $origin;
            $attribute = ord($attributes[intdiv($y, 4) * 4 + intdiv($x, 4)]);
            $shift = ($y & 2) * 2 + ($x & 2);
            $palette = ($attribute >> $shift) & 3;
            $tiles .= substr($page, $tile * 16, 16);
            $tilePalettes .= chr($palette - 1); // Boss art uses PPU background palette slots 1 and 2.
        }
        return TileSheet::toTileGrid($tiles, $palettes, $columns, 0, $tilePalettes);
    }
}
