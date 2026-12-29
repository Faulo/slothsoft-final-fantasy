<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;

/** Converts NES menu tiles to TrueType outlines with optional color layers.
 * @see https://learn.microsoft.com/en-us/typography/opentype/spec/otff
 */
final class MenuFont {
    private const EMPTY_MASK = "\0\0\0\0\0\0\0\0";
    
    /** PostScript names allow at most 63 printable ASCII characters without delimiters. */
    private const POSTSCRIPT_NAME_LENGTH = 63;
    
    public static function toTrueType(string $tiles, ?string $version = null): string {
        return self::encode($tiles, TextCodec::getFontCharacterMap(), self::family('I', $version));
    }
    
    /**
     * Names a game's menu font after its ROM alias, as in the package stylesheets.
     *
     * @param string $game Roman numeral of the game, such as "I" or "II".
     * @param ?string $version Host-defined ROM alias, or null for the unnamed Final Fantasy I ROM.
     */
    public static function family(string $game, ?string $version): string {
        return $version === null ? "Final Fantasy $game" : "Final Fantasy $game $version";
    }
    
    /**
     * @param array<int, int> $characterMap Unicode code points mapped to NES tile IDs.
     * @param bool $includeSecondaryInk Include palette index 1 along with index 3.
     * @param list<int> $colorTiles Tile IDs eligible for foreground and shade layers.
     */
    public static function encode(string $tiles, array $characterMap, string $family, int $firstTile = 0x80, bool $includeSecondaryInk = false, array $colorTiles = []): string {
        $tileCount = 0x100 - $firstTile;
        if ($firstTile < 0 || $tileCount < 1 || strlen($tiles) !== $tileCount * 16) {
            throw new InvalidArgumentException('The menu font requires complete NES tile data through tile FF.');
        }
        $mappedTiles = array_fill_keys($characterMap, true);
        $colorTiles = array_fill_keys($colorTiles, true);
        $glyphCount = $tileCount + 1;
        $extraGlyphs = [];
        $baseRecords = $layerRecords = '';
        $glyf = '';
        $loca = pack('N', 0); // Glyph zero is the empty .notdef glyph.
        $hmtx = pack('nn', 1024, 0);
        for ($tile = 0; $tile < $tileCount; $tile++) {
            $loca .= pack('N', strlen($glyf));
            if (! isset($mappedTiles[$firstTile + $tile])) {
                $hmtx .= pack('nn', 1024, 0);
                continue;
            }
            $low = substr($tiles, $tile * 16, 8);
            $high = substr($tiles, $tile * 16 + 8, 8);
            $primary = $low & $high;
            $ink = $includeSecondaryInk ? $low : $primary;
            if (isset($colorTiles[$firstTile + $tile])) {
                // The low plane keeps palette indices 1 and 3. Indices 0 and 2 are transparent.
                $ink = $low;
                $shade = $low ^ $primary;
                if ($shade !== self::EMPTY_MASK) {
                    // Use separate glyph IDs for the layers so Firefox paints each one once.
                    $firstLayer = count($extraGlyphs);
                    $baseRecords .= pack('n3', $tile + 1, $firstLayer, 2);
                    $layerRecords .= pack('n4', $glyphCount + $firstLayer, 0xFFFF, $glyphCount + $firstLayer + 1, 0);
                    $extraGlyphs[] = self::outline($ink);
                    $extraGlyphs[] = self::outline($shade);
                }
            }
            $glyph = self::outline($ink);
            $hmtx .= pack('nn', 1024, $glyph['left']);
            $glyf .= $glyph['outline'];
        }
        foreach ($extraGlyphs as $glyph) {
            $loca .= pack('N', strlen($glyf));
            $hmtx .= pack('nn', 1024, $glyph['left']);
            $glyf .= $glyph['outline'];
        }
        $glyphCount += count($extraGlyphs);
        $loca .= pack('N', strlen($glyf));
        $tables = [
            'head' => pack('N4n2', 0x10000, 0x10000, 0, 0x5F0F3CF5, 3, 1024)
                . str_repeat("\0", 16) . pack('n9', 0, 0, 1024, 1024, 0, 8, 2, 1, 0),
            'hhea' => pack('Nn*', 0x10000, 1024, 0, 0, 1024, 0, 0, 1024, 1, 0, 0, 0, 0, 0, 0, 0, $glyphCount),
            'maxp' => pack('Nn*', 0x10000, $glyphCount, 256, 64, 0, 0, 2, 0, 0, 0, 0, $baseRecords !== '' ? 2 : 0, 0, 0, 0),
            'OS/2' => pack('n*', 0, 1024, 400, 5, 0, 512, 512, 0, 128, 512, 512, 0, 512, 64, 512, 0)
                . str_repeat("\0", 10) . pack('N4', 1, 0x12004000, 0, 0) . 'SLOT'
                . pack('n*', 64, 32, 0xFFFF, 1024, 0, 0, 1024, 0),
            'name' => self::names($family),
            'cmap' => self::characterMap($characterMap, $firstTile - 1),
            'post' => pack('N2n2N5', 0x30000, 0, 0, 64, 1, 0, 0, 0, 0),
            'loca' => $loca, 'glyf' => $glyf, 'hmtx' => $hmtx
        ];
        if ($baseRecords !== '') {
            $tables['COLR'] = pack('n2N2n', 0, intdiv(strlen($baseRecords), 6), 14, 14 + strlen($baseRecords), count($extraGlyphs))
                . $baseRecords . $layerRecords;
            $tables['CPAL'] = pack('n4NnC4', 0, 1, 1, 1, 14, 0, 0, 0, 0, 128);
            // Preserve the pixel grid in rasterizers that honor grid-fitting settings.
            $tables['gasp'] = pack('n4', 0, 1, 0xFFFF, 0x0002);
            // Disable dropout control and grid-fitting with SCANCTRL and INSTCTRL.
            $tables['prep'] = "\xB8\x00\x00\x85\xB1\x01\x01\x8E";
        }
        ksort($tables);
        $tableCount = count($tables);
        $entrySelector = (int) floor(log($tableCount, 2));
        $searchRange = 16 * (1 << $entrySelector);
        $header = pack('Nn4', 0x10000, $tableCount, $searchRange, $entrySelector, 16 * $tableCount - $searchRange);
        $directorySize = 12 + 16 * $tableCount;
        $body = '';
        $headOffset = 0;
        foreach ($tables as $tag => $data) {
            $offset = $directorySize + strlen($body);
            if ($tag === 'head') {
                $headOffset = $offset;
            }
            $header .= $tag . pack('N3', self::checksum($data), $offset, strlen($data));
            $body .= self::pad($data);
        }
        $font = $header . $body;
        return substr_replace($font, pack('N', (0xB1B0AFBA - self::checksum($font)) & 0xFFFFFFFF), $headOffset + 8, 4);
    }
    
