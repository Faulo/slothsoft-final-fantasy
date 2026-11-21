<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Exception;
use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Savegame\Editor;
use Slothsoft\Savegame\EditorConfig;
use Slothsoft\Savegame\Node\ArchiveParser\CopyArchiveBuilder;
use Slothsoft\Savegame\Node\FileContainer;
use SplFileInfo;

/** Renders the enemy graphics and palette assigned by the original battle formations. */
final readonly class EnemyGraphics {
    private function __construct(private FileContainer $data) {
    }
    
    /** @throws Exception */
    public static function fromFile(string $path): self {
        $directory = temp_dir('final-fantasy-battle-graphics');
        if (! @copy($path, $directory . '/game.nes')) {
            throw new RuntimeException('Could not prepare the battle graphics source.');
        }
        $config = new EditorConfig(
            new SplFileInfo($directory),
            new SplFileInfo($directory),
            new SplFileInfo($directory),
            new SplFileInfo(dirname(__DIR__, 2) . '/assets/i/savegame/battle-graphics.xml'),
            ['NES' => new NesArchiveExtractor()],
            ['NES' => new CopyArchiveBuilder()]
        );
        $archive = (new Editor($config))->loadArchive('game.nes', true);
        return new self($archive->getFileNodeByName('1'));
    }
    
    public function getSprite(int $enemy): string {
        if ($enemy < 0 || $enemy > 127) {
            throw new InvalidArgumentException('Choose an enemy ID from 0 to 127.');
        }
        [$formation, $slot] = $this->findFormation($enemy);
        $type = ord($formation[0]) >> 4;
        $page = substr($this->data->getValueByName('battle-tiles')->getRawValue(), (ord($formation[0]) & 15) * 0x800, 0x800);
        $palettes = $this->data->getValueByName('palettes')->getRawValue();
        if ($type >= 3) {
            $bossPalettes = substr($palettes, ord($formation[10]) * 4, 4) . substr($palettes, ord($formation[11]) * 4, 4);
            // The attribute block starts at nametable (0, 4). Fiends start at (4, 8), and Chaos starts at (2, 6).
            if ($type === 3) {
                $layout = substr($this->data->getValueByName('fiend-layouts')->getRawValue(), ord($formation[1]) * 0x50, 0x50);
                return self::bossSprite($page, $layout, $bossPalettes, 8, 8, 4);
            }
            $layout = $this->data->getValueByName('chaos-layout')->getRawValue();
            return self::bossSprite($page, $layout, $bossPalettes, 14, 12, 2);
        }
        
        $graphic = (ord($formation[1]) >> (2 * $slot)) & 3;
        // The third group in a mixed formation uses the second group's palette bit.
        $paletteBit = $type === 2 && $slot === 2 ? 6 : 7 - $slot;
        $paletteId = ord($formation[10 + ((ord($formation[13]) >> $paletteBit) & 1)]);
        $columns = ($graphic & 1) === 0 ? 4 : 6;
        $firstTile = ($columns === 4 ? [0x12, 0x22] : [0x32, 0x56])[$graphic >> 1];
        $tiles = substr($page, $firstTile * 16, $columns * $columns * 16);
        return NesSpriteSheet::toTileGrid($tiles, substr($palettes, $paletteId * 4, 4), $columns);
    }
    
    /** @return array{string, int} */
    private function findFormation(int $enemy): array {
        $formations = $this->data->getValueByName('formations')->getRawValue();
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
        return NesSpriteSheet::toTileGrid($tiles, $palettes, $columns, 0, $tilePalettes);
    }
}
