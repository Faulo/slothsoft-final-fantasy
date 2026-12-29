<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use Slothsoft\FinalFantasy\Nes\PrgArchiveExtractor;

/**
 * Decodes iNES containers with the Final Fantasy I US PRG layout.
 *
 * @internal
 */
final class NesArchiveExtractor extends PrgArchiveExtractor {
    public const US_PRG_SHA256 = 'fa456d852372173ea31b192459ba1a2026f779df67793327ba6e132476c1d034';
    
    protected static function validatePrg(string $prg): void {
        // Check the two name banks used by the US layout in assets/i/savegame/rom.xml.
        foreach ([[0x2B700 + 28 * 2, 40, 0x20000], [0x2D4E0, 128, 0x24000]] as [$table, $count, $bank]) {
            $text = substr($prg, $bank + 0x8000, 0x4000);
            for ($entry = 0; $entry < $count; $entry++) {
                $offset = $table + 2 * $entry;
                $pointer = ord($prg[$offset]) | (ord($prg[$offset + 1]) << 8);
                if ($pointer < 0x8000 || $pointer >= 0xC000 || strpos($text, "\0", $pointer - 0x8000) === false) {
                    throw new InvalidArgumentException('The ROM does not use the supported Final Fantasy I name-table layout.');
                }
            }
        }
    }
}
