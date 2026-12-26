<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\FileSystem;
use Slothsoft\Savegame\Node\ArchiveParser\ArchiveExtractorInterface;
use SplFileInfo;

/** Decodes iNES containers with the Final Fantasy I US PRG layout. */
final class NesArchiveExtractor implements ArchiveExtractorInterface {
    public const US_PRG_SHA256 = 'fa456d852372173ea31b192459ba1a2026f779df67793327ba6e132476c1d034';
    public const MAX_ROM_SIZE = 16 + 512 + 0x40000;
    
    public function extractArchive(SplFileInfo $archivePath, SplFileInfo $targetDirectory): bool {
        $prg = $this->readPrg($archivePath);
        FileSystem::ensureDirectory((string) $targetDirectory);
        return file_put_contents($targetDirectory . '/1', $prg) === strlen($prg);
    }
    
    public function readPrg(SplFileInfo $source): string {
        $contents = @file_get_contents($source->getPathname(), false, null, 0, self::MAX_ROM_SIZE + 1);
        if ($contents === false) {
            throw new RuntimeException('Could not read the configured Final Fantasy ROM.');
        }
        return self::extractPrg($contents);
    }
    
    public static function extractPrg(string $contents): string {
        if (strlen($contents) < 16 || ! str_starts_with($contents, "NES\x1A")) {
            throw new InvalidArgumentException('Expected an iNES Final Fantasy US ROM.');
        }
        $flags6 = ord($contents[6]);
        $headerSize = 16 + (($flags6 & 4) !== 0 ? 512 : 0);
        if (ord($contents[4]) !== 16 || ord($contents[5]) !== 0 || strlen($contents) !== $headerSize + 0x40000) {
            throw new InvalidArgumentException('Expected a 256 KiB Final Fantasy I PRG with no CHR ROM.');
        }
        $prg = substr($contents, $headerSize);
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
        return $prg;
    }
}
