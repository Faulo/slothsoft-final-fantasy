<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use Closure;
use InvalidArgumentException;
use Composer\InstalledVersions;
use RuntimeException;
use Slothsoft\Core\IO\FileInfo;
use Slothsoft\Core\IO\FileInfoFactory;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\FinalFantasy\Nes\PrgArchiveExtractor;

/**
 * Finished, immutable files derived from a configured ROM, separately for each title.
 *
 * @internal
 */
final readonly class RomOutputCache {
    private const FORMAT_VERSION = 1;
    /**
     * Package files that can shape a title's output, relative to the package root.
     * %s is replaced by the title's directory names, for example I and i.
     */
    private const GENERATOR_INPUTS = ['src/*.php', 'src/Nes/*.php', 'src/%1$s/*.php', 'assets/%2$s/savegame/*.xml', 'assets/%2$s/xsl/*.xsl'];
    
    private string $bytes;
    
    private string $romHash;
    
    /** @param string $title "i" or "ii". */
    public function __construct(private string $title, private string $romPath) {
        if ($title !== 'i' && $title !== 'ii') {
            throw new InvalidArgumentException('Unsupported Final Fantasy title.');
        }
        clearstatcache(true, $romPath);
        $bytes = is_file($romPath) ? @file_get_contents($romPath, false, null, 0, PrgArchiveExtractor::MAX_ROM_SIZE + 1) : false;
        if ($bytes === false) {
            throw new RuntimeException('The Final Fantasy ' . strtoupper($title) . ' ROM is not configured or readable.');
        }
        $this->bytes = $bytes;
        $this->romHash = hash('sha256', $bytes);
    }
    
    public static function forConfiguredRom(string $title, ?string $version = null): self {
        return new self($title, Configuration::requireRomPath($title, $version));
    }
    
    /** @param Closure(string): string $generate Receives the configured ROM path. */
    public function get(string $fileName, Closure $generate): FileInfo {
        $directory = ServerEnvironment::getCacheDirectory() . '/slothsoft/final-fantasy/' . $this->title . '/outputs-v' . self::FORMAT_VERSION . '/' . $this->getFingerprint();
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
                PrgArchiveExtractor::extractPrg($this->bytes);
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
        $root = dirname(__DIR__);
        foreach (self::GENERATOR_INPUTS as $pattern) {
            $inputs = glob($root . '/' . sprintf($pattern, strtoupper($this->title), $this->title));
            if ($inputs === false) {
                throw new RuntimeException('Could not list the ROM output cache dependencies.');
            }
            sort($inputs);
            foreach ($inputs as $input) {
                $digest = @hash_file('sha256', $input);
                if ($digest === false) {
                    throw new RuntimeException('Could not read the ROM output cache dependencies.');
                }
                hash_update($hash, substr($input, strlen($root)) . "\0" . $digest);
            }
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
