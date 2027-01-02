<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\Nes;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PrgArchiveExtractorTest extends TestCase {
    public function testSkipsTheHeaderAndTrainer(): void {
        $prg = str_repeat("\xA5", PrgArchiveExtractor::PRG_SIZE);
        self::assertSame($prg, PrgArchiveExtractor::extractPrg(self::header(16, 0, 0) . $prg));
        self::assertSame($prg, PrgArchiveExtractor::extractPrg(self::header(16, 0, 4) . str_repeat("\0", 512) . $prg));
    }
    
    /** @return iterable<string, array{string}> */
    public static function invalidRoms(): iterable {
        $prg = str_repeat("\0", PrgArchiveExtractor::PRG_SIZE);
        yield 'no iNES magic' => ['NES' . str_repeat("\0", 13) . $prg];
        yield 'truncated header' => ["NES\x1A"];
        yield 'smaller PRG' => [self::header(8, 0, 0) . substr($prg, 0x20000)];
        yield 'CHR ROM' => [self::header(16, 1, 0) . $prg . str_repeat("\0", 0x2000)];
        yield 'missing trainer' => [self::header(16, 0, 4) . $prg];
        yield 'trailing data' => [self::header(16, 0, 0) . $prg . "\0"];
    }
    
    #[DataProvider('invalidRoms')]
    public function testRejectsOtherContainers(string $rom): void {
        $this->expectException(InvalidArgumentException::class);
        PrgArchiveExtractor::extractPrg($rom);
    }
    
    private static function header(int $prgBanks, int $chrBanks, int $flags6): string {
        return "NES\x1A" . chr($prgBanks) . chr($chrBanks) . chr($flags6) . str_repeat("\0", 9);
    }
}
