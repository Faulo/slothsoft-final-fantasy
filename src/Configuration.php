<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use InvalidArgumentException;
use RuntimeException;
use Slothsoft\Core\ServerEnvironment;
use ZipArchive;

/** Host applications supply private game files; the module ships no game binaries. */
final class Configuration {
    /** @var array<string, string> */
    private static array $romPaths = [];
    
    /** Accept a plain ROM or a ZIP containing exactly one .nes file. */
    public static function setRomPath(string $title, ?string $path): void {
        self::validateTitle($title);
        if ($path === null) {
            unset(self::$romPaths[$title]);
        } elseif ($path === '') {
            throw new InvalidArgumentException('The ROM path must not be empty. Use null to clear it.');
        } else {
            self::$romPaths[$title] = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'zip'
                ? self::unpackRom($path) : $path;
        }
    }
    
    /** Return the plain ROM path, using a cached copy for ZIP sources. */
    public static function getRomPath(string $title): ?string {
        self::validateTitle($title);
        return self::$romPaths[$title] ?? null;
    }
    
    private static function unpackRom(string $path): string {
        $digest = @hash_file('sha256', $path);
        if ($digest === false) {
            throw new InvalidArgumentException('The ROM ZIP is unreadable or invalid.');
        }
        $directory = ServerEnvironment::getCacheDirectory() . '/slothsoft/final-fantasy/i/roms-v1';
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
            // The US iNES file can include a 512-byte trainer, but no CHR ROM.
            if ($info === false || $info['size'] > 16 + 512 + 0x40000) {
                throw new InvalidArgumentException('The ZIP entry exceeds the supported US ROM size.');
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
    
    private static function validateTitle(string $title): void {
        if ($title !== 'i') {
            throw new InvalidArgumentException('Only Final Fantasy I is currently supported.');
        }
    }
}
