<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\ServerEnvironment;
use Slothsoft\Farah\Module\Module;
use Slothsoft\FinalFantasy\Nes\PrgArchiveExtractor;
use ZipArchive;

/**
 * Host applications supply private game files; the module ships no game binaries.
 * This is the package's public PHP API. All other classes are internal.
 */
final class Configuration {
    /** @var array<string, ?string> Explicit nulls clear YAML settings. */
    private static array $romPaths = [];
    
    /** @var array<string, ?string> */
    private static array $defaultRomVersions = [];
    
    /** Accept a plain ROM or a ZIP containing exactly one .nes file. */
    public static function setRomPath(string $title, ?string $path, ?string $version = null): void {
        $key = self::romKey($title, $version);
        if ($path === null) {
            self::$romPaths[$key] = null;
        } elseif ($path === '') {
            throw new InvalidArgumentException('The ROM path must not be empty. Use null to clear it.');
        } else {
            self::$romPaths[$key] = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'zip'
                ? self::unpackRom($path, $title) : $path;
        }
    }
    
    /** Return the plain ROM path, using a cached copy for ZIP sources. */
    public static function getRomPath(string $title, ?string $version = null): ?string {
        self::loadSettings();
        if ($title === 'i' && $version === null && ! array_key_exists('i', self::$romPaths)) {
            $version = self::$defaultRomVersions['i'] ?? null;
        }
        $key = self::romKey($title, $version);
        $path = self::$romPaths[$key] ?? null;
        if ($path !== null && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'zip') {
            try {
                self::$romPaths[$key] = self::unpackRom($path, $title);
            } catch (InvalidArgumentException|RuntimeException $exception) {
                error_log("Final Fantasy $key: " . $exception->getMessage());
                self::$romPaths[$key] = null;
            }
        }
        return self::$romPaths[$key] ?? null;
    }
    
    /**
     * Path of a configured, readable ROM.
     *
     * @param ?string $version ROM alias, or null for the unnamed Final Fantasy I ROM.
     * @throws RuntimeException When no readable ROM is configured for the title and alias.
     */
    public static function requireRomPath(string $title, ?string $version = null): string {
        $path = $version === null && $title !== 'i' ? null : self::getRomPath($title, $version);
        if ($path === null || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The Final Fantasy ' . strtoupper($title) . ' ROM is not configured or readable.');
        }
        return $path;
    }
    
    /** Select a host-configured alias for requests without a version. */
    public static function setDefaultRomVersion(?string $version, string $title = 'ii'): void {
        self::romKey($title, $version ?? 'default');
        self::$defaultRomVersions[$title] = $version;
    }
    
    /**
     * Font family of a title's menu font, as declared by the package stylesheets.
     *
     * @param ?string $version ROM alias, or null for the unnamed Final Fantasy I ROM.
     */
    public static function getFontFamily(string $title, ?string $version): string {
        self::romKey($title, $version); // Rejects unsupported titles and aliases.
        $family = 'Final Fantasy ' . strtoupper($title);
        return $version === null ? $family : "$family $version";
    }
    
    public static function getDefaultRomVersion(string $title = 'ii'): ?string {
        self::loadSettings();
        return self::$defaultRomVersions[$title] ?? null;
    }
    
    /** @return list<string> Configured aliases for the given title. */
    public static function getRomVersions(string $title = 'ii'): array {
        self::loadSettings();
        $prefix = "$title/";
        $versions = [];
        foreach (self::$romPaths as $key => $path) {
            if ($path !== null && str_starts_with($key, $prefix)) {
                $versions[] = substr($key, strlen($prefix));
            }
        }
        return $versions;
    }
    
    public static function isValidRomVersion(string $version): bool {
        return preg_match('/\A[^\x00-\x1F\x7F\x{FFFE}\x{FFFF}]+\z/u', $version) === 1;
    }
    