    /** @return array{outline: string, left: int} */
    private static function outline(string $rows): array {
        $points = [];
        for ($y = 0; $y < 8; $y++) {
            $ink = ord($rows[$y]);
            for ($x = 0; $x < 8; $x++) {
                if (($ink & (0x80 >> $x)) === 0) {
                    continue;
                }
                $left = $x * 128;
                while ($x < 7 && ($ink & (0x80 >> ($x + 1))) !== 0) {
                    $x++;
                }
                $right = ($x + 1) * 128;
                $bottom = (7 - $y) * 128;
                array_push($points, [$left, $bottom], [$left, $bottom + 128], [$right, $bottom + 128], [$right, $bottom]);
            }
        }
        if (! $points) {
            return ['outline' => '', 'left' => 0];
        }
        $xmin = min(array_column($points, 0));
        $count = count($points);
        $outline = pack('n5', intdiv($count, 4), $xmin, min(array_column($points, 1)), max(array_column($points, 0)), max(array_column($points, 1)));
        for ($end = 3; $end < $count; $end += 4) {
            $outline .= pack('n', $end);
        }
        $outline .= pack('n', 0) . str_repeat("\x01", $count);
        foreach ([0, 1] as $axis) {
            $previous = 0;
            foreach ($points as $point) {
                $outline .= pack('n', ($point[$axis] - $previous) & 0xFFFF);
                $previous = $point[$axis];
            }
        }
        return ['outline' => self::pad($outline), 'left' => $xmin];
    }
    
