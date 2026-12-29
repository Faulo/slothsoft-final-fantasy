<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use Closure;
use Composer\InstalledVersions;
use RuntimeException;
use Slothsoft\Core\IO\FileInfo;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\FinalFantasy\Configuration;

/**
 * Finished, immutable files derived from the configured ROM.
 *
 * @internal
 */
final readonly class RomOutputCache {
    private const FORMAT_VERSION = 1;
    private const GENERATOR_INPUTS = [
        'assets/i/savegame/rom.xml', 'assets/i/savegame/battle-graphics.xml', 'assets/i/xsl/data.xsl',
        'src/I/Catalog.php', 'src/I/EnemyGraphics.php', 'src/I/GameData.php', 'src/I/ItemSources.php',
        'src/I/MapGraphics.php', 'src/I/MenuFont.php', 'src/I/NesArchiveExtractor.php', 'src/I/NesSpriteSheet.php',
        'src/I/SpellEffects.php', 'src/I/TextCodec.php', 'src/Configuration.php', 'src/Nes/IndexedPng.php', 'src/Nes/PrgArchiveExtractor.php',
        'src/Nes/MapRenderer.php', 'src/Nes/TileSheet.php', 'src/Nes/TrueTypeFont.php', 'src/XmlElements.php'
    ];
    
    private string $bytes;
    
    private string $romHash;
    
    public function __construct(private string $romPath) {
        clearstatcache(true, $romPath);
        $bytes = is_file($romPath) ? @file_get_contents($romPath, false, null, 0, NesArchiveExtractor::MAX_ROM_SIZE + 1) : false;
        if ($bytes === false) {
            throw new RuntimeException('The Final Fantasy US ROM is not configured or readable.');
        }
        $this->bytes = $bytes;
        $this->romHash = hash('sha256', $bytes);
    }
    
    public static function forConfiguredRom(?string $version = null): self {
        $path = Configuration::getRomPath('i', $version);
        if ($path === null) {
            throw new RuntimeException('The Final Fantasy US ROM is not configured or readable.');
        }
        return new self($path);
    }
    
    /** @param Closure(string): string $generate Receives the configured ROM path. */
    public function get(string $fileName, Closure $generate): FileInfo {
        $directory = ServerEnvironment::getCacheDirectory() . '/slothsoft/final-fantasy/i/outputs-v' . self::FORMAT_VERSION . '/' . $this->getFingerprint();
        $target = $directory . '/' . $fileName;
        if (self::isPublished($target)) {
            return FileInfoFactory::createFromPath($target);
        }
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the ROM output cache.');
        }
        $lock = @fopen($target . '.lock', 'cb');
        if ($lock === false) {
            throw new RuntimeException('Could not open the ROM output cache lock.');
        }
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not acquire the ROM output cache lock.');
            }
            if (! self::isPublished($target)) {
                // A hit already proves these exact source bytes passed ROM validation.
                NesArchiveExtractor::extractPrg($this->bytes);
                $contents = $generate($this->romPath);
                if (@hash_file('sha256', $this->romPath) !== $this->romHash) {
                    throw new RuntimeException('The Final Fantasy ROM changed during generation.');
                }
                self::publish($target, $contents);
            }
        } finally {
            fclose($lock);
        }
        return FileInfoFactory::createFromPath($target);
    }
    
    private function getFingerprint(): string {
        $hash = hash_init('sha256');
        hash_update($hash, serialize([
            $this->romHash,
            InstalledVersions::getReference('slothsoft/final-fantasy'),
            InstalledVersions::getReference('slothsoft/savegame'),
            InstalledVersions::getReference('slothsoft/core'),
            LIBXSLT_DOTTED_VERSION,
            ZLIB_VERSION
        ]));
        $root = dirname(__DIR__, 2);
        foreach (self::GENERATOR_INPUTS as $input) {
            $digest = @hash_file('sha256', $root . '/' . $input);
            if ($digest === false) {
                throw new RuntimeException('Could not read the ROM output cache dependencies.');
            }
            hash_update($hash, $digest);
        }
        return hash_final($hash);
    }
    
    /** @phpstan-impure Another request can publish the file between calls. */
    private static function isPublished(string $path): bool {
        clearstatcache(true, $path);
        return is_file($path) && is_readable($path) && @filesize($path) > 0;
    }
    
    private static function publish(string $target, string $contents): void {
        $temporary = $target . '-' . bin2hex(random_bytes(8)) . '.tmp';
        try {
            if ($contents === '' || @file_put_contents($temporary, $contents) !== strlen($contents) || ! @rename($temporary, $target)) {
                throw new RuntimeException('Could not publish the ROM output.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