    /** Wait until the host has registered its module and configured its data directory. */
    private static function loadSettings(): void {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        foreach (['i', 'ii'] as $title) {
            $settings = Module::getConfig("slothsoft.final-fantasy.$title");
            if (! is_array($settings['roms'] ?? null)) {
                throw new InvalidArgumentException("Expected a mapping of ROM aliases for Final Fantasy $title.");
            }
            $default = $settings['defaultVersion'] ?? null;
            if ($default !== null && ! is_string($default)) {
                throw new InvalidArgumentException("Expected a default ROM alias for Final Fantasy $title.");
            }
            if ($default !== null && ! array_key_exists($title, self::$defaultRomVersions)) {
                self::setDefaultRomVersion($default, $title);
            }
            foreach ($settings['roms'] as $alias => $filename) {
                $version = (string) $alias;
                $key = self::romKey($title, $version);
                if (array_key_exists($key, self::$romPaths)) {
                    continue;
                }
                if (! is_string($filename) || ! preg_match('~\A[^/\\\\:\x00]+\.(nes|zip)\z~i', $filename)) {
                    throw new InvalidArgumentException("Expected a private .nes or .zip filename for $key.");
                }
                $path = ServerEnvironment::getDataDirectory() . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . $filename;
                if (is_file($path) && is_readable($path)) {
                    self::$romPaths[$key] = $path;
                }
            }
        }
        $loaded = true;
    }

    private static function unpackRom(string $path, string $title): string {
        $digest = @hash_file('sha256', $path);
        if ($digest === false) {
            throw new InvalidArgumentException('The ROM ZIP is unreadable or invalid.');
        }
        $directory = ServerEnvironment::getCacheDirectory() . "/slothsoft/final-fantasy/$title/roms-v1";
        $target = "$directory/$digest.nes";
        if (is_file($target)) {
            return $target;
        }
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the private ROM cache.');
        }
        $lock = fopen($target . '.lock', 'cb');
        if ($lock === false) {
            throw new RuntimeException('Could not open the ROM cache lock.');
        }
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not acquire the ROM cache lock.');
            }
            clearstatcache(true, $target);
            if (! is_file($target)) {
                $contents = self::readZipRom($path);
                if (hash_file('sha256', $path) !== $digest) {
                    throw new RuntimeException('The ROM ZIP changed while reading it.');
                }
                $temporary = tempnam($directory, 'rom-');
                if ($temporary === false) {
                    throw new RuntimeException('Could not create a temporary ROM file.');
                }
                try {
                    if (file_put_contents($temporary, $contents) !== strlen($contents) || ! rename($temporary, $target)) {
                        throw new RuntimeException('Could not publish the ROM from its ZIP.');
                    }
                } finally {
                    if (is_file($temporary)) {
                        unlink($temporary);
                    }
                }
            }
        } finally {
            fclose($lock);
        }
        return $target;
    }
    
    private static function readZipRom(string $path): string {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException('The ROM ZIP is unreadable or invalid.');
        }
        try {
            $entry = null;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if ($name !== false && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'nes') {
                    if ($entry !== null) {
                        throw new InvalidArgumentException('The ROM ZIP must contain exactly one .nes file.');
                    }
                    $entry = $index;
                }
            }
            if ($entry === null) {
                throw new InvalidArgumentException('The ROM ZIP must contain exactly one .nes file.');
            }
            $info = $zip->statIndex($entry);
            if ($info === false || $info['size'] > PrgArchiveExtractor::MAX_ROM_SIZE) {
                throw new InvalidArgumentException('The ZIP entry exceeds the supported ROM size.');
            }
            $contents = $zip->getFromIndex($entry);
            if ($contents === false) {
                throw new RuntimeException('Could not read the ROM from its ZIP.');
            }
            return $contents;
        } finally {
            $zip->close();
        }
    }
    
    private static function romKey(string $title, ?string $version): string {
        if ($title === 'i' && $version === null) {
            return $title;
        }
        if (($title === 'i' || $title === 'ii') && $version !== null && self::isValidRomVersion($version)) {
            return "$title/$version";
        }
        throw new InvalidArgumentException('Unsupported Final Fantasy title or ROM version.');
    }
}
