<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\FileSystem;
use Slothsoft\Savegame\Node\ArchiveParser\ArchiveExtractorInterface;
use SplFileInfo;

/**
 * Reads the flat 256 KiB PRG of an iNES ROM without CHR ROM, as used by Final Fantasy I and II.
 * Savegame manifests address the PRG directly, independent of how the mapper exposes its banks.
 *
 * @internal
 */
class PrgArchiveExtractor implements ArchiveExtractorInterface {
    public const PRG_SIZE = 0x40000;
    
    /** iNES header, optional 512-byte trainer and PRG. */
    public const MAX_ROM_SIZE = 16 + 512 + self::PRG_SIZE;
    
    public function extractArchive(SplFileInfo $archivePath, SplFileInfo $targetDirectory): bool {
        $prg = $this->readPrg($archivePath);
        FileSystem::ensureDirectory($targetDirectory->getPathname());
        return file_put_contents($targetDirectory . '/1', $prg) === strlen($prg);
    }
    
    public function readPrg(SplFileInfo $source): string {
        $contents = @file_get_contents($source->getPathname(), false, null, 0, self::MAX_ROM_SIZE + 1);
        if ($contents === false) {
            throw new RuntimeException('Could not read the configured Final Fantasy ROM.');
        }
        return static::extractPrg($contents);
    }
    
    public static function extractPrg(string $contents): string {
        if (strlen($contents) < 16 || ! str_starts_with($contents, "NES\x1A")) {
            throw new InvalidArgumentException('Expected an iNES Final Fantasy ROM.');
        }
        $headerSize = 16 + ((ord($contents[6]) & 4) !== 0 ? 512 : 0);
        if (ord($contents[4]) !== 16 || ord($contents[5]) !== 0 || strlen($contents) !== $headerSize + self::PRG_SIZE) {
            throw new InvalidArgumentException('Expected a 256 KiB Final Fantasy PRG with no CHR ROM.');
        }
        $prg = substr($contents, $headerSize);
        static::validatePrg($prg);
        return $prg;
    }
    
    /** Throws InvalidArgumentException when the PRG does not have a game's expected layout. */
    protected static function validatePrg(string $prg): void {
    }
}
