<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use RuntimeException;

/**
 * Expands the ROM's compressed text and maps menu tile IDs to Unicode.
 *
 * @internal
 */
final readonly class TextCodec {
    private const FIRST_PAIR = 0x3B;
    private const LAST_PAIR = 0x6D;
    private const PRIVATE_USE_BASE = 0xE000;
    private const LETTERS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    private const PUNCTUATION = [
        0xBE => '"', 0xBF => ',', 0xC0 => '.', 0xC1 => ':', 0xC2 => '-', 0xC3 => '…',
        0xC4 => '!', 0xC5 => '?', 0xC6 => '%', 0xC7 => 'ᴍ', 0xC8 => 'ʜ', 0xC9 => 'ᴘ', 0xFF => ' ',
    ];
    
    public function __construct(private string $firstTiles, private string $secondTiles) {
        $count = self::LAST_PAIR - self::FIRST_PAIR + 1;
        if (strlen($firstTiles) !== $count || strlen($secondTiles) !== $count) {
            throw new RuntimeException('The Final Fantasy II text expansion tables are incomplete.');
        }
    }
    
    public function decode(string $bytes): string {
        $name = '';
        foreach (str_split($bytes) as $byte) {
            $code = ord($byte);
            if ($code >= self::FIRST_PAIR && $code <= self::LAST_PAIR) {
                $index = $code - self::FIRST_PAIR;
                $name .= self::decodeTile(ord($this->firstTiles[$index]));
                $name .= self::decodeTile(ord($this->secondTiles[$index]));
            } else {
                $name .= self::decodeTile($code);
            }
        }
        return trim($name);
    }
    
    private static function decodeTile(int $tile): string {
        if ($tile >= 0x80 && $tile <= 0xBD) {
            return self::LETTERS[$tile - 0x80];
        }
        return self::PUNCTUATION[$tile] ?? ($tile >= Catalog::FIRST_MENU_TILE ? mb_chr(self::PRIVATE_USE_BASE + $tile, 'UTF-8') : '�');
    }
    
    /** @return array<int, int> */
    public static function privateFontCharacterMap(): array {
        $known = self::PUNCTUATION + array_fill_keys(range(0x80, 0xBD), true);
        $map = [];
        for ($tile = Catalog::FIRST_MENU_TILE; $tile <= Catalog::LAST_MENU_TILE; $tile++) {
            if (! isset($known[$tile])) {
                $map[self::PRIVATE_USE_BASE + $tile] = $tile;
            }
        }
        return $map;
    }
    
    /** @return array<int, int> */
    public static function fontCharacterMap(): array {
        $map = [];
        foreach (str_split(self::LETTERS) as $index => $character) {
            $map[ord($character)] = 0x80 + $index;
        }
        foreach (self::PUNCTUATION as $tile => $character) {
            $map[mb_ord($character, 'UTF-8')] = $tile;
        }
        return $map + self::privateFontCharacterMap();
    }
}
