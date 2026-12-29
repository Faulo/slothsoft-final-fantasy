<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use InvalidArgumentException;
use RuntimeException;

/**
 * Writes indexed PNGs whose palette entries are NES hardware color indices.
 *
 * @internal
 */
final class IndexedPng {
    // Conventional 2C02 RGB approximation. The ROM stores hardware color indices,
    // not RGB values; composite NES colors vary with the display and decoder.
    private const RGB = [
        0x7C7C7C, 0x0000FC, 0x0000BC, 0x4428BC, 0x940084, 0xA80020, 0xA81000, 0x881400,
        0x503000, 0x007800, 0x006800, 0x005800, 0x004058, 0x000000, 0x000000, 0x000000,
        0xBCBCBC, 0x0078F8, 0x0058F8, 0x6844FC, 0xD800CC, 0xE40058, 0xF83800, 0xE45C10,
        0xAC7C00, 0x00B800, 0x00A800, 0x00A844, 0x008888, 0x000000, 0x000000, 0x000000,
        0xF8F8F8, 0x3CBCFC, 0x6888FC, 0x9878F8, 0xF878F8, 0xF85898, 0xF87858, 0xFCA044,
        0xF8B800, 0xB8F818, 0x58D854, 0x58F898, 0x00E8D8, 0x787878, 0x000000, 0x000000,
        0xFCFCFC, 0xA4E4FC, 0xB8B8F8, 0xD8B8F8, 0xF8B8F8, 0xF8A4C0, 0xF0D0B0, 0xFCE0A8,
        0xF8D878, 0xD8F878, 0xB8F8B8, 0xB8F8D8, 0x00FCFC, 0xF8D8F8, 0x000000, 0x000000
    ];
    
    /** Encode filtered, eight-bit indexed scanlines using NES hardware colors. */
    public static function encode(int $width, int $height, string $scanlines, string $palette, ?int $transparent = null): string {
        if ($width < 1 || $height < 1 || strlen($scanlines) !== ($width + 1) * $height
            || strlen($palette) < 1 || strlen($palette) > 256
            || ($transparent !== null && ($transparent < 0 || $transparent >= strlen($palette)))) {
            throw new InvalidArgumentException('Invalid indexed PNG dimensions or palette.');
        }
        $colors = '';
        for ($index = 0; $index < strlen($palette); $index++) {
            $colors .= substr(pack('N', self::RGB[ord($palette[$index]) & 0x3F]), 1);
        }
        $compressed = gzcompress($scanlines, 9);
        if ($compressed === false) {
            throw new RuntimeException('Could not encode the NES graphics PNG.');
        }
        $alpha = '';
        if ($transparent !== null) {
            $alpha = str_repeat("\xFF", strlen($palette));
            $alpha[$transparent] = "\0";
        }
        return "\x89PNG\r\n\x1A\n"
            . self::chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 3, 0, 0, 0))
            . self::chunk('PLTE', $colors)
            . ($alpha === '' ? '' : self::chunk('tRNS', $alpha))
            . self::chunk('IDAT', $compressed)
            . self::chunk('IEND', '');
    }
    
    private static function chunk(string $type, string $data): string {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }
}
