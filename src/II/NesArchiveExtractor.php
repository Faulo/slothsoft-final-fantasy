<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\FileSystem;
use Slothsoft\Savegame\Node\ArchiveParser\ArchiveExtractorInterface;
use SplFileInfo;

final class NesArchiveExtractor implements ArchiveExtractorInterface {
    public function readPrg(SplFileInfo $source): string {
        $rom = @file_get_contents($source->getPathname(), false, null, 0, 16 + 512 + 0x40000 + 1);
        if ($rom === false || strlen($rom) < 16 || ! str_starts_with($rom, "NES\x1a")) {
            throw new RuntimeException('Expected a readable Final Fantasy II NES ROM.');
        }
        $flags = ord($rom[6]);
        $header = 16 + (($flags & 4) !== 0 ? 512 : 0);
        // The manifests use offsets in the flat PRG, independent of how the mapper exposes banks.
        if (ord($rom[4]) !== 16 || ord($rom[5]) !== 0 || strlen($rom) !== $header + 0x40000) {
            throw new InvalidArgumentException('Unexpected Final Fantasy II NES container.');
        }
        return substr($rom, $header);
    }
    
    public function extractArchive(SplFileInfo $archivePath, SplFileInfo $targetDirectory): bool {
        $prg = $this->readPrg($archivePath);
        FileSystem::ensureDirectory($targetDirectory->getPathname());
        return file_put_contents($targetDirectory . '/1', $prg) === strlen($prg);
    }
}