    /** @param array<int, int> $map */
    private static function characterMap(array $map, int $tileBeforeFont): string {
        ksort($map);
        // Format 4 is limited to the BMP. Keep it for existing Unicode clients.
        $bmp = array_filter($map, static fn(int $code): bool => $code < 0xFFFF, ARRAY_FILTER_USE_KEY);
        $bmp[0xFFFF] = $tileBeforeFont; // Sentinel maps to missing glyph zero.
        $count = count($bmp);
        $power = (int) floor(log($count, 2));
        $ends = $starts = $deltas = '';
        foreach ($bmp as $code => $tile) {
            $ends .= pack('n', $code);
            $starts .= pack('n', $code);
            $deltas .= pack('n', ($tile - $tileBeforeFont - $code) & 0xFFFF);
        }
        $subtable = pack('n7', 4, 16 + 8 * $count, 0, 2 * $count, 2 * (1 << $power), $power, 2 * $count - 2 * (1 << $power))
            . $ends . pack('n', 0) . $starts . $deltas . str_repeat("\0", 2 * $count);
        // Format 12 contains the complete repertoire, including supplementary-plane emoji.
        $groups = '';
        foreach ($map as $code => $tile) {
            $groups .= pack('N3', $code, $code, $tile - $tileBeforeFont);
        }
        $full = pack('n2N3', 12, 0, 16 + strlen($groups), 0, count($map)) . $groups;
        $fullOffset = 36 + strlen($subtable);
        return pack('n2', 0, 4)
            . pack('n2N', 0, 3, 36) . pack('n2N', 0, 4, $fullOffset)
            . pack('n2N', 3, 1, 36) . pack('n2N', 3, 10, $fullOffset)
            . $subtable . $full;
    }
    
    private static function names(string $family): string {
        $postScriptName = self::postScriptName($family);
        $names = [1 => $family, 2 => 'Regular', 3 => "Slothsoft-$postScriptName-ROM-1", 4 => $family, 5 => 'Version 1.0', 6 => $postScriptName];
        $records = $strings = '';
        foreach ($names as $id => $name) {
            $encoded = mb_convert_encoding($name, 'UTF-16BE', 'UTF-8');
            $records .= pack('n6', 3, 1, 0x409, $id, strlen($encoded), strlen($strings));
            $strings .= $encoded;
        }
        return pack('n3', 0, count($names), 6 + 12 * count($names)) . $records . $strings;
    }
    
    private static function postScriptName(string $family): string {
        $compact = str_replace(' ', '', $family);
        $name = (string) preg_replace('/[^!-~]|[\[\](){}<>\/%]/', '', $compact);
        if ($name === $compact && strlen($name) <= self::POSTSCRIPT_NAME_LENGTH) {
            return $name;
        }
        // Keep names unique when an alias uses characters that PostScript names cannot contain.
        $suffix = '-' . substr(hash('sha256', $family), 0, 8);
        return substr($name, 0, self::POSTSCRIPT_NAME_LENGTH - strlen($suffix)) . $suffix;
    }
    
    private static function pad(string $data): string {
        return $data . str_repeat("\0", (4 - strlen($data) % 4) % 4);
    }
    
    private static function checksum(string $data): int {
        $sum = 0;
        foreach (unpack('N*', self::pad($data)) ?: [] as $word) {
            $sum = ($sum + $word) & 0xFFFFFFFF;
        }
        return $sum;
    }
}
