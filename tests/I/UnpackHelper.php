<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use PHPUnit\Framework\Assert;

/** Binary test readers must fail at decoding, not later at an array access. */
trait UnpackHelper {
    /** @return array<int|string, int> */
    private static function unpack(string $format, string $data): array {
        $values = unpack($format, $data);
        Assert::assertIsArray($values, 'Could not decode binary test data: ' . $format);
        $integers = [];
        foreach ($values as $key => $value) {
            Assert::assertIsInt($value, 'Expected an integer binary field: ' . $key);
            $integers[$key] = $value;
        }
        return $integers;
    }
    
    private static function readFontTable(string $font, string $tag): string {
        $tableCount = self::unpack('n', substr($font, 4, 2))[1];
        for ($offset = 12; $offset < 12 + 16 * $tableCount; $offset += 16) {
            if (substr($font, $offset, 4) === $tag) {
                $entry = self::unpack('Noffset/Nlength', substr($font, $offset + 8, 8));
                return substr($font, $entry['offset'], $entry['length']);
            }
        }
        Assert::fail('Missing font table: ' . $tag);
    }
    
    /** @return array<int, string> Windows Unicode names by name ID. */
    private static function readFontNames(string $font): array {
        $table = self::readFontTable($font, 'name');
        $header = self::unpack('nformat/ncount/nstorage', $table);
        $names = [];
        for ($index = 0; $index < $header['count']; $index++) {
            $record = self::unpack('nplatform/nencoding/nlanguage/nid/nlength/noffset', substr($table, 6 + 12 * $index, 12));
            if ($record['platform'] === 3 && $record['encoding'] === 1) {
                $names[$record['id']] = mb_convert_encoding(substr($table, $header['storage'] + $record['offset'], $record['length']), 'UTF-8', 'UTF-16BE');
            }
        }
        return $names;
    }
}
